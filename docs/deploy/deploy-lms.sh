#!/bin/bash
# deploy-lms.sh: pasang rilis LMS di cPanel, kode baru TANPA migrasi. Rollback otomatis bila gagal.
#
# Turunan generik dari deploy-lms-b87a8ee.sh (rilis 10 Des 2026, milik pemilik, ada di branch
# claude/lucid-pasteur-wjmdav). Perilaku inti SAMA: gate, down, ekstrak zip, normalisasi izin 775/664,
# uji boot, up, uji HTTP, dan rollback otomatis dari cadangan kode. Yang berubah: versi, nama zip, dan
# jalur datang dari argumen, bukan ditulis mati di skrip.
#
# Beda kecil dari skrip 10 Des (semuanya menambah keamanan, tidak mengurangi):
#   - normalisasi izin tidak menyentuh .env (izin 600 tidak dilonggarkan jadi 664);
#   - rollback juga bila skrip terputus (Ctrl-C, sesi terminal putus, galat tak terduga) setelah `down`;
#   - kode HTTP 5xx atau 000 (bukan hanya 500) pada /, /login, dan build/manifest.json memicu rollback;
#   - /.env yang menjawab 200 memicu rollback (rahasia terbuka lebih buruk daripada deploy gagal);
#   - log galat dibaca dari laravel.log DAN laravel-YYYY-MM-DD.log (LOG_STACK=daily, Paket D10);
#   - cadangan kode (tar -tzf) dan DB (gzip -t) diperiksa utuh sebelum apa pun disentuh; `artisan down` yang gagal menghentikan skrip;
#     rollback yang gagal dilaporkan terang-terangan (tidak berpura-pura selesai);
#   - berkas sementara lewat mktemp (bukan /tmp/stg-ms.txt tetap) dan opsi --cek-saja.
#   Paket vendor kini membawa vendor/autoload.php sendiri, jadi 2b-vendor-autoload.zip tidak ada lagi.
#
# JALANKAN SEBAGAI BERKAS (bash deploy-lms.sh ...). Jangan menempelkan isi skrip ke terminal cPanel:
# 10 Des, fungsi yang ditempel dieksekusi baris demi baris dan kacau.
#
# Pemakaian: bash deploy-lms.sh <versi> [opsi]     (bash deploy-lms.sh --help untuk rincian)

umask 022   # penting: jangan sampai berkas hasil ekstrak menjadi 600/700 (insiden 10 Des)

PHP=${PHP_BIN:-php}
SKRIP=$(basename "$0")

