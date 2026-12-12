# Catatan Deploy Produksi LMS — 10 Des 2026 (rilis `b87a8ee`)

Dokumen ini adalah catatan fakta untuk **developer** dan **auditor**. Tidak memuat rahasia
(`.env`, kunci API, kredensial, token). Waktu mengikuti jam server (WIB). Semua klaim di bawah
didasarkan pada keluaran terminal yang ditempel pemilik selama sesi; hal yang **tidak**
terverifikasi ditandai jelas di bagian 8.

## 1. Ringkasan
| Item | Nilai |
|---|---|
| Rilis yang dipasang | `main` @ `b87a8ee` (merge PR #12 "perbaikan mark complete"); tercatat di `public/version.txt` |
| Server | cPanel (tanpa SSH; dipasang lewat cPanel Terminal + File Manager), PHP CLI 8.2.36 |
| Domain / folder aplikasi | `lms.trilogikaedutama.id` → `/home/trij1168/public_html/lms.trilogikaedutama.id` (docroot = root aplikasi; `.htaccess` root menulis ulang ke `public/`) |
| Database | `trij1168_lmstrilogika` (MySQL/InnoDB) |
| Pelaksana | Pemilik (Fawwaz Chaidir) dengan panduan Claude; developer tidak menyentuh produksi |
| Hasil | Sukses. Rollback sempat dijalankan 2 kali selama percobaan awal (bagian 5), versi akhir stabil |
| Migrasi | 2 migrasi dijalankan (batch 7), tanpa kehilangan data |

## 2. Kondisi produksi SEBELUM deploy (disimpulkan dari bukti)
- Tabel `migrations`: migrasi terbaru `2026_12_05_100000_freeze_module_and_point_in_attempt_snapshot` (batch 6). Dua migrasi lain belum jalan.
- Kode: tidak ada `app/Support/` (`YouTube.php`, `RichText.php`), tidak ada `vendor/symfony/html-sanitizer` dan `vendor/masterminds/html5`. Artinya Paket C belum terpasang; kode setara rilis PR 1 (post-test BNSP).
- Deploy sebelumnya dilakukan malam 9 Des ~20:02 (folder `deploy-lama-20261209-2002`, `backup-deploy`); isinya versi lebih lama dari `b87a8ee`.
- `.env`: `APP_ENV=local`, `APP_DEBUG=true`, `MAIL_MAILER=log` (email tidak pernah terkirim). Lihat bagian 6.

## 3. Isi paket rilis
Dibangun dari `git archive origin/main` (b87a8ee) + `composer install --no-dev --optimize-autoloader --no-scripts`.
| Berkas | Isi | Ukuran (byte) |
|---|---|---|
| `1-app-kode.zip` | `app/ bootstrap/ config/ database/ resources/ routes/`, `artisan`, `composer.*`, `.htaccess` root, dll. Tanpa `vendor`, `public`, `storage`, `tests`, `docs`, `.env` | 605.166 |
| `2-vendor-baru.zip` | `vendor/symfony/html-sanitizer`, `vendor/masterminds`, `vendor/composer` | 3.548.657 |
| `2b-vendor-autoload.zip` | `vendor/autoload.php` (lihat bagian 5, masalah 1) | 636 |
| `3-public-aset.zip` | `public/` tanpa `index.php` dan `.htaccess` (termasuk `public/build`) | 43.117.408 |
| `4-htaccess-baru.txt` | `public/.htaccess` baru (blokir `error_log`/`.env*`, `mod_deflate`) | 1.260 |
Zip rilis **tidak** di-commit (biner, dapat dibangun ulang dari `b87a8ee`). Skrip pemasangan akhir: `docs/deploy/deploy-lms-b87a8ee.sh`.

## 4. Urutan kejadian (WIB, 10 Des 2026)
1. Pengecekan read-only: `.env`, `.git/config`, `laravel.log` → 403; `composer.json` → 404; `error_log` → 403; `trilogikaedutama.id/lms.trilogikaedutama.id/.env` dan `.git/config` → 403.
2. Backup 08:25–08:26: `~/backup-pra-b87a8ee-20261210-0826.tar.gz` (117 MB, kode tanpa `storage/app`/`storage/logs`) dan `~/backup-db-pra-b87a8ee-20261210-0826.sql.gz` (1,5 MB, berakhir `Dump completed`). Salinan `.htaccess` lama: `~/htaccess-root-lama-20261210-08xx`, `~/htaccess-public-lama-20261210-08xx`.
3. Percobaan 1 (gagal, di-rollback): lihat bagian 5.
4. Percobaan 2 (gagal akibat izin, dipulihkan): lihat bagian 5.
5. Pemasangan akhir lewat `deploy-lms-b87a8ee.sh` v2: gate situs sehat (200) → gate salinan uji (2 migrasi pending) → `down` → ekstrak 4 zip → normalisasi izin 775/664 → `artisan --version` + `migrate:status` → `optimize:clear` → `up` → `/` 200, `/login` 200, `build/manifest.json` 200, `.env` 403. Error baru di `laravel.log`: 0.
6. Uji manual pemilik sebagai peserta: login, materi teks, PDF di HP (tajam), video YouTube, Mark Complete: **lolos**.
7. Backup database sebelum migrasi: `~/backup-db-pra-migrasi-20261210-0842.sql.gz` (1,5 MB, `Dump completed`).
8. Pemeriksaan duplikat (harus kosong, hasilnya kosong): `enrollments(user_id,course_id)` dan `promo_code_usage(transaction_id)`.
9. `php artisan migrate --pretend` ditinjau (hanya 2 `ALTER ... ADD UNIQUE` dan 1 `CREATE TABLE`+FK; tanpa `DROP`/`TRUNCATE`), lalu `php artisan migrate --force`:
   - `2026_12_07_100000_add_integrity_unique_keys` — DONE (56,86 ms): `enr_user_course_uniq`, `pcu_transaction_uniq`.
   - `2026_12_08_120000_create_legacy_password_resets_table` — DONE (7,68 ms).
10. `public/.htaccess` baru dipasang: `/` 200, `login` 200, `manifest.json` 200, `.env` 403, `error_log` 403; `pdf.worker.min-DRfK9UlP.js` → `200`, `application/javascript`, `content-encoding: gzip`.
11. `.env` produksi: `APP_ENV=production`, `APP_DEBUG=false`; `APP_KEY` dan `LMS_API_KEY` terisi. `public/version.txt` = `b87a8ee`.
12. Email SMTP diaktifkan (MAIL_MAILER=smtp). Tes reset password ke email pemilik **diterima di Kotak Masuk** pukul 08:56 (bagian 6).

## 5. Masalah yang terjadi dan pelajarannya
1. **`vendor/autoload.php` tidak ikut paket → 500.** `vendor/composer/autoload_real.php` baru memakai kelas `ComposerAutoloaderInit<hash>` dengan hash dari `composer.lock` yang sudah berubah, sedangkan `vendor/autoload.php` lama di server memanggil hash lama (`Class "ComposerAutoloaderInit41936c…" not found`). Gejala: `artisan optimize:clear` dan `migrate:status` tidak menampilkan apa pun, `/` dan `/login` 500, `laravel.log` tanpa entri baru (aplikasi mati sebelum logger siap). Diperbaiki dengan `2b-vendor-autoload.zip`.
   - **Pelajaran:** paket vendor selalu harus menyertakan `vendor/autoload.php` bersama `vendor/composer/`. Diagnosis dilakukan di salinan uji `~/stg-b87a8ee` (dihapus setelah selesai), bukan di situs hidup.
2. **`umask 077` di sesi terminal → izin 600/700 → 500.** Setelah backup database (dengan `umask 077`) sesi terminal masih memakai umask itu, sehingga `tar xzf`/`unzip` menghasilkan berkas 600 dan folder 700; web server tidak bisa membaca `public/.htaccess` dan `public/build`. Gejala: `/build/manifest.json` yang tadinya 200 ikut 500, `.env` tetap 403, padahal `artisan` sehat. Dipulihkan dengan `chmod` 775 (folder) dan 664 (berkas) selain `storage/app`.
   - **Pelajaran:** jalankan `umask 022` sebelum mengekstrak; `deploy-lms-b87a8ee.sh` v2 memaksa `umask 022` dan menormalkan izin otomatis.
3. **Fungsi bash multi-baris ditempel ke terminal cPanel** dieksekusi baris per baris di luar fungsi (`local`/`return` gagal, variabel kosong, rollback terpanggil berulang). Tidak merusak data, tetapi kacau. **Pelajaran:** kirim skrip sebagai berkas (`bash skrip.sh`), jangan tempel fungsi panjang.
4. **Salah ketik `for zin`** pada satu perintah verifikasi (spasi hilang) — tidak berdampak.
5. **Penyuntingan `.env` untuk SMTP mematikan LMS sementara** (nilai berspasi/berkarakter khusus tanpa tanda kutip → `.env` gagal di-parse → 500). Pemilik mengembalikan nilai. Prosedur aman yang dipakai berikutnya: edit salinan `.env.baru`, validasi sintaks dengan `Dotenv` sebelum menimpa `.env`, simpan `~/env-lms-asli-*` untuk rollback.

Rollback yang dijalankan (bagian 5, masalah 1 dan 2) memakai `tar xzf ~/backup-pra-b87a8ee-20261210-0826.tar.gz -C .` + `rm -f bootstrap/cache/*.php` + `php artisan up`. Basis data tidak pernah di-rollback (migrasi baru dijalankan setelah semua stabil).

## 6. Konfigurasi dan keamanan (kondisi akhir)
- `APP_ENV=production`, `APP_DEBUG=false` (sebelumnya `local`/`true`; kebocoran jejak teknis ke pengunjung ditutup).
- `MAIL_MAILER=smtp` (sebelumnya `log`: **email reset password dan notifikasi tidak pernah terkirim** sebelum hari ini). Kredensial hanya ada di `.env` (dan salinan `~/env-lms-asli-*`/`.env.baru` yang harus dihapus; lihat bagian 9).
- `LMS_API_KEY` terisi (nilai tidak diperiksa dan tidak dibandingkan dengan sisi web utama; lihat bagian 8).
- Webhook web utama (`WEB_UTAMA_WEBHOOK_URL`/`_SECRET`) **tidak diaktifkan**. `lms:reset-legacy-enroll-passwords` (L-6) **tidak dijalankan**. `courses:sync-to-main` tidak dijalankan.
- Perlindungan berkas sensitif: `.htaccess` root (tolak dotfile, fail-closed) + `public/.htaccess` (tolak `error_log`, `.env*`). Terverifikasi lewat HTTP (kode di bagian 4).
- Struktur hosting yang perlu diketahui auditor: folder LMS berada **di dalam** `public_html` domain utama yang juga berisi aplikasi lain (`artisan` di `public_html/` dan `lsp.trilogikaedutama.id`); `~/www` adalah jalur lain ke `public_html`. Tidak ada aplikasi lain yang diubah. `public_html/.git` ada (milik aplikasi lain); akses `/.git/config` lewat domain utama menghasilkan 403.
- `public/error_log` ada di dalam docroot LMS (isi lama, Juli 2026); diblokir 403. Disarankan dipindah/dihapus oleh developer.

## 7. Cara rollback (jika perlu)
- **Kode:** `umask 022; cd ~/public_html/lms.trilogikaedutama.id; tar xzf ~/backup-pra-b87a8ee-20261210-0826.tar.gz -C . ; rm -f bootstrap/cache/*.php; php artisan up`, lalu normalkan izin (775/664 kecuali `storage/app`). Berkas yang baru ditambahkan rilis tidak terhapus oleh `tar` (aman, tidak dipakai kode lama).
- **`.htaccess`:** salin kembali `~/htaccess-public-lama-20261210-08xx` ke `public/.htaccess` (jangan memakai `htaccess-public-pra-gzip-*`, yang bisa tertimpa versi baru).
- **Migrasi:** `php artisan migrate:rollback --step=2`; cadangan terakhir: impor `~/backup-db-pra-migrasi-20261210-0842.sql.gz` via phpMyAdmin.

## 8. Yang belum terverifikasi (jangan dianggap selesai)
- Kecocokan `LMS_API_KEY` dengan kunci yang dikirim web utama; alur pendaftaran web utama → LMS belum diuji pasca-deploy.
- Empat video YouTube uji (Public / Unlisted embed ON / Unlisted embed OFF / Private); HP lama (iOS < 16.4, WebView lama); `content:sanitize-dry-run`; Midtrans sandbox ("tutup tab sebelum redirect") dan 3 pembayaran nyata pertama.
- Header `Referrer-Policy` tidak ada di beranda (`curl -I` tidak menampilkannya).
- Isi kunci SMTP hanya diuji satu kali (reset password ke akun pemilik); belum diuji email notifikasi lain.
- Kode yang ada di produksi **sebelum** deploy 9 Des malam tidak diketahui persis; kesimpulan di bagian 2 berasal dari berkas penanda dan tabel `migrations`.
- Berkas yang sudah dihapus dari repo antara versi lama dan `b87a8ee` mungkin masih ada di server (ekstrak zip tidak menghapus); aset lama di `public/build/assets` juga tidak dibersihkan.

## 9. Tindak lanjut
**Pemilik**
1. Pantau `laravel.log` pagi/sore 24 jam (`grep -c "^\[$(date +%Y-%m-%d)" storage/logs/laravel.log`).
2. Uji pendaftaran web utama → LMS dan pastikan `LMS_API_KEY` sama di kedua sisi.
3. Setelah ±7 hari: unduh lalu hapus dari server `~/backup-db-pra-*.sql.gz` dan `~/backup-pra-b87a8ee-*.tar.gz` (memuat data pribadi peserta dan salinan `.env`). Hapus `~/env-lms-asli-*`, `~/env-lms-pra-mail-*`, `.env.baru` jika masih ada.
4. Keputusan L-6 dan pengaktifan webhook web utama setelah situs stabil.

**Developer**
1. Tambah `Referrer-Policy` (middleware atau `.htaccess`).
2. Terjemahkan notifikasi reset password dan nama pengirim ke Bahasa Indonesia (saat ini email berbahasa Inggris).
3. Selesaikan uji yang belum terbukti (bagian 8).
4. Tambahkan `vendor/autoload.php` ke definisi paket vendor setiap rilis; masukkan `umask 022` dan normalisasi izin ke SOP rilis.
5. Pindahkan/hapus `public/error_log`; rapikan berkas usang di server.
6. Tangani `GET /api/v1/auth` (kredensial di URL) setelah dikoordinasikan dengan web utama.

## 10. Addendum operasional — antrean email (12 Des 2026, malam)

Pencatatan tindakan produksi setelah deploy, untuk auditor. Dilakukan pemilik dengan panduan Claude; developer tidak menyentuh produksi.

**Temuan (terbukti dari keluaran pemilik):** `QUEUE_CONNECTION=database`; tabel `jobs` berisi **1.612 notifikasi tertahan** (pendaftaran peserta 969, sertifikat 534, notifikasi admin pembayaran 55, invoice 54; tertua 7 Mei 2026), `failed_jobs` = 0. Cron akun hanya memuat satu entri `schedule:run` yang menunjuk ke aplikasi lain (`lsp.trilogikaedutama.id`); **LMS tidak punya `schedule:run` maupun `queue:work`**, sehingga email transaksi dan pengingat harian tidak pernah terkirim.

**Keputusan pemilik (tertulis di sesi):** kirim 92 (pendaftaran peserta ≤14 hari = 42, sertifikat ≤60 hari = 50), **buang 1.520** (invoice 54, notifikasi admin 55, pendaftaran instruktur 27, pendaftaran peserta >14 hari 900, sertifikat >60 hari 484). Data sertifikat di tabel `certificates` tidak disentuh.

**Tindakan:**
1. Penghapusan baris `jobs` lewat phpMyAdmin per kelompok (pratinjau hitungan kelompok disediakan; `DELETE` pertama dikonfirmasi "136 rows deleted"). Pencadangan tabel `jobs` (Export SQL) diinstruksikan sebelum penghapusan; **konfirmasi pelaksanaannya tidak tercatat di sesi**.
2. Uji worker manual dua kali: job pertama (sertifikat lama) gagal dalam 12 ms dengan `ModelNotFoundException` (peserta/sertifikat sudah terhapus; tercatat sebagai `failed_jobs` id 1, tidak ada email terkirim); job kedua (sertifikat) berstatus `DONE` 391 ms.
3. Komposisi antrean setelah penghapusan: pendaftaran peserta 42 (8–11 Des), sertifikat 49 (14 Okt–12 Des), tidak ada jenis lain; total 91.
4. Cron worker ditambahkan lewat `crontab` (12 Des ±23.16 WIB): `* * * * * /usr/local/bin/ea-php82 <APP>/artisan queue:work --stop-when-empty --max-jobs=1 --max-time=50 --tries=3 >> ~/queue-cron.log 2>&1` (≤60 email/jam). Keluaran awal: job `CourseCompletedNotification` berstatus `DONE` pada 23:17 dan 23:18.

**Sengaja tidak dilakukan:** `schedule:run` untuk LMS **tidak** dipasang, karena `notifications:send-reminders` belum pernah berjalan di produksi dan akan mengirim pengingat ke semua peserta yang memenuhi syarat sekaligus (lihat `docs/INSTRUKSI-DEV-PAKET-D.md`, D1).

**Temuan keuangan terkait (belum disimpulkan):** tabel `transactions` memuat 22 transaksi `paid` (semuanya Rp 0, Juli 2026) dan 33 `pending` senilai Rp 12.268.000 (Mei–Des). Seluruh 33 transaksi `pending` memiliki `snap_token` dan log (sejak 31 Jan 2026) tidak memuat galat token, jadi konfigurasi pembuatan token tampak benar (dugaan awal "mode sandbox/client key kosong" dikoreksi: `.env` menulis `KEY =nilai` dengan spasi, terbaca normal oleh phpdotenv). Penyebab tidak adanya pembayaran lunas belum diketahui (keranjang ditinggalkan atau notifikasi Midtrans tidak sampai); menunggu pemeriksaan dasbor Midtrans (jumlah Settlement dan Payment Notification URL).
