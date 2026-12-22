# Audit PR #53 — L-8 masa akses peserta web utama (730 hari, hanya bila `WEB_ENROLL_ACCESS_DAYS` diisi)

Tanggal: 22 Des 2026 · Basis: `main` @ `d9f0810` (PR dibuat sebelum #50 masuk; auditor semula keliru menulis `3efd491`) · Head: `46153c6`

| Uji | Hasil |
|---|---|
| CI lokal **MySQL 8.0.46** (sama dengan produksi) | 3.200 lulus, 10 gagal. Kesepuluhnya kegagalan urutan kunci JSON yang sudah ada di `main` (`docs/INSTRUKSI-DEV-CI-GITHUB-HIJAU.md`) |
| CI GitHub (PHP 8.3) | 3.196 lulus, 14 gagal, daftarnya **identik** dengan 14 kegagalan bawaan `main` |
| Test lama diubah/dihapus | tidak ada |

**Putusan: layak merge.** Aturan ini bawaannya mati, dan selama `WEB_ENROLL_ACCESS_DAYS` kosong perilakunya **sama persis dengan E17** (ada test mode mati). Jangan mengisi 730 sebelum prasyarat di bagian 2 dipenuhi.

## 1. Yang terbukti benar

- **Satu titik keputusan** (`EnrollmentApiController::grantAccess`):
  - mode mati = kode E17 dipindah apa adanya;
  - mode aktif = baris baru lahir dengan `expires_at` di INSERT yang sama (`Enrollment::grant` dengan parameter yang sudah ada), sehingga tidak ada jendela "tanpa batas" dan permintaan serentak tetap menghasilkan satu baris (ada test balapan).
- **Baris yang sudah ada tidak disentuh** (keputusan pemilik): tanpa batas tetap tanpa batas, yang berbatas tidak diperpanjang. Hanya baris `cancelled` yang diaktifkan kembali oleh panggilan ini yang mendapat masa akses baru, di transaksi yang sama.
- **Penguraian env ketat dan gagal-terbuka** (`WebEnrollAccess`): hanya 1–3650 tanpa nol di depan; nilai lain dianggap mati + peringatan di log tanpa nilai dan tanpa data pribadi. Log yang gagal ditulis tidak memutus pendaftaran. Dibaca lewat `config()`, jadi aman dengan `config:cache`.
- **Lain-lain:** respons `/enroll` dan isi email tidak berubah. Tidak ada migrasi. Kode uang D3 tidak tersentuh.

## 2. Prasyarat sebelum `WEB_ENROLL_ACCESS_DAYS=730` diisi (keputusan pemilik)

1. **U-6, prasyarat keras — email pendaftaran menulis "Akses selamanya ke semua materi kursus".**
   - Kalimat ini tidak benar untuk peserta berbatas (dan sudah tidak tepat sejak E17 untuk pembeli LMS 365 hari).
   - Perlu tugas kecil terpisah sebelum 730 diisi: ganti dengan kalimat netral atau tampilkan tanggal berakhir bila `expires_at` terisi, termasuk pembaruan test bahasa dan pemindai klaim.
2. **U-2 — pembeli web yang membeli ulang setelah aksesnya habis tidak otomatis mendapat akses lagi.**
   - `/enroll` tetap menjawab sukses, dan yang tercatat hanya satu baris log `notice`. Admin web bisa mengira peserta sudah aktif.
   - Pilihan: (a) SOP admin memulihkan lewat Admin → Manual Enrollment "Akses s.d."; (b) env tambahan untuk memulai ulang baris yang sudah habis; (c) simpan `payment_ref` (perlu migrasi).
   - Dampaknya baru terasa sekitar Des 2028, jadi tidak mendesak. Saran auditor: (a) sekarang, (c) sebagai tugas sebelum 2028.
3. **U-7 (disarankan):** peserta web berbatas ikut tombol "Perpanjang Akses", harga perpanjangan LMS, dan pengingat 30 hari (cron pengingat belum dipasang). Perlu diputuskan apakah pembeli web memperpanjang di LMS atau di web.

## 3. Catatan

- Keputusan pemilik yang dirujuk PR (730 hari; panggilan ulang tidak memperpanjang; enrollment lama tidak diubah; bawaan tanpa batas) dicatat dari sesi koordinasi lain. Auditor memeriksa bahwa kode sesuai dengan keempatnya.
- Peserta dari web tidak masuk feed FMS (`lms-sales`, K-U1), sehingga aturan ini tidak memengaruhi kontrak FMS.

## 4. Keputusan pemilik (22 Des 2026)

- **U-7 diputuskan:** peserta web memperpanjang **di LMS saja**, dengan harga dan aturan masa akses LMS; web utama tidak menjual perpanjangan.
- Celah yang ditemukan auditor (tombol perpanjangan ke kursus draf berujung 404, kursus tanpa durasi memberi akses tanpa batas) dan U-6 (teks "Akses selamanya") ditangani di `docs/INSTRUKSI-DEV-L9-PERPANJANGAN-WEB-DI-LMS.md`.
- L-9 adalah prasyarat sebelum `WEB_ENROLL_ACCESS_DAYS=730` diisi.

## 5. Merge (22 Des 2026)

#53 di-merge (`7a47e80`). Tree `main` sama dengan head yang diuji.

**Uji setelah merge:** karena #53 dibuat dari `d9f0810`, gabungan #50 + #53 di `main` (`7a47e80`) baru diuji setelah merge. CI penuh MySQL 8: **3.724 lulus, 10 gagal**. Kesepuluhnya kegagalan JSON bawaan yang sama, tanpa kegagalan baru.
