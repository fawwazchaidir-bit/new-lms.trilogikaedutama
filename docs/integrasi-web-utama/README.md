# Integrasi LMS ↔ Web Utama: sisi LMS

Berlaku untuk branch ini. Kontrak sisi penerima: `docs/LMS-WEBHOOK-HMAC.md` di repo web utama (`web-trilogika-utama`).
Pernyataan untuk developer web utama: [`../KONFIRMASI-LMS-UNTUK-WEB-UTAMA.md`](../KONFIRMASI-LMS-UNTUK-WEB-UTAMA.md).

## 1. Webhook kursus LMS → web utama (HMAC)

| | |
|---|---|
| Pengirim | `App\Services\WebUtamaWebhook` (dipakai `php artisan courses:sync-to-main` dan `CourseObserver`) |
| Tujuan | `WEB_UTAMA_WEBHOOK_URL`, mis. `https://<domain-web-utama>/api/webhooks/lms/course-update` |
| Header | `X-LMS-Timestamp` (unix detik), `X-LMS-Signature` = `hex(hmac_sha256("{timestamp}.{raw_body}", secret))` |
| Retry | 1 percobaan awal + **maks. 3 pengulangan** (jeda 1, 3, 9 detik) untuk gagal sambung/timeout dan HTTP 408/425/429/500/502/503/504 (status 5xx lain, mis. 501 atau 520-524 dari proxy, tidak diulang); **tidak** untuk 400/401/403/404/422. Timestamp dan signature dibuat baru di tiap percobaan. |
| Payload `course` | `id` (integer), `title`, `slug`, `status` (`published` = aktif; huruf kecil), `price` (angka), `description` / `category_name` / `thumbnail` (**string atau null, tidak pernah array/objek**). `course.deleted` hanya butuh `id`. Payload yang tidak memenuhi bentuk ini ditolak **di LMS** (tidak ada request ke web utama; `✗ Data kursus tidak sesuai kontrak web utama: ...`). |
| Harga | Angka apa adanya (`150000.00` → `150000`). **Tidak pernah dikarang menjadi 0**: bagi web utama `0` berarti gratis/langsung lunas. Harga kosong atau tidak valid → kunci `price` **dihilangkan** (web utama menyimpan NULL dan menolak pendaftaran sampai admin menetapkan harga). |
| Perlakuan respons | `200`/`201` = sukses. `200 "Program deleted, event ignored"` = sukses (diabaikan). `400`/`422`/`401` = **tidak diulang**, dilaporkan dengan sebab. `503` ("Busy, please retry"), `500`, timeout/gagal sambung = diulang (maks. 3x, backoff 1/3/9 dtk). |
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
  `API: tautan atur password gagal dikirim` (pendaftaran: `API: email pendaftaran gagal dikirim`; mode antrean: `... gagal diantrekan`), dengan `user_id` tanpa isi email/token. Pantau log ini setelah rilis.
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

## 4. Kontrak API server-to-server (L-3, L-4)

Semua endpoint memakai header `X-API-KEY`. Pesan galat selalu berbahasa Indonesia dengan bentuk tetap `{"success": false, "message": "...", "errors": {...}}` (422).

| Endpoint | Kontrak |
|---|---|
| `POST /api/v1/enroll` | 200: `{"success":true,"message":"...","is_new_user":bool,"enrolled":true,"user":{id,name,email},"data":{"is_new_user":bool,"enrolled":true,"user":{...}}}`. `is_new_user` ada di **dua tempat**: di dalam `data` (wrapper `LmsService` web utama mengembalikan JSON LMS utuh sebagai `$result['data']`, jadi web membacanya sebagai `$result['data']['is_new_user']`) dan di level atas (klien lama). Selalu boolean. **Tidak pernah ada `credentials`/password** di respons mana pun. |
| | Idempoten untuk email + kursus yang sama: panggilan ulang tidak membuat user/enrollment kedua dan **tidak mengirim email ganda** (email pendaftaran hanya bila akses berubah; tautan atur-password hanya untuk user baru). Email dibandingkan tanpa membedakan huruf besar/kecil. |
| | Respons tidak menunggu SMTP: email pendaftaran dan tautan atur-password dikirim **setelah respons** (mode `after_response`, bawaan) atau diantrekan (mode `queue`). |
| | **Masa akses (L-8):** bentuk respons tidak berubah (tidak ada `expires_at`). Bawaan: peserta dari web utama tanpa batas waktu (E17). Bila LMS dikonfigurasi dengan `WEB_ENROLL_ACCESS_DAYS=730`, pendaftaran BARU berlaku 730 hari; panggilan ulang untuk email dan kursus yang sama tidak memperpanjang, tidak memulihkan akses yang sudah habis, dan tidak mengubah enrollment lama. Lihat `docs/paket-e/L8-AKSES-WEB-2-TAHUN.md`. Email pendaftaran menyebut tanggal habis bila akses berbatas ("Akses ke semua materi kursus sampai {tanggal}. Perpanjangan tersedia di LMS menjelang masa akses berakhir.") dan "tanpa batas waktu" bila tanpa batas (tidak ada lagi kalimat "selamanya"). **Perpanjangan peserta web dilakukan di LMS; web tidak menjual perpanjangan; arahkan pertanyaan perpanjangan ke halaman kursus LMS** (checkout LMS, harga LMS, aturan masa akses LMS); kursus yang tidak dapat diperpanjang di LMS menampilkan "hubungi admin" (`docs/paket-e/L9-PERPANJANGAN-PESERTA-WEB-DAN-TEKS-AKSES.md`). |
| `POST /api/v1/reset-password` | 200: `{"success":true,"message":"..."}` tanpa `credentials`. 422 email tidak terdaftar/format salah. **429** bila diminta lagi dalam 60 detik: `{"success":false,"message":"... N detik.","retry_after":N}` plus header `Retry-After: N` (N = sisa detik throttle, minimal 1). |
| `GET /api/v1/courses` | `{"success":true,"data":[{id,title,slug,price,thumbnail,description,category_id}]}`, hanya kursus `published`; `id` dan `title` ada di **setiap** item. Daftar kosong = `data: []`, bukan galat. |
| `GET /api/v1/courses/{id}` | detail kursus; 404 `Kursus tidak ditemukan.` |

