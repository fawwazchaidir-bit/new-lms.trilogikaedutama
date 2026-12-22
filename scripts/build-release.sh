#!/usr/bin/env bash
# build-release.sh: membangun paket rilis LMS dari SATU commit, tanpa Node dan tanpa .env.
#
# Hasil (satu folder, lihat --keluaran):
#   1-app-kode.zip       kode aplikasi (app, bootstrap, config, database, resources, routes, artisan, composer.*, .htaccess root, dst.)
#   2-vendor-baru.zip    vendor produksi (--no-dev) DENGAN vendor/autoload.php dan vendor/composer/ (wajib; pelajaran deploy 10 Des)
#   3-public-aset.zip    public/ tanpa index.php dan .htaccess (termasuk public/build yang di-commit)
#   4-htaccess-baru.txt  public/.htaccess dari commit itu (dipasang TERPISAH, sesudah uji; lihat docs/SOP-RILIS-CPANEL.md)
#   version.txt          hash commit pendek (isi public/version.txt di server, langkah terakhir)
#   SHA256SUMS           sidik jari kelima berkas sebelumnya (zip, htaccess, version.txt); periksa dengan: sha256sum -c SHA256SUMS
#
# Aturan: bangun dari `git archive <commit>` (bukan dari folder kerja), jadi berkas yang belum di-commit,
# .env, .git, tests, node_modules, dan docs TIDAK ikut. Sama dengan rilis 10 Des 2026, tetapi dengan
# vendor/autoload.php di dalam paket vendor.
#
# Pemakaian:  scripts/build-release.sh <commit> [opsi]     (lihat --help)

set -Eeuo pipefail
umask 022
export LC_ALL=C TZ=UTC

SKRIP=$(basename "$0")
PHP_BIN=${PHP_BIN:-php}
COMPOSER_BIN=${COMPOSER_BIN:-composer}
MIN_BEBAS_MB=${BUILD_MIN_FREE_MB:-500}   # composer install --no-dev memakai ±150 MB (jauh lebih bila dist tidak tersedia dan composer mengkloning)

bantuan() {
  cat <<EOF
Pemakaian: $SKRIP <commit> [opsi]

  <commit>              commit, tag, atau cabang yang dirilis (mis. origin/main atau b87a8ee)

Opsi:
  --keluaran DIR        folder hasil. Bawaan: <repo>/build-rilis/<hash7> (folder ini sudah di-.gitignore).
                        Harus belum berisi berkas rilis.
  --kerja DIR           folder kerja sementara (harus kosong atau belum ada). Bawaan: mktemp di \$TMPDIR atau /tmp.
                        Dihapus otomatis saat selesai atau gagal.
  --vendor-dari COMMIT  2-vendor-baru.zip hanya memuat paket yang BERUBAH atau BARU sejak COMMIT (dibandingkan
                        lewat composer.lock), ditambah vendor/autoload.php dan vendor/composer/. Pakai COMMIT yang
                        sama dengan isi public/version.txt di server. Tanpa opsi ini, seluruh vendor produksi dimasukkan.
                        Dengan opsi ini skrip juga MEMPERINGATKAN bila public/index.php berbeda antara kedua commit
                        (berkas itu tidak ikut paket mana pun) dan mendaftar berkas yang dihapus dari repo (tertinggal di server).
  --simpan-kerja        jangan hapus folder kerja (untuk diagnosis; ukurannya bisa ratusan MB)
  -h, --help            tampilkan bantuan ini

Variabel lingkungan: PHP_BIN (bawaan php), COMPOSER_BIN (bawaan composer), BUILD_MIN_FREE_MB (bawaan 500).
Kebutuhan: Linux/WSL dengan git, php, composer, zip, unzip, tar, sha256sum (GNU), dan jaringan untuk composer (kecuali cache composer cukup).
Skrip ini tidak menjalankan npm: public/build harus sudah di-commit (hosting tanpa Node).
EOF
}

