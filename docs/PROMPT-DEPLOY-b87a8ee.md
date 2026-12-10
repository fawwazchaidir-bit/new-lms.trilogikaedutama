Kamu membantu saya men-deploy update LMS (Laravel 11 + Livewire 3) ke hosting cPanel produksi lewat terminal. Versi yang akan dipasang: commit b87a8ee dari branch main. Jalankan fase demi fase, laporkan ringkas di tiap akhir fase, dan BERHENTI untuk meminta persetujuan saya di titik yang bertanda [KONFIRMASI].

## Aturan keras
- Jangan pernah mencetak atau menyalin isi .env, kunci API, kunci Midtrans, password, atau token ke layar/log/chat. Untuk .env cukup laporkan "terisi/kosong" atau "sesuai/tidak sesuai".
- Jangan hapus berkas apa pun di server. Backup dulu, baru timpa.
- Jangan jalankan: lms:reset-legacy-enroll-passwords, courses:sync-to-main, migrate:fresh, db:wipe, atau perintah apa pun yang menghapus data.
- Jangan ubah WEB_UTAMA_WEBHOOK_URL / WEB_UTAMA_WEBHOOK_SECRET (biarkan kosong).
- Jika ada hasil yang tidak sesuai harapan, BERHENTI dan laporkan. Jangan menebak atau memperbaiki sendiri.

## Bahan
Berkas rilis ada di folder ~/rilis-20261210/ (sudah saya unggah):
1-app-kode.zip      kode aplikasi (tanpa vendor, public, storage, .env)
2-vendor-baru.zip   vendor/symfony/html-sanitizer, vendor/masterminds, vendor/composer
3-public-aset.zip   isi folder public (tanpa index.php dan .htaccess)
4-htaccess-baru.txt .htaccess baru (kompresi gzip)
version.txt         b87a8ee
Database produksi: trij1168_lmstrilogika. PHP minimal 8.2 dengan ekstensi dom, mbstring, xml.

## Fase 0 - Pengecekan (read-only)
1. Tentukan folder aplikasi yang benar-benar dilayani web: baca ~/public_html/index.php, lihat path ke vendor/autoload.php dan bootstrap/app.php. Sebut hasilnya sebagai APP_ROOT dan DOC_ROOT. (Ada dua kandidat: ~/public_html dan ~/laravel.)
2. Pastikan APP_ROOT/.env berisi DB_DATABASE=trij1168_lmstrilogika (cukup "cocok/tidak").
3. Laporkan sesuai/tidak: APP_ENV=production, APP_DEBUG=false, MAIL_MAILER=smtp, APP_KEY terisi, LMS_API_KEY terisi. Jika LMS_API_KEY kosong, BERHENTI dan tanya saya (versi baru menolak semua request API jika kosong).
4. Tes keamanan dari server ke domain LMS (hanya kode HTTP): /.env, /.git/config, /storage/logs/laravel.log, /composer.json harus 403/404. Jika ada yang 200, BERHENTI dan beri tahu saya.
5. Versi PHP CLI dan ekstensi dom/mbstring/xml. Sisa disk.
6. Catat kondisi awal: apakah APP_ROOT/app/Support/YouTube.php ada, dan 3 entri ERROR terakhir di storage/logs/laravel.log (waktunya saja).

## Fase 1 - Backup
1. tar.gz seluruh APP_ROOT kecuali storage/app dan storage/logs ke ~/backup-pra-b87a8ee-<tanggal>.tar.gz. Cek ukuran dan bahwa arsip bisa dibaca (tar -tzf | head).
2. Backup database: coba mysqldump dengan kredensial dari .env tanpa menampilkannya (pakai file opsi sementara di /tmp dengan chmod 600, hapus setelahnya). Jika mysqldump tidak tersedia/gagal, minta saya Export lewat phpMyAdmin.
[KONFIRMASI] Tunggu saya bilang "backup aman" sebelum lanjut.

