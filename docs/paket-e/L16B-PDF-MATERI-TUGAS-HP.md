# L-16b: PDF, materi teks, dan tugas nyaman di HP

Bagian 4 dari "Instruksi Developer L-16: LMS nyaman di HP (Android dan iOS)". Dasar: `15fe595` (ujung L-16c, yang memuat `main` f24b4c5 dengan L-15 dan L-16a). Cabang: `claude/l16b-pdf-materi-tugas`.
**Tanpa migrasi.** Satu-satunya perubahan logika: aturan validasi unggah tugas harian (U1, disetujui pemilik 25 Des 2026). Desktop (>= 1024 px) tidak berubah.

## 1. Ringkasan

| Butir | Yang berubah | Kode |
|---|---|---|
| 4.1 Viewer PDF | Di HP tinggi mengikuti dokumen (tanpa `h-[85vh]`, tanpa gulir bertingkat); bar kontrol `sticky` tepat di atas bar navigasi pelajaran sehingga selalu terlihat dan terjangkau; geser kiri/kanan mengganti halaman; cubit dan ketuk dua kali; Hand Tool disembunyikan pada `pointer: coarse`; kembali ke atas dokumen setelah pindah halaman; tombol "Layar penuh" (lapisan `fixed`, bukan Fullscreen API) yang ditutup tombol kembali Android | `resources/js/pdf-viewer.js`, `show.blade.php` (blok dokumen), `app.css` |
| 4.2 Materi teks | Tabel dibungkus `div.tabel-gulir` SAAT TAMPIL (di server, tanpa mengubah isi database maupun `RichText`); tautan panjang dipatahkan; `pre`, gambar, iframe `max-width: 100%`; `prose` 16 px di HP, `prose-lg` 18 px dari `lg` | `show.blade.php` (blok teks), `app.css` |
| 4.3 Tugas | Tugas harian menerima foto JPG/PNG dan batas 10 MB untuk semua jenis berkas; komponen unggah baru: pemeriksaan ukuran/jenis di browser, nama dan ukuran berkas, pratinjau foto, bilah kemajuan nyata dari `livewire-upload-progress`, tombol Batalkan; dipakai di tugas harian (dua form) dan Tugas Akhir; target sentuh 44 px | `Show.php` (satu aturan validasi), `components/unggah-berkas.blade.php` (baru), `show.blade.php`, `submission-form.blade.php`, `lang/id/validation.php` (satu baris) |

Dikerjakan dalam dua bagian pada cabang yang sama: bagian A (4.1, viewer PDF) dan bagian B (4.2 dan 4.3). Dokumen ini mencakup keduanya. Harness: `docs/paket-e/harness-l16b/` (`README-pdf.md` untuk A, `README.md` untuk B).

## 2. Hasil terukur (Chromium, emulasi sentuh; angka SEBELUM -> SESUDAH)

### 2.1 Viewer PDF (bagian A; harness `e2e-pdf.cjs`)

| Ukuran | Viewer (tinggi px) | Bar kontrol (y atas..bawah) | Tombol bar terjangkau (`elementFromPoint`) |
|---|---|---|---|
| 320x568 | 483 (85vh) -> 500 (mengikuti dokumen) | 501..550, tertutup bar pelajaran -> 450..503, tepat di atas bar pelajaran 503..568 | **0 dari 5 -> 5 dari 5** |
| 360x640 | 544 -> 557 | 562..611, tertutup -> 522..575 | **0 dari 5 -> 5 dari 5** |
| 390x844 | 717 -> 599 | 735..784 -> 613..666 | 5 dari 5 sebelum dan sesudah |
| 640x360 (miring) | 306, dengan gulir bertingkat 244/843 -> 953 tanpa gulir bertingkat | 308..373 (melewati layar 360) -> 307..360 menempel di dasar | 5 dari 5 sesudah |
| 1440x900 | 765 | 820..885 `absolute` | tidak berubah |

Kanvas A4 di layar 360 px: 294x415 -> 344x486 (+17%). Target sentuh < 44 px pada halaman PDF: 5 -> 0. Tombol tanpa nama aksesibel: 2 -> 0. Lighthouse seluler (median 5 putaran): aksesibilitas 92 -> 100; kinerja pdf30 82 -> 86 dan pdf1 78 -> 86; CLS 0 -> 0,001 dan 0; LCP sama (sekitar 3,25 dtk).
PDF 30 halaman terbaca hanya dengan geser (29 geser kiri sampai halaman 30, median 218 ms per geser) dan kembali dengan 29 geser kanan.

### 2.2 Materi teks (bagian B; harness `e2e.cjs` suite `teks`)

