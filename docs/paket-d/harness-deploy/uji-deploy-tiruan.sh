#!/bin/bash
# Uji docs/deploy/deploy-lms.sh terhadap FOLDER TIRUAN (pola 10 Des 2026: public_html/<app>, salinan uji, cadangan,
# zip rilis). Tidak menyentuh produksi, jaringan, atau database: artisan dan curl yang dipakai adalah tiruan.
#
# Pemakaian:  bash docs/paket-d/harness-deploy/uji-deploy-tiruan.sh <folder-kerja-yang-belum-ada-atau-kosong>
# Keluaran:   baris "ok"/"GAGAL" per pernyataan, ringkasan, kode keluar 0 bila semua lulus.
# Yang TIDAK dibuktikan di sini: perilaku Apache/cPanel, izin berkas milik pengguna cPanel yang berbeda,
# dan PHP artisan asli (lihat bagian "uji dengan artefak nyata" di docs/paket-d/D9-BUKTI-RILIS.md).

W=${1:?pemakaian: $0 <folder-kerja>}
mkdir -p "$W" && [ -z "$(ls -A "$W")" ] || { echo "folder kerja harus kosong: $W"; exit 2; }
W=$(cd "$W" && pwd)
DEPLOY=${DEPLOY_LMS:-$(cd "$(dirname "$0")/../../deploy" && pwd)/deploy-lms.sh}   # DEPLOY_LMS: uji versi lain/mutan skrip
[ -f "$DEPLOY" ] || { echo "deploy-lms.sh tidak ditemukan: $DEPLOY"; exit 2; }
LULUS=0; GAGAL=0

cek() { # cek "<pernyataan>" <perintah...>
  local teks=$1; shift
  if "$@" > /dev/null 2>&1; then LULUS=$((LULUS + 1)); echo "  ok     $teks"; else GAGAL=$((GAGAL + 1)); echo "  GAGAL  $teks"; fi
}
berisi() { grep -q -- "$1" "$2"; }

# ---- artisan dan curl tiruan --------------------------------------------------------------------
mkdir -p "$W/bin"
cat > "$W/artisan.tiruan" <<'PHP'
<?php
// Artisan TIRUAN. Perilaku dikendalikan berkas di folder aplikasi, supaya tiap kasus bisa dibuat gagal sesuai kebutuhan.
$dir = __DIR__;
$cmd = $argv[1] ?? '';
$versi = trim((string) @file_get_contents("$dir/app/versi.txt"));
switch ($cmd) {
    case '--version':
        if (is_file("$dir/app/lambat")) { sleep(4); }
        if (is_file("$dir/app/rusak-boot")) { fwrite(STDERR, "Class \"ComposerAutoloaderInitdeadbeef\" not found\n"); exit(255); }
        echo "Laravel Framework tiruan ($versi)\n"; exit(0);
    case 'migrate:status':
        $n = (int) trim((string) @file_get_contents("$dir/database/pending.txt"));
        echo "  Ran?  Migration name\n";
        for ($i = 1; $i <= 3; $i++) { echo "  Ran   2026_01_0$i-dummy\n"; }
        for ($i = 1; $i <= $n; $i++) { echo "  Pending   2026_12_1$i-baru\n"; }
        exit(0);
    case 'down':
        if (is_file("$dir/app/down-gagal")) { fwrite(STDERR, "tidak bisa menulis storage/framework/down\n"); exit(1); }
        @mkdir("$dir/storage/framework", 0775, true); touch("$dir/storage/framework/down"); echo "mode pemeliharaan aktif\n"; exit(0);
    case 'up': @unlink("$dir/storage/framework/down"); echo "situs aktif\n"; exit(0);
    case 'optimize:clear': exit(0);
}
fwrite(STDERR, "perintah tiruan tak dikenal: $cmd\n"); exit(1);
PHP
cat > "$W/bin/curl" <<'SH'
#!/bin/bash
# curl TIRUAN untuk pola: curl -s -o /dev/null -m N -w '%{http_code}' URL
url="${@: -1}"; rest="${url#*://}"; path="${rest#*/}"
[ "$rest" = "$path" ] && path=""
kode=200
[ "$path" = ".env" ] && kode=403
[ -f "$MOCK_APP/app/http-sakit" ] && kode=500
for k in 500 502 503 000; do   # berkas app/http<kode> berisi daftar jalur yang dijawab dengan kode itu (000 = gagal tersambung)
  [ -f "$MOCK_APP/app/http$k" ] && grep -qxF -- "$path" "$MOCK_APP/app/http$k" && kode=$k
