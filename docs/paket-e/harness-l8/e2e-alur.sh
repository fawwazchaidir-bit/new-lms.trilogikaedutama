#!/usr/bin/env bash
# Pembungkus bukti perilaku L-8 email (e2e-alur.php): menyiapkan lingkungan TERISOLASI dan menjalankan alur penuh pada DB lokal uji.
#
#   bash docs/paket-e/harness-l8/e2e-alur.sh [nama-db] > /tmp/e2e-keluaran.txt
#
# Prasyarat: dari root repo; MySQL/MariaDB lokal di 127.0.0.1:3306 (ubah dengan E2E_DB_PORT, mis. 3307 untuk MySQL 8) dengan pengguna 'lms' (kata sandi 'lms', DB uji lokal) dan DB bernama
# <nama-db> yang sudah dibuat (bawaan lms_l8_e2e; nama WAJIB memuat "l8_" atau "test"; DB itu DIKOSONGKAN dengan migrate:fresh), python3,
# poppler pdfinfo (opsional). Tidak memakai .env repo untuk apa pun yang berarti: lingkungan dibangun dari nol (`env -i`) dan semua kunci
# pelacakan, webhook, dan email internal di .env dikosongkan. Semua nilai FMS dan Midtrans palsu dan dibuat acak tiap jalan; tidak ada rahasia
# di berkas ini. Port: FMS tiruan E2E_FMS_PORT (bawaan 8287), penangkap SMTP E2E_SMTP_PORT (bawaan 8289). Hanya proses yang dimulai
# berkas PHP-nya (PID sendiri) yang dihentikan; direktori sementara dihapus di akhir.
set -uo pipefail
cd "$(dirname "$0")/../../.."

DB="${1:-lms_l8_e2e}"
PORT_FMS="${E2E_FMS_PORT:-8287}"
PORT_SMTP="${E2E_SMTP_PORT:-8289}"
case "$DB" in *l8_*|*test*) ;; *) echo "ditolak: nama DB '$DB' harus memuat 'l8_' atau 'test'" >&2; exit 2 ;; esac

TMP="$(mktemp -d "${TMPDIR:-/tmp}/l8-e2e.XXXXXX")"
# E2E_SALIN_KOTAK=<direktori> menyalin kotak masuk penangkap (pesan .eml dan lampiran) ke sana sebelum direktori sementara dihapus.
selesai() { [ -n "${E2E_SALIN_KOTAK:-}" ] && [ -d "$TMP/state/kotak-masuk" ] && { mkdir -p "$E2E_SALIN_KOTAK" && cp -r "$TMP/state/kotak-masuk/." "$E2E_SALIN_KOTAK/"; }; rm -rf "$TMP"; }
trap selesai EXIT
mkdir -p "$TMP/storage"/framework/{cache/data,sessions,views,testing} "$TMP/storage"/logs "$TMP/storage"/app/{public,private} "$TMP/state"

env -i PATH="$PATH" HOME="$TMP" LC_ALL=C.UTF-8 \
  APP_NAME="Trilogika LMS uji" APP_ENV=local APP_DEBUG=false APP_KEY="base64:$(head -c 32 /dev/urandom | base64)" APP_URL=https://lms.contoh.test APP_TIMEZONE=UTC \
  LARAVEL_STORAGE_PATH="$TMP/storage" E2E_STATE="$TMP/state" E2E_FMS_PORT="$PORT_FMS" E2E_SMTP_PORT="$PORT_SMTP" \
  DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT="${E2E_DB_PORT:-3306}" DB_DATABASE="$DB" DB_USERNAME=lms DB_PASSWORD=lms \
  SESSION_DRIVER=file CACHE_STORE=file QUEUE_CONNECTION=sync LOG_CHANNEL=single LOG_LEVEL=debug BCRYPT_ROUNDS=4 \
  MAIL_MAILER=smtp MAIL_SCHEME=smtp MAIL_HOST=127.0.0.1 MAIL_PORT="$PORT_SMTP" MAIL_USERNAME= MAIL_PASSWORD= MAIL_TIMEOUT=10 \
  MAIL_FROM_ADDRESS=lms@contoh.test MAIL_FROM_NAME="Trilogika Edutama (uji)" ADMIN_WHATSAPP=6285701246319 \
  MIDTRANS_SERVER_KEY="SB-Mid-server-e2e-$(head -c 6 /dev/urandom | od -An -tx1 | tr -d ' \n')-palsu" MIDTRANS_CLIENT_KEY=SB-Mid-client-e2e-palsu MIDTRANS_IS_PRODUCTION=false \
  FMS_SYNC_ENABLED=true FMS_SYNC_TARGETS=produksi FMS_SYNC_SEND_TARGETS=produksi FMS_SYNC_START_AT=2020-01-01T00:00:00+07:00 \
  FMS_PRODUKSI_URL="http://127.0.0.1:$PORT_FMS/api/integration/v1/lms-sales" \
  FMS_PRODUKSI_KEY_ID="fmsk_e2e_$(head -c 8 /dev/urandom | od -An -tx1 | tr -d ' \n')" FMS_PRODUKSI_SECRET="fmss_e2e_$(head -c 24 /dev/urandom | od -An -tx1 | tr -d ' \n')" \
  FMS_RECEIPT_EMAIL_ENABLED=true FMS_REVIEW_NOTIFY_EMAIL= FINANCE_EMAIL= SALES_EMAIL= \
  META_PIXEL_ID= META_CAPI_TOKEN= GA4_MEASUREMENT_ID= GA4_API_SECRET= GOOGLE_ADS_ID= GOOGLE_ADS_PURCHASE_LABEL= \
  WEB_UTAMA_WEBHOOK_URL= WEB_UTAMA_WEBHOOK_SECRET= TRILOGIKA_API_URL= TRILOGIKA_API_KEY= LMS_API_KEY= \
  SANDI_UJI="${SANDI_UJI:-$(head -c 12 /dev/urandom | od -An -tx1 | tr -d ' \n')}" \
  bash -c 'export E2E_FMS_KEY_ID="$FMS_PRODUKSI_KEY_ID" E2E_FMS_SECRET="$FMS_PRODUKSI_SECRET"; exec php docs/paket-e/harness-l8/e2e-alur.php'