info() { printf '\n== %s\n' "$*"; }
err() { printf 'GALAT: %s\n' "$*" >&2; exit 1; }
trap 'printf "GALAT: %s berhenti di baris %s (perintah: %s)\n" "$SKRIP" "$LINENO" "$BASH_COMMAND" >&2' ERR

COMMIT="" KELUARAN="" KERJA="" VENDOR_DARI="" SIMPAN_KERJA=0
while [ $# -gt 0 ]; do
  case "$1" in
    -h|--help) bantuan; exit 0 ;;
    --keluaran)    [ $# -ge 2 ] || { echo "GALAT: --keluaran butuh nilai" >&2; exit 2; }; KELUARAN=$2; shift 2 ;;
    --kerja)       [ $# -ge 2 ] || { echo "GALAT: --kerja butuh nilai" >&2; exit 2; }; KERJA=$2; shift 2 ;;
    --vendor-dari) [ $# -ge 2 ] || { echo "GALAT: --vendor-dari butuh nilai" >&2; exit 2; }; VENDOR_DARI=$2; shift 2 ;;
    --simpan-kerja) SIMPAN_KERJA=1; shift ;;
    -*) echo "GALAT: opsi tidak dikenal: $1" >&2; bantuan >&2; exit 2 ;;
    *)  [ -z "$COMMIT" ] || { echo "GALAT: hanya satu <commit> yang diterima (kelebihan: $1)" >&2; exit 2; }
        COMMIT=$1; shift ;;
  esac
done
[ -n "$COMMIT" ] || { echo "GALAT: <commit> wajib diisi" >&2; bantuan >&2; exit 2; }

# ---- prasyarat ----------------------------------------------------------------------------------
for alat in git "$PHP_BIN" "$COMPOSER_BIN" zip unzip tar sha256sum find sort awk grep sed touch; do
  command -v "$alat" > /dev/null 2>&1 || err "alat '$alat' tidak ditemukan di PATH"
done
# Skrip memakai find -printf dan touch -d @epoch (GNU). Di macOS: brew install findutils coreutils lalu pakai PATH GNU.
find . -maxdepth 0 -printf '' > /dev/null 2>&1 || err "butuh GNU find (Linux atau WSL; di macOS pasang findutils dan coreutils GNU)"

DIR_SKRIP=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
REPO=$(git -C "$DIR_SKRIP" rev-parse --show-toplevel 2> /dev/null) || err "skrip ini harus dijalankan dari checkout git"

SHA=$(git -C "$REPO" rev-parse --verify --quiet "$COMMIT^{commit}") || err "commit tidak ditemukan: $COMMIT (sudah git fetch?)"
SHORT=$(git -C "$REPO" rev-parse --short=7 "$SHA")
EPOCH=$(git -C "$REPO" show -s --format=%ct "$SHA")   # waktu commit: dipakai agar zip reproducible
if [ -n "$VENDOR_DARI" ]; then
  SHA_LAMA=$(git -C "$REPO" rev-parse --verify --quiet "$VENDOR_DARI^{commit}") || err "commit --vendor-dari tidak ditemukan: $VENDOR_DARI"
  git -C "$REPO" cat-file -e "$SHA_LAMA:composer.lock" 2> /dev/null || err "composer.lock tidak ada di $VENDOR_DARI"
fi

[ -n "$KELUARAN" ] || KELUARAN="$REPO/build-rilis/$SHORT"
BERKAS_RILIS="1-app-kode.zip 2-vendor-baru.zip 3-public-aset.zip 4-htaccess-baru.txt version.txt SHA256SUMS"
for b in $BERKAS_RILIS; do
  [ ! -e "$KELUARAN/$b" ] || err "$KELUARAN/$b sudah ada. Hapus folder itu atau pilih --keluaran lain (rilis tidak boleh bercampur)."
done

# ---- folder kerja -------------------------------------------------------------------------------
if [ -n "$KERJA" ]; then
  mkdir -p "$KERJA"
  [ -z "$(ls -A "$KERJA")" ] || err "--kerja harus kosong: $KERJA"
  WORK=$(cd "$KERJA" && pwd)
else
  WORK=$(mktemp -d "${TMPDIR:-/tmp}/build-rilis.XXXXXX")
