#!/usr/bin/env bash
# jalankan-rilis.sh: SATU perintah untuk seluruh rilis LMS di cPanel, berhenti sendiri pada pemeriksaan pertama yang gagal.
#
# Membungkus langkah baku docs/SOP-RILIS-CPANEL.md (backup-lms.sh, salinan uji, deploy-lms.sh) supaya tidak perlu
# menyalin belasan perintah satu per satu. Situs hidup baru disentuh setelah semua pemeriksaan baca-saja lolos DAN
# operator mengetik "ya". deploy-lms.sh tetap yang memasang kode (dengan rollback otomatis bila gagal).
#
# Pemakaian (dari folder home, setelah paket diekstrak ke ~/rilis-<versi>/):
#   bash ~/rilis-<versi>/jalankan-rilis.sh <versi> [--hapus-aset-lama] [--ya]
#
#   --hapus-aset-lama  sesudah deploy, hapus berkas public/build/assets yang tidak tercantum di manifest.json.
#                      Pakai HANYA bila catatan rilis mengizinkan (rilis yang mengganti aset biasanya meminta aset lama
#                      dibiarkan satu rilis supaya halaman yang sedang terbuka tidak rusak).
#   --ya               lewati pertanyaan konfirmasi (untuk uji otomatis; jangan dipakai di produksi).
#
# Migrasi: bila ~/rilis-<versi>/0-migrasi-dulu.zip ada, migrasinya dijalankan LEBIH DULU (kode lama masih hidup),
# dengan pemeriksaan jumlah tertunda dan --pretend (tidak boleh ada drop/truncate/delete from/rename).
#
# Variabel lingkungan: LMS_APP (folder aplikasi), LMS_URL (alamat situs), PHP_BIN (bawaan php).
# Semua keluaran juga ditulis ke ~/rilis-<versi>.log. Tidak mencetak isi .env atau kata sandi.

set -Eeuo pipefail
umask 022

VERSI=${1:-}
HAPUS_ASET=0
TANPA_TANYA=0
shift || true
for a in "$@"; do
  case "$a" in
    --hapus-aset-lama) HAPUS_ASET=1 ;;
    --ya) TANPA_TANYA=1 ;;
    *) echo "GALAT: opsi tidak dikenal: $a" >&2; exit 2 ;;
  esac
done
[[ "$VERSI" =~ ^[0-9a-f]{7,40}$ ]] || { echo "Pakai: bash jalankan-rilis.sh <versi 7 karakter> [--hapus-aset-lama]" >&2; exit 2; }