| Hal | Sebelum | Sesudah |
|---|---|---|
| Lebar isi pembungkus luar (`scrollWidth`/`clientWidth`) pada materi bertabel dan tautan panjang, 320x568 | 718 / 288 (seluruh materi bergeser ke samping) | **288 / 288** |
| idem 360x640 | 718 / 328 | **328 / 328** |
| `scrollWidth` dokumen di 320, 360, 390, 640 | sama dengan lebar layar (L-16a memindahkan gulir ke pembungkus luar) | sama dengan lebar layar, dan pembungkus luar tidak menggulir |
| Tabel 12 kolom | menggulirkan SELURUH materi | menggulir sendiri di dalam `div.tabel-gulir` (887 px di wadah 272-342 px); dapat difokus papan ketik |
| Tautan panjang (710 px) | `overflow-wrap: normal` | `anywhere`, tidak melebihi kolom |
| Blok kode lebar (2.642 px; 2.586 px sesudah huruf 16 px) | menggulir sendiri, tidak dapat difokus | menggulir sendiri, dapat difokus (`tabindex=0`, `role=region`) |
| Ukuran huruf `prose` di HP | 18 px / 32 px | **16 px / 28 px** |
| Desktop 1440/1280/1024 | prose-lg 18 px / 32 px | **18 px / 32 px, 0 piksel beda** (lihat 2.4) |

### 2.3 Tugas (bagian B; harness `e2e.cjs` suite `tugas`, `akhir`, `instruktur`)

| Hal | Sebelum | Sesudah |
|---|---|---|
| Berkas yang diterima tugas harian | PDF, Word, Excel, ZIP, RAR, maksimal 5 MB | + foto JPG/PNG, maksimal **10 MB untuk semua jenis** (PPT/PPTX tidak ikut) |
| Nama berkas sebelum kirim | tidak tampil | kartu: nama, ukuran (koma desimal), pratinjau foto 64 px (naturalWidth 1200 terukur) |
| Bilah kemajuan | animasi `animate-pulse` tanpa angka | nyata: 60 nilai berbeda 2..100, naik monoton (jaringan dibatasi 700 KB/s, PDF 4 MB), tombol Kirim nonaktif selama unggah |
| Batal | tidak ada | tombol Batalkan 44 px; kartu hilang, input kosong, tidak ada yang tersimpan |
| Berkas 11 MB, 10 MB + 1 byte, 13 MB | diunggah dulu lalu ditolak server ("... tidak boleh berukuran lebih dari 5120 kilobita"); 13 MB galat mentah "taskFile gagal diunggah." | **ditolak di browser, 0 permintaan unggah**, pesan Indonesia dengan nama dan ukuran berkas |
| SVG, GIF, HTML, PHP, HEIC | ditolak server | ditolak di browser dengan pesan Indonesia (HEIC dengan petunjuk "Paling Kompatibel"); server tetap menolak dari ISI berkas |
| Foto tepat 10 MB (10.485.760 B) | ditolak (batas 5 MB) | lolos browser dan server, tersimpan |
| Zona unggah | 238x186 (320 px) | 238x254 (teks bantu bertambah satu baris), >= 48 px, terbuka dengan ketukan, satu berkas |
| "Unduh Berkas" (tugas terkirim) | 82 x 16 px | **98 x 44 px** (di HP) |
| Tautan berkas Tugas Akhir | tinggi 40 px | tinggi 44 px (di HP) |
| "Simpan Perubahan" (unggah ulang) | tanpa tinggi minimum | min 48 px (di HP) |

### 2.4 Desktop sebelum vs sesudah (nol piksel; `pixdiff.py`, toleransi 0)

54 tangkapan (9 adegan x 3 ukuran x 2 varian: layar biasa dan layar sangat tinggi). **Teks, tugas terkirim (tertutup), tugas dinilai, Tugas Akhir (awal, form, menunggu, dinilai): 0 piksel beda di 1440x900, 1280x800, 1024x768.** Berbeda hanya (disengaja, satu baris teks bantu baru yang menggeser isi di bawahnya): `tugas` (tugas kosong) dan `tugas_pending_form` (akordeon unggah ulang). Viewer PDF desktop: 9 dari 9 tangkapan identik (bagian A, `e2e-pdf.cjs` suite `shots`).
Satu selisih 142 piksel (selisih maksimum 7 dari 765) pada `tugas_pending.tinggi.png` 1024x768 adalah derau antarlari: dua tangkapan SEBELUM dari kode yang sama berbeda di kotak yang sama.

### 2.5 Bobot

`app-*.css` 180.930 -> 189.969 B (gzip 26.523 -> 28.080); `pdf-viewer-*.js` 3.731 -> 10.006 B (gzip 1.542 -> 3.829). Chunk `pdf-*.js`, worker PDF.js, `certificate-validate`, `lesson-video`, `program-page`, `tracking` tidak berubah. **Tidak ada entri Vite baru** (`vite.config.js` 0 byte); komponen unggah memakai Alpine inline.

## 3. Keputusan (D) dan bukti

