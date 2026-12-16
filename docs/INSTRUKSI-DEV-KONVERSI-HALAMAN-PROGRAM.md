# Instruksi Developer: Konversi Halaman Program (Paket E)

**Tanggal:** 15 Des 2026. Revisi 2, 16 Des 2026: menambah item J dan K dari laporan versi 2 (E0, E11–E15). Revisi 3, 16 Des 2026: dibagi menjadi 3 gelombang, E14 dipindah ke Gelombang 3.
**Pemilik:** CEO Trilogika Edutama
**Basis kode:** `main` @ `412bcce`. Versi ini sudah live di produksi (dicek 15 Des: `version.txt` = `412bcce`, header keamanan D6 aktif, CSS `app-Cz4LxOc0.css`).
**Sumber:** "Laporan redesain & perbaikan konversi — halaman program LMS" versi 2 (15 Des 2026, dengan item J lengkap dan K) dan [kanvas desain](https://claude.ai/artifact/UzR218BEYQeqPMZnuQMZcv). Dokumen ini **menggantikan bagian spesifikasi teknis** laporan tersebut. Bila keduanya berbeda, ikuti dokumen ini; setiap perbedaan diberi alasan.

**Posisi produk (dari item K laporan):** LMS menjual **E-Learning Mandiri** (video, modul, kuis; tanpa sesi live; Rp 299.000; sertifikat penyelesaian LMS). **Pelatihan & Sertifikasi BNSP** (sesi live, Sertifikat Kompetensi BNSP, gelar CPT) dijual di **web utama**, bukan di LMS. Semua halaman, email, dan sertifikat LMS harus konsisten dengan pemisahan ini.

## 0. Tujuan dan aturan main

**Tujuan:** pengunjung dari iklan bisa membeli program dari halaman program sampai lunas **tanpa login/daftar terpisah dan tanpa WhatsApp**, dan setiap pembelian tercatat di Meta dan Google supaya iklan bisa dioptimasi ke pembelian.

Aturan yang berlaku untuk semua PR di paket ini (sama dengan Paket D):

1. Satu PR per item (E1, E2, ...), dibuat dari `main` terbaru. Jangan menumpuk item dalam satu PR.
2. **Jangan mengubah perilaku kode uang D3** (`CheckoutService::applyGatewayStatus`, `applyOldCodePayment`, buku kode `transaction_codes`, penguncian baris, `needs_review_at`) kecuali disebut eksplisit di sini. Semua test D3 yang ada harus tetap hijau tanpa diubah.
3. Setiap PR menambah test, dan `php artisan test` penuh harus hijau. Auditor menjalankan CI lokal sebelum merge (CI GitHub belum aktif).
4. Migrasi hanya **aditif** (tabel/kolom baru, nullable atau berdefault). **Kolom ENUM `transactions.status` tidak diubah.**
5. Tidak ada rahasia di repo. ID pixel, token CAPI, dan ID Google masuk `.env` (contoh kosong di `.env.example`).
6. Antarmuka berbahasa Indonesia, **mobile-first** (uji di 390 px lebih dulu).

## 1. Gelombang, item, dan urutan

Paket E dikerjakan dalam **3 gelombang development** (ditambah Gelombang 0 untuk konten tanpa developer). Dasar pembagiannya:

1. **Satu gelombang = satu deploy** ke produksi, dengan checklist rilis sendiri seperti Paket D. Deploy cPanel masih manual, jadi jumlahnya dibatasi.
2. **Setiap gelombang menghasilkan sesuatu yang langsung dipakai bisnis** begitu live.
3. **Pekerjaan yang menunggu pihak luar** (vendor finance) ditaruh di gelombang terakhir supaya tidak menahan gelombang lain.

Di dalam satu gelombang tetap **satu PR per item**. Auditor menjalankan CI lokal dan mengaudit setiap PR sebelum merge. Deploy dilakukan setelah semua item gelombang itu masuk `main`.

### Gelombang 0 — Hari ini, tanpa developer

| Item | Isi | Pelaksana |
|---|---|---|
| E0 (konten) | Ganti klaim BNSP/CPT/JPL/sesi live di halaman e-learning lewat admin (bagian 1A) | Tim konten |

### Gelombang 1 — Siap iklan (±9–11 hari developer)

**Hasil:** iklan bisa dijalankan dan dioptimasi ke pembelian. **Iklan boleh diarahkan ke website setelah gelombang ini live dan lolos bagian 9 (QA).**

| Urut | Item | Isi | Estimasi | Bergantung pada |
|---|---|---|---|---|
| 1 | **E0** (dev) | Pengalihan 301 slug lama | 0,5 hari | — |
| 2 | **E4** | Tombol beli selalu terlihat (kartu sticky + bar bawah ponsel) | 1 hari | — |
| 3 | **E11** | Blok perbandingan "E-Learning atau Program Sertifikasi BNSP?" + field tautan web utama | 1 hari | — |
| 4 | **E1** | Checkout tamu dengan akun otomatis + persetujuan "e-learning mandiri" | 3–4 hari | — |
| 5 | **E2** | Persetujuan cookie + Meta Pixel + Conversions API | 3 hari | E1 (event `Lead`) |
| 6 | **E3** | Google Tag: GA4 + Google Ads | 1 hari | E2 (banner persetujuan yang sama) |

E0, E4, dan E11 bisa dikerjakan paralel dengan E1. Yang ditunggu dari pemilik: ID Meta/Google dan teks kebijakan privasi (hanya untuk mengaktifkan E2/E3; kodenya bisa di-deploy dengan `.env` kosong).

### Gelombang 2 — Konversi dan kepercayaan (±12–15 hari developer)

**Hasil:** halaman lebih meyakinkan, sertifikat tidak lagi bisa disalahpahami sebagai sertifikat BNSP, dan alumni e-learning diarahkan ke program BNSP. Dikerjakan sambil iklan Gelombang 1 mengumpulkan baseline 14 hari.

| Urut | Item | Isi | Estimasi | Bergantung pada |
|---|---|---|---|---|
| 1 | **E5** | Field konten program di admin: fasilitator, testimoni, FAQ, catatan harga | 2–3 hari | — |
| 2 | **E7** | "Invoice" → "Bukti Pembayaran", data perusahaan + NPWP, email ke finance, ekspor CSV | 1–2 hari | E1 |
| 3 | **E12** | Sertifikat e-learning: predikat baru, halaman 2 "Course Content", validasi, post-test e-learning tanpa batas | 3–4 hari | — |
| 4 | **E6** | Template baru `courses/show` (Opsi C + blok 3 jalur) | 3–5 hari | E1, E4, E5, E11 |
| 5 | **E13** | Halaman jembatan + kode alumni (sisi LMS) + "Kabari saya" | 2–3 hari | E11, E12 |

Tidak menunggu pihak luar. Validasi kode alumni di checkout **web utama** (E13 butir 3) dijadwalkan terpisah dengan tim web utama. Sampai siap, admin web utama memvalidasi lewat API/halaman admin LMS.

### Gelombang 3 — Finance dan optimasi (±10–13 hari developer)

**Hasil:** invoice resmi B2B tersinkron otomatis, pembeli korporat bisa bayar belakangan, plus optimasi yang dipilih berdasarkan data iklan Gelombang 1.

| Urut | Item | Isi | Estimasi | Bergantung pada |
|---|---|---|---|---|
| 1 | **E14** | Integrasi API sistem finance (alur 1: transaksi Midtrans lunas) | 5–7 hari | E7 + **dokumentasi dan sandbox vendor** |
| 2 | **E15** | Metode "Invoice perusahaan" (bayar belakangan, alur 2) | 2–3 hari | E14 |
| 3 | **E8** | Kartu 3 jalur + form In-House | 1 hari | E6, E11 |
| 4 | **E9** | Hitung mundur batch/promo dan sisa kursi dari data admin | 1 hari | E5 |
| 5 | **E10** | Pengingat checkout yang ditinggalkan (email) | 1–2 hari | E1 |

Kerangka E14 (kontrak `FinanceGateway`, tabel, adapter palsu, bagian 8.8) boleh dibangun lebih awal, tetapi **tidak di-deploy** sebelum adapter vendor selesai dan lolos uji sandbox. Bila dokumentasi vendor terlambat, E8–E10 dirilis lebih dulu sebagai Gelombang 3a, dan E14–E15 menyusul sebagai 3b. Urutan E8–E10 boleh diubah pemilik berdasarkan data baseline.

### Perkiraan linimasa (1 developer, belum termasuk waktu audit)

```
Minggu 1–2   Gelombang 1: develop → audit → deploy → QA di HP nyata → IKLAN JALAN
Minggu 3–5   Gelombang 2: develop (iklan mengumpulkan baseline 14 hari)
Minggu 6     Deploy Gelombang 2
Minggu 6–8   Gelombang 3: E14 mulai begitu dokumentasi finance diterima
```

Yang **tidak** dikerjakan di paket ini (keputusan sudah diambil, jangan dibangun):

- Layar pilih metode bayar dan layar Virtual Account buatan sendiri (layar 3–4 kanvas). **Midtrans Snap tetap dipakai** untuk memilih metode dan menampilkan nomor VA. Alasan: layar itu butuh Midtrans Core API (simpan nomor VA, kedaluwarsa, uji ulang D3 dan D11). Itu proyek terpisah.
- Status transaksi baru `awaiting_invoice` di kolom ENUM `status`. Diganti kolom penanda di E15 (alasan di sana).
- Banyak harga dalam satu kursus (mengubah hitungan nominal di `CheckoutService`). Program Sertifikasi BNSP dijual di web utama, jadi tidak perlu (E8).
- Pengingat lewat WhatsApp (butuh layanan WA API berbayar, belum diputuskan).
- *Magic link* untuk email yang sudah terdaftar. Diganti tombol masuk yang kembali ke checkout (E1 butir 5).

## 1A. E0 — Konten jujur dan pengalihan slug lama (Gelombang 0 + 1)

### Konten (tim konten lewat admin, tanpa developer)

Dicek 16 Des di halaman live `/courses/professional-trainer`. Bagian "Apa yang Anda dapatkan?" dan tujuan pembelajaran masih menjanjikan hal yang **tidak** diterima pembeli e-learning:

- "Sertifikat Kompetensi Nasional dari BNSP … dan Sertifikat Pelatihan Resmi 16 JPL" (sertifikat LMS tidak memuat JPL)
- "Hak untuk menyandang gelar non-akademik CPT"
- "Pelatihan dibimbing langsung oleh Master Trainer BNSP"
- "Pin Trainer by BNSP serta gratis ongkos kirim sertifikat"
- "Pendampingan alumni seumur hidup"

Ganti dengan isi yang benar-benar diterima pembeli e-learning (akses materi, kuis, sertifikat penyelesaian LMS ber-QR), plus satu kalimat: "Program ini adalah e-learning mandiri. Sertifikasi BNSP dan gelar CPT tersedia di program terpisah di [web utama]." Lakukan **sebelum** iklan apa pun diarahkan ke LMS. Klaim yang tidak sesuai berisiko komplain, permintaan refund, dan iklan ditolak Meta. Cek juga program lain (`master-trainer`, `food-production-skema-chef`) dengan kacamata yang sama.

### Pengalihan slug lama (developer, 0,5 hari)

URL `/courses/professional-trainer-tot-level-4` (dipakai di laporan dan mungkin di materi promosi) sekarang **404**, karena slug kursus diganti menjadi `professional-trainer`. Setiap penggantian slug memutus tautan iklan, QR, dan postingan lama.

1. Tabel `course_slug_redirects` (`old_slug` unik, `course_id`). Isi otomatis saat admin mengubah slug kursus (observer), dan isi manual sekali untuk `professional-trainer-tot-level-4`.
2. Bila `/courses/{slug}` tidak menemukan kursus tetapi slug ada di tabel itu, kirim **301** ke slug baru dengan query string (UTM, promo) utuh.
3. Test: ganti slug → URL lama 301 ke URL baru dengan UTM utuh.

## 2. E1 — Checkout tamu dengan akun otomatis (Gelombang 1)

### Keadaan sekarang

- `routes/web.php`: `checkout.show`, `checkout.bundle`, `checkout.success`, dan `promo.validate` ada di grup `middleware('auth')`.
- `resources/views/courses/show.blade.php`: tamu yang klik **Beli Sekarang** (baris ±76) **dan** **Gunakan Promo Ini** di kartu promo (baris ±220) dibuka modal `auth-modal`. Keduanya harus diganti.
- Alur "buat akun + kirim tautan atur kata sandi" **sudah ada dan teruji** di `app/Http/Controllers/Api/EnrollmentApiController.php` (pembuatan user dengan kata sandi acak, penanganan `UniqueConstraintViolationException` dengan `sharedLock`, role `student`, `QueuedResetPassword` dengan subjek "Atur Kata Sandi Akun Baru"). **Pindahkan logika itu ke satu service bersama** (mis. `App\Services\GuestAccountService`) dan pakai dari API maupun checkout tamu. Jangan menyalin-tempel.

### Perilaku yang diminta

1. **Tombol beli untuk tamu** mengarah ke `GET /checkout/{course:slug}` (rute yang sama dengan pengguna login). Parameter `?promo=` dan UTM ikut di URL.
2. **`GET /checkout/{course}` boleh diakses tamu.** Tamu melihat form 3 isian, sedangkan pengguna login langsung masuk alur yang sekarang (tanpa perubahan).
   - **Nama lengkap** (label: "Nama lengkap untuk sertifikat"), wajib, 3–100 karakter.
   - **Email**, wajib, `type="email"`, validasi `email:rfc`.
   - **Nomor WhatsApp**, wajib, `type="tel"` `inputmode="tel"`, dinormalkan ke format `62…` (terima `08…`, `+62…`, `62…`; 10–15 digit).
   - **Kotak centang wajib (item K3 laporan):** "Saya paham ini e-learning mandiri tanpa sesi live, terpisah dari program Sertifikasi BNSP." Berlaku juga untuk pengguna yang sudah login (dicentang sekali per transaksi). Simpan waktunya di transaksi (kolom aditif `transactions.elearning_ack_at`) sebagai bukti bila ada sengketa. Teks diambil dari config supaya bisa diubah tanpa deploy view.
   - Ukuran huruf isian minimal 16 px (iOS tidak memperbesar layar). Ringkasan pesanan (judul, harga, promo bila ada) terlihat di layar yang sama.
3. **`POST /checkout/{course}/tamu`** (nama rute bebas):
   - **Email belum terdaftar:** buat user lewat service bersama, isi `users.phone`, login-kan, lalu lanjutkan ke `CheckoutService::findOrCreateCourseTransaction()` seperti pengguna login. Email atur kata sandi dikirim **setelah** transaksi DB commit.
   - **Email sudah terdaftar:** **jangan** membuat akun dan **jangan** me-login-kan. Tampilkan "Email ini sudah punya akun. Masuk untuk melanjutkan pembayaran." dengan tombol **Masuk**. Tombol itu membuka halaman login dengan email terisi dan `intended` = URL checkout ini (termasuk promo/UTM), sehingga setelah login pembeli kembali ke checkout. Sertakan tautan "Lupa kata sandi?".
   - Pesan untuk email terdaftar harus sama untuk akun aktif maupun akun tanpa kata sandi. Jangan membocorkan detail akun lain selain "sudah punya akun".
4. **Kursus gratis** (harga 0) memakai alur tamu yang sama, lalu `handleFreeEnrollment`.
5. **Promo untuk tamu:** isian promo di halaman checkout tetap bekerja setelah akun dibuat. `POST /promo/validate` tetap di grup `auth` (pada titik itu pembeli sudah login).
6. **UTM dan promo terbawa:** simpan `utm_source`, `utm_medium`, `utm_campaign`, `utm_content`, `utm_term`, `fbclid`, `gclid` ke session saat halaman program dibuka, lalu ke transaksi saat dibuat. Migrasi aditif: kolom JSON nullable `transactions.attribution` (atau tabel terpisah). Isinya dipakai E2/E3 dan untuk laporan.
7. **Proteksi:**
   - Rate limit `POST` tamu: 5 per menit per IP dan 3 per jam per email.
   - Honeypot (isian tersembunyi) + batas waktu minimal pengisian form (mis. < 2 detik = tolak diam-diam).
   - reCAPTCHA **tidak** dipasang di v1 (menambah gesekan dan skrip pihak ketiga). Pertimbangkan bila ada serangan.
8. **Layar sukses / menunggu bayar** menampilkan email tujuan dengan jelas: "Tautan atur kata sandi dikirim ke **nama@contoh.com**. Salah email? Hubungi admin." Ini mencegah kursus jatuh ke orang lain karena salah ketik email.
9. **Admin** bisa mengganti email user dari panel Users (pastikan fitur ini ada dan tercatat log), untuk kasus salah ketik.
10. **Akun tamu yang tidak pernah bayar:** buat perintah `users:prune-guest --dry-run` yang menghapus akun yang dibuat lewat checkout tamu, berumur > 30 hari, tanpa transaksi `paid`, tanpa enrollment, dan tanpa login setelah dibuat. Tambahkan kolom penanda aditif (mis. `users.created_via` = `guest_checkout`). Perintah ini **tidak** dijadwalkan otomatis; pemilik yang memutuskan.

### Hal yang wajib diperhatikan

- **Antrean email produksi:** worker hanya memproses 1 job per menit (±30 email per jam, `docs/ops/CRON-CPANEL.md`). Email atur kata sandi dikirim lewat antrean, sementara token reset kedaluwarsa 60 menit dan `QueuedResetPassword::shouldSend` membuang email yang terlambat **tanpa jejak**. Untuk akun dari checkout tamu, buat token dengan masa berlaku 24 jam (broker terpisah di `config/auth.php`, mis. `guest_checkout` dengan `expire` 1440), **atau** kirim email itu secara sinkron. Pilih salah satu dan tulis alasannya di PR.
- **Pembeli tetap bisa belajar tanpa menunggu email:** ia sudah login di sesi pembelian, jadi setelah lunas tombol "Mulai Belajar" langsung membuka kelas. Email atur kata sandi hanya untuk login berikutnya.
- **Midtrans D11:** checkout tamu melewati `MidtransConfigCheck` yang sama. Tidak boleh ada jalur yang melewatinya.

### Selesai bila (E1)

- [ ] Dari halaman program (tamu, ponsel) sampai popup Midtrans Snap: **maksimal 2 layar** (halaman program → form tamu → Snap).
- [ ] Email terdaftar: tidak ada akun ganda, tidak ada login otomatis, dan setelah login pembeli kembali ke checkout dengan promo/UTM utuh.
- [ ] Klik ganda / dua tab dengan email baru yang sama tidak membuat dua akun (test konkuren atau test `UniqueConstraintViolationException`).
- [ ] Email atur kata sandi diterima dan berfungsi walau antrean sedang menumpuk (test dengan waktu disimulasikan > 60 menit).
- [ ] UTM, `fbclid`, `gclid`, dan promo tersimpan di transaksi.
- [ ] Transaksi tidak bisa dibuat tanpa centang "e-learning mandiri", dan `elearning_ack_at` terisi (test, termasuk pengguna login dan bundle).
- [ ] Rate limit dan honeypot teruji.
- [ ] `EnrollmentApiController` memakai service bersama dan semua test API enroll tetap hijau.
- [ ] Semua test D3 dan D11 hijau tanpa diubah.

## 3. E2 — Persetujuan cookie + Meta Pixel + Conversions API (Gelombang 1)

### 3.1 Persetujuan (wajib, satu PR dengan pixel)

Mengirim email dan nomor telepon (walau di-hash) ke Meta/Google adalah pemrosesan data pribadi menurut UU PDP No. 27/2022. Pixel **tidak** dimuat sebelum pengunjung setuju.

1. Banner sederhana di bawah layar: "Kami memakai cookie untuk mengukur iklan dan meningkatkan layanan. [Setuju] [Tolak] [Kebijakan privasi]". Pilihan disimpan di cookie pihak pertama selama 180 hari.
2. **Sebelum setuju / bila menolak:** tidak ada skrip Meta atau Google yang dimuat, dan CAPI tidak mengirim data pencocokan (email/telepon/nama/fbp/fbc) untuk pembeli itu. Simpan status persetujuan di transaksi saat transaksi dibuat (kolom aditif, mis. `transactions.marketing_consent` boolean nullable).
3. Banner tidak boleh menutupi bar beli E4 (tumpuk di atasnya atau muncul sebagai lembar bawah yang bisa ditutup).
4. Halaman kebijakan privasi diperbarui (teksnya disediakan pemilik; developer hanya menyiapkan rutenya bila belum ada).

### 3.2 Pixel (browser)

1. Skrip Meta Pixel dimuat di layout publik `resources/views/layouts/symposium.blade.php` **dan** layout halaman checkout/pembayaran, hanya bila ada persetujuan **dan** `META_PIXEL_ID` terisi. `.env` kosong = tidak ada skrip (aman untuk lokal/staging).
2. Event browser:

| Event | Kapan | Parameter |
|---|---|---|
| `PageView` | Setiap halaman publik | — |
| `ViewContent` | Halaman program dibuka | `content_ids: [course.id]`, `content_name`, `content_type: 'product'`, `value` (harga tampil), `currency: 'IDR'` |
| `InitiateCheckout` | Klik tombol beli/daftar | `content_ids`, `value`, `currency` |
| `Lead` | Form tamu E1 berhasil (akun dibuat atau pembeli login) | `content_ids`; `event_id` sama dengan CAPI |
| `AddPaymentInfo` | Popup Snap dibuka | `content_ids`, `value` (setelah promo), `currency` |
| `Contact` | Klik tautan WhatsApp | — |

3. **`Purchase` tidak dikirim dari browser.** Hanya dari server (3.3), supaya tidak dobel dan tidak bergantung pada pembeli membuka halaman sukses.

### 3.3 Conversions API (server)

1. Token di `.env` (`META_CAPI_TOKEN`), plus `META_PIXEL_ID` dan opsional `META_TEST_EVENT_CODE` (hanya untuk Test Events).
2. **Titik kirim `Purchase`:** saat transaksi **berubah** menjadi `paid`, di tempat yang sama dengan `sendPaymentNotifications()` dipanggil, yaitu tepat sekali per transaksi, setelah commit. Berlaku untuk webhook, tombol Sync admin, halaman sukses, dan `transactions:reconcile --execute`. Jangan memanggil dari dalam transaksi DB.
3. **Jangan masuk antrean email.** Antrean `default` FIFO dengan 1 job per menit (bagian 2). Kirim dengan `dispatch(...)->afterResponse()` (webhook tetap dijawab cepat) dengan timeout HTTP 5 detik dan tanpa retry yang memblokir. Bila gagal, tulis satu baris log `meta.capi_failed` (kode transaksi + kelas galat, tanpa data pribadi) dan simpan penanda di transaksi supaya bisa dikirim ulang lewat perintah `meta:capi-resend --dry-run`.
4. **Parameter `Purchase`:**
   - `event_id` = `purchase-{transaction.code}`
   - `event_time` = waktu lunas
   - `action_source: 'website'`, `event_source_url` = URL halaman program
   - `custom_data`: `value` = nominal yang benar-benar dibayar (rupiah, setelah promo), `currency: 'IDR'`, `content_ids`, `order_id` = kode transaksi
   - `user_data` (hanya bila `marketing_consent` = true): `em`, `ph` (format 62…), `fn`/`ln` di-hash SHA-256 setelah dinormalkan (huruf kecil, tanpa spasi). Lalu `fbp`/`fbc` dari cookie saat transaksi dibuat (simpan di `transactions.attribution`), `client_ip_address`, dan `client_user_agent` dari request pembuatan transaksi.
5. **Jangan kirim `Purchase` untuk:**
   - transaksi Rp 0 (promo 100% / kursus gratis);
   - transaksi bertanda **perlu tinjauan** (`needs_review_at`) atau pembayaran ganda D3;
   - bundle dan kursus sama-sama boleh, dengan `content_ids` berisi ID bundle.
6. **`Lead` dari server** juga dikirim (CAPI) dengan `event_id` yang sama dengan browser, supaya terdeduplikasi.

### Selesai bila (E2)

- [ ] Tanpa persetujuan: tidak ada request ke `facebook.net`/`facebook.com` di tab Network, dan CAPI tanpa `user_data` pribadi.
- [ ] Meta Events Manager → Test Events menerima `ViewContent`, `InitiateCheckout`, `Lead`, `AddPaymentInfo` (browser) serta `Lead` dan `Purchase` (server), dan `Lead` ditandai terdeduplikasi.
- [ ] `Purchase` terkirim **satu kali** walau webhook datang 3 kali dan admin menekan Sync (test).
- [ ] Nilai `Purchase` = nominal dibayar setelah promo (test dengan promo).
- [ ] Transaksi Rp 0 dan transaksi perlu tinjauan tidak mengirim `Purchase` (test).
- [ ] Waktu jawab webhook tidak bertambah saat Meta lambat/mati (test dengan `Http::fake` timeout).
- [ ] Antrean `jobs` tidak bertambah karena CAPI (test).

## 4. E3 — Google Tag: GA4 + Google Ads (Gelombang 1)

1. `gtag.js` dimuat dengan aturan persetujuan yang sama dengan E2. ID di `.env`: `GA4_MEASUREMENT_ID`, `GOOGLE_ADS_ID`, `GOOGLE_ADS_PURCHASE_LABEL`. Kosong = tidak ada skrip.
2. Event GA4: `view_item`, `begin_checkout`, `generate_lead`, `add_payment_info`, `purchase`.
3. `purchase` dikirim dengan `transaction_id` = kode transaksi. Karena pembeli sering tidak kembali ke halaman sukses, kirim `purchase` dari **server** lewat GA4 Measurement Protocol (`GA4_API_SECRET` di `.env`) di titik yang sama dengan CAPI E2, memakai `client_id` dari cookie `_ga` yang disimpan saat transaksi dibuat. Konversi Google Ads diimpor dari GA4 (`purchase` ditandai sebagai *key event*) supaya tidak ada dua sumber.
4. Bila tim memilih Google Tag Manager, satu kontainer boleh memuat Pixel dan GA4 sekaligus, **asalkan** aturan persetujuan dan larangan `Purchase` dari browser tetap berlaku. Tulis pilihannya di PR.

### Selesai bila (E3)

- [ ] GA4 DebugView menerima kelima event, dan `purchase` tidak dobel untuk satu `transaction_id`.
- [ ] `purchase` tercatat sebagai konversi di Google Ads (diverifikasi pemilik di akun Ads).

## 5. E4 — Tombol beli selalu terlihat (Gelombang 1)

1. **Desktop (≥ 1024 px):** kartu harga di sisi kanan hero menjadi `position: sticky; top: <tinggi navbar + 16px>` sepanjang konten utama.
2. **Ponsel (< 1024 px):** bar bawah `position: fixed; bottom: 0` berisi harga (setelah promo bila ada) + tombol beli, tinggi minimal 56 px, `padding-bottom: env(safe-area-inset-bottom)`. Bar muncul setelah tombol beli hero keluar layar (IntersectionObserver), dan disembunyikan saat footer terlihat.
3. Tambahkan ruang bawah setinggi bar supaya konten terakhir tidak tertutup.
4. Tombol beli kedua di blok penutup halaman.
5. Semua tombol beli (hero, kartu sticky, bar bawah, penutup, kartu promo) memakai satu komponen Blade yang sama dan memicu `InitiateCheckout` E2.
6. Peserta yang sudah terdaftar melihat "Lanjutkan Belajar" di semua posisi itu, bukan tombol beli.

### Selesai bila (E4)

- [ ] Di 390×844: setelah hero digulir, bar bawah muncul dan tidak menutupi isi terakhir maupun banner persetujuan.
- [ ] Tidak ada pergeseran tata letak saat bar muncul (CLS < 0,1).

## 6. E5 — Konten program di admin (Gelombang 2)

Semua konten ini diisi admin per program, tanpa developer. Bila kosong, bagian di halaman **disembunyikan rapi** (tidak ada judul tanpa isi).

1. **Kolom aditif di `courses`** (semua nullable):
   - `headline` (string, judul berbasis hasil)
   - `target_audience` (JSON daftar)
   - `requirements` (JSON daftar)
   - `includes` (JSON daftar "Yang Anda dapatkan")
   - `price_compare` (decimal, harga coret)
   - `price_note` (string, mis. "Belum termasuk biaya uji kompetensi BNSP")
   - `intro_video_url` (YouTube; validasi memakai `App\Rules\YoutubeUrl` yang sudah ada)
   - `next_batch_at` (datetime) dan `seats_left` (unsigned int), dipakai E9
2. **FAQ:** tabel `course_faqs` (`course_id`, `question`, `answer`, `sort_order`, `is_active`). Jawaban teks biasa, atau HTML yang dibersihkan lewat `App\Support\RichText` yang sudah ada. Jangan `{!! !!}` mentah.
3. **Testimoni:** tabel `course_testimonials` (`course_id`, `name`, `role_org`, `quote`, `photo_path`, `sort_order`, `is_active`). Foto diunggah lewat admin, gambar saja (jpg/png/webp, maks 1 MB), disimpan di disk publik, dan ditampilkan dengan `loading="lazy"`. Komponen `x-testimonial` boleh dipakai ulang.
4. **Fasilitator:** dari relasi `instructor_id` yang sudah ada. Tambahkan isian profil instruktur bila belum ada: foto, gelar, dan ringkasan pengalaman (kolom aditif di `users` atau tabel `instructor_profiles`).
5. **Form admin** di `Admin/CourseEdit`, termasuk urut ulang FAQ/testimoni. Hanya role admin (pakai `RequiresAdmin`).
6. **JSON-LD** schema.org `Course` (+ `Offer` dengan harga IDR) dan `FAQPage` (hanya bila ada FAQ aktif) di halaman program.
7. `long_description` tetap ditampilkan sebagai cadangan untuk program yang belum diisi field baru.

### Selesai bila (E5)

- [ ] Semua field bisa diisi, diubah, dan dikosongkan dari admin, dan halaman tetap rapi saat kosong.
- [ ] Test: pengguna non-admin tidak bisa mengubah konten (403), dan isi FAQ/testimoni di-escape (tidak ada XSS).

## 7. E6 — Template baru `courses/show` (Gelombang 2)

1. Ikuti **Opsi C** di kanvas (form di hero) **ditambah blok 3 jalur dari Opsi B** (E-Learning di sini, Sertifikasi BNSP ke web utama, In-House; isi kartu dari E8) dan blok perbandingan E11. Versi desktop dan mobile.
2. **Form di hero = form tamu E1** (komponen yang sama, bukan salinan). Bagi pengguna login, hero menampilkan tombol beli biasa.
3. Urutan section:
   1. hero (headline, 3 poin bukti, harga + `price_note`, form/tombol);
   2. untuk siapa;
   3. sebelum vs sesudah (dari `includes`/konten admin);
   4. tiga jalur (E8, bila ada) dan blok perbandingan E-Learning vs Sertifikasi BNSP (E11);
   5. yang didapat + video;
   6. silabus ringkas (3 modul pertama + tombol "Lihat N modul lainnya");
   7. fasilitator;
   8. testimoni (kartu geser horizontal di ponsel);
   9. FAQ;
   10. penutup + tombol beli + tautan teks WhatsApp.
4. Perbaiki hierarki judul: judul section memakai ukuran yang lebih besar dari teks isi (sekarang "Silabus Materi" `text-base`).
5. Warna dari `tailwind.config.js` (primary `#8C1C1C`, secondary `#102C46`). **Setelah mengubah view: `composer install`, `php artisan view:clear`, `npm ci`, `npm run build`, lalu commit `public/build`** (lihat `docs/INSTRUKSI-DEV-PERBAIKAN-CSS-RILIS-PAKET-D.md`).
6. **Kecepatan:**
   - gambar di bawah layar pertama `loading="lazy"`, format WebP bila memungkinkan;
   - video YouTube dimuat sebagai thumbnail yang baru memuat iframe saat diklik (pola `resources/js/lesson-video.js`);
   - jangan memuat skrip Snap di halaman program, hanya di checkout.
7. **Semua halaman program lain** tetap tampil benar dengan template baru (uji minimal 3 program dengan isi berbeda, termasuk yang field barunya kosong).
8. **WhatsApp:** halaman program live tidak memakai tombol mengambang (dicek 15 Des; hanya tautan di footer `components/frontend/footer.blade.php`, nomor `6285701246319`). Tambahkan tautan teks "Masih ragu? Tanya admin" di bawah FAQ, dengan nomor dari config (`.env` `ADMIN_WHATSAPP`, bukan ditulis di view). Ganti juga placeholder `6281234567890` di `components/footer.blade.php` dan `components/floating-whatsapp.blade.php` dengan nilai config yang sama.

### Selesai bila (E6)

- [ ] Lighthouse mobile halaman ToT: Performance ≥ 80, LCP < 2,5 detik, CLS < 0,1.
- [ ] Layar pertama 390×844 memuat judul, harga, dan form/tombol beli.
- [ ] Target sentuh ≥ 44×44 px.

## 8. Item lainnya

### 8.1 E7 — Bukti pembayaran dan data perusahaan (Gelombang 2)

1. Ganti istilah "Invoice" menjadi **"Bukti Pembayaran"** di email (`resources/views/emails/invoice.blade.php`, `app/Notifications/PaymentInvoiceNotification.php`), layar sukses, dan PDF unduhan. LMS **tidak** menerbitkan nomor invoice. Sistem finance satu-satunya penerbit invoice resmi.
2. Di checkout, bagian lipat "Dibayar oleh perusahaan?" berisi **nama perusahaan**, **NPWP** (15 atau 16 digit), **alamat perusahaan**, dan **email penagihan**. Simpan di transaksi (kolom aditif `invoice_requested` boolean, `company_name`, `company_npwp`, `company_address`, `billing_email`), bukan di profil.
3. **Sampai E14 live:** bila diisi, setelah lunas kirim satu email terstruktur ke `.env` `FINANCE_EMAIL` berisi kode transaksi, tanggal, nama, email, data perusahaan, nominal, promo, dan metode. Kirim lewat antrean (bukan email waktu-kritis). Setelah E14 live, email ini diganti sinkronisasi API (atau tetap dikirim sebagai cadangan bila sinkronisasi gagal, pilih di PR E14).
4. Layar sukses menampilkan "Invoice resmi dikirim tim finance maks. 1×24 jam kerja" hanya bila `invoice_requested`.
5. Ekspor CSV di admin Pembayaran: kode, tanggal, nama, email, perusahaan, NPWP, nominal, promo, metode, status, status finance (setelah E14), dan UTM. Filter rentang tanggal. Hanya admin.

### 8.2 E8 — Kartu 3 jalur (Gelombang 3)

Program Sertifikasi BNSP dijual di **web utama**, jadi LMS tidak perlu banyak harga per kursus.

1. Tiga kartu di halaman program:
   - **E-Learning Mandiri** (beli di sini): harga kursus, tombol beli LMS.
   - **Pelatihan & Sertifikasi BNSP**: harga dari field admin (`certification_price_label`, teks bebas, mis. "Mulai Rp …"), tombol ke `related_certification_url` (E11) dengan UTM `utm_source=lms&utm_medium=program_page&utm_campaign=<slug>`.
   - **In-House**: membuka form permintaan (nama, instansi, jumlah peserta, WhatsApp, email). Simpan di tabel `inhouse_requests` dan kirim ke `.env` `SALES_EMAIL`. Picu event `Lead` (tanpa `Purchase`). Rate limit + honeypot seperti E1.
2. Kartu BNSP dan In-House disembunyikan bila field-nya kosong.

### 8.3 E9 — Urgensi nyata (Gelombang 3)

Hitung mundur (batch atau periode promo) dan sisa kursi hanya tampil bila diisi admin: `next_batch_at` / akhir promo (pakai `promo_codes.end_date` yang sudah ada untuk promo) dan `seats_left`. Tidak ada angka buatan, acak, atau yang di-reset otomatis. Setelah tanggalnya lewat, elemen hilang sendiri.

### 8.4 E10 — Pengingat checkout ditinggalkan, lewat email (Gelombang 3)

1. Perintah `checkout:remind-abandoned --dry-run` untuk transaksi `pending` 1 jam dan 24 jam setelah dibuat, yang belum dibayar, tidak bertanda tinjauan, bukan invoice perusahaan (E15), dan belum pernah diingatkan untuk tahap itu.
2. Ikuti pola `notifications:send-reminders` D1: batas per eksekusi, jeda antar email (`REMINDER_SPACING_SECONDS`), dan idempoten. Jangan menjadwalkan cron di PR. Pemilik yang memasangnya.

### 8.5 E11 — Pemisahan E-Learning dan Sertifikasi BNSP di halaman (Gelombang 1)

1. **Field admin per kursus** (kolom aditif di `courses`):
   - `related_certification_url` (URL program di web utama, divalidasi `https://` dan domain `trilogikaedutama.id`);
   - `certification_price_label` (dipakai E8);
   - `alumni_discount_percent` (0–50, dipakai E13).
2. **Blok perbandingan** "E-Learning atau Program Sertifikasi BNSP?" di setiap halaman program yang `related_certification_url`-nya terisi, desktop dan mobile. Isi tabel (format, jadwal, hasil, harga, tempat beli) mengikuti tabel item K laporan; teks statis dari view, harga dari field kursus. Tombol ke web utama memakai UTM seperti E8.
3. **Email dan layar sukses** pembelian e-learning menyebut "E-Learning Mandiri" pada nama produk.
4. Tidak ada teks di LMS (view, email, sertifikat) yang menjanjikan Sertifikat Kompetensi BNSP, gelar CPT, atau sesi live untuk produk e-learning. Tambah test yang memindai view/email untuk frasa itu (daftar frasa di config), kecuali di blok perbandingan.

### 8.6 E12 — Revisi sertifikat e-learning (Gelombang 2)

**Keadaan sekarang (dicek di kode):**
- Templat `resources/views/livewire/certificate/show.blade.php` (Html2Pdf, A4 lanskap): "For Successfully Completing a Course with the Title of", predikat dari kolom `certificates.grade`, tanpa JPL.
- Predikat dihitung `CourseGrade::determineGrade()`: ≥ 90 **"Kompeten"**, ≥ 80 Sangat Baik, ≥ 70 Baik, ≥ 60 Cukup, selain itu "Tidak Kompeten".
- Sertifikat terbit bila materi selesai, post-test lulus, dan nilai akhir ≥ `courses.passing_grade` (bawaan 60). Predikat **disalin** ke `certificates.grade` saat terbit, jadi sertifikat lama tidak ikut berubah.
- PDF di-cache sejak D2 (`certificates.pdf_path`).

**Perubahan:**
1. `CourseGrade::determineGrade()`: **Very Good** (85–100), **Good** (70–84), **Sufficient** (60–69), dan di bawah 60 tidak ada predikat kelulusan (tampil "Belum memenuhi"). "Kompeten" dihapus dari semua tempat, termasuk warna badge `getGradeBadgeColorAttribute` dan tampilan admin `CourseGradeViewer`.
2. **Sertifikat lama tetap sah dan tidak diubah**:
   - jangan menulis ulang `certificates.grade` lama;
   - **matikan atau beri peringatan** pada tombol hitung ulang nilai massal (`GradingService::recalculateCourseGrades`) agar tidak mengubah predikat `course_grades` yang dipakai sertifikat lama tanpa sengaja;
   - halaman validasi sertifikat lama berpredikat "Kompeten" menampilkan catatan "Sertifikat e-learning mandiri (bukan sertifikat kompetensi BNSP)".
3. **Nilai < 60:** sertifikat tidak dibuat (sudah begitu bila `passing_grade` = 60). Halaman selesai (`/courses/{slug}/completed`, `App\Livewire\Course\Completion`) menampilkan nilai, modul/kuis yang perlu diulang, dan tombol "Ulangi pembelajaran". Post-test e-learning tanpa batas percobaan (keputusan pemilik di bawah).
4. **Halaman 1:** kalimat di bawah nama menjadi "For successfully completing the self-paced e-learning course titled", lalu judul kursus. Rentang predikat ditulis "85–100" (Html2Pdf tidak bisa mencetak "≥" dengan font bawaan).
5. **Halaman 2 "Course Content"** di PDF yang sama:
   - logo, kode sertifikat, nama peserta;
   - "Dasar Materi (Based on): …" dari field baru `courses.material_basis` (baris disembunyikan bila kosong);
   - tabel modul: nomor, judul modul (`course_modules.title`) dan judul bahasa Inggris (kolom aditif `course_modules.title_en`, isian "Judul modul (English)" di admin kurikulum; baris kedua disembunyikan bila kosong), status Completed;
   - nilai akhir, predikat, format "Self-paced e-learning (no live sessions)", dan QR validasi.
6. **Daftar modul dibekukan saat terbit:** simpan snapshot modul (judul, judul EN) di kolom JSON aditif `certificates.content_snapshot`, supaya PDF dan halaman validasi tidak berubah bila kurikulum diedit kemudian (pola sama dengan snapshot UK/poin di bank soal).
7. **Halaman validasi** `/certificate/validate/{uuid}` menampilkan daftar modul dari snapshot dan format yang sama. Untuk sertifikat lama tanpa snapshot: tampilkan format saja.
8. **Cache PDF D2:** templat baru hanya untuk sertifikat baru. Sediakan perintah `certificates:reissue {code} --dry-run` yang membangun ulang PDF dengan templat baru **tanpa** mengubah kode sertifikat, UUID, tanggal terbit, dan predikat. Hanya dijalankan atas permintaan pemilik.

**Keputusan pemilik (16 Des 2026): opsi (b), post-test e-learning tanpa batas percobaan.** Kebijakan Post-Test maksimal 2 percobaan (standar asesmen BNSP) **tetap berlaku** untuk kursus yang bukan e-learning mandiri. Implementasi (bagian dari PR E12, atau PR tersendiri sebelum E12):

1. **Penanda kursus:** kolom aditif `courses.is_self_paced` (boolean, default `false`) dengan isian admin "E-learning mandiri (post-test tanpa batas percobaan)". Default `false` supaya tidak ada kursus yang berubah perilaku tanpa disengaja. Admin menyalakannya per kursus (mulai dari `professional-trainer`).
2. **`PostTest::maxAttempts()`:** untuk Post-Test dengan `allow_retry` pada kursus `is_self_paced`, kembalikan "tanpa batas" (mis. `null`, dan `canAttempt` hanya mengecek tidak ada attempt aktif). `remainingAttempts()` mengembalikan `null` = tanpa batas. **Pre-Test tetap 1 kali.** Post-Test dengan `allow_retry` mati tetap 1 kali.
3. **Semua titik yang memakai batas ikut disesuaikan:** `ProtectsTestAttempt` (penjaga attempt di server), `PostTestPlayer`, view yang menampilkan "percobaan x dari y" (ganti "percobaan ke-x"), dan `PostTestManager` (isian `max_attempts` dinonaktifkan dengan keterangan bila kursus `is_self_paced`). Penjaga di server tetap jadi sumber kebenaran, tidak hanya UI.
4. **Nilai dan sertifikat:** nilai post-test memakai skor **terbaik** (`getUserBestScore`, sudah begitu), jadi peserta yang mengulang sampai nilai akhir ≥ 60 (atau ≥ `passing_grade`) otomatis mendapat sertifikat. Predikat dihitung dari nilai akhir saat sertifikat terbit. Sesudah terbit, mengulang post-test tidak mengubah sertifikat (sudah begitu, `generateCertificate` mengembalikan sertifikat yang ada).
5. **Kuis per materi** sudah mendukung "tanpa batas" lewat pengaturan kurikulum (`quiz_retry_policy = unlimited`). Tidak perlu perubahan kode; admin mengatur per kuis.
6. **Bank soal:** dengan percobaan tanpa batas, pengundian soal tetap memakai `drawPreferringUnseen` (soal yang belum pernah dilihat didahulukan, lalu diulang bila bank habis). Tidak perlu perubahan. Catatan untuk tim konten: makin besar bank soal per UK, makin kecil peluang peserta lulus hanya karena hafal soal.
7. **Halaman selesai** (`Completion`) untuk nilai < batas: tampilkan nilai terbaik, unit/kuis yang skornya rendah, dan tombol "Ulangi post-test" (bukan "hubungi admin").
8. **Test wajib:**
   - kursus `is_self_paced`: percobaan ke-3, ke-10 tetap diizinkan, dan sertifikat terbit setelah skor terbaik melewati batas;
   - kursus biasa: tetap ditolak pada percobaan ke-3 (test D/C yang ada tetap hijau tanpa diubah);
   - Pre-Test tetap 1 kali di kedua jenis kursus;
   - tidak bisa memulai attempt kedua selagi satu attempt masih aktif.

### 8.7 E13 — Halaman jembatan, kode alumni, "Kabari saya" (Gelombang 2)

1. **Halaman selesai** (`/courses/{slug}/completed`, sudah ada) menambah:
   - tombol unduh sertifikat;
   - kode potongan alumni (butir 2);
   - tombol ke `related_certification_url` dengan UTM `utm_source=lms&utm_medium=completion&utm_campaign=<slug>`;
   - tombol **"Kabari saya"** untuk jadwal batch berikutnya.
2. **Kode alumni:**
   - dibuat **sekali** per pengguna per kursus saat sertifikat terbit, bukan saat halaman dibuka;
   - nilai potongan = `alumni_discount_percent` kursus;
   - masa berlaku dari config (mis. 90 hari);
   - kode acak yang tidak bisa ditebak (mis. `ALM-` + 8 karakter);
   - simpan di tabel baru `alumni_codes` (`user_id`, `course_id`, `code` unik, `percent`, `expires_at`, `redeemed_at`, `redeemed_ref`). **Bukan** di `promo_codes`: kode ini dipakai di web utama, bukan di checkout LMS, dan memisahkannya tidak menyentuh kode promo yang diuji D3.
3. **Validasi di web utama:** LMS menyediakan API untuk web utama, dengan middleware `api.key` yang sudah ada, rate limit, dan tanpa data pribadi di respons selain yang perlu:
   - `POST /api/v1/alumni-codes/validate`: kode → valid/tidak, persen, masa berlaku, nama program asal;
   - `POST /api/v1/alumni-codes/redeem`: kode + referensi pesanan web utama → idempoten; kode yang sudah dipakai ditolak, kecuali referensi yang sama.
   - **Pekerjaan di repo web utama** (memanggil API ini di checkout web utama) adalah tugas terpisah dan dijadwalkan dengan tim web utama. Sampai itu siap, kode alumni tampil dengan catatan "sebutkan kode ini ke admin saat mendaftar", dan admin web utama memvalidasinya lewat API yang sama (atau halaman admin LMS "Cek kode alumni").
4. **"Kabari saya":**
   - simpan ke tabel `lead_requests` (`type`=`batch_notify`, `user_id`, `course_id`, nama, email, WA, waktu);
   - kirim ke `SALES_EMAIL` lewat antrean;
   - satu permintaan per pengguna per kursus (idempoten);
   - picu event `Lead`.
   - Bila nanti ada CRM, tabel ini sumber ekspornya.

### 8.8 E14 — Integrasi API sistem finance, alur 1 (Gelombang 3, mulai setelah dokumentasi vendor diterima)

Sistem finance menyediakan API, tetapi dokumentasi dan sandbox **belum diterima** (laporan J6). Jangan membangun adapter dengan menebak format vendor.

**Yang boleh dikerjakan sebelum dokumentasi tiba (±1 hari):**
- kontrak `App\Services\Finance\FinanceGateway` (`upsertCustomer`, `createInvoice`, `recordPayment`, `getInvoice`);
- `FakeFinanceAdapter` untuk test;
- tabel `finance_syncs` (log permintaan/respons tanpa data rahasia, status, jumlah percobaan, galat);
- kolom aditif transaksi: `finance_customer_id`, `finance_invoice_id`, `finance_invoice_number`, `finance_invoice_url`, `finance_sync_status` (`pending`/`synced`/`failed`, string, bukan ENUM), `finance_synced_at`, `finance_last_error`;
- `courses.finance_item_code` dan bundle;
- config `services.finance` dari `.env` (`FINANCE_DRIVER`, `FINANCE_BASE_URL`, `FINANCE_API_KEY`, `FINANCE_WEBHOOK_SECRET`). `FINANCE_DRIVER` kosong = integrasi mati, perilaku LMS tidak berubah.

**Alur 1 (Midtrans lunas):**
1. Saat transaksi **berubah** menjadi `paid` (titik yang sama dengan `sendPaymentNotifications()` dan CAPI E2, sekali per transaksi, setelah commit), antrekan job `Finance\SyncPaidTransaction` dengan kunci idempotensi = kode transaksi.
2. Job: `upsertCustomer` (perusahaan bila `invoice_requested`, selain itu perorangan), `recordPayment` (referensi Midtrans, metode, nominal setelah promo, `finance_item_code`), dan `createInvoice` berstatus lunas bila `invoice_requested`.
3. Percobaan ulang di job (`$tries` = 4, `backoff` = [60, 300, 1800, 7200] detik). Gagal permanen → `finance_sync_status=failed`, notifikasi admin, dan tombol **"Kirim ulang"** di admin Pembayaran.
4. **Antrean produksi** hanya 1 job per menit dan dipakai email transaksi. Job finance tidak waktu-kritis, jadi boleh di antrean yang sama, tetapi buat di antrean bernama `finance` dan proses **setelah** `default` (`--queue=default,finance` di crontab, perubahan crontab oleh pemilik), supaya email invoice/sertifikat tidak tertahan di belakang sinkronisasi finance.
5. Webhook masuk `POST /webhooks/finance`:
   - di luar `auth` dan CSRF, seperti webhook Midtrans;
   - verifikasi tanda tangan HMAC dan tolak timestamp > 5 menit (tanda tangan HMAC + cap waktu seperti `App\Services\WebUtamaWebhook`, tetapi arah masuk);
   - idempoten per ID event (tabel `finance_webhook_events`);
   - `invoice.issued` → simpan nomor dan tautan, lalu kirim email "Invoice resmi Anda sudah terbit";
   - `invoice.voided`/nota kredit → hanya tandai untuk tinjauan admin, **tidak** mencabut akses.
6. Unduhan PDF invoice lewat route yang mengecek pemilik transaksi (atau admin), yang mengambil PDF dari finance di server. Tautan finance tidak pernah diberikan mentah ke browser.
7. **Rekonsiliasi harian** sebagai perintah `finance:reconcile --dry-run` (laporan selisih ke admin). `schedule:run` LMS **belum dipasang** di produksi (`docs/ops/CRON-CPANEL.md`), jadi perintah ini dijalankan manual sampai pemilik memutuskan memasang scheduler.
8. Nominal rupiah bilangan bulat. PPN dihitung oleh sistem finance, tidak dihitung ulang di LMS.

### 8.9 E15 — Metode "Invoice perusahaan", bayar belakangan (Gelombang 3)

**Perbedaan dari laporan:** laporan meminta status baru `awaiting_invoice` di kolom `transactions.status`. Kolom itu ENUM (`pending`, `paid`, `failed`, `cancelled`), dan D3 sengaja tidak mengubahnya. Mengubah ENUM pada tabel transaksi produksi berisiko (ALTER tabel uang, semua query/filter status harus ikut diubah). Gantinya:

1. Transaksi invoice perusahaan = `status` tetap `pending` + kolom aditif `payment_channel` = `corporate_invoice` + `corporate_invoice_due_at`. Tanpa token Snap. Admin dan pembeli melihat label "Menunggu pembayaran invoice".
2. **Wajib dikecualikan** dari semua mekanisme yang memperlakukan `pending` sebagai "belum dibayar lewat Midtrans":
   - kedaluwarsa otomatis 24 jam dan `discardIfStale`;
   - `transactions:reconcile` (tidak ada order Midtrans);
   - tombol Sync Midtrans;
   - pengingat E10;
   - hapus transaksi di admin.
   Tulis test untuk setiap pengecualian.
3. Checkout membuat transaksi, lalu job `Finance\CreateCorporateInvoice` (`upsertCustomer` perusahaan + `createInvoice` belum lunas dengan jatuh tempo). Akses kelas **belum** dibuka.
4. Webhook finance `invoice.paid` → lunasi lewat **jalur pelunasan yang sama dengan Midtrans** (bukan menulis `status=paid` langsung). Satu titik masuk di `CheckoutService` yang mengunci baris transaksi, mencocokkan nominal, mencatat promo sekali, membuka akses sekali, mengirim email sekali, dan memicu CAPI/GA4 `Purchase` sekali. Nominal tidak cocok → `needs_review_at` seperti D3.
5. Hanya tersedia bila `FINANCE_DRIVER` aktif dan pembeli mengisi data perusahaan (E7). Tampil sebagai pilihan di checkout desktop dan mobile.

### 8.10 QA tambahan untuk Gelombang 2 dan 3

- [ ] E12: kursus e-learning mandiri mengizinkan post-test berulang tanpa batas, kursus lain tetap maks sesuai pengaturan; sertifikat baru 2 halaman dengan predikat baru; sertifikat lama berpredikat "Kompeten" tidak berubah dan halaman validasinya menampilkan catatan e-learning; edit kurikulum tidak mengubah sertifikat yang sudah terbit.
- [ ] E13: kode alumni dibuat sekali per pengguna per kursus; `redeem` idempoten; kode kedaluwarsa/terpakai ditolak; API tanpa kunci ditolak.
- [ ] E14: di sandbox finance, transaksi lunas tercatat **sekali** walau job diulang; webhook bertanda tangan salah ditolak; sinkronisasi gagal tampil di admin dan bisa dikirim ulang; email transaksi tidak tertahan oleh job finance.
- [ ] E15: akses baru terbuka setelah `invoice.paid`, `Purchase` terkirim saat itu (sekali); transaksi invoice perusahaan tidak kedaluwarsa otomatis.

## 9. QA Gelombang 1, syarat sebelum iklan dijalankan

Diuji di **Android dan iPhone nyata**, bukan hanya emulator.

- [ ] Halaman program tidak lagi menjanjikan BNSP/CPT/sesi live untuk e-learning (E0), dan blok perbandingan tampil (E11).
- [ ] URL lama `/courses/professional-trainer-tot-level-4?utm_source=…` 301 ke slug baru dengan UTM utuh.
- [ ] Klik URL dengan UTM → form tamu → Snap: tanpa halaman login/register, maksimal 2 layar.
- [ ] Bayar sungguhan nominal kecil (promo khusus uji) di produksi: akses kelas terbuka, email bukti pembayaran dan email atur kata sandi diterima, `Purchase` muncul di Meta Test Events dan GA4 dengan nilai yang benar.
- [ ] Email terdaftar: tidak ada akun ganda, dan setelah login kembali ke checkout.
- [ ] Tanpa persetujuan cookie: tidak ada request ke Meta/Google.
- [ ] Bar beli bawah muncul dan tidak bertumpuk dengan banner atau tautan WhatsApp.
- [ ] `php artisan midtrans:check` valid. `queue:summary` tidak macet setelah uji.
- [ ] Halaman program lain tetap normal.

## 10. Pertanyaan yang dijawab pemilik

Menghalangi item tertentu saja; Gelombang 1 dan 2 bisa dikerjakan tanpa menunggu jawaban 2–3.

| # | Pertanyaan | Menghalangi |
|---|---|---|
| 1 | ~~Batas percobaan post-test e-learning~~ **Sudah diputuskan 16 Des: tanpa batas (opsi b, 8.6)** | — |
| 2 | Dokumentasi API, kredensial sandbox, event webhook, cara verifikasi tanda tangan, kode produk per program, format nomor invoice dan jatuh tempo B2B, kontak teknis (laporan J6) | E14, E15 |
| 3 | Jadwal kerja tim web utama untuk memvalidasi kode alumni lewat API LMS | E13 butir 3 (sisi web utama) |
| 4 | Teks kebijakan privasi dan persetujuan cookie (disarankan dicek legal) | E2, E3 |
| 5 | Alamat `FINANCE_EMAIL`, `SALES_EMAIL`, nomor `ADMIN_WHATSAPP`, masa berlaku kode alumni | E7, E8, E13 |
| 6 | ID Meta Pixel, token CAPI, ID GA4, API secret GA4, ID konversi Google Ads. **Diserahkan langsung ke orang yang mengubah `.env` produksi**, bukan lewat chat, PR, atau dokumen | Aktivasi E2, E3 |
| 7 | Konten: isi baru "Apa yang Anda dapatkan" (E0), URL dan harga program BNSP di web utama, `material_basis` dan judul modul EN per kursus, testimoni asli, profil fasilitator, FAQ, video. Klaim seperti "1.000+ alumni" harus bisa dibuktikan | E0, E5, E11, E12 |

## 11. Rilis

Satu rilis per gelombang. Ikuti `docs/SOP-RILIS-CPANEL.md`, dan auditor membuat checklist rilis tiap gelombang seperti Paket D. Catatan khusus paket ini:

- Semua migrasi aditif. Bila ada migrasi yang dibutuhkan kode checkout baru (mis. `transactions.attribution`), jalankan **migrasi lebih dulu** seperti D3, jangan sesudah situs naik.
- Variabel `.env` baru dibiarkan kosong saat deploy pertama. Pixel/GA aktif hanya setelah ID diisi dan QA bagian 9 lolos.
- Bangun ulang `public/build` di setiap PR yang mengubah view atau JS.
- E14/E15: variabel `FINANCE_*` kosong saat deploy (integrasi mati). Diaktifkan setelah uji end-to-end di sandbox finance lolos. Perubahan crontab antrean `finance` dilakukan pemilik.
