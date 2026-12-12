# Instruksi Developer — Paket D (setelah deploy `b87a8ee`)

- **Konteks:** `main` = `b87a8ee` = yang berjalan di produksi sejak 10 Des 2026 (lihat `docs/CATATAN-DEPLOY-LMS-20261210.md`, termasuk bagian 10 "Addendum operasional"). Paket A, B, C, tindak lanjut C, dan integrasi web utama sudah live. Paket D mengerjakan sisa temuan audit yang berdampak ke **kredibilitas sertifikat, email transaksi, pembayaran, kecepatan, dan kemampuan tim bekerja tanpa pemilik**.
- **Versi dokumen:** diperbarui 12 Des 2026 dengan fakta produksi dan keputusan pemilik (bagian "Status awal" di bawah).
- **Estimasi total:** ±25 jam kerja untuk D1–D11, ditambah D12 (opsional, ±4 jam, hanya setelah persetujuan pemilik). Kerjakan berurutan; D1, D5, D6 dulu karena cepat. **Bila pemilik melaporkan ada pembayaran Midtrans yang lunas di dasbor tetapi `pending` di LMS, D3 naik ke urutan pertama.**
- **Cara membaca dokumen ini dari sesi lain:**

  ```bash
  git fetch origin claude/lucid-pasteur-wjmdav
  git show origin/claude/lucid-pasteur-wjmdav:docs/INSTRUKSI-DEV-PAKET-D.md
  ```

## Status awal (fakta produksi per 12 Des 2026)

Semua angka di bawah dilaporkan pemilik dari produksi dan **belum diverifikasi developer**. Developer tidak punya akses produksi.

| Area | Fakta | Dampak ke Paket D |
|---|---|---|
| Antrean email | `QUEUE_CONNECTION=database`. Tabel `jobs` berisi 1.612 notifikasi tertahan (tertua 7 Mei 2026). Pemilik **membuang 1.520** (invoice 54, notifikasi admin 55, pendaftaran instruktur 27, pendaftaran peserta >14 hari 900, sertifikat >60 hari 484) dan menyisakan 92 (pendaftaran peserta ≤14 hari 42, sertifikat ≤60 hari 50). `failed_jobs` = 1 (job lama, `ModelNotFoundException`). | D1 menjadi **memformalkan dan mencegah terulang**, bukan memulai dari nol |
| Worker | Pemilik memasang **satu entri crontab** `* * * * * /usr/local/bin/ea-php82 <APP>/artisan queue:work --stop-when-empty --max-jobs=1 --max-time=50 --tries=3 >> ~/queue-cron.log 2>&1` (≤60 email/jam). Terbukti berjalan (`DONE` pada 23:17 dan 23:18). | Jangan menambah `queue:work` ke scheduler (akan ganda) |
| Scheduler | Satu-satunya `schedule:run` di crontab milik **aplikasi lain** (`lsp.trilogikaedutama.id`). **LMS tidak punya `schedule:run`**, jadi `notifications:send-reminders` belum pernah berjalan di produksi (tidak ada satu pun job pengingat). | Jangan memasang `schedule:run` LMS sebelum D1 langkah 2 selesai |
| Email | SMTP aktif sejak 10 Des (email reset password terkirim ke Kotak Masuk). Email masih berbahasa Inggris. | D5 |
| Pembayaran | `transactions`: 22 `paid` (semuanya Rp 0, Juli 2026), 33 `pending` senilai Rp 12.268.000 (Mei–Des). **33 dari 33** `pending` punya `snap_token`; `laravel.log` (sejak 31 Jan 2026) tanpa galat token Midtrans. Kunci server berawalan `Mid-server-`. `.env` menulis `MIDTRANS_CLIENT_KEY =...` dan `MIDTRANS_IS_PRODUCTION =...` (spasi sebelum `=`), terbaca normal oleh `phpdotenv` 5.6.3. **Belum diketahui** apakah ada pembayaran lunas di dasbor Midtrans yang tidak tercatat (pemilik sedang memeriksa Settlement dan Payment Notification URL). | D3 (+ rekonsiliasi), D11 |
| `GET /api/v1/auth` | Log akses LMS 30 Nov–12 Des (HTTPS 20.670 baris) tidak memuat permintaan ke `/api/v1/auth` maupun `password=` di URL. Rentang 12 hari, bukan 30. | D7 tetap bertahap |
| Header | `Referrer-Policy` tidak ada. | D6 |
| Backup di server | `~/backup-db-pra-*.sql.gz` dan `~/backup-pra-b87a8ee-*.tar.gz` (memuat data pribadi); pemilik menghapusnya ±17 Des. | Jangan bergantung padanya |

**Keputusan pemilik (tertulis):** nama tersamarkan pada pencarian nomor sertifikat dengan format `Andi Wijaya` → `A**i W****a` (D2); pembayaran kode lama dengan nominal berbeda berstatus `needs_review` (D3); backlog email dibuang dan dikirim seperti di atas (D1).

## Ringkasan (urut pengerjaan)

