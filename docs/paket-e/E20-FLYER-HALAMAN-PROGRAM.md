# E20 — Flyer di halaman program (Paket E)

Instruksi: `docs/INSTRUKSI-DEV-E20-FLYER-HALAMAN-PROGRAM.md`. Halaman program (E6) tidak menampilkan flyer kursus; halaman lama menampilkannya dari `courses.thumbnail`. E20 mengembalikannya di kartu beli, dengan versi ringan agar halaman tujuan iklan tidak berat.

**Status:** lengkap di satu PR dari `main` @ `4817885`: logika dan penyimpanan, isian admin, salinan WebP, perintah `program:flyers`, tampilan di kartu beli, build ulang `public/build`, dan pengukuran Lighthouse (sandbox). Perbaikan atas audit (E20-1 sampai E20-3) ada di bagian "Perbaikan atas audit" di bawah.

> **Penting: perintah `program:flyers` dijalankan MANUAL, dan jangan menyalakan `schedule:run` demi fitur ini.** Produksi sengaja belum memasang `schedule:run` untuk LMS (`docs/ops/CRON-CPANEL.md` bagian 1): menyalakannya akan ikut menjalankan `notifications:send-reminders` untuk pertama kali, dan itu keputusan terpisah, bukan bagian E20. Thumbnail yang disimpan lewat admin otomatis mendapat salinan; selain itu perintahnya dijalankan dengan tangan (lihat "Kapan perintah dijalankan").

## Apa yang berubah

- **`ProgramPage::flyer()`** satu-satunya sumber "gambar apa yang tampil". Urutan: isian admin **Flyer program** lalu `courses.thumbnail` lalu tidak ada (tanpa elemen, tanpa gambar pengganti). Mengembalikan `url` (yang dirender: salinan WebP bila ada, selain itu berkas asli), `full_url` (berkas asli, untuk tautan klik), `width`/`height` (ukuran berkas di `url`), `alt`, `source` (`upload`/`thumbnail`), `optimized`. Dihitung sekali per halaman.
- **Admin → Courses → Edit → "Isi halaman program (E-Learning Mandiri)" → Gambar halaman → Flyer program:** unggah, ganti, hapus. Teks alternatif wajib (kosong = judul kursus), dipindai aturan klaim yang sama dengan teks alt gambar lain. Setelah dihapus, halaman kembali memakai thumbnail. Kolom teks pengganti terkunci selama kursus memakai thumbnail (alt-nya judul kursus) dan aktif begitu ada flyer unggahan.
- **`FlyerOptimizer`:** salinan WebP lebar maks 800 px (GD, kualitas 80), dibuat saat flyer disimpan, saat thumbnail disimpan lewat admin (`ProgramFlyerCopies::refresh`), dan oleh perintah untuk thumbnail yang sudah ada (`ProgramFlyerCopies::sync`). Orientasi EXIF JPEG (foto ponsel) diterapkan pada salinan.
- **`php artisan program:flyers [--dry-run]`:** salinan untuk thumbnail yang sudah ada. **Dijalankan manual**: sekali setelah deploy, dan setiap kali thumbnail kursus diganti di luar admin (lihat "Kapan perintah dijalankan"). Thumbnail yang disimpan lewat admin mendapat salinan otomatis.
- **Tampilan:** satu `<img>` flyer di kartu beli (lihat "Tampilan" di bawah). Komponen `x-program.buy-card` dan `x-program.preview` berubah; `public/build` dibangun ulang (hanya CSS dan manifest: JS tidak berubah).
- Checkout dan daftar kursus **tidak berubah** (tetap memakai thumbnail). Tidak ada migrasi.

## Tampilan

Satu elemen `<img>` (tidak ada versi desktop dan ponsel terpisah) di dalam kartu beli (`aside` "Harga dan pembelian"), di blok `data-flyer-block`:

