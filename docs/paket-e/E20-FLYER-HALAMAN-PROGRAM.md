# E20 — Flyer di halaman program (Paket E)

Instruksi: `docs/INSTRUKSI-DEV-E20-FLYER-HALAMAN-PROGRAM.md`. Halaman program (E6) tidak menampilkan flyer kursus; halaman lama menampilkannya dari `courses.thumbnail`. E20 mengembalikannya di kartu beli, dengan versi ringan agar halaman tujuan iklan tidak berat.

**Status:** lengkap di satu PR dari `main` @ `4817885`: logika dan penyimpanan, isian admin, salinan WebP, perintah `program:flyers`, tampilan di kartu beli, build ulang `public/build`, dan pengukuran Lighthouse (sandbox).

## Apa yang berubah

- **`ProgramPage::flyer()`** satu-satunya sumber "gambar apa yang tampil". Urutan: isian admin **Flyer program** lalu `courses.thumbnail` lalu tidak ada (tanpa elemen, tanpa gambar pengganti). Mengembalikan `url` (yang dirender: salinan WebP bila ada, selain itu berkas asli), `full_url` (berkas asli, untuk tautan klik), `width`/`height` (ukuran berkas di `url`), `alt`, `source` (`upload`/`thumbnail`), `optimized`. Dihitung sekali per halaman.
- **Admin → Courses → Edit → "Isi halaman program (E-Learning Mandiri)" → Gambar halaman → Flyer program:** unggah, ganti, hapus. Teks alternatif wajib (kosong = judul kursus), dipindai aturan klaim yang sama dengan teks alt gambar lain. Setelah dihapus, halaman kembali memakai thumbnail.
- **`FlyerOptimizer`:** salinan WebP lebar maks 800 px (GD, kualitas 80), dibuat saat flyer disimpan dan oleh perintah untuk thumbnail.
- **`php artisan program:flyers [--dry-run]`:** salinan untuk thumbnail yang sudah ada.
- **Tampilan:** satu `<img>` flyer di kartu beli (lihat "Tampilan" di bawah). Komponen `x-program.buy-card` dan `x-program.preview` berubah; `public/build` dibangun ulang (hanya CSS dan manifest: JS tidak berubah).
- Checkout dan daftar kursus **tidak berubah** (tetap memakai thumbnail). Tidak ada migrasi.

## Tampilan

Satu elemen `<img>` (tidak ada versi desktop dan ponsel terpisah) di dalam kartu beli (`aside` "Harga dan pembelian"), di blok `data-flyer-block`:

| Hal | Isi |
|---|---|
| Ponsel | Urutan DOM = urutan tampil: label, judul, harga, daftar manfaat, tombol beli, catatan, **lalu flyer**, lalu kartu promo. Layar pertama 390x844 tetap memuat label E-Learning Mandiri, judul, harga, dan tombol beli; flyer baru muncul di bawah tombol beli. |
| Desktop (`lg`, >= 1024 px) | Blok flyer naik ke paling atas kartu lewat `lg:order-first` (kolom flex kartu), lebar penuh kartu, sudut membulat. Tinggi dibatasi `lg:max-h-[clamp(220px,calc(100vh-500px),420px)]` dengan `object-contain`: pada layar 900 px tinggi maks 400 px sehingga kartu (770 px pada kursus uji dengan dua manfaat) muat utuh; pada laptop 768 px flyer maks 268 px; pada layar >= 920 px tinggi maks 420 px. Flyer yang lebih tinggi dari batas diperkecil dengan pita `soft-rose-2` di kiri-kanan, bukan dipotong. |
| Atribut | `src` = salinan WebP bila ada, selain itu berkas asli; `width`/`height` = ukuran berkas yang dirender; `alt` dari isian (bawaan judul kursus); `decoding="async"`; **tanpa** `loading="lazy"`; **tanpa** `fetchpriority` (tidak ada bedanya pada pengukuran, lihat Lighthouse). Kelas `block h-auto w-full object-contain`. |
| Klik | Tautan pembungkus `<a href="berkas asli" target="_blank" rel="noopener">`. Tanpa modal. |
| Pratinjau video | Bila kursus punya pelajaran pratinjau (E6 7.4), tombol **Pratinjau Kelas** ada di **bawah** flyer, di blok yang sama, dan tidak menimpa gambar. Karena flyer berisi teks dan dua gambar besar tidak muat di kartu sticky 900 px, tombolnya berupa tombol saja tanpa poster YouTube (komponen `x-program.preview` dengan `compact`). Dialog dan penanda `data-preview-*` sama, jadi skrip pratinjau tidak berubah. **Tanpa flyer**, pratinjau tetap poster + tombol di paling atas seperti E6. |
| Tanpa flyer | Tidak ada elemen apa pun (`data-flyer*` tidak ada) dan tidak ada gambar pengganti. Kartu beli tampil sama seperti sebelum E20. |