| # | Pekerjaan | Audit | Est. | Migrasi? | Dampak bisnis |
|---|---|---|---|---|---|
| D1 | Antrean email: formalkan worker, pengingat aman (`--dry-run`), deteksi antrean macet, dokumen cron | H8 | 2 jam | tidak | **Conversion**: invoice, sertifikat terkirim, dan tidak diam-diam macet lagi |
| D5 | Email dan notifikasi berbahasa Indonesia | — | 2 jam | tidak | Kepercayaan peserta |
| D6 | Header keamanan (`Referrer-Policy`, dll.) | — | 1 jam | tidak | Kerapian, tutup temuan deploy |
| D2 | Sertifikat: batasi enumerasi, cache PDF, QR tanpa `imagick` | H6 | 5 jam | **ya** (kolom `pdf_path`) | **Authority**: sertifikat BNSP adalah produk utama |
| D3 | Kode transaksi lama setelah ganti promo + **rekonsiliasi `pending` dengan Midtrans** | M4 | 5 jam | **ya** (tabel riwayat kode) | **Conversion**: peserta sudah bayar tapi tidak dapat akses |
| D4 | Dashboard siswa: jangan memuat nilai semua siswa dan isi materi | M7 | 1,5 jam | tidak | Kecepatan saat peserta bertambah |
| D7 | `GET /api/v1/auth`: ukur pemakaian, lalu matikan | H7 | 1,5 jam + tunggu 7 hari | tidak | Keamanan |
| D8 | CI GitHub Actions | — | 2 jam | tidak | **Scalability** |
| D9 | README nyata, SOP rilis cPanel, skrip pembangun paket rilis | — | 3 jam | tidak | **Scalability**: rilis tanpa pemilik |
| D10 | Kerapian kecil: rotasi log, `.env.example` | L4 | 30 mnt | tidak | Kuota disk cPanel |
| D11 | Pemeriksa konfigurasi Midtrans (kunci, mode, URL notifikasi) | — | 1 jam | tidak | **Conversion**: mencegah checkout yang diam-diam tidak bisa membayar |
| D12 | **Opsional**: kampanye email terkendali (484 sertifikat lama, keranjang tertinggal) | — | 4 jam | tidak | **Conversion**; hanya dengan persetujuan pemilik |

**Pengelompokan PR** (semuanya "Create a merge commit", jangan squash): PR-1 = D1; PR-2 = D5 + D6; PR-3 = D3; PR-4 = D2; PR-5 = D4; PR-6 = D7; PR-7 = D8 + D9 + D10 + D11; PR-8 = D12 (bila disetujui). PR yang membawa migrasi (D2, D3) **dipisah** supaya bisa dilatih dan di-deploy sendiri.

## Aturan main

1. Jangan `force-push`, jangan `rebase` branch yang sudah di-push, jangan commit langsung ke `main`. Semua pekerjaan di branch baru dari `origin/main`.
2. **Jangan deploy dan jangan menjalankan migrasi atau perintah artisan di produksi.** Deploy dilakukan pemilik mengikuti `docs/CATATAN-DEPLOY-LMS-20261210.md` dan `docs/deploy/deploy-lms-b87a8ee.sh`.
3. Kueri ke produksi hanya `SELECT` dan hanya dijalankan pemilik. Jangan meminta kredensial produksi.
4. Jangan menempel `.env`, kunci API, kunci Midtrans, atau kredensial ke chat, tiket, atau commit.
5. Pesan commit berawalan `Paket D (Dn):`. Jalankan `php artisan test` sebelum dan sesudah tiap item; angka dasar = hasil di `main` (514 tes pada Paket C, 47 berkas tes di `tests/`).
6. Tiap migrasi **aditif saja** (tambah tabel atau kolom `nullable`; jangan ubah atau hapus kolom lama). Latih di salinan database lokal dan lampirkan hasilnya di PR (ikuti pola `docs/paket-c/`).
7. Perubahan yang menyentuh uang (D3) wajib punya tes yang gagal sebelum perbaikan dan lulus sesudahnya.
8. Setiap rilis yang berisi perubahan `vendor/` wajib menyertakan **`vendor/autoload.php` bersama `vendor/composer/`** (pelajaran deploy 10 Des).

---

## D1 — Antrean email: formalkan, aman, dan tidak macet diam-diam (2 jam)

**Masalah awal (terbukti di kode):**
- `config/queue.php:16` dan `.env.example:41`: `QUEUE_CONNECTION=database`.
- 10 notifikasi di `app/Notifications/` mengimplementasi `ShouldQueue` (`PaymentInvoiceNotification`, `AdminPaymentReceivedNotification`, `NewEnrollmentNotification`, `InstructorNewEnrollmentNotification`, `CourseCompletedNotification`, `AssignmentGradedNotification`, `InstructorNewSubmissionNotification`, `LearningReminderNotification`, `AssignmentReminderNotification`, `QueuedResetPassword`). Dipanggil dari `CheckoutService.php` (±baris 43, 50, 596, 606, 620, 628) dan `CertificateService.php:212`.
- `routes/console.php` hanya menjadwalkan `notifications:send-reminders`. Tidak ada worker di repo, sehingga selama berbulan-bulan job menumpuk **tanpa ada tanda apa pun**. Itulah akar masalahnya: kegagalan yang diam.

**Yang sudah dilakukan pemilik secara manual (12 Des 2026):** backlog dibersihkan dan satu entri crontab untuk worker dipasang (lihat "Status awal" dan `CATATAN-DEPLOY-LMS-20261210.md` bagian 10). Tugas developer: **memformalkan di repo, mencegah terulang, dan menutup celah**.