fi
: > "$WORK/.build-rilis-kerja"   # penanda: hanya folder bertanda ini yang boleh dihapus skrip
bersihkan() {
  local kode=$?
  if [ "$SIMPAN_KERJA" = 1 ]; then
    echo "Folder kerja disimpan: $WORK"
  elif [ -n "${WORK:-}" ] && [ -f "$WORK/.build-rilis-kerja" ]; then
    rm -rf "$WORK"
  fi
  [ "$kode" = 0 ] || echo "Rilis GAGAL dibangun (kode $kode); tidak ada berkas rilis yang ditulis ke $KELUARAN." >&2
}
trap bersihkan EXIT

bebas_mb=$(df -Pm "$WORK" | awk 'NR==2 {print $4}')
echo "Commit      : $SHORT ($SHA)"
[ -z "$VENDOR_DARI" ] || echo "Vendor dari : paket berubah sejak $(git -C "$REPO" rev-parse --short=7 "$SHA_LAMA")"
if [ -n "$VENDOR_DARI" ]; then
  # Dua hal yang TIDAK dibawa paket mana pun dan mudah terlewat (SOP-RILIS-CPANEL.md, "Berkas yang tidak ikut paket"):
  # (1) public/index.php sengaja tidak ada di 3-public-aset.zip, jadi perubahannya (mis. peningkatan Laravel) harus disalin manual;
  # (2) unzip hanya menimpa/menambah: berkas yang DIHAPUS dari repo tetap tertinggal di server dan bisa ikut termuat.
  if [ "$(git -C "$REPO" rev-parse "$SHA_LAMA:public/index.php" 2> /dev/null || echo lama-tidak-ada)" != "$(git -C "$REPO" rev-parse "$SHA:public/index.php" 2> /dev/null || echo baru-tidak-ada)" ]; then
    echo "PERINGATAN: public/index.php BERBEDA antara $VENDOR_DARI dan $COMMIT. Berkas ini tidak ada di paket mana pun: salin MANUAL ke public/index.php di server sebelum menguji (SOP-RILIS-CPANEL.md)."
  fi
  hapus=$(git -C "$REPO" diff --name-only --diff-filter=D "$SHA_LAMA" "$SHA" -- app bootstrap config database resources routes public lang artisan composer.json || true)
  if [ -n "$hapus" ]; then
    echo "PERINGATAN: $(printf '%s\n' "$hapus" | wc -l) berkas dihapus dari repo sejak $VENDOR_DARI tetapi MASIH ADA di server (unzip tidak menghapus). Tinjau, lalu hapus manual bila perlu (maksimal 40 pertama):"
    printf '%s\n' "$hapus" | head -n 40 | sed 's/^/  - /'
  fi
fi
echo "Folder kerja: $WORK (ruang bebas ${bebas_mb} MB)"
[ "$bebas_mb" -ge "$MIN_BEBAS_MB" ] || err "ruang disk bebas ${bebas_mb} MB < ${MIN_BEBAS_MB} MB; kosongkan disk atau atur BUILD_MIN_FREE_MB"

SRC="$WORK/src"; STAGE="$WORK/hasil"; TMP="$WORK/tmp"
mkdir -p "$SRC" "$STAGE" "$TMP"

# ---- 1. ambil kode dari commit ------------------------------------------------------------------
info "[1/6] Mengekstrak kode dari commit (git archive)"
git -C "$REPO" archive --format=tar "$SHA" | tar -x -C "$SRC"
for f in artisan composer.json composer.lock public/index.php public/.htaccess; do
  [ -f "$SRC/$f" ] || err "berkas wajib tidak ada di commit: $f"
done
[ -f "$SRC/public/build/manifest.json" ] || err "public/build/manifest.json tidak ada di commit. Hosting tanpa Node: jalankan 'npm run build' di komputer pengembang dan commit public/build."

