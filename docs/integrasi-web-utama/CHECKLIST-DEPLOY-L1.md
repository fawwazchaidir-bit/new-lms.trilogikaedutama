# L-1: Checklist deploy terkoordinasi LMS ↔ Web Utama

Ini **checklist**, bukan eksekusi: deploy produksi dikerjakan manusia (cPanel tanpa SSH, lewat File Manager/Git + cron sekali jalan).
Urutan penting karena beberapa perubahan baru bermakna bila sisi lain sudah siap. Centang dan catat jam tiap langkah.

Rujukan: [`README.md`](README.md) (kontrak lengkap), [`../KONFIRMASI-LMS-UNTUK-WEB-UTAMA.md`](../KONFIRMASI-LMS-UNTUK-WEB-UTAMA.md) (pernyataan untuk tim web utama).

## A. Sebelum deploy (bisa dikerjakan kapan saja)

- [ ] **Putuskan jendela deploy** di luar jam ramai pendaftaran/pembayaran; kabari tim web utama.
- [ ] **Backup**: dump database LMS + salin `.env` LMS (File Manager → unduh). Catat nama berkas dan jam.
- [ ] **Pastikan versi LMS di produksi** sudah pasca-`c281372` (27 Feb 2026): buka `app/Http/Controllers/Api/EnrollmentApiController.php` di server dan pastikan **tidak ada** `'credentials'`. Bila masih ada, deploy ini mendesak (password acak pengguna baru masih bocor di respons).
- [ ] **Catat waktu deploy `c281372` yang sebenarnya** (tanggal file / riwayat deploy hosting). Dipakai sebagai `--before` untuk L-6.
- [ ] Web utama: pastikan PR #45 dan #49 sudah ter-deploy di produksi (balasan `200 "Program deleted, event ignored"`, timeout 15 detik, validasi payload).
- [ ] Web utama: baca `credentials` di `Admin/EnrollmentController` / `enrollment/index.blade.php` sudah diganti membaca `is_new_user` (kode lama itu mati dan membuat pengguna baru selalu tampil "User sudah ada").
- [ ] Siapkan secret webhook baru: `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"`. **Jangan** ditempel di chat/tiket; simpan di pengelola password.
- [ ] Cek jam server LMS dan web utama sinkron (selisih > 300 detik = 401).
- [ ] Cek `APP_URL` di `.env` LMS = `https://<domain-lms>` (tautan atur-password dari perintah/worker dibuat dari nilai ini).
- [ ] Cek `MAIL_MAILER=smtp` (bukan `log`), `MAIL_TIMEOUT` (kosong = 10 detik), dan batas email per jam di cPanel (menentukan `--limit` L-6).
- [ ] Cek `APP_ENV=production`, `APP_DEBUG=false` di `.env` LMS (halaman debug Laravel menampilkan isi request termasuk password dan API key).
- [ ] Putuskan mode email API: **biarkan `API_RESET_MAIL_MODE` kosong** (= `after_response`, tanpa worker). Pakai `queue` hanya bila `queue:work` terbukti berjalan (lihat README §2).

## B. Deploy (urutan)

