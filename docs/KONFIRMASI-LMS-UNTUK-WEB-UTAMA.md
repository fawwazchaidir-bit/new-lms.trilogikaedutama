# Konfirmasi Tim LMS untuk Developer Web Utama (PR #45 dan #49; paket L-B)

Tanggal awal: 8 Desember 2026
Diperbarui: 21 Desember 2026 (bagian 8 sampai 15: paket L-B, Instruksi 01 bagian 4)
Dari: tim LMS Trilogika Edutama
Untuk: developer web utama (`web-trilogika-utama`), pemilik, dan sesi audit
Dasar: audit repo LMS terhadap dokumen koordinasi PR #45 dan #49, serta pembacaan langsung kode web utama (`LmsWebhookController`, `LmsCertificateController`, `LmsService`, `docs/LMS-WEBHOOK-HMAC.md`). Untuk pembaruan 21 Des: kode LMS di `origin/main` commit `d9f0810`, dan dokumen koordinasi sesi audit 21 Des 2026 (Instruksi 00 dan 01, catatan keputusan pemilik).
Perbaikan sisi LMS: PR integrasi LMS: https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/5, dokumen teknis di `docs/integrasi-web-utama/README.md`.

> **Status pernyataan kesiapan LMS untuk web utama: BELUM DINYATAKAN** (bagian 14). Web utama berencana menutup penjualan e-learning di checkout web dan mengarahkannya ke checkout LMS (K-U1, W2-2, W2-3). Guard web tidak boleh aktif sebelum LMS menyatakan tertulis siap, batas **4 Jan 2027**. Dokumen ini mengumpulkan fakta yang dapat dibuktikan dari kode; ia **bukan** pernyataan siap dan tidak boleh dibaca sebagai pernyataan siap atas nama pemilik.
>
> Bagian 1 sampai 7 ditulis 8 Des 2026 dan hanya diperbarui pada butir yang usang (daftarnya ada di bagian 15). Bagian 8 sampai 15 adalah pembaruan 21 Des 2026.

---

## Ringkasan (8 Des 2026: PR #45 dan #49)

