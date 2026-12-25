# Instruksi Developer L-12 — Thumbnail kursus di dashboard peserta tampil utuh

Tanggal: 23 Des 2026 · Basis: `main` @ `5c2bf71` (produksi `442630f`) · Pemberi tugas: pemilik (Fawwaz)
Ukuran: kecil, hanya tampilan. **Tanpa migrasi, tanpa perubahan logika.**

## 1. Masalah

Laporan pemilik (tangkapan layar `/dashboard`, kursus *Professional Trainer*): flyer/thumbnail di kartu **"Program aktif"** terpotong kiri-kanan. Teks flyer terbaca "EARNING", "gram Training", "rainer (TOT)".

Penyebab:
- Thumbnail kursus produksi berbentuk **persegi** (`thumbnails/…jpg`, 1600×1600 px), dan flyer kursus memang dibuat persegi.
- Katalog dan beranda menampilkannya dalam kotak **persegi** (`aspect-square` + `object-cover`, `courses/index.blade.php:43`, `welcome.blade.php:102`), sehingga utuh di sana.
- Dashboard peserta (`resources/views/livewire/user/dashboard.blade.php`) memakai kotak yang **bukan persegi**:
  - **"Program aktif"** (±baris 114-120): kolom selebar `13rem` (`md:grid-cols-[13rem_minmax(0,1fr)]`) dengan tinggi mengikuti isi kartu (`h-full min-h-[10rem]`), dan gambar `object-cover`. Kotaknya lebih tinggi daripada lebarnya, sehingga sisi kiri-kanan gambar persegi terpotong. Di ponsel (satu kolom), kotaknya selebar layar dan setinggi 10rem, sehingga atas-bawah terpotong parah.
  - **"Program selesai"** (±baris 333-337): kotak `h-36` selebar kartu (melebar), sehingga atas-bawah gambar terpotong.

## 2. Yang harus dibuat

Standar rasio thumbnail kursus di seluruh LMS adalah **1:1 (persegi)**, mengikuti katalog dan beranda.

1. **"Program aktif"**
   - Kotak gambar menjadi **persegi**: `aspect-square`, gambar `h-full w-full object-cover`.
   - Desktop (`md` ke atas): kolom gambar tetap selebar `13rem`, tetapi tingginya ikut rasio persegi. Kotak **tidak lagi melar** mengikuti tinggi isi kartu; gunakan `self-start` atau setara, jangan `h-full`.
   - Ponsel: gambar persegi, tetapi **jangan selebar layar penuh**, karena akan menghabiskan layar pertama. Pakai lebar terbatas (misalnya `max-w-[13rem]` atau `w-40`, di tengah atau kiri) di atas isi kartu. Atau gunakan tata letak berdampingan dengan gambar kecil persegi (misalnya `w-24`) di kiri judul. Pilih yang paling rapi, lalu lampirkan tangkapan layar 390 px dan 1440 px di PR.
2. **"Program selesai"**: kotak `h-36` diganti `aspect-square` (atau tata letak gambar kecil persegi di samping judul), sehingga gambar utuh.
3. **Tanpa thumbnail:** blok gradien pengganti ikut rasio persegi yang sama.
4. **Gambar non-persegi** yang sudah ada di kursus lain (misalnya landscape lama) tetap diterima: `object-cover` di kotak persegi memotong sedikit sisi panjangnya, sama seperti perilaku katalog. **Jangan** ganti ke `object-contain`, karena akan muncul pita kosong yang tidak seragam.
5. **Admin → Courses → Edit → Thumbnail:** tambahkan teks bantu di bawah unggahan: "Gunakan gambar persegi 1:1, misalnya 1080×1080 px. Gambar ini tampil di katalog, beranda, dan dashboard peserta."
   - Jangan menambah validasi rasio. Gambar lama tetap boleh.
6. **Periksa sekilas** tampilan thumbnail lain yang memakai ukuran tetap kecil persegi (`w-16 h-16`, `h-10`, `h-12`), misalnya ringkasan checkout, kelas, dan promo. Semuanya sudah persegi dan **tidak perlu diubah**.

## 3. Batasan

- **Hanya view Blade** dan build ulang `public/build`: kosongkan `storage/framework/views/*.php` dulu, lalu `npm run build`.
- Tidak menyentuh Livewire PHP, model, maupun data.
- **Flyer di halaman program (E20) tidak diubah.**
- **Jangan mengubah test lama.**

## 4. Test

1. Tes view `/dashboard` untuk peserta dengan satu kursus aktif dan satu kursus selesai:
   - kotak gambar kedua bagian memiliki kelas `aspect-square`;
   - tidak lagi memakai `h-36` atau `min-h-[10rem]` untuk kotak gambar.
2. Peserta tanpa thumbnail: blok pengganti tampil, tanpa galat.
3. Seluruh suite lulus di MySQL 8, dan GitHub CI hijau.
4. Lampirkan **tangkapan layar** dashboard di lebar 390 px dan 1440 px, sebelum dan sesudah, dengan thumbnail persegi. Seluruh isi flyer harus terlihat.

## 5. Selesai bila

- [ ] Thumbnail persegi tampil utuh di "Program aktif" dan "Program selesai", di ponsel maupun desktop.
- [ ] Layar pertama ponsel tetap memuat judul kursus dan tombol "Lanjutkan belajar" kartu pertama, atau setidaknya tidak lebih buruk dari sebelumnya. Sebutkan di PR.
- [ ] Teks bantu rasio 1:1 di admin thumbnail.
- [ ] Satu PR, judul diawali `L-12:`.
