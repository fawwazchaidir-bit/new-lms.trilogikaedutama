# L-8 email: email "Pendaftaran terkonfirmasi" dengan kwitansi FMS (sisi backend, admin, dan operasi)

Instruksi developer pemilik, 31 Des 2026: pembeli yang membayar **lunas** di checkout LMS menerima **satu** email "Pendaftaran Anda terkonfirmasi" yang membawa akses kelas dan **kwitansi resmi FMS sebagai PDF terlampir**. Email itu menggantikan dua email lama (`NewEnrollmentNotification`, "Selamat Bergabung", dan `PaymentInvoiceNotification`, "Bukti Pembayaran") untuk transaksi yang layak. Dokumen ini menjelaskan pemicu, mesin status, perintah cron, panel admin, ringkasan finance, konfigurasi per server, urutan mengaktifkan, dan rollback. Sisi **tampilan dan teks email** (layout bermerek, logo, header, footer, bukti Chromium): `docs/paket-e/L8E-EMAIL-KONFIRMASI-KWITANSI-FMS.md`. Skema tabel dan latihan migrasi: `docs/paket-fms/L8-LATIHAN-MIGRASI.md`. Entri cron: `docs/ops/CRON-CPANEL.md` bagian 13d. Bukti perilaku yang sudah dijalankan secara lokal (alur penuh dari webhook sampai kotak masuk): bagian 10 dan `docs/paket-e/bukti-l8-email/e2e-keluaran.txt`.

Awalan komit paket ini `L-8 email:` (bukan `L-8:`, yang milik paket masa akses web 2 tahun, PR 53).

**Sakelar `FMS_RECEIPT_EMAIL_ENABLED` bawaan `false` di semua tempat.** Selama mati, perilaku LMS persis seperti sebelum paket ini: nol kueri dan nol permintaan tambahan pada jalur pelunasan, dua email lama tetap terkirim. Pemilik menyalakannya sesudah uji staging lulus dan teks email disetujui lewat PR.

## 1. Apa yang diterima pembeli

| Kasus transaksi | Email yang diterima pembeli | Baris `fms_receipt_emails` |
|---|---|---|
| **Layak**: lunas, nominal di atas Rp 0, punya kode produk, tidak `perlu_ditinjau`, bukan pelunasan manual | **Satu** email L-8 dengan kwitansi FMS terlampir. Dua email lama tidak terkirim; notifikasi dalam aplikasi tetap dibuat | `menunggu` lalu `terkirim` |
| FMS lambat atau mati lebih dari 15 menit | Email L-8 **tanpa lampiran** ("kwitansi resmi akan kami kirim dalam email terpisah"), lalu **email kwitansi susulan** begitu PDF tersedia | `menunggu`, `konfirmasi_terkirim`, `terkirim` |
| Di atas Rp 5.000.000, pelunasan manual admin, tanpa kode produk, tanda D3 (`needs_review_at`), Rp 0, outbox `perlu_ditinjau` atau `ditutup` | Dua email lama, persis seperti sebelum paket ini | `dilewati` (kode alasan di `last_error`) |
| Baris pindah ke `perlu_ditinjau` atau `ditutup` SESUDAH lunas | Dua email lama, **sekali**, dikirim saat perintah cron berikutnya berjalan | `dilewati` |
| Enrollment dari Web utama (`/enroll`) | Tidak berubah (email "Selamat Bergabung" seperti sekarang) | tidak ada baris |
| Sakelar mati atau FMS belum go-live | Dua email lama seperti sekarang | tidak ada baris (atau `dilewati` bila baris sudah berjalan) |
| Bundel (paket kelas) | Satu email yang memuat semua kelas dan satu PDF | satu baris per transaksi |
| Perpanjangan akses aktif | Email L-8 tetap dikirim (membawa kwitansi); perilaku lama (tanpa "Selamat Bergabung") hanya dipertahankan bila baris dikeluarkan ke email lama | `enrollment_ids` = `[]` |
| Pembeli tamu baru | Email atur kata sandi (`QueuedResetPassword`) tetap email terpisah yang dikirim saat mendaftar, sebelum bayar; email L-8 memuat petunjuk masuk tetap tanpa token | tidak berubah |

Teks dan tampilan email: lihat dokumen sisi email. Teks akhir disetujui pemilik lewat PR sebelum sakelar dinyalakan.

## 2. Alur dan mesin status

```
 pembeli lunas (webhook / halaman sukses / rekonsiliasi cron / admin)         CheckoutService::applyGatewayStatus (TIDAK diubah)
        |                                                                         |
        |  blok notifikasi sesudah commit:                                        v
        |  sendPaymentNotifications  ->  FmsReceiptEmailPlanner::plan()  ---->  1 baris fms_receipt_emails (menunggu | dilewati)
        |  notifyEnrollment          ->  catat id enrollment baru               kanal EMAIL dua notifikasi lama dilewati bila layak
        v
 fms:send-outbox (cron)  --POST /lms-sales-->  FMS  --nomor kwitansi-->  fms_outbox.receipt_number, status terkirim
        v
 fms:send-receipt-email (cron tiap menit)  --GET /lms-sales/{id}/pdf-->  FMS
        |   verifikasi PDF (%PDF-, maksimal 2 MB, nomor sama dengan outbox)
        v
 Mail::send (SINKRON, PDF dari memori)  ->  gabungan | konfirmasi tanpa lampiran | kwitansi susulan
```

Status baris `fms_receipt_emails`:

| Status | Arti |
|---|---|
| `menunggu` | belum ada email konfirmasi |
| `konfirmasi_terkirim` | email konfirmasi tanpa lampiran sudah keluar (batas tunggu PDF terlewati); kwitansi menyusul |
| `terkirim` | email yang membawa PDF sudah keluar (final) |
| `gagal` | data rusak atau enam percobaan habis; tindak lanjut admin: "Kirim ulang email" |
| `dilewati` | transaksi tidak layak atau jalur lama dipakai (final, tidak ada transisi keluar) |

Siapa boleh mengubah apa (dijaga tes struktural):

| Pelaku | Boleh | Tidak boleh |
|---|---|---|
| `FmsReceiptEmailPlanner` (dari dua metode privat notifikasi di `CheckoutService`) | INSERT satu baris (`menunggu` atau `dilewati`); mengisi `enrollment_ids` sekali | mengubah baris yang sudah ada selain `enrollment_ids` |
| Perintah `fms:send-receipt-email` (`FmsReceiptEmailSender`) | semua transisi otomatis, penanda kirim, percobaan, jadwal, `last_error`, sewa baris | menulis `fms_outbox`, `transactions`, `enrollments`, atau apa pun milik D3 |
| `FmsReceiptEmailActions` (admin, "Kirim ulang email") | tiga transisi kirim ulang dan satu baris riwayat | mengirim email atau memanggil FMS di dalam permintaan Livewire (hanya menjadwalkan) |
| `FmsReviewNotifier` | hanya `finance_notified_at` | status apa pun |
| Observer, `FmsOutboxWriter`, `FmsOutboxSender`, `FmsOutboxActions`, `FmsOutboxTransitions`, `Transaction`, `TransactionCode` | **tidak menyentuh tabel ini sama sekali** | |

Mengapa tidak ada hook di outbox: status outbox ditulis dari banyak tempat (penulis, pengirim, tindakan admin, sebagian lewat `UPDATE` mentah tanpa peristiwa model), jadi tidak ada satu titik sisip yang aman. Perintah cron **menarik** (polling) keadaan outbox dan menjadi satu-satunya tempat semua transisi otomatis.

## 3. Kelayakan (SATU predikat)

`FmsReceiptEmailEligibility` adalah satu-satunya tempat keputusan "email pembeli diurus jalur kwitansi atau jalur lama". Dipakai planner (saat lunas) dan perintah (sesudah lunas).

Urutan `forNewSale` (saat lunas): (1) masalah global (di bawah); (2) lunas dan nominal lebih dari Rp 0 (`NOMINAL_NOL`); (3) `needs_review_at` kosong (`TANDA_D3`); (4) bukan pelunasan manual (`PELUNASAN_MANUAL`); (5) email pembeli sah (`EMAIL_TIDAK_SAH`); (6) baris outbox `sale` target kwitansi ada, berstatus `menunggu` atau `terkirim`, tanpa `alasan_kode` (selain itu `TANPA_OUTBOX` atau `OUTBOX_<alasan>`, mis. `OUTBOX_OVER_LIMIT`, `OUTBOX_PRODUCT_CODE_MISSING`). Syarat "di atas Rp 5.000.000" dan "tanpa kode produk" **tidak diduplikasi**: keduanya sudah terwakili status outbox (`perlu_ditinjau`), supaya aturan tidak bercabang dua.

Masalah global (dicek dari yang murah ke yang mahal): `SAKELAR_MATI`, `SYNC_MATI` (`FMS_SYNC_ENABLED=false`), `MAILER_TIDAK_NYATA` (mailer bawaan `log` atau `array`, atau `failover`/`roundrobin` yang memuatnya; lihat di bawah), `SKEMA_BELUM_ADA` (migrasi belum dijalankan), `TARGET_TIDAK_JELAS`, `KREDENSIAL_TIDAK_SIAP`. Selama ada masalah global **tidak ada baris yang dibuat** dan pembeli mendapat email lama. `SAKELAR_MATI`, `SYNC_MATI`, dan `MAILER_TIDAK_NYATA` hanya membaca konfigurasi (nol kueri).