| # | Keputusan | Alasan dan bukti |
|---|---|---|
| D1 | Bar kontrol PDF `max-lg:sticky` dengan `bottom: var(--pdf-bawah)`; `--pdf-bawah` = tinggi bar navigasi pelajaran, diukur JS (cadangan CSS 65 px, 0 di HP miring); desktop `lg:absolute bottom-0` | Sebelumnya bar PDF berada DI BAWAH bar pelajaran (z-20): 0 dari 5 tombol terjangkau di 320 dan 360 px. Tinggi bar pelajaran berubah menurut safe-area, isi, dan orientasi, jadi diukur. Terukur 5 dari 5 di 6 ukuran |
| D2 | Pointer Events (hanya sentuh/pena; mouse tetap Hand Tool) dengan `touch-action` dinamis: `pan-y` saat dokumen pas lebar, `pan-x pan-y` saat kanvas lebih lebar. Geser: selisih mendatar >= 60 px dan lebih dari 1,5 kali selisih tegak. Cubit: transform CSS lalu satu render tajam ke `ZOOM_STEPS` terdekat. Ketuk dua kali: <= 100% -> 200%, selain itu 100% | Di Chromium `auto` dan `pan-x pan-y` membuat geser mendatar di-`pointercancel`; hanya `pan-y` meloloskannya dan membiarkan gulir vertikal bebas; `none` mengunci gulir (dilarang instruksi) |
| D3 | Akar `div.w-full` (`x-data`, `wire:ignore`, `data-src`, larangan klik kanan) membungkus lapisan `div.pdf-viewer` (`lg:h-[85vh] lg:overflow-hidden lg:rounded-2xl lg:border`; di HP selebar layar tanpa overflow). Padding kontainer dibaca dari CSS (bukan konstanta 32) | `h-[85vh]` dan `overflow-hidden` hanya dari `lg` supaya leluhur `sticky` tidak overflow di HP. Desktop 0 piksel beda |
| D4 | "Layar penuh" = kelas `.pdf-layar-penuh` (`fixed`, z-60) pada elemen yang SAMA, bukan Fullscreen API; `x-trap.noscroll.inert`; Escape; tombol kembali lewat `history.pushState` bertoken unik per pembukaan dan `popstate` | iPhone tidak mendukung Fullscreen API untuk elemen selain video. Kanvas tidak dipindah atau dimuat ulang (`wire:ignore`, objek PDF.js, `renderSeq` utuh). Token unik mencegah entri riwayat basi sesudah muat ulang menyangkutkan lapisan |
| D5 | Hand Tool disembunyikan lewat `[@media(pointer:coarse)]:hidden`; JS mematikan keadaan aktifnya bila `pointer: coarse` menjadi benar | Desktop tetap punya Hand Tool (terukur: seret mouse pada 300% menggeser dokumen) |
| D6 | Pindah halaman: kontainer ke 0,0 lalu, di bawah `lg` dan bukan layar penuh, gulir halaman instan sampai atas dokumen tepat di bawah header yang menempel. Semua gulir terprogram `behavior: 'instant'` | `html` memakai `scroll-behavior: smooth`; gulir terprogram bergaya smooth merusak pengukuran dan jangkar zoom (meleset 26-50 px) |
| D7 | Pembungkus tabel di SERVER saat tampil: Blade `preg_replace` pada keluaran `RichText::clean()`; CSS `.tabel-gulir { overflow-x: auto }` dan `display: contents` dari 1024 px | CSS `table { display: block }` merusak semantik tabel di Safari/VoiceOver; JS butuh entri Vite baru (`vite.config.js` harus 0 byte) dan pembungkus hilang saat morph Livewire. Regex aman karena sanitizer mengubah `<` di teks dan atribut menjadi `&lt;` (terukur, dan dijaga tes: contoh kode "<table>" tidak dibungkus). `display: contents` menjaga desktop identik (wadah blok baru mengubah runtuhnya margin tabel) |
| D8 | `prose` menjadi `prose lg:prose-lg` (kelas `materi-teks` ditambahkan) | `prose` polos = 16 px / 28 px; `prose-lg` = 18 px / 32 px. Desktop 0 piksel beda |
| D9 | Satu komponen Blade `x-unggah-berkas` (Alpine inline) di tiga tempat. Pemeriksaan di browser dalam fase TANGKAP (`@change.capture`) dengan `stopPropagation`, sebelum pendengar `change` milik Livewire: berkas yang ditolak tidak pernah dikirim. Ukuran di dekat batas (mis. 10 MB + 1 byte) ditampilkan dalam KB ("10.241 KB, melebihi batas 10 MB"), bukan "10,0 MB, melebihi batas 10 MB". Event dipasang dengan `x-on:livewire-upload-*` | Perilaku sama di tiga form, tampilan idle tidak berubah, tanpa entri Vite. Sintaks singkat `@livewire-upload-*` dikira Blade direktif `@livewire` dan galat "Too few arguments to closure" saat render (jebakan terukur; dijaga tes) |
| D10 | `Show::submitTask()`: `'required\|file\|mimes:pdf,doc,docx,xls,xlsx,zip,rar,jpg,jpeg,png\|max:10240'` dengan pesan Indonesia (wajib, tidak valid, jenis, ukuran, catatan) | U1. `mimes` memeriksa ISI berkas: PHP/HTML/SVG/GIF/HEIC bernama `.jpg` ditolak. Penyimpanan (disk privat `local`, `lesson_submissions`), aturan "sudah dinilai tidak dapat diganti", penjaga mode preview, dan jalur unduh serta izinnya: 0 baris berubah |
| D11 | `config/livewire.php` TIDAK diubah | Aturan bawaan unggahan sementara `file\|max:12288` (12 MB) cukup untuk 10 MB; 10 MB lolos (terukur), 11 MB ditolak browser. Konsekuensi: server harus punya `upload_max_filesize >= 12M` dan `post_max_size >= 16M` (checklist rilis) |
| D12 | Teks bantu di dua form tugas harian: "PDF, Word, Excel, ZIP, RAR, atau foto JPG/PNG (maksimal 10 MB)" dan "Lebih dari satu halaman? Gabungkan menjadi PDF atau ZIP."; `accept` memuat `.jpg,.jpeg,.png,image/jpeg,image/png`; TANPA atribut `capture` | Instruksi 4.3. Token MIME membantu iOS/Android menawarkan kamera atau pustaka foto (unverified). Tanpa `capture` peserta memilih kamera ATAU galeri |
| D13 | Target sentuh di HP: Previous/Next/Layar penuh 44x44, zoom 36x44 di bawah `sm`; "Unduh Berkas" dan tautan berkas Tugas Akhir 44 px; "Simpan Perubahan" 48 px | T16. Zoom 36 px agar lima kontrol muat di 320 px (S4) |
| D14 | `lang/id/validation.php`: atribut `files.0` => `berkas` | Galat unggahan sementara Livewire (PHP menolak berkas lebih dulu) memakai atribut `files.0`; tanpa terjemahan peserta melihat "taskFile gagal diunggah." Dijaga tes |
| D15 | Overlay "Loading PDF..." `max-lg:pointer-events-none`, spinner `sticky`; tempat A4 dipesan sebelum PDF dimuat (`.pdf-menunggu`) | Overlay lama menelan sentuhan. Tanpa tempat yang dipesan CLS 0,38 dan kinerja 67 (Lighthouse); sesudahnya CLS 0,001 |

