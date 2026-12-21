# Instruksi Developer: E20 — Flyer di Halaman Program

Tanggal: 21 Des 2026 · Disusun auditor atas permintaan pemilik setelah deploy 3a · Basis: `main` @ `4817885` (sudah live)
Item kecil (±1 hari). Satu PR dari `main`.

Aturan kerja seperti Paket E:
- test lama tidak diubah;
- `php artisan test` penuh harus hijau;
- migrasi hanya aditif;
- bila view berubah, bangun ulang `public/build` (`composer install`, `php artisan view:clear`, `npm ci`, `npm run build`).

## 1. Masalah

Halaman program baru (E6, mis. `/courses/professional-trainer`) tidak menampilkan gambar apa pun selain logo. Halaman lama (`412bcce`) menampilkan **flyer kursus** di kartu beli, diambil dari `courses.thumbnail`.

Datanya masih ada di produksi. Ketiga kursus aktif punya `thumbnail`, yaitu flyer berukuran 320 KB s.d. 1,1 MB (JPG/PNG). Desain baru tidak memakainya, sehingga pengunjung dari iklan kehilangan visual yang sama dengan materi promosi.

## 2. Perilaku yang diminta

1. **Sumber gambar**, satu fungsi `ProgramPage::flyer()`:
   - Bila isian baru **"Flyer program"** di Admin → Courses → Edit, bagian "Isi halaman program (E-Learning Mandiri)" (`CourseProgramContent`) terisi, pakai itu.
   - Bila kosong, pakai **`courses.thumbnail`** yang sudah ada, supaya flyer langsung tampil kembali tanpa pekerjaan admin.
   - Bila keduanya kosong atau berkasnya tidak ada di disk, tidak ada elemen flyer sama sekali (tanpa gambar pengganti).
   - Unggahan baru memakai `ProgramUploads` (`program/{id}/flyer`) dan `IMAGE_RULES` yang ada (jpg/png/webp, maks 1 MB). Berkas lama dihapus saat diganti, dengan pola `ProgramUploads::delete`.
   - Simpan juga lebar dan tinggi gambar (dibaca dengan `getimagesize`) untuk atribut `width`/`height`.
   - Isian teks alternatif wajib, dengan bawaan judul kursus. Teks ini ikut dipindai aturan klaim (`$altClaims`), seperti gambar kartu materi.

2. **Versi ringan untuk halaman.** Flyer di `thumbnail` bisa 1,1 MB, padahal halaman ini menjadi tujuan iklan.
   - Saat flyer disimpan, dan sekali lewat perintah untuk thumbnail yang sudah ada, buat salinan **WebP lebar maks 800 px** dengan GD (`imagecreatefrom*`, `imagescale`, `imagewebp`, kualitas ±80). Simpan di `program/{id}/flyer/` dan catat jalurnya.
   - Halaman memakai salinan itu.
   - Bila GD/WebP tidak tersedia di server, atau konversi gagal, pakai berkas asli dan catat peringatan di log (halaman tidak boleh error).
   - Perintah: `php artisan program:flyers --dry-run`, lalu tanpa `--dry-run`. Idempoten, hanya untuk kursus yang belum punya salinan.

3. **Penempatan**, satu elemen `<img>` (jangan dirender dua kali):
   - **Desktop (≥ lg):** di **paling atas kartu beli** (kartu sticky di kanan hero), lebar penuh kartu, sudut membulat sama dengan kartu. Bila kursus punya pratinjau video (E6 7.4), flyer tetap tampil dan tombol "Pratinjau Kelas" diletakkan **di bawah** flyer, tidak menimpanya, karena flyer berisi teks.
   - **Ponsel:** aturan E6 "layar pertama 390×844 memuat label, judul, harga, tombol beli" tetap berlaku. Flyer tampil **di dalam kartu beli sesudah tombol beli dan daftar manfaat**, misalnya dengan `order-last lg:order-first` pada kolom flex kartu. Jangan diletakkan di atas harga.
   - Atribut gambar:
     - `width` dan `height` asli (mencegah CLS);
     - `alt` dari isian;
     - `decoding="async"`;
     - **tanpa** `loading="lazy"`, karena di desktop flyer berada di layar pertama dan menjadi LCP;
     - `fetchpriority="high"` hanya bila dipastikan tidak merusak LCP ponsel; bila ragu, jangan dipasang.
   - Gambar tidak boleh meregang: `h-auto w-full object-contain`, rasio mengikuti berkas (flyer bisa 1:1 atau 4:5).

4. **Klik flyer** membuka gambar ukuran penuh, yaitu berkas asli, di tab baru (`target="_blank" rel="noopener"`). Tidak perlu modal.

5. **Tempat lain tidak diubah:** checkout dan daftar kursus tetap memakai `thumbnail` seperti sekarang.

## 3. Di luar lingkup

- Galeri atau beberapa flyer per kursus.
- Kompresi gambar di tempat lain (daftar kursus, checkout).
- Mengubah urutan atau isi section lain di halaman program.

## 4. Selesai bila

- [ ] `professional-trainer` di produksi menampilkan flyer **tanpa admin mengunggah apa pun** (fallback `thumbnail` + salinan WebP dari `program:flyers`).
- [ ] Admin bisa mengunggah, mengganti, dan menghapus "Flyer program". Setelah dihapus, kembali memakai `thumbnail`.
- [ ] Desktop 1440 px: flyer di atas kartu beli, dan kartu sticky tetap utuh dalam tinggi layar 900 px (bila tidak muat, batasi tinggi flyer, mis. `max-h-[420px] object-contain`).
- [ ] Ponsel 390×844: layar pertama tetap memuat label E-Learning Mandiri, judul, harga, dan tombol beli. Flyer muncul sesudah tombol beli.
- [ ] Lighthouse mobile `professional-trainer` tetap memenuhi target E6: Performance ≥ 80, LCP < 2,5 detik, CLS < 0,1. Lampirkan angka sebelum dan sesudah di PR.
- [ ] Kursus tanpa flyer dan tanpa thumbnail tidak menampilkan elemen flyer, dan tidak ada galat.
- [ ] Konversi gagal (GD tanpa WebP, atau berkas rusak) tetap menampilkan berkas asli dan mencatat peringatan di log.
- [ ] Teks alternatif berklaim terlarang ditolak saat disimpan.
- [ ] Test baru mencakup semua butir di atas. Test E6/E5 lama tidak diubah.

## 5. Rilis

- Migrasi aditif bila perlu kolom, atau simpan di `courses.page_content` (JSON yang dipakai E5 untuk gambar lain seperti `preview_poster`). Pilih yang konsisten dengan E5.
- Setelah deploy:
  1. `php artisan program:flyers --dry-run`;
  2. `php artisan program:flyers`;
  3. cek `/courses/professional-trainer` di HP dan laptop.
- Rekomendasi untuk admin: unggah flyer khusus halaman berformat **WebP atau JPG ≤ 300 KB, lebar 800–1080 px**. Flyer feed Instagram 1080×1080 atau 1080×1350 cocok.