# ---- 2. composer install --no-dev ---------------------------------------------------------------
info "[2/6] composer install --no-dev --optimize-autoloader --no-scripts"
# Keluaran composer (ratusan baris) disimpan di berkas; hanya ekornya ditampilkan bila gagal.
if ! ( cd "$SRC" && "$COMPOSER_BIN" install --no-dev --prefer-dist --optimize-autoloader --no-scripts --no-plugins --no-interaction --no-progress ) > "$WORK/composer.log" 2>&1; then
  tail -n 25 "$WORK/composer.log" >&2
  err "composer install gagal (jaringan? ruang disk? composer.lock tidak sinkron dengan composer.json?)"
fi
for f in vendor/autoload.php vendor/composer/autoload_real.php vendor/composer/installed.json; do
  [ -f "$SRC/$f" ] || err "hasil composer tidak lengkap, $f tidak ada"
done
n_paket=$(cd "$SRC" && "$PHP_BIN" -r 'echo count(json_decode((string) file_get_contents("vendor/composer/installed.json"), true)["packages"] ?? []);')
echo "composer: $n_paket paket terpasang (--no-dev). Log lengkap ada di $WORK/composer.log bila memakai --simpan-kerja."
# Bila arsip dist gagal diunduh (mis. github.com menolak), composer mengkloning dari git. Hasilnya berfungsi sama, tetapi
# isinya lain (folder tests/docs paket ikut): vendor jauh lebih besar dan SHA256SUMS tidak sama dengan build yang memakai dist.
n_sumber=$(grep -c 'Now trying to download from source' "$WORK/composer.log" || true)
[ "${n_sumber:-0}" = 0 ] || echo "PERINGATAN: $n_sumber paket diambil dari klon git karena arsip dist gagal diunduh. Hasil tetap berfungsi, tetapi vendor lebih besar dan 2-vendor-baru.zip tidak akan sama bit-demi-bit dengan build yang memakai dist."
[ ! -d "$SRC/vendor/phpunit" ] || err "vendor/phpunit ada: --no-dev tidak berlaku"
# Bila dist tidak tersedia, composer mengkloning dari git dan meninggalkan .git di tiap paket. Jangan ikut dibawa ke server.
find "$SRC/vendor" -name .git -prune -exec rm -rf {} +
# Symlink tidak ikut zip. vendor/bin dan fixture tests milik paket (mis. nette/utils) memang diabaikan; selain itu patut dilihat.
pautan=$(find "$SRC" -type l -not -path "$SRC/vendor/bin/*" -not -path "$SRC/vendor/*/*/tests/*" | sed "s#^$SRC/##")
[ -z "$pautan" ] || { echo "PERINGATAN: symlink berikut tidak dimasukkan ke zip:"; echo "$pautan"; }
echo "vendor: $(find "$SRC/vendor" -type f | wc -l) berkas, $(du -sm "$SRC/vendor" | awk '{print $1}') MB"

# Normalisasi waktu berkas ke waktu commit: dua kali build dari commit dan composer.lock yang sama menghasilkan zip identik.
find "$SRC" -exec touch -h -d "@$EPOCH" {} +

# ---- 3. daftar isi tiap paket -------------------------------------------------------------------
info "[3/6] Menyusun daftar berkas"
# Tingkat atas yang TIDAK dibawa ke server. Sengaja daftar-tolak (bukan daftar-izin) supaya folder aplikasi baru
# (mis. lang/) tidak hilang diam-diam dari rilis.
TOLAK_ATAS=" vendor public storage tests docs scripts build-rilis node_modules .git .github .gitattributes .gitignore .editorconfig README.md package.json package-lock.json vite.config.js postcss.config.js tailwind.config.js phpunit.xml "
: > "$TMP/app.lst"
while IFS= read -r entri; do
  case "$entri" in .env|.env.*) continue ;; esac
  case "$TOLAK_ATAS" in *" $entri "*) continue ;; esac
  ( cd "$SRC" && find "$entri" -type f ) >> "$TMP/app.lst"
done < <(cd "$SRC" && find . -mindepth 1 -maxdepth 1 -printf '%P\n' | sort)
sort -o "$TMP/app.lst" "$TMP/app.lst"

