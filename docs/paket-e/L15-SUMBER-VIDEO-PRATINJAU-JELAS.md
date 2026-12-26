# L-15: admin tahu video mana yang tayang sebagai pratinjau, dan tindak lanjut audit L-14

Basis: `main` @ `9cdaef5` (sudah memuat L-14 / #68). Satu PR, judul diawali `L-15:`. Tanpa migrasi. Aturan pemilihan video **tidak berubah**.

## 1. Ringkasan

| Bagian | Isi |
|---|---|
| Masalah (laporan pemilik) | Pratinjau pelajaran dimatikan atau diganti, video di halaman program tidak ikut berubah. Penyebab: **Video perkenalan** (`courses.intro_video_url`) selalu menang atas pelajaran bertanda Pratinjau, tetapi admin tidak diberi tahu. Aturan itu benar dan tetap dipakai. |
| 2.1 sampai 2.4 (admin) | Satu sumber kebenaran "video yang tayang"; kotak keterangan, lencana, dan tiga catatan di modal pelajaran pada Kurikulum; status di bawah kolom Video perkenalan pada isi program. Semuanya langsung diperbarui setelah simpan, tanpa muat ulang halaman. |
| 2.5 (tindak lanjut audit L-14) | Sampul pratinjau dikecilkan otomatis menjadi salinan WebP (1280 px untuk hero, 640 px untuk kartu ponsel); perintah sekali jalan untuk sampul lama; judul video tidak lagi ditimpakan di atas sampul; label bawah `Putar: {judul}` dengan `aria-label` sama; cadangan tinggi flyer tanpa `+58`; teks bantu admin. |
| Hasil terukur | LCP ponsel kartu dengan sampul unggahan 198 KB: **2851 ms menjadi 1429 ms** (skor 95 menjadi 100, 454 KiB menjadi 287 KiB), lebih cepat dari kartu tanpa video (1577 ms, keadaan sebelum L-14). Belum sama dengan kartu tanpa sampul sama sekali (949 ms, elemen LCP-nya teks); lihat bagian 8. Sampul yang disajikan 46 KB untuk sampul uji 203 KB (target 100 KB). Rincian di bagian 9 dan `bukti-l15/`. |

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

**D7. Pemutar.** Judul di atas gambar dihapus (terbukti pada tangkapan layar `pemutar-sebelum-judul-bertumpuk-1440.jpg`: menimpa teks "PRATINJAU GRATIS" milik sampul). Label hero `Putar: {judul}` dipotong CSS (`truncate`, `min-w-0`, kapsul `max-w-[calc(100%-2rem)]`), bukan di server, jadi teks DOM dan `aria-label` penuh dan sama persis (WCAG 2.5.3). Kartu ponsel tetap `Putar pratinjau kelas`. Tombol tetap `<button>`, kapsul 44 px, cincin fokus dan `isolate` tidak diubah. Chromium: judul 150 karakter terpotong dengan elipsis dan tetap di dalam kotak.

**D8. `flyerReserve` tanpa `+58`.** Pemutar hanya ada di hero pada desktop; salinan di kartu `lg:hidden`. Atribut `--flyer-reserve` tidak berubah. Konsekuensinya flyer lebih tinggi sampai 58 px pada layar pendek. Harga dan tombol Beli terlihat tanpa scroll di 1440x900, 1366x768, dan 1280x720 pada semua kursus fixture; sisa layar terkecil terukur pada kartu dengan batch dan kuota tanpa promo (kursus fixture KR): **7 px** di 1366x768 dan 1280x720 (flyer 228 menjadi 286 px dan 180 menjadi 238 px; sebelum L-15, dengan `+58` diemulasikan lewat `--flyer-reserve`, sisanya 65 px); di 1440x900 tidak berubah (65 px, flyer persegi dibatasi lebarnya, bukan tinggi layar). Terlihat, tetapi tipis (lihat risiko di bagian 8).

**D9. Delapan tes lama diubah, daftar tertutup** (bagian 5).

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

Tes baru: `ProgramPreviewSourceTest`, `CourseCurriculumPratinjauTest`, `CourseProgramContentPratinjauTest` (bagian admin); `FlyerOptimizerScaledTest`, `ProgramPosterCopiesTest`, `ProgramPostersCommandTest`, `ProgramPreviewLabelTest` (butir 2.5). Harness Chromium: `docs/paket-e/harness-l15/e2e.cjs` (112 asersi).

## 6. Aturan konten untuk admin

- **Unggah sampul sendiri untuk setiap kursus berbayar** (isi program, "Poster video pratinjau"), supaya halaman tidak memuat thumbnail YouTube sebelum persetujuan cookie (usulan S7 L-14).
- Ukuran yang disarankan **1280x720 (16:9)**; jpg, png, atau webp, maksimal 1 MB. Sistem membuat salinan WebP yang lebih ringan secara otomatis saat disimpan (teks bantu ada di bawah kolom unggah); berkas yang Anda unggah tetap tersimpan.
- Jangan menaruh judul video di dalam gambar sampul bila tidak perlu: judul pelajaran kini tampil di label tombol bawah hero.
- Gambar yang sangat detail atau berderau tetap bisa menghasilkan salinan di atas 100 KB (kualitas tetap 80, usulan S27); foto biasa 23-81 KB.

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
- **Sisa layar tombol Beli menipis**: tanpa `+58` flyer lebih tinggi pada layar pendek. Kartu dengan batch dan kuota tanpa promo (kursus fixture KR) di 1366x768 dan 1280x720: tombol Beli berakhir 7 px dari tepi bawah (tangkapan `kartu-flyer-tanpa-plus58-1366x768.jpg`); tetap terlihat, tetapi font produksi atau teks catatan harga yang membungkus bisa mendorongnya. Kartu dengan promo atau tautan in-house memakai lantai flyer 160 px dan aman. Keputusan pemilik (butir 2.5.3) dijalankan apa adanya; bila perlu margin lebih, naikkan konstanta ruang napas `+43` di `buy-card.blade.php` (di luar lingkup L-15).
- Target "LCP ponsel setara dengan tanpa sampul" tidak dapat dicapai secara harfiah: sampul apa pun di layar pertama menjadi elemen LCP, sedangkan tanpa sampul elemen LCP adalah teks (949 ms). Hasil terbaik yang dapat dicapai: 1429 ms, setara dengan halaman tanpa video dan dengan sampul seukuran thumbnail YouTube.

## 9. Selesai bila (instruksi bagian 5)

| Kriteria | Bukti |
|---|---|
| Admin selalu bisa melihat video mana yang tayang dan dari mana sumbernya, di Kurikulum dan isi program | Kotak keterangan dan status Video perkenalan; tes `CourseCurriculumPratinjauTest`, `CourseProgramContentPratinjauTest`; harness K, P, S; tangkapan `kurikulum-k1-...`, `kurikulum-k2-...`, `isi-program-k2-...`, `laporan-pemilik-langkah-6.jpg` |
| Modal pelajaran memberi tahu bila pratinjau pelajaran tidak akan tampil, beserta alasannya | Peringatan kuning (Video perkenalan terisi dan sah), catatan abu-abu (bukan YouTube; pratinjau paling awal); harness M; tangkapan `modal-k2-peringatan-kuning.jpg`, `modal-k3-...`, `modal-k4-...` |
| Aturan pemilihan video tidak berubah; halaman publik hanya berubah sesuai 2.5 | Tes properti kesetaraan (array `$preview` utuh vs kode lama); `git diff` terhadap `9cdaef5`: `routes/`, `config/`, `database/`, `ProgramContent.php`, `CourseController`, kode uang: 0 byte |
| Sampul dikecilkan otomatis | Unggah lewat formulir admin: 203 KB menjadi 46.518 B (`-w1280.webp`) dan 19.752 B (`-w640.webp`), tepat satu permintaan sampul per viewport (harness U); perintah untuk sampul lama (harness C, `bukti-l15/program-posters-keluaran.txt`); LCP A2 2851 menjadi 1429 ms (`bukti-l15/lighthouse-sebelum-sesudah.txt`) |
| Judul tidak bertumpuk | Harness F: nol elemen atau teks di dalam kotak selain tombol; `pemutar-sebelum-judul-bertumpuk-1440.jpg` vs `pemutar-sesudah-hero-1440.jpg`; `ProgramPreviewLabelTest` |
| Cadangan tinggi flyer benar | `--flyer-reserve` dan tinggi flyer sama dengan dan tanpa pemutar (harness G: 482 px, 360 px di 1440x900 dan 286 px di 1366x768); `ProgramFlyerReserveTest` (370, 1033); `ProgramPreviewLabelTest` |
| Seluruh suite lulus di MySQL 8 (dan MariaDB) | MariaDB 6549 lulus dan MySQL 8 6549 lulus (masing-masing 65.702 asersi, identik per testcase), 0 gagal dan 0 dilewati; baseline 6320 + 229 tes baru (`bukti-l15/suite-hasil.txt`). GitHub CI belum dijalankan oleh sesi ini |
| Satu PR, judul diawali `L-15:` | semua komit diawali `L-15:` pada satu cabang |

## 10. Catatan untuk admin (instruksi bagian 6)

Bila video di halaman program tidak berubah setelah pratinjau pelajaran dimatikan atau diganti, cek **Admin, Courses, Edit, isi halaman program, "Video perkenalan (tautan YouTube)"**. Selama kolom itu terisi, video itulah yang tayang. Kosongkan kolom itu untuk memakai pratinjau pelajaran, atau ganti videonya langsung di kolom itu. Sejak L-15, **Kurikulum menyebutnya langsung** di kotak di atas daftar modul, dan modal pelajaran memberi peringatan.

## 11. Lampiran bukti (`docs/paket-e/bukti-l15/`)

| Berkas | Isi |
|---|---|
| `lighthouse-sebelum-sesudah.txt` | Lighthouse seluler 5 putaran: A2, A2s, A2n, K8, K6 sebelum dan sesudah |
| `program-posters-keluaran.txt` | keluaran `--dry-run`, nyata, dan ulang pada fixture |
| `ukuran-sampul.txt` | ukuran asli, WebP 1280, dan WebP 640 |
| `e2e-keluaran.txt` | keluaran harness Chromium (112 asersi) |
| `suite-hasil.txt` | ringkasan suite penuh MariaDB dan MySQL 8 |
| `*.jpg` | tangkapan layar: Kurikulum (kotak, lencana, pemilik tanpa tautan Ubah), modal (kuning, abu-abu), isi program (status, teks bantu sampul), pemutar sebelum dan sesudah, kartu beli tanpa `+58` |
