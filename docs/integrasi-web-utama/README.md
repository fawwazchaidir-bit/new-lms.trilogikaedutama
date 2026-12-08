# Integrasi LMS ↔ Web Utama: sisi LMS

Berlaku untuk branch ini. Kontrak sisi penerima: `docs/LMS-WEBHOOK-HMAC.md` di repo web utama (`web-trilogika-utama`).
Pernyataan untuk developer web utama: [`../KONFIRMASI-LMS-UNTUK-WEB-UTAMA.md`](../KONFIRMASI-LMS-UNTUK-WEB-UTAMA.md).

## 1. Webhook kursus LMS → web utama (HMAC)

| | |
|---|---|
| Pengirim | `App\Services\WebUtamaWebhook` (dipakai `php artisan courses:sync-to-main` dan `CourseObserver`) |
| Tujuan | `WEB_UTAMA_WEBHOOK_URL`, mis. `https://<domain-web-utama>/api/webhooks/lms/course-update` |
| Header | `X-LMS-Timestamp` (unix detik), `X-LMS-Signature` = `hex(hmac_sha256("{timestamp}.{raw_body}", secret))` |
| Retry | maks. 3 percobaan (jeda 1 dtk, 3 dtk) untuk gagal sambung dan HTTP 408/425/429/500/502/503/504 (status 5xx lain, mis. 501 atau 520-524 dari proxy, tidak diulang); **tidak** untuk 401/403/404/422. Timestamp dan signature dibuat baru di tiap percobaan. |
| Secret | `WEB_UTAMA_WEBHOOK_SECRET`, **sama persis** dengan `LMS_WEBHOOK_SECRET` di `.env` web utama. Tidak ada nilai bawaan: kosong = tidak ada yang dikirim. |
| Nama env lama | `MAIN_WEB_WEBHOOK_URL` dan `LMS_WEBHOOK_SECRET` masih dibaca bila nama baru kosong. |
| Respons web utama `200 "Program deleted, event ignored"` | dianggap sukses (ditandai "diabaikan" di output perintah). Balasan ini baru ada setelah PR #45 web utama di-merge; sebelumnya web utama membuat ulang program yang sudah dihapus admin. |
| Galat jaringan/TLS (sertifikat kedaluwarsa, koneksi di-reset, dll.) | tidak melempar exception: dilaporkan `✗ ... Tidak dapat tersambung ...` dan diulang; perintah lanjut ke kursus berikutnya. |

Webhook otomatis (observer) **tetap nonaktif** seperti sebelumnya (`app/Models/Course.php`); yang berjalan hanya perintah manual.

### Aktivasi di produksi (cPanel tanpa SSH)

1. Buat secret sekali: `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"`.
2. Isi **dua sisi bersamaan**: `.env` LMS `WEB_UTAMA_WEBHOOK_SECRET=` dan `WEB_UTAMA_WEBHOOK_URL=`; `.env` web utama `LMS_WEBHOOK_SECRET=`.
   Bila `.env` LMS sudah punya `LMS_WEBHOOK_SECRET` yang sama dengan web utama, tidak perlu mengubah apa pun.
3. Pastikan jam server LMS sinkron (web utama menolak selisih > 300 detik).
4. `optimize:clear` lewat cron sekali jalan (konfigurasi baru dibaca lewat `config()`).
5. Uji lewat cron sekali jalan: `cd <folder-lms> && /opt/alt/php82/usr/bin/php artisan courses:sync-to-main >> storage/logs/cron-once.log 2>&1`, lalu baca log.
   Keluaran: `✓` diterima, `○` diabaikan web utama, `✗` gagal (disertai sebabnya, mis. `HTTP 401`). Kode keluar non-nol bila ada yang gagal.

### Bukti interoperabilitas

`interop/capture.php` menjalankan pengirim LMS yang asli dan menyimpan request-nya; `interop/LmsRealRequestTest.php.txt` (ganti ekstensi
menjadi `.php`, taruh di `tests/Feature/Interop/` repo web utama) mengirimkannya ke controller webhook web utama yang asli:
diterima (created dan updated), replay → 401, skema lama (secret mentah) → 401, secret salah → 401.

```bash
php docs/integrasi-web-utama/interop/capture.php /tmp/lms-out.json          # di repo LMS
LMS_OUT=/tmp/lms-out.json php vendor/bin/phpunit tests/Feature/Interop/LmsRealRequestTest.php   # di repo web utama
```

