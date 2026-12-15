# Instruksi Developer: Konversi Halaman Program (Paket E)

**Tanggal:** 15 Des 2026
**Pemilik:** CEO Trilogika Edutama
**Basis kode:** `main` @ `412bcce`. Versi ini sudah live di produksi (dicek 15 Des: `version.txt` = `412bcce`, header keamanan D6 aktif, CSS `app-Cz4LxOc0.css`).
**Sumber:** "Laporan redesain & perbaikan konversi — halaman program LMS" (15 Des 2026) dan [kanvas desain](https://claude.ai/artifact/UzR218BEYQeqPMZnuQMZcv). Dokumen ini **menggantikan bagian spesifikasi teknis** laporan tersebut. Bila keduanya berbeda, ikuti dokumen ini.

## 0. Tujuan dan aturan main

**Tujuan:** pengunjung dari iklan bisa membeli program dari halaman program sampai lunas **tanpa login/daftar terpisah dan tanpa WhatsApp**, dan setiap pembelian tercatat di Meta dan Google supaya iklan bisa dioptimasi ke pembelian.

Aturan yang berlaku untuk semua PR di paket ini (sama dengan Paket D):

1. Satu PR per item (E1, E2, ...), dibuat dari `main` terbaru. Jangan menumpuk item dalam satu PR.
2. **Jangan mengubah perilaku kode uang D3** (`CheckoutService::applyGatewayStatus`, `applyOldCodePayment`, buku kode `transaction_codes`, penguncian baris, `needs_review_at`) kecuali disebut eksplisit di sini. Semua test D3 yang ada harus tetap hijau tanpa diubah.
3. Setiap PR menambah test, dan `php artisan test` penuh harus hijau. Auditor menjalankan CI lokal sebelum merge (CI GitHub belum aktif).
4. Migrasi hanya **aditif** (tabel/kolom baru, nullable atau berdefault). **Kolom ENUM `transactions.status` tidak diubah.**
5. Tidak ada rahasia di repo. ID pixel, token CAPI, dan ID Google masuk `.env` (contoh kosong di `.env.example`).
6. Antarmuka berbahasa Indonesia, **mobile-first** (uji di 390 px lebih dulu).

## 1. Ringkasan item dan urutan

| Item | Isi | Prioritas | Estimasi | Bergantung pada |
|---|---|---|---|---|
| **E1** | Checkout tamu dengan akun otomatis | P0 | 3–4 hari | — |
| **E2** | Persetujuan cookie + Meta Pixel + Conversions API | P0 | 3 hari | E1 (event `Lead`) |
| **E3** | Google Tag: GA4 + Google Ads | P0 | 1 hari | E2 (banner persetujuan yang sama) |
| **E4** | Tombol beli selalu terlihat (kartu sticky + bar bawah ponsel) | P0 | 1 hari | — |
| **E5** | Field konten program di admin: fasilitator, testimoni, FAQ, catatan harga | P1 | 2–3 hari | — |
| **E6** | Template baru `courses/show` (Opsi C + blok paket) | P1 | 3–5 hari | E1, E4, E5 |
| **E7** | "Invoice" → "Bukti Pembayaran", isian perusahaan + NPWP, ekspor CSV | P1 | 1–2 hari | E1 |
| **E8** | Paket bertingkat lewat produk/Bundle terpisah | P2 | 1–2 hari | E6 |
| **E9** | Hitung mundur batch dan sisa kursi dari data admin | P2 | 1 hari | E5 |
| **E10** | Pengingat checkout yang ditinggalkan (email) | P2 | 1–2 hari | E1 |

**Iklan boleh diarahkan ke website setelah E1–E4 live dan lolos bagian 9 (QA).**

Yang **tidak** dikerjakan di paket ini (keputusan sudah diambil, jangan dibangun):

- Layar pilih metode bayar dan layar Virtual Account buatan sendiri (layar 3–4 kanvas). **Midtrans Snap tetap dipakai** untuk memilih metode dan menampilkan nomor VA. Alasan: layar itu butuh Midtrans Core API (simpan nomor VA, kedaluwarsa, uji ulang D3 dan D11). Itu proyek terpisah.
- Metode "Invoice perusahaan, bayar belakangan" dan integrasi API sistem finance. Menunggu jawaban sistem finance yang dipakai. Lihat bagian 10.
- Banyak harga dalam satu kursus (mengubah hitungan nominal di `CheckoutService`). Diganti E8.
- Pengingat lewat WhatsApp (butuh layanan WA API berbayar, belum diputuskan).
- *Magic link* untuk email yang sudah terdaftar. Diganti tombol masuk yang kembali ke checkout (E1 butir 5).

## 2. E1 — Checkout tamu dengan akun otomatis (P0)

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
- [ ] Rate limit dan honeypot teruji.
- [ ] `EnrollmentApiController` memakai service bersama dan semua test API enroll tetap hijau.
- [ ] Semua test D3 dan D11 hijau tanpa diubah.

## 3. E2 — Persetujuan cookie + Meta Pixel + Conversions API (P0)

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

## 4. E3 — Google Tag: GA4 + Google Ads (P0)

1. `gtag.js` dimuat dengan aturan persetujuan yang sama dengan E2. ID di `.env`: `GA4_MEASUREMENT_ID`, `GOOGLE_ADS_ID`, `GOOGLE_ADS_PURCHASE_LABEL`. Kosong = tidak ada skrip.
2. Event GA4: `view_item`, `begin_checkout`, `generate_lead`, `add_payment_info`, `purchase`.
3. `purchase` dikirim dengan `transaction_id` = kode transaksi. Karena pembeli sering tidak kembali ke halaman sukses, kirim `purchase` dari **server** lewat GA4 Measurement Protocol (`GA4_API_SECRET` di `.env`) di titik yang sama dengan CAPI E2, memakai `client_id` dari cookie `_ga` yang disimpan saat transaksi dibuat. Konversi Google Ads diimpor dari GA4 (`purchase` ditandai sebagai *key event*) supaya tidak ada dua sumber.
4. Bila tim memilih Google Tag Manager, satu kontainer boleh memuat Pixel dan GA4 sekaligus, **asalkan** aturan persetujuan dan larangan `Purchase` dari browser tetap berlaku. Tulis pilihannya di PR.

### Selesai bila (E3)

- [ ] GA4 DebugView menerima kelima event, dan `purchase` tidak dobel untuk satu `transaction_id`.
- [ ] `purchase` tercatat sebagai konversi di Google Ads (diverifikasi pemilik di akun Ads).

## 5. E4 — Tombol beli selalu terlihat (P0)

1. **Desktop (≥ 1024 px):** kartu harga di sisi kanan hero menjadi `position: sticky; top: <tinggi navbar + 16px>` sepanjang konten utama.
2. **Ponsel (< 1024 px):** bar bawah `position: fixed; bottom: 0` berisi harga (setelah promo bila ada) + tombol beli, tinggi minimal 56 px, `padding-bottom: env(safe-area-inset-bottom)`. Bar muncul setelah tombol beli hero keluar layar (IntersectionObserver), dan disembunyikan saat footer terlihat.
3. Tambahkan ruang bawah setinggi bar supaya konten terakhir tidak tertutup.
4. Tombol beli kedua di blok penutup halaman.
5. Semua tombol beli (hero, kartu sticky, bar bawah, penutup, kartu promo) memakai satu komponen Blade yang sama dan memicu `InitiateCheckout` E2.
6. Peserta yang sudah terdaftar melihat "Lanjutkan Belajar" di semua posisi itu, bukan tombol beli.

### Selesai bila (E4)

- [ ] Di 390×844: setelah hero digulir, bar bawah muncul dan tidak menutupi isi terakhir maupun banner persetujuan.
- [ ] Tidak ada pergeseran tata letak saat bar muncul (CLS < 0,1).

## 6. E5 — Konten program di admin (P1)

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

## 7. E6 — Template baru `courses/show` (P1)

1. Ikuti **Opsi C** di kanvas (form di hero) **ditambah blok 3 kartu paket dari Opsi B** (isi kartu dari E8). Versi desktop dan mobile.
2. **Form di hero = form tamu E1** (komponen yang sama, bukan salinan). Bagi pengguna login, hero menampilkan tombol beli biasa.
3. Urutan section:
   1. hero (headline, 3 poin bukti, harga + `price_note`, form/tombol);
   2. untuk siapa;
   3. sebelum vs sesudah (dari `includes`/konten admin);
   4. paket (E8, bila ada);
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

## 8. E7–E10

### E7 — Bukti pembayaran dan data perusahaan (P1)

1. Ganti istilah "Invoice" menjadi **"Bukti Pembayaran"** di email (`resources/views/emails/invoice.blade.php`, `app/Notifications/PaymentInvoiceNotification.php`), layar sukses, dan PDF unduhan. LMS **tidak** menerbitkan nomor invoice.
2. Di checkout, bagian lipat "Dibayar oleh perusahaan?" berisi **nama perusahaan** dan **NPWP** (15 atau 16 digit). Simpan di transaksi (kolom aditif `company_name`, `company_npwp`), bukan di profil.
3. Bila diisi, setelah lunas kirim satu email terstruktur ke alamat finance (`.env` `FINANCE_EMAIL`) berisi kode transaksi, tanggal, nama, email, perusahaan, NPWP, nominal, promo, dan metode. Kirim lewat antrean (boleh, karena bukan email waktu-kritis). Layar sukses menampilkan "Invoice resmi dikirim tim finance maks. 1×24 jam kerja".
4. Ekspor CSV di admin Pembayaran: kode, tanggal, nama, email, perusahaan, NPWP, nominal, promo, metode, status, dan UTM. Filter rentang tanggal. Hanya admin.

### E8 — Paket bertingkat (P2)

Jangan menambah banyak harga dalam satu kursus. Gunakan produk yang sudah didukung:

1. "Sertifikasi BNSP" = kursus terpisah atau **Bundle** (fitur `checkout/bundle/{bundle}` sudah ada dan teruji D3).
2. Tambah relasi aditif "paket terkait" di kursus (`course_packages`: `course_id`, `label`, `target_type` course|bundle|inhouse, `target_id`, `sort_order`).
3. Kartu "In-House" membuka form permintaan (nama, instansi, jumlah peserta, WhatsApp, email) yang dikirim ke `.env` `SALES_EMAIL` dan tersimpan di tabel `inhouse_requests`. Form ini memicu event `Lead` (tanpa `Purchase`).

### E9 — Urgensi nyata (P2)

Hitung mundur dan sisa kursi hanya tampil bila `next_batch_at` (masa depan) dan `seats_left` diisi admin. Tidak ada angka buatan, acak, atau yang di-reset otomatis. Setelah `next_batch_at` lewat, elemen hilang sendiri.

### E10 — Pengingat checkout ditinggalkan, lewat email (P2)

1. Perintah `checkout:remind-abandoned --dry-run` untuk transaksi `pending` 1 jam dan 24 jam setelah dibuat, yang belum dibayar, tidak bertanda tinjauan, dan belum pernah diingatkan untuk tahap itu.
2. Ikuti pola `notifications:send-reminders` D1: batas per eksekusi, jeda antar email (`REMINDER_SPACING_SECONDS`), dan idempoten. Jangan menjadwalkan cron di PR. Pemilik yang memasangnya.

## 9. QA sebelum iklan dijalankan (E1–E4)

Diuji di **Android dan iPhone nyata**, bukan hanya emulator.

- [ ] Klik URL dengan UTM → form tamu → Snap: tanpa halaman login/register, maksimal 2 layar.
- [ ] Bayar sungguhan nominal kecil (promo khusus uji) di produksi: akses kelas terbuka, email bukti pembayaran dan email atur kata sandi diterima, `Purchase` muncul di Meta Test Events dan GA4 dengan nilai yang benar.
- [ ] Email terdaftar: tidak ada akun ganda, dan setelah login kembali ke checkout.
- [ ] Tanpa persetujuan cookie: tidak ada request ke Meta/Google.
- [ ] Bar beli bawah muncul dan tidak bertumpuk dengan banner atau tautan WhatsApp.
- [ ] `php artisan midtrans:check` valid. `queue:summary` tidak macet setelah uji.
- [ ] Halaman program lain tetap normal.

## 10. Pertanyaan yang dijawab pemilik (tidak menghalangi E1–E4)

1. Sistem finance yang dipakai dan apakah punya API. Menentukan lanjutan E7 dan metode "Invoice perusahaan".
2. Teks kebijakan privasi dan persetujuan cookie (disarankan dicek legal).
3. Alamat `FINANCE_EMAIL`, `SALES_EMAIL`, dan nomor `ADMIN_WHATSAPP`.
4. ID Meta Pixel, token CAPI, ID GA4, API secret GA4, ID konversi Google Ads. **Diserahkan langsung ke orang yang mengubah `.env` produksi**, bukan lewat chat, PR, atau dokumen.
5. Konten: isi harga Rp 299.000 (termasuk uji BNSP atau tidak), testimoni asli, foto/profil fasilitator, FAQ, video, dan jadwal batch. Klaim seperti "1.000+ alumni" harus bisa dibuktikan.

## 11. Rilis

Ikuti `docs/SOP-RILIS-CPANEL.md` dan checklist rilis seperti Paket D. Catatan khusus paket ini:

- Semua migrasi aditif. Bila ada migrasi yang dibutuhkan kode checkout baru (mis. `transactions.attribution`), jalankan **migrasi lebih dulu** seperti D3, jangan sesudah situs naik.
- Variabel `.env` baru dibiarkan kosong saat deploy pertama. Pixel/GA aktif hanya setelah ID diisi dan QA bagian 9 lolos.
- Bangun ulang `public/build` di setiap PR yang mengubah view atau JS.