done
[ "$path" = ".env" ] && [ -f "$MOCK_APP/app/env-terbuka" ] && kode=200
printf '%s' "$kode"
SH
chmod +x "$W/bin/curl"
# tar TIRUAN: meneruskan ke tar asli, kecuali "tar xzf" (rollback) ketika TAR_GAGAL_XZF diisi.
TAR_ASLI=$(command -v tar)
cat > "$W/bin/tar" <<SH
#!/bin/bash
if [ -n "\${TAR_GAGAL_XZF:-}" ] && [ "\$1" = xzf ]; then echo "tar tiruan: gagal sesuai skenario" >&2; exit 2; fi
exec "$TAR_ASLI" "\$@"
SH
chmod +x "$W/bin/tar"

# ---- membangun satu kasus -----------------------------------------------------------------------
# Paket rilis: zip dibuat dengan umask 077 (berkas 600) seperti insiden 10 Des, supaya normalisasi izin ikut teruji.
buat_rilis() { # $1=folder rilis $2=varian: baik | rusak-boot | http500 | lambat | env-terbuka | bentrok
  local r=$1 v=$2 t; t=$(mktemp -d "$W/zip.XXXXXX")
  ( umask 077
    mkdir -p "$t/1/app" "$t/1/routes" "$t/1/database" "$t/2/vendor/composer" "$t/3/public/build/assets"
    cp "$W/artisan.tiruan" "$t/1/artisan"; echo BARU > "$t/1/app/versi.txt"; echo '<?php' > "$t/1/routes/web.php"
    echo 2 > "$t/1/database/pending.txt"; echo '# .htaccess root baru' > "$t/1/.htaccess"
    echo '<?php // autoload BARU' > "$t/2/vendor/autoload.php"; echo '<?php // autoload_real BARU' > "$t/2/vendor/composer/autoload_real.php"
    echo '{"baru":true}' > "$t/3/public/build/manifest.json"; echo 'x' > "$t/3/public/build/assets/baru.js"
    case "$v" in
      rusak-boot)   touch "$t/1/app/rusak-boot" ;;
      http500)      echo login > "$t/1/app/http500" ;;
      http502)      echo login > "$t/1/app/http502" ;;
      http503)      echo login > "$t/1/app/http503" ;;
      http000)      echo login > "$t/1/app/http000" ;;
      lambat)       touch "$t/1/app/lambat" ;;
      env-terbuka)  touch "$t/1/app/env-terbuka" ;;
      bentrok)      rm -rf "$t/3"; mkdir "$t/3"; echo "bukan folder" > "$t/3/public" ;;
    esac
    mkdir -p "$r"
    ( cd "$t/1" && zip -Xqr "$r/1-app-kode.zip" . ) && ( cd "$t/2" && zip -Xqr "$r/2-vendor-baru.zip" . ) && ( cd "$t/3" && zip -Xqr "$r/3-public-aset.zip" . )
  )
  rm -rf "$t"
}

