# Harness UI L-10 (Chromium + Playwright)

Bukti UI yang dapat diulang untuk `docs/paket-e/L10-HAPUS-MODUL-DAN-ARSIP-SOAL.md` bagian 7. **Bukan bagian aplikasi dan bukan tes PHPUnit**: dijalankan tangan terhadap server uji dengan database SEMENTARA.

Aturan: jangan pernah diarahkan ke database nyata. `seed-ui-l10.php` membuat pengguna dan kursus contoh (admin `admin@example.test`, kata sandi bawaan factory) dan mengubah data.

```bash
# 1. DB sementara milik sendiri (nama bebas), lalu migrasi
mysql -e "create database lms_ui_l10"        # sesuaikan hak akses
export APP_ENV=local APP_DEBUG=true APP_KEY=<kunci uji> DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 \
       DB_USERNAME=<pengguna> DB_PASSWORD=<kata sandi> DB_DATABASE=lms_ui_l10 SESSION_DRIVER=file CACHE_STORE=file
php artisan migrate --force
php docs/paket-e/harness-l10/seed-ui-l10.php          # dari akar repo

# 2. Server uji (PHP bawaan, aset dari public/build yang sudah ada), port bebas
cd public && php -S 127.0.0.1:8112 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php &

# 3. Pemeriksaan (node dengan paket playwright; chromium.launch() tanpa opsi)
BASE=http://127.0.0.1:8112 node docs/paket-e/harness-l10/ui-l10.js    # keluar dengan kode 1 bila ada yang gagal
```

Seed memberi: kursus 1 dengan 8 UK, UK 3 berisi 3 soal arsip yang sudah dikerjakan, UK 5 berisi 4 soal aktif (2 terkunci), UK 6 berisi 5 soal aktif, UK 1 berisi 2 soal aktif. Skrip memeriksa konsol (`error` dan `warning`: Alpine memakai level warning), sidebar, kurikulum (lencana, toast `fixed`, `wire:confirm` batal dan terima), dan halaman Post-Test (arsip, pulihkan, filter, pulihkan soal yatim). Ia **menghapus modul dan pelajaran** pada data contoh, jadi seed ulang pada DB baru untuk mengulang.

Aset CDN luar (sortablejs, font) diganti stub oleh skrip supaya konsol bersih dari galat jaringan; sandbox tanpa internet tidak membutuhkannya. Hentikan hanya server yang Anda mulai sendiri dan hapus DB sementara sesudahnya.