bantuan() {
  cat <<EOF
Pemakaian: bash $SKRIP <versi> [opsi]

  <versi>              label rilis = hash commit pendek yang dipasang (isi version.txt), mis. b87a8ee.
                       Hanya huruf, angka, titik, garis bawah, dan tanda hubung.

Opsi (bawaan di dalam kurung):
  --tag TAG            penanda waktu cadangan, mis. 20261210-0826 (isi \$HOME/rilis-tag.txt)
  --rilis DIR          folder berisi zip rilis (\$HOME/rilis-<versi>)
  --app DIR            folder aplikasi (\$LMS_APP, bila kosong: \$HOME/public_html/lms.trilogikaedutama.id)
  --uji DIR            salinan uji aplikasi dengan kode baru, untuk gate migrasi (\$HOME/stg-<versi>)
  --url URL            alamat dasar untuk uji HTTP (https://lms.trilogikaedutama.id)
  --pending N          jumlah migrasi pending yang DIHARAPKAN di salinan uji (0). Rilis tanpa migrasi: 0.
  --zip NAMA           nama zip tanpa .zip yang dipasang berurutan; boleh diulang
                       (bawaan: 1-app-kode 2-vendor-baru 3-public-aset)
  --cek-saja           jalankan semua gate lalu berhenti SEBELUM down; tidak mengubah apa pun
  -h, --help           bantuan ini

Berkas yang harus sudah ada (nama mengikuti SOP-RILIS-CPANEL.md):
  \$HOME/backup-pra-<versi>-<tag>.tar.gz       cadangan kode (dipakai rollback otomatis)
  \$HOME/backup-db-pra-<versi>-<tag>.sql.gz    cadangan database
  <rilis>/<nama>.zip                           paket dari scripts/build-release.sh

Jalur relatif (--app, --rilis, --uji, TMPDIR, PHP_BIN) dibaca terhadap folder tempat skrip dijalankan dan diubah
menjadi jalur mutlak sebelum apa pun disentuh.

Variabel lingkungan: PHP_BIN (bawaan php; di cPanel biasanya /usr/local/bin/ea-php82), LMS_APP.
Skrip ini TIDAK menjalankan migrasi, tidak memasang .htaccess baru, tidak mengubah .env, dan tidak menulis
version.txt: semuanya langkah terpisah di SOP, sesudah uji.
EOF
}

die() { echo "BERHENTI: $*"; exit 1; }
salah_pakai() { echo "GALAT: $*" >&2; echo "(bash $SKRIP --help untuk bantuan)" >&2; exit 2; }

# ---- argumen ------------------------------------------------------------------------------------
VERSI="" TAG="" RILIS="" APP="${LMS_APP:-}" STG="" URL="https://lms.trilogikaedutama.id" PENDING=0 ZIPS="" CEK_SAJA=0
while [ $# -gt 0 ]; do
  case "$1" in
    -h|--help) bantuan; exit 0 ;;
    --tag|--rilis|--app|--uji|--url|--pending|--zip)
      [ $# -ge 2 ] || salah_pakai "$1 butuh nilai"
      case "$1" in
        --tag) TAG=$2 ;; --rilis) RILIS=$2 ;; --app) APP=$2 ;; --uji) STG=$2 ;; --url) URL=$2 ;;
        --pending) PENDING=$2 ;;
        # Divalidasi di sini, SEBELUM masuk $ZIPS: nilai kosong akan menghasilkan daftar kosong (nol zip dipasang tetapi
        # skrip tetap mencetak SELESAI), dan karakter glob seperti '*' akan mengembang di `for z in $ZIPS` di bawah.
        --zip) case "$2" in ""|*[!A-Za-z0-9._-]*|.*) salah_pakai "nama zip tidak sah: '$2' (hanya huruf, angka, titik, garis bawah, tanda hubung; tidak boleh kosong)" ;; esac
               ZIPS="$ZIPS $2" ;;
      esac
      shift 2 ;;
    --cek-saja) CEK_SAJA=1; shift ;;
    -*) salah_pakai "opsi tidak dikenal: $1" ;;
    *)  [ -z "$VERSI" ] || salah_pakai "hanya satu <versi> yang diterima (kelebihan: $1)"
        VERSI=$1; shift ;;
  esac
done
[ -n "$VERSI" ] || salah_pakai "<versi> wajib diisi"
case "$VERSI" in *[!A-Za-z0-9._-]*|.*|"") salah_pakai "<versi> hanya boleh huruf, angka, titik, garis bawah, tanda hubung: '$VERSI'" ;; esac
case "$PENDING" in ""|*[!0-9]*) salah_pakai "--pending harus bilangan bulat >= 0: '$PENDING'" ;; esac
[ -n "$ZIPS" ] || ZIPS=" 1-app-kode 2-vendor-baru 3-public-aset"
URL=${URL%/}
[ -n "$APP" ] || APP="$HOME/public_html/lms.trilogikaedutama.id"
[ -n "$RILIS" ] || RILIS="$HOME/rilis-$VERSI"
[ -n "$STG" ] || STG="$HOME/stg-$VERSI"