## 4. Usulan (S): bawaan konservatif dan cara membalik

| # | Usulan | Bawaan | Cara membalik |
|---|---|---|---|
| S1 | Tombol Layar penuh di desktop | Tidak (`lg:hidden`) | Hapus `lg:hidden` (CSS lapisan tanpa media query) |
| S2 | Geser di atas zoom 100% | Menggeser dokumen secara native, tidak mengganti halaman | n/a |
| S3 | Render tajam tanpa kedip dengan kanvas ganda | Tidak (2 x 64 MB pada `MAX_PIXELS`); kedip 20-90 ms (CPU 1x) | Kanvas ganda hanya bila piksel baru <= 4 MP |
| S4 | Tombol zoom +/- 36x44 di bawah `sm` | Ya | Perlebar ke 44 dan sembunyikan label % di bawah 360 px |
| S5 | Hand Tool disembunyikan menurut `pointer: coarse` (pointer utama) | Ya | `any-pointer: coarse` |
| S6 | Ketuk dua kali: <= 100% -> 200%, selain itu 100% | Ya | Mis. 125/150% juga ke 200% |
| S7 | Pembungkus tabel di server (Blade) | Ya | Opsi CSS-only atau JS |
| S8 | Blok kode `pre` jadi wilayah gulir yang dapat difokus di HP (menutup catatan L-16a) | Ya | Hapus tiga atribut pada `<pre` |
| S9 | `overflow-wrap: anywhere` hanya di HP dan tidak pada `td/th` | Ya | Hapus aturan |
| S10 | Desktop: tabel lebar di materi panjang menjorok keluar kartu (783 > 704 px di 1440; temuan lama) | Tidak diubah (desktop dikunci) | Hapus `display: contents` |
| S11 | `prose` 16 px di HP | Ya | `max-lg:prose-lg` atau `text-[17px]` |
| S12 | Tugas Akhir memakai komponen unggah yang sama untuk perilaku (pemeriksaan di browser, kartu, pratinjau, kemajuan); aturan servernya, penyimpanan, tampilan idle, `accept`, dan teks bantunya tidak berubah; kotak hijau nama berkas dan spinner lama digantikan kartu | Ya | Lepas `<x-unggah-berkas>` di `submission-form.blade.php` |
| S13 | `accept` tugas harian memuat juga `image/jpeg,image/png` | Ya (unverified di iOS). `accept` Tugas Akhir TIDAK ditambah token MIME (menjaga perilakunya) | Hapus dua token MIME |
| S14 | HEIC iPhone | Pesan jelas di browser dan server; tidak dikonversi; tidak dibuka | Perlu uji iPhone nyata |
| S15 | Foto > 10 MB (kamera 50 MP+ sering 10-25 MB) | Ditolak dengan pesan; tidak dikompres otomatis | Kompres di browser (canvas sisi 2560 px, kualitas 0,85): fitur baru, mengubah isi berkas |
| S16 | EXIF/GPS foto tidak dibuang | Ya (disk privat; hanya peserta dan staf berwenang) | Buang EXIF di browser atau server (butuh GD/Imagick) |
| S17 | Aturan `prefers-reduced-motion` lama memasang `!scroll-smooth` (terbalik) dan `html` memakai `scroll-behavior: smooth` global | Tidak diubah (di luar lingkup); viewer memakai `instant` | Ganti ke `!scroll-auto` di PR lain |
| S18 | Teks viewer tetap Inggris (Previous, Next, Zoom In, Loading PDF...) | Ya (U4); hanya nama aksesibel diperbaiki | PR bahasa tersendiri |
| S19 | Bar PDF tetap menempel (53 px) di HP miring, berbeda dari bar pelajaran yang statis | Ya | Tambahkan `.pdf-bar` ke aturan `position: static` HP miring |
| S20 | Sisa entri riwayat sesudah muat ulang saat Layar penuh terbuka | Diterima (satu tekan Kembali ekstra tanpa efek) | n/a |
| S21 | Overlay Loading tidak menelan sentuhan di HP | Ya | Kembalikan overlay lama |
| S22 | `lang/id/validation.php` atribut `files.0` | Ya (satu baris) | Hapus baris |
| S23 | Pergeseran tata letak saat memuat PDF di desktop (CLS 0,129 di 1440x900) sudah ada di kode dasar | Tidak diubah (desktop dikunci) | Pesan ukuran kanvas juga di desktop |
| S24 | Nama berkas TANPA ekstensi tetapi bertipe MIME JPEG/PNG/PDF diterima oleh pemeriksaan browser (berkas dari penyimpanan awan di Android kerap tanpa ekstensi). Server tetap memeriksa ISI | Ya | Hapus `ekstensiBerkas()` dan pakai ekstensi dari nama |
| S25 | `.materi-teks :is(...)` memerlukan `:is()` (iOS 14+, Chrome 88+). Di peramban lebih tua aturan tautan panjang dan `max-width` diabaikan; pembungkus luar L-16a tetap menjadi pengaman | Diterima | Tulis daftar selektor satu per satu (+ ukuran CSS) |
| S26 | JPEG sah yang disisipi kode PHP di ujung berkas diterima (`mimes` memeriksa jenis isi, bukan kebersihan). Aman: disimpan di disk privat dengan nama acak `.jpg`, disajikan hanya sebagai unduhan `attachment`, tidak pernah dieksekusi; sama dengan Tugas Akhir yang sudah ada | Diterima | Pindai/ubah ukuran gambar di server (butuh GD/Imagick) |
| S27 | Panel instruktur hanya menyediakan unduhan foto (tanpa pratinjau di tempat) | Tidak diubah (L-16d) | Tambah pratinjau di `lesson-submission-manager` |