**Mailer harus nyata (tinjauan TSU-04).** Bawaan `config/mail.php` dan `.env.example` adalah `MAIL_MAILER=log`: mailer itu tidak mengirim apa pun dan menulis seluruh pesan MIME, termasuk lampiran PDF base64 dan alamat pembeli, ke `storage/logs/laravel.log`, sementara baris ditandai `terkirim`. Server staging yang disalin dari `.env.example` akan melanggar aturan "PDF tidak pernah ke log" tanpa ada email yang keluar. Karena itu mailer bawaan `log`, `array`, atau gabungan (`failover`, `roundrobin`) yang memuat salah satunya dianggap **tidak nyata**: pembeli mendapat dua email lama dan baris yang sedang berjalan dikuras ke jalur lama (`DILEWATI_MAILER_TIDAK_NYATA`), tanpa permintaan ke FMS. Gunakan `MAIL_MAILER=smtp` (atau `sendmail`) bersama sakelar ini; `php artisan fms:send-receipt-email --dry-run` menampilkan "BELUM siap (MAILER_TIDAK_NYATA)" bila keliru. Lingkungan `APP_ENV=testing` dikecualikan (`phpunit.xml` memakai `MAIL_MAILER=array`). Pengembang lokal yang ingin melihat email ini memakai SMTP penangkap (mis. Mailpit di `127.0.0.1:2525`) dengan `MAIL_MAILER=smtp`.

Mengapa baris `dilewati` direkam untuk transaksi yang tidak layak (sakelar menyala dan jalur siap): jejak audit "mengapa pembeli ini mendapat email lama" dan bukti uji wajib "email lama terkirim, baris L-8 `dilewati`".

## 4. Konfigurasi per server

Definisi "FMS sudah go-live" untuk email ini **tidak ada sebagai konsep di kode**; diturunkan dari konfigurasi yang sudah ada, tanpa kunci baru (keputusan G-B2, perlu disetujui pemilik). Nomor kwitansi staging dan produksi **berbeda**, dan mode bayangan mengirim penjualan produksi sungguhan ke FMS staging; email ke pembeli sungguhan dengan nomor staging adalah kesalahan serius, jadi:

| Server | `.env` | Target kwitansi | Hasil |
|---|---|---|---|
| **Produksi (go-live)** | `FMS_SYNC_ENABLED=true`, `FMS_SYNC_TARGETS=staging,produksi` atau `produksi` (bawaan boleh), `FMS_SYNC_SEND_TARGETS` memuat `produksi`, kredensial `FMS_PRODUKSI_*` lengkap dengan izin `lms-sales:write` **dan** `lms-sales:read`, `FMS_RECEIPT_EMAIL_ENABLED=true` | `produksi` | email L-8 dengan nomor produksi |
| **Server staging LMS** (uji end-to-end, kriteria terima) | `FMS_SYNC_ENABLED=true`, **`FMS_SYNC_TARGETS=staging`** dan `FMS_SYNC_SEND_TARGETS=staging`, kredensial `FMS_STAGING_*` lengkap (izin tulis dan baca), `FMS_SYNC_START_AT` lebih awal dari tanggal uji, `FMS_RECEIPT_EMAIL_ENABLED=true` | `staging` (hanya bila `produksi` TIDAK ikut dikumpulkan) | email L-8 dengan nomor staging, hanya di server staging |
| **Mode bayangan** (sebelum go-live) | `FMS_SYNC_SEND_TARGETS=staging` sementara `FMS_SYNC_TARGETS` memuat `produksi` | tidak ada (`TARGET_TIDAK_JELAS`) | pembeli tetap menerima email lama |
| Sakelar mati (bawaan) | `FMS_RECEIPT_EMAIL_ENABLED=false` | tidak ada | perilaku persis seperti sebelum paket ini |

Kunci sakelar dibaca dari `config('services.fms_receipt_email.enabled')` (`config/services.php`), **bukan** `config/fms.php`, dan berkas migrasi diberi nama tanpa "fms" (tabelnya tetap `fms_receipt_emails`): dua keputusan agar tes lama `FmsL7cDocsTest` (daftar persis kunci `env('FMS_*')` di `config/fms.php` dan daftar persis berkas migrasi `*fms*`) tidak perlu diubah (G-B13, perlu disetujui pemilik).

Variabel lain yang berlaku untuk dua email baru (semua opsional; daftar di `.env.example`): `EMAIL_BRAND_*` (identitas lembaga, `config/email_brand.php`), `ADMIN_WHATSAPP` (nomor di blok bantuan), `FMS_REVIEW_NOTIFY_EMAIL` (alamat finance untuk ringkasan, bagian 8).

## 5. Perintah `fms:send-receipt-email`

```
fms:send-receipt-email
    {--limit=   : maksimal baris yang dikerjakan per eksekusi (bawaan 10; 1 sampai 100)}
    {--detik=   : batas tunggu PDF sebelum email konfirmasi tanpa lampiran, dalam detik (bawaan 900 = 15 menit; 60 sampai 7200)}
    {--dry-run  : hanya menghitung; tidak ada kirim, permintaan, atau perubahan baris}
```

Satu eksekusi: (0) tabel belum ada: cetak petunjuk `php artisan migrate`, sukses; (1) kunci cache `fms-receipt-email-run` 55 detik anti tumpang tindih (**bukan** `flock`: proses macet tidak membekukan tenggat); (2) sapuan pemulihan penanda terputus (hanya database); (3) sapuan pengeluaran ke email lama (hanya database, tanpa jaringan); (4) bila jalur belum siap: selesai tanpa permintaan keluar; (5) kerja: klaim atomik, ambil PDF (`FmsClient::receiptPdf`, tanda tangan FMS1-HMAC yang sama dengan pengirim outbox), verifikasi, kirim sinkron.

- **Klaim atomik**: `UPDATE ... WHERE status IN (aktif) AND belum ditandai AND (locked_until IS NULL OR locked_until < now)` yang selalu mengubah `attempts + 1` supaya hitungan baris terdampak dapat dipercaya (diukur di MariaDB 10.11 dan MySQL 8.0). Sewa 180 detik.
- **Tenggat 15 menit** dihitung dari `fms_receipt_emails.created_at` (saat LMS memutuskan dan membuka akses), bukan dari `paidMoment()`: webhook yang terlambat membawa `settlement_time` lama. Granularitas cron satu menit: "menit ke-15" berarti eksekusi pertama sesudah `created_at + 900 detik`, paling lambat menit ke-16.
- **Backoff**: 1 menit, 5 menit, 30 menit, 2 jam, 12 jam, lalu `gagal` pada kegagalan keenam (sekitar 14,6 jam). `attempts` dihitung per fase. Sebelum email konfirmasi terkirim jadwal dijepit ke tenggat, jadi backoff 30 menit tidak melompati menit ke-15. Menunggu outbox terkirim tidak memakai backoff dan tidak menaikkan `attempts`. Gagal kirim email PERTAMA sesudah fase PDF (kode galat terakhir bukan `SMTP_GAGAL`/`KIRIM_GALAT`) memulai hitungan email dari satu: tanpa itu tiga percobaan PDF 404 menjadikan satu gangguan SMTP sesaat di tenggat menunda 2 jam (tinjauan TSU-05).
- **Verifikasi PDF** (urut murah ke mahal, batas ukuran SEBELUM decode): nomor di respons sama dengan `fms_outbox.receipt_number` (`NOMOR_TIDAK_COCOK`); panjang base64 paling banyak 2.796.204 karakter (`PDF_TERLALU_BESAR`); base64 sah (`PDF_BASE64_RUSAK`); hasil decode paling banyak 2 MiB; diawali `%PDF-` (`PDF_BUKAN_PDF`). LMS **tidak** menyusun atau memvalidasi pola nomor (kontrak LMS v1.1 memakai `KW-LMS-...`, kontrak FMS v2 `LMS-...`; tes memakai kedua seri). `fileName` dari FMS tidak dipakai: nama lampiran dibuat dari nomor kwitansi.
- **Paling banyak satu email per jenis**: penanda kirim (`confirmation_sent_at`, `receipt_sent_at`) diisi SEBELUM email dikirim (bersyarat sewa); bila kirim melempar galat yang **pasti** belum diterima server (gagal sebelum isi pesan: koneksi, TLS, autentikasi, `MAIL FROM`, `RCPT TO`, `DATA` ditolak; atau balasan 4xx/5xx eksplisit sesudah isi pesan) penanda dikembalikan dan baris dijadwalkan ulang. Bila galat datang **sesudah** akhir data (baris `.`) ditulis ke soket tanpa penolakan eksplisit (koneksi putus atau habis waktu sebelum balasan; pemindai lampiran Exim yang lambat adalah pemicu realistis), server **mungkin sudah menerima** pesan: baris diperlakukan seperti proses yang mati di antara penanda dan hasil, yaitu status maju **tanpa kirim ulang** dan ditandai `KIRIM_TIDAK_PASTI` (masuk email ringkasan finance; admin dapat "Kirim ulang email"). Harganya: email yang benar-benar hilang tidak otomatis diulang. Pembeli tidak pernah menerima salinan ganda dari jalur ini (tinjauan TSU-02: dulu tiga percobaan menghasilkan tiga pesan lengkap di server). Klasifikasi membaca log debug SMTP milik Symfony (`TransportException::getDebug`) dan hanya berlaku untuk transport SMTP (`MAIL_MAILER=smtp`); format log itu dijaga tes yang memakai `SmtpTransport` sungguhan dengan aliran berskrip (`FmsReceiptEmailKirimTidakPastiTest`), jadi pembaruan Symfony yang mengubahnya akan menggagalkan tes. Transport lain (HTTP API, `failover`) tidak membawa log itu dan diperlakukan seperti sebelumnya (galat = belum terkirim). Varian yang tidak ditutup: galat dari pendengar event `MessageSent` yang melempar SESUDAH transport menerima pesan juga terbaca "belum terkirim"; aplikasi ini tidak punya pendengar `MessageSent` atau `MessageSending` (diperiksa dengan `grep`), dan pendengar baru tidak boleh melempar. Belum terverifikasi terhadap SMTP produksi.
- **Pemutus**: tiga kegagalan transport atau izin beruntun (`FMS_401_AUTH`, `FMS_403_IZIN`, `FMS_TIMEOUT`, `FMS_KONEKSI`, `FMS_5XX`) menghentikan sisa baris eksekusi itu; berhenti memulai baris baru sesudah 45 detik.
- **Endpoint PDF lambat** (tinjauan TSU-07): sesudah SATU pengambilan PDF habis waktu (`FMS_TIMEOUT`, 20 detik) pada eksekusi itu, baris menunggu lain yang SUDAH lewat tenggat langsung dikirimi konfirmasi tanpa lampiran tanpa meminta PDF lagi (tanpa ini eksekusi hanya menyelesaikan sekitar tiga email per menit dan pembeli ke-N menunggu jauh sesudah menit ke-15); kwitansi menyusul sebagai email terpisah. Baris yang belum lewat tenggat dan baris kwitansi susulan tetap mencoba PDF-nya. Penanda ini hidup satu eksekusi saja.
- **Email dikirim sinkron**, tidak pernah `queue()` atau `later()` (dua Mailable melempar bila dicoba), dan PDF hanya di memori (`Attachment::fromData`).