Perilaku sticky tidak diubah (`lg:sticky lg:top-6`). Kartu lebih tinggi dari sebelumnya (sekitar 770 px, dari sekitar 350 px tanpa flyer), jadi rentang menempelnya mengikuti tinggi kolom hero + silabus. Bila admin mengisi banyak manfaat atau kartu promo, kartu bisa lebih tinggi dari 900 px: kurangi tinggi flyer atau jumlah manfaat.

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
2. `/usr/local/bin/ea-php82 <APP>/artisan program:flyers` (**wajib**: tanpa salinan, halaman memuat thumbnail asli yang bisa 1 MB dan LCP ponsel jatuh jauh di atas 2,5 detik pada pengukuran sandbox). Ringkasan harus `gagal 0`. Bila `kode keluar 1` atau tertulis "tanpa dukungan WebP": minta hosting mengaktifkan WebP di ekstensi GD PHP 8.2; halaman tetap berfungsi dengan berkas asli.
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

Target E6 untuk `professional-trainer` (mobile): Performance >= 80, LCP < 2,5 detik, CLS < 0,1.

**Cara dan batas (jujur):** server dev lokal (`php -S`, DB uji), Lighthouse 13 mobile preset bawaan (throttling simulasi: 4x CPU, 1,6 Mbps, RTT 150 ms), Chromium headless, halaman diukur 3 kali per kondisi dan dilaporkan **median**. Tanpa jaringan sebenarnya dan font eksternal tidak termuat (diblokir sandbox). Kursus uji `professional-trainer` berisi flyer JPG 1080x1350 buatan GD, 911 KB, **penuh derau acak** (sengaja berat dikompres: lebih berat dari flyer desain sungguhan yang berisi warna datar dan teks). **Ini angka sandbox, bukan produksi.**

| Kondisi | Performance | LCP | CLS | TBT | Total halaman | Gambar flyer |
|---|---|---|---|---|---|---|
| **Sebelum** (halaman tanpa flyer = `main` @ `4817885`) | 100 | 826 ms | 0,0001 | 0 ms | 225 KB | tidak ada |
| **Sesudah** (flyer, salinan WebP dari `program:flyers`, tanpa `fetchpriority`; **yang dikirim**) | **99** | **2028 ms** | 0,0001 | 2 ms | 362 KB | 137 KB (WebP 800x1000) |
| Sesudah, salinan WebP + `fetchpriority="high"` (tidak dipakai) | 99 | 2030 ms | 0,0001 | 0 ms | 362 KB | 137 KB |
| Sesudah, **tanpa** salinan (perintah belum dijalankan): berkas asli | **78** | **6007 ms** | 0,0001 | 0 ms | 1137 KB | 911 KB (JPG asli) |
| Sesudah, tanpa salinan + `fetchpriority="high"` | 78 | 6005 ms | 0,0001 | 0 ms | 1137 KB | 911 KB |

Catatan:

- Pengukuran "Sebelum" diulang di sesi yang sama sesudah semua kondisi lain: Performance 100, LCP 830 ms. Pengukuran pertama pada `main` sebelum perubahan apa pun: Performance 100, LCP 808 ms, CLS 0,0001, total 225 KB.
- Di ponsel (412x823) flyer sebagian sudah terlihat di layar pertama (mulai y = 659), dan Lighthouse melaporkan **gambar flyer sebagai elemen LCP** (insight LCP: `aside > div > a > img`). LCP naik dari sekitar 0,8 detik ke sekitar 2,0 detik **hanya karena byte gambar**: FCP tetap sekitar 0,8 detik dan CLS tetap 0,0001 (atribut `width`/`height` mencegah geseran).
- **Dengan salinan WebP semua target E6 terpenuhi** (99, 2,03 detik, 0,0001), tetapi margin LCP ke batas 2,5 detik hanya sekitar 0,5 detik pada gambar uji ini. **Tanpa salinan, target E6 tidak terpenuhi** (Performance 78, LCP 6,0 detik): menjalankan `php artisan program:flyers` setelah deploy **wajib**, bukan opsional, untuk kursus yang flyernya dari thumbnail besar.
- `fetchpriority="high"` tidak mengubah angka apa pun (LCP 2028 vs 2030 ms; Performance sama). Tanpa petunjuk, Lighthouse mencatat permintaan flyer berprioritas Medium; dengan petunjuk, High; LCP tetap 2028 ms karena pada throttling simulasi waktunya ditentukan byte gambar, bukan antrean permintaan. Manfaat di produksi tidak terbukti, jadi **tidak dipasang** (instruksi: bila ragu, jangan).
- Unggahan admin lewat Flyer program juga dibuatkan salinan WebP 800 px. Flyer sungguhan (warna datar + teks) hampir pasti jauh lebih ringan dari 137 KB gambar derau ini, sehingga LCP-nya lebih rendah.
- Desktop tidak diukur dengan Lighthouse; di desktop yang diverifikasi adalah tata letak (lihat di bawah).

## Bukti browser (Playwright, Chromium, sandbox)

Halaman `/courses/{slug}` pada server dev lokal, font eksternal dan YouTube diblokir. Semua skenario: nol galat konsol, dan **tepat satu permintaan gambar flyer** per halaman (tidak ada permintaan ganda).

| Skenario | Hasil |
|---|---|
| Desktop 1440x900, flyer thumbnail 1080x1350 (salinan WebP) | Flyer di paling atas kartu beli, 360x400 px; kartu 770 px tinggi, bawah kartu di y = 874 < 900 (muat utuh). Gambar yang dimuat: WebP 800x1000. |
| Laptop 1366x768 | Flyer menyusut ke 268 px tinggi (batas mengikuti tinggi layar); kartu bawah di y = 742 < 768. |
| Ponsel 390x844 | Label E-Learning Mandiri (y 84), judul (y 117-196), harga (y 374), tombol beli (y 525-581) semuanya di layar pertama; flyer mulai di y = 659, sesudah tombol beli dan manfaat. |
| Kursus dengan pratinjau video, desktop dan ponsel | Flyer, lalu tombol Pratinjau Kelas di bawahnya (desktop y 496, flyer berakhir y 484; tidak tumpang tindih). Klik tombol membuka dialog dan membuat satu iframe. Tanpa poster YouTube. |
| Kursus tanpa flyer dan tanpa thumbnail | Tidak ada elemen flyer, tidak ada galat, kartu beli seperti sebelum E20. |
| Flyer unggahan vs thumbnail | Kursus dengan unggahan memuat `program/{id}/flyer/...` (alt dari isian); kursus thumbnail memuat salinan WebP. |
| Klik flyer | Membuka tab baru ke berkas asli (`/storage/thumbnails/...jpg`, 1080x1350), bukan salinan. |

Tangkapan layar disimpan di luar repo (scratchpad sesi). Gambar uji buatan GD, tanpa data produksi.

## Tidak terverifikasi

- Dukungan WebP di GD PHP 8.2 cPanel produksi (di sandbox PHP 8.3 ada). Perintah memeriksanya dan melapor.
- Waktu dan memori konversi pada hosting produksi dengan thumbnail aslinya (di sandbox hanya gambar uji ±0,9 MB).
- Angka Lighthouse produksi (jaringan, CDN, font, dan flyer sungguhan berbeda dari sandbox). Margin LCP dengan salinan WebP di sandbox sekitar 0,5 detik.
- Tampilan di perangkat nyata (Safari iOS, Android Chrome): diperiksa hanya di Chromium headless. Langkah 4 "Langkah setelah deploy" adalah pemeriksaan itu.
- Lighthouse desktop tidak diukur.