## 5. Tes

**Baru (66 tes bagian B + 20 bagian A, semua berkas baru; MariaDB dan MySQL 8):**

| Berkas | Tes | Menjaga |
|---|---|---|
| `Kelas/ViewerPdfHpStrukturTest` (bagian A) | 20 | Tanpa `h-[85vh]` polos, leluhur bar tanpa overflow, `wire:ignore`, satu `pdfViewer(`, bar sticky, Hand Tool, Layar penuh, `MAX_PIXELS`, `ZOOM_STEPS`, pembatalan render, objek PDF.js di closure, Pointer Events, `GESER_MIN`, riwayat bertoken, tanpa Fullscreen API |
| `Kelas/MateriTeksHpTest` | 12 | Tiap tabel (juga bersarang) terbungkus; contoh kode "<table>" tidak dibungkus; `pre` dapat difokus; tanpa tabel keluaran identik dengan `RichText::clean()`; isi database dan `RichText` tidak berubah; `prose lg:prose-lg`; pembungkus luar L-16a utuh; aturan CSS sumber |
| `Kelas/UnggahTugasHarianTest` | 37 | JPG/PNG/PDF/Word/Excel/ZIP diterima dan tersimpan di disk privat `lesson_submissions`; 10240 KB lolos dan 10241 KB ditolak (pesan persis); PPTX/PPT/SVG/GIF/HTML/PHP/HEIC/EXE ditolak; 6 berkas menyamar ditolak dari ISI; dua berkas ditolak; tugas dinilai terkunci; staf pratinjau ditolak; instruktur pemilik mengunduh foto dengan nama aslinya, instruktur lain 403, admin boleh; peserta lain tidak; tidak dapat diambil lewat URL publik; `config/livewire.php` tidak berubah; pesan galat tahap sementara |
| `Kelas/UnggahTugasHpStrukturTest` | 13 | `accept` di dua tempat, tanpa `capture`, teks bantu persis, tanpa `@livewire-upload`, komponen (fase tangkap, `stopPropagation`, HEIC, `progressbar`, `createObjectURL`/`revokeObjectURL`, `$cancelUpload`), Tugas Akhir memakai komponen tanpa mengubah aturan dan teksnya; isi `x-data` komponen tidak memuat tanda kutip ganda mentah (satu tanda kutip memutus atribut dan Alpine mengevaluasi ekspresi terpotong; PHPUnit tidak menjalankan JS, hanya harness Chromium yang menangkapnya) |
| `Kelas/CssBuildL16bTest` | 4 | Kelas komponen unggah, form Tugas Akhir, dan aturan `.tabel-gulir`/`.materi-teks` ada di CSS yang dikomit; blok HP miring L-16b tidak menjadi blok landscape terakhir |