siapkan() { # $1=nama kasus $2=varian rilis hidup $3=jumlah pending di salinan uji ; menetapkan H APP STG R
  local k=$1 v=$2 pend=$3
  H="$W/home-$k"; APP="$H/public_html/lms.trilogikaedutama.id"; STG="$H/stg-t1"; R="$H/rilis-t1"
  mkdir -p "$APP"/{app,routes,database,public/build/assets,vendor/composer,storage/app,storage/logs,storage/framework,bootstrap/cache}
  cp "$W/artisan.tiruan" "$APP/artisan"; echo LAMA > "$APP/app/versi.txt"; echo 0 > "$APP/database/pending.txt"
  echo '<?php // autoload LAMA' > "$APP/vendor/autoload.php"; echo '{"lama":true}' > "$APP/public/build/manifest.json"
  echo '# .htaccess root lama' > "$APP/.htaccess"; echo '<?php // cache' > "$APP/bootstrap/cache/packages.php"
  echo "data peserta (harus selamat)" > "$APP/storage/app/data-peserta.txt"; chmod 600 "$APP/storage/app/data-peserta.txt"
  echo "APP_KEY=rahasia-tiruan" > "$APP/.env"   # izin 600 ditetapkan SESUDAH normalisasi di bawah
  echo "[2026-12-09 10:00:00] production.ERROR: galat lama" > "$APP/storage/logs/laravel-2026-12-09.log"
  find "$APP" -path "$APP/storage/app" -prune -o -type d -exec chmod 755 {} + ; find "$APP" -path "$APP/storage/app" -prune -o -type f -exec chmod 644 {} +
  chmod 600 "$APP/.env"
  # cadangan kode (tanpa storage/app dan storage/logs, seperti 10 Des) dan cadangan DB
  tar czf "$H/backup-pra-t1-20261210-0826.tar.gz" -C "$APP" --exclude=./storage/app --exclude=./storage/logs .
  printf -- '-- dump\n-- Dump completed on 2026-12-10  8:26:00\n' | gzip > "$H/backup-db-pra-t1-20261210-0826.sql.gz"
  echo 20261210-0826 > "$H/rilis-tag.txt"
  buat_rilis "$R" "$v"
  # salinan uji: kode lama + rilis BAIK (gate membaca migrate:status dari sini)
  cp -a "$APP" "$STG"; rm -rf "$STG/storage/app"
  local rb="$W/rilis-baik-$k"; buat_rilis "$rb" baik
  for z in 1-app-kode 2-vendor-baru 3-public-aset; do unzip -oq "$rb/$z.zip" -d "$STG"; done
  echo "$pend" > "$STG/database/pending.txt"
  export HOME="$H" MOCK_APP="$APP" PATH="$W/bin:$ORIG_PATH"
}
ORIG_PATH=$PATH
deploy() { ( umask 077; bash "$DEPLOY" t1 "$@" ) > "$H/keluaran.txt" 2>&1; echo $? > "$H/rc"; }
rc() { cat "$H/rc"; }
tak_diubah() { grep -q LAMA "$APP/app/versi.txt" && [ ! -e "$APP/storage/framework/down" ] && grep -q 'LAMA' "$APP/vendor/autoload.php" && [ "$(cat "$APP/storage/app/data-peserta.txt")" = "data peserta (harus selamat)" ]; }

# deploy_di: seperti deploy, tetapi dijalankan DARI folder HOME tiruan (jalur relatif dibaca terhadap folder ini).
deploy_di() { ( cd "$H" && umask 077 && bash "$DEPLOY" t1 "$@" ) > "$H/keluaran.txt" 2>&1; echo $? > "$H/rc"; }
semua_664_775() { test "$(find "$APP" \( -path "$APP/storage/app" -o -path "$APP/.env" \) -prune -o \( -type f ! -perm 664 -o -type d ! -perm 775 \) -print | wc -l)" = 0; }