APP=${LMS_APP:-$HOME/public_html/lms.trilogikaedutama.id}
URL=${LMS_URL:-https://lms.trilogikaedutama.id}
PHP=${PHP_BIN:-php}
RILIS=$HOME/rilis-$VERSI
STG=$HOME/stg-$VERSI
LOG=$HOME/rilis-$VERSI.log

# Salin semua keluaran ke $LOG. Tanpa process substitution (>(tee ...)): hosting cPanel tanpa /dev/fd menolaknya.
# Skrip menjalankan dirinya sendiri sekali lagi lewat pipa ke tee; stdin tetap terminal, jadi pertanyaan "ya" tetap bisa dijawab.
if [ -z "${JALANKAN_RILIS_DALAM:-}" ]; then
  JALANKAN_RILIS_DALAM=1 bash "$0" "$VERSI" "$@" 2>&1 | tee -a "$LOG"
  exit "${PIPESTATUS[0]}"
fi
echo
echo "================ jalankan-rilis.sh $VERSI  $(date '+%Y-%m-%d %H:%M %Z')"

tahap() { printf '\n== %s\n' "$*"; }
ok() { printf '   OK   %s\n' "$*"; }
henti() { printf '\n   BERHENTI: %s\n   Situs hidup %s. Kirim isi %s ke developer.\n' "$1" "${2:-TIDAK diubah}" "$LOG"; exit 1; }
kode() { curl -s -o /dev/null -m 25 -w '%{http_code}' "$URL/$1"; }
pending() { (cd "$1" && "$PHP" artisan migrate:status 2>&1 | grep -c Pending || true); }

# ---- 1. Paket ------------------------------------------------------------------------------------
tahap "1. Periksa paket ($RILIS)"
[ -d "$RILIS" ] || henti "folder paket tidak ada: $RILIS"
for f in 1-app-kode.zip 2-vendor-baru.zip 3-public-aset.zip version.txt SHA256SUMS; do
  [ -s "$RILIS/$f" ] || henti "berkas paket tidak ada: $f"
done
(cd "$RILIS" && sha256sum -c --quiet SHA256SUMS) || henti "sidik jari paket tidak cocok (unggahan terpotong?): unggah ulang paket"
ok "sidik jari 5 berkas cocok"
[ "$(tr -d '[:space:]' < "$RILIS/version.txt")" = "$VERSI" ] || henti "version.txt paket = $(cat "$RILIS/version.txt"), bukan $VERSI: paket salah"
ok "paket berisi versi $VERSI"
for s in deploy-lms.sh backup-lms.sh validasi-env.php; do
  [ -s "$RILIS/$s" ] && cp "$RILIS/$s" "$HOME/$s"
done
[ -s "$HOME/deploy-lms.sh" ] && [ -s "$HOME/backup-lms.sh" ] || henti "deploy-lms.sh atau backup-lms.sh tidak ada di ~/ maupun paket"
ok "skrip deploy dan backup siap di ~/"

# ---- 2. Kondisi situs (baca saja) ---------------------------------------------------------------
tahap "2. Kondisi situs (baca saja)"
[ -f "$APP/artisan" ] || henti "folder aplikasi tidak ada: $APP"
SEKARANG=$(tr -d '[:space:]' < "$APP/public/version.txt" 2>/dev/null || echo "?")
echo "   versi berjalan: $SEKARANG"
[ "$SEKARANG" != "$VERSI" ] || henti "situs sudah menjalankan $VERSI"
"$PHP" -v | head -1 | sed 's/^/   /'
P0=$(pending "$APP")
[ "$P0" = "0" ] || henti "ada $P0 migrasi tertunda yang tidak dikenal di situs hidup"
ok "migrasi tertunda di situs: 0"
C0=$(kode "")
[ "$C0" = "200" ] || henti "situs tidak sehat sebelum rilis (kode $C0)"
ok "situs menjawab 200"
BEBAS=$(df -Pm "$HOME" | awk 'NR==2 {print $4}')
echo "   ruang bebas partisi (bukan kuota akun): ${BEBAS} MB"

MIGRASI=0
if [ -s "$RILIS/0-migrasi-dulu.zip" ]; then
  # Hanya migrasi yang BELUM ada di server dihitung: paket yang dibangun dari versi lebih lama daripada yang terpasang
  # (mis. rilis sebelumnya sudah membawa migrasi yang sama) tidak boleh membuat jumlah tertunda tampak salah.
  TOTAL=0
  for m in $(unzip -Z1 "$RILIS/0-migrasi-dulu.zip" | grep '\.php$' || true); do
    TOTAL=$((TOTAL + 1))
    [ -f "$APP/database/migrations/$m" ] || MIGRASI=$((MIGRASI + 1))
  done
  echo "   paket membawa $TOTAL migrasi: $MIGRASI baru (dijalankan SEBELUM kode), $((TOTAL - MIGRASI)) sudah ada di server"
fi

# ---- 3. Cadangan ---------------------------------------------------------------------------------
tahap "3. Cadangan kode dan database"
bash "$HOME/backup-lms.sh" "$VERSI" || henti "backup gagal (cek kuota disk)"
TAG=$(cat "$HOME/rilis-tag.txt")
ok "cadangan tag $TAG"

# ---- 4. Konfirmasi -------------------------------------------------------------------------------
tahap "4. Siap mengubah situs hidup"
echo "   $SEKARANG -> $VERSI | migrasi: $MIGRASI | hapus aset lama: $([ $HAPUS_ASET = 1 ] && echo ya || echo tidak)"
if [ "$TANPA_TANYA" != 1 ]; then
  read -r -p "   Ketik ya untuk lanjut: " JAWAB
  [ "$JAWAB" = "ya" ] || henti "dibatalkan operator"
fi

# ---- 5. Migrasi lebih dulu (bila ada) ------------------------------------------------------------
if [ "$MIGRASI" -gt 0 ]; then
  tahap "5. Migrasi (kode lama masih berjalan)"
  unzip -oq "$RILIS/0-migrasi-dulu.zip" -d "$APP/database/migrations"
  P1=$(pending "$APP")
  [ "$P1" = "$MIGRASI" ] || henti "migrasi tertunda $P1, seharusnya $MIGRASI" "TIDAK diubah (hanya berkas migrasi tersalin)"
  (cd "$APP" && "$PHP" artisan migrate --pretend --force > "$HOME/migrate-pretend-$VERSI.txt" 2>&1) || henti "migrate --pretend gagal" "TIDAK diubah (hanya berkas migrasi tersalin)"
  # --force hanya melewati pertanyaan "Are you sure?" produksi (tanpa itu perintah menunggu jawaban yang tidak terlihat,
  # karena keluarannya dialihkan ke berkas); --pretend tetap hanya mencetak SQL. Simulasi yang batal tidak boleh lolos.
  if grep -qiE 'cancelled|are you sure' "$HOME/migrate-pretend-$VERSI.txt"; then
    henti "migrate --pretend tidak berjalan (dibatalkan)" "TIDAK diubah (hanya berkas migrasi tersalin)"
  fi
  BAHAYA=$(grep -ciE 'drop (table|column)|truncate|delete from|rename ' "$HOME/migrate-pretend-$VERSI.txt" || true)
  [ "$BAHAYA" = "0" ] || henti "--pretend memuat $BAHAYA operasi drop/truncate/delete/rename (lihat ~/migrate-pretend-$VERSI.txt)" "TIDAK diubah (hanya berkas migrasi tersalin)"
  ok "simulasi: $MIGRASI migrasi, 0 operasi berbahaya"
  (cd "$APP" && "$PHP" artisan migrate --force) || henti "migrate --force gagal" "MUNGKIN SEBAGIAN TERMIGRASI (kode lama masih berjalan)"
  [ "$(pending "$APP")" = "0" ] || henti "masih ada migrasi tertunda sesudah migrate" "SUDAH termigrasi sebagian"
  [ "$(kode "")" = "200" ] || henti "situs tidak 200 sesudah migrasi" "SUDAH termigrasi (kode lama)"
  ok "migrasi selesai, situs 200 dengan kode lama"
else
  tahap "5. Migrasi: tidak ada di rilis ini"
fi

# ---- 6. Salinan uji ------------------------------------------------------------------------------
tahap "6. Salinan uji ($STG)"
rm -rf "$STG" && mkdir "$STG"
tar -C "$APP" --exclude=./storage/app --exclude=./storage/logs -cf - . | tar -C "$STG" -xf -
for z in 1-app-kode 2-vendor-baru 3-public-aset; do unzip -oq "$RILIS/$z.zip" -d "$STG"; done
mkdir -p "$STG"/bootstrap/cache "$STG"/storage/framework/{cache,sessions,views} "$STG"/storage/logs
rm -f "$STG"/bootstrap/cache/*.php
(cd "$STG" && "$PHP" artisan --version) | sed 's/^/   /' || henti "salinan uji tidak bisa boot" "$([ "$MIGRASI" -gt 0 ] && echo 'SUDAH termigrasi, kode lama masih berjalan' || echo 'TIDAK diubah')"
[ "$(pending "$STG")" = "0" ] || henti "salinan uji punya migrasi tertunda" "$([ "$MIGRASI" -gt 0 ] && echo 'SUDAH termigrasi, kode lama masih berjalan' || echo 'TIDAK diubah')"
ok "salinan uji boot, 0 migrasi tertunda"

# ---- 7. Pasang kode ------------------------------------------------------------------------------
tahap "7. Pasang kode (deploy-lms.sh, rollback otomatis bila gagal)"
(cd "$HOME" && bash "$HOME/deploy-lms.sh" "$VERSI" --pending 0 --cek-saja) || henti "gate deploy-lms.sh gagal" "TIDAK diubah oleh deploy"
(cd "$HOME" && bash "$HOME/deploy-lms.sh" "$VERSI" --pending 0) || henti "deploy-lms.sh gagal (lihat ROLLBACK di atas)" "DIKEMBALIKAN ke kode lama oleh rollback otomatis (periksa!)"
ok "kode $VERSI terpasang"

# ---- 8. Penanda versi dan aset lama ---------------------------------------------------------------
tahap "8. Penanda versi"
cp "$RILIS/version.txt" "$APP/public/version.txt"
DILAYANI=$(curl -s -m 25 "$URL/version.txt" | tr -d '[:space:]')
[ "$DILAYANI" = "$VERSI" ] || henti "version.txt yang dilayani = '$DILAYANI'" "SUDAH memakai kode baru"
ok "version.txt = $VERSI"
if [ "$HAPUS_ASET" = 1 ]; then
  ASET="$APP/public/build/assets"
  if [ -s "$APP/public/build/manifest.json" ] && [ -d "$ASET" ]; then
    n=0
    for f in "$ASET"/*; do
      b=$(basename "$f")
      grep -qF -- "\"assets/$b\"" "$APP/public/build/manifest.json" || { rm -f -- "$f"; echo "   dihapus: $b"; n=$((n + 1)); }
    done
    ok "aset lama dihapus: $n; aset aktif tersisa: $(ls "$ASET" | wc -l)"
  fi
fi

# ---- 9. Kesehatan dan bersih-bersih ---------------------------------------------------------------
tahap "9. Kesehatan"
for p in "" login build/manifest.json .env; do printf '   /%s -> %s\n' "$p" "$(kode "$p")"; done
(cd "$APP" && "$PHP" artisan midtrans:check 2>&1 | grep -E '^HASIL' | sed 's/^/   /') || true
(cd "$APP" && "$PHP" artisan queue:summary 2>&1 | grep -E '^STATUS' | sed 's/^/   /') || true
LOGT=$(ls -t "$APP"/storage/logs/laravel*.log 2>/dev/null | head -1 || true)
[ -n "$LOGT" ] && echo "   ERROR di log terbaru: $(grep -c '\.ERROR' "$LOGT" || true)"
[ -f "$HOME/lms-reconcile.log" ] && echo "   rekonsiliasi terakhir: $(tail -n 1 "$HOME/lms-reconcile.log")"

rm -rf "$STG" "$HOME/migrate-pretend-$VERSI.txt"
ok "salinan uji dihapus (memuat .env)"

echo
echo "SELESAI: $SEKARANG -> $VERSI terpasang. Cadangan: ~/backup-pra-$VERSI-$TAG.tar.gz dan ~/backup-db-pra-$VERSI-$TAG.sql.gz"
echo "Berikutnya: uji dari browser sesuai catatan rilis; hapus ~/PAKET-RILIS-$VERSI.zip dan cadangan rilis sebelumnya bila sudah stabil."