**Tes lama yang berubah: TIDAK ADA** (`git diff --name-status 15fe595...HEAD -- tests` hanya `A`). Tes lama yang berisiko dan lulus tanpa diubah: `KerangkaKelasHpTest` (mengambil blok `@media` landscape TERAKHIR: blok HP miring L-16b memakai penulisan kueri yang berbeda), `PenyintasMutasiKelasHpTest` M35 (kelas ada di CSS yang dikomit), `MarkCompleteButtonTest` (`pdfViewer(` <=> entri Vite), `ValidasiSertifikatBundelTest` (`MAX_PIXELS`, pendaftaran dua jalur), `ProgramPreviewScriptTest`/`FmsViewAssetsTest` (himpunan aset = manifest), `BladeViewsCompileTest`, `PenguatanMutasiKelasTest` (staf pratinjau), `SubmissionUploadSecurityTest`, `ReviewAuthorizationFindingsTest`, `LocaleIndonesiaTest`. Teks "Mark Complete" dan "Watch to Complete" tidak disentuh.

**Uji mutasi bagian B** (`bukti-l16b/mutasi-b.txt`): 32 mutan (tabel tidak dibungkus, `prose-lg` polos, `display: contents` hilang, `anywhere` pada sel, RichText dilewati, `max:5120`/`max:10241`, tanpa `jpg`, tambah `ppt`/`svg`, disk `public`, tugas dinilai boleh diganti, `accept` tanpa `jpg`, atribut `capture`, teks bantu hilang, tanpa `stopPropagation`, `>=`, fase bubble, `@livewire-upload`, `:disabled` hilang, batas 11 MB, pratinjau tidak dicabut, Batalkan < 44 px, izin menambah `ppt`, Unduh Berkas < 44 px, Tugas Akhir tanpa komponen, HEIC tidak dikenali, `files.0` dihapus, kemajuan tidak dicatat, pesan tanpa HEIC): **32 dari 32 mati** oleh PHPUnit. Enam mutan perilaku browser juga dijalankan terhadap harness Chromium: 5 mati (B18, B19, B21, B28, B30); **B17 (tanpa `stopPropagation`) hidup di harness** karena setara perilaku: input dikosongkan lebih dulu sehingga Livewire tidak melihat berkas; `stopPropagation` adalah sabuk kedua dan dijaga PHPUnit. Bagian A: 33 mutan, 33 mati (29 oleh PHPUnit dan harness, 4 hanya PHPUnit).

**Harness Chromium pada build akhir:** bagian B `e2e.cjs` 188/188 (teks 88, tugas 63, akhir 16, instruktur 6, desktop 15). Catatan: pemeriksaan "halaman instruktur terbuka" sempat terlalu longgar (lulus pada /login yang berstatus 200 bila sesi tersimpan basi); kini memeriksa alamatnya; bagian A `e2e-pdf.cjs` 262/262 (pdf 207, layar penuh 22, desktop 33); regresi L-16a (`kerangka`, `bar`, `menu`, `miring`, `desktop`) 702/702. Keluaran: `bukti-l16b/e2e-keluaran-b.txt`, `e2e-keluaran-pdf.txt`, `regresi-l16a.txt`.

**Temuan tes (tidak ada bug aplikasi):** Livewire memasang tampilan paginasinya sebagai status STATIS saat komponen berpaginasi dirender dan memulihkannya sesudah render; aksi yang mengembalikan unduhan (`LessonSubmissionManager::downloadFile`) berhenti sebelum render sehingga tampilan itu tersisa. Terukur: bila tes unduhan berjalan sebelum `LocaleIndonesiaTest` dalam satu proses, tes "Navigasi Halaman" gagal. `UnggahTugasHarianTest` memulihkannya di `tearDown`.

**Suite penuh** (`php artisan test` tanpa saringan, DB dan storage milik sendiri, pada komit `9c63d48`; komit sesudahnya hanya mengubah dokumen ini dan `bukti-l16b/suite.txt`): **MariaDB 10.11: 6.807 lulus, 0 gagal (69.351 asersi); MySQL 8.0.46: 6.807 lulus, 0 gagal (69.351 asersi).** Baseline terukur dasar `15fe595` = 6.721 lulus (68.487 asersi); + 20 tes bagian A (381 asersi) + 66 tes bagian B (483 asersi) = 6.807. Rincian: `bukti-l16b/suite.txt`.

## 6. Berkas