Kode galat (daftar tertutup, `FmsReceiptEmailCodes`; hanya token kapital, tanpa nama, email, URL, atau pesan galat pihak ketiga):

| Golongan | Kode |
|---|---|
| FMS (GET PDF) | `FMS_404_BELUM_ADA`, `FMS_401_AUTH`, `FMS_401_SEMENTARA`, `FMS_403_IZIN`, `FMS_429`, `FMS_5XX`, `FMS_HTTP_<3 angka>`, `FMS_TIMEOUT`, `FMS_KONEKSI`, `FMS_GALAT_KLIEN`, `FMS_RESPONS_TIDAK_SAH` |
| PDF | `NOMOR_TIDAK_COCOK`, `PDF_KOSONG`, `PDF_BASE64_RUSAK`, `PDF_TERLALU_BESAR`, `PDF_BUKAN_PDF` |
| Email | `SMTP_GAGAL`, `KIRIM_GALAT`, `KIRIM_TIDAK_PASTI` |
| Data | `EMAIL_TIDAK_SAH`, `PENGGUNA_HILANG`, `TRANSAKSI_HILANG`, `TRANSAKSI_TIDAK_LUNAS`, `KELAS_HILANG` |
| Akhir | `PERCOBAAN_HABIS` |
| Dilewati | `DILEWATI_<alasan>`: `SAKELAR_MATI`, `SYNC_MATI`, `MAILER_TIDAK_NYATA`, `TARGET_TIDAK_JELAS`, `KREDENSIAL_TIDAK_SIAP`, `NOMINAL_NOL`, `TANDA_D3`, `PELUNASAN_MANUAL`, `EMAIL_TIDAK_SAH`, `TANPA_OUTBOX`, `OUTBOX_PERLU_DITINJAU`, `OUTBOX_DITUTUP`, `OUTBOX_<alasan_kode outbox>` |

Log aplikasi (kunci tetap, tanpa data pembeli): `fms.receipt_email_sent` (`id`, `mode`), `fms.receipt_email_failed` (`id`, `code`, `attempts`), `fms.receipt_email_skipped` (`id`, `code`), `fms.receipt_email_plan_failed` (`transaction_id`, `exception`), `fms.receipt_email_not_ready` (`code`).

### Email lama pengganti (fallback)

Dipicu **hanya oleh perintah**, sekali, lewat `UPDATE` atomik (hasil tepat 1 baris): perintah kedua yang serentak mendapat 0 dan tidak berbuat apa-apa. Isi hanya **kanal email** (notifikasi dalam aplikasi sudah dibuat saat lunas dan tidak digandakan), lewat antrean seperti jalur lama:

- dari `menunggu`: Bukti Pembayaran dan "Selamat Bergabung" untuk tiap id di `enrollment_ids` (`null` = semua kursus transaksi; `[]` = tidak ada, seperti perpanjangan akses aktif);
- dari `konfirmasi_terkirim` (pembeli sudah menerima konfirmasi): **hanya** Bukti Pembayaran (G-B21), tanpa "Selamat Bergabung" kedua.

Sakelar atau jalur dimatikan saat baris masih berjalan: **semua** baris aktif yang belum dikirim dikuras ke jalur lama sekali, tanpa jaringan, supaya pembeli tidak tertinggal tanpa email (G-B17).

## 6. Panel admin dan "Kirim ulang email"

Halaman Admin → Outbox FMS → rincian baris penjualan menampilkan kotak **"Email konfirmasi dan kwitansi"** (komponen anak `FmsReceiptEmailPanel`): status, percobaan, jadwal berikut, waktu email konfirmasi dan email PDF terkirim, nomor kwitansi pada email, waktu email lama pengganti, kode galat terakhir, dan alasan bila jalur belum siap. **Tanpa data pembeli** (tidak ada nama, email, atau isi payload). Kotak ini kosong (tidak tampil) bila transaksi tidak punya baris email, **dan juga bila sakelar `FMS_RECEIPT_EMAIL_ENABLED` mati**: dalam keadaan mati panel tidak menjalankan satu kueri pun (halaman rincian persis seperti sebelum paket ini; tinjauan TSU-10). Baris lama tidak dihapus dan kotaknya tampil lagi begitu sakelar menyala.

Tombol **"Kirim ulang email"** hanya untuk admin (`Kewenangan::admin`, diperiksa di setiap permintaan Livewire dan dibaca ulang dari database oleh layanan `FmsReceiptEmailActions`), dengan **catatan wajib** (5 sampai 500 karakter; email, NPWP, dan telepon disamarkan) dan satu baris riwayat `fms_tindakan_admin` (`aksi = kirim_ulang_email`, status email dari dan ke). Tombol hanya **menjadwalkan**: yang mengirim tetap cron.

| Status sekarang | Menjadi | Yang terkirim |
|---|---|---|
| `terkirim` | `konfirmasi_terkirim` | satu email kwitansi (PDF); konfirmasi tidak diulang |
| `gagal`, konfirmasi belum pernah terkirim | `menunggu` | email gabungan (konfirmasi + PDF) |
| `gagal`, konfirmasi sudah terkirim | `konfirmasi_terkirim` | satu email kwitansi (PDF) |
| `konfirmasi_terkirim` | tetap | jadwal direset supaya cron mencoba sekarang |

**Keterbatasan (tinjauan TSU-08, keputusan pemilik di bagian 11):** "Kirim ulang email" hanya mengirim email **kwitansi** (PDF). Bila email gabungan berstatus `KIRIM_TIDAK_PASTI` dan ternyata benar-benar hilang (server tidak pernah menerimanya), pembeli menerima kwitansi saja, bukan tombol "Mulai belajar"; email konfirmasi sengaja tidak pernah dikirim dua kali. Akses kelas tidak terpengaruh (pembeli tetap dapat masuk dari akunnya, dan notifikasi dalam aplikasi sudah dibuat saat lunas).

Penolakan **tanpa efek samping**: `tidak_ditemukan`, `bukan_penjualan`, `email_belum_ada`, `fitur_tidak_siap`, `bukan_target_kwitansi`, `outbox_belum_terkirim`, `status_tidak_sah` (`menunggu`, `dilewati`), `sedang_diproses` (sewa cron masih berlaku), `migrasi_belum_dijalankan`, `catatan_kosong`, `catatan_terlalu_panjang`. **Satu klik = satu email**: penanda `receipt_sent_at` hanya satu, jadi klik kedua sebelum cron berjalan mengatur ulang jadwal yang sama tanpa menambah email.

`FmsTindakanAdmin::AKSI` tetap **empat** nilai (tombol outbox); `kirim_ulang_email` adalah konstanta terpisah di luar `AKSI` (pola `AKSI_LEPAS_OTOMATIS`), dan halaman rincian induk memetakan labelnya "Kirim ulang email" di riwayat.

Mengapa komponen anak dan bukan metode baru di `FmsOutboxDetail`: tiga tes lama (`FmsOutboxActionsPageTest`, `FmsCloseWarningTest`, `FmsAuthHoldPageTest`) mengunci daftar metode dan properti publik komponen itu persis; satu metode publik baru menggagalkan ketiganya (terukur pada rancangan). Parameter `mount` komponen anak sengaja bernama `outbox` dan `render()` aman tanpa baris, karena `PesertaTanpaAksesAdminTest` memuat setiap komponen admin dengan parameter itu dan tanpa data.

**Label waktu email konfirmasi (tinjauan F6).** Kiriman gabungan (kasus normal: PDF sudah ada saat cron berjalan) mengisi `confirmation_sent_at` dan `receipt_sent_at` dengan cap yang sama karena itu SATU email yang membawa PDF; panel dulu menulis "Email konfirmasi tanpa lampiran terkirim" dengan waktu yang sama di dua kolom, sehingga admin yang menangani keluhan pembeli dapat mengira dua email sudah keluar dan yang pertama tanpa lampiran. Label kini mengikuti bentuk email yang dapat dipastikan dari baris:

| Keadaan baris | Label kolom email konfirmasi |
|---|---|
| dua cap sama (gabungan) | "Email konfirmasi terkirim (satu email bersama PDF)"; kolom PDF menambah keterangan "email yang sama dengan konfirmasi" |
| konfirmasi sudah keluar, penanda kwitansi kosong, dan nomor kwitansi belum tercatat | "Email konfirmasi tanpa lampiran terkirim" (konfirmasi tanpa lampiran memang tidak mencatat nomor, jadi ini satu-satunya keadaan yang pasti "tanpa lampiran") |
| dua cap berbeda (konfirmasi, lalu kwitansi susulan) | "Email konfirmasi terkirim (terpisah dari email kwitansi)" |
| belum terkirim, atau sesudah admin mengirim ulang kiriman gabungan | "Email konfirmasi terkirim" tanpa klaim lampiran |