# Skrip ini pindah ke $APP (cd) lalu tetap memakai $APP, $RILIS, $STG, $TMPDIR, dan $PHP di bawahnya: jalur RELATIF
# yang sah menurut --help (mis. --app public_html/lms.trilogikaedutama.id) lalu menunjuk ke tempat yang salah, yaitu
# normalisasi izin diam-diam dilewati dan rollback otomatis GAGAL. Jadikan semuanya mutlak SEKARANG, sebelum gate dan
# sebelum cd. Jalur yang belum ada tetap diberi awalan $PWD supaya gate memberi pesan "tidak ada" yang jelas.
mutlak() {
  case "$1" in
    /*) printf '%s' "$1" ;;
    *) local d; if d=$(cd "$1" 2>/dev/null && pwd); then printf '%s' "$d"; else printf '%s' "$PWD/$1"; fi ;;
  esac
}
APP=$(mutlak "$APP"); RILIS=$(mutlak "$RILIS"); STG=$(mutlak "$STG")
TMPBASE=$(mutlak "${TMPDIR:-/tmp}")
case "$PHP" in /*) ;; */*) PHP="$PWD/$PHP" ;; esac   # PHP_BIN berisi garis miring tetapi relatif; tanpa garis miring dicari lewat PATH
[ -n "$TAG" ] || TAG=$(cat "$HOME/rilis-tag.txt" 2>/dev/null)
[ -n "$TAG" ] || die "penanda waktu cadangan kosong: isi --tag atau \$HOME/rilis-tag.txt"
case "$TAG" in *[!A-Za-z0-9._-]*) salah_pakai "--tag hanya boleh huruf, angka, titik, garis bawah, tanda hubung: '$TAG'" ;; esac
BK="$HOME/backup-pra-$VERSI-$TAG.tar.gz"
BKDB="$HOME/backup-db-pra-$VERSI-$TAG.sql.gz"

# ---- fungsi -------------------------------------------------------------------------------------
MAINT=0   # 1 selama situs dalam mode pemeliharaan oleh skrip ini (rollback wajib bila skrip berhenti)
TMP_STG=$(mktemp "$TMPBASE/deploy-lms-stg.XXXXXX") || exit 1
TMP_LIVE=$(mktemp "$TMPBASE/deploy-lms-live.XXXXXX") || exit 1