**Perubahan:**
1. **Jangan** menambahkan `queue:work` ke `routes/console.php`: worker sudah dijalankan oleh crontab terpisah dan menambah jadwal akan menggandakannya. Dokumentasikan hal ini di dokumen cron (langkah 4).
2. **Pengingat harian harus aman sebelum `schedule:run` LMS dipasang.** `notifications:send-reminders` belum pernah berjalan di produksi dan akan menyasar semua peserta yang memenuhi syarat pada hari pertama. Tambahkan:
   - opsi `--dry-run` (tidak mengirim, hanya mencetak jumlah penerima per jenis pengingat dan 5 contoh ID peserta tanpa email/nama);
   - batas jumlah per eksekusi (`--limit`, bawaan dari env `REMINDER_MAX_PER_RUN`, nilai awal **50**) dengan urutan deterministik, sehingga sisanya terkirim pada hari berikutnya;
   - jaminan **idempoten**: peserta yang sudah menerima pengingat jenis yang sama pada hari yang sama tidak dikirimi lagi (periksa tabel `notifications` atau kolom penanda; jangan menambah kolom bila sudah ada cara lain);
   - jam kirim dan pembatasan hari mengikuti `notification_settings` yang sudah ada.
   Laporkan di PR berapa penerima yang akan dikirimi pada hari pertama menurut kriteria saat ini. **Pemilik** yang memutuskan kapan `schedule:run` dipasang.
3. **Deteksi antrean macet.** Perintah baca-saja `php artisan queue:summary`: jumlah job per kelas notifikasi (cocokkan nama kelas lengkap dengan regex `App\\Notifications\\(\w+)` pada kolom `payload`; **jangan** memakai `LIKE '%NewEnrollmentNotification%'` karena juga cocok dengan `InstructorNewEnrollmentNotification`), umur job tertua, jumlah `attempts > 0`, dan jumlah `failed_jobs`. Tambahkan banner di panel admin (atau baris di dashboard admin) bila job tertua lebih tua dari **30 menit** atau `failed_jobs` lebih dari 10: "Antrean email macet". Tidak mengubah data.
4. `docs/ops/CRON-CPANEL.md`: isi crontab produksi apa adanya (entri worker LMS, dan catatan bahwa `schedule:run` yang ada milik aplikasi lain), cara memantau (`~/queue-cron.log`, `queue:failed`, `queue:summary`, cPanel → Email → Track Delivery untuk bounce), cara menaikkan laju (ubah `--max-jobs=` di crontab; batas kirim per jam hosting masih **belum diketahui**, tanya pemilik), cara menangani `failed_jobs` (`queue:retry`, `queue:flush` hanya atas izin pemilik), cara memasang `schedule:run` LMS setelah langkah 2 lolos, dan peringatan `APP_URL` harus `https://lms.trilogikaedutama.id` karena tautan di email dari worker memakai `config('app.url')`. Sertakan cara merotasi `~/queue-cron.log`.
5. Kegagalan pengiriman invoice tidak boleh mengubah status transaksi, tetapi harus tercatat di log dengan kode transaksi (tanpa isi email).

**Catatan temuan yang dikoreksi:** tidak adanya job invoice atau notifikasi admin sesudah 15 Jul **bukan bug**: `transactions` hanya memuat 22 `paid` (semuanya Rp 0, terakhir Juli). Jangan menghabiskan waktu menyelidikinya; penyebab tidak adanya pembayaran lunas dibahas di D3 dan D11.

**Tes:**
- Tes `queue:summary` membedakan `NewEnrollmentNotification` dari `InstructorNewEnrollmentNotification` (data-provider dengan payload nyata kedua kelas) dan tidak mengubah baris `jobs`.
- Tes `notifications:send-reminders`: `--dry-run` tidak mengirim dan tidak menulis apa pun; `--limit` dipatuhi; menjalankan dua kali pada hari yang sama tidak mengirim ganda; peserta tanpa enrollment yang memenuhi syarat tidak dikirimi.
- Tes banner antrean macet: job berumur 31 menit memicu peringatan, job berumur 5 menit tidak.
- Tes integrasi: dengan `QUEUE_CONNECTION=database`, `Mail::fake()`, dan `Artisan::call('queue:work', ['--stop-when-empty' => true])`, pembayaran lunas menghasilkan email invoice; `Notification::fake()` saja **tidak cukup**.

**Selesai bila:** PR memuat `queue:summary`, banner antrean macet, mode `--dry-run`/`--limit`/idempoten untuk pengingat, dan dokumen cron; tes hijau; dan laporan menyebut jumlah penerima pengingat hari pertama.

---

## D5 — Email dan notifikasi berbahasa Indonesia (2 jam)

**Masalah (terbukti):** email reset password yang diterima pemilik pada 10 Des berbahasa Inggris ("Hello! You are receiving this email…", subjek "Reset Password Notification"). `config/app.php:81-85` memakai `en`, dan repo **tidak memiliki folder `lang/`**. `QueuedResetPassword` (`app/Notifications/QueuedResetPassword.php`) hanya `extends ResetPassword` bawaan.

**Perubahan:**
1. Buat satu kelas notifikasi reset password berbahasa Indonesia yang dipakai **kedua jalur**: API (`EnrollmentApiController`, via `QueuedResetPassword`) dan alur lupa-password di web. Periksa `app/Models/User.php` (`sendPasswordResetNotification`) agar jalur web memakainya juga.
   - Subjek: `Atur Ulang Kata Sandi — LMS Trilogika`.
   - Isi: sapaan memakai nama, penjelasan singkat, tombol "Atur Ulang Kata Sandi", masa berlaku 60 menit (ambil dari `config('auth.passwords.users.expire')`), kalimat "abaikan bila bukan Anda", penutup "Salam, Tim Trilogika Edutama". Tautan cadangan di bawah tombol tetap ada.