Catatan: request hasil `capture.php` ditandatangani dengan jam saat dibuat dan web utama menolak yang lebih tua dari 300 detik, jadi jalankan tes segera
setelah capture. Tes tanpa `LMS_OUT` akan error (bukan skip); hapus berkas tes dari repo web utama setelah dipakai, jangan di-commit.

## 2. Email tautan atur/reset password dari API

`POST /api/v1/enroll` (pengguna baru) dan `POST /api/v1/reset-password` membuat token reset lalu mengirim emailnya
**tanpa menahan respons API** (web utama menunggu 15 detik setelah PR #49; sebelumnya 30 detik). Kode status API tidak berubah (enroll: 200 / 401 / 422 / 500; reset-password: 200 / 401 / 422 / 429 / 500).
Alur "lupa password" di web LMS (Breeze) tidak berubah.

Dua mode, dipilih lewat `API_RESET_MAIL_MODE` di `.env`:

| Mode | Cara kerja | Syarat |
|---|---|---|
| `after_response` (**bawaan**) | Email dikirim di proses yang sama **setelah** respons terkirim (`defer()`, Laravel 11). Tidak lewat tabel `jobs`. | Tidak butuh worker. Aman di cPanel tanpa daemon. |
| `queue` | Email diantrekan (`QueuedResetPassword`, tabel `jobs`) dan dikirim worker. | **Hanya** bila `queue:work` benar-benar berjalan (cron). Tanpa worker email tidak pernah terkirim, sementara API tetap membalas 200. |

Kenapa bawaannya `after_response`: audit LMS (temuan H8) mencatat repo ini tidak menjadwalkan `queue:work`, dan status worker di produksi
belum bisa dipastikan dari luar. Dengan `queue` tanpa worker, pembeli baru (password acaknya tidak pernah dikirim) tidak punya jalan masuk.

Catatan perilaku:

- Kegagalan SMTP tidak lagi menjadi `500` di API (respons sudah terkirim); dicatat di `storage/logs/laravel.log` sebagai
  `API reset password: email tautan gagal dikirim`. Pantau log ini setelah rilis.
- Di PHP-FPM/LiteSpeed respons benar-benar dilepas lebih dulu (`fastcgi_finish_request`). Di handler PHP yang tidak mendukungnya, email tetap
  terkirim tetapi respons baru selesai sesudahnya (tidak lebih buruk dari sebelumnya). `MAIL_TIMEOUT` membatasi **tiap operasi soket**, bukan total pengiriman: SMTP yang lambat tetapi masih membalas bisa memakan puluhan detik. **Belum diverifikasi di server produksi.**
- Mode `queue`: job dengan token yang sudah diganti permintaan reset berikutnya, atau sudah kedaluwarsa (60 menit), **tidak dikirim** (`shouldSend`).
  Token reset ikut tersimpan di payload tabel `jobs` sampai diproses (dan di `failed_jobs` bila gagal); biasakan `queue:prune-failed`.
- Tautan di email memakai `APP_URL` bila dikirim dari worker (CLI), jadi `APP_URL` produksi harus `https://<domain-lms>`.

### Bila ingin pindah ke `queue`

1. Cek `QUEUE_CONNECTION` produksi dan `SELECT COUNT(*) FROM jobs;`. Backlog lama (invoice, notifikasi pendaftaran, dst.) akan terkirim sekaligus
   begitu worker pertama kali jalan; putuskan dulu apakah itu diinginkan.
2. Pasang cron worker, mis. `* * * * * cd <folder-lms> && php artisan queue:work database --stop-when-empty --max-time=50`.
3. Baru set `API_RESET_MAIL_MODE=queue`, lalu `optimize:clear`.

## 3. Timeout SMTP

`config/mail.php` → `smtp.timeout` kini `MAIL_TIMEOUT` (bawaan **10 detik**), sebelumnya `default_socket_timeout` PHP (60 detik). Ini batas **per operasi soket** (sambung, tiap balasan SMTP), bukan total pengiriman.
Berlaku untuk semua email lewat SMTP (request maupun worker). Naikkan `MAIL_TIMEOUT` bila server SMTP Anda memang lambat.
Nilai kosong, `0`, atau `null` kembali ke 10 detik, dan nilai negatif jadi 1 detik (tidak pernah 0, yang membuat semua email SMTP gagal).
