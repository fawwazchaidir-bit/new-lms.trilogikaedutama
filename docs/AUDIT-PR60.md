# Audit PR #60 — L-9: peserta web memperpanjang di LMS, dan teks masa akses yang jujur

Tanggal: 23 Des 2026 · Basis: `main` @ `6a2cfe8` (sudah termuat) · Head: `1e8ac7b`

| Uji | Hasil |
|---|---|
| CI lokal **MySQL 8** | **4.608 lulus, 0 gagal** |
| CI GitHub PHP 8.2 / 8.3, bundel Vite | hijau |
| Test lama diubah/dihapus | tidak ada |
| Migrasi | tidak ada |

**Putusan: layak merge**, dengan konfirmasi pemilik atas butir bagian 3.

## 1. Yang terbukti benar

- **Satu aturan** `Course::renewableInLms()` (terbit, harga > 0, `access_duration_days` > 0) dipakai di **semua** tempat yang menawarkan perpanjangan:
  - checkout kursus dan bundle;
  - halaman program (kartu beli, bar ponsel, blok perbandingan, blok penutup);
  - halaman kelas, halaman selesai, dasbor;
  - email dan notifikasi pengingat.
  - Tidak ada tombol "Perpanjang Akses" yang lolos tanpa pemeriksaan ini.
- **Kursus yang tidak bisa diperpanjang di LMS:**
  - pengguna yang login diarahkan ke kelas dengan pesan "Masa akses Anda berakhir {tanggal}. Hubungi admin untuk perpanjangan." dan tautan WhatsApp admin (tersembunyi bila `ADMIN_WHATSAPP` kosong);
  - tidak ada transaksi yang dibuat dan tidak ada akses yang diberikan;
  - `handleFreeEnrollment` tidak pernah tercapai untuk enrollment berbatas;
  - bundle yang berisi kursus semacam itu ditolak untuk pembeli berbatas, sehingga jalur "akses tanpa batas lewat bundle" juga tertutup.
- **Email pendaftaran:** "Akses selamanya" diganti dengan tanggal berakhir (WIB) untuk peserta berbatas, atau "tanpa batas waktu" untuk yang tidak berbatas. Pemindai klaim tetap lolos.
- **Admin:** CourseEdit menolak mengosongkan "Lama akses" selama ada transaksi perpanjangan yang masih berjalan. Tidak mengubah `expires_at` enrollment yang sudah ada.
- **Kode uang D3 dan `Enrollment.php` tidak berubah.**
- **Dokumen L-8, konfirmasi web utama, dan cron diperbarui.**

## 2. MINOR

1. **404 di checkout kursus draf untuk tamu.** Peserta yang **belum login** dan membuka tautan checkout dari email pengingat **lama** (sebelum rilis ini) untuk kursus yang kini draf tetap mendapat 404 (`CheckoutController.php:40-41`). Email baru tidak lagi memuat tautan itu. Perbaiki di PR berikutnya: alihkan tamu ke login, lalu pesan admin.
2. **Teks halaman program untuk kursus tanpa durasi** masih "Akses tanpa batas waktu" walaupun peserta web berbatas (U5). Hanya kosmetik.
3. **Pesan bundle kurang tepat:** saat bundle ditolak karena kursus tanpa durasi dan peserta belum masuk jendela perpanjangan, pesannya tetap "Masa akses Anda berakhir {tanggal}" walaupun tanggalnya masih berbulan-bulan lagi.
4. **Bila `ADMIN_WHATSAPP` kosong**, kartu beli menampilkan harga tanpa tombol apa pun.

## 3. Untuk dikonfirmasi pemilik (`docs/paket-e/USULAN-KEPUTUSAN-L9.md`)

| ID | Isi | Saran auditor |
|---|---|---|
| **L9-U13** | Pembeli LMS biasa yang aksesnya **berbatas di kursus gratis** tidak bisa lagi bergabung ulang sendiri. Sebelumnya mereka mendapat +365 hari gratis. Ini menyimpang dari bunyi spesifikasi "pembeli LMS biasa tidak berubah" | **Setujui**, dengan kebijakan: kursus gratis **tidak diberi masa akses** (kosongkan "Lama akses"), sehingga kasus ini tidak terjadi |
| **L9-U12** | Bundle berisi kursus draf, gratis, atau tanpa durasi ditolak untuk semua pembeli berbatas yang sedang memperpanjang | **Setujui**. Menutup jalur akses tanpa batas |
| **L9-U10** | Email pendaftaran untuk kursus yang tidak bisa diperpanjang di LMS berbunyi "…sampai {tanggal}. Hubungi admin untuk perpanjangan." (bukan "Perpanjangan tersedia di LMS") | **Setujui**. Lebih jujur |
| **L9-U11** | Sisa risiko: kursus yang "Lama akses"-nya dikosongkan di luar halaman admin, atau transaksi kedaluwarsa yang lunas belakangan, masih bisa memberi akses tanpa batas | **Terima sebagai risiko kecil**, dengan aturan admin: jangan mengosongkan "Lama akses" kursus yang dijual; jalankan kueri pemeriksaan #3 di dokumen L-9 §7 sebelum mengisi 730 |
| **L9-U14** | `ADMIN_WHATSAPP` wajib diisi berformat **62…** (bukan 0…) sebelum `WEB_ENROLL_ACCESS_DAYS=730` | **Setujui**. Masuk checklist rilis |
| L9-U2 | Peserta web tetap mendapat 730 hari walaupun kursusnya tanpa durasi | Sesuai keputusan L-8 |
| L9-U1 | Email hanya menampilkan tanggal WIB, sehingga akses bisa berakhir hingga 1 hari berbeda dari tanggal tertulis; 730 hari tidak sama dengan 2 tahun kalender | Catat saja |

## 4. Prasyarat 730 hari

Dengan #60 di-merge dan dirilis, prasyarat U-6 (teks "Akses selamanya") **terpenuhi**. Sebelum `WEB_ENROLL_ACCESS_DAYS=730` diisi:
- `ADMIN_WHATSAPP` sudah terisi dengan format 62…;
- semua kursus yang dijual memiliki "Lama akses" 365;
- kursus gratis "Lama akses"-nya dikosongkan;
- kueri pemeriksaan #3 L-9 §7 sudah dijalankan.

## 5. Keputusan pemilik dan merge (23 Des 2026)

- Pemilik **menyetujui** L9-U13, U12, U10, U11 (sebagai risiko kecil dengan aturan admin), dan U14, sesuai saran auditor di bagian 3.
- Kebijakan yang berlaku:
  - kursus gratis tidak diberi masa akses ("Lama akses" dikosongkan);
  - "Lama akses" kursus yang sedang dijual tidak boleh dikosongkan;
  - `ADMIN_WHATSAPP` diisi berformat 62… sebelum 730.
- #60 di-merge (`3a4ce20`). Tree `main` sama dengan head yang diuji (MySQL 8: 4.608 lulus).
