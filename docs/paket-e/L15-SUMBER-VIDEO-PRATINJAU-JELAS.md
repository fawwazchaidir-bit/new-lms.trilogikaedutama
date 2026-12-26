# L-15: admin tahu video mana yang tayang sebagai pratinjau, dan tindak lanjut audit L-14

Basis: `main` @ `9cdaef5` (sudah memuat L-14 / #68). Satu PR, judul diawali `L-15:`. Tanpa migrasi. Aturan pemilihan video **tidak berubah**.

## 1. Ringkasan

| Bagian | Isi |
|---|---|
| Masalah (laporan pemilik) | Pratinjau pelajaran dimatikan atau diganti, video di halaman program tidak ikut berubah. Penyebab: **Video perkenalan** (`courses.intro_video_url`) selalu menang atas pelajaran bertanda Pratinjau, tetapi admin tidak diberi tahu. Aturan itu benar dan tetap dipakai. |
| 2.1 sampai 2.4 (admin) | Satu sumber kebenaran "video yang tayang"; kotak keterangan, lencana, dan tiga catatan di modal pelajaran pada Kurikulum; status di bawah kolom Video perkenalan pada isi program. Semuanya langsung diperbarui setelah simpan, tanpa muat ulang halaman. |
| 2.5 (tindak lanjut audit L-14) | Sampul pratinjau dikecilkan otomatis menjadi salinan WebP (1280 px untuk hero, 640 px untuk kartu ponsel); perintah sekali jalan untuk sampul lama; judul video tidak lagi ditimpakan di atas sampul; label bawah `Putar: {judul}` dengan `aria-label` sama; cadangan tinggi flyer tanpa `+58`; teks bantu admin. |
| Hasil terukur | LCP ponsel kartu dengan sampul unggahan 198 KB (putaran akhir pada HEAD, median 5 run): **2851 ms menjadi 1426 ms** (skor 95 menjadi 99, 454 KiB menjadi 288 KiB), setara dengan kartu tanpa video (1576 ms, keadaan sebelum L-14). Kartu padat K8: bobot 456 menjadi 290 KiB, LCP tidak dapat dibedakan dari K6 tanpa pratinjau (965 vs 943 ms). Belum sama dengan kartu tanpa sampul sama sekali (949 ms, elemen LCP-nya teks); lihat bagian 8. Sampul yang disajikan 97.258 B (hero) dan 27.984 B (kartu ponsel) untuk sampul fixture 197.921 B, dan 46.518 B untuk sampul harness 203 KB (target 100 KB). Rincian di bagian 9 dan `bukti-l15/`. |
| Tindak lanjut tinjauan (tinjauan UI, sampul publik, logika, dan audit mutasi) | Tes baru menutup enam celah mutasi (S05, E05, E07, E09, E10, E30) dan penjaga teks bantu sampul (H1); lima perbaikan tampilan admin kecil (R1 sampai R5, D10); komentar asal angka 1033 (Z-5); harness Chromium 130 asersi. **Dua target 2.5.1 belum tercapai penuh dan dilaporkan apa adanya** (H2, Z-1, Z-3; bagian 8): LCP ponsel dengan sampul setara halaman TANPA VIDEO (1426 sampai 1485 ms vs 1576 sampai 1577 ms), bukan setara halaman tanpa sampul (949 sampai 979 ms); salinan 1280 px untuk gambar sangat berderau bisa di atas 100 KB (foto nyata 19 sampai 38 KB). |

## 2. Yang dibuat

| Butir instruksi | Berkas utama |
|---|---|
| 2.1 sumber kebenaran | `app/Support/ProgramPreviewSource.php` (aturan pemilihan, satu-satunya), `ProgramPage::resolvePreview()` (halaman publik), `ProgramPage::sumberPratinjau()`, `pelajaranPratinjau()`, `modulKandidat()` (admin) |
| 2.2 Kurikulum | `app/Livewire/Admin/CourseCurriculum.php` (`render()` menghitung data), `resources/views/livewire/admin/course-curriculum.blade.php` |
| 2.3 dan 2.4 isi program | `app/Livewire/Admin/CourseProgramContent.php`, `resources/views/livewire/admin/course-program-content.blade.php` |
| 2.5.1 sampul | `app/Support/FlyerOptimizer.php` (`makeScaled`), `ProgramPoster.php`, `ProgramPosterCopies.php`, `app/Console/Commands/ProgramPosters.php`, `CourseProgramContent::save()` |
| 2.5.2 judul pemutar | `resources/views/components/program/preview-player.blade.php` |
| 2.5.3 cadangan flyer | `ProgramPage::flyerReserve()`, komentar di `components/program/buy-card.blade.php` |
| 2.5.4 dan 2.5.5 teks bantu | `course-program-content.blade.php` (Video perkenalan dan kolom sampul) |
| Tindak lanjut tinjauan | `course-curriculum.blade.php` (R1, R2, R3, R5), `course-program-content.blade.php` (R4); tes di `CourseCurriculumPratinjauTest`, `CourseProgramContentPratinjauTest`, `ProgramPosterCopiesTest`; grup R di `harness-l15/e2e.cjs` |
| Build | `public/build/*` (komit terpisah; build kedua dari keadaan bersih tidak mengubah apa pun) |

Tidak disentuh (diff 0 byte terhadap `9cdaef5`): `routes/`, `config/`, `database/`, `composer.*`, `phpunit.xml`, `.github`, kode uang D3 (CheckoutService, Transaction, TransactionCode), `Enrollment.php`, FMS, aturan akses dan kewenangan (Gate, Kewenangan), `ProgramContent.php`, `CourseController`.

## 3. Keputusan dan buktinya

**D1. Aturan pemilihan diekstrak ke satu kelas, bukan disalin.** `ProgramPreviewSource::pilih(Course, iterable $modules, Closure $isi, bool $denganPerkenalan)` memegang aturan (Video perkenalan sah, lalu pelajaran video YouTube bertanda `is_preview` paling awal). `Closure $isi` adalah satu-satunya beda antara halaman publik (kolom `content` tidak dimuat, dibaca per pelajaran bertanda seperti kode lama) dan admin (kolom penuh sudah dimuat Kurikulum, 0 kueri tambahan). Admin tidak memakai `new ProgramPage`: konstruktornya menjalankan promo, FAQ, dan klaim (34 kueri pada kursus 30 modul). Bukti: tes properti `ProgramPreviewSourceTest` membandingkan array `ProgramPage::$preview` UTUH dengan salinan beku kode lama pada 120 kombinasi acak berbenih tetap (assertSame; data sepenuhnya ditentukan benih, jumlah asersi sama pada setiap putaran dan di kedua basis data); uji mutasi atas aturan, lencana, urutan, gate tautan Ubah, status, dan draf (tujuh mutasi) semuanya ditangkap tes.

**D2. Data tampilan admin dihitung di `render()`; tanpa properti atau metode publik baru.** Properti publik Livewire terlihat dan bisa ditulis browser, dan bisa basi. Semua kotak, lencana, catatan, dan status dikirim sebagai variabel view, jadi segar otomatis setelah `saveLesson`, `deleteLesson`, dan urut ulang. `CourseCurriculum` dan `CourseProgramContent` tidak pernah satu halaman, jadi tidak perlu peristiwa Livewire. Bukti: tes Livewire pada komponen yang sama, dan harness Chromium (penanda `window.__sentinel` bertahan, nol navigasi).

**D3. Kewenangan L-13 dihormati.** Kotak keterangan terlihat oleh admin dan instruktur PEMILIK kursus (Gate `kursus.kelola-isi`); instruktur lain 403. Tautan "Ubah Video perkenalan" dibungkus `@can('kursus.ubah-halaman-program')` (khusus admin); pemilik melihat kotak tanpa tautan itu. Halaman isi program tetap khusus admin. Bukti: `CourseCurriculumPratinjauTest` dan harness bagian W.

**D4. `FlyerOptimizer::makeScaled()` ditambahkan; tanda tangan `make()` tidak berubah.** Empat belas kelas tes mewarisi `FlyerOptimizer` dan menimpa `make(string, string, string, bool = true)`; menambah parameter ke `make()` mematahkan semuanya, dan flyer tidak boleh berubah. `make()` kini pembungkus (lebar 800). Aturan yang diwarisi: tidak melempar (gagal = berkas asli + log berawalan `Sampul pratinjau`), tidak memperbesar, salinan hanya dipakai bila lebih ringan, alfa PNG dan orientasi EXIF dijaga. Bukti: `FlyerOptimizerScaledTest` (termasuk refleksi tanda tangan) dan seluruh tes flyer lama lulus.

**D5. Penyimpanan salinan sampul tanpa migrasi.** Salinan di `program/{id}/poster/{nama-asli}-w1280.webp` dan `-w640.webp` (nama deterministik: dijalankan ulang menimpa berkas yang sama, bukan menambah). Catatan di `courses.page_content.preview_poster_web = {source, signature, width, height, web, web_sm}` memakai ulang `ProgramFlyer::signature()` dan `recordIsCurrent()`: catatan basi (sampul diganti atau berkasnya ditimpa di jalur yang sama) otomatis diabaikan dan halaman memakai berkas asli. Hanya unggahan kursus itu yang disalin; sampul dari config (`public/images/program/...`) tidak pernah disentuh. Berkas asli tidak pernah diubah atau dihapus oleh pengecilan.
Pembersihan, tanpa berkas yatim (diuji dengan menghitung `allFiles` sebelum dan sesudah): ganti sampul (asli dan salinan lama hilang, tiga berkas tersisa), hapus sampul, reset ke bawaan, hapus kursus. Salinan lama dihapus SESUDAH catatan baru tersimpan. `persist()` membawa catatan yang baru ditulis perintah di jendela baca-tulis untuk sampul yang sama (ditunjukkan tes dengan seam nyata; matikan satu baris dan tes gagal).

**D6. Perintah baru `program:posters`, bukan memperluas `program:flyers`.** Enam berkas tes mengunci keluaran dan kode keluar `program:flyers`; perintah terpisah tidak menyentuh satu pun. `--dry-run` tanpa berkas, data, atau log; idempoten; satu kursus gagal tidak menghentikan yang lain; kode keluar 1 hanya bila GD tanpa WebP; keluaran hanya slug, id, dan ukuran. **Tidak dijadwalkan** (produksi tidak memasang `schedule:run`; `routes/console.php` tidak diubah).

**D7. Pemutar.** Judul di atas gambar dihapus (terbukti pada tangkapan layar `sebelum-publik-k8-1440x900.jpg`: menimpa teks "PRATINJAU GRATIS" milik sampul). Label hero `Putar: {judul}` dipotong CSS (`truncate`, `min-w-0`, kapsul `max-w-[calc(100%-2rem)]`), bukan di server, jadi teks DOM dan `aria-label` penuh dan sama persis (WCAG 2.5.3). Kartu ponsel tetap `Putar pratinjau kelas`. Tombol tetap `<button>`, kapsul 44 px, cincin fokus dan `isolate` tidak diubah. Chromium: judul 150 karakter terpotong dengan elipsis dan tetap di dalam kotak.

**D8. `flyerReserve` tanpa `+58`.** Pemutar hanya ada di hero pada desktop; salinan di kartu `lg:hidden`. Atribut `--flyer-reserve` tidak berubah. Konsekuensinya flyer lebih tinggi sampai 58 px pada layar pendek. Harga dan tombol Beli terlihat tanpa scroll di 1440x900, 1366x768, dan 1280x720 pada semua kursus fixture; sisa layar terkecil terukur pada kartu dengan batch dan kuota tanpa promo (kursus fixture KR): **7 px** di 1366x768 dan 1280x720 (flyer 228 menjadi 286 px dan 180 menjadi 238 px; sebelum L-15, dengan `+58` diemulasikan lewat `--flyer-reserve`, sisanya 65 px); di 1440x900 tidak berubah (65 px, flyer persegi dibatasi lebarnya, bukan tinggi layar). Terlihat, tetapi tipis (lihat risiko di bagian 8).

**D9. Delapan tes lama diubah, daftar tertutup** (bagian 5).

**D10. Tindak lanjut tinjauan: lima perbaikan tampilan kecil dan tujuh tes baru, tanpa mengubah logika.** Semua perubahan view berupa kelas dan atribut; aturan pemilihan video, kewenangan, dan halaman publik tidak disentuh. Dua kelas Tailwind baru (`gap-x-3`, `scroll-mt-16`) sudah masuk `public/build`.

| Temuan | Perbaikan | Bukti |
|---|---|---|
| R1 | Lencana "Tayang di halaman program" terjepit 66 x 68 px (4 baris) dan keluar dari kartu pada ponsel 390 px. Baris lencana kini `flex-wrap` (`gap-x-3 gap-y-1`), lencana baru `whitespace-nowrap` | harness R1: lencana 20 px (satu baris), kanan 344 px <= kartu 345 px; tes kelas |
| R2 | Saklar "Izinkan Pratinjau Gratis" tanpa nama aksesibel. Kini `aria-label` sama dengan teks terlihat (WCAG 2.5.3), `aria-describedby` ke catatan, peringatan kuning `role="alert"` | harness R2: pohon aksesibilitas `checkbox "Izinkan Pratinjau Gratis"`; tes atribut |
| R3 | Judul tanpa spasi (URL, 170 karakter) meluap dari kotak keterangan dan catatan modal; kini `break-words` | harness R3: `scrollWidth` = `clientWidth` (332 dan 302 px) |
| R4 | Area gulir halaman admin adalah `<main>` (di bawah header), jadi tautan "Ubah Video perkenalan" mendarat dengan label di atas kolom ikut tergulir keluar. `scroll-mt-16` pada `#pc-video` (id dan tautan tidak berubah) | harness R4: label 111 px (1440) dan 91 px (390) >= atas area gulir 73 px |
| R5, H4 | Instruktur pemilik melihat kotak tanpa petunjuk siapa yang bisa mengubah Video perkenalan. Kini "Video perkenalan hanya dapat diubah oleh admin." (tanpa tautan; admin tidak melihat catatan ini). Teks kotak menurut instruksi tidak diubah | harness R5; tes pemilik dan admin |
| H1 | Teks bantu sampul hanya dijaga harness manual (mutan M26 lolos). Kini tes PHPUnit: tepat satu `[data-sampul-bantuan]` di slot Poster video pratinjau, di bawah kolom unggah | mutasi: gagal |
| S05, E05, E07, E09, E10, E30 | Enam mutan tidak setara yang selamat dari audit mutasi; kode sudah benar, tesnya yang kurang (ganti sampul tanpa catatan baru, kunci baris `FOR UPDATE`, jalur salinan di luar `poster/`, kualitas WebP sekitar 80, jalur salinan baru sama dengan lama, berkas asli ditimpa selama konversi) | tiap tes baru gagal pada mutannya (MariaDB), lulus di kode asli (MariaDB dan MySQL 8) |
| Z-5 | Tes `..._sama_dengan_hasil_ukur_chromium` kini mengunci 1033 yang DITURUNKAN dari rumus terkalibrasi, bukan ukuran baru. Nama tes tidak diubah (tes lama); komentar menyatakan asalnya | tanpa perubahan asersi |

Tidak diambil (alasan di bagian 4): H3 (S22), H5 (S39), Z-4 (S38), Z-6 (S36), R3 pada baris daftar lama (S37).

## 4. Usulan baru (nomor mulai S20; bawaan konservatif dipakai; cara membalik)

| ID | Usulan | Bawaan | Cara membalik |
|---|---|---|---|
| S20 | Salinan kedua 640 px untuk kartu ponsel (`web_sm`, kunci `poster_small`) | **YA**, komit terpisah | `git revert` komit "salinan WebP 640 px". Terukur: satu salinan 1280 px saja belum memenuhi target LCP (2102 ms, asli 2777-2851 ms, thumbnail YouTube 1282 ms); dengan 640 px untuk kartu 1431 ms |
| S21 | Catatan modal hanya tampil saat saklar Pratinjau menyala (`x-show`); kalimat "pratinjau paling awal" disembunyikan bila Video perkenalan menang | YA | hapus `x-data x-show x-cloak` dan kondisi perkenalan di view |
| S22 | Redaksi kotak tanpa pengulangan judul | TIDAK (template instruksi apa adanya; pada sumber pelajaran judul tertulis dua kali: kosmetik) | ubah dua kalimat di view dan tes |
| S23 | Kursus draf: ganti tautan "Lihat halaman program" dengan catatan (halaman publik 404 untuk draf, termasuk untuk admin) | YA | selalu tampilkan tautan |
| S24 | Sebut "Video perkenalan terisi tetapi bukan tautan YouTube yang sah, jadi diabaikan" di kotak dan status isi program | YA | hapus dua blok kecil |
| S25 | Status isi program menggambarkan data TERSIMPAN, dengan penanda "belum disimpan" bila kolom berbeda | YA | pakai `$this->intro_video_url` |
| S26 | Perintah baru `program:posters` | perintah baru | gabungkan ke `ProgramFlyers` dengan opsi `--poster` dan ubah enam berkas tesnya |
| S27 | Kualitas WebP adaptif bila salinan > 100 KB | TIDAK (kualitas tetap 80 sesuai instruksi) | loop kualitas di `ProgramPosterCopies::make` |
| S28 | Perintah memproses kursus semua status | semua status | tambah `->where('status', 'published')` |
| S29 | Kurangi gradasi gelap atas sampul sesudah judul dihapus | TIDAK diubah (di luar instruksi, tidak diukur) | ubah `from-black/55` |
| S30 | `harness-l14/e2e.cjs` (A4 hero dan J1) tidak diubah; catatan "digantikan" di README-nya | tidak diubah | edit dua asersi |
| S31 | Tautan "Buka Kurikulum" di isi program, miniatur YouTube di kotak | TIDAK | tambah anchor atau `<img>` |
| S34 | Label kartu ponsel tetap "Putar pratinjau kelas" | tetap | samakan dengan hero dan beri `truncate` |
| S35 | Ubah satu frasa "+58 pratinjau" di `E20-FLYER-HALAMAN-PROGRAM.md` baris 50 | TIDAK (dokumen itu dijaga `ProgramFlyerDocsGuardTest` dan `ProgramFlyerDocsAccuracyTest`); frasa itu kini usang dan dicatat di sini | ubah frasa, lalu jalankan kedua tes itu |
| S36 | `program:posters`: kode keluar non-nol bila ada kursus gagal; lewati salinan 640 px bila lebar asli <= 640 px (kini dua berkas identik untuk gambar sempit); dekode sumber sekali untuk kedua ukuran (tinjauan Z-6; 4000x3000 sekitar 1,1 detik) | TIDAK (kode keluar sengaja 0 kecuali GD tanpa WebP, D6; gambar sempit jarang) | ubah kode keluar di `ProgramPosters` dan `ProgramPosterCopies::make` |
| S37 | Judul tanpa spasi di baris daftar pelajaran lama (`h4`) masih meluap (pola SEBELUM L-15; kotak keterangan dan catatan modal baru sudah `break-words`) | TIDAK (di luar L-15) | `min-w-0 break-words` pada kolom judul baris pelajaran |
| S38 | Jalur sampul berisi karakter NUL membuat halaman publik dan formulir isi program 500 (`CorruptedPathDetected` dari Flysystem). PRA-ADA (`ProgramContent.php` diff 0 byte terhadap `9cdaef5`); hanya bisa dicapai admin yang memanipulasi properti Livewire; tinjauan Z-4 | TIDAK (di luar lingkup; tugas terpisah) | tolak karakter kontrol di `ProgramContent::image` dan `sanitizeImagePaths` |
| S39 | Kotak keterangan tidak hidup lintas tab browser: segar pada permintaan Livewire berikutnya (keterbatasan Livewire tanpa polling; tinjauan H5) | TIDAK | `wire:poll.30s` pada kotak |
| S40 | Catatan "Video perkenalan hanya dapat diubah oleh admin." untuk non-admin di kotak keterangan (R5, H4) | YA | hapus cabang `@else` di `@can('kursus.ubah-halaman-program')` |

## 5. Tes lama yang berubah

`git diff --name-status 9cdaef5...HEAD -- tests`: semua `A` kecuali dua berkas `M`. Hanya delapan tes yang berubah, dibuktikan dengan menjalankan: setelah perubahan kode pemutar dan `flyerReserve`, tepat delapan tes ini yang gagal pada `ProgramPreviewPlayerTest`, `ProgramFlyerReserveTest`, dan `ProgramPreviewScriptTest` (60 tes; 52 lulus), dan filter `Program|Flyer|Curriculum|CourseEdit|CourseManager|HapusKursus|Tracking` (978 tes) lulus seluruhnya sesudah delapan tes itu disesuaikan. Asersi pengganti setara atau lebih ketat; tidak ada tes dilewati, dihapus, atau ditandai skip.

| # | Tes | Mengapa patah | Pengganti |
|---|---|---|---|
| 1 | `ProgramFlyerReserveTest::test_pratinjau_menambah_tombol_dan_bonus_menambah_satu_manfaat` (370+58) | `+58` dibuang (butir 2.5.3) | diganti nama `..._pratinjau_tidak_menambah_cadangan_...`: 370 dengan pratinjau dan sama dengan tanpa pratinjau; baris bonus +43 tetap |
| 2 | `ProgramFlyerReserveTest::test_kartu_kaya_sama_dengan_hasil_ukur_chromium` | mengunci 1091 yang memuat +58 | 1033 (457+69+22+21+2x232), komentar hitungan diperbarui |
| 3 | `ProgramFlyerReserveTest::test_kartu_penuh_memberi_flyer_batas_lebih_pendek_dan_kartu_promo_dihitung` | mengunci `--flyer-reserve: 1091px` | `1033px` (990+43); jumlah kartu promo dua tetap diperiksa |
| 4 | `ProgramPreviewPlayerTest::test_video_perkenalan_admin_menang_atas_pelajaran_bertanda_pratinjau` | membaca judul di atas gambar (`span.line-clamp-2`) | label bawah hero `Putar: Video perkenalan` dan `aria-label` sama; `data-track-title` tetap |
| 5 | `...::test_judul_pelajaran_berisi_html_di_escape_pada_teks_dan_atribut_dan_judul_panjang_tidak_merusak_markup` | mengunci judul sebagai `span.line-clamp-2` | `aria-label` dan teks label hero = `Putar: {judul}` ter-escape (diperketat: aria-label ikut diperiksa); label `truncate` + `min-w-0`; tidak ada judul di atas gambar |
| 6 | `...::test_judul_hanya_di_salinan_hero_dan_salinan_kartu_hanya_label` | mencari judul `line-clamp-2` di hero | label hero memuat judul, kartu tanpa judul; TAMBAH: tidak ada elemen selain tombol di `[data-preview-box]` |
| 7 | `...::test_tombol_sungguhan_berlabel_dengan_penanda_stabil_target_besar_dan_cincin_fokus` | mengunci `aria-label` "Putar pratinjau kelas" di kedua salinan | hero `Putar: Video 1`, kartu `Putar pratinjau kelas`; sisa asersi tidak diubah |
| 8 | `...::test_teks_terlihat_di_dalam_tombol_sama_dengan_aria_label_dan_judul_ada_di_luar_tombol` | seluruh tes mengunci keputusan D13 L-14 (judul sebagai saudara tombol), dibalik butir 2.5.2 | ditulis ulang `..._di_kedua_salinan`: teks tombol = `aria-label` di hero dan kartu, tidak ada judul di atas gambar, label `truncate`, kapsul 44 px, kotak tetap `isolate` |

Tes baru: `ProgramPreviewSourceTest`, `CourseCurriculumPratinjauTest`, `CourseProgramContentPratinjauTest` (bagian admin); `FlyerOptimizerScaledTest`, `ProgramPosterCopiesTest`, `ProgramPostersCommandTest`, `ProgramPreviewLabelTest` (butir 2.5). Harness Chromium: `docs/paket-e/harness-l15/e2e.cjs` (130 asersi: 112 awal, 14 grup R dari tindak lanjut tinjauan, dan 4 asersi "tepat satu pemutar terlihat" per viewport yang menutup celah harness dari audit mutasi H3 dan H4). Tindak lanjut tinjauan (D10) menambah 12 tes ke berkas baru tadi (`ProgramPosterCopiesTest` +7, `CourseCurriculumPratinjauTest` +3, `CourseProgramContentPratinjauTest` +2) serta menambah asersi pada dua tes L-15 yang sudah ada (pemilik dan admin di `CourseCurriculumPratinjauTest`); satu tes lama hanya mendapat komentar (Z-5, `ProgramFlyerReserveTest`, tanpa perubahan asersi).

## 6. Aturan konten untuk admin

- **Unggah sampul sendiri untuk setiap kursus berbayar** (isi program, "Poster video pratinjau"), supaya halaman tidak memuat thumbnail YouTube sebelum persetujuan cookie (usulan S7 L-14).
- Ukuran yang disarankan **1280x720 (16:9)**; jpg, png, atau webp, maksimal 1 MB. Sistem membuat salinan WebP yang lebih ringan secara otomatis saat disimpan (teks bantu ada di bawah kolom unggah); berkas yang Anda unggah tetap tersimpan.
- Jangan menaruh judul video di dalam gambar sampul bila tidak perlu: judul pelajaran kini tampil di label tombol bawah hero.
- Gambar yang sangat detail atau berderau tetap bisa menghasilkan salinan di atas 100 KB (kualitas tetap 80, usulan S27); foto biasa 23-81 KB. Terukur pada tinjauan: grafik bergaris 97 KB, foto berderau sintetis 105-108 KB (di atas 100 KB), foto nyata dari repo 19-38 KB (salinan 1280 px).

## 7. Langkah rilis

1. Merge PR. `public/build` sudah ada di PR (cPanel tanpa Node). Tanpa migrasi, tanpa perubahan `config/` atau `.env`.
2. Deploy seperti biasa. Halaman langsung memakai salinan untuk sampul yang diunggah SESUDAH deploy.
3. **Sampul lama (diunggah sebelum L-15) dibuatkan salinan secara MANUAL oleh pemilik**, di server (`php artisan ...`), tidak dijadwalkan:
   ```
   php artisan program:posters --dry-run    # hanya melaporkan; tidak ada berkas atau data berubah
   php artisan program:posters              # membuat salinan
   php artisan program:posters              # harus melaporkan "salinan baru 0" (idempoten)
   ```
   Perintah berhenti dengan kode 1 bila GD di server tanpa dukungan WebP; halaman tetap berfungsi dengan berkas asli.
4. Periksa satu kursus bersampul di ponsel (atau Chrome DevTools, throttling 4G): yang diminta browser hanya satu gambar sampul, berakhiran `-w640.webp` di ponsel dan `-w1280.webp` di desktop.

**Cara membalik.** Seluruh PR: revert. Hanya salinan 640 px: revert komitnya (S20). Salinan yang sudah dibuat aman dibiarkan (berkas di `program/{id}/poster/` dan kunci `preview_poster_web`); kode lama mengabaikannya dan memakai berkas asli. Hapus kursus membersihkan `program/{id}/` seluruhnya.

## 8. Yang tidak dapat diverifikasi, dan risiko

- GD/WebP di PHP 8.2 cPanel produksi (diuji di sandbox PHP 8.3.6, GD 2.3.3). Bila tanpa WebP: tidak ada salinan, halaman memakai asli, perintah keluar 1.
- Angka Lighthouse produksi: yang dilaporkan adalah simulasi sandbox tanpa opcache dan tanpa internet; hanya perbandingan yang bermakna.
- Tes properti memakai `Random\Randomizer` (PHP 8.2+); dijalankan di 8.3, tidak di 8.2.
- GitHub CI (matriks sebenarnya) belum dijalankan oleh sesi ini.
- Browser selain Chromium, pembaca layar sungguhan, ketajaman salinan 640 px pada tablet dpr 2.
- Balapan simpan admin dan `program:posters` secara paralel sungguhan: dimitigasi (transaksi, kunci baris, pembawaan catatan) dan diuji dengan seam, tidak dengan dua proses.
- Dua pelajaran dalam satu modul dengan `order` sama: urutan pilih tidak terdefinisi di kedua sisi (sama dengan kode lama; UI selalu membuat `order` unik).
- **Sisa layar tombol Beli menipis**: tanpa `+58` flyer lebih tinggi pada layar pendek. Kartu dengan batch dan kuota tanpa promo (kursus fixture KR) di 1366x768 dan 1280x720: tombol Beli berakhir 7 px dari tepi bawah (tangkapan `kartu-flyer-tanpa-plus58-1366x768.jpg`); tetap terlihat, tetapi font produksi atau teks catatan harga yang membungkus bisa mendorongnya. Kartu dengan promo atau tautan in-house memakai lantai flyer 160 px dan aman. Keputusan pemilik (butir 2.5.3) dijalankan apa adanya; bila perlu margin lebih, naikkan konstanta ruang napas `+43` di `buy-card.blade.php` (di luar lingkup L-15). Tinjauan sampul publik mengukur kartu setara tanpa promo (A2, A3, D, K8, K10) di tujuh ukuran layar (1440x900 sampai 1280x720, 1024x768, 1920x1080, 1440x700): harga dan tombol Beli selalu terlihat tanpa scroll; sisa layar sebelum 87 px menjadi **29 px** (tidak 7 px: 7 px adalah kartu fixture KR dengan batch dan kuota), konstan di luar lantai flyer 160 px. Kartu terpadat (promo, batch, tautan BNSP) berada di lantai 160 px dan tidak berubah. Pra-ada: satu kartu dengan lantai flyer 160 px (zp-kr2) terpotong 19 sampai 52 px pada viewport tinggi 657 dan 624 px baik sebelum maupun sesudah L-15.
- Target "LCP ponsel setara dengan tanpa sampul" tidak dapat dicapai secara harfiah: sampul apa pun di layar pertama menjadi elemen LCP, sedangkan tanpa sampul elemen LCP adalah teks (949 ms). Hasil terbaik yang dapat dicapai: 1426 ms pada putaran akhir tahap Bukti di HEAD (1429 ms pada putaran awal), setara dengan halaman tanpa video (1576 ms) dan dengan sampul seukuran thumbnail YouTube. **Tinjauan sampul publik mengukur ulang** (Lighthouse 13.9.1 seluler, 5 putaran berselang-seling, median): A2 dengan sampul 198 KB sebelum 2851 ms, sesudah 1485 ms (skor 91 menjadi 99, 454 menjadi 288 KiB); pembanding tanpa sampul unggahan 979 ms (elemen LCP teks), tanpa video 1578 ms; `fetchpriority=high` pada sampul hanya 1426 ms, jadi bukan tuas; sampul di bawah lipatan (K8) setara tanpa sampul (987 vs 960 ms). Saran untuk pemilik: ubah kalimat target menjadi "setara dengan halaman tanpa video" (tercapai), atau terima sisa sekitar 500 ms.
- **Target "sampul disajikan <= 100 KB" tercapai untuk gambar biasa, tidak untuk semua gambar** (tinjauan H2, Z-3): salinan 1280 px gambar 1280x720: grafik bergaris 97.258 B (tipis di bawah 102.400 B), foto berderau sintetis 107.864 B (di atas). Foto nyata dari repo (potong 16:9, q85-92): asli 56-135 KB menjadi 19-38 KB (1280 px) dan 8-18 KB (640 px). Hero (desktop) memakai salinan 1280 px, ponsel 640 px (28 sampai 47 KB), jadi pelanggaran 100 KB hanya mungkin di desktop dan hanya untuk gambar ekstrem. Kualitas adaptif (S27) sengaja tidak diambil: instruksi mematok kualitas sekitar 80.

## 9. Selesai bila (instruksi bagian 5)

| Kriteria | Bukti |
|---|---|
| Admin selalu bisa melihat video mana yang tayang dan dari mana sumbernya, di Kurikulum dan isi program | Kotak keterangan dan status Video perkenalan; tes `CourseCurriculumPratinjauTest`, `CourseProgramContentPratinjauTest`; harness K, P, S; tangkapan `sesudah-kurikulum-k1-...`, `sesudah-kurikulum-k2-...`, `sesudah-isi-program-k2-...`, `laporan-pemilik-langkah-6.jpg` (pasangan `sebelum-*` di bagian 11.1) |
| Modal pelajaran memberi tahu bila pratinjau pelajaran tidak akan tampil, beserta alasannya | Peringatan kuning (Video perkenalan terisi dan sah), catatan abu-abu (bukan YouTube; pratinjau paling awal); harness M; tangkapan `sesudah-modal-k2-pratinjau-...`, `sesudah-modal-k3-kedua-...`, `sesudah-modal-k4-pdf-...` |
| Aturan pemilihan video tidak berubah; halaman publik hanya berubah sesuai 2.5 | Tes properti kesetaraan (array `$preview` utuh vs kode lama); `git diff` terhadap `9cdaef5`: `routes/`, `config/`, `database/`, `ProgramContent.php`, `CourseController`, kode uang: 0 byte |
| Sampul dikecilkan otomatis | Unggah lewat formulir admin: 203 KB menjadi 46.518 B (`-w1280.webp`) dan 19.752 B (`-w640.webp`), tepat satu permintaan sampul per viewport (harness U); perintah untuk sampul lama (harness C, `bukti-l15/program-posters-keluaran.txt`); LCP A2 2851 menjadi 1426 ms, skor 95 menjadi 99, 454 menjadi 288 KiB (`bukti-l15/lighthouse-sebelum-sesudah.txt`). Sampul fixture yang disajikan (`ukur-publik-sebelum-sesudah.txt`): 197.921 B menjadi 97.258 B (hero) dan 27.984 B (ponsel); sampul foto berderau K10 199.837 B menjadi 107.864 B dan 46.502 B (di atas 100 KB untuk hero, bagian 8) |
| Judul tidak bertumpuk | Harness F: nol elemen atau teks di dalam kotak selain tombol; ukuran HEAD: judul-di-atas-gambar `[]`, teks terlihat tombol = `aria-label` = `Putar: Pengantar Instruktur Profesional (pratinjau)` (sebelum: judul di atas gambar bertumpuk dengan teks sampul); `sebelum-publik-k8-1440x900.jpg` vs `sesudah-publik-k8-1440x900.jpg`; `ProgramPreviewLabelTest` |
| Cadangan tinggi flyer benar | `--flyer-reserve` dan tinggi flyer sama dengan dan tanpa pemutar (harness G: 482 px, 360 px di 1440x900 dan 286 px di 1366x768); ukuran HEAD: flyer K8 1440x900 160 menjadi 186 px (sama dengan K6 tanpa pemutar), A2 1366x768 297 menjadi 355 px (sama dengan A2n), tombol Beli terlihat di semua kasus, sisa di bawah Beli 29 px pada A2 1366x768 (`ukur-publik-sebelum-sesudah.txt`); `ProgramFlyerReserveTest` (370, 1033); `ProgramPreviewLabelTest` |
| Seluruh suite lulus di MySQL 8 (dan MariaDB) | MariaDB 6561 lulus dan MySQL 8 6561 lulus (masing-masing 65.770 asersi, identik per testcase), 0 gagal dan 0 dilewati; baseline 6320 + 241 tes baru (229 + 12 dari tindak lanjut tinjauan); putaran sebelum tinjauan: 6549 dan 65.702 asersi (`bukti-l15/suite-hasil.txt`). Dijalankan pada komit `6bdf6d6` (kode final); komit sesudahnya hanya mengubah `docs/paket-e/` (diperiksa dengan `git diff --name-only 6bdf6d6 HEAD`). Harness Chromium pada HEAD: 130 lulus, 0 gagal (`e2e-keluaran.txt`). GitHub CI belum dijalankan oleh sesi ini |
| Satu PR, judul diawali `L-15:` | semua komit diawali `L-15:` pada satu cabang |

## 10. Catatan untuk admin (instruksi bagian 6)

Bila video di halaman program tidak berubah setelah pratinjau pelajaran dimatikan atau diganti, cek **Admin, Courses, Edit, isi halaman program, "Video perkenalan (tautan YouTube)"**. Selama kolom itu terisi, video itulah yang tayang. Kosongkan kolom itu untuk memakai pratinjau pelajaran, atau ganti videonya langsung di kolom itu. Sejak L-15, **Kurikulum menyebutnya langsung** di kotak di atas daftar modul, dan modal pelajaran memberi peringatan.

## 11. Bukti (diukur pada HEAD, tahap Bukti)

Semua tangkapan dan angka di bagian ini dibuat dari HEAD pada server `php -S` dengan DB MariaDB sementara dan storage sementara di luar repo (fixture L-15; `program:posters` sudah dijalankan untuk sampul lama), Chromium 1440x900 kecuali disebut lain, host luar diblokir atau dipalsukan. Pembanding SEBELUM dibuat dari salinan `9cdaef5` dengan alat dan fixture yang sama. Tangkapan JPEG kualitas 72 (admin dan publik), berkas `sebelum-*` dikonversi dari tangkapan baseline PNG.

### 11.1 Tangkapan layar (SEBELUM dan SESUDAH)

| Apa | SEBELUM | SESUDAH |
|---|---|---|
| Kurikulum, Video perkenalan terisi (K2): kotak keterangan "dari Video perkenalan" dengan tautan Lihat halaman program dan Ubah Video perkenalan | [sebelum](bukti-l15/sebelum-kurikulum-k2-1440x900.jpg): tidak ada keterangan apa pun | [sesudah](bukti-l15/sesudah-kurikulum-k2-1440x900.jpg) |
| Kurikulum, pratinjau pelajaran yang tayang (K1): kotak "dari pelajaran ..." dan lencana "Tayang di halaman program" | [sebelum](bukti-l15/sebelum-kurikulum-k1-1440x900.jpg) | [sesudah](bukti-l15/sesudah-kurikulum-k1-1440x900.jpg) |
| Kurikulum tanpa pratinjau (K4: satu-satunya pelajaran Pratinjau berupa PDF): "Belum ada video pratinjau ..." | (sama dengan baris pertama: tidak ada keterangan) | [sesudah](bukti-l15/sesudah-kurikulum-k4-1440x900.jpg) |
| Kurikulum sebagai instruktur PEMILIK (K2): kotak terlihat, tanpa tautan Ubah, dengan catatan "hanya dapat diubah oleh admin" (R5) | tidak ada kotak | [sesudah](bukti-l15/sesudah-kurikulum-k2-pemilik-1440x900.jpg) |
| Modal pelajaran dengan peringatan kuning (K2: Video perkenalan terisi, Pratinjau menyala) | [sebelum](bukti-l15/sebelum-modal-k2-pratinjau-1440x900.jpg): tanpa peringatan | [sesudah](bukti-l15/sesudah-modal-k2-pratinjau-1440x900.jpg) |
| Modal dengan teks abu-abu: pratinjau lebih awal (K3, pelajaran kedua) | tanpa catatan | [sesudah](bukti-l15/sesudah-modal-k3-kedua-1440x900.jpg) |
| Modal dengan teks abu-abu: bukan video YouTube (K4, PDF) | tanpa catatan | [sesudah](bukti-l15/sesudah-modal-k4-pdf-1440x900.jpg) |
| Isi program, Video perkenalan TERISI (K2): status "Sedang tayang ..." dan teks bantu baru | [sebelum](bukti-l15/sebelum-isi-program-k2-1440x900.jpg): teks bantu "menjadi video di kartu beli", tanpa status | [sesudah](bukti-l15/sesudah-isi-program-k2-1440x900.jpg) |
| Isi program, Video perkenalan KOSONG (K8) dan teks bantu kolom sampul "Disarankan 1280x720 (16:9). Gambar dikecilkan otomatis." | [sebelum](bukti-l15/sebelum-isi-program-poster-k8-1440x900.jpg) | [sesudah](bukti-l15/sesudah-isi-program-poster-k8-1440x900.jpg) |
| Halaman publik K8, 1440x900: judul tidak lagi bertumpuk di atas sampul, label bawah "Putar: {judul}", flyer 160 menjadi 186 px | [sebelum](bukti-l15/sebelum-publik-k8-1440x900.jpg): judul bertumpuk dengan "PRATINJAU GRATIS" | [sesudah](bukti-l15/sesudah-publik-k8-1440x900.jpg) |
| Halaman publik K8, 390x844 (digulir ke kartu pemutar): label kartu tetap "Putar pratinjau kelas"; yang berubah di ponsel adalah sampulnya (WebP 640 px, 27.984 B, bukan JPG 197.921 B) | [sebelum](bukti-l15/sebelum-publik-k8-390x844-setelah-scroll.jpg) | [sesudah](bukti-l15/sesudah-publik-k8-390x844-setelah-scroll.jpg) |

Tambahan (hanya SESUDAH, dari harness): [skenario pemilik langkah 6 (RP: pratinjau dimatikan, perkenalan terisi)](bukti-l15/laporan-pemilik-langkah-6.jpg), [judul 150 karakter dipotong rapi di label hero](bukti-l15/pemutar-sesudah-judul-panjang-dipotong-1440.jpg), [kartu ponsel 390 px](bukti-l15/pemutar-sesudah-kartu-ponsel-390.jpg), [kartu beli 1366x768 tanpa +58](bukti-l15/kartu-flyer-tanpa-plus58-1366x768.jpg), [lencana satu baris di 390 px (R1)](bukti-l15/kurikulum-k1-lencana-ponsel-390.jpg), [label Video perkenalan terlihat setelah klik "Ubah Video perkenalan" di 390 px (R4)](bukti-l15/isi-program-jangkar-ubah-video-perkenalan-390.jpg).

![Kurikulum K2 sebelum](bukti-l15/sebelum-kurikulum-k2-1440x900.jpg)
![Kurikulum K2 sesudah](bukti-l15/sesudah-kurikulum-k2-1440x900.jpg)

### 11.2 Skenario laporan pemilik: apa yang dilihat admin

Sebelas langkah dijalankan lewat antarmuka sungguhan pada 9cdaef5 dan pada HEAD (rincian lengkap: [`laporan-pemilik-sebelum-sesudah.md`](bukti-l15/laporan-pemilik-sebelum-sesudah.md)). **Video yang tayang identik di semua langkah** (aturan tidak berubah); hanya yang dilihat admin yang berubah.

| Langkah admin | Video yang tayang | SEBELUM: Kurikulum | SESUDAH: Kurikulum |
|---|---|---|---|
| RP 1. Pratinjau pelajaran A dinyalakan | `RPvideoA001` (Pelajaran A) | diam | "Video pratinjau di halaman program: Pelajaran A (video) (dari pelajaran ...)"; lencana di Pelajaran A |
| RP 2. Pratinjau A dimatikan | tidak ada | diam | "Belum ada video pratinjau di halaman program. Tandai satu pelajaran video YouTube sebagai Pratinjau, atau isi Video perkenalan." |
| RP 3. Pratinjau dipindah ke B | `RPvideoB002` | diam | kotak menyebut Pelajaran B; lencana pindah ke B |
| RP 4. Tautan video B diganti | `RPvideoB003` | diam | kotak tetap menyebut Pelajaran B |
| RP 5. Video perkenalan diisi | `RPintroVid1` (Video perkenalan) | diam | "Video pratinjau di halaman program: Video perkenalan (dari Video perkenalan)"; lencana hilang |
| **RP 6. Pratinjau B dimatikan, perkenalan masih terisi (laporan pemilik)** | `RPintroVid1` (tetap) | diam (admin mengira pengaturannya tidak bekerja) | kotak tetap "dari Video perkenalan" dengan tautan **Ubah Video perkenalan**; admin tahu mengubah di mana |
| K2 1. Pratinjau pelajaran dimatikan | `K2IntroVid1` (tetap) | diam | kotak "dari Video perkenalan" |
| K2 2. Tautan pelajaran diganti (pratinjau mati) | `K2IntroVid1` (tetap) | diam | kotak "dari Video perkenalan" |
| K2 3. Pratinjau dinyalakan lagi dengan tautan asli | `K2IntroVid1` (tetap) | diam | kotak "dari Video perkenalan"; di modal, peringatan kuning bahwa Video perkenalan yang tayang |

Keadaan awal RP 0 dan K2 0 juga dicatat (SESUDAH: RP 0 menampilkan "Belum ada video pratinjau ..."; K2 0 menampilkan "dari Video perkenalan"). Instruktur PEMILIK melihat kotak yang sama tanpa tautan Ubah.

### 11.3 Angka

| Ukuran | SEBELUM (9cdaef5) | SESUDAH (HEAD) | Sumber |
|---|---|---|---|
| Sampul pratinjau yang disajikan, K8 dan A2 (hero 1440 px) | 197.921 B (JPG asli) | **97.258 B** (WebP 1280 px) | `ukur-publik-sebelum-sesudah.txt` |
| Sampul disajikan di kartu ponsel 390 px, K8 dan A2 | 197.921 B | **27.984 B** (WebP 640 px) | idem |
| Sampul foto berderau (K10), hero dan ponsel | 199.837 B | 107.864 B (**di atas 100 KB**) dan 46.502 B | idem; bagian 8 |
| Sampul harness yang diunggah lewat formulir (203 KB) | 203 KB | 46.518 B dan 19.752 B | `e2e-keluaran.txt` (U) |
| Lighthouse seluler K8 (kartu padat, sampul di bawah lipatan): LCP, skor, bobot | 1114 ms [962-1834], 100, 456 KiB | **965 ms [920-1014]**, 100, **290 KiB** | `lighthouse-sebelum-sesudah.txt` |
| Pembanding tanpa pratinjau K6 | 943 ms [917-1045], 100, 257 KiB | 943 ms [924-948], 100, 258 KiB | idem |
| Lighthouse A2 (ponsel, sampul di layar pertama) | 2851 ms [2850-2910], 95, 454 KiB | **1426 ms [1426-2010]**, 99, **288 KiB** | idem |
| Pembanding A2n tanpa video | 1577 ms [1575-1591], 100, 255 KiB | 1576 ms [1575-1582], 100, 255 KiB | idem |
| Tinggi flyer K8, 1440x900 (pemutar di hero) | 160 px | **186 px** (sama dengan K6 tanpa pemutar) | `ukur-publik-sebelum-sesudah.txt` |
| Tinggi flyer A2, 1366x768 | 297 px | **355 px** (sama dengan A2n) | idem |
| Tombol Beli K8, 1440x900 (y atas-bawah; sisa di bawah) | y555-613; 287 px | y581-639; 261 px (sama dengan K6) | idem |
| Tombol Beli K8, 1366x768 | y555-613; 155 px | y555-613; 155 px (flyer di lantai 160 px) | idem |
| Tombol Beli A2, 1440x900 | y686-744; 156 px | y686-744; 156 px | idem |
| Tombol Beli A2, 1366x768 | y623-681; 87 px | y681-739; 29 px (sama dengan A2n) | idem |
| Harga dan Beli terlihat tanpa scroll | ya, di semua kasus | ya, di semua kasus (sisa terkecil 29 px; 7 px pada kartu KR di harness, bagian 8) | idem; `e2e-keluaran.txt` (G) |
| Kueri halaman publik: `resolvePreview()` | 0 sampai 2 | 0 sampai 2 (tidak berubah) | `jumlah-kueri.txt` |
| Kueri render Kurikulum (komponen) dan halaman penuh | 3 dan 6 | 3 dan 6 (kotak dan lencana: 0 kueri tambahan) | idem |
| Kueri render isi program | 1 | 3 (+2: modul dan pelajaran video bertanda pratinjau) | idem |
| Judul di atas gambar pemutar hero | 1 (bertumpuk dengan teks sampul) | 0; label bawah = `aria-label` | `ukur-publik-sebelum-sesudah.txt` |

Lighthouse diukur saat mesin dipakai dua suite PHPUnit sesi lain; K8 sesudah dan K6 rentangnya tumpang tindih (bedanya tidak bermakna), yang bermakna pada K8 adalah bobot (-166 KiB).

### 11.4 Harness Chromium

`docs/paket-e/harness-l15/e2e.cjs` dijalankan terhadap HEAD (DB harness sementara, server port 8208): **130 lulus, 0 gagal**, kode keluar 0. Keluaran lengkap: [`e2e-keluaran.txt`](bukti-l15/e2e-keluaran.txt) (spasi akhir baris dibuang; `git diff --check` bersih).

### 11.5 Lampiran berkas (`docs/paket-e/bukti-l15/`)

| Berkas | Isi |
|---|---|
| `sebelum-*.jpg`, `sesudah-*.jpg` | pasangan tangkapan layar pada 11.1 |
| `laporan-pemilik-langkah-6.jpg`, `pemutar-sesudah-*.jpg`, `kartu-flyer-tanpa-plus58-1366x768.jpg`, `kurikulum-k1-lencana-ponsel-390.jpg`, `isi-program-jangkar-ubah-video-perkenalan-390.jpg` | tangkapan harness (SESUDAH) |
| `laporan-pemilik-sebelum-sesudah.md` | tabel 11 langkah skenario pemilik, SEBELUM vs SESUDAH |
| `ukur-publik-sebelum-sesudah.txt` | posisi flyer, harga, Beli; byte sampul; label pemutar |
| `lighthouse-sebelum-sesudah.txt` | Lighthouse seluler 5 run: K8, K6, A2, A2n (HEAD), serta putaran awal (A2s juga) |
| `jumlah-kueri.txt` | jumlah kueri publik dan admin |
| `program-posters-keluaran.txt`, `ukuran-sampul.txt` | perintah `program:posters` (`--dry-run`, nyata, ulang) dan ukuran salinan |
| `e2e-keluaran.txt` | keluaran harness Chromium, 130 asersi |
| `suite-hasil.txt`, `uji-mutasi.txt` | suite penuh MariaDB dan MySQL 8; uji mutasi dan celah yang ditutup |