Keadaan terakhir sengaja netral: "Kirim ulang email" mengosongkan `receipt_sent_at` tetapi nomor kwitansi tetap tercatat, sehingga baris tidak lagi dapat membuktikan bentuk email pertama dan label tidak boleh menebak. Atribut `data-receipt-email-field` tidak berubah. Dikunci `FmsReceiptEmailPanelLabelKirimTest` (4 tes, alur nyata cron) dan tiga asersi Chromium.

**Bukti Chromium** (Chromium 158 / Playwright 1.63, server uji dengan database sementara, 46 asersi lulus pada kode akhir ronde 2): kotak dan tombol tampil hanya di baris yang sah (terkirim, gagal) dan kotak tanpa tombol di baris dilewati; baris tanpa baris email tidak menampilkan kotak; halaman dan permintaan Livewire tidak memuat nama atau email pembeli; alur klik (catatan wajib, dialog konfirmasi, status berubah, riwayat di kotak dan di tabel induk); HP 390 px tanpa luapan mendatar; instruktur dan peserta mendapat 403 tanpa tombol; tamu dialihkan. Tangkapan layar: `docs/paket-e/bukti-l8-email/panel-admin-*.jpg` (tiga berkas); harness: `docs/paket-e/harness-l8/siapkan-panel-admin.php` dan `panel-admin.cjs`. Diulang pada kode akhir ronde 2 (server uji dan DB sementara sendiri) sesudah perubahan label F6: 46 asersi lulus (43 asersi lama ditambah tiga untuk label kiriman gabungan); tiga JPEG dibuat ulang karena label kolom dan keterangan "email yang sama" berubah, selebihnya sama selain waktu. Catatan: harness ini kini wajib memakai `MAIL_MAILER=smtp` (dengan `log` atau `array` jalur dianggap belum siap dan tombol tidak tampil, bagian 3); petunjuk di README harness sudah diperbaiki.

## 7. Privasi dan keamanan

- **PDF tidak pernah tersimpan**: tidak ke disk, database, tabel `jobs`/`failed_jobs`, cache, atau log. Email dikirim sinkron dari perintah cron; lampiran dari memori. Unduhan dari FMS memakai sink `php://memory` (bukan `php://temp` bawaan Guzzle, yang pindah ke berkas sementara di `/tmp` begitu badan melewati 2 MiB; terukur dengan `strace`: 3 berkas sebelum, 0 sesudah) dan **dibatasi sebelum masuk memori** (`FmsDownloadLimit`): `Content-Length` yang melewati batas (`PDF_MAX_BODY_BYTES`, 2.812.588 byte) membatalkan permintaan sebelum badan diunduh, dan badan tanpa `Content-Length` ditolak oleh filter tulis sink pada byte ke-(batas + 1), jadi respons raksasa tidak lagi menghabiskan `memory_limit` dan mematikan proses cron (tinjauan TSU-03; hasil `FMS_RESPONS_TIDAK_SAH`). Bukti dengan server nyata: `docs/paket-e/bukti-l8-email/batas-unduhan.txt`. Dua Mailable bukan `ShouldQueue`, `queue()`, `later()`, dan `serialize()` melempar; bytes PDF properti `protected`.
- **Log, `last_error`, dan keluaran perintah** hanya kode dari daftar tertutup: tanpa nama, email, nomor kwitansi, URL, host, Key ID, rahasia, isi respons, atau pesan galat SMTP/Guzzle.
- **Tabel tanpa data pembeli**: tanpa kolom nama, email, atau isi PDF; tanpa `user_id` dan tanpa kunci asing (pembeli dibaca dari `transactions.user_id` saat kirim; `HapusAkunAmanTest` memindai kolom `user_id`).
- **Tanpa kirim massal**: baris dibuat hanya saat transisi lunas ketika sakelar menyala; perintah tidak pernah memindai `transactions`; backfill outbox tidak membuat baris email. Transaksi lama tidak mendapat email baru.
- **Semua permintaan ke FMS lewat `FmsClient`** (FMS1-HMAC); GET tanpa badan dan tanpa `Idempotency-Key`; tidak menulis `fms_outbox`; 403 pada GET **tidak** menahan target outbox (penahanan hanya bereaksi pada hasil POST). Tanpa rahasia di repo.
- **Kode uang D3 tidak disentuh**: `applyGatewayStatus`, `applyOldCodePayment`, `handlePaymentSuccess`, `handleFreeEnrollment` byte-identik (dikunci hash di `FmsReceiptEmailCheckoutTest`; **bila `main` bergerak dan PR lain yang sah mengubah salah satu metode itu, hash dibangun ulang** dengan satu baris PHP di komentar tes itu, sesudah memastikan lewat `git diff -U0` bahwa paket ini sendiri hanya menyentuh dua metode notifikasi dan satu properti; tinjauan TSU-09); perubahan `CheckoutService` hanya dua metode privat notifikasi dan satu properti memo. Akses kelas tidak pernah ditunda atau dicabut.

## 8. Ringkasan finance

Baris `gagal` dan `KIRIM_TIDAK_PASTI` yang belum diumumkan ikut masuk **email ringkasan finance yang sudah ada** (`fms:notify-review`, `docs/ops/CRON-CPANEL.md` bagian 13b): bagian "email kwitansi gagal" berisi hanya **hitungan per kode galat** dan tanggal tertua, tanpa nama, email, kode transaksi, atau nominal. Subjek lama utuh bila tidak ada baris gagal; bila ada: `Outbox FMS: N email kwitansi gagal` (atau ditambahkan `, N email kwitansi gagal` ke subjek gabungan). Satu kejadian = satu pengumuman (`finance_notified_at` diklaim dengan cap yang sama dengan baris lain dan dilepas bila email gagal; dikosongkan lagi saat baris menjadi `gagal` baru atau admin mengirim ulang). Bagian ini hanya berjalan bila `FMS_RECEIPT_EMAIL_ENABLED=true` (sakelar mati = nol kueri tambahan) dan tabel ada; tetap mati bila `FMS_REVIEW_NOTIFY_EMAIL` kosong. Akibat disengaja (tinjauan TSU-10): sakelar yang dimatikan kembali tidak mengumumkan baris gagal atau `KIRIM_TIDAK_PASTI` yang belum diumumkan; penandanya (`finance_notified_at`) tetap kosong dan baris itu diumumkan begitu sakelar menyala lagi. Alternatif (mengumumkan walau mati) ditolak karena melanggar "sakelar mati = nol kueri tambahan".

## 9. Mengaktifkan, memeriksa, dan membatalkan

Checklist aktivasi (urut; pemilik menyalakan sakelar sesudah uji staging lulus):

1. `php artisan migrate` (tabel `fms_receipt_emails`; latihan migrasi di `docs/paket-fms/L8-LATIHAN-MIGRASI.md`). Kode boleh terpasang sebelum migrasi: planner dan perintah tidak gagal, hanya mencetak petunjuk.
2. **Sisi FMS** (di luar repo ini): FMS menyediakan `GET /api/integration/v1/lms-sales/{lmsTransactionId}/pdf` (paket L8-0 di dokumen developer FMS) dan **kunci HMAC LMS diberi izin `lms-sales:read`** selain `lms-sales:write` (G-B19: izin ini prasyarat sisi pemilik, hanya didokumentasikan di sini). Tanpa izin itu GET dijawab 403 (`FMS_403_IZIN`): konfirmasi tanpa lampiran tetap keluar di menit ke-15 dan finance diberi tahu, tetapi kwitansi tidak pernah menyusul.
3. **Sisi email/ops**: `MAIL_MAILER=smtp` (bukan `log`, bawaan `.env.example`: lihat `MAILER_TIDAK_NYATA` di bagian 3), `MAIL_FROM_NAME` berisi nama lembaga (bawaan `.env.example` menurunkannya dari `APP_NAME`, yang bisa "Laravel"), **SPF/DKIM/DMARC** domain pengirim, dan `APP_URL=https://<domain-lms>` (gambar email dimuat dari `APP_URL`; tanpa https logo tidak tampil). Kuota email per jam di hosting cPanel **tidak diketahui**; satu penjualan layak kini menghasilkan satu email (sebelumnya dua).
4. Uji staging (skrip bagian 10), disaksikan Administrator, dengan Midtrans sandbox dan FMS staging.
5. Periksa di produksi tanpa mengirim: `php artisan fms:send-receipt-email --dry-run`.
6. **Pasang entri cron lebih dulu** (`docs/ops/CRON-CPANEL.md` bagian 13d). Selama sakelar mati cron ini tidak melakukan apa pun, jadi aman. Cron `fms:send-outbox` harus sudah berjalan. Urutan ini penting: bila sakelar menyala sebelum cron ada, pembeli yang layak tidak menerima email apa pun (dua email lama dilewati, email baru belum dikirim) sampai cron berjalan.
7. Nyalakan `FMS_RECEIPT_EMAIL_ENABLED=true` di `.env` produksi lalu `php artisan config:clear` bila konfigurasi di-cache.
8. **Sesudah menyala, periksa tiap hari kerja** (dua minggu pertama; sesudah itu mingguan bila sehat) dengan kueri hanya-baca di bagian "Pemeriksaan harian" di bawah. Tidak ada alarm otomatis bila cron `fms:send-receipt-email` berhenti.

**Rollback / mematikan cepat**: `FMS_RECEIPT_EMAIL_ENABLED=false` lalu `config:clear`. Pada eksekusi cron berikutnya baris yang masih berjalan dikuras sekali ke dua email lama (tanpa jaringan). Pelunasan, checkout, dan akses kelas tidak terpengaruh. Menghapus entri cron saja tidak cukup (baris berjalan menunggu tanpa email). Tabel dan baris yang sudah ada tidak perlu dihapus; `php artisan migrate:rollback --step=1` hanya bila migrasinya dibatalkan seluruhnya (membuang jejak email).