# ---- kasus --------------------------------------------------------------------------------------
echo "== A. jalur sukses (2 migrasi pending dibaca di salinan uji, 0 dijalankan)"
siapkan A baik 2; deploy --pending 2
cek "kode keluar 0" test "$(rc)" = 0
cek "versi.txt = BARU, vendor/autoload.php baru ikut terpasang" bash -c "grep -q BARU '$APP/app/versi.txt' && grep -q 'autoload BARU' '$APP/vendor/autoload.php' && test -f '$APP/vendor/composer/autoload_real.php'"
cek "aset public baru terpasang" test -f "$APP/public/build/assets/baru.js"
cek "storage/app selamat dan izin aslinya (600) tidak disentuh" bash -c "test \"\$(cat '$APP/storage/app/data-peserta.txt')\" = 'data peserta (harus selamat)' && test \"\$(stat -c %a '$APP/storage/app/data-peserta.txt')\" = 600"
cek "log lama selamat" test -f "$APP/storage/logs/laravel-2026-12-09.log"
cek "mode pemeliharaan sudah dicabut" test ! -e "$APP/storage/framework/down"
cek "umask 077 + zip 600: semua berkas 664 dan folder 775 (di luar storage/app dan .env)" bash -c "test \"\$(find '$APP' \\( -path '$APP/storage/app' -o -path '$APP/.env' \\) -prune -o \\( -type f ! -perm 664 -o -type d ! -perm 775 \\) -print | wc -l)\" = 0"
cek ".env tetap berizin 600 (tidak dilonggarkan jadi 664)" test "$(stat -c %a "$APP/.env")" = 600
cek "cache bootstrap lama dihapus" test ! -e "$APP/bootstrap/cache/packages.php"
cek "keluaran memuat SELESAI dan jumlah pending hidup" bash -c "grep -q 'SELESAI' '$H/keluaran.txt' && grep -q 'pending di situs hidup: 2' '$H/keluaran.txt'"
cek "galat log lama dilaporkan dari laravel-*.log (LOG_STACK=daily)" berisi "production.ERROR" "$H/keluaran.txt"

echo "== B. gagal boot setelah pemasangan (vendor/autoload.php tak cocok seperti 10 Des) -> rollback otomatis"
siapkan B rusak-boot 2; deploy --pending 2
cek "kode keluar 1" test "$(rc)" = 1
cek "ROLLBACK dijalankan" berisi "ROLLBACK" "$H/keluaran.txt"
cek "kode lama pulih, situs tidak tertinggal dalam mode pemeliharaan, data utuh" tak_diubah
cek ".env tetap berizin 600 setelah rollback" test "$(stat -c %a "$APP/.env")" = 600
cek "sesudah rollback: cache bootstrap kosong (cadangan membawa packages.php lama, harus dihapus)" bash -c "test \"\$(ls '$APP'/bootstrap/cache/*.php 2>/dev/null | wc -l)\" = 0"
cek "sesudah rollback: izin dinormalkan (umask 077 + tar xzf menghasilkan 600/700 bila fixperm dilewati)" semua_664_775

echo "== C. HTTP 500 pada /login setelah pasang -> rollback otomatis"
siapkan C http500 2; deploy --pending 2
cek "kode keluar 1" test "$(rc)" = 1
cek "/login -> 500 terlihat dan rollback dijalankan" bash -c "grep -q '/login -> 500' '$H/keluaran.txt' && grep -q ROLLBACK '$H/keluaran.txt'"
cek "kode lama pulih" tak_diubah

echo "== D. unzip gagal di tengah pemasangan (zip utuh tetapi bentrok dengan folder) -> rollback otomatis"
siapkan D bentrok 2; deploy --pending 2
cek "kode keluar 1" test "$(rc)" = 1
cek "unzip gagal dilaporkan lalu ROLLBACK" bash -c "grep -q 'unzip 3-public-aset gagal' '$H/keluaran.txt' && grep -q ROLLBACK '$H/keluaran.txt'"
cek "kode lama pulih walau zip 1 dan 2 sudah terlanjur diekstrak" tak_diubah