( cd "$SRC" && find public -type f ! -path public/index.php ! -path public/.htaccess ! -path public/hot ! -name error_log ) | sort > "$TMP/public.lst"

# vendor: autoload.php + composer/ SELALU ikut; sisanya seluruh vendor produksi atau hanya paket yang berubah.
{ echo vendor/autoload.php; ( cd "$SRC" && find vendor/composer -type f ); } > "$TMP/vendor.lst"
if [ -z "$VENDOR_DARI" ]; then
  ( cd "$SRC" && find vendor -type f ! -path 'vendor/bin/*' ) >> "$TMP/vendor.lst"
else
  git -C "$REPO" show "$SHA_LAMA:composer.lock" > "$TMP/composer.lock.lama"
  "$PHP_BIN" -r '
    $baca = function (string $f): array {
        $j = json_decode((string) file_get_contents($f), true);
        if (!is_array($j) || !isset($j["packages"])) { fwrite(STDERR, "composer.lock tidak valid: $f\n"); exit(2); }
        $m = [];
        foreach ($j["packages"] as $p) { $m[$p["name"]] = ($p["version"] ?? "") . "|" . ($p["dist"]["reference"] ?? $p["source"]["reference"] ?? ""); }
        return $m;
    };
    $lama = $baca($argv[1]); $baru = $baca($argv[2]);
    foreach ($baru as $n => $v) { if (!isset($lama[$n]) || $lama[$n] !== $v) { echo $n, "\n"; } }
  ' "$TMP/composer.lock.lama" "$SRC/composer.lock" | sort > "$TMP/paket-berubah.txt"
  echo "Paket vendor yang berubah atau baru: $(wc -l < "$TMP/paket-berubah.txt")"
  sed 's/^/  - /' "$TMP/paket-berubah.txt"
  while IFS= read -r nama; do
    [ -d "$SRC/vendor/$nama" ] || err "paket $nama ada di composer.lock tetapi vendor/$nama tidak ada"
    ( cd "$SRC" && find "vendor/$nama" -type f ) >> "$TMP/vendor.lst"
  done < "$TMP/paket-berubah.txt"
fi
sort -u -o "$TMP/vendor.lst" "$TMP/vendor.lst"

# Pagar keamanan: tidak ada rahasia/berkas pengembang yang terbawa. (Paket vendor sah boleh memuat .pem/.env.dist
# milik mereka sendiri, mis. cacert.pem pada midtrans-php, jadi vendor hanya diperiksa terhadap sisa .git.)
if grep -hE '(^|/)(\.env($|\.)|auth\.json$|id_rsa|[^/]*\.pem$)|(^|/)\.git(/|$)|(^|/)node_modules/' "$TMP/app.lst" "$TMP/public.lst"; then
  err "1-app-kode/3-public-aset memuat rahasia atau berkas pengembang (lihat atas); rilis dibatalkan"
fi
if grep -hE '(^|/)\.git(/|$)' "$TMP/vendor.lst"; then
  err "vendor memuat sisa .git (lihat atas); rilis dibatalkan"
fi
if grep -hE '^(tests|docs|vendor|public|storage|scripts)/' "$TMP/app.lst"; then
  err "1-app-kode memuat folder yang seharusnya dikecualikan (lihat atas)"
fi

# ---- 4. buat zip --------------------------------------------------------------------------------
info "[4/6] Membuat zip"
buat_zip() { # $1=berkas zip, $2=daftar (jalur relatif terhadap $SRC), diurutkan -> hasil identik antarbuild
  ( cd "$SRC" && zip -X -q -nw -@ "$1" < "$2" )
}
buat_zip "$STAGE/1-app-kode.zip" "$TMP/app.lst"
buat_zip "$STAGE/2-vendor-baru.zip" "$TMP/vendor.lst"
buat_zip "$STAGE/3-public-aset.zip" "$TMP/public.lst"
cp "$SRC/public/.htaccess" "$STAGE/4-htaccess-baru.txt"
printf '%s\n' "$SHORT" > "$STAGE/version.txt"