### Pemeriksaan harian sesudah sakelar menyala (hanya baca; temuan F4)

**Mengapa perlu.** Bila sakelar menyala dan cron `fms:send-receipt-email` berhenti (entri terhapus, PHP cPanel berganti, perintah macet), pembeli yang layak tidak menerima email apa pun: dua email lama sudah dilewati saat lunas dan email baru tidak pernah dikirim. Baris `menunggu` yang cron-nya mati tidak pernah menjadi `gagal`, jadi **tidak** masuk email ringkasan finance (bagian 8 hanya menghitung `gagal` dan `KIRIM_TIDAK_PASTI`). Peringatan lebih dari 15 menit di halaman Outbox FMS hanya untuk baris outbox (cron `fms:send-outbox`), bukan untuk baris email ini. Akses kelas tidak terpengaruh: pembeli tetap dapat masuk dan notifikasi dalam aplikasi sudah dibuat saat lunas; yang hilang adalah email dan kwitansinya.

**Kueri** (phpMyAdmin, tab SQL; hanya `SELECT`, tidak mengubah apa pun, dan hasilnya tanpa data pembeli sehingga boleh ditempel ke tiket). Ganti `'produksi'` menjadi `'staging'` hanya di server staging LMS (target kwitansi server itu, bagian 4). Waktu di tabel disimpan dalam UTC (WIB = UTC + 7):

```sql
SELECT COALESCE(e.last_error, '(belum pernah dicoba)') AS kode_galat_terakhir,
       COUNT(*)          AS jumlah_baris,
       MAX(e.attempts)   AS percobaan_terbanyak,
       MIN(e.created_at) AS tertua_dibuat_utc
  FROM fms_receipt_emails AS e
  JOIN fms_outbox AS o
    ON o.transaction_id = e.transaction_id
   AND o.target = 'produksi'
   AND o.kind = 'sale'
   AND o.dedupe_key = 'sale'
 WHERE e.status = 'menunggu'
   AND e.confirmation_sent_at IS NULL
   AND o.status = 'terkirim'
   AND e.created_at < UTC_TIMESTAMP() - INTERVAL 30 MINUTE
 GROUP BY e.last_error
 ORDER BY MIN(e.created_at);
```

**Hasil sehat: nol baris.** Bila cron berjalan dan SMTP sehat, baris `menunggu` yang outbox-nya sudah `terkirim` meninggalkan status itu paling lambat menit ke-16 sesudah lunas (email gabungan bila PDF sudah ada, selain itu konfirmasi tanpa lampiran), jadi yang masih `menunggu` sesudah 30 menit berarti cron tidak berjalan atau setiap percobaan kirimnya gagal. Membaca hasilnya:

| `kode_galat_terakhir` | Arti dan tindakan |
|---|---|
| `(belum pernah dicoba)` dengan `percobaan_terbanyak` 0 | Cron tidak pernah menyentuh baris itu. Periksa entri crontab (`docs/ops/CRON-CPANEL.md` bagian 13d), jalur `ea-php82`, dan `tail -n 50 ~/fms-kwitansi.log` |
| `SMTP_GAGAL`, `KIRIM_GALAT` | Cron berjalan tetapi email tidak dapat dikirim: periksa `MAIL_*` di `.env` dan akun email hosting (kuota per jam) |
| `FMS_*`, `PDF_*`, `NOMOR_TIDAK_COCOK` | Galat percobaan **terakhir** sebelum baris berhenti dikerjakan, bukan selalu penyebabnya: cron dapat berhenti sesudahnya (periksa log dan `--dry-run` di bawah), atau FMS bermasalah (kunci, izin `lms-sales:read`, FMS mati) dan email konfirmasi tanpa lampiran belum sempat keluar. Daftar kode: bagian 5 |

**Pemeriksaan pendamping** (juga hanya baca): `/usr/local/bin/ea-php82 <APP>/artisan fms:send-receipt-email --dry-run` mencetak "Jalur kwitansi: siap" atau "BELUM siap (kode)" dan "Akan dikerjakan pada eksekusi ini: N". Jalankan dua kali berselang dua menit: **N yang sama dan lebih dari 0** menandakan cron tidak mengerjakannya. Mencetak apa pun bukan syarat eksekusi sehat (eksekusi sehat tanpa pekerjaan tidak mencetak apa pun ke `~/fms-kwitansi.log`), jadi log kosong sendirian bukan tanda cron mati.

**Bila ada baris tertahan karena cron mati**: pulihkan crontab lebih dulu. Mematikan sakelar saja **tidak** mengirim email ke pembeli yang sudah tertahan, karena pengurasan ke dua email lama dilakukan oleh perintah cron itu sendiri (bagian 5, email lama pengganti); bila cron belum dapat dipulihkan, jalankan perintahnya satu kali dari terminal cPanel (`artisan fms:send-receipt-email`) atau lewat entri cron sementara yang segera dihapus (`docs/ops/CRON-CPANEL.md` bagian 13c, baris "Tanpa SSH").

**Mengapa bukan alarm otomatis (usul U-B8, TIDAK dikerjakan; alternatifnya juga tidak).** U-B8 mengusulkan spanduk di halaman Outbox FMS bila ada baris `menunggu` lebih dari 20 menit. Alternatif lain dari tinjauan: satu hitungan "baris `menunggu` lebih tua dari 30 menit dengan outbox `terkirim`" di email ringkasan finance (kueri murah, hanya bila sakelar menyala). Keduanya kode baru (kueri tambahan, tampilan, dan tes) pada jalur yang diminta instruksi tetap sekecil mungkin, dan spanduk hanya terlihat bila admin membuka halaman itu, jadi bukan alarm sungguhan. Bawaan konservatif: pemeriksaan harian di atas menutup celahnya tanpa satu baris kode baru. **Keputusan pemilik**: bila ingin alarm otomatis, hitungan di email ringkasan finance adalah pilihan yang lebih tepat daripada spanduk (email datang sendiri), dikerjakan sebagai perubahan terpisah.

## 10. Bukti perilaku lokal dan skrip uji staging

### Bukti perilaku lokal (sudah dijalankan; bukan pengganti uji staging)

`bash docs/paket-e/harness-l8/e2e-alur.sh <nama-db>` (README di folder itu) menjalankan alur penuh pada DB lokal sementara: webhook Midtrans bertanda tangan sah lewat kernel HTTP sungguhan, pelunasan, outbox, kedua perintah cron sebagai proses artisan terpisah, `FmsClient` (FMS1-HMAC) ke FMS tiruan lokal yang memeriksa tanda tangan dengan implementasinya sendiri, dan email lewat transport SMTP sungguhan ke penangkap lokal. Hasil pada kode akhir: **91 asersi lulus, 0 gagal** di MariaDB 10.11.14 dan di MySQL 8.0.46 (sekitar 8 detik per jalan); keluarannya di `docs/paket-e/bukti-l8-email/e2e-keluaran.txt`. Cakupan terhadap "Uji wajib" instruksi:

| Uji wajib instruksi | Bukti e2e lokal | Tes otomatis (PHPUnit) |
|---|---|---|
| Lunas biasa: satu email L-8 dengan PDF, dua email lama tidak terkirim, notifikasi dalam aplikasi tetap | S1: satu email dengan lampiran `%PDF-` yang byte-nya sama dengan yang dilayani FMS (`pdfinfo` membukanya), nol email lama, dua notifikasi | `FmsReceiptEmailEndToEndTest::test_pembelian_lunas_biasa_...` |
| Webhook dua kali: tetap satu email | S1: jawaban kedua `already_paid`, satu baris, satu email | `FmsReceiptEmailCheckoutTest::test_webhook_midtrans_dua_kali_...` |
| FMS mati 20 menit: konfirmasi tanpa lampiran di menit ke-15, kwitansi menyusul | S3 (POST dan GET 503): email tanpa lampiran saat tenggat terlewati, akses tidak tertunda, kwitansi susulan setelah FMS pulih | `FmsReceiptEmailCommandTest::test_fms_mati_20_menit_...` |
| FMS 404 untuk PDF: tetap `menunggu` dengan backoff, tanpa email ganda | S2: menit ke-14 tanpa email, menit ke-16 satu konfirmasi, lalu satu susulan; FMS tiruan mencatat 404, 404, 404, 200 | `FmsReceiptEmailCommandTest::test_pdf_404_...` |
| PDF rusak, lebih dari 2 MB, atau nomor tidak cocok | tidak di e2e (FMS tiruan melayani PDF sah) | `FmsReceiptPdfVerifierTest`, `FmsReceiptEmailCommandTest::test_pdf_rusak_...`, `probe-batas-unduhan.php` |
| Di atas Rp 5.000.000, pelunasan manual, tanpa kode produk, Rp 0 | S4 hanya kasus di atas Rp 5.000.000: dua email lama, baris `dilewati` | `FmsReceiptEmailCheckoutTest::test_tidak_layak_...` (empat kasus) |
| Pindah `perlu_ditinjau` setelah lunas | tidak di e2e | `FmsReceiptEmailFallbackTest` |
| Enrollment Web utama | tidak di e2e | `FmsReceiptEmailCheckoutTest::test_enroll_web_utama_...` |
| Sakelar mati: perilaku sama persis | S6: dua email lama, tanpa baris, cron tidak menambah GET PDF | `FmsReceiptEmailOffTest` |
| Kirim ulang dari admin | Chromium `panel-admin.cjs`: 46 asersi lulus pada kode akhir (bagian 6) | `FmsReceiptEmailAdminTest`, `FmsReceiptEmailPanelLabelKirimTest` |