| Hal | Isi |
|---|---|
| Ponsel | Urutan DOM = urutan tampil: label, judul, harga, daftar manfaat, tombol beli, catatan, **lalu flyer**, lalu kartu promo. Layar pertama 390x844 tetap memuat label E-Learning Mandiri, judul, harga, dan tombol beli; flyer baru muncul di bawah tombol beli. |
| Desktop (`lg`, >= 1024 px) | Blok flyer naik ke paling atas kartu lewat `lg:order-first` (kolom flex kartu), lebar penuh kartu, sudut membulat. **Tinggi flyer dibatasi mengikuti isi kartu**, bukan angka tetap: `lg:max-h-[clamp(160px,calc(100vh - var(--flyer-reserve)),420px)]` dengan `object-contain`, dan `--flyer-reserve` diisi server dari `ProgramPage::flyerReserve()` (perkiraan tinggi isi kartu selain flyer + 43 px ruang napas). Kartu standar (harga, 2 manfaat, tombol beli, catatan, tautan in-house) = 500: flyer 400 px pada layar 900 dan 420 px pada layar >= 920. Batch dan kuota, harga coret, catatan harga, tombol pratinjau, manfaat bonus, kartu promo, dan in-house memendekkan flyer (lihat tabel "Tinggi kartu" di bawah). Flyer yang lebih tinggi dari batas diperkecil dengan pita `soft-rose-2` di kiri-kanan, bukan dipotong. |
| Atribut | `src` = salinan WebP bila ada, selain itu berkas asli; `width`/`height` = ukuran berkas yang dirender; `alt` dari isian (bawaan judul kursus); `decoding="async"`; **tanpa** `loading="lazy"`; **tanpa** `fetchpriority` (tidak ada bedanya pada pengukuran, lihat Lighthouse). Kelas `block h-auto w-full object-contain`. |
| Klik | Tautan pembungkus `<a href="berkas asli" target="_blank" rel="noopener">`. Tanpa modal. |
| Pratinjau video | Bila kursus punya pelajaran pratinjau (E6 7.4), tombol **Pratinjau Kelas** ada di **bawah** flyer, di blok yang sama, dan tidak menimpa gambar. Karena flyer berisi teks dan dua gambar besar tidak muat di kartu sticky 900 px, tombolnya berupa tombol saja tanpa poster YouTube (komponen `x-program.preview` dengan `compact`). Dialog dan penanda `data-preview-*` sama, jadi skrip pratinjau tidak berubah. **Tanpa flyer**, pratinjau tetap poster + tombol di paling atas seperti E6. |
| Tanpa flyer | Tidak ada elemen apa pun (`data-flyer*` tidak ada) dan tidak ada gambar pengganti. Kartu beli tampil sama seperti sebelum E20. |

Perilaku sticky tidak diubah (`lg:sticky lg:top-6`). Kartu lebih tinggi dari sebelumnya (857 px dengan flyer 400 px dan tautan in-house, dari sekitar 457 px tanpa flyer), jadi rentang menempelnya mengikuti tinggi kolom hero + silabus: pada kursus dengan kolom kiri pendek, kartu tidak punya jarak tempuh untuk menempel.

### Tinggi kartu (Chromium, 1440x900, tautan in-house menyala)

Diukur pada kursus uji (klon professional-trainer, flyer 1080x1350). "Muat" = bawah kartu saat menempel (24 px + tinggi kartu) <= tinggi layar. Tombol beli selalu di atas lipatan (y paling bawah 784 px pada layar 900).

| Isi kartu selain kartu standar | Flyer | Kartu | Muat 900 px |
|---|---|---|---|
| (standar) | 400 px | 857 px | ya (bawah 881) |
| + batch dan kuota | 331 px | 857 px | ya |
| + harga coret | 378 px | 857 px | ya |
| + catatan harga dua baris | 359 px | 857 px | ya |
| + pratinjau video | 342 px | 857 px | ya |
| + manfaat bonus | 357 px | 857 px | ya |
| + satu kartu promo | 168 px | 857 px | ya |
| + batch dan satu kartu promo | 160 px (lantai) | 918 px | tidak (bawah 942) |
| + dua kartu promo | 160 px (lantai) | 1082 px | tidak |
| kartu kaya (batch, kuota, harga coret, catatan, pratinjau, dua promo) | 160 px (lantai) | 1253 px | tidak (tombol beli y 657-715, di layar) |

Perkiraan tinggi di server dikalibrasi dari ukuran ini (kartu standar 370 px tanpa tautan in-house; +87 in-house; +69 batch dan kuota; +22 harga coret; +21 catatan harga; +58 pratinjau; +43 tiap manfaat ke-3; +232 tiap kartu promo) dan meleset paling banyak belasan piksel pada contoh di atas; teks yang membungkus tidak seperti contoh bisa meleset lebih. Flyer tidak pernah lebih pendek dari 160 px: pada kartu yang sangat penuh (dua kartu promo, atau batch + promo) kartu tetap lebih tinggi dari layar dan bagian bawahnya (kartu promo, tautan in-house) baru terlihat setelah kolom hero + silabus habis digulir. Itu keputusan: flyer yang lebih pendek dari itu tidak terbaca, dan tombol beli tetap di atas lipatan. Untuk kartu yang lebih ringkas, kurangi kartu promo yang dilampirkan ke kursus (maks 2 tampil).

