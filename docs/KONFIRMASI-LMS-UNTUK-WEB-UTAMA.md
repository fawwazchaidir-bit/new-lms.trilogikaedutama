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

**Status LMS sebelum patch:** LMS mengirim header `X-LMS-Signature` yang **isinya secret mentah** (tanpa timestamp), dan bila kunci `LMS_WEBHOOK_SECRET` **tidak ada** di `.env` memakai nilai bawaan `default-webhook-secret` (bila kunci ada tetapi kosong, header terkirim kosong). Web utama sudah menolak skema ini (401). Artinya sinkron kursus dari LMS ke web utama tidak jalan sampai LMS dipatch. Webhook otomatis (observer) di LMS memang sudah dinonaktifkan; yang bisa dipakai hanya perintah manual `php artisan courses:sync-to-main`.

**Sesudah patch (PR integrasi LMS):**

- Header: `X-LMS-Timestamp` (unix detik) dan `X-LMS-Signature = hex(hmac_sha256("{timestamp}.{raw_body}", secret))`. Body JSON dipakai **byte-per-byte sama** untuk menghitung signature dan untuk dikirim (`withBody`), jadi tidak ada selisih re-encode.
- Timestamp dan signature **dibuat baru di setiap percobaan** (retry), jadi retry tidak terbentur aturan "signature sekali pakai" atau toleransi 300 detik.
- Retry: 1 percobaan awal + maksimum **3 pengulangan** (backoff 1, 3, 9 detik) hanya untuk gagal sambung/timeout dan HTTP 408/425/429/500/502/503/504 (termasuk `503 "Busy, please retry"`). **Tidak** retry untuk 400/401/403/404/422. `200 "Program deleted, event ignored"` = sukses.
- Respons `200 "Program deleted, event ignored"` (PR #45) dianggap sukses dan ditandai "diabaikan" di output perintah. Balasan ini baru muncul setelah PR #45 di-merge.
- Galat jaringan/TLS (sertifikat web utama kedaluwarsa, koneksi di-reset, dst.) tidak menghentikan perintah: dicatat per kursus sebagai gagal, diulang, lalu lanjut ke kursus berikutnya.
- Secret: env LMS `WEB_UTAMA_WEBHOOK_SECRET` (nama lama `LMS_WEBHOOK_SECRET` tetap terbaca) **harus sama persis** dengan `LMS_WEBHOOK_SECRET` di `.env` web utama. Nilai bawaan `default-webhook-secret` **dihapus**: kosong atau tidak ada berarti tidak ada request yang dikirim, dan perintah berhenti dengan pesan yang jelas.
- Timeout request webhook 10 detik per percobaan (batas 15 detik di PR #49 adalah untuk arah sebaliknya: web utama memanggil API LMS). Bila web utama butuh lebih dari 10 detik memproses webhook, LMS menyerah dan mengulang; signature sekali pakai di sisi Anda hanya dilepas pada respons ≥400, jadi pastikan pemrosesan webhook cepat.
- Payload `course` sesuai kontrak Anda: `id` (integer), `title`, `status` (`published` = aktif), `price` (angka), `description`/`category_name`/`thumbnail` string atau null (tidak pernah array/objek). **Harga tidak pernah dikarang jadi 0** (0 = gratis bagi Anda): harga kosong/tidak valid → kunci `price` dihilangkan. Payload yang tidak sesuai ditolak di sisi LMS sebelum dikirim. Ingat perilaku sisi Anda: `course.updated` hanya menyinkronkan **harga dan status** ("create-only" untuk sisanya).

**Urutan aktivasi (wajib bersamaan):**

1. Web utama: pastikan `LMS_WEBHOOK_SECRET` terisi (kalau kosong, semua request 401).
2. LMS: deploy PR integrasi, isi `WEB_UTAMA_WEBHOOK_URL` dan `WEB_UTAMA_WEBHOOK_SECRET` dengan nilai yang sama.
3. Jam server LMS harus sinkron (selisih lebih dari 300 detik = 401).
4. Uji dengan `php artisan courses:sync-to-main`; hasil `✓` diterima, `○` diabaikan, `✗` gagal beserta sebabnya.

## 3. Reset password / enroll dari web utama ke LMS (`/api/v1`)

- Respons sukses `POST /api/v1/enroll` selalu memuat `is_new_user` (boolean) di dalam `data` **dan** di level atas (wrapper `LmsService` Anda menaruh JSON LMS utuh di `$result['data']`, jadi `$result['data']['is_new_user']` terisi), tidak pernah memuat `credentials`/password, dan idempoten untuk email + kursus yang sama (tanpa enrollment atau email ganda). Pesan galat berbahasa Indonesia. 429 dari `reset-password` memuat `retry_after` (detik) dan header `Retry-After`.
- Kode status tidak berubah. `POST /api/v1/enroll`: 200 / 401 / 422 (validasi name, email, course_id) / 500 (tidak ada throttle 429). `POST /api/v1/reset-password`: 200 / 401 / 422 (email tidak terdaftar) / 429 (throttle 60 detik per pengguna) / 500. Satu-satunya perubahan: kegagalan SMTP tidak lagi menjadi 500 (lihat di bawah).
- **Yang berubah:** email tautan atur/reset password kini dikirim **setelah respons API terkirim** (bukan di dalam request), jadi request dari web utama tidak lagi
  menggantung pada SMTP yang lambat (batas 15 detik di sisi Anda setelah PR #49 di-merge; sebelumnya 30 detik bawaan Laravel). Bawaannya **tanpa antrean/worker** supaya email tidak hilang bila worker belum ada di produksi;
  mode antrean (`API_RESET_MAIL_MODE=queue`) tersedia dan hanya dipakai bila worker sudah dipastikan berjalan.
- Konsekuensi untuk Anda: 200 berarti "tautan dibuat dan pengiriman email dijadwalkan", **bukan** "email sudah sampai". Kegagalan SMTP tidak lagi muncul sebagai 500 (dicatat di log LMS).
  Tampilkan teks yang tidak menjanjikan waktu tiba.
- Timeout SMTP LMS (`MAIL_TIMEOUT`, bawaan 10 detik) adalah batas **per operasi soket** (tiap sambung/balasan SMTP), bukan batas total pengiriman: server SMTP yang lambat tetapi masih membalas bisa membuat satu pengiriman memakan puluhan detik (diuji: balasan 2 detik x timeout 3 detik = 12 detik sukses). Sebelumnya batasnya `default_socket_timeout` PHP (60 detik per operasi). Karena itu respons API sengaja dilepas lebih dulu (lihat di atas).
- **Versi LMS sebelum 27 Feb 2026 (commit `c281372`) mengirim blok `credentials` berisi password acak plaintext** di respons `/enroll` (pengguna baru) dan `/reset-password` (sejak 20 Jan 2026). Sejak `c281372` dan di branch ini, LMS tidak mengirim password atau `credentials` lagi (hanya tautan atur-password lewat email). Mohon: (a) pastikan produksi LMS sudah menjalankan versi pasca-`c281372` (kami minta tim hosting mengonfirmasi), (b) periksa apakah web utama menyimpan/menampilkan `credentials` lama (di `Admin/EnrollmentController`/`enrollment/index.blade.php` ada kode yang membacanya; di session, log, atau cache), dan (c) hapus kode itu: sekarang mati, dan tanpa blok tersebut web utama selalu menampilkan "User sudah ada" untuk pengguna baru, jadi sebaiknya membaca `is_new_user` dari respons.
- Sebaiknya web utama menangani 429 dari `reset-password` (tunjukkan "coba lagi dalam N detik" dari `retry_after`; juga terjadi bila reset dipanggil tepat setelah enroll pengguna baru) dan 422 secara eksplisit, bukan sebagai error umum.

## 4. Perubahan lain di LMS yang menyentuh API

- **Akan berubah setelah PR LMS #4 (Paket C, belum di-merge) masuk:** `GET /api/v1/courses/{id}` tidak lagi mengembalikan field `content` dari lesson. Sampai itu, `content` masih ikut di respons. Kalau web utama membaca `content` lesson dari endpoint ini, beri tahu kami sebelum PR #4 di-merge. `GET /api/v1/courses` tidak terdampak.
- Auth tetap `X-API-KEY`; bila `LMS_API_KEY` di LMS kosong, semua request ditolak (fail-closed).

## 5. Bukti interoperabilitas (dijalankan, bukan asumsi)

Request asli yang dibuat oleh kode pengirim LMS yang baru dikirim ke **controller webhook asli web utama** (salinan repo web utama, tes Laravel):

| Skenario | Hasil |
|---|---|
| Request LMS baru, `course.created` (program belum ada) | 2xx diterima (201 "Program created" menurut kode controller; tes memeriksa `assertSuccessful`) |
| Request LMS baru, `course.updated` (harga 150000 → 175000) | 2xx diterima, harga berubah |
| Request yang sama dikirim ulang (replay) | 401 |
| Skema lama (secret mentah) | 401 |
| Secret salah | 401 |

Tes asli web utama `LmsWebhookSignatureTest` (16 tes) tetap lulus pada salinan tersebut. Berkas interop ada di `docs/integrasi-web-utama/interop/` (pembuat request + salinan tes sisi web) dan bisa Anda jalankan sendiri; langkahnya ada di README.

Suite LMS setelah patch: **512 tes lulus** (2649 assertion; sudah termasuk kontrak L-2…L-6). Tinjauan adversarial independen: **dua ronde** atas patch integrasi PR #5 (kontrak HMAC, operasi email/antrean, kualitas tes, akurasi dokumen); temuan yang terbukti (galat TLS/cURL yang lolos sebagai exception, email hilang bila worker belum ada, timeout SMTP bernilai 0, daftar status retry yang tidak dijaga tes, klaim dokumen yang keliru) sudah diperbaiki dan dikunci dengan tes. Kode L-2…L-6 (PR #6) ditinjau **satu ronde** terpisah (perintah reset akun lama, controller API, webhook, tes dan dokumen; tiap temuan diuji tiga skeptis independen); temuan terkonfirmasi (perintah L-6 memproses ulang akun yang sudah di-reset pada `--include-touched`, email pendaftaran ganda pada reaktivasi bersamaan, balasan 2xx dengan `message` bukan string, string log di dokumen, klaim review) sudah diperbaiki dan dikunci dengan tes.

## 6. Yang belum bisa dipastikan dari sisi kami (jujur)

Hal berikut hanya bisa dicek di server produksi:

1. **Worker antrean di produksi.** Tidak diperlukan untuk reset password (mode bawaan tidak memakai antrean), tetapi notifikasi lain LMS (invoice, pendaftaran, reminder) memakainya, dan repo tidak menjadwalkan `queue:work` (audit H8). Cek `QUEUE_CONNECTION` dan isi tabel `jobs`. Jangan menyalakan worker sebelum memeriksa backlog (email lama bisa terkirim sekaligus).
   Juga belum terverifikasi: apakah handler PHP cPanel melepas respons lebih dulu (`fastcgi_finish_request`); bila tidak, email tetap terkirim tetapi respons menunggu pengiriman SMTP selesai (bisa lebih dari 10 detik bila SMTP lambat; `MAIL_TIMEOUT` hanya membatasi tiap operasi soket). Dalam kasus itu request ke LMS bisa melewati batas 15 detik di PR #49 walau enroll sudah tersimpan; cek dulu di server produksi.
2. **`APP_URL` produksi LMS** harus `https://<domain-lms>` (tautan di email dibuat dari `APP_URL` bila dikirim dari worker/CLI).
3. **Domain dan path login produksi** (lihat jawaban #3).
4. **Apakah `LMS_WEBHOOK_SECRET` di web utama sudah terisi**, dan nilainya sama dengan sisi LMS.

## 7. Permintaan balik ke tim web utama

1. Konfirmasi `LMS_WEBHOOK_SECRET` produksi terisi, dan sepakati cara menyalurkan nilainya ke tim LMS (jangan lewat chat terbuka).
2. Konfirmasi nilai `LMS_API_URL` produksi (`https://<domain-lms>/api/v1`) dan setuju menambah `/login` pada URL login di PR #49.
3. Konfirmasi web utama tidak membaca `content` lesson dari `/api/v1/courses/{id}`.
4. Setelah PR #45 di-merge: jalankan `php artisan courses:sync-to-main` dari LMS untuk uji ujung ke ujung, dan beri tahu hasilnya (✓/○/✗).

Dengan 1 dan 2 terjawab, dari sisi LMS tidak ada alasan menahan merge PR #45 maupun #49.
