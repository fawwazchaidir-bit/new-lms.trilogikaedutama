# L-12: thumbnail kursus di dashboard peserta tampil utuh

Instruksi: `docs/INSTRUKSI-DEV-L12-THUMBNAIL-DASHBOARD-UTUH.md` (di branch auditor; belum di `main`). Hanya view Blade dan `public/build`: tanpa migrasi, tanpa perubahan logika, tanpa menyentuh Livewire PHP, model, atau data. Flyer di halaman program (E20) tidak diubah.

## Masalah dan penyebab (terukur)

Thumbnail kursus produksi berbentuk persegi 1:1 (flyer 1600×1600). Katalog dan beranda memakai `aspect-square`, sehingga utuh. Dashboard peserta memakai kotak yang bukan persegi:

| Tempat | Kotak sebelum | Ukuran terukur (Chromium, 390 px / 1440 px) |
|---|---|---|
| Program aktif | `h-full min-h-[10rem]` di kolom `13rem` | 390: 286×286 (selebar layar, memakan layar pertama); 1440: **208×246** (lebih tinggi daripada lebar, sisi kiri-kanan flyer terpotong) |
| Program selesai | `h-36` di kolom flex | 390: 286×**98**; 1440: 344×**98** (kotak menyusut sampai ±100 px, atas-bawah terpotong parah) |

## Yang berubah

- **Program aktif** (`resources/views/livewire/user/dashboard.blade.php`): kotak gambar `aspect-square self-start`, gambar `h-full w-full object-cover`. Desktop (`md` ke atas): kolom `13rem`, tinggi ikut rasio persegi (208×208), tidak lagi melar mengikuti tinggi isi kartu. Ponsel: gambar persegi kecil `w-36` (144 px) di kiri atas dengan `mx-5 mt-4`, sebaris dengan padding isi kartu, bukan selebar layar.
- **Program selesai**: `h-36` diganti `aspect-square`; ponsel `w-36` kecil di kiri atas, `md` ke atas selebar kartu. Ditambah **`shrink-0`**: kartu selesai adalah kolom flex setinggi baris grid, dan tanpa `shrink-0` kotak `aspect-square` ikut menyusut tingginya (terukur 344×205 dan 144×95, tidak lagi persegi).
- **Tanpa thumbnail**: blok gradien pengganti berada di kotak persegi yang sama (`h-full w-full` di dalam kotak).
- **Gambar non-persegi lama** tetap diterima: `object-cover` memotong sedikit sisi panjangnya, sama seperti katalog. `object-contain` tidak dipakai (pita kosong tidak seragam).
- **Admin → Courses → Edit → Thumbnail**: teks bantu "Gunakan gambar persegi 1:1, misalnya 1080×1080 px. Gambar ini tampil di katalog, beranda, dan dashboard peserta." Tidak ada validasi rasio baru.
- `public/build` dibangun ulang (`storage/framework/views` dikosongkan dulu, lalu `npm run build`).

## Hasil terukur sesudahnya

| Lebar | Program aktif | Program selesai |
|---|---|---|
| 390 px | 144×144 (semua kartu, termasuk tanpa thumbnail) | 144×144 |
| 1440 px | 208×208 | 344×344 |

**Layar pertama ponsel.** Dashboard ponsel memuat sapaan dan empat kartu angka sebelum "Program aktif", sehingga kartu pertama tidak muat di layar pertama (844 px) baik sebelum maupun sesudah. Diukur dari puncak bagian "Program aktif": dasar tombol "Lanjutkan belajar" kartu pertama sebelumnya di 752 px, kini di **626 px** (126 px lebih atas), jadi **lebih baik**, bukan lebih buruk. Di 1440 px posisinya tidak berubah (332 px).

## Tangkapan layar (data contoh, flyer persegi 1600×1600 dengan bingkai dan penanda sudut agar pemotongan terlihat)

Sebelum (`main`) dan sesudah (branch ini), dashboard peserta:

| | Sebelum | Sesudah |
|---|---|---|
| **1440 px, Program aktif** | ![](l12-tangkapan-layar/dashboard-1440-sebelum-program-aktif.jpg) | ![](l12-tangkapan-layar/dashboard-1440-sesudah-program-aktif.jpg) |
| **1440 px, Program selesai** | ![](l12-tangkapan-layar/dashboard-1440-sebelum-program-selesai.jpg) | ![](l12-tangkapan-layar/dashboard-1440-sesudah-program-selesai.jpg) |
| **390 px, Program aktif** | ![](l12-tangkapan-layar/dashboard-390-sebelum-program-aktif.jpg) | ![](l12-tangkapan-layar/dashboard-390-sesudah-program-aktif.jpg) |
| **390 px, Program selesai** | ![](l12-tangkapan-layar/dashboard-390-sebelum-program-selesai.jpg) | ![](l12-tangkapan-layar/dashboard-390-sesudah-program-selesai.jpg) |

Bingkai emas dan keempat titik sudut flyer terlihat utuh sesudahnya; sebelumnya teks terbaca "EARNING", "rogram Training", "rainer (TOT)" seperti laporan pemilik.

## Tes

`tests/Feature/DashboardThumbnailPersegiTest.php` (7 tes, berkas baru): kotak gambar kedua bagian `aspect-square`, tanpa `h-36`, `min-h-[10rem]`, atau `h-full`; gambar `h-full w-full object-cover` (bukan `object-contain`); "Program aktif" `self-start` dan kecil di ponsel; "Program selesai" `shrink-0`; tanpa thumbnail: blok gradien di dalam kotak persegi tanpa galat; teks bantu 1:1 di admin; tidak ada validasi rasio. Pada view lama lima dari tujuh tes gagal.

## Catatan

- Standar rasio thumbnail kursus di seluruh LMS: 1:1.
- Pratinjau thumbnail di form admin (`w-32 h-20`) dan form pembuatan kursus/bundel tidak diubah (di luar instruksi); pratinjau admin berbentuk 4:2,5 sehingga thumbnail persegi tampak terpotong di sana saja. Bila diinginkan, bisa disamakan menjadi persegi di tugas kecil terpisah.
- Thumbnail lain berukuran tetap kecil persegi (`w-16 h-16`, `h-10`, `h-12`: ringkasan checkout, kelas, promo) tidak diubah.