## Penyimpanan (konsisten dengan E5)

Di `courses.page_content` (JSON), tanpa kolom baru. Berkas hanya di `storage/app/public/program/{id}/flyer/`.

| Kunci | Isi |
|---|---|
| `flyer` | jalur unggahan admin (`storage/program/{id}/flyer/...`) |
| `flyer_alt` | teks alternatif (bawaan judul kursus) |
| `flyer_width`, `flyer_height` | ukuran berkas asli (`getimagesize`) |
| `flyer_web` | salinan WebP unggahan: `{path, width, height}` (tidak ada bila salinan tidak dibuat) |
| `flyer_thumb` | catatan salinan thumbnail: `{source, signature, width, height, web}`; `source` = nilai `courses.thumbnail` saat salinan dibuat; `signature` = ukuran-waktu ubah berkasnya; `web` null = berkas asli sudah cukup ringan |

- Kunci flyer **bukan isi halaman**: tidak dihitung `ProgramContent::hasOwnContent`, jadi menjalankan perintah atau mengunggah flyer tidak menyembunyikan "Tentang kelas ini" (cadangan `long_description`) pada kursus tanpa isi sendiri.
- Bila thumbnail diganti sesudah salinan dibuat, atau berkasnya ditimpa di jalur yang sama (mis. unggah ulang lewat File Manager cPanel), catatan jadi basi (`source` atau `signature` tidak cocok) dan diabaikan: halaman memakai berkas asli apa adanya sampai salinan dibuat ulang (salinan lama dihapus saat salinan baru dibuat). Salinan dibuat ulang **otomatis bila thumbnail disimpan lewat admin** (Courses atau Edit kursus, lihat "Thumbnail yang disimpan lewat admin"). Untuk penggantian di **luar admin** (File Manager cPanel, perubahan data langsung), jalankan `php artisan program:flyers` dengan tangan: tidak ada jadwal otomatis (lihat "Kapan perintah dijalankan"). Mengganti flyer sesudah rilis paling mudah lewat unggahan "Flyer program" (dioptimalkan saat disimpan).
- **Kembali ke isi bawaan** (admin) menghapus flyer unggahan beserta salinannya, tetapi **menjaga** `flyer_thumb` (dibuat sistem, bukan isian admin). Bila kursus punya flyer unggahan dan thumbnail-nya berganti selama itu, salinan thumbnail baru dibuat saat itu juga (lihat "Thumbnail yang disimpan lewat admin").
- Berkas thumbnail asli tidak pernah diubah atau dihapus. Hanya folder `program/{id}/flyer/` yang ditulis atau dihapus.

## Cara admin mengunggah

1. Admin → Courses → Edit kursus → bagian "Isi halaman program (E-Learning Mandiri)" → **Flyer program**.
2. Pilih berkas, isi teks alternatif (jelaskan isi flyer; kosong = judul kursus), klik **Simpan isi halaman**.
3. Untuk kembali ke thumbnail: **Hapus flyer**, lalu simpan.

**Rekomendasi berkas:** WebP atau JPG, **maksimal 300 KB**, lebar **800 sampai 1080 px** (flyer feed Instagram 1080x1080 atau 1080x1350 cocok). Batas teknis form: jpg/png/webp, maksimal 1 MB, SVG ditolak, berkas harus gambar yang terbaca. Salinan WebP lebar maks 800 px dibuat otomatis; salinan hanya dipakai bila lebih ringan dari berkas yang diunggah.

## Thumbnail yang disimpan lewat admin (otomatis)

Admin → Courses (simpan kursus dan tombol status) dan Admin → Edit kursus memanggil `ProgramFlyerCopies::refresh` **sesudah** data kursus tersimpan. Isi halaman program ("Hapus flyer" lalu **Simpan isi halaman**, atau **Kembali ke isi bawaan**) memanggilnya juga, tetapi hanya bila flyer unggahan baru saja hilang:

- Kursus **terbit** dengan thumbnail berkas lokal: salinan WebP dibuat (atau diperbarui bila thumbnail diganti atau berkasnya ditimpa) dan dicatat di `page_content.flyer_thumb`. Salinan lama dihapus (hanya di `program/{id}/flyer/`); thumbnail asli tidak pernah disentuh. Kursus **draf** tidak diproses: salinan dibuat saat kursus diterbitkan (tombol status di Courses, atau status Published di Edit kursus) atau disimpan lagi sesudah terbit.
- **Tidak ada pekerjaan** bila catatan masih berlaku (hanya memeriksa tanda tangan berkas: ukuran dan waktu ubah), bila kursus punya flyer unggahan admin yang berkasnya ada, bila GD tanpa WebP, atau bila thumbnail bukan berkas lokal.
- Thumbnail dikosongkan, diubah ke URL luar, atau jalur tidak aman: salinan lama dan kunci `flyer_thumb` dibersihkan.
- **Menyimpan kursus tidak gagal karena salinan.** Galat yang bisa ditangkap (berkas rusak, disk, database) ditelan; fatal error PHP seperti kehabisan waktu atau memori tidak bisa ditangkap (lihat "Tidak terverifikasi"); penjaga memori `FlyerOptimizer` menolak gambar yang terlalu besar sebelum itu terjadi. Data kursus sudah tersimpan sebelum hook berjalan. Dua pesan log berbeda: galat tak terduga di hook dicatat satu `Log::warning` "salinan thumbnail tidak diperbarui saat kursus disimpan" yang hanya memuat id kursus dan nama kelas galat; kegagalan konversi yang terduga (berkas rusak, GIF, folder tujuan menolak tulis) dicatat `FlyerOptimizer` sebagai "Flyer program: salinan WebP tidak dibuat, memakai berkas asli." dengan jalur thumbnail dan alasannya, tanpa id kursus. Halaman tetap memakai berkas asli sampai salinan berhasil dibuat.
- Hak akses tidak berubah: hook mengikuti alur simpan yang sudah diotorisasi (instruktur hanya kursusnya sendiri). Checkout dan daftar kursus tidak berubah (kolom `thumbnail` tetap berkas asli).
- **Kapan konversi terjadi:** setiap kali **belum ada catatan yang berlaku** untuk thumbnail itu, yaitu thumbnail baru atau diganti, berkas yang ditimpa, dan **simpan pertama sesudah deploy** atas kursus terbit yang sudah punya thumbnail tetapi belum dibuatkan salinan lewat `program:flyers` (mengubah judul saja pun memicunya sekali). Sesudah tercatat, menyimpan kursus hanya memeriksa tanda tangan berkas. **Konversi yang gagal tidak dicatat**: thumbnail GIF (form mengizinkan `image`, sedangkan salinan hanya dibuat dari jpg, png, atau webp), berkas rusak, atau folder `program/{id}/flyer/` yang tidak bisa ditulis dicoba lagi pada **setiap** simpan, dan tiap percobaan menulis satu `Log::warning`. Simpanan tetap berhasil dan halaman tetap memakai berkas asli; jenis yang tidak didukung gagal cepat, tetapi folder yang tidak bisa ditulis mengulang dekode dan enkode penuh pada tiap simpan (±180 ms di sandbox). Konversi yang berhasil (di sandbox, PHP CLI, satu kali ukur: 177 ms untuk JPG derau 1080x1350 dan 228 ms untuk 1600x2000; produksi tidak diukur) hanya terjadi sekali per thumbnail. Perbaikannya di sumber: ganti thumbnail ke jpg, png, atau webp yang sah. Penjaga memori `FlyerOptimizer` tetap berlaku.
- **Selama kursus punya flyer unggahan**, salinan thumbnail tidak dibuat (tidak ada yang memakainya), jadi thumbnail yang diganti pada masa itu belum punya salinan dan salinan lamanya tertinggal di disk. Salinan baru dibuat (dan yang lama dihapus) saat flyer unggahan dihapus: **Hapus flyer** lalu **Simpan isi halaman**, atau **Kembali ke isi bawaan**. Keduanya memanggil `refresh` sesudah data tersimpan, tidak pernah gagal karena salinan, dan tidak mengonversi lagi bila catatan sudah berlaku. Penggantian thumbnail di **luar admin** tetap memerlukan `php artisan program:flyers` dengan tangan.

## Kapan perintah dijalankan

