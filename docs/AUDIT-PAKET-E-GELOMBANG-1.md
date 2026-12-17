# Audit Paket E — Gelombang 1 (PR #24–#30)

**Tanggal:** 17 Des 2026
**Basis:** `main` @ `412bcce`. Spesifikasi: `docs/INSTRUKSI-DEV-KONVERSI-HALAMAN-PROGRAM.md` revisi 4.

**Cara audit:**
- CI lokal untuk setiap lapis PR dan untuk gabungan semuanya (MariaDB 10.11, PHP 8.3; PHP 8.2 produksi belum teruji);
- tinjauan kode baris per baris per item;
- uji di browser (Playwright, 390 px dan 1440 px) pada salinan lokal dengan data demo;
- cek produksi hanya dengan GET.

## 1. Ringkasan

| PR | Item | CI lokal | Putusan |
|---|---|---|---|
| [#30](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/30) | Tautan `/classroom/{slug}` di email → rute kelas | 1.431 lulus | **Siap merge, mendesak** (bug terbukti di produksi) |
| [#24](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/24) | E0 pengalihan 301 slug lama | 1.437 lulus | **Siap merge** |
| [#25](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/25) | E11 field BNSP + blok perbandingan | 1.481 lulus | **Siap merge** |
| [#26](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/26) | E6 (+E4) halaman Desain D | 1.532 lulus | Merge **setelah perbaikan** (2 MAJOR) |
| [#27](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/27) | E1 checkout tamu + magic link | 1.608 lulus | Merge **setelah perbaikan** (4 MAJOR) |
| [#28](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/28) | E2 cookie + Pixel + CAPI | 1.634 lulus | Merge **setelah perbaikan** (3 MAJOR) |
| [#29](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/29) | E3 GA4 + Google Ads | 1.648 lulus | Merge **setelah perbaikan** (1 MAJOR + M1 bersama E2) |
| Gabungan #29 + #30 | Seluruh Gelombang 1 | **1.658 lulus, 0 gagal** | — |

**Yang sudah baik:**
- Tidak ada satu pun test lama yang diubah atau dihapus. Semua perubahan test adalah test baru, +237 test.
- Logika uang D3 (`applyGatewayStatus`, `applyOldCodePayment`, buku kode, penguncian baris, `needs_review_at`) tidak berubah perilakunya. Perubahan di sana hanya tambahan yang memang diizinkan spesifikasi.
- Pemeriksa Midtrans D11 tetap dijalankan di semua jalur yang membuat transaksi atau token.
- Migrasi semuanya aditif, dan ENUM status transaksi tidak disentuh.
- Desain teknisnya kuat: klaim terpusat di `ProgramClaims`, `Purchase` dikirim dari satu titik setelah commit lewat `defer` tanpa antrean, dan pixel terkunci di balik persetujuan.

## 2. Uji langsung auditor (browser/HTTP)

| Uji | Hasil |
|---|---|
| Halaman `professional-trainer` desktop 1440 px dan ponsel 390 px | Struktur sesuai Desain D: hero, kartu beli melintas, silabus, kartu materi, persona, blok perbandingan, isi kelas, FAQ, penutup. Layar pertama ponsel memuat label, judul, harga, dan tombol beli |
| `/courses/{slug-lama}?utm_source=fb&promo=X` | **301** ke slug baru, query utuh |
| Checkout tamu, email baru | Akun dibuat dan langsung login. Snap tidak bisa diuji karena host Midtrans diblokir di lingkungan audit, jadi **wajib diuji di sandbox oleh developer/ops** |
| Checkout tamu, email terdaftar | Layar 2 tampil dan **tidak** ada login otomatis |
| Magic link | Terkirim. Klik pertama → login → kembali ke checkout. Klik kedua → ditolak (sekali pakai) |
| Magic link dengan Host header palsu (lokal) | Tautan di email dibangun dari Host penyerang: `http://evil.example/login/link/<token>`. **Terbukti di lokal** (E1-1) |
| Host header palsu ke server produksi | Ditolak web server (404). Celah E1-1 saat ini tidak terlihat bisa dieksploitasi di produksi, tetapi tetap wajib ditutup (murah, dan juga melindungi email reset kata sandi) |
| Halaman kursus lain (tanpa isi config) | Deskripsi kursus dari admin **tidak tampil** (E6-1, terbukti) |
| `/classroom/professional-trainer` di **produksi** | **404**. Ini tujuan tombol "Mulai Belajar" di setiap email pembayaran. Diperbaiki #30 |

## 3. Temuan yang wajib diperbaiki sebelum merge

### E6 (#26)

**E6-1 MAJOR — Isi kursus dari admin hilang di semua halaman program selain `professional-trainer`.**
- Halaman baru tidak menampilkan `description`, `long_description`, maupun `key_takeaways`. Kursus tanpa isi config hanya menampilkan judul di hero.
- Terbukti di uji browser.
- **Perbaikan:**
  - subjudul memakai `description` bila config kosong;
  - `key_takeaways` dipakai sebagai daftar manfaat/kartu materi bila config kosong;
  - `long_description` ditampilkan (escaped) di bagian "Tentang kelas" hanya untuk kursus tanpa config. Untuk `professional-trainer` tidak ditampilkan, karena isinya masih memuat klaim BNSP (lihat E0 konten).

**E6-2 MAJOR — Kartu promo aktif dihapus.**
- Halaman lama menampilkan promo aktif kursus (kode, tombol salin, tombol "Gunakan Promo Ini"). Sekarang promo hanya berlaku lewat `?promo=` di URL, sehingga pengunjung biasa tidak pernah melihatnya.
- **Perbaikan:** tampilkan kartu promo aktif di bawah kartu beli, memakai komponen tombol beli yang sama dengan `:promo`. Tambah test.

**E6-3 MINOR (ikut diperbaiki) — Blok perbandingan mengabaikan promo dan mengulang klaim sendiri.**
- Dengan `?promo=`, kartu beli menampilkan Rp269.100, tetapi blok perbandingan menampilkan Rp299.000 dan tombolnya menghilangkan promo.
- Teks "Sertifikat penyelesaian ber-QR" dan "plus kuis" ditulis tetap, tidak lewat `ProgramClaims`.
- **Perbaikan:** kirim `ProgramPage` ke komponen dan pakai `ProgramClaims::certificateBenefit()` serta `hasQuiz`.

Catatan E6 lainnya (MINOR, boleh di PR yang sama):
- silabus kosong masih menampilkan judul;
- untuk kursus gratis jangan menampilkan "QRIS, VA, e-wallet, kartu";
- tautan "#beda" mati bila tidak ada URL program BNSP;
- pemindai frasa terlarang belum memindai `config/program_pages.php`.

**Catatan rilis E6:** kalimat "Tanpa perlu daftar akun dulu" hanya benar bila E1 ikut terpasang. E6 dan E1 **wajib dirilis bersama** (satu gelombang), dan jangan pernah dirilis terpisah.

### E1 (#27)

**E1-1 MAJOR — Tautan magic link dibangun dari Host header request.**
- Penyerang bisa meminta magic link untuk email korban dengan `Host: domain-penyerang`. Korban lalu menerima email asli berisi tautan ke domain penyerang, dan token bocor saat diklik.
- Terbukti di lokal. Di produksi saat ini ditolak web server, tetapi itu kebetulan konfigurasi hosting, bukan perlindungan aplikasi.
- **Perbaikan:** `URL::forceRootUrl(config('app.url'))` (dan `forceScheme('https')` di produksi) di `AppServiceProvider`, atau aktifkan `trustHosts`. Ini sekaligus menutup kelemahan yang sama di email reset kata sandi. Tambah test.

**E1-2 MAJOR — `users:prune-guest` bisa menghapus transaksi yang sedang ditinjau.**
- Menghapus user ikut menghapus transaksinya beserta buku kode D3 (cascade). Perintah hanya mengecualikan user dengan transaksi `paid`. Transaksi `pending` bertanda `needs_review_at` (uang masuk lewat kode lama) ikut terhapus, padahal itu bukti uang yang belum diputuskan.
- **Perbaikan:**
  - kecualikan user yang punya transaksi apa pun dengan `needs_review_at`, `payment_type` terisi, atau status selain pending/expired/cancelled/failed;
  - jadikan `--dry-run` bawaan, dan penghapusan butuh `--force` + konfirmasi.

**E1-3 MAJOR — Centang "e-learning mandiri" bisa dilewati.**
- Spesifikasi: transaksi tidak boleh dibuat tanpa centang, dan `elearning_ack_at` wajib terisi, untuk tamu, pengguna login, maupun bundle.
- Jalur yang melewatinya:
  - aksi Livewire `regenerateToken()` bisa dipanggil langsung dan menghasilkan token bayar tanpa centang;
  - transaksi Rp 0 (promo 100%) diselesaikan lewat form tanpa centang sama sekali.
- **Perbaikan:**
  - cek persetujuan di `regenerateToken()` tepat sebelum memanggil Midtrans (setelah penjaga yang sudah ada, supaya test D11/D3 tidak berubah);
  - tambah centang di jalur Rp 0;
  - tambah test untuk login, bundle, dan Rp 0.

**E1-4 MAJOR (konversi) — Cek waktu minimal menghapus isian pembeli asli tanpa pesan.**
- Setiap render ulang (mis. setelah lupa centang) membuat waktu mulai baru. Pembeli yang memperbaiki lalu menekan kirim dalam 2 detik ditolak diam-diam dan formnya kosong. Percobaan itu juga ikut menghabiskan batas 3 per jam per email.
- **Perbaikan:**
  - pertahankan waktu mulai pertama (`old('_started')`);
  - batas per email hanya menghitung percobaan yang lolos validasi;
  - halaman 429 diganti pesan yang ramah.

**E1-5 MAJOR (konversi) — Magic link "terbakar" oleh pemindai tautan email.**
- Tautan dipakai lewat GET. Pemindai seperti Outlook Safe Links/Defender, yang umum di email kantor (pembeli B2B), membuka tautan lebih dulu, sehingga saat pembeli mengklik muncul "Tautan tidak berlaku lagi".
- **Perbaikan:** GET menampilkan halaman konfirmasi "Masuk sebagai {email}" dengan tombol, dan token baru dipakai saat POST.

Catatan E1 lainnya (MINOR, sebaiknya di PR yang sama):
- **Email atur kata sandi tamu ikut setelan `API_RESET_MAIL_MODE`.** Kalau ops mengubahnya ke `queue`, email bisa dibuang setelah 60 menit. Paksa jalur langsung untuk checkout tamu, dan tambah test waktu > 60 menit yang diminta spesifikasi.
- **Tautan "Sudah punya akun? Masuk" di layar 1** tidak menyimpan `url.intended`, jadi setelah login pembeli mendarat di dasbor dan promo hilang.
- **Tombol kirim belum dinonaktifkan saat diklik.** Klik ganda bisa membuat pembeli baru melihat "email sudah terdaftar" untuk akunnya sendiri.
- **Saat admin mengganti email user**, hapus magic link, token reset, dan sesi lama user itu.
- **`?promo[]=x` menyebabkan error 500.**
- **`MIDTRANS_CARRY_METHOD` (pemilihan metode di layar 3)** harus tetap `false` sampai dua hal beres: token diperlakukan dengan benar (setiap klik Bayar saat ini meminta token baru untuk order yang sama), dan spike diuji di sandbox Midtrans. Spike belum bisa dijalankan developer karena host Midtrans diblokir.

### E2 (#28) dan E3 (#29)

**E2-1 MAJOR — `AddPaymentInfo` / `add_payment_info` tidak pernah terkirim.**
- Tombol Bayar diberi penanda event, tetapi skrip yang mengubah klik menjadi event hanya dimuat di halaman program, tidak di halaman pembayaran. Terbukti di kode.
- **Perbaikan:** pindahkan penangan klik ke `tracking.js` (dimuat di semua halaman), dan picu saat Snap dibuka.

**E2-2 MAJOR — Banner persetujuan menutupi tombol "Lanjut"/"Bayar" di ponsel.**
- Posisi banner hanya disesuaikan di halaman program. Di layar data diri dan pembayaran, banner menumpuk di atas tombol utama sampai pengunjung memilih Setuju/Tolak. Terbukti di kode.
- **Perbaikan:** offset diukur dari elemen `[data-sticky-cta]` di semua halaman, atau banner selalu di atas bar.

**E2-3 MAJOR — CAPI tanpa persetujuan.**
- Tanpa persetujuan, event dikirim dengan `user_data` kosong. Meta kemungkinan menolaknya (belum diverifikasi live). Akibatnya setiap pembelian tanpa persetujuan tercatat "gagal", dan perintah kirim ulang tersangkut pada baris yang sama terus-menerus.
- **Keputusan pemilik dibutuhkan** (bagian 5). Rekomendasi auditor: **tanpa persetujuan, jangan kirim CAPI sama sekali**, tandai "dilewati" (bukan "gagal"), dan kirim ulang hanya untuk yang menyetujui dan berumur ≤ 7 hari.

**E3-1 MAJOR — `purchase` dari server ke GA4 tanpa `session_id`.**
- Tanpa `session_id` (+ `engagement_time_msec`, `timestamp_micros`), pembelian kemungkinan tercatat "direct/unassigned" dan tidak dikreditkan ke klik Google Ads. Ini menggagalkan tujuan impor konversi Ads dari GA4.
- **Perbaikan:** simpan session id dari cookie `_ga_<STREAM>` saat transaksi dibuat (hanya dengan persetujuan) dan kirim bersama event.

Catatan E2/E3 lainnya (MINOR, sebaiknya di PR yang sama):
- **GA4 belum punya penanda gagal dan perintah kirim ulang.**
- **Tidak ada pengecekan "Purchase sudah terkirim".** Admin yang mengubah status lunas → pending → lunas bisa memicu `Purchase` kedua. Cek penanda terkirim sebelum mengirim.
- **Persetujuan yang ditarik tidak dihormati** pada transaksi pending yang dipakai ulang.
- **Hash string kosong ikut dikirim.** Nomor telepon atau nama yang kosong tetap dikirim sebagai hash. Lewati field kosong.
- **`event_time` diambil dari `updated_at`**, bukan waktu lunas.
- **Uji produksi saat rilis:** waktu jawab webhook saat Meta/Google lambat. Ini bergantung pada `fastcgi_finish_request`/`litespeed_finish_request` di server.

## 4. Urutan merge yang disarankan

1. **Sekarang:** #30 (bug email "Mulai Belajar" 404 di produksi, berdiri sendiri). Boleh di-deploy lebih dulu sebagai rilis kecil.
2. **Sekarang:** #24 dan #25 ke `main`. Keduanya sudah jadi basis lapis berikutnya dan tidak mengubah perilaku yang terlihat pembeli tanpa E6. Di-deploy bersama Gelombang 1.
3. **Setelah perbaikan:** #26 → #27 → #28 → #29. Setiap lapis diaudit ulang dan CI lokal dijalankan sebelum merge. **Deploy Gelombang 1 hanya setelah keempatnya masuk.**

## 5. Keputusan pemilik

| # | Pertanyaan | Rekomendasi auditor |
|---|---|---|
| 1 | CAPI untuk pengunjung yang tidak menyetujui cookie: kirim tanpa data pribadi, atau tidak dikirim sama sekali? | **Tidak dikirim.** Paling aman terhadap UU PDP. Meta tetap mendapat data dari pembeli yang menyetujui |
| 2 | Kartu promo aktif tetap ditampilkan di halaman program? | **Ya** (E6-2) |
| 3 | Pemilihan metode bayar di layar 3: aktif di Gelombang 1? | **Belum.** Biarkan Snap menampilkan semua metode sampai spike lolos di sandbox |
| 4 | Google Fonts dimuat sebelum persetujuan cookie (sudah ada sejak dulu) | Terima untuk Gelombang 1 (font bukan pelacakan iklan). Pertimbangkan font lokal nanti |
| 5 | Pembayaran kode lama yang melebihi kuota promo (ditandai tinjauan) tidak mengirim `Purchase` | Terima. Konsisten dengan aturan transaksi tinjauan |