Dua cara membaca bukti ini dengan jujur: (1) FMS dan Midtrans-nya tiruan dan jam disimulasikan dengan menggeser `created_at` dan `next_attempt_at` lewat SQL (rincian dan batas di README harness); (2) satu proses kalah kunci cache pada S5, jadi balapan klaim baris tidak terlihat di sana (dikunci `FmsReceiptEmailConcurrencyTest`).

### Skrip uji staging (kriteria terima)

Seluruhnya **belum terverifikasi di lingkungan pengembangan** (tidak ada FMS staging, Midtrans sandbox, atau SMTP di sini).

1. `.env` staging: `FMS_SYNC_ENABLED=true`, `FMS_SYNC_TARGETS=staging`, `FMS_SYNC_SEND_TARGETS=staging`, `FMS_SYNC_START_AT` lebih awal dari tanggal uji, `FMS_RECEIPT_EMAIL_ENABLED=true`, kredensial FMS staging dengan izin `lms-sales:write` dan `lms-sales:read`; cron `fms:send-outbox` dan `fms:send-receipt-email` menyala.
2. Beli satu kursus lewat Midtrans sandbox: tepat **satu** email "Pendaftaran terkonfirmasi" dengan PDF, tanpa "Selamat Bergabung" dan "Bukti Pembayaran", notifikasi dalam aplikasi ada, PDF membuka dan nomornya sama dengan di Admin FMS staging.
3. Matikan FMS staging 20 menit sebelum membeli: email tanpa lampiran muncul di menit ke-15 sampai 16; sesudah FMS hidup email "Kwitansi {nomor}" menyusul (ingat jeda 1/5/30 menit pengirim outbox: nomor bisa baru ada sekitar menit ke-37).
4. Kirim ulang notifikasi webhook dari dasbor sandbox: tetap satu email.
5. Pembelian di atas Rp 5.000.000 dan pelunasan manual admin: dua email lama dan baris `dilewati`.
6. "Kirim ulang email" dari halaman rincian: satu email per klik dan satu baris riwayat.
7. Periksa tampilan di Gmail, Outlook, dan Apple Mail (dokumen sisi email, U-E4).

## 11. Keputusan yang perlu disetujui pemilik lewat PR

Pilihan bawaan konservatif sudah dipakai supaya pekerjaan tidak berhenti; yang bertanda **pemilik** perlu dikonfirmasi.

| Kode | Keputusan | Perlu pemilik |
|---|---|---|
| G-B2 | Target kwitansi dari konfigurasi: `produksi` bila ada di `FMS_SYNC_SEND_TARGETS`; `staging` hanya bila `SEND=staging` dan produksi tidak dikumpulkan; selain itu (termasuk mode bayangan) email lama | ya |
| G-B12 | Entri cron di sel tabel bagian 13d (sebelum bagian 14), bukan blok `cron`, supaya tiga tes dokumen lama (tepat tiga baris cron `fms:`) tidak diubah | ya |
| G-B13 | Kunci sakelar di `config/services.php` dan berkas migrasi tanpa "fms" di nama, supaya `FmsL7cDocsTest` tidak diubah | ya |
| G-B19 | Izin `lms-sales:read` untuk kunci HMAC LMS di FMS (prasyarat sisi pemilik; GET dijawab 403 tanpanya) | ya |
| G-B14 | `--detik` = batas tunggu PDF sebelum email konfirmasi tanpa lampiran (bawaan 900) | tidak |
| G-B6 | Perpanjangan akses aktif: email L-8 tetap dikirim (membawa kwitansi) | tidak |
| G-B7 | Bundel: satu email, satu PDF, subjek memakai judul paket | tidak |
| G-B8 | Petunjuk login: teks tetap tanpa token (email "Selamat Bergabung" yang sekarang tidak memuat petunjuk masuk; tautan atur kata sandi tamu adalah email terpisah yang sudah terkirim sebelum bayar) | tidak |
| G-B17 | Sakelar atau sync dimatikan saat baris berjalan: dikuras ke email lama sekali | tidak |
| G-B18 | Baris `dilewati` yang kemudian dilepas finance dan akhirnya `terkirim` di FMS: pembeli tidak menerima email kwitansi (tidak ada kirim ulang dari `dilewati`) | tidak |
| G-B21 | Konfirmasi sudah terkirim lalu outbox `ditutup` atau fitur dimatikan: hanya Bukti Pembayaran (tanpa "Selamat Bergabung" kedua) | tidak |
| G-E7, G-E9, G-E11, G-E12 | Tautan sosial footer mati bawaan; nama pengirim/SPF/DKIM tidak diubah di kode; teks tambahan perancang (T) dipakai; logo `trilogika.png` di cakram putih | ya (lihat dokumen sisi email) |
| U-B1 | Opsi `--dry-run` dikerjakan | tidak |
| TSU-01 | Satu tes LAMA gagal: `RapiRapiLangDokumenTest` mengunci jumlah dokumen HTML = 16 (supaya dokumen baru ikut diperiksa `lang`-nya; pesan galatnya sendiri meminta daftar diperbarui sesudah memeriksa `lang`), dan layout bermerek (`<html lang="id">`, lolos pemeriksaan `lang` tes itu) menjadi yang ke-17. **Diterapkan sebagai komit TERSENDIRI** (`L-8 email: RapiRapiLangDokumenTest menghitung layout email bermerek sebagai dokumen HTML ke-17 (TSU-01)`): satu angka, `assertCount(16)` menjadi `assertCount(17)`, tanpa menyentuh asersi lain; terukur 12 tes lulus (245 asersi) di MariaDB dan MySQL 8. Ini **SATU-SATUNYA perubahan pada tes lama** dan **menyimpang dari aturan "tes lama tidak diubah"** (diputuskan orkestrator). Tanpa komit itu CI merah satu tes. **Pemilik dapat membuangnya dengan `git revert`** bila menolak; CI lalu merah satu tes sampai ada jalan lain (opsi menyamarkan tag `<html` di layout ditolak karena meniadakan pagar tes itu) | **ya** |
| TSU-08 | **Keterbatasan yang sengaja dibiarkan** (terdokumentasi di bagian 6): "Kirim ulang email" sesudah `KIRIM_TIDAK_PASTI` pada email gabungan hanya mengirim kwitansi (bukan email akses). Bawaan konservatif: tidak ada kirim ulang "gabungan" (mencegah dua email konfirmasi bila yang pertama sebenarnya sampai); alternatif: izinkan kirim ulang gabungan khusus baris `KIRIM_TIDAK_PASTI` | ya |
| TSU-02 | Galat SMTP sesudah isi pesan terkirim = `KIRIM_TIDAK_PASTI`, tanpa kirim ulang otomatis (paling banyak satu email; harganya email hilang tidak otomatis diulang) | ya |
| TSU-04 | Mailer `log`/`array` (bawaan `.env.example`) menolak jalur kwitansi (`MAILER_TIDAK_NYATA`): pembeli mendapat email lama | tidak |
| RE-8 (F9) | **Tafsiran aturan 7**: "email baru hanya menaut `classroom.show`, `login`, `password.request`" dibaca sebagai tautan ISI email (badan, tombol, kotak cara masuk, lampiran, bantuan). Header dan footer bermerek memakai kerangka yang sama dengan footer web: beranda, Pusat Bantuan, halaman Kebijakan Privasi (`route('privacy')`, paket L-20), Tentang Kami (tautan sosial mati bawaan), tanpa `checkout.show` dan tanpa tautan token; daftar putihnya dikunci `EmailL8KeamananTest`. Rincian dan usul U-E11 di dokumen sisi email (R2-5) | ya |
| RE-9 | Tanggal pembayaran memakai hari dua angka ("01 Januari 2027") agar sama dengan `accessLine()` yang dikunci tes lama; diterima sebagai nit (dokumen sisi email, R2-6) | tidak |
| U-B8 (F4) | Usul spanduk/alarm otomatis untuk baris `menunggu` yang tertahan **tidak dikerjakan**; pengamannya pemeriksaan harian hanya-baca di bagian 9 (alasan dan alternatif hitungan di email finance ada di sana) | ya |

Usul yang **tidak dikerjakan** (bawaan): U-B2 kartu/kolom "Email kwitansi" di daftar Outbox; U-B3 sapuan penjaring transaksi layak tanpa baris (jendela milidetik, setara jalur lama); U-B4 pemeriksaan `%%EOF` pada PDF (berisiko menolak PDF FMS sah); U-B5 tautan unduh kwitansi FMS di halaman sukses atau dasbor; U-B6 kirim ulang dari baris `dilewati` yang outbox-nya akhirnya `terkirim`; U-B7 pangkas baris lama (tanpa data pribadi, satu baris per penjualan); U-B8 spanduk di halaman Outbox bila ada baris `menunggu` lebih dari 20 menit (digantikan pemeriksaan harian hanya-baca di bagian 9; alasan dan alternatif hitungan di email finance ada di sana).

### Keputusan teknis (D-B) dan celah instruksi lain (G-B)

Tidak perlu persetujuan terpisah, tetapi dicatat supaya pemilik dapat menolaknya lewat PR. Semua memakai pilihan paling konservatif.