# 775/664 di seluruh aplikasi, KECUALI storage/app (data peserta) dan .env (rahasia: izinnya jangan dilonggarkan ke 664).
fixperm() { ( cd "$APP" && find . \( -path ./storage/app -o -path ./.env \) -prune -o -type d -exec chmod 775 {} + && find . \( -path ./storage/app -o -path ./.env \) -prune -o -type f -exec chmod 664 {} + ); }
code() { curl -s -o /dev/null -m 25 -w '%{http_code}' "$URL/$1"; }
# Rollback = tar xzf cadangan kode: SEMUA berkas di cadangan dipulihkan ke keadaan SAAT CADANGAN DIBUAT, termasuk .env
# dan public/.htaccess. Dalam alur SOP penyuntingan .env dan .htaccess baru terjadi SESUDAH skrip ini selesai, jadi rollback
# otomatis tidak membatalkan apa pun; tetapi rollback MANUAL yang dijalankan sesudah langkah itu akan membatalkannya
# (SOP-RILIS-CPANEL.md, bagian 9: simpan salinan .env sebelum rollback manual).
rollback() {
  MAINT=0   # supaya trap EXIT tidak mengulang rollback
  echo ">>> ROLLBACK ke versi lama"
  if tar xzf "$BK" -C "$APP"; then
    rm -f "$APP"/bootstrap/cache/*.php
    fixperm
    (cd "$APP" && "$PHP" artisan up)
    echo ">>> rollback selesai"
  else
    # Jangan berpura-pura berhasil: kode di $APP bisa setengah lama setengah baru.
    fixperm
    (cd "$APP" && "$PHP" artisan up)
    echo "!!! ROLLBACK GAGAL: tar xzf $BK gagal. Kode di $APP mungkin campuran lama dan baru. Pulihkan MANUAL (SOP-RILIS-CPANEL.md, bagian 9) sebelum apa pun."
  fi
}
bersihkan() {
  local kode=$?
  if [ "$MAINT" = 1 ]; then
    echo "!!! skrip berhenti di tengah pemasangan (kode $kode): rollback otomatis"
    rollback
  fi
  rm -f "$TMP_STG" "$TMP_LIVE"
}
trap bersihkan EXIT
trap 'exit 129' HUP
trap 'exit 130' INT
trap 'exit 143' TERM

# ---- gate: tidak menyentuh apa pun --------------------------------------------------------------
echo "versi: $VERSI | aplikasi: $APP | rilis: $RILIS | uji: $STG | url: $URL | pending diharapkan: $PENDING"
[ -s "$BK" ] || die "backup kode tidak ada: $BK"
tar -tzf "$BK" > /dev/null 2>&1 || die "backup kode rusak (tar -tzf gagal): $BK"
[ -s "$BKDB" ] || die "backup database tidak ada: $BKDB"
gzip -t "$BKDB" 2>/dev/null || die "backup database rusak (gzip -t gagal): $BKDB"
if ! gzip -dc "$BKDB" 2>/dev/null | tail -n 5 | grep -q 'Dump completed'; then
  echo "PERINGATAN: backup database tidak berakhir dengan 'Dump completed'; pastikan dump-nya utuh."
fi
for z in $ZIPS; do
  [ -s "$RILIS/$z.zip" ] || die "$z.zip tidak ada di $RILIS"
  unzip -tq "$RILIS/$z.zip" > /dev/null 2>&1 || die "$z.zip rusak (unzip -t gagal)"
done
cd "$APP" || die "folder aplikasi tidak ada: $APP"
c0=$(code ""); echo "situs sekarang: / -> $c0"
case "$c0" in 200|301|302) ;; *) die "situs saat ini tidak sehat (kode $c0); pulihkan dulu";; esac

echo "== Gate: salinan uji harus sehat"
[ -d "$STG" ] || die "salinan uji tidak ada: $STG (lihat SOP-RILIS-CPANEL.md, langkah salinan uji)"
( cd "$STG" && "$PHP" artisan migrate:status > "$TMP_STG" 2>&1 ) || { tail -8 "$TMP_STG"; die "salinan uji error"; }
n=$(grep -c Pending "$TMP_STG")
echo "migrasi pending di uji: $n (harus $PENDING)"
[ "$n" = "$PENDING" ] || die "jumlah pending bukan $PENDING"

if [ "$CEK_SAJA" = 1 ]; then
  echo "== --cek-saja: semua gate lulus. Tidak ada yang diubah."
  exit 0
fi

# ---- pasang -------------------------------------------------------------------------------------
echo "== Pasang"
"$PHP" artisan down --retry=60 || die "php artisan down gagal; belum ada yang diubah"
MAINT=1
for z in $ZIPS; do
  if unzip -oq "$RILIS/$z.zip" -d .; then echo "ok $z"; else echo "unzip $z gagal"; rollback; exit 1; fi
done
mkdir -p bootstrap/cache storage/framework/cache storage/framework/sessions storage/framework/views storage/logs
chmod -R ug+rwX bootstrap/cache storage/framework storage/logs
rm -f bootstrap/cache/*.php
fixperm && echo "izin dinormalkan (775/664)"

echo "== Uji boot di situs hidup"
"$PHP" -d display_errors=1 -d error_reporting=-1 artisan --version || { rollback; exit 1; }
"$PHP" -d display_errors=1 -d error_reporting=-1 artisan migrate:status > "$TMP_LIVE" 2>&1 || { tail -8 "$TMP_LIVE"; rollback; exit 1; }
echo "migrasi pending di situs hidup: $(grep -c Pending "$TMP_LIVE") (migrasi BELUM dijalankan oleh skrip ini)"
"$PHP" artisan optimize:clear > /dev/null 2>&1
"$PHP" artisan up
MAINT=0

echo "== HTTP"
for p in "" login build/manifest.json .env; do
  c=$(code "$p")
  echo "/$p -> $c"
  if [ "$p" = ".env" ]; then
    if [ "$c" = "200" ]; then echo "BAHAYA: /.env terbuka (200)"; rollback; exit 1; fi
  else
    case "$c" in 5??|000) rollback; exit 1 ;; esac
  fi
done
echo "== ERROR di log (waktu saja)"
LOG=$(ls -t storage/logs/laravel*.log 2>/dev/null | head -1)
if [ -n "$LOG" ]; then grep -oE '^\[[^]]+\] [a-z]+\.ERROR' "$LOG" | tail -3; else echo "(belum ada berkas log)"; fi
echo "== SELESAI: kode baru terpasang, migrasi BELUM dijalankan"
echo "Berikutnya (SOP-RILIS-CPANEL.md): uji manual, backup DB baru, migrate --pretend lalu --force, .htaccess, .env, version.txt."