# ---- 5. verifikasi paket ------------------------------------------------------------------------
info "[5/6] Verifikasi paket"
for z in 1-app-kode 2-vendor-baru 3-public-aset; do
  unzip -tq "$STAGE/$z.zip" > /dev/null || err "$z.zip rusak"
  unzip -Z1 "$STAGE/$z.zip" > "$TMP/$z.isi"
done
ada() { grep -qxF -- "$2" "$TMP/$1.isi" || err "$1.zip tidak memuat $2"; }
ada 1-app-kode artisan; ada 1-app-kode composer.json; ada 1-app-kode composer.lock; ada 1-app-kode routes/web.php; ada 1-app-kode .htaccess
ada 2-vendor-baru vendor/autoload.php; ada 2-vendor-baru vendor/composer/autoload_real.php
ada 2-vendor-baru vendor/composer/installed.json; ada 2-vendor-baru vendor/composer/ClassLoader.php
ada 3-public-aset public/build/manifest.json
if grep -qxE 'public/(index\.php|\.htaccess)' "$TMP/3-public-aset.isi"; then err "3-public-aset.zip tidak boleh memuat index.php/.htaccess"; fi
# Penyebab 500 pada 10 Des: autoload.php lama memanggil ComposerAutoloaderInit<hash lama>. Pastikan pasangannya cocok di dalam zip.
unzip -p "$STAGE/2-vendor-baru.zip" vendor/autoload.php > "$TMP/autoload.php"
unzip -p "$STAGE/2-vendor-baru.zip" vendor/composer/autoload_real.php > "$TMP/autoload_real.php"
hash_a=$(grep -oE 'ComposerAutoloaderInit[0-9a-f]+' "$TMP/autoload.php" | sort -u)
[ -n "$hash_a" ] && [ "$(printf '%s\n' "$hash_a" | wc -l)" = 1 ] || err "tidak bisa membaca hash ComposerAutoloaderInit dari vendor/autoload.php"
grep -q "class $hash_a" "$TMP/autoload_real.php" || err "vendor/autoload.php ($hash_a) tidak cocok dengan vendor/composer/autoload_real.php"
echo "autoload.php dan composer/autoload_real.php cocok ($hash_a)"
# Boot uji dengan vendor --no-dev dan TANPA .env: kelas dev-only yang tersangkut di bootstrap akan ketahuan di sini.
mkdir -p "$SRC/bootstrap/cache" "$SRC/storage/framework/cache" "$SRC/storage/framework/sessions" "$SRC/storage/framework/views" "$SRC/storage/logs"
( cd "$SRC" && env -i PATH="$PATH" HOME="$WORK" "$PHP_BIN" -d display_errors=1 artisan --version ) || err "aplikasi tidak bisa boot dengan vendor --no-dev ('artisan --version' gagal)"
n_rute=$( cd "$SRC" && env -i PATH="$PATH" HOME="$WORK" "$PHP_BIN" -d display_errors=1 artisan route:list --json | "$PHP_BIN" -r 'echo count(json_decode(stream_get_contents(STDIN), true));' )
[ "${n_rute:-0}" -gt 0 ] || err "route:list tidak menghasilkan rute"
echo "boot uji: artisan --version dan route:list ($n_rute rute) berhasil tanpa .env"

# ---- 6. sidik jari dan penyerahan hasil ---------------------------------------------------------
info "[6/6] SHA256SUMS dan penyerahan hasil"
( cd "$STAGE" && sha256sum 1-app-kode.zip 2-vendor-baru.zip 3-public-aset.zip 4-htaccess-baru.txt version.txt > SHA256SUMS )
mkdir -p "$KELUARAN"
mv "$STAGE"/* "$KELUARAN"/
( cd "$KELUARAN" && sha256sum -c SHA256SUMS )
echo
for b in $BERKAS_RILIS; do printf '%10s  %s\n' "$(wc -c < "$KELUARAN/$b")" "$b"; done
echo
echo "Selesai. Hasil di: $KELUARAN"
echo "Berikutnya: unggah keenam berkas ke server, periksa 'sha256sum -c SHA256SUMS', lalu ikuti docs/SOP-RILIS-CPANEL.md."