2. Audit semua 10 kelas di `app/Notifications/` dan semua `resources/views/emails` / `vendor/mail` yang dipakai: ganti teks berbahasa Inggris ke Indonesia dengan nada semi-formal. Daftarkan temuan di deskripsi PR (kelas, string lama, string baru).
3. `.env.example`: `APP_LOCALE=id`, `APP_FALLBACK_LOCALE=id`, `APP_FAKER_LOCALE=id_ID`; buat `lang/id/` minimal untuk `auth.php`, `passwords.php`, `validation.php` bila pesan validasi bawaan masih muncul dalam bahasa Inggris di formulir publik (login, daftar, reset).
4. Nama pengirim: biarkan `MAIL_FROM_NAME` dari `.env` (pemilik sudah mengatur "Trilogika Edutama").

**Tes:** render email reset dan invoice (`render()` dari `MailMessage`), assert tidak ada frasa Inggris kunci ("You are receiving", "Regards", "Reset Password Notification"), assert tautan menuju `route('password.reset', ...)`, dan assert `shouldSend` `QueuedResetPassword` tetap menolak token yang kedaluwarsa.

**Selesai bila:** semua email yang dikirim ke peserta berbahasa Indonesia, jalur web dan API memakai satu kelas, tes hijau.

---

## D6 — Header keamanan (1 jam)

**Masalah (terbukti):** tidak ada middleware header di `bootstrap/app.php`; header `X-Content-Type-Options` hanya di `LessonDocumentController` dan `SubmissionDownloadController`. `curl -I` pada produksi tidak menampilkan `Referrer-Policy`.

**Perubahan:** middleware `SecurityHeaders` (grup `web`, tidak untuk `api/*` selain bila perlu) yang menambahkan:
- `Referrer-Policy: strict-origin-when-cross-origin` (**wajib bukan `no-referrer`**: embed YouTube Unlisted membutuhkan referer asal-usul; `no-referrer` memicu galat pemutar).
- `X-Content-Type-Options: nosniff`.
- `X-Frame-Options: SAMEORIGIN`.
- `Permissions-Policy: camera=(), microphone=(), geolocation=()`.
- **Jangan menambah `Content-Security-Policy` di PR ini.** Livewire/Alpine memakai skrip inline dan Midtrans Snap serta YouTube butuh sumber eksternal; CSP butuh rancangan terpisah (catat sebagai usulan, jangan dikerjakan).

**Tes:** assert header ada pada `/`, `/login`, halaman kelas, dan endpoint PDF; assert `Referrer-Policy` bukan `no-referrer`. **Uji manual (lampirkan hasilnya):** video YouTube di halaman kelas tetap terputar; popup Midtrans Snap (sandbox) tetap terbuka.

**Selesai bila:** header tampil, uji manual dua poin lulus.

---

## D2 — Sertifikat: enumerasi, PDF, QR (5 jam, ada migrasi)

**Masalah (terbukti di kode):**
- `app/Services/CertificateService.php:230-245`: nomor sertifikat berurutan `LMS-YYYY-NNNNN`.
- `app/Livewire/Certificate/Validate.php` (`searchCertificate`): pencarian menerima `uuid` **atau** `certificate_code`, memuat `user` dan `course`, tanpa pembatasan laju. Siapa pun dapat menebak nomor berurutan dan membaca pemegang sertifikat satu per satu.
- `app/Http/Controllers/CertificatePdfController.php` (`download`): rute publik (`routes/web.php:165-166`), membuat PDF **dengan `Html2Pdf` di setiap permintaan**, menaikkan `memory_limit` 256M dan `max_execution_time` 300 detik, tanpa throttle. Satu pengunjung dapat membuat server sibuk (DoS).
- `resources/views/livewire/certificate/show.blade.php:169`: QR PNG lewat `QrCode::format('png')` (`composer.json:15`) membutuhkan ekstensi `imagick` yang belum tentu aktif di cPanel.

**Keputusan pemilik (dikonfirmasi 12 Des 2026):** pencarian lewat **nomor sertifikat** menampilkan nama tersamarkan, nama kursus, tanggal terbit, dan status valid. Pencarian lewat **UUID/QR** menampilkan data lengkap. Alasan: verifikator BNSP perlu memastikan keaslian dengan nomor, tetapi daftar nama peserta tidak boleh bisa dipanen.

**Aturan penyamaran nama (wajib, bukan contoh bebas):** tiap kata dipisah spasi; huruf pertama dan huruf terakhir tetap, huruf di antaranya diganti `*` satu per huruf. Kata dua huruf menjadi huruf pertama + `*`; kata satu huruf tidak berubah. Gunakan fungsi `mb_*` (nama beraksen tidak boleh rusak) dan jangan menyamarkan gelar yang diakhiri titik secara berbeda (perlakukan sebagai kata biasa). Contoh yang harus lulus sebagai tes:

| Nama asli | Hasil |
|---|---|
| `Andi Wijaya` | `A**i W****a` |
| `Fawwaz Chaidir` | `F****z C*****r` |
| `Siti` | `S**i` |
| `Al` | `A*` |
| `Budi S` | `B**i S` |
| `Ünal Çelik` | `Ü**l Ç***k` |

