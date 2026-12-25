#!/bin/bash
# backup-lms.sh: cadangan SEBELUM rilis atau migrasi di cPanel. Jalankan sebagai berkas: bash backup-lms.sh ...
#
# Dua mode:
#   bash backup-lms.sh <versi> [--tag TAG] [--app DIR]
#       cadangan pra-rilis: ~/backup-pra-<versi>-<tag>.tar.gz (kode, tanpa storage/app dan storage/logs)
#                           ~/backup-db-pra-<versi>-<tag>.sql.gz (database)
#       dan menulis <tag> ke ~/rilis-tag.txt, yang dibaca deploy-lms.sh.
#   bash backup-lms.sh <versi> --db-saja [--tag TAG] [--app DIR]
#       hanya database, sebelum `php artisan migrate`: ~/backup-db-pra-migrasi-<tag>.sql.gz
#
# Mengapa skrip, bukan perintah ditempel:
#   - umask 077 (cadangan memuat data pribadi) berlaku HANYA di dalam skrip ini. 10 Des 2026, umask 077 dari backup
#     tertinggal di sesi terminal dan membuat berkas hasil ekstrak 600/700 sehingga situs 500.
#   - kata sandi database dibaca dari .env lewat parser yang sama dengan aplikasi (phpdotenv), ditulis ke berkas
#     opsi sementara berizin 600, dan TIDAK PERNAH dicetak atau dimasukkan ke baris perintah (terlihat di `ps`).
umask 077

PHP=${PHP_BIN:-php}
SKRIP=$(basename "$0")
die() { echo "BERHENTI: $*" >&2; exit 1; }
salah_pakai() { echo "GALAT: $*" >&2; echo "Pemakaian: bash $SKRIP <versi> [--tag TAG] [--app DIR] [--db-saja]" >&2; exit 2; }

VERSI="" TAG="" APP="${LMS_APP:-}" DB_SAJA=0
while [ $# -gt 0 ]; do
  case "$1" in
    -h|--help) sed -n '2,15p' "$0"; exit 0 ;;
    --tag|--app) [ $# -ge 2 ] || salah_pakai "$1 butuh nilai"; if [ "$1" = --tag ]; then TAG=$2; else APP=$2; fi; shift 2 ;;
    --db-saja) DB_SAJA=1; shift ;;
    -*) salah_pakai "opsi tidak dikenal: $1" ;;
    *) [ -z "$VERSI" ] || salah_pakai "hanya satu <versi> (kelebihan: $1)"; VERSI=$1; shift ;;
  esac
done
[ -n "$VERSI" ] || salah_pakai "<versi> wajib diisi"
case "$VERSI" in *[!A-Za-z0-9._-]*|.*) salah_pakai "<versi> hanya boleh huruf, angka, titik, garis bawah, tanda hubung" ;; esac
[ -n "$TAG" ] || TAG=$(date +%Y%m%d-%H%M)
case "$TAG" in *[!A-Za-z0-9._-]*|"") salah_pakai "--tag hanya boleh huruf, angka, titik, garis bawah, tanda hubung" ;; esac
[ -n "$APP" ] || APP="$HOME/public_html/lms.trilogikaedutama.id"
[ -f "$APP/artisan" ] && [ -f "$APP/.env" ] && [ -f "$APP/vendor/autoload.php" ] || die "$APP bukan folder aplikasi LMS (artisan, .env, atau vendor/autoload.php tidak ada)"

if [ "$DB_SAJA" = 1 ]; then BKDB="$HOME/backup-db-pra-migrasi-$TAG.sql.gz"; else BKDB="$HOME/backup-db-pra-$VERSI-$TAG.sql.gz"; BK="$HOME/backup-pra-$VERSI-$TAG.tar.gz"; fi
[ ! -e "$BKDB" ] || die "sudah ada: $BKDB (pakai --tag lain)"
[ "$DB_SAJA" = 1 ] || [ ! -e "$BK" ] || die "sudah ada: $BK (pakai --tag lain)"

