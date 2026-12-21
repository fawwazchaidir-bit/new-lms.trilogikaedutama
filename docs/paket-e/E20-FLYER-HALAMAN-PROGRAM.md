# E20 — Flyer di halaman program (Paket E)

Instruksi: `docs/INSTRUKSI-DEV-E20-FLYER-HALAMAN-PROGRAM.md`. Halaman program (E6) tidak menampilkan flyer kursus; halaman lama menampilkannya dari `courses.thumbnail`. E20 mengembalikannya di kartu beli, dengan versi ringan agar halaman tujuan iklan tidak berat.

**Status dokumen ini per commit logika/admin/perintah:** `ProgramPage::flyer()`, isian admin, salinan WebP, dan perintah `program:flyers` sudah ada. Elemen `<img>` di kartu beli dan angka Lighthouse sesudahnya menyusul pada commit tampilan di PR yang sama (bagian "Pengukuran Lighthouse" di bawah diperbarui di sana).

## Apa yang berubah

- **`ProgramPage::flyer()`** satu-satunya sumber "gambar apa yang tampil". Urutan: isian admin **Flyer program** lalu `courses.thumbnail` lalu tidak ada (tanpa elemen, tanpa gambar pengganti). Mengembalikan `url` (yang dirender: salinan WebP bila ada, selain itu berkas asli), `full_url` (berkas asli, untuk tautan klik), `width`/`height` (ukuran berkas di `url`), `alt`, `source` (`upload`/`thumbnail`), `optimized`. Dihitung sekali per halaman.
- **Admin → Courses → Edit → "Isi halaman program (E-Learning Mandiri)" → Gambar halaman → Flyer program:** unggah, ganti, hapus. Teks alternatif wajib (kosong = judul kursus), dipindai aturan klaim yang sama dengan teks alt gambar lain. Setelah dihapus, halaman kembali memakai thumbnail.
- **`FlyerOptimizer`:** salinan WebP lebar maks 800 px (GD, kualitas 80), dibuat saat flyer disimpan dan oleh perintah untuk thumbnail.
- **`php artisan program:flyers [--dry-run]`:** salinan untuk thumbnail yang sudah ada.
- Checkout dan daftar kursus **tidak berubah** (tetap memakai thumbnail). Tidak ada migrasi.

## Penyimpanan (konsisten dengan E5)

Di `courses.page_content` (JSON), tanpa kolom baru. Berkas hanya di `storage/app/public/program/{id}/flyer/`.

| Kunci | Isi |
|---|---|
| `flyer` | jalur unggahan admin (`storage/program/{id}/flyer/...`) |
| `flyer_alt` | teks alternatif (bawaan judul kursus) |
| `flyer_width`, `flyer_height` | ukuran berkas asli (`getimagesize`) |
| `flyer_web` | salinan WebP unggahan: `{path, width, height}` (tidak ada bila salinan tidak dibuat) |
| `flyer_thumb` | catatan salinan thumbnail: `{source, width, height, web}`; `source` = nilai `courses.thumbnail` saat salinan dibuat; `web` null = berkas asli sudah cukup ringan |

- Kunci flyer **bukan isi halaman**: tidak dihitung `ProgramContent::hasOwnContent`, jadi menjalankan perintah atau mengunggah flyer tidak menyembunyikan "Tentang kelas ini" (cadangan `long_description`) pada kursus tanpa isi sendiri.
- Bila thumbnail diganti sesudah salinan dibuat, catatan jadi basi (`source` tidak cocok) dan diabaikan: halaman memakai thumbnail baru apa adanya sampai `program:flyers` dijalankan lagi (salinan lama dihapus saat salinan baru dibuat).
- **Kembali ke isi bawaan** (admin) menghapus flyer unggahan beserta salinannya, tetapi **menjaga** `flyer_thumb` (dibuat sistem, bukan isian admin).
- Berkas thumbnail asli tidak pernah diubah atau dihapus. Hanya folder `program/{id}/flyer/` yang ditulis atau dihapus.

## Cara admin mengunggah

1. Admin → Courses → Edit kursus → bagian "Isi halaman program (E-Learning Mandiri)" → **Flyer program**.
2. Pilih berkas, isi teks alternatif (jelaskan isi flyer; kosong = judul kursus), klik **Simpan isi halaman**.
3. Untuk kembali ke thumbnail: **Hapus flyer**, lalu simpan.

**Rekomendasi berkas:** WebP atau JPG, **maksimal 300 KB**, lebar **800 sampai 1080 px** (flyer feed Instagram 1080x1080 atau 1080x1350 cocok). Batas teknis form: jpg/png/webp, maksimal 1 MB, SVG ditolak, berkas harus gambar yang terbaca. Salinan WebP lebar maks 800 px dibuat otomatis; salinan hanya dipakai bila lebih ringan dari berkas yang diunggah.

## Perintah `program:flyers`

```
php artisan program:flyers --dry-run     # laporan saja: tidak menulis berkas, tidak mengubah data, tidak mencatat log
php artisan program:flyers               # buat salinan
```