Diubah: `app/Livewire/Classroom/Show.php` (satu aturan validasi dan pesan), `lang/id/validation.php` (+1 atribut), `resources/js/pdf-viewer.js`, `resources/css/app.css`, `resources/views/livewire/classroom/show.blade.php` (hanya blok dokumen, teks, dan dua form tugas; bar pelajaran, menu, tes, kuis tidak disentuh), `resources/views/livewire/classroom/submission-form.blade.php`, `resources/views/components/unggah-berkas.blade.php` (baru), `public/build/*`, tes baru, harness dan bukti.
**0 byte terhadap `15fe595`** (diperiksa dengan `git diff --stat`): `routes/`, `database/`, `composer.*`, `phpunit.xml`, `.github`, `config/*` (termasuk `livewire.php`), `vite.config.js`, `tailwind.config.js`, `resources/views/layouts/*`, `app/Support/RichText.php`, `app/Livewire/Classroom/SubmissionForm.php`, `resources/js/certificate-validate.js`, kode uang D3, `Enrollment.php`, FMS, Gate/Kewenangan, pemutar tes dan kuis, `lang/en*`. `app/` hanya `Show.php`.

## 7. Cara membalik

| Butir | Cara |
|---|---|
| 4.1 viewer PDF | Kembalikan `resources/js/pdf-viewer.js`, blok dokumen di `show.blade.php`, dan blok CSS L-16b di `app.css`, lalu bangun ulang |
| 4.2 materi teks | Kembalikan blok teks di `show.blade.php` (`{!! RichText::clean(...) !!}`, `prose prose-lg`) dan aturan `.tabel-gulir`/`.materi-teks` di `app.css`; isi database tidak pernah diubah |
| 4.3 aturan unggah | Kembalikan satu baris aturan di `Show.php` (`...zip,rar\|max:5120`); tidak ada data yang berubah |
| 4.3 komponen unggah | Lepas `<x-unggah-berkas>` di tiga tempat; form kembali ke perilaku lama |
| Semuanya | Pasang kembali paket sebelumnya; tidak ada migrasi dan tidak ada data yang berubah. Setelah membalik kode, `npm run build` dan komit `public/build` |

## 8. CHECKLIST RILIS (untuk pemilik)

- [ ] **Sebelum merilis: pastikan `upload_max_filesize` >= 12M dan `post_max_size` >= 16M di cPanel (MultiPHP INI Editor).** Tanpa itu foto 6-10 MB gagal pada tahap unggahan sementara. Perintah untuk memeriksa: halaman `phpinfo` sementara atau MultiPHP INI Editor (nilai efektif untuk domain LMS, bukan hanya nilai bawaan server).
- [ ] Rilis di luar jam ramai: peserta yang sedang mengerjakan tes masih memuat HTML dan aset lama.
- [ ] Bila `main` bergerak sebelum penggabungan: gabungkan `main` lalu BANGUN ULANG (`storage/framework/views/*.php` dikosongkan dulu, `npm run build`); jangan menyelesaikan konflik berkas `public/build` dengan tangan.
- [ ] Aset lama di `public/build/assets` (`app-C6hsQljM.css`, `pdf-viewer-ZVmU8nHj.js`) **jangan dihapus pada rilis yang sama**; hapus pada rilis berikutnya.
- [ ] Uji di iPhone nyata (Safari, iOS 16.4 ke atas): foto dari kamera DAN galeri (HEIC: apakah Safari mengirim JPG?), foto 10 MB, PDF 30 halaman (geser, cubit, ketuk dua kali, Layar penuh, tombol kembali), materi teks bertabel di 320 px.
- [ ] Uji di Android kelas menengah (Chrome): hal yang sama, serta tombol Kembali fisik saat Layar penuh terbuka.
- [ ] Lampirkan video layar <= 3 menit per perangkat (instruksi bagian 9.3).

## 9. Yang tidak dapat diverifikasi (unverified)

- **Safari iOS dan iPhone nyata:** `position: sticky; bottom` dengan bilah alamat yang bergerak, `gesturestart`/cubit, `touch-action` pinch, kunci gulir `overflow: hidden` pada iOS < 16, `overscroll-behavior`, gestur geser-tepi untuk Kembali, inset poni nyata (hanya PEMAKAIAN `env()` terbukti lewat CDP).
- **Foto iPhone HEIC:** apakah Safari mengirim JPEG (terutama dengan `accept` memuat `image/jpeg`) tidak dapat diuji di sandbox. Pesan HEIC hanya dibuktikan dengan berkas SINTETIS (kepala `ftypheic`), bukan foto iPhone asli; HEIC tidak dibuka dan tidak dikonversi tanpa persetujuan pemilik.
- **Pemilih berkas nyata:** apakah iOS/Android menawarkan kamera dan galeri dengan `accept` ini (tanpa `capture`).
- **Cubit dua jari, geser, dan kecepatan gestur nyata** (hanya sentuhan sintetis CDP); ambang 60 px dan jeda ketuk dua kali 350 ms diukur di emulasi.
- **Tombol Kembali fisik Android** (diemulasi `history.back()` dan `page.goBack()`).
- **`php.ini` produksi** (12M/16M) dan jaringan seluler nyata (hanya `Network.emulateNetworkConditions`).
- **Waktu render dan memori di HP lama:** hanya CPU throttling; zoom 300% di DPR 3 pada layar 390 px kini mencapai 16 MP (63 MB) = batas `MAX_PIXELS` (sebelumnya 12 MP). HP berRAM kecil dapat kehabisan memori pada 300%; batas tidak diturunkan (aturan instruksi).
- **Safari <= 13** (`MediaQueryList.addListener`) dan peramban tanpa `:is()` (S25): dibaca dari kode, tidak dijalankan.
- Bilah alamat dinamis dan papan ketik virtual (Chromium headless: `100vh` = `100dvh`).