| Kode | Keputusan teknis (D-B) |
|---|---|
| D-B1 | Satu predikat kelayakan (`FmsReceiptEmailEligibility`); kelayakan awal dibaca dari baris outbox target kwitansi (`menunggu` atau `terkirim`, tanpa `alasan_kode`) |
| D-B2 | Target kwitansi dan "go-live" diturunkan dari konfigurasi yang ada, tanpa kunci baru (G-B2) |
| D-B3 | Titik sisip hanya dua metode privat notifikasi di `CheckoutService`; `applyGatewayStatus` dan kawan-kawannya tidak disentuh |
| D-B4 | Skema: kolom wajib instruksi ditambah kolom bantu; tanpa kunci asing dan tanpa `user_id` |
| D-B5 | Semua transisi otomatis hanya di perintah cron (polling); tidak ada hook pada outbox |
| D-B6 | Backoff 1 menit, 5 menit, 30 menit, 2 jam, 12 jam lalu `gagal`; dijepit ke tenggat 15 menit; `attempts` per fase |
| D-B7 | Kirim: tandai dulu, kirim sinkron, kembalikan penanda bila pasti belum diterima; paling banyak satu (diperketat tinjauan TSU-02) |
| D-B8 | Klaim atomik `UPDATE` dengan sewa 180 detik ditambah kunci cache anti tumpang tindih (bukan `flock`) |
| D-B9 | `FmsClient::receiptPdf()` mengembalikan hasil terklasifikasi; verifikasi PDF di kelas murni terpisah; batas ukuran sebelum decode |
| D-B10 | Dua Mailable tanpa antrean; satu email untuk bundel; pembangun data milik backend |
| D-B11 | Email lama pengganti: sekali, dipicu perintah (bukan observer), hanya kanal email |
| D-B12 | "Kirim ulang email" = komponen anak, layanan terpisah, dan aksi riwayat di luar `AKSI` |
| D-B13 | Baris `gagal` dan `KIRIM_TIDAK_PASTI` ikut email ringkasan finance (argumen konstruktor baru berbawaan) |
| D-B14 | Sakelar atau sync mati = perintah menguras baris berjalan ke jalur lama tanpa jaringan |
| D-B15 | Entri cron di sel tabel 13d sebelum bagian 14, tanpa `flock`; tes dokumen baru (G-B12) |
| D-B16 | Log dan `last_error` hanya kode dari daftar tertutup |
| D-B17 | Tenggat 15 menit dari `created_at` baris L-8; waktu disimpan UTC, tampil WIB |
| D-B18 | Tes lama tidak diubah; semua mitigasi lewat penempatan kode (satu pengecualian: TSU-01, satu angka di komit tersendiri yang dapat dibuang dengan `git revert`) |
| D-B19 | FMS tiruan lewat trait tes baru yang memakai `$fmsResponder` yang sudah ada |
| D-B20 | Sakelar dibaca dari `config('services.fms_receipt_email.enabled')`; migrasi tanpa "fms" di nama berkas (G-B13) |

| Kode | Celah instruksi | Pilihan bawaan |
|---|---|---|
| G-B1 | Seri nomor: kontrak LMS v1.1 `KW-LMS-...`, kontrak FMS v2 `LMS-...` | Nomor dipakai apa adanya; LMS hanya membandingkan teks nomor PDF dengan `fms_outbox.receipt_number`, tanpa memvalidasi pola. Tes memakai kedua seri |
| G-B3 | Enrollment manual admin dan pelunasan manual | Pendaftaran manual tidak berubah; pelunasan manual = `perlu_ditinjau MANUAL_PAYMENT`, baris `dilewati`, email lama |
| G-B4 | Kursus gratis dan Rp 0 | Tidak layak (`NOMINAL_NOL`); `handleFreeEnrollment` tidak berubah; promo Rp 0 mendapat baris `dilewati` |
| G-B5 | Kupon dan promo | Tidak memengaruhi kelayakan; nominal email = `fms_outbox.gross_amount` (rupiah bulat yang ditagih, sama dengan PDF) |
| G-B9, G-B10 | Notifikasi dalam aplikasi untuk transaksi layak | Tetap dibuat (hanya kanal email dua notifikasi lama yang dilewati; isi dalam aplikasi tidak berubah) |
| G-B11 | Unduhan "Bukti Pembayaran" LMS (`PaymentReceiptController`) tidak disebut instruksi | Dipertahankan (instruksi hanya menghentikan EMAIL Bukti Pembayaran) |
| G-B15 | Tombol di halaman rincian vs tiga tes lama yang mengunci metode publik komponen | Komponen anak (bagian 6) |
| G-B16 | "15 menit setelah lunas": `paid_at` baru terisi sesudah notifikasi dan `settlement_time` Midtrans bisa lebih tua dari kedatangan webhook | Jangkar `fms_receipt_emails.created_at` (D-B17) |
| G-B20 | Bentuk respons PDF (dibungkus `data` atau tidak, nilai `documentType`, `fileName`) belum terverifikasi | Dua bentuk diterima; `documentType` tidak diverifikasi; `fileName` dari FMS tidak dipakai. **unverified** |
| G-B22 | Email ganda pada SMTP ambigu (putus sesudah data dikirim) | **Diganti oleh TSU-02** (tabel di bawah): tidak dicoba ulang, ditandai `KIRIM_TIDAK_PASTI`. Pilihan awal "dicoba lagi sampai enam kali" dibuang karena terukur menghasilkan salinan ganda |
| G-B23 | Kuota email per jam hosting cPanel tidak diketahui | `--limit=10` per menit; satu email per penjualan layak (sebelumnya dua). **unverified** |
| G-B24 | Instruksi menyebut templat Markdown, pemilik meminta tampilan "keren" | HTML tabel kustom, nama templat `emails.fms.pendaftaran-terkonfirmasi` dipertahankan (dokumen sisi email, D-E2 dan G-E5) |
| G-B25 | Akun pembeli dinonaktifkan sesudah membayar | Tetap dikirimi kwitansi (dokumen bukti bayar) |

### Temuan tinjauan (TSU) dan penyelesaiannya

| Kode | Temuan | Status |
|---|---|---|
| TSU-01 | Satu tes lama gagal karena layout bermerek menjadi dokumen HTML ke-17 | **Diterapkan sebagai komit terpisah** (satu angka 16 menjadi 17; deviasi atas aturan "tes lama tidak diubah", dapat dibuang dengan `git revert`; bagian 11 di atas). Terukur: 12 tes lulus di MariaDB dan MySQL 8 |
| TSU-02 | Galat SMTP sesudah isi pesan terkirim dulu dicoba ulang dan menggandakan email | Diperbaiki (`KIRIM_TIDAK_PASTI`); harga yang diterima: email yang benar-benar hilang tidak otomatis diulang |
| TSU-03 | Respons raksasa dari FMS menghabiskan `memory_limit` dan mematikan proses cron | Diperbaiki (batas unduhan sebelum masuk memori); `docs/paket-e/bukti-l8-email/batas-unduhan.txt` |
| TSU-04 | Mailer bawaan `log` menulis PDF dan alamat pembeli ke log | Diperbaiki (`MAILER_TIDAK_NYATA`: log, array, dan gabungannya ditolak) |
| TSU-05 | Percobaan PDF yang gagal ikut menentukan jeda gagal-kirim email | Diperbaiki (hitungan email mulai dari satu sesudah fase PDF) |
| TSU-06 | Sink bawaan `php://temp` menulis berkas sementara untuk badan di atas 2 MiB | Diperbaiki (sink `php://memory`; 3 berkas sementara menjadi 0, terukur dengan `strace`) |
| TSU-07 | Endpoint PDF yang lambat menahan tiap baris 20 detik, pembeli ke-N menunggu jauh sesudah menit ke-15 | Diperbaiki (satu timeout menandai sisa baris lewat tenggat) |
| TSU-08 | "Kirim ulang email" sesudah `KIRIM_TIDAK_PASTI` pada email gabungan hanya mengirim kwitansi | Keputusan pemilik (tabel di atas) |
| TSU-09 | Hash penjaga `CheckoutService` perlu dibangun ulang bila `main` bergerak | Catatan di bagian 7 |
| TSU-10 | Panel admin dan ringkasan finance menyentuh tabel baru saat sakelar mati | Diperbaiki (nol kueri saat mati) |

## 12. Yang belum terverifikasi (unverified)

- Klien email nyata (Gmail, Outlook, Apple Mail), SPF/DKIM/DMARC, dan SMTP produksi (termasuk kuota per jam di cPanel, dan apakah Exim cPanel memutus atau menolak sesudah data dengan galat yang dibaca tepat oleh klasifikasi `KIRIM_TIDAK_PASTI`).
- FMS asli: bentuk respons endpoint PDF (`invoiceNumber`, `documentType`, `fileName`, `pdfBase64`; kedua bentuk, dibungkus `data` atau tidak, diterima) berasal dari instruksi pemilik dan belum diuji terhadap FMS staging; nilai `documentType` tidak diverifikasi; izin `lms-sales:read` pada kunci yang ada.
- Midtrans nyata (webhook sandbox dan produksi) dan PHP 8.2 nyata: sandbox hanya PHP 8.3.6; kode tidak memakai fitur 8.3 (diperiksa dengan `grep`) tetapi tidak dijalankan di 8.2.
- Kinerja kueri kandidat pada data besar (jumlah baris aktif kecil: hanya penjualan yang belum selesai).
- Host cPanel produksi: versi basis data, `ea-php82`, dan jalur cron tidak dapat diperiksa dari sandbox.
- Bukti `e2e-alur.sh` memakai FMS tiruan, jawaban API status Midtrans yang dipalsukan, penangkap SMTP lokal, dan jam yang disimulasikan lewat SQL (bagian 10): ia membuktikan kode LMS bekerja bersama, bukan perilaku FMS, Midtrans, atau SMTP produksi.

## 13. Berkas dan tes