echo "== E. gate: situs sekarang tidak sehat -> berhenti sebelum menyentuh apa pun"
siapkan E baik 2; touch "$APP/app/http-sakit"; deploy --pending 2
cek "kode keluar 1 dan pesan BERHENTI" bash -c "test \"\$(cat '$H/rc')\" = 1 && grep -q 'BERHENTI: situs saat ini tidak sehat' '$H/keluaran.txt'"
cek "tidak masuk mode pemeliharaan, versi tetap LAMA" bash -c "grep -q LAMA '$APP/app/versi.txt' && test ! -e '$APP/storage/framework/down'"

echo "== F. gate: jumlah migrasi pending di salinan uji tidak sesuai harapan -> berhenti"
siapkan F baik 3; deploy --pending 2
cek "kode keluar 1 dan pesan BERHENTI" bash -c "test \"\$(cat '$H/rc')\" = 1 && grep -q 'BERHENTI: jumlah pending bukan 2' '$H/keluaran.txt'"
cek "tidak ada yang diubah" tak_diubah

echo "== G. gate: cadangan hilang / zip hilang / zip rusak -> berhenti"
siapkan G baik 2; rm "$H/backup-pra-t1-20261210-0826.tar.gz"; deploy --pending 2
cek "tanpa cadangan kode: BERHENTI" bash -c "grep -q 'BERHENTI: backup kode tidak ada' '$H/keluaran.txt'"
siapkan G2 baik 2; rm "$R/2-vendor-baru.zip"; deploy --pending 2
cek "tanpa zip vendor: BERHENTI" bash -c "grep -q 'BERHENTI: 2-vendor-baru.zip tidak ada' '$H/keluaran.txt'"
siapkan G3 baik 2; head -c 300 "$R/1-app-kode.zip" > "$R/x" && mv "$R/x" "$R/1-app-kode.zip"; deploy --pending 2
cek "zip terpotong: BERHENTI sebelum down" bash -c "grep -q 'BERHENTI: 1-app-kode.zip rusak' '$H/keluaran.txt'"
cek "kode lama tetap" tak_diubah
siapkan G4 baik 2; rm "$H/backup-db-pra-t1-20261210-0826.sql.gz"; deploy --pending 2
cek "tanpa cadangan database: BERHENTI dan tidak ada yang diubah" bash -c "grep -q 'BERHENTI: backup database tidak ada' '$H/keluaran.txt'" 
cek "kode lama tetap (tanpa cadangan DB)" tak_diubah
siapkan G5 baik 2; echo "ini bukan gzip" > "$H/backup-db-pra-t1-20261210-0826.sql.gz"; deploy --pending 2
cek "cadangan database bukan gzip: BERHENTI dan tidak ada yang diubah" bash -c "grep -q 'BERHENTI: backup database rusak' '$H/keluaran.txt'"
cek "kode lama tetap (cadangan DB rusak)" tak_diubah

echo "== H. skrip dihentikan (SIGTERM) di tengah pemasangan -> rollback otomatis lewat trap"
siapkan H lambat 2
( umask 077; bash "$DEPLOY" t1 --pending 2 > "$H/keluaran.txt" 2>&1; echo $? > "$H/rc" ) &
sleep 2; pkill -TERM -f "deploy-lms.sh t1 --pending 2" ; wait
cek "kode keluar 143 dan pesan rollback otomatis" bash -c "test \"\$(cat '$H/rc')\" = 143 && grep -q 'rollback otomatis' '$H/keluaran.txt'"
cek "kode lama pulih, tidak tertinggal dalam mode pemeliharaan" tak_diubah

echo "== I. /.env menjawab 200 setelah pasang -> rollback"
siapkan I env-terbuka 2; deploy --pending 2
cek "BAHAYA terlihat dan kode keluar 1" bash -c "test \"\$(cat '$H/rc')\" = 1 && grep -q 'BAHAYA: /.env terbuka' '$H/keluaran.txt'"
cek "kode lama pulih" tak_diubah