`php artisan program:flyers` **dijalankan manual** (cPanel → Terminal). Tidak ada jadwal yang diandalkan:

1. **Sekali setelah deploy** (langkah pemilik di bawah: `--dry-run`, lalu nyata, lalu ulang = salinan baru 0).
2. **Setiap kali thumbnail kursus diganti di luar admin**: File Manager cPanel (unggah ulang di jalur yang sama), atau perubahan data langsung. Thumbnail yang diganti lewat admin tidak memerlukan ini.
3. Setelah kursus draf yang sudah punya thumbnail diterbitkan **di luar admin** (data langsung); lewat tombol status di admin salinan dibuat otomatis.

**Jangan menyalakan `schedule:run` demi fitur ini.** Produksi sengaja belum memasangnya untuk LMS (`docs/ops/CRON-CPANEL.md` bagian 1): menyalakannya ikut menjalankan `notifications:send-reminders` untuk pertama kali, dan itu keputusan terpisah. Baris `Schedule::command('program:flyers')` di `routes/console.php` sengaja dibiarkan tetapi **tidak diandalkan**: ia hanya berlaku bila suatu hari pemilik memutuskan memasang scheduler. Perintahnya idempoten, jadi menjalankannya berulang tidak berbahaya.

## Perintah `program:flyers`

```
php artisan program:flyers --dry-run     # laporan saja: tidak menulis berkas, tidak mengubah data, tidak mencatat log
php artisan program:flyers               # buat salinan
```

- Hanya **kursus terbit** (yang dilayani halaman program) dengan thumbnail berkas lokal. Kursus draf dilewati: jalankan lagi setelah terbit.
- Dilewati: sudah punya flyer unggahan (yang berkasnya ada), thumbnail berupa URL luar, berkas tidak ada (atau folder), atau sudah ada salinan untuk thumbnail yang sama (jalur sama dan berkas belum ditimpa).
- **Satu kursus bermasalah tidak menghentikan yang lain:** galat tak terduga pada satu kursus (disk, DB, berkas yang berubah di tengah jalan) dihitung `gagal`, dicetak tanpa pesan galatnya, dicatat satu `Log::warning` (id kursus dan nama kelas galat), dan kursus berikutnya tetap diproses. Thumbnail yang berupa folder dilewati.
- **Idempoten:** jalan kedua melaporkan `salinan baru 0` dan tidak mengubah apa pun. Thumbnail yang sudah cukup ringan dicatat ("asli sudah cukup") agar tidak dicoba lagi. Konversi yang gagal tidak dicatat, jadi dicoba lagi pada jalan berikutnya.
- `--dry-run` tetap menghitung perkiraan ukuran salinan (di memori) sehingga laporannya nyata.
- **Aman terhadap simpanan admin:** hasil dicatat dengan transaksi dan baca-ulang terkunci, hanya kunci `flyer_thumb` yang diubah. Bila selama konversi kursus dihapus, atau thumbnail diganti atau berkasnya ditimpa, hasil yang basi **tidak dicatat**: salinan yang baru ditulis dihapus dan kursus dihitung `dilewati` (bukan `gagal`); jalankan lagi untuk mendapat salinan thumbnail yang baru.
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
5. `storage/logs/laravel*.log`: tidak ada baris `Flyer program: salinan WebP tidak dibuat` atau `Flyer program: kursus dilewati karena galat tak terduga` baru. Baris itu berarti satu berkas jatuh ke versi asli (halaman tidak error).
6. **Jangan menyalakan `schedule:run` untuk fitur ini** (lihat "Kapan perintah dijalankan"): tidak ada cron yang perlu dipasang atau diperiksa. Sesudah ini, thumbnail yang diganti lewat admin mendapat salinan sendiri; bila thumbnail diganti di luar admin (File Manager cPanel), jalankan `program:flyers` dengan tangan.

Pembatalan: kode lama tidak membaca kunci flyer, tetapi **tidak mengabaikannya** saat memutuskan apakah kursus punya isi halaman sendiri: pada kode lama `page_content` yang tidak kosong dianggap isi sendiri, sehingga kursus tanpa entri config yang `page_content`-nya hanya berisi catatan flyer (setelah `program:flyers`, atau setelah admin mengunggah flyer) kehilangan bagian cadangan "Tentang kelas ini" dari `long_description`. Bila rilis dibatalkan SESUDAH salinan dibuat (perintah dijalankan, atau thumbnail disimpan lewat admin), kosongkan catatan salinannya (phpMyAdmin; periksa dulu dengan `SELECT`, lalu `UPDATE`):