## 10. Daftar fitur yang wajib tetap berfungsi (instruksi bagian 8)

| Fitur | Hasil |
|---|---|
| Video YouTube: putar, layar penuh, tombol selesai terkunci, pesan galat | Tidak disentuh (`lesson-video.js`, blok video, bar pelajaran 0 baris berubah); tes lama lulus. YouTube diblokir di sandbox: tidak diuji di browser |
| Video unggahan (`<video controls>`) | Tidak disentuh; tes lama lulus |
| PDF: pindah halaman, zoom, tajam di layar 3x, Hand Tool di desktop | Harness: tombol Previous/Next/zoom bekerja; bitmap/CSS = 3,00 di DPR 3 (390 px) dan <= 16 MP; Hand Tool desktop menggeser dokumen dengan mouse; viewer 85vh 0 piksel beda |
| Materi teks, gambar, blok kode | Harness `teks` dan 0 piksel beda di desktop; isi database dan `RichText` tidak berubah; sesudah pembaruan Livewire (`$wire.$refresh()`) pembungkus tabel dan `pre` tetap satu per elemen dengan `tabindex`, `role`, dan `aria-label` utuh |
| Tugas harian dan Tugas Akhir: unduh soal, unggah, kirim ulang, status, umpan balik | Harness `tugas`, `akhir`, `instruktur` (unggah foto/PNG/PDF/PowerPoint, kirim ulang, status menunggu dan dinilai, unduhan peserta dan instruktur); 0 piksel beda pada tugas terkirim, dinilai, dan Tugas Akhir di desktop. Umpan balik dinilai: markup tidak diubah |
| Pre-Test, Post-Test, Kuis (mulai, acak, timer, simpan otomatis, luring, kirim, hasil, ulang, tinjau, Bank Soal) | Tidak disentuh (0 byte); tes lama lulus; harness L-16a `kerangka`/`bar`/`menu`/`miring`/`desktop` 702/702 |
| Kunci urutan materi, pelajaran bonus, Mode Preview admin | Tidak ada logika yang diubah; staf pratinjau tetap ditolak mengunggah (tes baru dan `PenguatanMutasiKelasTest`) |
| Syarat Kelulusan, modal selesai, sertifikat dan validasi QR | Tidak disentuh; tes lama lulus |
| Masa akses, Perpanjang Akses, Hubungi Admin | Tidak disentuh; tes lama lulus |
| Notifikasi, Profil, Pusat Bantuan, Dashboard | Tidak disentuh |
| Beli tamu, kode promo, Midtrans Snap, menunggu VA, bukti bayar, banner cookie, pelacakan (jumlah event tidak berubah) | Tidak disentuh; `tracking.js` 0 byte; satu-satunya permintaan jaringan baru: unggahan sementara Livewire yang sudah ada |
| Admin dan instruktur: menu dan aksi tabel | Tidak disentuh; instruktur pemilik mengunduh foto (nama asli, isi utuh), instruktur lain 403 |

## 11. Kriteria "Selesai bila" (instruksi 4.3)

| Kriteria | Hasil | Sisa |
|---|---|---|
| Bar kontrol PDF terlihat tanpa menggulir | Ya: `scrollY = 0`, 5 dari 5 tombol terjangkau di 320x568, 360x640, 390x844, 412x915, 640x360, 568x320 | Perangkat nyata |
| PDF 30 halaman bisa dibaca tanpa tombol | Ya: 29 geser kiri sampai halaman 30, 29 geser kanan kembali; batas atas dan bawah tidak terlewati | Geser jari nyata |
| Tidak ada materi teks yang membuat halaman bergeser ke samping di 320 px | Ya: `scrollWidth` dokumen 320 = lebar layar, pembungkus luar 288 = 288, tabel menggulir di dalam wadahnya | Perangkat nyata |

## 12. Bukti dan cara mengulang

Tangkapan layar SEBELUM/SESUDAH 390 dan 1440 px: `docs/paket-e/bukti-l16b/`. Harness: `docs/paket-e/harness-l16b/` (`README.md` bagian B, `README-pdf.md` bagian A). Perbandingan piksel desktop: `docs/paket-e/harness-l16c/pixdiff.py`.
Berkas biner baru di repo: hanya tiga JPEG gabungan di `bukti-l16b/` (115, 139, dan 193 KB; sisanya teks); PDF dan berkas unggah uji dibuat oleh generator (tidak dikomit).