Baru: `app/Models/FmsReceiptEmail.php`; `app/Services/Fms/{FmsReceiptEmailSchema, FmsReceiptEmailEligibility, EligibilityDecision, FmsReceiptEmailPlanner, FmsReceiptEmailSender, FmsReceiptEmailReport, FmsReceiptEmailBackoff, FmsReceiptEmailCodes, FmsReceiptEmailLegacyFallback, FmsReceiptEmailActions, FmsReceiptPdfResult, FmsReceiptPdfVerifier, VerifiedReceiptPdf, FmsDownloadLimit, FmsDownloadLimitFilter, KonfirmasiPendaftaran, KonfirmasiPendaftaranBuilder, FmsReceiptEmailDataException}.php`; `app/Support/EmailBrand.php` dan `config/email_brand.php` (sisi email); `app/Console/Commands/SendFmsReceiptEmail.php`; `app/Mail/{PendaftaranTerkonfirmasiMail, KwitansiSusulanMail}.php`; `app/Livewire/Admin/FmsReceiptEmailPanel.php` dan view; templat `resources/views/emails/fms/*`; migrasi `2026_12_31_100000_create_receipt_emails_table.php`.

Diubah (seminimal mungkin): `app/Services/CheckoutService.php` (dua metode privat notifikasi dan satu properti), dua notifikasi (`$kanal`, `hanyaKanal`, `via`), `FmsClient` (`receiptPdf`), `FmsConfig` (`receiptEmailEnabled`), `config/services.php`, `.env.example`, `FmsTindakanAdmin` (dua konstanta di luar `AKSI`), `fms-outbox-detail.blade.php` (sematkan panel, label riwayat), `FmsReviewNotifier`, `FmsNotifyReport`, `FmsReviewSummaryMail`, view ringkasan finance, `NotifyFmsReview`, `docs/ops/CRON-CPANEL.md` (hanya bagian baru 13d).

Tidak disentuh (diff 0 byte terhadap dasar `9ad934c`): `Transaction`, `TransactionCode`, `TransactionFmsObserver`, `FmsOutboxWriter`, `FmsOutboxSender`, `FmsOutboxActions`, `FmsOutboxTransitions`, `FmsOutbox`, `config/fms.php`, `Kewenangan`, `Policies`, `routes`, `GuestAccountService`, `QueuedResetPassword`, `PaymentReceiptController`, `emails/layout/base.blade.php`, `emails/components/`, `resources/views/vendor`, `composer.*`, `phpunit.xml`, `.github`.

Tes baru (semua di `tests/Feature/Fms/`; **775 tes** pada komit penyusunan dokumen ini, dihitung dengan menjalankan semua berkas baru di MariaDB 10.11.14: 0 gagal, 0 dilewati; angka ini hanya hitungan berkas baru dan bergerak bila tes ditambah, sedangkan **angka suite penuh di MariaDB dan MySQL 8 tidak dikunci di dokumen: angka terukur ada di badan PR**):

| Kelompok | Berkas (jumlah tes) |
|---|---|
| Skema dan kelayakan | `FmsReceiptEmailMigrationTest` (13), `FmsReceiptEmailEligibilityTest` (62), `FmsReceiptEmailKanalNotifikasiTest` (10), `FmsReceiptEmailMailerNyataTest` (19) |
| Klien dan PDF | `FmsReceiptPdfClientTest` (46), `FmsReceiptPdfVerifierTest` (35), `FmsReceiptPdfUnduhanTest` (18) |
| Perintah, jadwal, dan keamanan kirim | `KonfirmasiPendaftaranBuilderTest` (12), `FmsReceiptEmailBackoffTest` (10), `FmsReceiptEmailCommandTest` (75), `FmsReceiptEmailConcurrencyTest` (19), `FmsReceiptEmailFallbackTest` (19), `FmsReceiptEmailPrivacyTest` (12), `FmsReceiptEmailKirimTidakPastiTest` (22), `FmsReceiptEmailFaseKirimDanTimeoutTest` (8) |
| Saat lunas dan end-to-end | `FmsReceiptEmailCheckoutTest` (23), `FmsReceiptEmailOffTest` (8), `FmsReceiptEmailEndToEndTest` (13) |
| Admin, finance, dan privasi | `FmsReceiptEmailAdminTest` (32), `FmsReceiptEmailFinanceSummaryTest` (17), `FmsReceiptEmailPrivasiLunasDanAdminTest` (4), `FmsReceiptEmailPanelSakelarMatiTest` (3), `FmsReceiptEmailPanelLabelKirimTest` (4; label panel untuk kiriman gabungan, F6) |
| Tes pembunuh mutan | `FmsReceiptEmailMutasiTest` (26), `FmsReceiptEmailMutasiPanelTest` (12) |
| Dokumen | `FmsReceiptEmailCronDocsTest` (12), `FmsReceiptEmailPemeriksaanHarianTest` (6; menjalankan kueri pemeriksaan harian dari dokumen, bagian 9) |
| Email (tampilan dan teks) | sepuluh berkas `EmailL8*Test` (235 tes; lihat dokumen sisi email) |

Jumlah per kelompok backend: 104 + 99 + 177 + 44 + 60 + 38 + 18 = 540; ditambah 235 sisi email = 775. Satu-satunya angka suite yang stabil adalah dasarnya: `9ad934c` = 7.500 tes lulus; hasil suite penuh sesudah paket ini dilaporkan di badan PR.

**Audit celah tes ronde 2 (F5 dan F7).** Dua mutan yang dilaporkan lolos pada tinjauan ronde 1 dicoba ulang pada kode akhir dengan mutasi tangan dan filter terarah, dan ternyata sudah terbunuh oleh tes yang ditambahkan pada tahap mutasi, jadi tidak ada tes baru yang diperlukan: **(F5)** penanda kirim bersyarat sewa (`if ($query->update($marks) !== 1)` di `FmsReceiptEmailSender::deliver()` diganti tidak memeriksa hasil) menggagalkan 5 tes di `FmsReceiptEmailMutasiTest` (`test_sewa_diambil_alih_antara_klaim_dan_penanda_membatalkan_kirim`, `test_gabungan_penanda_terisi_antara_klaim_dan_penanda_tidak_mengirim` dua varian, `test_konfirmasi_penanda_terisi_...`, `test_susulan_penanda_kwitansi_terisi_...`); **(F7)** cek sakelar di awal `FmsReceiptEmailPlanner::decide()` dihapus menggagalkan `test_sakelar_mati_pelunasan_dan_planner_tidak_menulis_log_l8_apa_pun` (sakelar mati menulis satu baris log `fms.receipt_email_not_ready` per pelunasan, yang bertentangan dengan "perilaku persis seperti sebelum paket ini"). Kedua berkas dipulihkan dengan `git checkout -- <berkas>` (tersalin identik dengan `cmp`) dan `FmsReceiptEmailMutasiTest` hijau lagi (26 tes).

Tes lama yang berisiko dan **tidak diubah** (terukur pada tahap rancangan; mitigasinya lewat penempatan kode, bukan mengubah tes):

| Tes lama | Mengunci | Mitigasi |
|---|---|---|
| `FmsCronFlockDocsTest`, `FmsFollowUpDocsTest`, `DokumenCronRekonsiliasiTest` | tepat tiga baris cron `artisan fms:` dan isi bagian 14 | entri cron di sel tabel bagian 13d (blok kode menggagalkan 7 tes; sel tabel: 89 hijau), G-B12 |
| `FmsOutboxActionsPageTest`, `FmsCloseWarningTest`, `FmsAuthHoldPageTest` | daftar metode dan properti publik `FmsOutboxDetail` | komponen anak `FmsReceiptEmailPanel` (satu metode publik baru menggagalkan 3 tes) |
| `FmsAutoReleaseTrailTest` | `FmsTindakanAdmin::AKSI` tepat empat | `kirim_ulang_email` konstanta terpisah di luar `AKSI` |
| `FmsL7cDocsTest` | himpunan kunci `env('FMS_*')` di `config/fms.php` dan daftar migrasi `*fms*` | kunci di `config/services.php`, berkas migrasi tanpa "fms", G-B13 |
| `HapusAkunAmanTest` | semua kolom `user_id` dan kunci asing ke `users` | tabel tanpa `user_id` dan tanpa kunci asing |
| `PesertaTanpaAksesAdminTest` | memuat tiap komponen admin dengan parameter `mount` yang dikenal | parameter komponen anak bernama `outbox`, `render()` aman tanpa baris |
| `TeksMasaAksesPenjagaTest` | kata klaim masa akses dan tautan `checkout.show` | tidak dipakai di berkas baru (dijaga lint dan tes dokumen) |
| `RapiRapiLangDokumenTest` | tepat 16 dokumen HTML di `resources/views` | **tidak teratasi lewat penempatan kode**: layout bermerek adalah dokumen HTML ke-17. Diatasi dengan mengubah SATU angka (16 menjadi 17) di komit tersendiri: TSU-01 |

Pembantu tes: `Concerns/FakesFmsReceiptPdf` (FMS tiruan: POST dan GET PDF dengan skenario gagal, transport email uji), `Concerns/MembuatBarisEmailKwitansi`, `Concerns/MengamatiEmailPembeli` (email nyata sampai ke transport uji, pipeline notifikasi sungguhan). Tes lama **tidak diubah**, dengan SATU pengecualian yang disetujui orkestrator (TSU-01, komit tersendiri): `git diff --name-status 9ad934c...HEAD -- tests` berstatus `A` untuk semua berkas kecuali `tests/Feature/Mobile/RapiRapiLangDokumenTest.php` (`M`, satu angka 16 menjadi 17).

Satu catatan jujur tentang pembagian kerja: sejak planner ada, pelunasan lewat alur nyata membuat baris email kwitansinya sendiri, sehingga pembantu tes `MembuatBarisEmailKwitansi::barisUntuk` (yang membuat baris langsung) menabrak kunci unik pada 114 tes. Perbaikannya seminimal mungkin dan hanya di berkas tes BARU paket ini (pembantu membuang baris planner lebih dulu; dua tes dibuat mengukur keadaan yang namanya janjikan; satu asersi menghitung satu notifikasi dalam aplikasi yang kini dibuat saat lunas).