## Fase 2 - Pasang kode (tanpa migrasi)
1. php artisan down --retry=60  (jika gagal, lanjut saja).
2. Simpan salinan APP_ROOT/vendor/composer ke ~/backup-vendor-composer-<tanggal>/.
3. unzip -o 1-app-kode.zip -d APP_ROOT
4. unzip -o 2-vendor-baru.zip -d APP_ROOT
5. Pasang aset public: ekstrak 3-public-aset.zip ke folder sementara, salin ISI folder public/ ke DOC_ROOT (rsync/cp -a, JANGAN menimpa index.php dan .htaccess yang sudah ada di DOC_ROOT). Pastikan DOC_ROOT/build/manifest.json ada.
6. Pastikan APP_ROOT/bootstrap/cache dan APP_ROOT/storage dapat ditulis (chmod 775 pada direktori jika perlu).
7. php artisan optimize:clear
8. php artisan up
9. Verifikasi: APP_ROOT/app/Support/YouTube.php, vendor/symfony/html-sanitizer, vendor/masterminds/html5 ada. curl -I halaman utama dan halaman login (200/302), dan periksa laravel.log tidak ada ERROR baru. Jika error, jalankan Rollback (di bawah) dan laporkan.

## Fase 3 - Migrasi (2 migrasi tertunda)
Migrasi: 2026_12_07_100000_add_integrity_unique_keys dan 2026_12_08_120000_create_legacy_password_resets_table.
1. php artisan migrate:status (pastikan hanya dua itu yang pending).
2. php artisan migrate --pretend dan tampilkan SQL-nya ke saya.
3. Cek duplikat (harus kosong; sudah kosong pada 10 Des):
   SELECT user_id, course_id, COUNT(*) c FROM enrollments GROUP BY user_id, course_id HAVING c > 1;
   SELECT transaction_id, COUNT(*) c FROM promo_code_usage GROUP BY transaction_id HAVING c > 1;
   Jika ada baris, BERHENTI.
[KONFIRMASI] Tunggu persetujuan eksplisit saya, lalu: php artisan migrate --force
4. php artisan migrate:status | tail -5 dan laporkan.

## Fase 4 - .htaccess (kompresi)
[KONFIRMASI] Minta persetujuan saya dulu.
1. Backup DOC_ROOT/.htaccess ke ~/htaccess-lama-<tanggal>.
2. Salin 4-htaccess-baru.txt menjadi DOC_ROOT/.htaccess.
3. Langsung tes: halaman utama, login, dan satu PDF materi. Jika ada 500, kembalikan .htaccess lama saat itu juga.
4. Cek gzip: curl -sI -H 'Accept-Encoding: gzip' ke berkas build/assets/pdf.worker.min-*.js (nama sebenarnya dari manifest.json), lihat header Content-Encoding dan Content-Type (harus JavaScript).
5. Cek header Referrer-Policy pada halaman materi video.

## Fase 5 - Penutup
1. Tulis b87a8ee ke DOC_ROOT/version.txt.
2. php artisan optimize:clear sekali lagi.
3. Laporan akhir (tabel singkat): tiap fase lulus/gagal, kode HTTP yang dicek, jumlah ERROR baru di log, hasil migrate:status, lokasi file backup.
4. Ingatkan saya untuk uji manual sebagai peserta: login, materi teks, materi PDF di HP (tajam), materi video YouTube, dashboard.

## Rollback (jika perlu, setelah lapor ke saya)
- Kode: ekstrak backup-pra-b87a8ee-*.tar.gz kembali ke APP_ROOT, kembalikan vendor/composer dari ~/backup-vendor-composer-*/, php artisan optimize:clear, php artisan up (jika artisan rusak: hapus storage/framework/down).
- Migrasi (hanya jika sudah dijalankan dan bermasalah): php artisan migrate:rollback --step=2.
- .htaccess: kembalikan dari ~/htaccess-lama-*.