Letakkan logikanya di satu fungsi bantu (mis. `App\Support\MaskName::make()`) sehingga bisa dipakai ulang dan diuji tersendiri.

**Perubahan:**
1. **Throttle:** `throttle:20,1` pada `certificate.validate`, `certificate.pdf`, `certificate.show`. Di `Validate::search()` pakai `RateLimiter` per IP (mis. 10 pencarian/menit), pesan "Terlalu banyak percobaan. Coba lagi sebentar."
2. **Penyamaran data** saat pencarian lewat `certificate_code` memakai `MaskName::make()` (aturan di atas); jalur UUID tidak berubah.
3. **PDF di-cache:** migrasi aditif `certificates.pdf_path` (nullable string) dan `pdf_generated_at` (nullable timestamp). `download()` menyajikan berkas dari disk privat bila ada dan masih terbaru (`updated_at` ≤ `pdf_generated_at`); bila tidak, membuat satu kali, menyimpannya, dan menyajikannya. Gunakan `Cache::lock('certpdf:'.$uuid, 30)` agar permintaan serentak tidak membuat PDF berkali-kali. Hapus `ini_set('max_execution_time', 300)`. Header `Cache-Control: private, max-age=3600` dan `ETag`; **tanpa** CORS.
4. **QR tanpa `imagick`:** buat QR sebagai SVG (backend SVG milik `bacon/bacon-qr-code`, dependensi `simple-qrcode`) dan sematkan ke PDF sebagai gambar data. Buktikan dengan tes yang benar-benar menghasilkan PDF dan memeriksa bahwa objek gambar QR ada. Bila `Html2Pdf` tidak mendukung SVG inline, konversi QR ke PNG memakai GD (bukan imagick) dan jelaskan di PR. Pemilik akan menjalankan `php -m | grep -i imagick` di produksi; kode **tidak boleh bergantung** pada hasilnya.
5. **Pra-generasi (opsional, bila waktu cukup):** job antrean `GenerateCertificatePdf` yang dipanggil `CertificateService` saat sertifikat terbit, sehingga unduhan pertama sudah siap.

**Tes:** (a) 21 pencarian berturut-turut dari satu IP → yang ke-21 ditolak; (b) pencarian kode menghasilkan nama tersamarkan sesuai tabel contoh (data-provider untuk `MaskName`), pencarian UUID nama lengkap; (c) dua permintaan PDF berturut-turut → `Html2Pdf` dipanggil **satu kali** (bungkus dengan pembuat PDF yang dapat dipalsukan); (d) PDF berawalan `%PDF` dan memuat QR; (e) sertifikat berstatus bukan `published` tetap 404.

**Selesai bila:** tes hijau, migrasi dilatih di salinan database, dan laporan memuat ukuran PDF dan waktu pembuatan (pertama vs berikutnya).

---

## D3 — Kode transaksi lama dan rekonsiliasi `pending` (5 jam, ada migrasi)

**Masalah (terbukti):** `CheckoutService::regenerateSnap` dan `applyPromoCode`/`removePromoCode` mengganti `transactions.code` setiap promo dipasang atau dilepas. `app/Http/Controllers/Api/MidtransWebhookController.php:27-29` mencari `Transaction::where('code', $orderId)` dan mencatat "transaksi tidak ditemukan" bila kode lama datang. Token Snap lama tetap bisa dibayar sampai kedaluwarsa, jadi peserta yang membayar lewat tab atau token lama **membayar tetapi tidak mendapat akses**.

**Perubahan (aditif):**
1. Migrasi tabel `transaction_codes` (`id`, `transaction_id` FK, `code` unique, `created_at`) yang menyimpan **setiap kode yang pernah dipakai** transaksi, termasuk yang aktif. Isi ulang dari `transactions.code` saat migrasi.
2. `regenerateSnap`/`applyPromoCode`/`removePromoCode`: tulis kode baru ke `transaction_codes` di dalam transaksi DB yang sama.
3. Webhook dan `fetchMidtransStatus`: cari lewat `transaction_codes`. Bila `order_id` yang masuk adalah **kode lama**, jangan langsung `paid`: cocokkan `gross_amount` dengan **nominal saat kode itu diterbitkan** (simpan `amount` pada `transaction_codes`), lalu terapkan lewat jalur idempoten yang sudah ada (`applyGatewayStatus`). Nominal tidak cocok → tandai `needs_review`, catat di log dengan kode transaksi, jangan beri akses otomatis (pemilik memutuskan).
4. Bila Midtrans mendukungnya untuk token yang diganti, batalkan order lama (`Transaction::cancel($oldCode)`) sebagai usaha terbaik; kegagalan pembatalan tidak boleh menggagalkan penerapan promo.
5. Jangan mengubah perilaku `webhook` untuk kode aktif (jalur normal tetap).

**Prioritas:** D3 naik ke urutan pertama bila pemilik melaporkan Settlement di dasbor Midtrans yang tidak tercatat `paid` di LMS (peserta sudah bayar tetapi tidak mendapat akses). Konfigurasi pembuatan token sudah terbukti benar (lihat "Status awal"); yang belum diketahui adalah apakah notifikasi pembayaran sampai.