1. [ ] **Web utama lebih dulu** (bila ada perubahan baru yang belum live): `LMS_WEBHOOK_SECRET` terisi dengan secret baru di `.env` web utama. Selama LMS belum dipatch, webhook LMS lama memang ditolak 401 (tidak ada yang rusak yang tadinya jalan).
2. [ ] **LMS**: deploy kode (PR #5 dan PR L-2…L-6 ini, dalam urutan merge). Jangan menimpa `.env`.
3. [ ] **LMS `.env`**: isi `WEB_UTAMA_WEBHOOK_URL=https://<domain-web-utama>/api/webhooks/lms/course-update` dan `WEB_UTAMA_WEBHOOK_SECRET=<secret yang sama persis>`.
4. [ ] **LMS**: jalankan `php artisan optimize:clear` (cron sekali jalan; `>> storage/logs/cron-once.log 2>&1`). Tanpa ini konfigurasi lama masih ter-cache.
5. [ ] **LMS**: `php artisan migrate --force` hanya bila ada migrasi baru di rilis ini (rilis L-2…L-6 **tidak menambah migrasi**; pastikan juga migrasi PR sebelumnya sudah jalan).
6. [ ] **Smoke test webhook**: `php artisan courses:sync-to-main` → harapkan `✓`/`○` per kursus dan kode keluar 0. `✗ HTTP 401` = secret/jam tidak cocok; `✗ ... tidak sesuai kontrak` = data kursus LMS (mis. judul kosong) yang harus dibenahi.
7. [ ] **Smoke test API dari web utama** (lewat admin web utama atau `curl` dengan `X-API-KEY`):
   - [ ] enroll email baru → 200, `is_new_user: true`, **tanpa** `credentials`; email "Selamat bergabung" dan "atur password" tiba.
   - [ ] enroll email + kursus yang sama lagi → 200, `is_new_user: false`, **tidak ada email kedua**.
   - [ ] reset-password dua kali berturut-turut → 200 lalu 429 dengan `retry_after`.
   - [ ] respons enroll/reset terasa cepat (< 5 detik) walau SMTP lambat.
   - [ ] `GET /api/v1/courses` → tiap item punya `id` dan `title`.
8. [ ] **Pantau `storage/logs/laravel.log`** 24 jam: cari `email tautan gagal dikirim`, `email pendaftaran`, `tidak sesuai kontrak`.

## C. L-6: akun lama (setelah deploy stabil, **keputusan pemilik sistem**)

1. [ ] **Dry-run di produksi** (cron sekali jalan, tidak mengubah apa pun):
   `cd <folder-lms> && php artisan lms:reset-legacy-enroll-passwords --before="<waktu deploy c281372>" >> storage/logs/cron-once.log 2>&1`
2. [ ] Baca angka **TARGET** dan "tidak bisa dipastikan". Bandingkan dengan perkiraan jumlah peserta yang daftar lewat web utama.
3. [ ] Putuskan: hanya TARGET, atau `--include-touched`? (yang kedua bisa memaksa orang yang sudah mengganti password sendiri memakai tautan.)
4. [ ] Siapkan komunikasi singkat ke peserta (email atur-password datang dari alamat LMS; tautan 60 menit; sesudahnya pakai "Lupa password").
5. [ ] Jalankan bertahap, mis. cron per jam: `php artisan lms:reset-legacy-enroll-passwords --execute --yes --before="..." --limit=<di bawah batas email/jam>`.
6. [ ] Ulangi dry-run sampai TARGET = 0; cek log untuk `email gagal dikirim` (akun itu tetap berpassword lama dan dicoba lagi di jalankan berikutnya).
7. [ ] **Hapus cron L-6** setelah selesai.

## D. Rollback

- Kode LMS: kembalikan berkas ke rilis sebelumnya dari backup/Git. Tidak ada migrasi di rilis L-2…L-6, jadi database tidak perlu dikembalikan.
- Webhook bermasalah: kosongkan `WEB_UTAMA_WEBHOOK_SECRET` (LMS berhenti mengirim; web utama tidak terpengaruh), lalu `optimize:clear`.
- L-6 yang sudah jalan **tidak bisa di-rollback** (password lama sengaja dibuang); pemulihan = pemilik memakai tautan/"Lupa password".

## E. Yang tidak bisa diverifikasi dari luar produksi (isi saat deploy)

| Hal | Cara cek | Hasil |
|---|---|---|
| Versi kode LMS sekarang di server | buka berkas controller, cari `credentials` | |
| Waktu deploy `c281372` | riwayat deploy/tanggal berkas | |
| `.env`: `APP_ENV`, `APP_DEBUG`, `MAIL_MAILER`, `APP_URL`, `API_RESET_MAIL_MODE`, `QUEUE_CONNECTION` | File Manager | |
| Respons dilepas sebelum email dikirim (`fastcgi_finish_request`) | ukur waktu respons enroll dengan SMTP sengaja lambat | |
| Secret webhook web utama bukan nilai bawaan lama (`default-webhook-secret`) | cek `.env` web utama | |
| Raw Access Log cPanel memuat `?password=` (rute lama `GET /api/v1/auth`) | cari di Raw Access Logs | |