Tes yang mengunci kontrak ini: `tests/Feature/Security/ApiContractL3L4Test.php`, `ApiEnrollmentTest.php`, `ApiResetPasswordQueueTest.php`.

## 5. Akun lama yang password-nya pernah dikembalikan lewat API (L-6)

Sebelum perbaikan `c281372` (27 Feb 2026) `POST /enroll` mengembalikan password acak akun baru dalam respons. Selama pemilik belum menggantinya,
password itu masih berlaku. Perintah berikut menghitung dan (hanya dengan `--execute`) memperbaikinya:

```bash
php artisan lms:reset-legacy-enroll-passwords                       # DRY-RUN (bawaan): hanya menghitung
php artisan lms:reset-legacy-enroll-passwords --before="2026-02-27 13:30:00"   # geser batas ke waktu deploy c281372 yang sebenarnya di produksi
php artisan lms:reset-legacy-enroll-passwords --execute --yes --limit=100       # bertahap; ulangi per jam lewat cron
```

Cara pengenalan akun (tidak ada kolom penanda asal akun atau "password pernah diganti", jadi memakai bukti tak langsung):

| Syarat | Alasan |
|---|---|
| hanya peran `student`, dibuat sebelum `--before` | akun hasil enroll API sebelum perbaikan |
| tidak punya transaksi di LMS | peserta yang daftar sendiri lalu membeli punya baris `transactions` |
| pendaftaran pertama dibuat ±`--window` detik (bawaan 5) dari saat akun dibuat | API membuat user + enrollment dalam satu request |
| `updated_at` = `created_at` | semua alur ganti password/profil memakai Eloquent sehingga menyentuh `updated_at` (login/logout tidak) |

Akun yang sudah diproses perintah ini dicatat di tabel `legacy_password_resets` (migrasi baru; `--execute` menolak jalan tanpa tabel itu) dan **tidak pernah diproses lagi**, termasuk dengan `--include-touched`: `updated_at` bergeser oleh perintah itu sendiri dan oleh pemilik yang memasang password sendiri, jadi tidak bisa dipakai sebagai penanda. `--exclude-ids=1,2` melewati akun tertentu (mis. alamat email yang terus gagal).

Akun yang cocok semua syarat kecuali `updated_at` sudah bergeser **dilaporkan terpisah** ("tidak bisa dipastikan") dan baru diproses dengan `--include-touched`.
Peserta yang mengubah profil tetapi tidak pernah mengganti password akan terhitung di sini; keputusan memasukkan mereka ada di pemilik sistem.

`--execute`, per akun: (1) buat token + kirim email tautan atur-password; **bila email gagal password lama tidak diubah** dan akun dicoba lagi di jalankan berikutnya;
(2) dalam transaksi terkunci, cek ulang syaratnya (termasuk `updated_at` yang tidak bergeser) lalu ganti password dengan `Str::random(64)` yang di-hash, putar `remember_token`, cabut sesi dan token API lama.
Password baru tidak pernah ditampilkan, dicatat, atau dikirim. Berhenti otomatis setelah `--max-failures` (5) email gagal berturut-turut (biasanya batas kirim SMTP hosting).
Laju: `--limit` akun per jalankan dan `--pause-ms` (1000) antar email; sesuaikan dengan batas email per jam di cPanel.
Tautan berlaku 60 menit (`auth.passwords.users.expire`); sesudahnya pemilik memakai "Lupa password". `APP_URL` produksi harus benar karena tautan dibuat dari CLI.
Non-interaktif (cron) wajib `--yes`.