**Tes (wajib gagal sebelum perbaikan):** (a) terapkan promo → kode berganti → webhook `settlement` untuk kode **lama** dengan nominal lama → akses diberikan sekali (idempoten bila webhook diulang); (b) nominal tidak cocok → status `needs_review`, tidak ada akses; (c) kode aktif tetap bekerja; (d) kuota promo (`used_count`, `promo_code_usage`) tidak dipakai dua kali; (e) transaksi gratis (promo 100%) tidak terpengaruh; (f) `transactions:reconcile` tanpa `--execute` tidak mengubah baris mana pun, tidak mencetak email/nama, dan dengan `--execute` hanya menerapkan status yang cocok nominalnya (Midtrans dipalsukan pada tes).

6. **Rekonsiliasi `pending` dengan Midtrans (baca-saja secara bawaan):** `php artisan transactions:reconcile` memeriksa transaksi `pending` berumur ≤ 60 hari ke Midtrans memakai `fetchMidtransStatus()` yang sudah ada (sumber otoritatif), mencetak tabel (kode transaksi, nominal LMS, status Midtrans, nominal Midtrans, selisih) **tanpa data pribadi** dan **tanpa mengubah** apa pun. Opsi `--execute --yes` menerapkan hasil lewat jalur idempoten `applyGatewayStatus` hanya untuk status `settlement`/`capture` yang nominalnya cocok; selain itu hanya dilaporkan. Tujuannya membantu pemilik menjawab apakah 33 transaksi `pending` (Rp 12.268.000) benar-benar belum dibayar, tanpa harus mencocokkan satu per satu di dasbor. Perintah ini dijalankan **pemilik** (dry-run dulu); developer tidak menjalankannya di produksi.

**Selesai bila:** tes di atas hijau, migrasi dilatih, dan PR menjelaskan keadaan `needs_review` untuk pemilik.

---

## D4 — Dashboard siswa ringan (1,5 jam)

**Masalah (terbukti):** `app/Livewire/User/Dashboard.php:23` dan `:33` memakai `Enrollment::with(['course.category', 'course.lessons', 'course.postTest', 'course.grades'])`. `Course::grades()` (`app/Models/Course.php:101`) adalah `hasMany(CourseGrade)` milik **semua siswa**, dan `course.lessons` memuat kolom `content` penuh.

**Perubahan:**
- Batasi nilai ke pengguna saat ini: `'course.grades' => fn ($q) => $q->where('user_id', $user->id)`.
- Muat lesson tanpa `content`: `'course.lessons' => fn ($q) => $q->select('id','course_id','module_id','type','duration','order')` (sesuaikan kolom dengan yang benar-benar dipakai view; verifikasi dengan membaca `resources/views/livewire/user/dashboard.blade.php`).
- Jangan mengubah tampilan atau angka progres.

**Tes:** buat 3 siswa di satu kursus; dashboard siswa A tidak memuat `CourseGrade` milik B dan C (periksa `$enrollment->course->grades->pluck('user_id')`); jumlah kueri (`DB::enableQueryLog`) tidak bertambah seiring jumlah siswa; kolom `content` tidak dipilih.

---

## D7 — `GET /api/v1/auth`: ukur, lalu matikan (1,5 jam + tunggu)

**Masalah (terbukti):** `routes/api.php:18` masih mengaktifkan `Route::get('/auth', …)` (ditandai DEPRECATED, kata sandi di URL); `:19` sudah ada versi `POST`. Kata sandi di URL tercatat di log akses server.

**Hasil ukur awal (pemilik, 12 Des 2026):** pada log akses LMS bulan Desember (HTTP dan HTTPS) tidak ditemukan permintaan ke `/api/v1/auth`, dan tidak ada permintaan dengan `password=` di URL. Rentang log terverifikasi: HTTPS 30 Nov–12 Des (20.670 baris) dan HTTP 1–12 Des (941 baris), jadi hanya **12 hari**, bukan 30; pemakaian yang jarang (mis. bulanan) belum bisa disingkirkan. Dampaknya: risiko memutus web utama tampak rendah, tetapi tahap ukur (langkah 1) tetap dikerjakan sebelum rute `GET` dihapus.

**Langkah:**
1. Di `Api/AuthController::login`, bila metode `GET`, catat satu baris log `warning` (`api.auth.get_used`, IP, `user_agent`, **tanpa email/kata sandi**) dan tambahkan header `Deprecation: true`.
2. Tambah flag `API_AUTH_ALLOW_GET` (default `true` di PR ini). Saat `false`, `GET` mengembalikan 405 dengan pesan "Gunakan POST".
3. Tulis di PR: **pemilik** memeriksa cPanel → Raw Access Logs untuk `/api/v1/auth` dan `?password=` selama 30 hari terakhir dan berkoordinasi dengan web utama. Bila ada pemakaian `GET`, ganti pemanggil ke `POST` terlebih dahulu. Bila ada `password=` di log, **ganti kata sandi admin** yang terlibat.
4. Setelah 7 hari tanpa `api.auth.get_used`, PR lanjutan menghapus rute `GET` dan flag.

**Tes:** `GET` dengan flag `true` → 200 dan baris log tanpa data rahasia; `GET` dengan flag `false` → 405; `POST` tidak berubah; throttle `5,1` tetap.

---

## D8 — CI GitHub Actions (2 jam)

Saat ini tidak ada `.github/workflows`, sementara `phpunit.xml` memakai MySQL (`lms_test`, user `lms`/`lms`).

