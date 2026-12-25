# D8: bukti CI GitHub Actions

`.github/workflows/tests.yml` berjalan pada `pull_request` dan `push` ke `main`. Dokumen ini mencatat yang **sudah diperiksa di
sandbox** dan yang **hanya bisa dibuktikan oleh GitHub** (bagian 4). Satu hal penting: CI nyata belum pernah berjalan, karena
pekerjaan ini tidak di-push.

## 1. Yang dibangun

| Pekerjaan | Isi | Menggagalkan workflow? |
|---|---|---|
| `tests` (matriks PHP 8.2 dan 8.3, paralel) | `mysql:8.0` (database `lms_test`, pengguna `lms`/`lms`, sesuai `phpunit.xml`), healthcheck `mysqladmin ping`, cache Composer, `composer install --no-interaction --prefer-dist`, `cp .env.example .env`, `php artisan test` | **Ya** |
| `build-check` | `npm ci`, `npm run build`, lalu `git status --porcelain` pada `public/build`; bila berbeda, anotasi `::warning title=Bundel tidak sinkron::...` dan ringkasan langkah | **Tidak** (`continue-on-error: true`) |

Pengaman: `permissions: contents: read`; tanpa `secrets`; pemicu `pull_request` (bukan `pull_request_target`), jadi aman untuk PR dari fork;
tidak ada perintah yang memakai judul PR, nama cabang, atau input lain dari luar; `persist-credentials: false` pada checkout;
`concurrency` membatalkan run lama pada PR yang sama (run pada `main` tidak dibatalkan); `timeout-minutes` per pekerjaan (10 untuk `build-check`; 20 untuk `tests` sejak L-7c, U-59: pekerjaan itu sudah mencapai 9m48s dari batas 10; **40 sejak L-13b**: audit PR #66 mengukur suite ±22 menit di MySQL 8 lokal dan CI PR #66 dibatalkan di menit ke-20, jadi `build-check` tetap 10 dan hanya `tests` yang naik); versi action
dipin ke tag mayor (`actions/checkout@v4`, `shivammathur/setup-php@v2`, `actions/cache@v4`, `actions/setup-node@v4`); image
`mysql:8.0` (bukan tag mengambang `8`). Kredensial MySQL (`root`/`root`, `lms`/`lms`) hanya untuk kontainer sementara di runner.

Pilihan yang berbeda dari dokumen instruksi, dengan alasannya:

- **Tanpa `--parallel`**: `brianium/paratest` tidak ada di `composer.json` (di `composer.lock` hanya muncul sebagai saran paket lain), jadi
  `php artisan test --parallel` tidak tersedia. Dependensi tidak ditambah.
- **Matriks PHP 8.3 disertakan**: produksi memakai 8.2 (`composer.json`: `^8.2`), pengembang memakai 8.3. Dua pekerjaan berjalan **paralel**,
  jadi waktu tunggu tidak bertambah.
- **`memory_limit=1G`**: satu proses PHPUnit penuh memakai ±150 MB memori puncak (150,5 MB pada 793 tes; naik seiring jumlah tes, dulu ±135 MB
  pada 722 tes); pada batas 128M proses mati (`Allowed memory size of 134217728 bytes exhausted`; terukur di sandbox, bagian 3). 192M dan 256M cukup.
- **`cp .env.example .env`**: lihat bagian 3 (peringatan palsu).
- **`mkdir -p bootstrap/cache`**: folder itu tidak ada di git (isinya di-`.gitignore`), padahal `composer install` menjalankan
  `artisan package:discover` yang menulis ke sana.

## 2. Pemeriksaan statis

| Pemeriksaan | Hasil |
|---|---|
| `python3 -c "import yaml; yaml.safe_load(...)"` | valid; `on` = `pull_request` dan `push` (cabang `main`); `tests` 8 langkah, `build-check` 5 langkah |
| `actionlint` v1.7.7 (diunduh dari rilis resmi GitHub; checksum arsip tidak dibandingkan dengan berkas checksum rilis) | kode keluar 0, tanpa temuan, pada berkas final |

## 3. Replika langkah `tests` di sandbox

Dilakukan dari shell bersih (`env -i`), dengan database MariaDB lokal khusus (`DB_DATABASE=lms_test_d11`; `phpunit.xml` tidak memaksa nilai
sehingga variabel lingkungan menang). Bukan CI sungguhan: PHP 8.3.6 saja, **MariaDB 10.11 (bukan MySQL 8.0)**.

Angka tes **bertambah di tiap PR**, jadi kolom ukuran dicatat dua kali: pengukuran awal D8 (sebelum tes D11 ditambahkan; sama dengan `main` pada
`b87a8ee`) dan pengukuran ulang pada HEAD cabang ini setelah perbaikan temuan tinjauan. Komentar di `tests.yml` sengaja tidak menyebut angka tepat.

| Skenario | Pengukuran awal D8 (722 tes) | HEAD cabang ini (793 tes) |
|---|---|---|
| `php artisan test`, `.env` lokal pengembang | 722 lulus, 3.434 pernyataan, ±50 detik | **793 lulus**, 4.355 pernyataan, ±48 detik |
| `php artisan test`, **tanpa** `.env` | kode keluar 0, tetapi `673 warnings, 49 passed`: phpdotenv menyebut `file_get_contents(.../.env): Failed to open stream` | kode keluar 0, tetapi `744 warnings, 49 passed` (sebab yang sama) |
| `php artisan test`, `.env` hasil `cp .env.example .env`, `memory_limit=1G` | **722 lulus, 0 peringatan**, 3.434 pernyataan | **793 lulus, 0 peringatan**, 4.355 pernyataan, ±47 detik (diukur ulang pada HEAD ini dengan `.env` = salinan `.env.example`) |
| `php -d memory_limit=128M vendor/bin/phpunit` | **mati**: `Allowed memory size of 134217728 bytes exhausted` | **mati** (sama); `256M`: `OK (793 tests, 4355 assertions)`, `Memory: 150.50 MB` |

Catatan: `php -d memory_limit=... artisan test` tidak membatasi proses PHPUnit anak (opsi `-d` tidak diwariskan), jadi batas 128M diuji
langsung pada `vendor/bin/phpunit`. Di CI, `ini-values: memory_limit=1G` dari `setup-php` menulis ke berkas ini sehingga diwarisi.

## 4. Belum terbukti (hanya GitHub yang bisa membuktikan)

- **Run nyata**: belum ada. Yang diminta instruksi ("PR menampilkan centang hijau" dan "satu PR sengaja merah membuktikan CI benar-benar
  menolak, jangan di-merge") baru bisa dipenuhi setelah PR dibuka oleh pemberi tugas.
- **MySQL 8.0 versus MariaDB**: tes lokal berjalan di MariaDB 10.11. Migrasi proyek memakai `ALTER TABLE ... MODIFY` pada kolom enum dan
  sebagian kueri memakai fungsi SQL; tidak ada perbedaan khusus yang diketahui, tetapi MySQL 8.0 belum pernah dipakai untuk menjalankan
  suite ini. Bila run pertama merah hanya di MySQL, itulah penyebab yang pertama diperiksa.
- **`build-check`**: `npm ci` dan `npm run build` **tidak dijalankan** di sandbox (disk sempit; dilarang oleh instruksi). Pada run pertama,
  peringatan "Bundel tidak sinkron" mungkin muncul dan itu memang yang dicari (nama berkas di `public/build/assets` memuat hash isi;
  perbedaan versi alat atau `package-lock.json` mengubahnya). Risiko lain yang tidak teruji: `npm ci` gagal bila `package-lock.json` tidak
  sinkron dengan `package.json`; karena pekerjaan ini `continue-on-error`, itu hanya terlihat sebagai langkah merah, tidak menggagalkan PR.
- **Waktu total ≤ 10 menit**: perkiraan (tes ±50 detik lokal ditambah pemasangan PHP, MySQL, dan Composer), tidak diukur di runner. *Catatan sejarah (L-13b): perkiraan ini sudah lama usang; suite kini 6.000-an tes dan ±22 menit di MySQL 8 lokal, sehingga batas job `tests` menjadi 40 menit (lihat bagian pengaman di atas). Teks perkiraan awal dibiarkan apa adanya.*
- **Pin ke tag mayor, bukan SHA commit**: lebih mudah dirawat, tetapi lebih longgar; pin SHA plus Dependabot adalah usulan lanjutan.