OPSI=$(mktemp "${TMPDIR:-/tmp}/lms-mysql.XXXXXX") || exit 1
trap 'rm -f "$OPSI"' EXIT

# Berkas opsi mysqldump dari .env. Mencetak HANYA nama database ke stdout; kata sandi tidak keluar dari berkas $OPSI.
DBN=$(cd "$APP" && OPSI="$OPSI" "$PHP" -r '
    require "vendor/autoload.php";
    try { $v = Dotenv\Dotenv::createArrayBacked(getcwd())->load(); } catch (Throwable $e) { fwrite(STDERR, "sintaks .env tidak valid\n"); exit(1); }
    foreach (["DB_DATABASE", "DB_USERNAME"] as $k) { if (($v[$k] ?? "") === "") { fwrite(STDERR, "$k kosong di .env\n"); exit(1); } }
    $q = fn (string $s) => "\"".addcslashes($s, "\"\\")."\"";
    $host = ($v["DB_HOST"] ?? "") !== "" ? $v["DB_HOST"] : "127.0.0.1";
    $cnf = "[client]\nuser=".$q($v["DB_USERNAME"])."\npassword=".$q($v["DB_PASSWORD"] ?? "")."\nhost=".$q($host)."\n";
    if (($v["DB_PORT"] ?? "") !== "") { $cnf .= "port=".(int) $v["DB_PORT"]."\n"; }
    file_put_contents(getenv("OPSI"), $cnf);
    echo $v["DB_DATABASE"];
') || die "tidak bisa membaca konfigurasi database dari .env (jalankan: php validasi-env.php .env)"
[ -n "$DBN" ] || die "nama database kosong"

if [ "$DB_SAJA" != 1 ]; then
  echo "== Cadangan kode -> $(basename "$BK")"
  tar czf "$BK" -C "$APP" --exclude=./storage/app --exclude=./storage/logs . || { rm -f "$BK"; die "tar gagal"; }
  gzip -t "$BK" || { rm -f "$BK"; die "cadangan kode rusak"; }
fi

echo "== Cadangan database -> $(basename "$BKDB")"
ERR=$(mktemp "${TMPDIR:-/tmp}/lms-dump.XXXXXX") || exit 1
dump() { mysqldump --defaults-extra-file="$OPSI" --single-transaction "$@" "$DBN" 2> "$ERR" | gzip > "$BKDB"; return "${PIPESTATUS[0]}"; }
if ! dump; then
  # MySQL 8 menolak dump tanpa hak PROCESS kecuali --no-tablespaces (klien MariaDB lama tidak mengenalnya, jadi hanya dicoba bila perlu).
  if grep -q PROCESS "$ERR"; then rm -f "$BKDB"; dump --no-tablespaces || { rm -f "$BKDB"; sed 's/^/  mysqldump: /' "$ERR" >&2; rm -f "$ERR"; die "mysqldump gagal"; }
  else rm -f "$BKDB"; sed 's/^/  mysqldump: /' "$ERR" >&2; rm -f "$ERR"; die "mysqldump gagal"; fi
fi
rm -f "$ERR"
gzip -t "$BKDB" || { rm -f "$BKDB"; die "cadangan database rusak"; }
gzip -dc "$BKDB" | tail -n 5 | grep -q 'Dump completed' || { rm -f "$BKDB"; die "cadangan database tidak berakhir dengan 'Dump completed' (dump terpotong); dihapus"; }

[ "$DB_SAJA" = 1 ] || echo "$TAG" > "$HOME/rilis-tag.txt"
echo "== Selesai"
for f in ${BK:-} "$BKDB"; do printf '%10s  %s\n' "$(wc -c < "$f")" "$f"; done
[ "$DB_SAJA" = 1 ] || echo "tag: $TAG (ditulis ke ~/rilis-tag.txt)"
echo "Cadangan memuat data pribadi: izin 600, unduh lalu hapus dari server dalam ±7 hari setelah rilis stabil."