```sql
SELECT id, slug FROM courses WHERE JSON_LENGTH(page_content) = 1 AND JSON_CONTAINS_PATH(page_content, 'one', '$.flyer_thumb');
UPDATE courses SET page_content = NULL WHERE JSON_LENGTH(page_content) = 1 AND JSON_CONTAINS_PATH(page_content, 'one', '$.flyer_thumb');
```

Kursus yang flyernya diunggah admin (kunci `flyer`, `flyer_alt`, ...) dihapus flyernya lewat admin lebih dulu ("Hapus flyer"). Atau terima hilangnya "Tentang kelas ini" sementara. Salinan di `program/{id}/flyer/` boleh dibiarkan atau dihapus.

## Batas dan perilaku saat gagal

- **Gagal tidak pernah membuat halaman error:** GD tanpa WebP, berkas rusak atau ukuran 0, jenis tidak didukung (hanya jpg/png/webp), atau gambar terlalu besar = berkas asli dipakai dan satu `Log::warning` dicatat (hanya jalur berkas dan alasan).
- **Memori:** ukuran piksel dibaca dari header sebelum dekode. Gambar di atas 24 juta piksel, atau yang perkiraan memorinya (sekitar 5 byte per piksel) melebihi separuh memori PHP yang tersisa, tidak didekode. Berkas sumber di atas 8 MB tidak dibaca.
- **Salinan tidak pernah lebih besar dari asli:** bila WebP hasil konversi tidak lebih kecil dari berkas asli, berkas asli yang dipakai (ini lebih ketat dari "lebar asli maks 800 px": berlaku untuk lebar berapa pun).
- Transparansi PNG (termasuk PNG 8-bit berpalet) dijaga. Gambar tidak pernah diperbesar.
- Thumbnail berupa **URL luar** (`http...`) tidak dipakai sebagai flyer (tidak bisa diperiksa atau dioptimalkan); unggah lewat Flyer program. Thumbnail di produksi berkas lokal.
- Berkas ada di disk tetapi bukan gambar yang terbaca: tanpa elemen (bukan gambar rusak).
- **Orientasi EXIF** JPEG (foto ponsel) diterapkan pada salinan WebP, dan ukuran yang dicatat untuk `width`/`height` adalah ukuran sebagaimana tampil (ditukar untuk orientasi 5-8), jadi salinan dan berkas asli yang terbuka saat diklik sama arahnya. Dibaca langsung dari segmen APP1 (tanpa ekstensi `exif` PHP). Diperiksa di Chromium dengan JPEG 1200x800 berorientasi 6: salinan 800x1200 dan berkas asli yang terbuka 800x1200. PNG dan WebP tidak dibaca EXIF-nya.
- **Teks pengganti (alt) flyer hanya dipindai klaim bersyarat** (`$altClaims`: bonus, sertifikat 2 halaman, kode diskon/alumni), persis seperti alt gambar halaman lain dan sesuai instruksi. Frasa dari `program_pages.forbidden_phrases` (mis. "sesi live", "sertifikat kompetensi BNSP", "16 JPL") **tidak** ditolak pada alt. Flyer adalah gambar berteks promosi dan alt-nya tampil di HTML publik, jadi pemilik perlu memutuskan apakah flyer harus mengikuti aturan penuh; bila ya, ganti `$altClaims` dengan `[new NoForbiddenClaims($this->courseId)]` untuk `flyer_alt` (satu baris) dan sesuaikan satu tes.
- **Urutan fokus keyboard di desktop tidak sama dengan urutan visual.** Flyer dan tombol pratinjau tampil di atas harga dan tombol beli lewat `lg:order-first`, tetapi urutan DOM tetap tombol beli, flyer, pratinjau (Tab dari tombol beli melompat ke tautan flyer yang secara visual di atas). Ini kompromi bawaan instruksi dengan satu `<img>`: memindahkan flyer ke awal DOM menyelaraskan desktop tetapi mengacaukan urutan di ponsel (flyer harus sesudah tombol beli). Tombol beli tetap fokus pertama di kartu.
- Perkiraan tinggi isi kartu (`flyerReserve`) adalah perkiraan dari ukuran kartu uji, bukan pengukuran di browser pembaca: lihat tabel "Tinggi kartu".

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
- Pengukuran ulang independen oleh peninjau (sandbox yang sama, 3 kali, median): dengan salinan Performance 100 dan LCP 1806 ms, tanpa salinan 83 dan 4805 ms. Angkanya berbeda dari tabel (varians sandbox), kesimpulannya sama: target E6 terpenuhi hanya dengan salinan.
- Perubahan batas tinggi flyer (desktop saja) dan build CSS ulang tidak mengubah kelas atau byte untuk ponsel, jadi angka Lighthouse mobile di atas tidak diukur ulang.
- Desktop tidak diukur dengan Lighthouse; di desktop yang diverifikasi adalah tata letak (lihat di bawah).

