# Audit PR #34 (E17) dan #35 (E12) — Paket E Gelombang 2

**Tanggal:** 17 Des 2026
**Basis:** `main` @ `32ae0ae`. Spesifikasi: `docs/INSTRUKSI-DEV-KONVERSI-HALAMAN-PROGRAM.md` revisi 4, bagian 8.12 (E17) dan 8.6 (E12).

## 1. Ringkasan

| PR | Item | CI lokal | Putusan |
|---|---|---|---|
| [#34](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/34) | E17 masa akses 12 bulan | 1.962 lulus | Merge **setelah perbaikan** (3 MAJOR, 1 butuh keputusan pemilik) |
| [#35](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/35) | E12 sertifikat e-learning + post-test tanpa batas | 1.955 lulus | Merge **setelah 1 perbaikan** (M1) |
| #34 + #35 digabung (konflik isian admin dipertahankan keduanya, build ulang) | — | **1.998 lulus, 0 gagal** | — |

**Yang sudah baik:**
- Tidak ada test lama yang diubah.
- Migrasi aditif.
- Logika uang D3 utuh. E17 hanya mengganti `grant` → `grantByPurchase` di dua titik pemberian akses.
- **Kebijakan BNSP maksimal 2 percobaan tetap terkunci untuk kursus non-e-learning.** Reviewer tidak menemukan satu pun jalur untuk mendapat percobaan ke-3.
- **Sertifikat lama tidak berubah**, termasuk predikat dan PDF di cache.
- Hanya admin yang bisa mengubah penanda e-learning mandiri, lama akses, dan dasar materi.
- Semua teks di PDF dan halaman validasi di-escape.

**Konflik antar PR:** `CourseEdit.php` dan `course-edit.blade.php`. Kedua PR menambah isian admin di tempat yang sama, cukup pertahankan keduanya. PR yang di-merge kedua wajib menggabungkan `main` + build ulang `public/build`.

## 2. Temuan #34 (E17)

**E17-1 MAJOR — Penguncian kuis, pre-test, dan post-test setelah akses habis tidak aktif di produksi.**
- Pemeriksaan didaftarkan lewat `Livewire::componentHook(...)` di `AppServiceProvider::boot()` (`:30`). Pada titik itu Livewire sudah selesai memasang hook, sehingga pemeriksaan tidak pernah tersambung di request nyata.
- Test-nya lulus di suite penuh hanya karena urutan eksekusi. **Terbukti oleh auditor:** dijalankan sendirian, `test_kuis_pre_test_dan_post_test_menolak_aksi_dari_tab_lama_setelah_akses_habis` **gagal** (diharapkan 403, didapat 200).
- **Akibat:** peserta yang tab kuisnya masih terbuka saat akses habis tetap bisa memulai, menjawab, dan mengumpulkan kuis/post-test.
- **Perbaikan:**
  - daftarkan hook di `AppServiceProvider::register()`, atau tambahkan pemeriksaan `hydrate()` langsung di `QuizPlayer`, `PreTestPlayer`, dan `PostTestPlayer`;
  - test harus lulus saat dijalankan sendirian (`--filter`).

**E17-2 MAJOR — Email pengingat menyuruh memperpanjang, tetapi perpanjangan sebelum habis tidak mungkin.**
- Selama akses masih berlaku, halaman program hanya menampilkan "Lanjutkan Belajar", dan checkout langsung mengarahkan ke kelas.
- Email pengingat 30 hari ("Perpanjang akses sebelum tanggal tersebut … tidak ada hari yang hilang") membawa pembeli ke jalan buntu.
- **Keputusan pemilik dibutuhkan** (bagian 4).

**E17-3 MAJOR (spesifikasi) — Halaman kelas belum menampilkan "Akses berlaku s.d. {tanggal}".**
- Baru tampil di dasbor dan layar berhasil checkout.
- **Perbaikan:** tampilkan di header halaman kelas.

**E17 MINOR (sebaiknya di PR yang sama):**
- **Klik ganda pada kursus gratis bisa memberi akses 2 tahun.** Ini terjadi karena perpanjangan dijalankan pada baris yang baru saja dibuat request lain. Ada juga risiko deadlock dari peningkatan kunci baris (`sharedLock` → `lockForUpdate`).
  - **Perbaikan:** perpanjang hanya bila baris sudah ada **sebelum** pemanggilan ini dan aksesnya berlaku. Hindari peningkatan kunci.
- **Peserta yang aksesnya habis masih bisa memicu terbitnya sertifikat baru** lewat `Classroom\Show::checkCourseCompletion()` dari halaman pratinjau. Ini tidak konsisten dengan halaman selesai, yang menolak.
  - **Perbaikan:** periksa akses di aksi itu.
- **Kolom `expires_at` bertipe `timestamp`**, yang maksimal 2038. Tanggal di atas itu menyebabkan error SQL, termasuk di dalam transaksi webhook pembayaran.
  - **Perbaikan:** pakai `dateTime` (migrasi aditif) atau batasi tanggal.
- **Kursus yang aksesnya habis masih dihitung "aktif" di dasbor** dan bisa muncul sebagai "kelas prioritas".
- **NIT:**
  - bar beli ponsel menulis "Beli Sekarang" alih-alih "Perpanjang Akses";
  - pesan kedaluwarsa tampil dua kali;
  - sisa hari di email pengingat dihitung dalam UTC, bukan WIB.

## 3. Temuan #35 (E12)

**E12-1 MAJOR — Peserta bisa buntu di halaman "belum lulus".**
- Nilai akhir kursus hanya dihitung ulang saat post-test dikumpulkan. Mengulang kuis atau membuka halaman selesai tidak menghitung ulang.
- Contoh: peserta e-learning lulus post-test, tetapi rata-rata kuisnya rendah sehingga nilai akhir < 60. Halaman selesai hanya menawarkan "Ulangi Pembelajaran". Setelah kuis diperbaiki pun nilai akhir tidak berubah, jadi sertifikat tidak pernah terbit sampai admin menekan "Hitung ulang".
- Ini melanggar keputusan pemilik bahwa peserta bisa terus mencoba sampai nilai akhir ≥ 60.
- **Perbaikan:**
  - di halaman selesai, hitung ulang nilai (`GradingService::updateCourseGrade`) untuk peserta yang **belum** punya sertifikat, sebelum memeriksa kelayakan sertifikat (aman, karena sertifikat lama tidak tersentuh);
  - atau hitung ulang saat kuis dikumpulkan;
  - tambah test.

**E12 MINOR (sebaiknya di PR yang sama):**
- **Nilai 84,99 tercetak "85,0" dengan predikat "Good"** (sama untuk 69,99 dan 59,96). Cetak 2 desimal, atau bulatkan ke bawah.
- **`certificates:reissue` menghilangkan catatan "bukan sertifikat kompetensi BNSP"** pada sertifikat lama berpredikat "Kompeten". Dasarkan catatan pada predikat lama, bukan ada/tidaknya snapshot.
- **`certificates:reissue` tanpa konfirmasi:** `--dry-run` harus diketik sendiri. Tambahkan konfirmasi, kecuali `--force`.
- **Filter admin `CourseGradeViewer`** tidak bisa lagi menyaring predikat lama.

## 4. Keputusan pemilik

| # | Pertanyaan | Rekomendasi auditor |
|---|---|---|
| 1 | **Perpanjangan sebelum akses habis** (E17-2): boleh beli perpanjangan dalam 30 hari terakhir masa akses? | **Ya.** Tombol "Perpanjang Akses" di halaman program, kelas, dan dasbor bila sisa ≤ 30 hari. Checkout tidak lagi mengarahkan ke kelas pada kondisi ini. Perpanjangan dihitung dari tanggal habis (aturan 8.12 yang sudah ada). Email pengingat jadi benar dan membawa pendapatan perpanjangan |
| 2 | **Semua sertifikat baru bertuliskan "self-paced e-learning (no live sessions)"**, termasuk kursus yang tetap memakai batas 2 percobaan BNSP | **Terima.** Sesuai posisi produk (LMS hanya menjual E-Learning Mandiri; program BNSP di web utama). Penanda "e-learning mandiri" hanya mengatur batas percobaan post-test |
| 3 | `PROGRAM_CERTIFICATE_TWO_PAGES` (klaim "2 halaman" di halaman program dan blokir klaim E5) | Nyalakan **setelah** E12 terpasang dan satu sertifikat baru dicek (PDF 2 halaman benar) |


### 4.1 Keputusan pemilik (17 Des 2026)

1. **Perpanjangan sebelum habis: DIIZINKAN** dalam 30 hari terakhir masa akses. Wajib di #34:
   - **Tombol "Perpanjang Akses"** tampil di halaman program (kartu beli, bar ponsel, penutup), halaman kelas, dan dasbor bila `expires_at` terisi dan sisa akses ≤ 30 hari. Juga tetap tampil setelah habis.
   - **Checkout tidak lagi mengarahkan ke kelas** pada kondisi itu. Pembelian diproses seperti biasa (kursus dan bundle).
   - **Perpanjangan dihitung dari tanggal habis** bila masih berlaku, atau dari tanggal beli bila sudah habis. Ini memakai aturan 8.12 yang sudah ada dan tidak pernah memperpendek.
   - **Batas 30 hari dari config** (mis. `checkout.renewal_window_days`, bawaan 30), sama dengan jendela email pengingat.
   - **Akses tanpa batas (`expires_at` NULL)** tidak pernah menampilkan tombol perpanjangan.
   - **Email pengingat** mengarah ke checkout perpanjangan (bukan hanya ke halaman program), dan teksnya tetap "tidak ada hari yang hilang".
   - **Test:**
     - beli di hari ke-20 sebelum habis → akses = tanggal habis + 365;
     - sisa 31 hari → tombol tidak tampil dan checkout tetap mengarahkan ke kelas;
     - akses NULL → tidak bisa membeli ulang.
2. **Teks format sertifikat: cukup "Self-paced e-learning"**, tanpa "(no live sessions)". Wajib di #35:
   - ubah `CertificateSnapshot::FORMAT`;
   - teks yang sama di PDF halaman 1–2 dan halaman validasi;
   - test disesuaikan (test baru milik PR ini, bukan test lama).

   Berlaku untuk semua sertifikat baru, termasuk kursus yang tetap memakai batas 2 percobaan. Sesuai posisi produk, LMS hanya menjual e-learning mandiri.
3. **Klaim "Sertifikat penyelesaian ber-QR (2 halaman)": lanjut.** Langkah rilis, bukan kode: setelah E12 terpasang di produksi dan satu sertifikat baru dicek (PDF 2 halaman benar, halaman validasi menampilkan modul), set `PROGRAM_CERTIFICATE_TWO_PAGES=true` di `.env` produksi. Dengan itu, klaim "2 halaman" tampil dan blokir klaim "2 halaman" di teks admin (E5) ikut terbuka.

## 5. Urutan merge yang disarankan

1. Developer memperbaiki E12-1 + keputusan 4.1 butir 2 (+ MINOR) di #35, dan E17-1, E17-3, keputusan 4.1 butir 1 (+ MINOR) di #34. Semuanya dengan test, dan test E17-1 harus lulus saat dijalankan sendirian.
2. Merge PR yang selesai lebih dulu. PR kedua menggabungkan `main` (pertahankan kedua isian admin) + build ulang.
3. Auditor menjalankan CI lokal untuk setiap PR sebelum merge.