- Workflow `tests.yml` pada `pull_request` dan `push` ke `main`: PHP 8.2 (matriks 8.3 opsional), layanan `mysql:8` dengan database `lms_test`, `composer install --no-interaction`, `php artisan test --parallel` bila stabil (jika tidak, tanpa paralel).
- Job terpisah `build-check` (tidak menggagalkan, hanya peringatan): `npm ci && npm run build`, lalu bandingkan `public/build` dengan yang di-commit; bila berbeda, beri anotasi "bundel tidak sinkron" (kita meng-commit `public/build` karena hosting tanpa Node).
- Cache Composer; waktu total ≤ 10 menit.
- Sertakan lencana status di README (D9).

**Selesai bila:** PR menampilkan centang hijau dan satu PR sengaja merah membuktikan CI benar-benar menolak (jangan di-merge).

---

## D9 — README nyata, SOP rilis, pembangun paket (3 jam)

1. **README.md** (ganti README bawaan Laravel): isi sistem, stack (Laravel 11.47, Livewire 3, Spatie Permission, Midtrans, html2pdf), cara menjalankan lokal, cara menjalankan tes, tabel kunci `.env` (nama dan fungsi saja, **tanpa nilai**), struktur `docs/`, tautan ke `CATATAN-DEPLOY-LMS-20261210.md`, `docs/ops/CRON-CPANEL.md`, SOP rilis, dan kebijakan keamanan (jangan commit `.env`, rotasi kunci).
2. **`docs/SOP-RILIS-CPANEL.md`**: urutan baku (cek → backup kode + DB → pasang kode tanpa migrasi → uji → migrasi → `.htaccess` → `.env` → `version.txt`), dan pelajaran 10 Des: `vendor/autoload.php` ikut paket, `umask 022`, jalankan skrip dari berkas bukan tempel fungsi, edit salinan `.env` dan validasi sintaks sebelum menimpa, rollback otomatis.
3. **`scripts/build-release.sh`**: membangun paket dari `git archive <commit>` + `composer install --no-dev --optimize-autoloader --no-scripts` dan menghasilkan empat zip yang sama strukturnya dengan rilis 10 Des (`1-app-kode`, `2-vendor-baru` **dengan** `vendor/autoload.php`, `3-public-aset`, `4-htaccess-baru.txt`), `version.txt`, dan `SHA256SUMS`. Jangan menaruh keluaran di repo (tambahkan ke `.gitignore`).
4. Perbarui `docs/deploy/deploy-lms-b87a8ee.sh` menjadi `deploy-lms.sh` generik (versi dan nama zip dari argumen) dengan perilaku yang sama (gate, rollback otomatis, `umask 022`, normalisasi izin).

**Tes/bukti:** jalankan `build-release.sh` pada `main` dan lampirkan `SHA256SUMS`; uji `deploy-lms.sh` terhadap folder tiruan (pola yang dipakai pada 10 Des) untuk jalur sukses dan jalur gagal.

---

## D10 — Kerapian kecil (30 menit)

- `.env.example`: `LOG_STACK=daily`, `LOG_DAILY_DAYS=14` (L4: log `single` tumbuh tanpa batas). Beri catatan di PR bahwa pemilik mengubah `.env` produksi sendiri.
- Daftarkan sebagai catatan di PR (tanpa mengerjakan): L1 batas unggah video, L5 SRI untuk skrip CDN admin.

---

## D11 — Pemeriksa konfigurasi Midtrans (1 jam)

**Fakta produksi (pemilik, 12 Des 2026) dan KOREKSI:** dugaan awal bahwa mode Midtrans salah (sandbox) dan client key kosong ternyata **keliru**. Penyebabnya pemeriksaan `grep` yang tidak menangani spasi: `.env` produksi menulis `MIDTRANS_CLIENT_KEY =...` dan `MIDTRANS_IS_PRODUCTION =...` (spasi sebelum `=`, baris 69–70). `vlucas/phpdotenv` v5.6.3 membaca format itu dengan benar (diuji), jadi aplikasi membacanya. Bukti bahwa konfigurasi pembuatan token benar: **33 dari 33** transaksi `pending` memiliki `snap_token` (Mei–Des), dan `laravel.log` (mulai 31 Jan 2026, 27.683 baris) tidak memuat galat "Midtrans Token Error"/"Snap token ... failed". Kunci server berawalan `Mid-server-` (Production). Sisa pertanyaan yang **belum terjawab**: mengapa tidak ada pembayaran nyata yang lunas (22 `paid` semuanya Rp 0; 33 `pending` Rp 12.268.000): keranjang ditinggalkan, atau pembayaran terjadi di Midtrans tetapi notifikasi tidak sampai ke LMS. Itu ditentukan lewat dasbor Midtrans (jumlah Settlement, Payment Notification URL), bukan lewat kode. Pelajaran: pemeriksa konfigurasi harus membaca nilai lewat `config()` (bukan `grep` pada `.env`), dan `.env.example` sebaiknya konsisten tanpa spasi di sekitar `=`.