## Bukti browser (Playwright, Chromium, sandbox)

Halaman `/courses/{slug}` pada server dev lokal, font eksternal dan YouTube diblokir. Semua skenario: nol galat konsol, dan **tepat satu permintaan gambar flyer** per halaman (tidak ada permintaan ganda).

| Skenario | Hasil |
|---|---|
| Desktop 1440x900, flyer thumbnail 1080x1350 (salinan WebP) | Flyer di paling atas kartu beli, 360x400 px; kartu standar dengan tautan in-house 857 px, bawah kartu saat menempel di y = 881 < 900 (muat utuh), tombol beli y 726-784. Gambar yang dimuat: WebP 800x1000. Kartu yang lebih penuh: lihat tabel "Tinggi kartu". |
| Laptop 1366x768 | Flyer menyusut ke 268 px tinggi (batas mengikuti tinggi layar); kartu 725 px, bawah saat menempel di y = 749 < 768. Dengan batch dan kuota flyer 199 px dan kartu tetap 725 px. Dengan satu kartu promo flyer 160 px (lantai), kartu 849 px (bawah 873 > 768), tombol beli y 486-544. |
| Ponsel 390x844 | Label E-Learning Mandiri (y 84), judul (y 117-196), harga (y 374), tombol beli (y 525-581) semuanya di layar pertama; flyer mulai di y = 659, sesudah tombol beli dan manfaat. |
| Kursus dengan pratinjau video, desktop dan ponsel | Flyer, lalu tombol Pratinjau Kelas di bawahnya (desktop y 496, flyer berakhir y 484; tidak tumpang tindih). Klik tombol membuka dialog dan membuat satu iframe. Tanpa poster YouTube. |
| Kursus tanpa flyer dan tanpa thumbnail | Tidak ada elemen flyer, tidak ada galat, kartu beli seperti sebelum E20. |
| Flyer unggahan vs thumbnail | Kursus dengan unggahan memuat `program/{id}/flyer/...` (alt dari isian); kursus thumbnail memuat salinan WebP. |
| Klik flyer | Membuka tab baru ke berkas asli (`/storage/thumbnails/...jpg`, 1080x1350), bukan salinan. |

Tangkapan layar disimpan di luar repo (scratchpad sesi). Gambar uji buatan GD, tanpa data produksi.

## Perbaikan atas audit (E20-1 sampai E20-3)

| Temuan | Perbaikan |
|---|---|
| **E20-1 (mayor)** dokumen menggantungkan salinan thumbnail pada cron scheduler LMS, padahal produksi sengaja belum memasangnya | Langkah itu dan semua klaim jadwal otomatis dihapus. `program:flyers` dijalankan **manual** (sekali setelah deploy; setiap kali thumbnail diganti di luar admin). Dokumen menegaskan: **jangan menyalakan `schedule:run` demi fitur ini**. Baris `Schedule::command('program:flyers')` tetap di `routes/console.php` tetapi komentarnya menyatakan ia tidak diandalkan. Saran audit juga dikerjakan: thumbnail yang disimpan lewat admin otomatis mendapat salinan WebP (bagian "Thumbnail yang disimpan lewat admin"), jadi halaman tidak jatuh ke berkas asli 1,1 MB sampai perintah dijalankan. |
| **E20-2** formulir admin yang basi menimpa teks alt flyer | Formulir menyimpan alt yang dimuatnya. `flyer_alt` ditulis hanya bila admin mengubahnya di formulir itu atau sedang mengunggah flyer baru; kolom lain yang diubah dari formulir basi tidak lagi mengembalikan alt lama. Alt tetap wajib (kosong = judul kursus) dan tetap dipindai aturan klaim. |
| **E20-3** `program:flyers` (dan sebaliknya, simpanan admin) menimpa tulisan pihak lain di jendela sempit | Pencatatan `flyer_thumb` oleh perintah dan hook memakai transaksi + baca-ulang terkunci dan hanya mengubah kunci itu; simpanan admin ("Simpan isi halaman" dan "Kembali ke isi bawaan") membawa `flyer_thumb` terbaru dari baris segar. Hasil konversi yang basi tidak dicatat dan salinan yatimnya dihapus. |
| **Tinjauan lanjutan atas E20-1** (KD-1, RV2-HOOK-1 sampai 3, AU2-1, AU2-2) | **Hapus flyer** dan **Kembali ke isi bawaan** langsung membuat salinan thumbnail yang tertunda selama flyer ada (halaman tidak jatuh ke berkas asli); bagian "Thumbnail yang disimpan lewat admin" meluruskan kapan konversi terjadi dan bahwa konversi yang gagal diulang di tiap simpan; `docs/ops/CRON-CPANEL.md` bagian 7 langkah 4 kini menyebut entri `program:flyers` (tidak diandalkan) di samping `notifications:send-reminders`; kunci baris dan urutan "salinan lama dihapus sesudah pencatatan" dijaga tes (lihat di bawah). |

