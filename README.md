# LMS Trilogika Edutama

[![tests](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/actions/workflows/tests.yml)

Sistem pembelajaran daring (LMS) milik Trilogika Edutama. Peserta mendaftar, membayar (Midtrans), belajar lewat kelas
(video YouTube, dokumen PDF, teks, tugas, kuis), mengerjakan pre-test dan post-test berbank soal, lalu menerima sertifikat
PDF yang bisa diverifikasi publik. Admin dan instruktur mengelola kursus, soal, nilai, transaksi, dan kode promo. Website
utama Trilogika terhubung lewat API dan webhook.

Produksi berjalan di hosting cPanel **tanpa SSH** (PHP 8.2). Karena itu repositori ini meng-commit hasil build front-end
(`public/build`) dan memiliki prosedur rilis tersendiri: lihat [Rilis ke produksi](#rilis-ke-produksi).

## Isi sistem

| Area | Rute utama | Keterangan |
|---|---|---|
| Publik | `/`, `/courses`, `/courses/{slug}`, `/promos/{slug}`, `/help-center`, `/certificate/validate/{uuid?}` | Katalog kursus, pusat bantuan, verifikasi sertifikat |
| Peserta | `/dashboard`, `/courses/{course:slug}/learn/{lesson?}`, `/checkout/{course:slug}`, `/payment/{transaction:code}` | Kelas (Livewire), checkout, pembayaran, sertifikat |
| Admin dan instruktur | `/admin/*` | Kursus, kurikulum, bank soal, pre-test dan post-test, nilai, penilaian tugas. Khusus admin: pengguna, enrollment manual, kode promo, pusat bantuan, transaksi |
| API | `/api/v1/*`, `/api/midtrans/callback` | Integrasi website utama (kunci `X-API-KEY`) dan notifikasi pembayaran Midtrans |

Peran (Spatie Permission): `admin`, `instructor`, `student`. Daftar rute lengkap: `php artisan route:list --except-vendor`.

## Stack

Versi diambil dari `composer.lock` dan `package-lock.json` (bukan dari rentang di `composer.json`).

| Lapisan | Teknologi |
|---|---|
| Bahasa dan kerangka | PHP `^8.2` (produksi 8.2), Laravel 11.47 |
| Antarmuka | Livewire 3.7 (membawa Alpine.js), Blade, Tailwind CSS 3.4, Vite 6 |
| Basis data | MySQL atau MariaDB (migrasi memakai `ALTER TABLE ... MODIFY`, jadi SQLite tidak didukung) |
| Peran dan izin | spatie/laravel-permission 6.24 |
| Autentikasi API | laravel/sanctum 4.2 |
| Pembayaran | midtrans/midtrans-php 2.6 (Snap) |
| PDF dan QR | spipu/html2pdf 5.3 (sertifikat), simplesoftwareio/simple-qrcode 4.2, pdfjs-dist 5.4 (penampil PDF materi di browser) |
| Sanitasi HTML | symfony/html-sanitizer 7.4 |
| Tes | PHPUnit 11 lewat `php artisan test` |

## Menjalankan di komputer sendiri

Prasyarat: PHP 8.2 atau lebih baru dengan ekstensi yang diminta `composer.lock` (di antaranya `curl`, `dom`, `fileinfo`,
`gd`, `mbstring`, `openssl`, `xml`; `composer install` memberi tahu bila ada yang kurang) ditambah `pdo_mysql`,
Composer 2, dan MySQL atau MariaDB. Node.js **tidak** diperlukan untuk menjalankan aplikasi.

```bash
composer install
cp .env.example .env
php artisan key:generate
# Sunting .env: DB_CONNECTION=mysql lalu DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD
# (bawaan .env.example adalah sqlite, yang tidak bisa menjalankan migrasi proyek ini).
php artisan migrate
php artisan db:seed      # opsional: data contoh (peran, 15 akun contoh, kategori, kursus, dst.). Hanya untuk lokal, lihat catatan di bawah.
php artisan serve
```

Hal yang perlu diketahui saat bekerja lokal:

- **Data contoh**: `db:seed` membuat akun admin, instruktur, dan peserta dari `database/seeders/data/users.json` (berkas itu **tanpa
  kata sandi**). Kata sandi acak dibuat saat seeding dan dicetak **sekali** di konsol. Seeder menolak berjalan di luar `APP_ENV=local`
  atau `testing`, dan menolak database yang berisi akun selain akun contoh. **Jangan pernah menjalankannya di produksi**; rincian di
  `docs/paket-d/SEEDER-TANPA-KATA-SANDI.md`.
- **Email** tidak terkirim bila `MAIL_MAILER=log` (bawaan); isinya hanya dicatat di `storage/logs`.
- **Antrean**: notifikasi email berjalan lewat antrean (`QUEUE_CONNECTION=database`). Jalankan `php artisan queue:work`
  di terminal lain, atau pakai `QUEUE_CONNECTION=sync` supaya terkirim langsung.
- **Front-end**: `public/build` sudah di-commit, jadi tidak perlu `npm`. Hanya bila mengubah `resources/js` atau
  `resources/css`: `npm ci`, lalu `npm run dev` (pengembangan) atau `npm run build` **dan commit hasil `public/build`**
  (hosting tidak punya Node). CI memberi peringatan bila bundel yang di-commit tidak sinkron dengan sumber.
- Midtrans, website utama, dan SMTP butuh kunci sungguhan; tanpa itu bagian tersebut tidak bisa dicoba lokal.

## Menjalankan tes

Tes memakai MySQL atau MariaDB sungguhan, bukan SQLite. Seluruh pengaturan tes ada di `phpunit.xml`: database
`lms_test` di `127.0.0.1:3306`, pengguna `lms`, kata sandi `lms` (akun khusus tes lokal, jangan dipakai di tempat lain).

```sql
CREATE DATABASE lms_test CHARACTER SET utf8mb4;
CREATE USER 'lms'@'127.0.0.1' IDENTIFIED BY 'lms';
GRANT ALL PRIVILEGES ON lms_test.* TO 'lms'@'127.0.0.1';
```

```bash
php artisan test
```

- Tes membangun ulang tabel di database tes (`RefreshDatabase`). **Jangan** mengarahkannya ke database yang berisi data nyata.
  Untuk memakai database lain: `DB_DATABASE=nama_lain php artisan test`.
- Satu proses penuh memakai ±150 MB memori puncak (bertambah seiring jumlah tes; 128M tidak cukup dan proses mati); pastikan `memory_limit` CLI minimal 256M.
- `--parallel` tidak tersedia (paratest tidak ada di `composer.json`).
- `APP_KEY` uji, `MAIL_MAILER=array`, `QUEUE_CONNECTION=sync`, dan lainnya ditetapkan `phpunit.xml` dan menang atas `.env`. Berkas `.env`
  tetap perlu ada (salin dari `.env.example`, seperti CI): tanpa itu tes tetap lulus tetapi `php artisan test` melaporkan ratusan peringatan palsu.

### CI

`.github/workflows/tests.yml` berjalan pada setiap pull request dan push ke `main`:

- `tests`: `php artisan test` pada PHP 8.2 dan 8.3 dengan MySQL 8.0. Harus hijau sebelum merge.
- `build-check`: menjalankan `npm ci && npm run build` lalu membandingkan `public/build` dengan yang di-commit. Hanya memberi
  peringatan ("Bundel tidak sinkron"), tidak pernah menggagalkan workflow.

## Kunci `.env`

Hanya nama dan fungsi; **tidak ada nilai** di sini. Daftar mengikuti `.env.example`; kunci yang tidak dibaca kode aplikasi
ditandai di barisnya.

| Kunci | Fungsi |
|---|---|
| `APP_NAME`, `APP_URL` | Nama aplikasi dan alamat dasar. `APP_URL` dipakai untuk tautan di email yang dibuat worker/CLI; di produksi harus `https://...` yang benar. |
| `APP_ENV`, `APP_DEBUG` | `production` dan `false` di produksi. `APP_DEBUG=true` membocorkan isi request (termasuk kata sandi) pada halaman galat. |
| `APP_KEY` | Kunci enkripsi (`php artisan key:generate`). Mengganti kuncinya membatalkan sesi dan data terenkripsi. |
| `APP_TIMEZONE`, `APP_LOCALE`, `APP_FALLBACK_LOCALE`, `APP_FAKER_LOCALE` | Zona waktu dan bahasa. |
| `APP_MAINTENANCE_DRIVER` | Penyimpanan status mode pemeliharaan (`php artisan down`). |
| `BCRYPT_ROUNDS` | Biaya hash kata sandi. |
| `PHP_CLI_SERVER_WORKERS` | Jumlah worker `php artisan serve` (hanya lokal). |
| `LOG_CHANNEL`, `LOG_STACK`, `LOG_LEVEL`, `LOG_DEPRECATIONS_CHANNEL` | Tujuan dan tingkat log. `LOG_STACK=daily` menulis `storage/logs/laravel-YYYY-MM-DD.log`. |
| `LOG_DAILY_DAYS` | Jumlah hari berkas log harian disimpan (bawaan 14) sebelum dihapus otomatis. |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Koneksi basis data (MySQL/MariaDB). |
| `SESSION_DRIVER`, `SESSION_LIFETIME`, `SESSION_ENCRYPT`, `SESSION_PATH`, `SESSION_DOMAIN` | Pengaturan sesi. |
| `CACHE_STORE`, `CACHE_PREFIX` | Penyimpanan cache. |
| `QUEUE_CONNECTION` | Driver antrean. `database` membutuhkan `queue:work` yang benar-benar berjalan (di produksi lewat cron); tanpa itu email tertahan di tabel `jobs`. |
| `FILESYSTEM_DISK` | Disk berkas bawaan (`config/filesystems.php`). |
| `MEMCACHED_HOST`, `REDIS_CLIENT`, `REDIS_HOST`, `REDIS_PASSWORD`, `REDIS_PORT`, `AWS_*` | Bawaan kerangka Laravel; tidak dipakai selama cache, antrean, dan sesi memakai driver `database` dan berkas disimpan lokal. |
| `MAIL_MAILER` | `log` hanya mencatat (email tidak terkirim); produksi wajib `smtp`. |
| `MAIL_SCHEME`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` | Server SMTP. Nilai berspasi atau berkarakter khusus harus diberi tanda kutip, bila tidak `.env` gagal di-parse. |
| `MAIL_TIMEOUT` | Batas waktu soket SMTP (detik), mencegah SMTP macet menahan request atau worker. |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | Alamat dan nama pengirim. |
| `API_RESET_MAIL_MODE` | Cara email atur-kata-sandi dari API dikirim: `after_response` (bawaan, tanpa worker) atau `queue` (hanya bila `queue:work` berjalan). |
| `MIDTRANS_SERVER_KEY`, `MIDTRANS_CLIENT_KEY`, `MIDTRANS_IS_PRODUCTION` | Midtrans Snap. Kunci server berawalan `SB-` untuk sandbox dan `Mid-server-` untuk produksi; `MIDTRANS_IS_PRODUCTION` harus sejalan dengan kuncinya. Periksa dengan `php artisan midtrans:check` (tidak menampilkan nilai kunci; lihat [`docs/paket-d/D11-PEMERIKSA-MIDTRANS.md`](docs/paket-d/D11-PEMERIKSA-MIDTRANS.md)). Konfigurasi yang salah membuat checkout baru ditolak dan banner muncul di panel admin. |
| `LMS_API_KEY` | Kunci inbound dari website utama (header `X-API-KEY`). Wajib di produksi, minimal 32 karakter acak; bila kosong semua request API ber-kunci ditolak. |
| `WEB_UTAMA_WEBHOOK_URL`, `WEB_UTAMA_WEBHOOK_SECRET` | Webhook kursus LMS ke website utama (HMAC-SHA256). Kosong berarti tidak ada yang dikirim. Nama lama `MAIN_WEB_WEBHOOK_URL` dan `LMS_WEBHOOK_SECRET` masih dibaca bila nama baru kosong. |
| `TRILOGIKA_API_URL`, `TRILOGIKA_API_KEY` | Terdaftar di `config/services.php` tetapi tidak dibaca kode aplikasi saat ini (sisa integrasi sertifikat lama). |
| `BROADCAST_CONNECTION`, `VITE_APP_NAME` | Sisa kerangka Laravel bawaan; tidak ada `config/broadcasting.php` dan tidak ada kode yang membacanya saat ini. |

## Struktur repositori

```
app/Console/Commands   perintah artisan (pengingat, sanitasi konten, sinkronisasi ke website utama, dst.)
app/Http               pengontrol web dan API, middleware
app/Livewire           halaman interaktif: Admin, Classroom, Course, Certificate, Payment, User, HelpCenter
app/Models             model Eloquent
app/Notifications      notifikasi email
app/Services           CheckoutService, CertificateService, GradingService, WebUtamaWebhook, dst.
app/Support            RichText (sanitasi HTML), YouTube
bootstrap/             boot aplikasi
config/                konfigurasi (lihat tabel kunci .env)
database/              migrations, factories, seeders
docs/                  dokumentasi, audit, instruksi, SOP (lihat di bawah)
public/                docroot; public/build = bundel Vite yang di-commit
resources/             views Blade, js, css
routes/                web.php, api.php, auth.php, console.php
scripts/               build-release.sh (pembangun paket rilis)
tests/                 Feature dan Unit (PHPUnit)
.github/workflows/     CI
```

## Dokumentasi (`docs/`)

| Dokumen | Isi |
|---|---|
| [`SOP-RILIS-CPANEL.md`](docs/SOP-RILIS-CPANEL.md) | Prosedur baku rilis ke cPanel dan pelajaran dari deploy 10 Des 2026 |
| `deploy/` | `deploy-lms.sh` (pemasang rilis dengan rollback otomatis), `backup-lms.sh` (cadangan kode dan database sebelum rilis atau migrasi), dan `validasi-env.php` (periksa sintaks `.env` sebelum ditimpa) |
| `paket-d/` | Bukti pekerjaan Paket D: `D8-BUKTI-CI.md`, `D9-BUKTI-RILIS.md`, dan harness uji deploy (`harness-deploy/`) |
| `paket-c/` | Bukti Paket C (penampil PDF, bundel PDF.js, video YouTube) beserta harness ujinya |
| `integrasi-web-utama/`, `KONFIRMASI-LMS-UNTUK-WEB-UTAMA.md` | Kontrak dan checklist integrasi dengan website utama |
| `INSTRUKSI-DEV-PAKET-A.md`, `-B.md`, `-B-LANJUTAN.md`, `-C.md`, `INSTRUKSI-DEV-PERBAIKAN-*.md` | Instruksi pekerjaan yang sudah dikerjakan |
| `AUDIT-*.md` | Audit keamanan, performa, dan verifikasi perbaikan |
| `SPEK-BANK-SOAL-PER-UK.md` | Spesifikasi bank soal acak per unit kompetensi |
| `SOP-KOMPRES-PDF-MATERI.md` | Cara mengompres PDF materi tanpa membuatnya buram |
| `pr7-r2/` | Harness uji kuis offline |

**Dokumen pemilik yang belum ada di `main`**: saat ini hanya di branch `claude/lucid-pasteur-wjmdav`. Bacalah dengan
`git fetch origin claude/lucid-pasteur-wjmdav` lalu `git show origin/claude/lucid-pasteur-wjmdav:<jalur>`.

- `docs/CATATAN-DEPLOY-LMS-20261210.md`: catatan fakta deploy produksi 10 Des 2026 dan addendum antrean email 12 Des.
- `docs/INSTRUKSI-DEV-PAKET-D.md`: instruksi Paket D.
- `docs/deploy/deploy-lms-b87a8ee.sh`: skrip deploy 10 Des yang menjadi dasar `docs/deploy/deploy-lms.sh`.

`docs/ops/CRON-CPANEL.md` (isi crontab produksi: worker antrean, pemantauan, rotasi log) sudah ada di repositori ini (masuk lewat PR #14).

## Rilis ke produksi

Produksi tidak punya SSH dan tidak punya Node, jadi rilis dipasang dari paket zip. Ringkasnya:

1. Bangun paket dari commit: `scripts/build-release.sh <commit>` menghasilkan `1-app-kode.zip`, `2-vendor-baru.zip`,
   `3-public-aset.zip`, `4-htaccess-baru.txt`, `version.txt`, dan `SHA256SUMS` di `build-rilis/<hash>/` (folder ini di-.gitignore).
2. Ikuti [`docs/SOP-RILIS-CPANEL.md`](docs/SOP-RILIS-CPANEL.md): cek, cadangan kode dan database, pasang kode tanpa migrasi
   dengan `docs/deploy/deploy-lms.sh`, uji, migrasi, `.htaccess`, `.env`, `version.txt`.

Rilis dilakukan oleh pemilik atau orang yang ditunjuknya; pengembang tidak menyentuh produksi.

## Keamanan

- **Jangan commit `.env`** (sudah di `.gitignore`), kunci API, kunci Midtrans, kata sandi SMTP, cadangan database
  (`*.sql`, `*.sql.gz`), atau cadangan kode (`*.tar.gz`). Cadangan memuat data pribadi peserta dan salinan `.env`.
- **Rotasi kunci** segera bila ada yang tercatat di chat, tiket, log, tangkapan layar, atau commit: kunci server Midtrans
  (dasbor Midtrans), `LMS_API_KEY` (ganti di kedua sisi: LMS dan website utama), `WEB_UTAMA_WEBHOOK_SECRET`, dan kata sandi
  SMTP. Mengganti `APP_KEY` membatalkan semua sesi.
- `APP_DEBUG` harus `false` dan `APP_ENV` harus `production` di produksi.
- Kata sandi tidak boleh ada di URL (`GET /api/v1/auth` sudah ditandai usang; pakai `POST`).
- Temuan kerentanan: sampaikan langsung kepada pemilik (CEO Trilogika Edutama), bukan lewat issue publik.
