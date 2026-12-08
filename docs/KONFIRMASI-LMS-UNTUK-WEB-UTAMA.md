# Konfirmasi Tim LMS untuk Developer Web Utama (PR #45 dan #49)

Tanggal: 8 Desember 2026
Dari: tim LMS Trilogika Edutama
Untuk: developer web utama (`web-trilogika-utama`)
Dasar: audit repo LMS terhadap dokumen koordinasi PR #45 dan #49, serta pembacaan langsung kode web utama (`LmsWebhookController`, `LmsCertificateController`, `LmsService`, `docs/LMS-WEBHOOK-HMAC.md`).
Perbaikan sisi LMS: PR integrasi LMS: https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/5, dokumen teknis di `docs/integrasi-web-utama/README.md`.

---

## Ringkasan

| # | Pertanyaan | Jawaban |
|---|---|---|
| 1 | Ada LMS lain di produksi yang memanggil `/api/lms/certificates`? | **Tidak ada.** Hanya satu LMS di produksi. Dan LMS ini sendiri **tidak memanggil** endpoint itu (tidak ada kode klien sertifikat di LMS). **PR #45 aman di-merge** dari sisi LMS. |
| 2 | Webhook web utama diverifikasi dengan HMAC atau secret mentah? | **HMAC saja**, sesuai kode `LmsWebhookController` (`hash_hmac('sha256', "{timestamp}.{raw_body}", secret)`, toleransi 300 detik, signature sekali pakai). Secret mentah ditolak 401. **Pengirim LMS lama memakai secret mentah, jadi sinkron kursus LMS → web utama ditolak 401 sampai patch LMS (PR LMS #5) dideploy.** Patch sudah dibuat dan terbukti kompatibel (lihat bagian Bukti). |
| 3 | URL login produksi LMS | **Domain: kemungkinan besar `https://lms.trilogikaedutama.id`** (dari path server di dokumen audit LMS; belum dikonfirmasi tim hosting). **Halaman login: `{domain}/login`.** Halaman `{domain}/` adalah landing page LMS, bukan redirect ke login. Karena PR #49 menulis `Silakan login di: <asal LMS_API_URL>` tanpa path, pengguna akan mendarat di landing page. Usul: tambahkan `/login` di `LmsService::loginUrl()`. |
---

## 1. Sertifikat (`POST /api/lms/certificates`, PR #45)

- Tidak ada klien lain, dan LMS tidak memanggil endpoint ini. Perubahan kontrak (201 baru / 200 sudah ada / 503 lock / 422 program terhapus; `course_id` opsional; `jenis_kelamin` `Laki-Laki|Perempuan|L|P`) tidak merusak siapa pun di sisi LMS.
- Kalau nanti ada klien (LMS atau lainnya), mereka harus memperlakukan **200 dan 201 sama-sama sukses** dan **503 sebagai "coba lagi"**.

## 2. Webhook `course.updated` / `course.created` (LMS → web utama)

**Status LMS sebelum patch:** LMS mengirim header `X-LMS-Signature` yang **isinya secret mentah** (tanpa timestamp), dan bila `LMS_WEBHOOK_SECRET` kosong memakai nilai bawaan `default-webhook-secret`. Web utama sudah menolak skema ini (401). Artinya sinkron kursus dari LMS ke web utama tidak jalan sampai LMS dipatch. Webhook otomatis (observer) di LMS memang sudah dinonaktifkan; yang bisa dipakai hanya perintah manual `php artisan courses:sync-to-main`.

**Sesudah patch (PR integrasi LMS):**

- Header: `X-LMS-Timestamp` (unix detik) dan `X-LMS-Signature = hex(hmac_sha256("{timestamp}.{raw_body}", secret))`. Body JSON dipakai **byte-per-byte sama** untuk menghitung signature dan untuk dikirim (`withBody`), jadi tidak ada selisih re-encode.
- Timestamp dan signature **dibuat baru di setiap percobaan** (retry), jadi retry tidak terbentur aturan "signature sekali pakai" atau toleransi 300 detik.
- Retry maksimum 3 percobaan (jeda 1 dtk dan 3 dtk) hanya untuk gagal sambung dan HTTP 408/425/429/500/502/503/504. **Tidak** retry untuk 401/403/404/422.
- Respons `200 "Program deleted, event ignored"` (PR #45) dianggap sukses dan ditandai "diabaikan" di output perintah. Balasan ini baru muncul setelah PR #45 di-merge.
- Galat jaringan/TLS (sertifikat web utama kedaluwarsa, koneksi di-reset, dst.) tidak menghentikan perintah: dicatat per kursus sebagai gagal, diulang, lalu lanjut ke kursus berikutnya.
- Secret: env LMS `WEB_UTAMA_WEBHOOK_SECRET` (nama lama `LMS_WEBHOOK_SECRET` tetap terbaca) **harus sama persis** dengan `LMS_WEBHOOK_SECRET` di `.env` web utama. Nilai bawaan `default-webhook-secret` **dihapus**: kosong berarti tidak ada request yang dikirim, dan perintah berhenti dengan pesan yang jelas.
- Timeout request 10 detik (di bawah timeout 15 detik di PR #49 sisi Anda, jadi LMS yang menyerah lebih dulu, bukan web utama).
- Isi payload tidak berubah. Ingat perilaku sisi Anda: `course.updated` hanya menyinkronkan **harga dan status** ("create-only" untuk sisanya).

**Urutan aktivasi (wajib bersamaan):**

1. Web utama: pastikan `LMS_WEBHOOK_SECRET` terisi (kalau kosong, semua request 401).
2. LMS: deploy PR integrasi, isi `WEB_UTAMA_WEBHOOK_URL` dan `WEB_UTAMA_WEBHOOK_SECRET` dengan nilai yang sama.
3. Jam server LMS harus sinkron (selisih lebih dari 300 detik = 401).
4. Uji dengan `php artisan courses:sync-to-main`; hasil `✓` diterima, `○` diabaikan, `✗` gagal beserta sebabnya.

## 3. Reset password / enroll dari web utama ke LMS (`/api/v1`)

- Respons API tidak berubah: `POST /api/v1/enroll` dan `POST /api/v1/reset-password` tetap 200 / 401 / 422 (email tidak terdaftar) / 429 (throttle 60 detik) / 500.
- **Yang berubah:** email tautan atur/reset password kini dikirim **setelah respons API terkirim** (bukan di dalam request), jadi request dari web utama tidak lagi
  menggantung pada SMTP yang lambat (batas 15 detik di sisi Anda). Bawaannya **tanpa antrean/worker** supaya email tidak hilang bila worker belum ada di produksi;
  mode antrean (`API_RESET_MAIL_MODE=queue`) tersedia dan hanya dipakai bila worker sudah dipastikan berjalan.
- Konsekuensi untuk Anda: 200 berarti "tautan dibuat dan pengiriman email dijadwalkan", **bukan** "email sudah sampai". Kegagalan SMTP tidak lagi muncul sebagai 500 (dicatat di log LMS).
  Tampilkan teks yang tidak menjanjikan waktu tiba.
- Timeout SMTP LMS dibatasi 10 detik (`MAIL_TIMEOUT`), sebelumnya tidak terbatas.
- LMS **tidak pernah** mengirim password atau blok `credentials` di respons. Kalau web utama masih menampilkan/menyimpan blok `credentials` dari respons LMS, itu kode mati dan sebaiknya dihapus.
- Sebaiknya web utama menangani 429 (tunjukkan "coba lagi dalam 1 menit") dan 422 secara eksplisit, bukan sebagai error umum.

## 4. Perubahan lain di LMS yang menyentuh API

- `GET /api/v1/courses/{id}` **tidak lagi** mengembalikan field `content` dari lesson (PR Paket C, #4 di repo LMS). Kalau web utama membaca `content` lesson dari endpoint ini, minta konfirmasi dulu. `GET /api/v1/courses` tidak terdampak.
- Auth tetap `X-API-KEY`; bila `LMS_API_KEY` di LMS kosong, semua request ditolak (fail-closed).

## 5. Bukti interoperabilitas (dijalankan, bukan asumsi)

Request asli yang dibuat oleh kode pengirim LMS yang baru dikirim ke **controller webhook asli web utama** (salinan repo web utama, tes Laravel):

| Skenario | Hasil |
|---|---|
| Request LMS baru, `course.created` | 200 diterima |
| Request LMS baru, `course.updated` (harga 150000 → 175000) | 200, harga berubah |
| Request yang sama dikirim ulang (replay) | 401 |
| Skema lama (secret mentah) | 401 |
| Secret salah | 401 |

Tes asli web utama `LmsWebhookSignatureTest` (16 tes) tetap lulus pada salinan tersebut. Berkas interop ada di `docs/integrasi-web-utama/interop/` (pembuat request + salinan tes sisi web) dan bisa Anda jalankan sendiri; langkahnya ada di README.

Suite LMS setelah patch: **415 tes lulus** (2105 assertion). Patch ini sudah ditinjau adversarial oleh tiga reviewer independen (kontrak HMAC, operasi email/antrean, kualitas tes); temuan yang terbukti (galat TLS/cURL yang lolos sebagai exception, email hilang bila worker belum ada, timeout SMTP bernilai 0) sudah diperbaiki dan dikunci dengan tes.

## 6. Yang belum bisa dipastikan dari sisi kami (jujur)

Hal berikut hanya bisa dicek di server produksi:

1. **Worker antrean di produksi.** Tidak diperlukan untuk reset password (mode bawaan tidak memakai antrean), tetapi notifikasi lain LMS (invoice, pendaftaran, reminder) memakainya, dan repo tidak menjadwalkan `queue:work` (audit H8). Cek `QUEUE_CONNECTION` dan isi tabel `jobs`. Jangan menyalakan worker sebelum memeriksa backlog (email lama bisa terkirim sekaligus).
   Juga belum terverifikasi: apakah handler PHP cPanel melepas respons lebih dulu (`fastcgi_finish_request`); bila tidak, email tetap terkirim tetapi respons menunggu SMTP (maksimal 10 detik).
2. **`APP_URL` produksi LMS** harus `https://<domain-lms>` (tautan di email dibuat dari `APP_URL` bila dikirim dari worker/CLI).
3. **Domain dan path login produksi** (lihat jawaban #3).
4. **Apakah `LMS_WEBHOOK_SECRET` di web utama sudah terisi**, dan nilainya sama dengan sisi LMS.

## 7. Permintaan balik ke tim web utama

1. Konfirmasi `LMS_WEBHOOK_SECRET` produksi terisi, dan sepakati cara menyalurkan nilainya ke tim LMS (jangan lewat chat terbuka).
2. Konfirmasi nilai `LMS_API_URL` produksi (`https://<domain-lms>/api/v1`) dan setuju menambah `/login` pada URL login di PR #49.
3. Konfirmasi web utama tidak membaca `content` lesson dari `/api/v1/courses/{id}`.
4. Setelah PR #45 di-merge: jalankan `php artisan courses:sync-to-main` dari LMS untuk uji ujung ke ujung, dan beri tahu hasilnya (✓/○/✗).

Dengan 1 dan 2 terjawab, dari sisi LMS tidak ada alasan menahan merge PR #45 maupun #49.