echo "== J. --cek-saja: semua gate dijalankan, tidak ada yang diubah"
siapkan J baik 2; deploy --pending 2 --cek-saja
cek "kode keluar 0 dan pesan --cek-saja" bash -c "test \"\$(cat '$H/rc')\" = 0 && grep -q 'semua gate lulus' '$H/keluaran.txt'"
cek "tidak ada yang diubah" tak_diubah

echo "== K. argumen salah"
siapkan K baik 2
( umask 077; bash "$DEPLOY" > "$H/k1.txt" 2>&1 ); r1=$?
( umask 077; bash "$DEPLOY" '../x' > "$H/k2.txt" 2>&1 ); r2=$?
( umask 077; bash "$DEPLOY" t1 --pending abc > "$H/k3.txt" 2>&1 ); r3=$?
( umask 077; bash "$DEPLOY" t1 --zip '../../etc/passwd' > "$H/k4.txt" 2>&1 ); r4=$?
cek "tanpa versi, versi '../x', --pending abc, --zip berbahaya: semuanya kode keluar 2" test "$r1$r2$r3$r4" = 2222
cek "tidak ada yang diubah" tak_diubah
( umask 077; bash "$DEPLOY" t1 --pending 2 --zip '' > "$H/k5.txt" 2>&1 ); r5=$?
( umask 077; cd "$H" && bash "$DEPLOY" t1 --pending 2 --zip '*' > "$H/k6.txt" 2>&1 ); r6=$?
( umask 077; bash "$DEPLOY" t1 --pending 2 --zip 1-app-kode --zip '' > "$H/k7.txt" 2>&1 ); r7=$?
cek "--zip '' (nol zip dipasang, dulu tetap SELESAI), --zip '*' (glob), dan --zip kosong sesudah zip sah: kode keluar 2" test "$r5$r6$r7" = 222
cek "--zip kosong ditolak dengan pesan GALAT, tidak sampai masuk mode pemeliharaan" bash -c "grep -q 'GALAT: nama zip tidak sah' '$H/k5.txt' && ! grep -q SELESAI '$H/k5.txt' && test ! -e '$APP/storage/framework/down'"
cek "tidak ada yang diubah (setelah --zip kosong dan glob)" tak_diubah

echo "== L. php artisan down gagal -> berhenti sebelum mengubah apa pun"
siapkan L baik 2; touch "$APP/app/down-gagal"; deploy --pending 2
cek "kode keluar 1 dan pesan BERHENTI" bash -c "test \"\$(cat '$H/rc')\" = 1 && grep -q 'BERHENTI: php artisan down gagal' '$H/keluaran.txt'"
cek "tidak ada yang diubah" tak_diubah

echo "== M. cadangan kode berupa gzip sah tetapi bukan tar -> berhenti (gzip -t saja tidak cukup)"
# Isi dibuat 4096 byte: GNU tar membiarkan masukan yang lebih pendek dari satu blok (512 byte) tanpa galat.
siapkan M baik 2; yes "bukan tar" | head -c 4096 | gzip > "$H/backup-pra-t1-20261210-0826.tar.gz"; deploy --pending 2
cek "kode keluar 1 dan pesan BERHENTI cadangan rusak" bash -c "test \"\$(cat '$H/rc')\" = 1 && grep -q 'BERHENTI: backup kode rusak' '$H/keluaran.txt'"
cek "tidak ada yang diubah" tak_diubah

echo "== N. rollback itu sendiri gagal (tar xzf gagal) -> dilaporkan terang-terangan, bukan 'selesai'"
siapkan N http500 2; TAR_GAGAL_XZF=1 deploy --pending 2
cek "kode keluar 1, ROLLBACK GAGAL tercetak, 'rollback selesai' TIDAK tercetak" bash -c "test \"\$(cat '$H/rc')\" = 1 && grep -q 'ROLLBACK GAGAL' '$H/keluaran.txt' && ! grep -q 'rollback selesai' '$H/keluaran.txt'"
cek "rollback gagal pun tidak meninggalkan situs dalam mode pemeliharaan (artisan up tetap dijalankan)" test ! -e "$APP/storage/framework/down"

