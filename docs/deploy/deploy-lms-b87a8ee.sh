#!/bin/bash
# Deploy LMS b87a8ee: pasang kode baru TANPA migrasi. Rollback otomatis bila gagal.
umask 022   # penting: jangan sampai berkas hasil ekstrak menjadi 600/700
APP="$HOME/public_html/lms.trilogikaedutama.id"
R="$HOME/rilis-20261210"
STG="$HOME/stg-b87a8ee"
D=$(cat "$HOME/rilis-tag.txt" 2>/dev/null)
BK="$HOME/backup-pra-b87a8ee-$D.tar.gz"

fixperm() { ( cd "$APP" && find . -path ./storage/app -prune -o -type d -exec chmod 775 {} + && find . -path ./storage/app -prune -o -type f -exec chmod 664 {} + ); }
code() { curl -s -o /dev/null -m 25 -w '%{http_code}' "https://lms.trilogikaedutama.id/$1"; }
die() { echo "BERHENTI: $*"; exit 1; }
rollback() {
  echo ">>> ROLLBACK ke versi lama"
  tar xzf "$BK" -C "$APP" && rm -f "$APP"/bootstrap/cache/*.php
  fixperm
  (cd "$APP" && php artisan up)
  echo ">>> rollback selesai"
}

[ -n "$D" ] || die "rilis-tag.txt kosong"
[ -s "$BK" ] || die "backup kode tidak ada: $BK"
[ -s "$HOME/backup-db-pra-b87a8ee-$D.sql.gz" ] || die "backup database tidak ada"
for z in 1-app-kode 2-vendor-baru 2b-vendor-autoload 3-public-aset; do
  [ -s "$R/$z.zip" ] || die "$z.zip tidak ada di $R"
done
cd "$APP" || die "folder aplikasi tidak ada"
c0=$(code ""); echo "situs sekarang: / -> $c0"
case "$c0" in 200|301|302) ;; *) die "situs saat ini tidak sehat (kode $c0); pulihkan dulu";; esac

echo "== Gate: salinan uji harus sehat"
( cd "$STG" && php artisan migrate:status > /tmp/stg-ms.txt 2>&1 ) || { tail -8 /tmp/stg-ms.txt; die "salinan uji error"; }
n=$(grep -c Pending /tmp/stg-ms.txt)
echo "migrasi pending di uji: $n (harus 2)"
[ "$n" = "2" ] || die "jumlah pending bukan 2"

echo "== Pasang"
php artisan down --retry=60
for z in 1-app-kode 2-vendor-baru 2b-vendor-autoload 3-public-aset; do
  if unzip -oq "$R/$z.zip" -d .; then echo "ok $z"; else echo "unzip $z gagal"; rollback; exit 1; fi
done
mkdir -p bootstrap/cache storage/framework/cache storage/framework/sessions storage/framework/views storage/logs
chmod -R ug+rwX bootstrap/cache storage/framework storage/logs
rm -f bootstrap/cache/*.php
fixperm && echo "izin dinormalkan (775/664)"

echo "== Uji boot di situs hidup"
php -d display_errors=1 -d error_reporting=-1 artisan --version || { rollback; exit 1; }
php -d display_errors=1 -d error_reporting=-1 artisan migrate:status > /tmp/live-ms.txt 2>&1 || { tail -8 /tmp/live-ms.txt; rollback; exit 1; }
php artisan optimize:clear > /dev/null 2>&1
php artisan up

echo "== HTTP"
for p in "" login build/manifest.json .env; do
  c=$(code "$p")
  echo "/$p -> $c"
  if [ "$p" != ".env" ] && [ "$c" = "500" ]; then rollback; exit 1; fi
done
echo "== ERROR di log (waktu saja)"
grep -oE '^\[[^]]+\] [a-z]+\.ERROR' storage/logs/laravel.log | tail -3
echo "== SELESAI: kode baru terpasang, migrasi BELUM dijalankan"