Bukti di repo (CI): `ProgramFlyersCommandWriteWindowTest`, `CourseProgramFlyerWriteWindowTest`, `CourseProgramFlyerStaleFormTest`, `ProgramFlyerCopiesTest`, `ProgramFlyerCopiesRecordFailureTest`, `CourseAdminFlyerCopyHookTest`, `CourseProgramFlyerRefreshOnSaveTest`, `ProgramFlyerDocsGuardTest`, `ProgramFlyerDocsAccuracyTest`. `ProgramFlyerRowLockTest` merekam urutan di koneksi database untuk setiap pintu tulis (perintah, hook, pembersihan, simpanan admin, kembali ke isi bawaan): di dalam satu transaksi ada `SELECT ... FOR UPDATE` pada `courses`, lalu `UPDATE courses`, lalu COMMIT. Tes satu proses tidak bisa membuktikan bahwa proses kedua benar-benar menunggu; itu hanya dijalankan **sekali** di sandbox dengan dua proses PHP sungguhan (satu menjalankan `program:flyers` yang berhenti di tengah konversi, satu lagi menyimpan atau mengganti thumbnail di jendela itu): simpanan admin selamat, hasil basi tidak tercatat, dan proses kedua menunggu kunci baris sampai pencatatan selesai. Pengujian dua proses itu **tidak ada di repo** dan tidak diulang oleh CI.

## Tidak terverifikasi

- Dukungan WebP di GD PHP 8.2 cPanel produksi (di sandbox PHP 8.3 ada). Perintah memeriksanya dan melapor.
- Waktu konversi di dalam permintaan simpan admin pada hosting produksi dengan thumbnail aslinya (di sandbox 177-228 ms untuk gambar uji; produksi tidak diukur). Galat atau kehabisan waktu di hook tidak membatalkan simpanan data, tetapi batas waktu PHP yang terlalu pendek bisa memutus permintaan di tengah konversi.
- Penguncian baris kursus: urutan `SELECT ... FOR UPDATE`, `UPDATE`, COMMIT dijaga tes di CI (`ProgramFlyerRowLockTest`), tetapi bukti dua proses sungguhan hanya dijalankan sekali di sandbox (MariaDB) dan tidak ada di repo, belum di MySQL produksi; `SELECT ... FOR UPDATE` berperilaku sama di keduanya, tetapi tidak dicoba di sana.
- Perkiraan tinggi kartu dikalibrasi di Chromium sandbox dengan teks kartu uji; di Safari atau dengan teks lain bisa meleset belasan piksel.
- Waktu dan memori konversi pada hosting produksi dengan thumbnail aslinya (di sandbox hanya gambar uji ±0,9 MB).
- Angka Lighthouse produksi (jaringan, CDN, font, dan flyer sungguhan berbeda dari sandbox). Margin LCP dengan salinan WebP di sandbox sekitar 0,5 detik.
- Tampilan di perangkat nyata (Safari iOS, Android Chrome): diperiksa hanya di Chromium headless. Langkah 4 "Langkah setelah deploy" adalah pemeriksaan itu.
- Lighthouse desktop tidak diukur.