echo "== O. jalur RELATIF (--app/--rilis/--uji) dibaca terhadap folder tempat skrip dijalankan, bukan folder aplikasi"
siapkan O baik 2; deploy_di --pending 2 --app public_html/lms.trilogikaedutama.id --rilis rilis-t1 --uji stg-t1
cek "kode keluar 0, SELESAI, tanpa galat 'cd:' atau 'No such file'" bash -c "test \"\$(cat '$H/rc')\" = 0 && grep -q SELESAI '$H/keluaran.txt' && ! grep -qE 'cd:|No such file' '$H/keluaran.txt'"
cek "normalisasi izin BENAR-BENAR berjalan: pesan tercetak dan semua berkas 664/775 walau zip 600 dan umask 077" bash -c "grep -q 'izin dinormalkan' '$H/keluaran.txt'" 
cek "izin 664/775 di seluruh aplikasi (jalur relatif)" semua_664_775
cek ".env tetap 600" test "$(stat -c %a "$APP/.env")" = 600
cek "versi.txt = BARU" grep -q BARU "$APP/app/versi.txt"

echo "== O2. jalur relatif + HTTP 500 -> rollback otomatis harus BERHASIL (dulu: tar ... Cannot open, ROLLBACK GAGAL)"
siapkan O2 http500 2; deploy_di --pending 2 --app public_html/lms.trilogikaedutama.id --rilis rilis-t1 --uji stg-t1
cek "kode keluar 1, rollback selesai, ROLLBACK GAGAL tidak tercetak" bash -c "test \"\$(cat '$H/rc')\" = 1 && grep -q 'rollback selesai' '$H/keluaran.txt' && ! grep -q 'ROLLBACK GAGAL' '$H/keluaran.txt'"
cek "kode lama pulih" tak_diubah
cek "izin dinormalkan sesudah rollback" semua_664_775

echo "== O3. jalur relatif yang tidak ada -> pesan jelas sebelum menyentuh apa pun"
siapkan O3 baik 2; deploy_di --pending 2 --app public_html/tidak-ada
cek "BERHENTI karena folder tidak ada (jalur mutlak dicetak), tidak ada yang diubah" bash -c "test \"\$(cat '$H/rc')\" = 1 && grep -q 'BERHENTI: folder aplikasi tidak ada: $H/public_html/tidak-ada' '$H/keluaran.txt'"
cek "kode lama tetap" tak_diubah

echo "== P. HTTP 503 dan koneksi gagal (000) pada /login juga memicu rollback otomatis"
siapkan P http503 2; deploy --pending 2
cek "503: kode keluar 1, '/login -> 503' terlihat, rollback selesai" bash -c "test \"\$(cat '$H/rc')\" = 1 && grep -q '/login -> 503' '$H/keluaran.txt' && grep -q 'rollback selesai' '$H/keluaran.txt'"
cek "503: kode lama pulih" tak_diubah
siapkan P2 http000 2; deploy --pending 2
cek "000: kode keluar 1, '/login -> 000' terlihat, rollback selesai" bash -c "test \"\$(cat '$H/rc')\" = 1 && grep -q '/login -> 000' '$H/keluaran.txt' && grep -q 'rollback selesai' '$H/keluaran.txt'"
cek "000: kode lama pulih" tak_diubah
siapkan P3 http502 2; deploy --pending 2
cek "502: kode keluar 1, rollback selesai, kode lama pulih" bash -c "test \"\$(cat '$H/rc')\" = 1 && grep -q '/login -> 502' '$H/keluaran.txt' && grep -q 'rollback selesai' '$H/keluaran.txt'" 
cek "502: kode lama pulih" tak_diubah

echo
echo "Ringkasan: $LULUS lulus, $GAGAL gagal"
[ "$GAGAL" = 0 ]