**Perubahan:**
1. `php artisan midtrans:check` (baca-saja, tidak memanggil gateway; membaca lewat `config()`, bukan `grep` pada `.env`): melaporkan `terisi/kosong` untuk server key dan client key (**tanpa menampilkan nilainya**), nilai `is_production`, dan inkonsistensi: server key berawalan `SB-` tetapi `is_production=true`, atau sebaliknya; client key kosong; `APP_URL` bukan `https`. Kode keluar ≠ 0 bila ada galat.
2. Peringatan di panel admin (banner) bila pemeriksa mendeteksi galat konfigurasi, supaya tidak terulang diam-diam.
3. `CheckoutService`: bila konfigurasi Midtrans tidak valid, **tolak membuat transaksi** dengan pesan jelas ke pembeli ("Pembayaran sedang tidak tersedia, hubungi admin") dan catat log `error` berisi kata kunci tetap `midtrans.config_invalid`; jangan membiarkan transaksi `pending` menumpuk tanpa token.
4. `.env.example`: dokumentasikan ketiga kunci Midtrans beserta komentar cara memilih mode, dan **jangan** menaruh nilai kunci.

**Tes:** server key `SB-...` dengan `is_production=true` terdeteksi; client key kosong terdeteksi; konfigurasi benar lolos; pemeriksa tidak pernah mencetak nilai kunci (assert pada output); checkout ditolak (tanpa baris `transactions` baru) saat konfigurasi tidak valid.

## D12 — Opsional: kampanye email terkendali (4 jam, hanya setelah persetujuan pemilik)

**Latar:** 484 email sertifikat lama (>60 hari) sengaja dibuang dari antrean karena terlambat berbulan-bulan, padahal penerimanya adalah lulusan yang berhak tahu sertifikatnya ada dan calon pembeli kursus berikutnya. Ada juga 33 transaksi `pending` (Rp 12.268.000). Keduanya adalah peluang konversi, tetapi **bukan** untuk dikirim lewat antrean otomatis.

**Jangan dikerjakan sebelum:** (1) D2 live (tombol "Download Sertifikat" menuju PDF yang dibuat ulang tiap klik), (2) D5 live (teks Indonesia), (3) pemilik menyetujui teks email, sasaran, dan batas kirim hosting, (4) untuk keranjang tertinggal, `transactions:reconcile` (D3) membuktikan penerimanya benar-benar belum membayar.

**Perubahan:**
1. `php artisan campaign:late-certificates` dan `php artisan campaign:abandoned-checkout`, keduanya **`--dry-run` secara bawaan** (mencetak jumlah penerima dan 5 contoh ID tanpa email/nama). Mengirim hanya dengan `--execute --yes`.
2. Pengiriman lewat antrean yang sama dengan laju ≤ `--max-jobs` crontab; tiap penerima maksimal **satu kali per kampanye** (tabel atau kolom penanda aditif; jangan mengirim ulang saat perintah dijalankan dua kali).
3. Email memuat tautan berhenti berlangganan dan nama pengirim yang jelas; salin `docs/` bila ada panduan merek.
4. Hormati batas kirim per jam hosting (parameter `--per-hour`).

**Tes:** dry-run tidak mengirim; eksekusi dua kali tidak mengirim ganda; penerima yang sudah `paid` tidak dikirimi pengingat pembayaran; tidak ada data pribadi di keluaran perintah.

## Urutan deploy yang disarankan (dilakukan pemilik, bukan developer)

1. PR-1 (D1) dan PR-2 (D5, D6): tanpa migrasi. Setelah deploy jalankan `queue:summary`, jalankan `notifications:send-reminders --dry-run`, **baru** pasang cron `schedule:run` LMS bila angka hari pertama wajar.
2. PR-3 (D3): backup database baru, `migrate --pretend`, `migrate --force`; jalankan `transactions:reconcile` (dry-run) dan putuskan hasilnya.
3. PR-4 (D2): migrasi dilatih; setelah live, baru pertimbangkan D12.
4. PR-5 (D4) dan PR-7 (D8–D11) kapan saja.
5. PR-6 (D7): flag tetap `true` selama masa ukur, lalu diubah ke `false` setelah 7 hari bersih.

## Keputusan pemilik dan hal yang masih terbuka (12 Des 2026)

| Item | Status |
|---|---|
| D2 nama tersamarkan (`Andi Wijaya` → `A**i W****a`) | **Disetujui** |
| D3 `needs_review` untuk kode lama dengan nominal berbeda | **Disetujui** |
| D1 backlog email (kirim 92, buang 1.520) | **Disetujui dan sudah dijalankan pemilik** |
| D7 pemakaian `GET /api/v1/auth` | Tidak ditemukan 12 hari terakhir; tahap ukur tetap dikerjakan |
| Pembayaran Midtrans: ada Settlement yang tidak tercatat? Payment Notification URL benar? | **Menunggu pemeriksaan dasbor oleh pemilik** (menentukan prioritas D3) |
| Batas kirim email per jam hosting | **Belum diketahui** (menentukan laju dan D12) |
| Teks, sasaran, dan waktu kampanye D12 | **Belum diputuskan** |
| Kapan `schedule:run` LMS dipasang | Pemilik, setelah D1 langkah 2 |
| L-6 (`lms:reset-legacy-enroll-passwords`) dan webhook web utama | Tetap mati; keputusan pemilik |

## Laporan yang diminta setelah selesai

Satu dokumen `docs/paket-d/LAPORAN.md` berisi: tabel D1–D11 (D12 bila dikerjakan) (selesai/sebagian/tidak, tautan PR), jumlah tes sebelum dan sesudah, hasil latihan migrasi (D2, D3), hasil uji manual D6 (YouTube dan Midtrans sandbox), jumlah penerima pengingat hari pertama (D1), daftar string Inggris yang diganti (D5), dan **hal yang tidak sempat diverifikasi**, ditulis apa adanya.