| # | Pertanyaan | Jawaban |
|---|---|---|
| 1 | Ada LMS lain di produksi yang memanggil `/api/lms/certificates`? | **Tidak ada.** Hanya satu LMS di produksi. Dan LMS ini sendiri **tidak memanggil** endpoint itu (tidak ada kode klien sertifikat di LMS). **PR #45 aman di-merge** dari sisi LMS. |
| 2 | Webhook web utama diverifikasi dengan HMAC atau secret mentah? | **HMAC saja**, sesuai kode `LmsWebhookController` (`hash_hmac('sha256', "{timestamp}.{raw_body}", secret)`, toleransi 300 detik, signature sekali pakai). Secret mentah ditolak 401. **Pengirim LMS lama memakai secret mentah, jadi sinkron kursus LMS → web utama ditolak 401 sampai patch LMS (PR LMS #5) dideploy.** Patch sudah dibuat dan terbukti kompatibel (lihat bagian Bukti). |
| 3 | URL login produksi LMS | **Domain: kemungkinan besar `https://lms.trilogikaedutama.id`** (dari path server di dokumen audit LMS; belum dikonfirmasi tim hosting). Pembaruan 21 Des: domain yang sama tertulis sebagai nilai `APP_URL` produksi yang diwajibkan di `docs/ops/CRON-CPANEL.md` bagian 8 (baris 198-201) dan sebagai alamat bawaan uji HTTP di `docs/deploy/deploy-lms.sh` baris 67; konfirmasi tertulis tim hosting tetap belum ada. **Halaman login: `{domain}/login`** (route `login`, `routes/auth.php` baris 20-21). Halaman `{domain}/` adalah landing page LMS, bukan redirect ke login. Karena PR #49 menulis `Silakan login di: <asal LMS_API_URL>` tanpa path, pengguna akan mendarat di landing page. Usul: tambahkan `/login` di `LmsService::loginUrl()`. |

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
- Payload `course` sesuai kontrak Anda: `id` (integer), `title`, `slug`, `status` (`published` = aktif), `price` (angka), `description`/`category_name`/`thumbnail` string atau null (tidak pernah array/objek). **Harga tidak pernah dikarang jadi 0** (0 = gratis bagi Anda): harga kosong/tidak valid → kunci `price` dihilangkan. Payload yang tidak sesuai ditolak di sisi LMS sebelum dikirim. Ingat perilaku sisi Anda: `course.updated` hanya menyinkronkan **harga dan status** ("create-only" untuk sisanya).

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

- **Sudah berubah di `main` (pembaruan 21 Des):** PR LMS #4 (Paket C) sudah di-merge (merge `b6a43d9`). `GET /api/v1/courses/{id}` tidak lagi mengembalikan field `content` dari lesson: kolom lesson dipilih eksplisit (`app/Http/Controllers/Api/CourseApiController.php` baris 33-39). Kalau web utama membaca `content` lesson dari endpoint ini, bacaan itu sudah kosong di versi `main`. `GET /api/v1/courses` tidak terdampak. Apakah Paket C sudah live di produksi: BELUM DIKONFIRMASI (butuh pemilik/L-A; per 20 Des produksi masih `412bcce`).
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

Suite LMS setelah patch: **512 tes lulus** (2649 assertion; sudah termasuk kontrak L-2…L-6). Angka ini per 8 Des 2026 dan tidak dijalankan ulang untuk pembaruan dokumen 21 Des (pembaruan ini hanya mengubah dokumen). Tinjauan adversarial independen: **dua ronde** atas patch integrasi PR #5 (kontrak HMAC, operasi email/antrean, kualitas tes, akurasi dokumen); temuan yang terbukti (galat TLS/cURL yang lolos sebagai exception, email hilang bila worker belum ada, timeout SMTP bernilai 0, daftar status retry yang tidak dijaga tes, klaim dokumen yang keliru) sudah diperbaiki dan dikunci dengan tes. Kode L-2…L-6 (PR #6) ditinjau **satu ronde** terpisah (perintah reset akun lama, controller API, webhook, tes dan dokumen; tiap temuan diuji tiga skeptis independen); temuan terkonfirmasi (perintah L-6 memproses ulang akun yang sudah di-reset pada `--include-touched`, email pendaftaran ganda pada reaktivasi bersamaan, balasan 2xx dengan `message` bukan string, string log di dokumen, klaim review) sudah diperbaiki dan dikunci dengan tes.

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

---

## 8. Pembaruan 21 Des 2026: konfirmasi untuk penutupan penjualan e-learning di web (paket L-B)

### 8.1 Latar dan keputusan yang berlaku

Pemilik memutuskan pada 21 Des 2026 (dokumen koordinasi sesi audit, bagian 2 dan 2b) bahwa e-learning murni dijual lewat satu pintu, yaitu checkout LMS, sedangkan program BNSP tetap di web utama. Bagian 8 sampai 15 adalah jawaban tim LMS atas lima hal yang diminta paket L-B (Instruksi 01, bagian 4). Isinya fakta yang dirujuk ke kode; fakta produksi dan keputusan pemilik ditandai terpisah dan tidak ditulis sebagai fakta.

| Kode | Ringkasan keputusan pemilik | Kaitan dengan dokumen ini |
|---|---|---|
| K-U1 | Dua jalur disetujui. E-learning murni diarahkan ke checkout LMS (satu pintu); program BNSP tetap di web. Go-live web 1 Feb 2027; pesanan web Januari tetap diproses manual. | Dasar bagian 8 sampai 14. Hanya penjualan checkout LMS yang masuk umpan FMS (`lms-sales`); panggilan `/enroll` dari web tidak pernah memicu pengiriman. |
| W2-2 | Metode "tutup dan arahkan" tanpa 301: penanda eksplisit per program, guard server di pembuatan pesanan, tombol Daftar ke LMS, halaman program web tetap terbuka dan terindeks. | Butir 2 (URL tujuan tombol, bagian 10) dan butir 3 (halaman LMS yang dapat diindeks berdampingan dengan halaman web, bagian 11). |
| W2-3 | Penjualan e-learning di web dihentikan 26 Jan 2027 (cadangan 28 Jan), **hanya bila LMS menyatakan tertulis siap paling lambat 4 Jan 2027**. | Bagian 14: pernyataan kesiapan, status BELUM DINYATAKAN. |
| W2-4 | Kode promo dan referral e-learning diputuskan setelah hasil Q-G1 dan jawaban LMS; usulan bawaan: dihentikan bila pemakaian tidak material. | Butir 4 (bagian 12). Keputusan W2-4 belum diambil. |
| W2-5 | Pendaftar Manual web untuk program e-learning bertanda ditutup (pengecualian super-admin); pelunasan manual e-learning lewat LMS. | Butir 5 (bagian 13). |

W2-1 (pengakuan pendapatan e-learning lewat web sebagai jaring pengaman sementara) dan W2-6 (jadwal Self-Paced di program BNSP) adalah keputusan pemilik yang dijalankan di sisi web dan finance (W2-1) dan oleh admin web setelah Q-F (W2-6); keduanya tidak bergantung pada jawaban LMS dan tidak dibahas lebih lanjut di sini.

### 8.2 Cara membaca bagian 8 sampai 15

- **Basis kode:** `origin/main` commit `d9f0810` (komit bertanggal 22 Des 2026 pukul 05.07 WIB), **bukan produksi**. Per dokumen koordinasi (temuan T-3), produksi LMS pada 20 Des masih di `412bcce`. Apa yang ada di `main` belum tentu live sampai paket L-A selesai.
- **TERBUKTI DARI KODE (main):** ada rujukan berkas dan nomor baris, atau nama route. Nomor baris merujuk `d9f0810` dan dapat bergeser setelah PR berikutnya (mis. L-7).
- **BELUM DIKONFIRMASI (butuh ...):** fakta produksi atau keputusan pemilik yang tidak dapat dibuktikan dari kode. Tidak ada kalimat di bagian ini yang menyatakan hal semacam itu sebagai fakta.
- **TIDAK DITEMUKAN:** pencarian di kode tidak menemukan hal itu; dinyatakan bersama pola pencariannya.
- Dokumen ini tidak memuat data pembeli, isi `.env`, atau kredensial. Nilai konfigurasi hanya disebut nama kuncinya.
- Tidak ada kode aplikasi yang diubah dan tidak ada tes yang dijalankan untuk pembaruan ini (hanya dokumen).

### 8.3 Ringkasan lima butir

| # | Butir (Instruksi 01, L-B) | Jawaban singkat | Status |
|---|---|---|---|
| 1 | Checkout LMS produksi live untuk semua kursus yang dijual web, harga sama | Tidak dapat dibuktikan dari kode. Disediakan syarat kode, kueri `SELECT` read-only, dan tabel pencocokan kosong (bagian 9). | **BELUM DIKONFIRMASI** (butuh pemilik/L-A: daftar kursus dan harga di produksi) |
| 2 | Pola URL halaman program dan checkout per kursus | Program: `{LMS_BASE}/courses/{slug}`. Checkout kursus tunggal: `{LMS_BASE}/checkout/{slug}`. Bundle: `{LMS_BASE}/checkout/bundle/{slug}` (wajib login). Tidak ada URL publik berbasis id; id ke slug lewat API atau kueri (bagian 10). | Pola **TERBUKTI DARI KODE (main)**; daftar per kursus dan domain produksi **BELUM DIKONFIRMASI** |
| 3 | Halaman program LMS dapat diindeks mesin pencari | Menurut kode ya: tanpa login, tanpa `noindex`, canonical ke dirinya sendiri, JSON-LD, `robots.txt` mengizinkan semua. Tidak ada sitemap (bagian 11). | Kode **TERBUKTI**; status terindeks dan keputusan kanonik bersama web **BELUM DIKONFIRMASI** |
| 4 | Kursus gratis, kode promo, kode alumni atau referral, pixel Meta (dan GA4) | Gratis: ada. Promo: ada dengan batasan. Kode alumni: tidak ada di checkout LMS. Referral: tidak ditemukan. Meta Pixel dan GA4: ada, bersyarat konfigurasi (bagian 12). | Kode **TERBUKTI**; nilai konfigurasi produksi dan keputusan W2-4 **BELUM DIKONFIRMASI** |
| 5 | Pelunasan manual e-learning oleh admin LMS | Admin: menu Pembayaran, Ubah Status, Lunas. Akses diberikan, bukti pembayaran terbit, baris outbox FMS `perlu_ditinjau` (`MANUAL_PAYMENT`) dan tidak dikirim otomatis. Tindakan Lepas atau Tutup belum ada sampai L-7 (bagian 13). | **TERBUKTI DARI KODE (main)**; konfirmasi finance (0-B) dan L-7 **BELUM** |

---

## 9. Butir 1: checkout LMS produksi dan harga

### 9.1 Jawaban

**BELUM DIKONFIRMASI (butuh pemilik/L-A: daftar kursus + harga di produksi).**

Kode tidak memuat data kursus produksi, dan produksi pada 20 Des 2026 masih `412bcce`. Karena itu tim LMS tidak menyatakan bahwa checkout LMS produksi sudah melayani semua kursus yang dijual web dengan harga yang sama. Yang disediakan di sini: syarat di kode, kueri read-only yang dapat dijalankan pemilik, dan tabel kosong untuk dicocokkan dengan daftar produk web.

### 9.2 Syarat di kode agar sebuah kursus dapat dibeli di checkout LMS (TERBUKTI DARI KODE (main))

- **Status `published`.** Kursus berstatus draf menghasilkan 404 untuk tamu dan pengguna login, kecuali pemilik akses yang sudah ada, yang dialihkan ke kelas (`CheckoutController.php` baris 39-43, 48-55, dan 59; `GuestCheckoutController.php` baris 77). Kolom `courses.status` hanya bernilai `draft` atau `published` (`database/migrations/2026_01_08_030625_create_courses_table.php`).
- **Harga lebih dari nol untuk jalur berbayar.** `courses.price` Rp 0 atau kurang berarti kursus gratis dan tidak melewati pembayaran (`CheckoutController.php` baris 62-66; `GuestCheckoutController.php` baris 102). Lihat bagian 12.2 untuk perilaku kursus gratis.
- **Midtrans terkonfigurasi.** Bila konfigurasi pasti membuat pembayaran gagal, transaksi baru ditolak dan pembeli melihat "Pembayaran sedang tidak tersedia, hubungi admin." (`CheckoutService.php` baris 127, 147, 213, 223; `MidtransConfigCheck.php` baris 22 dan 114). Pemilik memeriksanya dengan `php artisan midtrans:check` (tidak menghubungi gateway, tidak mencetak kunci; `docs/paket-d/D11-PEMERIKSA-MIDTRANS.md`). Hasil produksi: BELUM DIKONFIRMASI (butuh pemilik).
- **Kode produk FMS dan masa akses tidak menjadi syarat membeli.** Kursus tanpa `fms_product_code` (format `EL-...`, `Course.php` baris 44) atau tanpa `access_duration_days` tetap bisa dibeli; transaksinya hanya ditahan di outbox FMS sebagai `perlu_ditinjau` (`PRODUCT_CODE_MISSING` atau `ACCESS_PERIOD_MISSING`, `app/Models/FmsOutbox.php` baris 69 dan 72). Jadi "bisa dibeli" tidak membuktikan "siap masuk FMS"; L-A butir 2 mengisi keduanya.
- **Harga yang ditagih.** `transactions.amount` diisi `courses.price` (`CheckoutService.php` baris 151-159) dan dikirim ke Midtrans sebagai bilangan bulat terpotong, `(int) amount` (baris 166 dan 362; komentar `Transaction.php` baris 225-233: harga pecahan 99999.50 ditagih 99999). Halaman program menampilkan harga dibulatkan (`ProgramPage.php` baris 85). Bandingkan harga LMS dan web dalam rupiah bulat; Kueri 2 di bawah menghitung kursus berharga pecahan.
- **Promo mengubah yang dibayar, bukan harga dasar.** Pencocokan butir 1 memakai `courses.price` (harga dasar), bukan harga setelah promo.

### 9.3 Kueri read-only untuk pemilik

Semua kueri hanya `SELECT`, tidak menyentuh tabel `users`, `transactions`, `enrollments`, atau tabel lain yang memuat data pembeli, dan tidak mengubah apa pun. Jalankan di produksi lewat klien SQL yang biasa dipakai pemilik (mis. phpMyAdmin di cPanel). Bila kolom `access_duration_days` atau `fms_product_code` belum ada, MySQL menjawab `Unknown column`: itu sendiri bukti bahwa migrasi (L-A butir 1 dan 4) belum berjalan di produksi; jalankan Kueri 1b sebagai gantinya dan catat hasilnya.

**Kueri 1.** Kursus terbit, dengan harga, kode produk FMS, masa akses, dan path URL (dipakai juga di bagian 10):

```sql
SELECT c.id                    AS id_kursus,
       c.slug,
       c.title                 AS judul,
       cat.name                AS kategori,
       c.price                 AS harga,
       c.status,
       c.access_duration_days  AS masa_akses_hari,
       c.fms_product_code      AS kode_produk_fms,
       CONCAT('/courses/',  c.slug) AS path_halaman_program,
       CONCAT('/checkout/', c.slug) AS path_checkout
FROM courses c
LEFT JOIN categories cat ON cat.id = c.category_id
WHERE c.status = 'published'
ORDER BY c.id;
```

**Kueri 1b.** Sama, untuk produksi yang belum punya dua kolom baru:

```sql
SELECT c.id AS id_kursus, c.slug, c.title AS judul, c.price AS harga, c.status,
       CONCAT('/courses/',  c.slug) AS path_halaman_program,
       CONCAT('/checkout/', c.slug) AS path_checkout
FROM courses c
WHERE c.status = 'published'
ORDER BY c.id;
```

**Kueri 2.** Ringkasan kesiapan data kursus (angka saja):

```sql
SELECT COUNT(*)                                                                 AS total_kursus,
       SUM(status = 'published')                                                AS terbit,
       SUM(status = 'published' AND price > 0)                                  AS terbit_berbayar,
       SUM(status = 'published' AND price <= 0)                                 AS terbit_gratis,
       SUM(status = 'published' AND price > 0 AND price <> FLOOR(price))        AS terbit_berbayar_harga_pecahan,
       SUM(status = 'published' AND price > 0
           AND (fms_product_code IS NULL OR fms_product_code = ''))             AS terbit_berbayar_tanpa_kode_produk,
       SUM(status = 'published' AND price > 0
           AND (access_duration_days IS NULL OR access_duration_days <> 365))   AS terbit_berbayar_durasi_bukan_365
FROM courses;
```

**Kueri 3.** Bundle yang ada di basis data (ada atau tidaknya bundle di produksi tidak dapat dibuktikan dari kode; lihat bagian 10):

```sql
SELECT b.id, b.slug, b.title, b.price, b.is_active, COUNT(bc.course_id) AS jumlah_kursus
FROM bundles b
LEFT JOIN bundle_course bc ON bc.bundle_id = b.id
GROUP BY b.id, b.slug, b.title, b.price, b.is_active
ORDER BY b.id;
```

**Kueri 4 (opsional, untuk keputusan W2-4).** Kode promo LMS dan pemakaiannya, tanpa data pembeli. `jumlah_kursus_dibatasi = 0` berarti kode berlaku untuk semua kursus dan bundle (bagian 12):

```sql
SELECT p.id, p.code AS kode, p.is_active, p.is_percentage, p.value AS nilai,
       p.min_purchase_amount, p.start_date, p.end_date, p.max_uses, p.used_count,
       (SELECT COUNT(*) FROM course_promo_code cp WHERE cp.promo_code_id = p.id) AS jumlah_kursus_dibatasi
FROM promo_codes p
ORDER BY p.id;
```

### 9.4 Tabel pencocokan dengan daftar produk web (kosong, diisi pemilik atau L-A)

Satu baris per produk e-learning yang dijual di web. Kolom kiri dari daftar produk web, kolom kanan dari Kueri 1 di produksi.

| No | Produk di web (nama) | Id program web | `lms_course_id` di web | Harga web (Rp) | Id kursus LMS | Slug LMS | Harga LMS (Rp) | Harga sama? | Terbit di LMS? | Kode produk FMS | Masa akses (hari) | Dicek oleh dan tanggal |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| 1 | | | | | | | | | | | | |
| 2 | | | | | | | | | | | | |
| 3 | | | | | | | | | | | | |
| 4 | | | | | | | | | | | | |
| 5 | | | | | | | | | | | | |
| 6 | | | | | | | | | | | | |
| 7 | | | | | | | | | | | | |
| 8 | | | | | | | | | | | | |

Tabel ini baru boleh dicentang di bagian 14 (B1) bila setiap produk e-learning web yang dijual memiliki satu baris, harga LMS sama dengan harga web (rupiah bulat), kursus berstatus terbit, dan kolom kode produk serta masa akses terisi (L-A butir 2).

### 9.5 Perbedaan yang dialami pembeli (relevan untuk teks dan ekspektasi di web)

Semua TERBUKTI DARI KODE (main):

- **Masa akses.** Pembeli checkout LMS mendapat akses `access_duration_days` hari sejak akses diberikan (365 sesuai L-A); kursus tanpa durasi mendapat akses tanpa batas (`Enrollment.php` baris 183-226; `docs/paket-e/E17-MASA-AKSES.md`). Peserta yang didaftarkan web lewat `POST /api/v1/enroll` mendapat akses **730 hari** bila `WEB_ENROLL_ACCESS_DAYS=730` sudah dinyalakan di produksi, selain itu tanpa batas (`EnrollmentApiController::grantAccess`). Hanya enrollment baru yang berbatas; panggilan ulang tidak memperpanjang dan tidak memulihkan akses yang sudah habis; enrollment lama tidak diubah (`docs/paket-e/L8-AKSES-WEB-2-TAHUN.md`).
- **Email pendaftaran.** Email "Selamat Bergabung" menulis salah satu dari tiga kalimat (hari kalender WIB), menurut enrollment dan kursusnya: akses berbatas pada kursus yang dapat diperpanjang di LMS, "Akses ke semua materi kursus sampai {tanggal}. Perpanjangan tersedia di LMS menjelang masa akses berakhir."; akses tanpa batas, "Akses ke semua materi kursus tanpa batas waktu."; akses berbatas pada kursus yang tidak dapat diperpanjang di LMS (draf, gratis, atau tanpa lama akses), "Akses ke semua materi kursus sampai {tanggal}. Hubungi admin untuk perpanjangan." Kalimat "Akses selamanya" sudah tidak dipakai (`NewEnrollmentNotification::accessLine`; `docs/paket-e/L9-PERPANJANGAN-PESERTA-WEB-DAN-TEKS-AKSES.md`). Perpanjangan murni tidak mengirim email pendaftaran lagi.
- **Akun dan persetujuan.** Pembeli tamu mengisi nama, email, WhatsApp, dan mencentang pernyataan e-learning mandiri; akun dibuat otomatis dan email atur kata sandi dikirim (`GuestCheckoutController.php` baris 107-120, 150, 164-168). Email yang sudah terdaftar di LMS (mis. dibuat lewat `/enroll`) tidak dibuatkan akun baru dan diminta masuk lebih dulu (baris 146-148).
- **Sudah punya akses.** Pembeli yang sudah punya akses aktif dialihkan ke kelas, kecuali sisa aksesnya tinggal 30 hari atau kurang (jendela perpanjangan; `CheckoutController.php` baris 48-55; `config/checkout.php` baris 36). Akses tanpa batas tidak pernah masuk jendela itu (`Enrollment.php` baris 78-83): pembeli web lama yang aksesnya tanpa batas tidak bisa membeli ulang kursus yang sama di LMS. Peserta web BARU yang berbatas (L-8) masuk jendela itu pada 30 hari terakhir dan bisa memperpanjang lewat checkout LMS dengan harga LMS dan durasi kursus, dihitung dari tanggal habis; sesudah habis perpanjangan dihitung dari saat beli (L-9). Itu hanya untuk kursus yang dapat diperpanjang di LMS (terbit, berbayar, punya lama akses); pada kursus draf, gratis, atau tanpa lama akses checkout peserta berbatas dialihkan ke kelas dengan pesan "hubungi admin" (lihat butir berikut).
- **Perpanjangan peserta web (keputusan pemilik U-7, 22 Des 2026; L-9).** **Perpanjangan peserta web dilakukan di LMS; web tidak menjual perpanjangan; arahkan pertanyaan perpanjangan ke halaman kursus LMS.** Peserta web berbatas yang aksesnya tinggal 30 hari atau kurang, atau sudah habis, melihat tombol "Perpanjang Akses" (dasbor, halaman kelas, halaman program, dan email pengingat 30 hari) dan membeli lewat checkout LMS dengan **harga LMS** (`courses.price`) dan **aturan masa akses LMS** (`courses.access_duration_days`, saat ini 365 hari): dihitung dari tanggal habis bila akses masih berlaku, atau dari tanggal bayar bila sudah habis. Penjualan itu adalah penjualan checkout LMS biasa, jadi masuk outbox FMS lewat `lms-sales` seperti penjualan LMS lain. Untuk kursus yang tidak dapat diperpanjang di LMS (draf, gratis, atau tanpa lama akses) tidak ada tombol: peserta melihat "Masa akses Anda berakhir {tanggal}. Hubungi admin untuk perpanjangan." dengan tautan WhatsApp admin, dan checkout lewat URL mengarah kembali ke kelas dengan pesan yang sama (bukan 404, tanpa akses gratis atau tanpa batas). Web tidak perlu membuat halaman, tombol, atau harga perpanjangan sendiri (`docs/paket-e/L9-PERPANJANGAN-PESERTA-WEB-DAN-TEKS-AKSES.md`; keputusan: `docs/paket-e/USULAN-KEPUTUSAN-L9.md` L9-U3).

---

## 10. Butir 2: pola URL halaman program dan checkout

### 10.1 Pola URL (TERBUKTI DARI KODE (main))

| Halaman | Route name | Metode dan path | Akses | Perilaku penting | Rujukan |
|---|---|---|---|---|---|
| Halaman program kursus | `courses.show` | GET `/courses/{slug}` | Publik | Hanya kursus `published`; selain itu 404. Slug lama dialihkan 301 ke slug sekarang dengan query string utuh. | `routes/web.php` baris 30; `CourseController.php` baris 43-64 dan 95-108 |
| Katalog | `courses.index` | GET `/courses` (query `category`, `search`) | Publik | Daftar kursus terbit, 9 per halaman. | `routes/web.php` baris 29; `CourseController.php` baris 20-38 |
| Checkout kursus tunggal | `checkout.show` | GET `/checkout/{slug}` | Tamu boleh | Tamu: layar data diri (noindex). Pengguna login: transaksi `pending` dibuat atau dipakai ulang lalu diarahkan ke `/payment/{kode}`. Kursus gratis: langsung ke kelas. Slug lama **tidak** dialihkan (404). | `routes/web.php` baris 175; `CheckoutController.php` baris 33-69 |
| Kirim data tamu | `checkout.guest` | POST `/checkout/{slug}/tamu` | Tamu | Dibatasi 5 per menit per IP dan 3 per jam per email. Bukan untuk ditautkan dari web. | `routes/web.php` baris 176-177; `GuestCheckoutController.php` |
| Checkout bundle | `checkout.bundle` | GET `/checkout/bundle/{slug}` | **Wajib login** | Tamu diarahkan ke login. Bundle tidak aktif: kembali ke katalog dengan pesan. | `routes/web.php` baris 187 dan 193; `CheckoutController.php` baris 171-204 |
| Layar bayar | `payment.show` | `/payment/{kode transaksi}` | Pemilik transaksi atau admin | Tujuan setelah checkout; bukan untuk ditautkan. | `routes/web.php` baris 209 |
| Masuk | `login` | GET `/login` | Publik | | `routes/auth.php` baris 20-21 |

`{slug}` adalah kolom `courses.slug` (unik di basis data) untuk kursus, dan `bundles.slug` untuk bundle. Parameter `{slug}` pada checkout diikat lewat `{course:slug}` dan `{bundle:slug}`.

**TIDAK DITEMUKAN:** URL publik berbasis id kursus. Id kursus hanya dipakai di API server-ke-server (`routes/api.php`) dan di halaman admin. Pola pencarian: parameter `{course}` tanpa `:slug` atau `{id}` di `routes/web.php`; semua kemunculan `{course}` tanpa `:slug` ada di grup `admin` (baris 73-114), dan rute non-admin yang memakai id hanya untuk pelajaran dan pengumpulan tugas (`lesson.document`, `lesson.task.download`, `submission.download`, baris 52-58).

### 10.2 Cara web menyusun URL

Placeholder di bawah bukan domain sungguhan.

- `{LMS_BASE}` = skema dan domain LMS tanpa garis miring penutup. LMS membangun URL absolutnya dari config `app.url` (env `APP_URL`) (`AppServiceProvider.php` baris 49-62). Produksi tertulis `https://lms.trilogikaedutama.id` di `docs/ops/CRON-CPANEL.md` bagian 8 dan `docs/deploy/deploy-lms.sh` baris 67; konfirmasi tertulis tim hosting: **BELUM DIKONFIRMASI (butuh hosting/pemilik)**. Web dapat memakai asal (origin) dari `LMS_API_URL` yang sudah ada (bentuk `https://<domain-lms>/api/v1`, lihat bagian 7 butir 2), sehingga tidak ada domain kedua yang harus dirawat.
- **Halaman program:** `{LMS_BASE}/courses/{slug}`
- **Checkout kursus tunggal:** `{LMS_BASE}/checkout/{slug}`
- **Checkout dengan atribusi dan promo:** `{LMS_BASE}/checkout/{slug}?promo={KODE}&utm_source={sumber}&utm_medium={medium}&utm_campaign={kampanye}`
- **Checkout bundle:** `{LMS_BASE}/checkout/bundle/{slug-bundle}` (tamu diarahkan ke login lebih dulu)

Parameter query yang relevan untuk tautan dari web adalah `promo` (string; `CheckoutController.php` baris 110, `GuestCheckoutController.php` baris 49-50, `ProgramPage.php` baris 99-125) dan kunci atribusi `utm_source`, `utm_medium`, `utm_campaign`, `utm_content`, `utm_term`, `fbclid`, `gclid` (daftar putih; isi lain di query string diabaikan oleh penangkap atribusi, `Attribution.php` baris 13, 17, dan 26-32). Parameter lain yang dibaca pada rute ini bukan untuk tautan dari web: `ganti_email` pada layar data diri checkout (`GuestCheckoutController.php` baris 44) serta `category` dan `search` pada katalog (`CourseController.php` baris 25-32). Atribusi ditangkap ke sesi saat halaman program atau checkout dibuka (`CourseController.php` baris 59; `CheckoutController.php` baris 35; `GuestCheckoutController.php` baris 83) dan disalin ke transaksi saat dibuat (`Attribution.php` baris 8-11; `CheckoutController.php` baris 137-149; `CheckoutService.php` baris 285-288). Pada pengalihan 301 slug lama, query string ikut utuh (`CourseController.php` baris 104-107).

**Dari `lms_course_id` (id) ke slug.** Tidak ada URL berbasis id, jadi web memerlukan slug:

1. `GET {LMS_BASE}/api/v1/courses` (header `X-API-KEY`) mengembalikan kursus terbit dengan `id`, `title`, `slug`, `price`, `thumbnail`, `description`, `category_id` (`CourseApiController.php` baris 14-26). `GET {LMS_BASE}/api/v1/courses/{id}` mengembalikan satu kursus terbit atau 404 (baris 31-54; rutenya `routes/api.php` baris 45-48).
2. Payload webhook `course.*` dari LMS juga memuat `slug` (`WebUtamaWebhook.php` baris 63), tetapi sesuai bagian 2 web hanya menyinkronkan harga dan status pada `course.updated`. Apakah web menyimpan atau memakai slug dari webhook: **BELUM DIKONFIRMASI (butuh developer web)**.
3. Daftar id ke slug untuk semua kursus produksi: Kueri 1 di bagian 9.3 (kolom `path_halaman_program` dan `path_checkout` tinggal diawali `{LMS_BASE}`).

**Slug dapat berubah.** Admin dapat mengganti slug kursus; slug lama dicatat dan dialihkan 301 **hanya untuk halaman program** (`Course.php` baris 22-40; `CourseController.php` baris 61-64). URL checkout dengan slug lama menghasilkan 404 karena pengikatan route memakai slug sekarang (`routes/web.php` baris 175) dan satu-satunya pembaca tabel pengalihan slug adalah `CourseController` (pencarian `CourseSlugRedirect` di `app`, `routes`, dan `bootstrap` hanya menemukan pembaca itu, selain pencatatnya di `Course.php` dan perintah artisan `AddCourseSlugRedirect`). Akibatnya slug yang disimpan statis di web dapat usang. Pilihan yang dapat dinilai web: membangun ulang URL dari API secara berkala, atau menautkan tombol ke halaman program (aman terhadap slug lama) bukan langsung ke checkout.

### 10.3 Daftar id kursus ke URL (diisi dari Kueri 1 produksi)

**BELUM DIKONFIRMASI (butuh pemilik/L-A: hasil Kueri 1 di produksi dan domain `{LMS_BASE}` produksi).** Kode tidak memuat daftar ini. Tabel kosong:

| Id kursus LMS | Slug | URL halaman program | URL checkout | Sudah dibuka di produksi (checkout menampilkan layar data diri tanpa 404)? |
|---|---|---|---|---|
| | | `{LMS_BASE}/courses/` + slug | `{LMS_BASE}/checkout/` + slug | |
| | | | | |
| | | | | |
| | | | | |
| | | | | |
| | | | | |

### 10.4 Perilaku yang akan dialami pembeli yang datang dari web

Semua TERBUKTI DARI KODE (main), rujukan di bagian 9.5 dan 10.1:

- Tamu yang membuka `/checkout/{slug}` melihat layar data diri; halaman itu `noindex`, jadi tombol arahan dari web tidak membuat halaman checkout terindeks.
- Pembeli login yang membuka URL checkout: permintaan GET itu sendiri membuat atau memakai ulang transaksi `pending` lalu mengarahkan ke layar bayar (`CheckoutController.php` baris 68; `CheckoutService.php` baris 97-179).
- Bundle: tidak ada tautan publik ke `checkout.bundle` di tampilan mana pun (pencarian `checkout.bundle` di `resources`, `app`, `routes` hanya menemukan pengalihan internal dan email pengingat checkout terbengkalai), dan halaman admin pengelola bundle dinonaktifkan (`routes/web.php` baris 116-117). Apakah ada bundle aktif di produksi: **BELUM DIKONFIRMASI** (Kueri 3). Bila web hanya menjual kursus tunggal, bundle tidak relevan.

---

## 11. Butir 3: apakah halaman program LMS dapat diindeks mesin pencari

### 11.1 Jawaban

**Menurut kode: ya, halaman program kursus terbit dapat diindeks.** Tidak ada penghalang login, tidak ada `noindex`, ada canonical, dan ada data terstruktur. Yang tidak dapat dibuktikan dari kode: apakah halaman itu sudah terindeks, dan keputusan kanonik bersama halaman web (bagian 11.3).

### 11.2 Sinyal yang diperiksa (TERBUKTI DARI KODE (main))

| Sinyal | Hasil | Rujukan |
|---|---|---|
| Middleware `auth` pada halaman program | **Tidak ada.** `courses.show` di luar grup `auth`; controller tidak memeriksa login. | `routes/web.php` baris 30 (grup `auth` mulai baris 47 dan 187); `CourseController.php` baris 43-89 |
| Kursus draf | 404 (kecuali slug lama kursus terbit, dialihkan 301). | `CourseController.php` baris 48-64 |
| Meta robots di halaman program | **Tidak ada.** Tag `noindex, nofollow` hanya dipasang bila `noindex` bernilai true; bawaannya false dan halaman program tidak mengaktifkannya. | `layouts/program.blade.php` baris 17-19; `app/View/Components/ProgramLayout.php` baris 19; `courses/show.blade.php` baris 37-40 |
| Halaman yang sengaja `noindex, nofollow` | Layar data diri checkout, menunggu bayar, pembayaran berhasil, layar pembayaran, form penawaran in-house, konfirmasi tautan masuk. | `checkout/data.blade.php` baris 17; `checkout/waiting.blade.php` baris 16; `checkout/success.blade.php` baris 26; `layouts/program-livewire.blade.php` baris 2; `inhouse/create.blade.php` baris 20; `auth/login-link-confirm.blade.php` baris 5 |
| Header `X-Robots-Tag` | **Tidak ada** pada daftar header keamanan aplikasi. | `app/Http/Middleware/SecurityHeaders.php` baris 34-39 |
| `robots.txt` | `User-agent: *` dan `Disallow:` kosong: semua dirayapi. Tidak ada baris `Sitemap:`. | `public/robots.txt` baris 1-2 |
| Sitemap | **TIDAK DITEMUKAN** (tidak ada berkas, rute, atau paket sitemap). Pola: `git grep -il sitemap origin/main` tanpa hasil. | seluruh repo |
| Canonical | Ada, ke URL LMS sendiri tanpa query: `route('courses.show', slug)`. Jadi `?promo=` dan parameter UTM tidak membuat URL duplikat. | `courses/show.blade.php` baris 40; `layouts/program.blade.php` baris 13-16 |
| Judul, deskripsi, Open Graph | Ada: `<title>`, `meta description` (subjudul atau deskripsi dipotong 155 karakter), `og:title`, `og:description`, `og:type`, `og:url`. **Tidak ada** `og:image` dan kartu Twitter. | `courses/show.blade.php` baris 37-40; `layouts/program.blade.php` baris 6-15 |
| JSON-LD | Ada: schema.org `Course` dengan `Offer` (harga dasar, IDR, `InStock`), plus `FAQPage` bila kursus punya FAQ. `provider.url` ditulis tetap `https://trilogikaedutama.id`. | `courses/show.blade.php` baris 43; `ProgramPage.php` baris 576-617 (provider baris 588) |
| Cara render | Dirender di server (Blade); layout program tanpa Livewire dan Alpine, jadi judul, deskripsi, dan JSON-LD ada di HTML awal. | `ProgramLayout.php` baris 10; `layouts/program.blade.php` |
| Katalog `/courses` dan `/promos/{slug}` | Dapat dirayapi (tanpa `noindex`), memakai layout lain tanpa canonical dan meta description. | `layouts/symposium.blade.php` baris 1-17; `routes/web.php` baris 29 dan 31 |

### 11.3 Yang tidak dapat dibuktikan dari kode

- **BELUM DIKONFIRMASI (butuh pemilik/web, Search Console):** apakah halaman program LMS sudah terindeks, sejak kapan, dan dengan peringkat apa.
- **BELUM DIKONFIRMASI (butuh L-A):** apakah Paket E (halaman program Desain D, canonical, JSON-LD) sudah live di produksi. Per 20 Des produksi masih `412bcce`.
- **BELUM DIKONFIRMASI (butuh hosting):** apakah proxy atau CDN di depan LMS menambah header seperti `X-Robots-Tag`. Dokumen operasional menyinggung kemungkinan lapisan proxy (`docs/paket-d/D2-CATATAN-OPERASIONAL.md`), tetapi tidak membuktikan keberadaannya.
- **Keputusan pemilik/web:** W2-2 mempertahankan halaman program web tetap terbuka dan terindeks. Canonical halaman LMS menunjuk ke halaman LMS sendiri, bukan ke halaman web, dan tidak ada sinyal kanonik lintas domain di kedua arah. Dua halaman e-learning serupa dapat bersaing. Apakah hal itu diterima, atau canonical perlu diarahkan ke salah satunya: **BELUM DIKONFIRMASI (butuh keputusan pemilik dan developer web)**. Tim LMS tidak mengubah canonical di paket ini.

---

## 12. Butir 4: kursus gratis, kode promo, kode alumni atau referral, pixel Meta dan GA4 di checkout LMS

### 12.1 Ringkasan per item

| Item | Ada di checkout LMS? | Ringkas | Bagian |
|---|---|---|---|
| Kursus gratis | **Ada** | Kursus berharga Rp 0 tidak melewati pembayaran: pembeli langsung mendapat akses. Tidak ada transaksi, tidak ada baris outbox FMS. | 12.2 |
| Kode promo | **Ada, dengan batasan** | Satu kode per transaksi; aktif, jendela tanggal, kuota, minimum belanja, dan pembatasan ke kursus tertentu. | 12.3 |
| Kode alumni | **Tidak ada** | LMS menerbitkan kode alumni untuk dipakai di checkout web program BNSP; checkout LMS tidak menerimanya. | 12.4 |
| Referral atau afiliasi | **Tidak ada (TIDAK DITEMUKAN)** | Tidak ada fitur referral di LMS. | 12.5 |
| Pixel Meta | **Sebagian: ada, bersyarat konfigurasi** | Event browser setelah persetujuan cookie; `Purchase` hanya dari server. Aktif bila `META_PIXEL_ID` terisi. | 12.6 |
| GA4 | **Sebagian: ada, bersyarat konfigurasi** | Event browser setelah persetujuan; `purchase` hanya dari server dan hanya dengan persetujuan. Aktif bila `GA4_MEASUREMENT_ID` terisi. | 12.6 |

### 12.2 Kursus gratis (TERBUKTI DARI KODE (main))

- **Perilaku.** Kursus dengan `price` Rp 0 atau kurang: pengguna login langsung didaftarkan dan dialihkan ke kelas (`CheckoutController.php` baris 61-66); tamu mengisi data diri, akun dibuat otomatis, email atur kata sandi dikirim, lalu didaftarkan dan dialihkan ke kelas (`GuestCheckoutController.php` baris 150-175). Tombol di halaman program bertuliskan "Bergabung Gratis" (`components/program/buy-button.blade.php` baris 17-19).
- **Akses.** Lewat `Enrollment::grantByPurchase`, jadi masa akses mengikuti `access_duration_days` kursus itu (`CheckoutService.php` baris 37-62).
- **Persetujuan e-learning.** Pernyataan wajib dicentang hanya untuk kursus berbayar (`GuestCheckoutController.php` baris 102 dan 111).
- **FMS dan pelacakan.** Tidak ada baris `Transaction`, jadi tidak ada baris outbox dan tidak ada event `purchase` (kontrak LMS-FMS: transaksi Rp 0 tanpa baris outbox; `TransactionFmsObserver.php` baris 85-89).
- **Batas.** Kursus gratis berbeda dari promo 100%: promo 100% tetap membuat transaksi Rp 0 yang diselesaikan lewat tombol "Selesaikan Transaksi" (bagian 12.3). Keduanya tidak masuk FMS.

### 12.3 Kode promo (TERBUKTI DARI KODE (main))

- **Cara dipakai pembeli.** Kolom "Kode promo" dan tombol "Pakai" di layar pembayaran (`livewire/payment/show.blade.php` baris 35-49 dan 218-237; route `promo.validate` dan `promo.remove`, `routes/web.php` baris 205-206). Atau lewat `?promo=KODE` pada URL checkout, yang dipasang otomatis saat transaksi dibuat (`CheckoutController.php` baris 109-122; untuk tamu, kode dibawa lewat formulir, `GuestCheckoutController.php` baris 49-58). Halaman program juga menampilkan harga setelah promo bila URL memuat `?promo=` yang valid (`ProgramPage.php` baris 99-125).
- **Aturan validasi** (`PromoCode.php` baris 138-148; `CheckoutService.php` baris 477-539): kode aktif; sudah mulai (`start_date`) dan belum berakhir (`end_date`); kuota `max_uses` (jumlah terpakai ditambah transaksi `pending` berkode itu; baris 97-111); minimum belanja `min_purchase_amount` (baris 116-120); kode tidak ditemukan ditolak.
- **Pembatasan ke kursus.** Kode yang punya daftar kursus (tabel `course_promo_code`) hanya berlaku untuk kursus itu dan **tidak** untuk bundle; kode tanpa daftar berlaku untuk semua kursus dan bundle (`CheckoutService.php` baris 384-397; `PromoCode.php` baris 52-55).
- **Jenis potongan.** Persen atau nominal tetap (`PromoCode.php` baris 60-66). Satu kode per transaksi (kolom `promo_code_id`). Memasang atau melepas kode menerbitkan kode transaksi baru ke Midtrans dan membatalkan yang lama (`CheckoutService.php` baris 471-472 dan 516-523).
- **Promo 100%.** Transaksi bernominal Rp 0 tanpa token Snap diselesaikan pembeli lewat "Selesaikan Transaksi" dan dilunasi dengan `payment_type = free`; **tidak** ada baris outbox FMS karena nominal nol (`CheckoutService.php` baris 506-511 dan 651-657; `Livewire/Payment/Show.php` baris 153-174; `TransactionFmsObserver.php` baris 85-89).
- **Batas per pengguna: TIDAK DITEMUKAN.** Tidak ada pemeriksaan "satu pengguna satu kali" di `getValidationError` maupun `applyPromoCode`; pembatasnya hanya kuota total.
- **Pengelolaan.** Admin LMS (menu "Promo Codes", `admin.promo-codes.index`, hanya admin; `routes/web.php` baris 133). Kode promo di LMS dan di web berdiri sendiri: tidak ada sinkronisasi kode promo antara kedua sistem di kode LMS (pencarian `promo` di `routes/api.php` tidak menemukan apa pun), sehingga kode promo web tidak otomatis berlaku di LMS.
- **BELUM DIKONFIRMASI (butuh pemilik/web):** kode promo e-learning web yang masih dipakai dan volumenya (hasil Q-G1), serta keputusan W2-4 (hentikan atau pertahankan; bila dipertahankan, admin LMS membuat kode padanannya).

### 12.4 Kode alumni (TERBUKTI DARI KODE (main))

- **Bukan fitur checkout LMS.** `AlumniCode` diterbitkan LMS sekali per pengguna per kursus saat sertifikat e-learning terbit (awalan `ALM-`), untuk dipakai di checkout **web utama** program BNSP. Web memvalidasi dan menukarnya lewat `POST /api/v1/alumni-codes/validate` dan `redeem` (`routes/api.php` baris 35-38; `AlumniCodeApiController.php`; `Certificate.php` baris 32-48; `AlumniCodeService.php`).
- **Checkout LMS tidak menerima kode alumni.** Pencarian `alumni` di `CheckoutService.php`, `PromoCode.php`, `CheckoutController.php`, `GuestCheckoutController.php`, `Transaction.php`, dan tampilan pembayaran tidak menemukan logika penerimaan; satu-satunya kemunculan adalah kalimat janji di layar sukses, yang tampil hanya bila `alumni_discount_percent` terisi dan config `program_pages.alumni_codes_redeemable` menyala (`checkout/success.blade.php` baris 16 dan 117; `ProgramClaims.php` baris 29-43).
- **Dampak.** Pembatasan ini tidak menghalangi penutupan penjualan e-learning di web: kode alumni berlaku untuk pembelian program BNSP, yang tetap di web.

### 12.5 Referral atau afiliasi

**TIDAK DITEMUKAN.** Pencarian `referral|affiliate|refer_code|referrer_code` (tanpa memperhatikan huruf besar) di `app`, `resources`, `routes`, `config`, dan `database` pada `origin/main` tidak menghasilkan apa pun. Bila web memiliki referral untuk e-learning dan keputusan W2-4 mempertahankannya, itu menjadi pekerjaan baru di LMS di luar Instruksi 01 dan memerlukan keputusan pemilik; tim LMS tidak mengerjakannya di paket ini.

### 12.6 Pixel Meta dan GA4 (TERBUKTI DARI KODE (main))

- **Aktif hanya bila dikonfigurasi.** Semua ID kosong secara bawaan: tidak ada skrip, banner persetujuan, maupun permintaan ke Meta atau Google (`config/tracking.php` baris 1-35; `TrackingContext.php` baris 40-43). Kuncinya: `META_PIXEL_ID`, `META_CAPI_TOKEN`, `GA4_MEASUREMENT_ID`, `GA4_API_SECRET`, `GOOGLE_ADS_ID`.
- **Pixel dan tag di browser, hanya setelah pengunjung menekan "Setuju"** pada banner persetujuan (`resources/js/tracking.js` baris 1-3 dan 130-132). Meta: `PageView`, `ViewContent` (halaman program; `courses/show.blade.php` baris 13-16), `InitiateCheckout` (klik tombol beli), `Lead` (saat transaksi baru dibuat, dengan `event_id` yang sama dengan sisi server untuk deduplikasi), `AddPaymentInfo`, `Contact` (baris 80-84 dan 123-128). GA4: `view_item`, `begin_checkout`, `generate_lead`, `add_payment_info` (baris 102-106 dan 125-127); tag Google Ads `config` bila `GOOGLE_ADS_ID` terisi.
- **`Purchase` hanya dari server.** Browser tidak pernah mengirim pembelian (`tracking.js` baris 3). Setiap transaksi yang menjadi lunas memicu Meta Conversions API dan GA4 Measurement Protocol tepat sekali (`CheckoutService.php` baris 863-870 dan 1166-1173; `ConversionTracker.php` baris 19-40), dengan syarat lunas, nominal lebih dari nol, dan tidak bertanda perlu tinjauan (`MetaCapi.php` baris 47-49; `Ga4MeasurementProtocol.php` baris 27-34). GA4 juga mensyaratkan persetujuan dan `client_id`. Meta tanpa persetujuan tetap dikirim tanpa data pribadi, hanya `external_id` ter-hash, selama `META_CAPI_WITHOUT_CONSENT=true` (bawaan) (`config/tracking.php` baris 18-21).
- **Atribusi dari web.** Parameter `utm_*`, `fbclid`, dan `gclid` yang dibawa tautan dari web ditangkap dan disalin ke transaksi (bagian 10.2); `fbc` dirakit dari `fbclid` bila ada persetujuan (`Consent.php` baris 27-47).
- **Cookie persetujuan tidak dibagi dengan web.** Cookie `te_consent` dipasang tanpa atribut domain (hanya untuk host LMS) (`tracking.js` baris 52-54), sehingga persetujuan yang diberikan di web tidak otomatis terbaca di LMS (kecuali web memasang cookie dengan nama dan domain induk yang sama, dan itu BELUM DIKONFIRMASI di sisi web); pembeli dapat melihat banner persetujuan lagi di LMS. Tidak ada konfigurasi linker lintas domain di kode LMS (pencarian `linker|cross-domain` di `resources`, `app`, `config` tanpa hasil); apakah sesi GA4 web dan LMS tersambung bergantung pada konfigurasi GA4 dan cookie `_ga`, dan itu tidak dapat dibuktikan dari kode.
- **BELUM DIKONFIRMASI (butuh pemilik/hosting; `.env` tidak dicetak di sini):** apakah `META_PIXEL_ID`, `GA4_MEASUREMENT_ID`, dan token server terisi di produksi LMS; apakah Pixel ID LMS sama dengan Pixel ID web; apakah penghitungan konversi iklan e-learning sudah dipindahkan ke LMS pada saat penjualan web ditutup.

---

## 13. Butir 5: jalur pelunasan manual e-learning oleh admin LMS

### 13.1 Tiga jalur yang berbeda (jangan tertukar)

| Jalur | Siapa dan di mana | Transaksi LMS? | Akses | Bukti pembayaran | Umpan FMS |
|---|---|---|---|---|---|
| **A. Pelunasan manual transaksi** (yang dimaksud butir 5) | Admin LMS, menu "Pembayaran" (`admin.transactions.index`), tombol Ubah Status, pilih Lunas | Harus sudah ada transaksi `pending` | `access_duration_days` hari sejak diberikan | Terbit | Baris outbox `perlu_ditinjau` (`MANUAL_PAYMENT`), tidak dikirim otomatis |
| **B. `/enroll` dari web** (proses manual web sekarang) | Admin web klik Enroll, memanggil `POST /api/v1/enroll` | Tidak ada | **730 hari** untuk enrollment baru bila `WEB_ENROLL_ACCESS_DAYS=730` menyala, selain itu **tanpa batas** (`EnrollmentApiController::grantAccess`) | Tidak ada dari LMS | Tidak masuk (K-U1); penjualan web masuk FMS lewat jalur web (`participant-payments`), bukan lewat LMS |
| **C. Enrollment manual admin LMS** | Admin LMS, menu "Enrollment" (`admin.enrollments.index`) | Tidak ada | Tanpa batas kecuali admin memilih tanggal (`ManualEnrollment.php` baris 194-198) | Tidak ada | Tidak masuk |

Jalur C tidak membuat transaksi, tidak menerbitkan bukti pembayaran, dan tidak menulis baris outbox (`ManualEnrollment.php` baris 157-214: hanya `Enrollment::grant` dan `setExpiry`). Bila dipakai untuk pembeli berbayar, penjualan itu tidak pernah masuk umpan FMS dari LMS. W2-5 menutup "Pendaftar Manual" di web untuk program bertanda; kode LMS tidak punya penutup serupa untuk menu "Enrollment". Aturan bahwa penjualan berbayar tidak boleh lewat jalur C: **BELUM DIKONFIRMASI (butuh keputusan pemilik)**.

### 13.2 Cara admin melakukan pelunasan manual (jalur A) (TERBUKTI DARI KODE (main))

**Prasyarat.** Transaksi `pending` untuk pembeli dan kursus itu harus sudah ada di LMS, yaitu pembeli sudah membuka URL checkout LMS (pengguna login) atau mengirim layar data diri (tamu) sehingga transaksi terbentuk dan ia sampai ke layar pembayaran. Admin **tidak dapat** membuat transaksi sendiri: satu-satunya pembuat transaksi adalah `CheckoutService.php` baris 151 (kursus) dan 227 (bundle). Hanya peran `admin` yang dapat membuka halaman dan menjalankan aksinya (`routes/web.php` baris 122 dan 140; `RequiresAdmin.php` memeriksa ulang di tiap permintaan Livewire); instruktur tidak.

**Langkah:**

1. Masuk sebagai admin, buka menu **Pembayaran** (`/admin/transactions`, judul "Manajemen Pembayaran").
2. Cari transaksi dengan kode transaksi, nama atau email pembeli, atau judul kursus (`TransactionManager.php` baris 391-409). Pastikan statusnya `pending`.
3. Klik ikon **Ubah Status** (pensil) pada baris itu (`transaction-manager.blade.php` baris 227).
4. Pilih status **Lunas (akan otomatis enroll user)**, isi **Catatan**, klik **Simpan Perubahan** (modal pada baris 428-481).
5. Kolom Catatan di layar bertanda "opsional" dan kode tidak memaksanya (`TransactionManager.php` baris 85-113). Catatan tersimpan sebagai `status_message` pada `raw_response` dan ikut ditulis ke log aplikasi (`TransactionManager.php` baris 118-119); di data transaksi, itulah satu-satunya jejak alasan pelunasan. Karena itu prosedur sebaiknya mewajibkan admin menulis alasan dan rujukan bukti bayar. Aturan prosedur itu keputusan pemilik: **BELUM DIKONFIRMASI**.
6. Jangan memakai tombol Sync Midtrans untuk pelunasan manual; sync hanya menarik status dari Midtrans.

### 13.3 Akibat pelunasan manual (TERBUKTI DARI KODE (main))

- **Status transaksi.** `paid`, dengan `payment_type = manual` dan `raw_response` berisi data sintetis (`settlement`, `gross_amount` = nominal transaksi, `status_message` "Manual oleh admin #id: catatan"), tanpa `order_id` dan `transaction_id` Midtrans (`TransactionManager.php` baris 101-109; `CheckoutService.php` baris 784-873).
- **Akses.** Diberikan lewat `Enrollment::grantByPurchase`: pembelian baru atau aktif ulang mulai dari **saat admin menekan Simpan**, bukan dari tanggal pembeli membayar di luar LMS; panjangnya `access_duration_days` (kursus tanpa durasi: tanpa batas); bila pembeli masih punya akses, diperpanjang dari tanggal habisnya (`CheckoutService.php` baris 1104-1133; `Enrollment.php` baris 183-226).
- **Bukti pembayaran.** PDF "Bukti Pembayaran" dapat diunduh pembeli dan admin selama transaksi lunas, nominal lebih dari nol, dan tidak bertanda perlu tinjauan; metode tertulis "Manual". Pelunasan manual tidak menandai transaksi perlu tinjauan (tanda D3 tidak dipakai), jadi bukti tetap terbit (`PaymentReceiptController.php` baris 22-25; `PaymentInvoiceNotification.php` baris 42; `ReceiptPdfGenerator.php` baris 25; route `checkout.receipt`, `routes/web.php` baris 199-200).
- **Email dan notifikasi.** Email invoice ke pembeli, notifikasi ke semua admin, notifikasi pendaftaran ke pembeli (dan ke instruktur untuk kursus tunggal), serta permintaan invoice resmi ke finance bila pembeli mencentang "dibayar oleh perusahaan" dan `FINANCE_EMAIL` terisi (`CheckoutService.php` baris 863-870, 1140-1160, 1178-1195).
- **Pelacakan iklan.** `trackPurchase` ikut berjalan; syarat Meta dan GA4 tidak mengecualikan `payment_type = manual` (`MetaCapi.php` baris 47-49; `Ga4MeasurementProtocol.php` baris 27-34). Akibatnya pelunasan manual dapat mengirim event `Purchase` ke Meta dan GA4 bila keduanya aktif dan syarat persetujuannya terpenuhi, walau tidak ada uang lewat Midtrans. Apakah pelunasan manual perlu dikecualikan dari pelacakan konversi: **BELUM DIKONFIRMASI (butuh keputusan pemilik)**; paket ini tidak mengubah kode.
- **Outbox FMS (MANUAL_PAYMENT, perlu_ditinjau).** Saat transaksi berpindah ke lunas, nominal lebih dari nol, dan lunas pada atau sesudah `FMS_SYNC_START_AT` (bawaan 1 Jan 2027 00.00 WIB), observer menulis satu baris `sale` per target (`TransactionFmsObserver.php` baris 56-92; `config/fms.php` baris 45). Karena `payment_type = manual`, alasannya `MANUAL_PAYMENT` dan statusnya `perlu_ditinjau`: tidak dikirim otomatis dan jadwal kirimnya kosong (`FmsOutboxWriter.php` baris 71-95 dan 302-320; konstanta di `app/Models/FmsOutbox.php` baris 45 dan 63). Pemeriksaan ulang sebelum kirim menahannya lagi bila entah bagaimana lolos (`FmsOutboxWriter.php` baris 231-243). Payload manual memakai `midtrans_transaction_id` null dan `gross_amount` = nominal ditagih (`SalePayloadBuilder.php` baris 49-57). Baris terlihat di menu **Outbox FMS** (`/admin/fms-outbox`, hanya admin).
- **Pengecualian baris outbox.** Pelunasan manual untuk transaksi bernominal Rp 0, atau yang lunas sebelum `FMS_SYNC_START_AT`, tidak menghasilkan baris outbox (`TransactionFmsObserver.php` baris 85-92).

### 13.4 Yang belum ada dan yang belum dikonfirmasi

- **Tindakan Lepas ke antrean dan Tutup tanpa kwitansi belum ada di `main`.** Halaman Outbox FMS hanya-baca (`app/Livewire/Admin/FmsOutbox.php` baris 21; `docs/paket-fms/L1-L6-OUTBOX-FMS.md` baris 104 dan 106). Itu pekerjaan L-7 butir a (Instruksi 01). Sampai L-7 live, baris `MANUAL_PAYMENT` tetap `perlu_ditinjau` dan tidak mencapai FMS. Sebelum L-7, tidak ada cara resmi di aplikasi bagi finance untuk memutuskan baris itu; cara sementara lewat konsol server disebut dokumen outbox hanya untuk baris `gagal`, bukan untuk `perlu_ditinjau`.
- **BELUM DIKONFIRMASI (butuh finance, butir 0-B):** pelunasan manual diperlakukan sebagai `perlu_ditinjau`, saluran pemberitahuan baris `perlu_ditinjau`, dan perlakuan akun kas untuk uang yang dibayar di luar Midtrans (kontrak LMS-FMS bagian 8 butir 6 menyebut finance memeriksa dasbor Midtrans, tetapi pembayaran di luar Midtrans tidak akan ditemukan di sana).
- **BELUM DIKONFIRMASI (butuh pemilik):** siapa admin LMS yang berwenang melunasi manual, catatan wajib, dan larangan jalur C untuk penjualan berbayar.
- **Risiko penghitungan ganda.** Bila pembeli sudah membayar di web (jalur web ke FMS) lalu admin juga melunasi manual transaksi LMS, uang yang sama dapat muncul di dua umpan. Penahanan `MANUAL_PAYMENT` ada justru untuk memberi finance kesempatan memutuskan; karena itu bukti bayar sebaiknya dicatat di catatan transaksi (bagian 13.2 langkah 5); aturan wajib atau tidaknya adalah keputusan pemilik.

---

## 14. Pernyataan kesiapan LMS untuk web utama

**Status: BELUM DINYATAKAN.**

Pernyataan kesiapan harus tertulis dan bertanggal paling lambat **4 Jan 2027** (W2-3; Instruksi 01, L-B). Dokumen ini, termasuk tabel-tabel "TERBUKTI DARI KODE" di atas, **bukan** pernyataan itu. Siapa yang berwenang menandatangani pernyataan itu tidak ditetapkan di dokumen koordinasi; usulan tim LMS adalah pemilik atau penerima kuasa pemilik, dan hal itu **BELUM DIKONFIRMASI (butuh pemilik atau sesi audit)**. Status di atas tidak diubah menjadi siap oleh pembaruan fakta kode. Selama status belum berubah, guard "tutup dan arahkan" di web utama tidak boleh aktif, dan penjualan e-learning di web berjalan seperti sekarang (W2-3).

Daftar centang di bawah adalah **usulan kriteria tim LMS**, bukan keputusan pemilik: Instruksi 01 (L-B) hanya meminta jawaban tertulis atas lima butir, sedangkan syarat tambahan (mis. B5 menyebut tindakan Lepas dan Tutup L-7 butir a, yang dijadwalkan 23 Des sampai 5 Jan pada Instruksi 00 bagian 6) belum ditetapkan pemilik atau sesi audit. Kriteria final: **BELUM DIKONFIRMASI (butuh pemilik atau sesi audit)**. Bila disetujui, kotak-kotaknya harus terpenuhi dan dibuktikan sebelum 4 Jan 2027. Semua kotak kosong pada saat dokumen ini ditulis (21 Des 2026). Mengisi kotak = mencatat bukti dan tanggal di kolom sebelah kanan oleh orang yang memeriksa, bukan oleh dokumen ini.

### 14.1 Prasyarat produksi (Instruksi 01, L-A; batas 30 Des 2026)

| Kotak | Syarat | Bukti yang diminta | Diperiksa oleh dan tanggal |
|---|---|---|---|
| [ ] A1 | Paket E Gelombang 3a (`1f9a233` atau lebih baru) live di produksi. | Keluaran pemeriksaan kolom `courses.access_duration_days` ada. | |
| [ ] A2 | Admin mengisi masa akses **365** hari dan `fms_product_code` (`EL-...`) untuk **setiap** kursus yang dijual. | Keluaran Kueri 1 dan Kueri 2 (bagian 9.3), tanpa data pembeli. | |
| [ ] A3 | Satu pembelian uji membuktikan `enrollments.expires_at` terisi 365 hari dari pembelian. | Id transaksi uji dan `expires_at`-nya. | |
| [ ] A4 | Kode PR #48 (outbox FMS) terdeploy, migrasi lebih dulu, `FMS_SYNC_ENABLED` mati, **sebelum 1 Jan 2027 00.00 WIB**. Bila terlambat, `fms:outbox-backfill` (L-7) wajib ada dan dijalankan sebelum pengiriman dinyalakan. | Keluaran migrasi dan bukti flag mati. | |

### 14.2 Lima butir L-B

| Kotak | Butir | Syarat | Bukti yang diminta | Diperiksa oleh dan tanggal |
|---|---|---|---|---|
| [ ] B1 | 1 | Daftar kursus dan harga produksi cocok dengan semua produk e-learning web yang dijual (tabel bagian 9.4 terisi lengkap; harga sama dalam rupiah bulat; kursus terbit). Butuh pemilik/L-A. | Tabel 9.4 terisi dan hasil Kueri 1 dari produksi. | |
| [ ] B2 | 2 | Daftar id kursus ke URL (bagian 10.3) terisi dari Kueri 1 produksi; domain `{LMS_BASE}` produksi dikonfirmasi hosting; satu URL checkout per kursus sudah dibuka di produksi dan menampilkan layar data diri tanpa 404; developer web mengonfirmasi cara memperoleh slug (API atau tabel tetap) dan perilaku slug yang berubah. | Tabel 10.3 terisi, konfirmasi hosting, dan konfirmasi developer web. | |
| [ ] B3 | 3 | Pemilik dan developer web memutuskan bahwa halaman program LMS yang dapat diindeks dan berkanonik ke dirinya sendiri diterima berdampingan dengan halaman program web yang tetap terindeks (W2-2), atau canonical diatur lain lewat pekerjaan terpisah. Butuh keputusan; pemeriksaan terindeks lewat Search Console bersifat informasi. | Catatan keputusan. | |
| [ ] B4 | 4 | Keputusan W2-4 (promo dan referral e-learning: hentikan atau pertahankan) diambil setelah hasil Q-G1 web dan jawaban bagian 12. Bila promo dipertahankan: kode padanan sudah dibuat admin LMS (Kueri 4 sebagai pembanding). Referral: tidak tersedia di LMS (pekerjaan baru bila dibutuhkan). Nilai Pixel Meta dan GA4 produksi LMS dikonfirmasi bila pengukuran iklan e-learning harus pindah ke LMS. | Catatan keputusan W2-4 dan konfirmasi konfigurasi. | |
| [ ] B5 | 5 | Prosedur pelunasan manual (bagian 13) disetujui: admin yang berwenang, catatan wajib, larangan jalur C untuk penjualan berbayar, dan keputusan pelacakan konversi untuk pelunasan manual. Finance menjawab butir 0-B (pelunasan manual menjadi `perlu_ditinjau`, saluran pemberitahuan, perlakuan uang di luar Midtrans). Tindakan Lepas dan Tutup (L-7 butir a) tersedia, atau ada cara sementara tertulis yang disetujui finance. | Catatan prosedur, jawaban finance, dan status L-7. | |

### 14.3 Penutup

| Kotak | Syarat | Bukti | Diperiksa oleh dan tanggal |
|---|---|---|---|
| [ ] C1 | Pernyataan tertulis kesiapan LMS untuk web utama, bertanggal paling lambat 4 Jan 2027, merujuk A1 sampai A4 dan B1 sampai B5 (penandatangan: usulan pemilik atau penerima kuasa pemilik, BELUM DIKONFIRMASI). | Teks pernyataan beserta tanggal dan pengirimnya. | |

**Kolom pernyataan (dikosongkan; diisi oleh pihak yang berwenang menyatakan, usulan: pemilik atau penerima kuasanya, BELUM DIKONFIRMASI):**

- Tanggal pernyataan: ______
- Dinyatakan oleh (nama dan jabatan): ______
- Isi pernyataan: ______
- Bukti terlampir: ______

Hubungan dengan keputusan lain: bila pernyataan tidak ada pada 4 Jan 2027, W2-3 tidak mengizinkan penjualan e-learning di web dihentikan; go-live web 1 Feb 2027 (K-U1) tidak bergeser oleh dokumen ini, dan pergeseran apa pun hanya oleh sesi audit atau pemilik sesuai dokumen koordinasi.

---

## 15. Yang belum terverifikasi, permintaan keputusan, dan riwayat dokumen

### 15.1 Yang belum terverifikasi (bagian 8 sampai 14)

1. Keadaan produksi LMS: versi yang berjalan, apakah Paket C dan Paket E (3a) sudah live, apakah migrasi `access_duration_days` dan `fms_product_code` sudah berjalan (butuh pemilik/L-A).
2. Daftar kursus terbit, harga, kode produk FMS, dan masa akses di produksi (Kueri 1 sampai 3, butuh pemilik/L-A).
3. Domain produksi LMS dan konfirmasi tim hosting (butuh hosting/pemilik).
4. Konfigurasi Midtrans produksi (`php artisan midtrans:check`), Meta Pixel, GA4, `FINANCE_EMAIL` (butuh pemilik/hosting; nilai tidak dicetak).
5. Status terindeks halaman LMS dan keputusan kanonik bersama web (butuh pemilik/web).
6. Ada atau tidaknya bundle aktif di produksi (Kueri 3).
7. Keputusan W2-4 (promo dan referral) dan hasil Q-G1 web (butuh pemilik/web).
8. Prosedur pelunasan manual: jawaban finance (0-B), aturan admin berwenang, larangan jalur C, dan keputusan pelacakan konversi pada pelunasan manual (butuh pemilik/finance).
9. Tindakan Lepas dan Tutup di halaman Outbox FMS (L-7 butir a) belum ada di `main`.
10. Apakah web menyimpan slug dari webhook atau membangunnya dari API (butuh developer web).
11. Pembaruan ini tidak menjalankan suite tes; tidak ada kode aplikasi, tes, migrasi, atau konfigurasi yang diubah.

### 15.2 Riwayat dokumen

| Tanggal | Perubahan |
|---|---|
| 8 Des 2026 | Versi awal: konfirmasi PR #45 dan #49 (bagian 1 sampai 7). |
| 21 Des 2026 | Pembaruan paket L-B: header dan status pernyataan kesiapan; ringkasan butir 3 (domain dan route login dirujuk ke kode dan dokumen operasional); bagian 2 (daftar field payload `course` dilengkapi dengan `slug`, sesuai `WebUtamaWebhook.php` baris 63); bagian 4 butir pertama (PR LMS #4 sudah di-merge ke `main`, `content` lesson tidak lagi keluar dari API); bagian 5 (angka tes diberi tanggal); bagian baru 8 sampai 15. Bagian 1, 3, 6, dan 7 tidak diubah. |
| 21 Des 2026 | Koreksi hasil verifikasi independen atas bagian 8 sampai 15 terhadap `origin/main` @ `d9f0810`: tanggal komit basis kode; atribusi keputusan W2-1 dan W2-6; klaim "hanya" pada parameter query beserta rujukan baris atribusi; klaim "satu-satunya jejak" catatan pelunasan manual; dan kriteria serta penandatangan pernyataan kesiapan (bagian 14) ditandai usulan, belum dikonfirmasi. |
| 23 Des 2026 | L-9 (instruksi resmi auditor, keputusan pemilik U-7, 22 Des 2026): bagian 9.5 butir "Masa akses." (730 hari), "Email pendaftaran." (tiga kalimat), "Sudah punya akses.", dan butir baru "Perpanjangan peserta web." (perpanjangan dilakukan di LMS; web tidak menjual perpanjangan; arahkan pertanyaan perpanjangan ke halaman kursus LMS); bagian 13.1 jalur B (730 hari bila menyala). |