- Hanya **kursus terbit** (yang dilayani halaman program) dengan thumbnail berkas lokal. Kursus draf dilewati: jalankan lagi setelah terbit.
- Dilewati: sudah punya flyer unggahan (yang berkasnya ada), thumbnail berupa URL luar, berkas tidak ada, atau sudah ada salinan untuk thumbnail yang sama.
- **Idempoten:** jalan kedua melaporkan `salinan baru 0` dan tidak mengubah apa pun. Thumbnail yang sudah cukup ringan dicatat ("asli sudah cukup") agar tidak dicoba lagi. Konversi yang gagal tidak dicatat, jadi dicoba lagi pada jalan berikutnya.
- `--dry-run` tetap menghitung perkiraan ukuran salinan (di memori) sehingga laporannya nyata.
- **Kode keluar:** `0` bila perintah berjalan, **walau sebagian kursus gagal** (jumlahnya dilaporkan; halaman tetap memakai berkas asli, jadi tidak ada yang rusak). `1` hanya bila GD di server tanpa dukungan WebP (perintah tidak bisa bekerja sama sekali; halaman tetap memakai berkas asli).
- Keluaran hanya memuat slug, id kursus, dan ukuran berkas. Tanpa data pembeli atau pengguna.

Contoh keluaran:

```
Membuat salinan WebP untuk thumbnail kursus terbit yang belum punya salinan.
  - professional-trainer (id 2): thumbnail 911 KB, 1080x1350 -> salinan WebP 800x1000, 137 KB

Ringkasan: kursus diperiksa 1 | salinan baru 1 | asli sudah cukup 0 | dilewati 0 | gagal 0
```

## Langkah setelah deploy (pemilik)

Ganti `<APP>` dengan folder aplikasi di cPanel.

1. `/usr/local/bin/ea-php82 <APP>/artisan program:flyers --dry-run` lalu baca laporannya: `professional-trainer` harus muncul dengan perkiraan salinan jauh lebih kecil dari thumbnail.
2. `/usr/local/bin/ea-php82 <APP>/artisan program:flyers`. Ringkasan harus `gagal 0`. Bila `kode keluar 1` atau tertulis "tanpa dukungan WebP": minta hosting mengaktifkan WebP di ekstensi GD PHP 8.2; halaman tetap berfungsi dengan berkas asli.
3. Jalankan sekali lagi: harus `salinan baru 0`.
4. Buka `/courses/professional-trainer` di **HP dan laptop**: flyer tampil di kartu beli, klik membuka gambar penuh di tab baru. Di HP flyer ada di bawah tombol beli dan daftar manfaat; layar pertama tetap memuat label, judul, harga, dan tombol beli.
5. `storage/logs/laravel*.log`: tidak ada baris `Flyer program: salinan WebP tidak dibuat` baru. Baris itu berarti satu berkas jatuh ke versi asli (halaman tidak error).

Pembatalan: kode lama tidak membaca kunci flyer, jadi mengembalikan kode aman. Salinan di `program/{id}/flyer/` boleh dibiarkan atau dihapus.

## Batas dan perilaku saat gagal

- **Gagal tidak pernah membuat halaman error:** GD tanpa WebP, berkas rusak atau ukuran 0, jenis tidak didukung (hanya jpg/png/webp), atau gambar terlalu besar = berkas asli dipakai dan satu `Log::warning` dicatat (hanya jalur berkas dan alasan).
- **Memori:** ukuran piksel dibaca dari header sebelum dekode. Gambar di atas 24 juta piksel, atau yang perkiraan memorinya (sekitar 5 byte per piksel) melebihi separuh memori PHP yang tersisa, tidak didekode. Berkas sumber di atas 8 MB tidak dibaca.
- **Salinan tidak pernah lebih besar dari asli:** bila WebP hasil konversi tidak lebih kecil dari berkas asli, berkas asli yang dipakai (ini lebih ketat dari "lebar asli maks 800 px": berlaku untuk lebar berapa pun).
- Transparansi PNG (termasuk PNG 8-bit berpalet) dijaga. Gambar tidak pernah diperbesar.
- Thumbnail berupa **URL luar** (`http...`) tidak dipakai sebagai flyer (tidak bisa diperiksa atau dioptimalkan); unggah lewat Flyer program. Thumbnail di produksi berkas lokal.
- Berkas ada di disk tetapi bukan gambar yang terbaca: tanpa elemen (bukan gambar rusak).
- Orientasi EXIF tidak diproses: flyer hasil ekspor desain tidak memakainya. Foto ponsel yang diputar lewat EXIF bisa tampil miring pada salinan WebP.

## Pengukuran Lighthouse (sandbox)

Angka sandbox: server dev lokal (`php -S`, DB uji), tanpa jaringan sebenarnya (font eksternal tidak termuat), Lighthouse mobile bawaan (throttling simulasi), Chromium headless. **Bukan angka produksi.** Kursus uji `professional-trainer` dengan thumbnail JPG buatan GD ±0,9 MB; median 3 kali.

| Kondisi | Performance | LCP | CLS | TBT | Gambar |
|---|---|---|---|---|---|
| Sebelum (`main` @ `4817885`, tanpa flyer) | 100 | 808 ms | 0,0001 | 0 ms | tidak ada flyer; total 225 KB |
| Sesudah | belum diukur: elemen flyer di kartu beli belum dipasang pada commit ini | | | | |

## Tidak terverifikasi

- Dukungan WebP di GD PHP 8.2 cPanel produksi (di sandbox PHP 8.3 ada). Perintah memeriksanya dan melapor.
- Waktu dan memori konversi pada hosting produksi dengan thumbnail aslinya (di sandbox hanya gambar uji ±0,9 MB).
- Angka Lighthouse produksi.
