# L-16b: PDF, materi teks, dan tugas nyaman di HP

Bagian 4 dari "Instruksi Developer L-16: LMS nyaman di HP (Android dan iOS)". Dasar: `15fe595` (ujung L-16c, yang memuat `main` f24b4c5 dengan L-15 dan L-16a). Cabang: `claude/l16b-pdf-materi-tugas`.
**Tanpa migrasi.** Satu-satunya perubahan logika: aturan validasi unggah tugas harian (U1, disetujui pemilik 25 Des 2026). Desktop (>= 1024 px) tidak berubah.
Bukti sebelum dan sesudah (gambar, angka, keluaran harness) diukur ulang pada kode akhir: **bagian 12**. Panduan uji perangkat nyata (iPhone Safari, Android Chrome) untuk pemilik: **12.5**.

> **Catatan sesudah terbit (Rapi-rapi, butir K5 = usul S32).** Pernyataan di dokumen ini bahwa `MAX_PIXELS` tidak diturunkan (usul S32, risiko V-R5, bagian 4
> dan 12) sudah TIDAK berlaku: pemilik menyetujui penurunan khusus layar sentuh. `resources/js/pdf-viewer.js` kini memakai 9 juta piksel bila `(pointer: coarse)`
> cocok (dibaca ulang saat tipe penunjuk berubah) dan tetap 16 juta di desktop. Angka terukur di Chromium (PDF 30 halaman, zoom 100/200/300%): HP 390x844 DPR 3
> 1,78 / 7,12 / 9,00 juta piksel (dulu 15,99 pada 300%); HP 360x640 DPR 2 tidak berubah (6,02 pada 300%); tablet 768x1024 DPR 2 3,20 / 9,00 / 9,00; desktop
> 1440 DPR 1 tetap 1,34 / 5,36 / 12,05 dan DPR 2 tetap 15,99. Kompromi yang diterima: pada layar sentuh LEBAR (CSS >= sekitar 1300 px) di zoom 300% atau tablet
> besar di zoom 200-300%, rasio piksel kanvas terhadap piksel CSS turun di bawah 1,0 (tablet 768 DPR 2 di 300%: 1,12; tablet 1024x1366 DPR 2: 1,47; layar 1440
> DPR 1 dengan penunjuk sentuh utama di 300%: 0,86, kanvas diperbesar peramban sehingga sedikit lebih buram dari sebelumnya); kembali ke zoom 100% memulihkan
> ketajaman (penjepit tidak lengket). Usul (bukan bagian butir, tidak dikerjakan): jepit ke `max(9 juta, ukuran CSS)` agar rasio tidak pernah < 1.
> Validator sertifikat (`certificate-validate.js`) punya `MAX_PIXELS` sendiri dan tidak disentuh.

## 1. Ringkasan

| Butir | Yang berubah | Kode |
|---|---|---|
| 4.1 Viewer PDF | Di HP tinggi mengikuti dokumen (tanpa `h-[85vh]`, tanpa gulir bertingkat); bar kontrol `sticky` tepat di atas bar navigasi pelajaran sehingga selalu terlihat dan terjangkau; geser kiri/kanan mengganti halaman; cubit dan ketuk dua kali; Hand Tool disembunyikan pada `pointer: coarse`; kembali ke atas dokumen setelah pindah halaman; tombol "Layar penuh" (lapisan `fixed`, bukan Fullscreen API) yang ditutup tombol kembali Android | `resources/js/pdf-viewer.js`, `show.blade.php` (blok dokumen), `app.css` |
| 4.2 Materi teks | Tabel dibungkus `div.tabel-gulir` SAAT TAMPIL (di server, tanpa mengubah isi database maupun `RichText`); tautan panjang dipatahkan; `pre`, gambar, iframe `max-width: 100%`; `prose` 16 px di HP, `prose-lg` 18 px dari `lg` | `show.blade.php` (blok teks), `app.css` |
| 4.3 Tugas | Tugas harian menerima foto JPG/PNG dan batas 10 MB untuk semua jenis berkas; komponen unggah baru: pemeriksaan ukuran/jenis di browser, nama dan ukuran berkas, pratinjau foto, bilah kemajuan nyata dari `livewire-upload-progress`, tombol Batalkan; dipakai di tugas harian (dua form) dan Tugas Akhir; target sentuh 44 px | `Show.php` (satu aturan validasi), `components/unggah-berkas.blade.php` (baru), `show.blade.php`, `submission-form.blade.php`, `lang/id/validation.php` (satu baris) |

Dikerjakan dalam dua bagian pada cabang yang sama: bagian A (4.1, viewer PDF) dan bagian B (4.2 dan 4.3). Dokumen ini mencakup keduanya. Harness: `docs/paket-e/harness-l16b/` (`README-pdf.md` untuk A, `README.md` untuk B); alat bukti: `bukti.cjs`, `rakit-bukti.py`, `ringkas-audit.py`.
Sesudah itu ada tinjauan tiga lensa (viewer PDF dan desktop, tugas dan keamanan unggahan, materi teks dan fitur) dan audit mutasi: 28 temuan dan 9 mutan yang selamat. Yang terbukti sudah diperbaiki dengan tes dan harness; sisanya dicatat sebagai usul (S28 dan seterusnya). Rinciannya di **bagian 13**; angka di bagian 2 sampai 5 dan 9 sampai 11 sudah diperbarui.

## 2. Hasil terukur (Chromium, emulasi sentuh; angka SEBELUM -> SESUDAH)

### 2.1 Viewer PDF (bagian A; harness `e2e-pdf.cjs`)

| Ukuran | Viewer (tinggi px) | Bar kontrol (y atas..bawah) | Tombol bar terjangkau (`elementFromPoint`) |
|---|---|---|---|
| 320x568 | 483 (85vh) -> 500 (mengikuti dokumen) | 501..550, tertutup bar pelajaran -> 450..503, tepat di atas bar pelajaran 503..568 | **0 dari 5 -> 5 dari 5** |
| 360x640 | 544 -> 557 | 562..611, tertutup -> 522..575 | **0 dari 5 -> 5 dari 5** |
| 390x844 | 717 -> 599 | 735..784 -> 613..666 | 5 dari 5 sebelum dan sesudah |
| 640x360 (miring) | 306, dengan gulir bertingkat 244/843 -> 953 tanpa gulir bertingkat | 308..373 (melewati layar 360) -> 307..360 menempel di dasar | 5 dari 5 sesudah |
| 1440x900 | 765 | 820..885 `absolute` | tidak berubah |

Kanvas A4 di layar 360 px: 294x415 -> 344x486 (+17%). Target sentuh < 44 px pada halaman PDF: 5 -> 0. Tombol tanpa nama aksesibel: 2 -> 0. Lighthouse seluler (diukur ulang pada bukti, median 5 putaran, bagian 12.2 G): aksesibilitas pdf30 92 -> 100; kinerja pdf30 87 -> 86 (dalam derau; angka tahap awal 82 -> 86 dan pdf1 78 -> 86 diukur pada kondisi lain dan digantikan); CLS 0,017 -> 0,001; LCP 3.113 -> 3.259 ms.
PDF 30 halaman terbaca hanya dengan geser (29 geser kiri sampai halaman 30, median 218 ms per geser) dan kembali dengan 29 geser kanan.
**Tablet potret 768x1024 (sentuh, di bawah lg):** tombol bar Previous 121x40, Next 91x40, zoom 36x36 -> semua lima tombol **44x44 px atau lebih** (suite `tablet`; di bawah 640 px tombol zoom tetap 36 px lebar supaya lima kontrol muat di 320 px). Desktop (1024 px ke atas) tidak berubah.
**Tutup Layar penuh beruntun** (klik dua kali pada X, tiga Escape sinkron, tiga klik X sinkron): sebelumnya mundur DUA entri riwayat dan KELUAR dari kelas (mendarat di halaman sebelumnya; terukur); kini lapisan tertutup dan halaman tetap di kelas.
**Jangkar zoom** (titik dokumen di bawah jari): ketuk dua kali di (288, 301) pada 360x640 menggeser titik itu 280x224 px bila jangkar tidak diterapkan; dengan jangkar selisihnya <= 6 px (cubit juga).

### 2.2 Materi teks (bagian B; harness `e2e.cjs` suite `teks`)

| Hal | Sebelum | Sesudah |
|---|---|---|
| Lebar isi pembungkus luar (`scrollWidth`/`clientWidth`) pada materi bertabel dan tautan panjang, 320x568 | 1.410 / 288 (seluruh materi bergeser ke samping; diukur ulang di 12.2 B) | **288 / 288** |
| idem 360x640 | 1.410 / 328 | **328 / 328** |
| `scrollWidth` dokumen di 320, 360, 390, 640 | sama dengan lebar layar (L-16a memindahkan gulir ke pembungkus luar) | sama dengan lebar layar, dan pembungkus luar tidak menggulir |
| Tabel 12 kolom | menggulirkan SELURUH materi | menggulir sendiri di dalam `div.tabel-gulir` (887 px di wadah 272-342 px); dapat difokus papan ketik |
| Tautan panjang (1.072 px) | `overflow-wrap: normal` | `anywhere`, tidak melebihi kolom |
| Blok kode lebar (2.642 px; 2.586 px sesudah huruf 16 px) | menggulir sendiri, tidak dapat difokus | menggulir sendiri, dapat difokus (`tabindex=0`, `role=region`) |
| Ukuran huruf `prose` di HP | 18 px / 32 px | **16 px / 28 px** |
| Desktop 1440/1280/1024 | prose-lg 18 px / 32 px | **18 px / 32 px, 0 piksel beda** (lihat 2.4) |
| Desktop: tabel di samping h2 / h3 / h4 / hr (jarak judul ke tabel) | 32 / 16 / 8 / 56 px; tabel pertama margin atas 0, terakhir margin bawah 0 | pembungkus yang pertama sempat membuat **32 / 32 / 32 / 56 px** dan margin 32 px di tabel pertama dan terakhir (tabel sesudah h3 turun 16 px, sesudah h4 24 px, artikel +40 px: temuan peninjau, lolos dari uji piksel karena fixture hanya menaruh tabel sesudah paragraf); kini kembali **32 / 16 / 8 / 56 px** dan 0 / 0 (suite `struktur`, adegan `teks_struktur`) |
| Tabel 8 kolom di dalam blockquote atau butir daftar, 320 dan 360 px | n/a | pembungkus yang pertama membuat sel mewarisi `overflow-wrap: anywhere` dari leluhurnya: sel 21 px terpecah per huruf dan tabel menyusut ke 220 px (tidak dapat digulir); kini sel `normal`, tabel lebih lebar daripada wadah dan menggulir di dalamnya |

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
| Berkas B dipilih saat unggahan A masih berjalan (400 KB/s, PDF 4 MB lalu foto 6 MB sesudah 2 detik) | kartu B "siap dikirim", Kirim aktif, **tersimpan A** (unggahan B tidak pernah selesai) | ditolak dengan pesan "masih berjalan ... Batalkan", kartu tetap A, satu permintaan unggah, **tersimpan A** |
| Putus koneksi di tengah unggahan (`route.abort`) | macet pada "mengunggah N%" tanpa pesan (XHR Livewire tidak punya pendengar error/abort) | 3 detik pertama tanpa alarm; sesudah 25 detik tanpa kemajuan tampil "Unggahan tampak macet ... tekan Batalkan"; Batalkan membersihkan kartu |
| Berkas bernama .jpg tetapi isinya bukan gambar (lolos browser, ditolak server) | kartu hijau "siap dikirim" dengan ikon gambar rusak di samping galat merah | kartu "ditolak, pilih berkas lain", pratinjau yang tidak dapat didekode dibuang |
| Nama berkas 174 karakter, atau 100 huruf beraksen (204 byte) | unggahan sementara gagal diam-diam (nama sekitar 160 byte ke atas), kartu "siap dikirim", Kirim HTTP 500 | ditolak di browser ("terlalu panjang", dihitung byte), tanpa permintaan unggah; 144 karakter lolos dan terkirim |
| HEIC bernama .jpg bertipe `image/heic` | lolos browser, ditolak server | ditolak di browser dengan pesan HEIC |
| Berkas 0 byte (permintaan buatan tangan) | tersimpan sebagai .jpg ukuran 0 | ditolak server: "Berkas kosong (0 byte). Pilih berkas yang lain." |
| Input unggah | tanpa nama aksesibel; fokus papan ketik tak terlihat (opacity 0) | `aria-label="Pilih berkas tugas"`, cincin fokus pada zona; teks bantu gray-600 di HP, status hijau emerald-700 |
| "Simpan Perubahan" (unggah ulang) | tanpa tinggi minimum | min 48 px (di HP) |

### 2.4 Desktop sebelum vs sesudah (nol piksel; `pixdiff.py`, toleransi 0)

Diukur ulang pada kode akhir dengan server SEBELUM (dasar `15fe595`, port 8250) dan SESUDAH (port 8251) pada DB dan storage yang sama; suite `shots` kedua harness (`e2e.cjs` dan `e2e-pdf.cjs`) dan `pixdiff.py` (toleransi 0).
Hasil: **87 tangkapan** (3 ukuran x 29 berkas: 13 adegan x 2 varian, layar biasa dan layar sangat tinggi 3400 px, ditambah `pdf30`, `pdf30_p2`, `pdf1`); **58 identik, 0 piksel beda**: `teks` dan `teks_struktur` (tabel di samping h2/h3/h4/hr dan anak pertama/terakhir artikel) di ketiga ukuran, tugas menunggu, tugas dinilai, Tugas Akhir (awal, form, menunggu, dinilai), dan viewer PDF. **29 berbeda, semuanya disengaja**: `tugas` (kosong) dan `tugas_pending_form` (akordeon unggah ulang) karena teks bantu unggah baru ("Lebih dari satu halaman? ...") menggeser isi di bawahnya (di 1024x768 hanya varian layar sangat tinggi; di 1280x800 `tugas_pending_form.png` hanya 217 piksel di tepi bawah layar), serta keadaan "berkas dipilih" (`tugas_dipilih`, `tugas_foto_dipilih`, `akhir_dipilih`; lihat di bawah). Keluaran: `bukti-l16b/pixdiff-desktop.txt`.

**Pernyataan "desktop tidak berubah" TIDAK berlaku penuh pada keadaan "berkas dipilih" (sebelum kirim)**, dan itu sengaja (S12, temuan peninjau R4): di SESUDAH kartu berkas (nama, ukuran, pratinjau 64 px, tinggi sekitar 74 px) menggantikan ketiadaan apa-apa (tugas harian) atau kotak hijau nama berkas (Tugas Akhir). Akibatnya halaman lebih tinggi dan, pada layar 1440x900 dan 1280x800, Playwright menggulirkan tombol Kirim sekitar 25 px ke dalam tampilan sesudah memilih berkas (diukur oleh peninjau dengan alat tangkapan lain, tidak diulang di suite `shots`: `scrollTop` 25 versus 0), sehingga tangkapan sesudah mengirim (`tugas_terkirim`) beda di dua ukuran itu (23-39 persen); pada layar sangat tinggi (1500 px) `tugas_terkirim` sama 0 piksel. Tidak ada regresi tersembunyi, tetapi pemilik harus menerima kartu berkas di desktop (atau meminta kartu hanya di bawah `lg`: tambahkan `lg:hidden` pada kartu).
Pada pengukuran pertama (sebelum tindak lanjut) sempat ada satu selisih 142 piksel (selisih maksimum 7 dari 765) pada `tugas_pending.tinggi.png` 1024x768: derau antarlari, dua tangkapan SEBELUM dari kode yang sama berbeda di kotak yang sama; tidak muncul lagi pada pengukuran ulang ini.
Viewer PDF desktop: 9 dari 9 tangkapan (`pdf30`, `pdf30_p2`, `pdf1` pada tiga ukuran) identik 0 piksel; harness desktop 33 dari 33 (tinggi 85vh, Hand Tool ada, bar `absolute`).

### 2.5 Bobot

`app-*.css` 180.930 -> 190.793 B (gzip 26.523 -> 28.122); `pdf-viewer-*.js` 3.731 -> 10.151 B (gzip 1.542 -> 3.868). Chunk `pdf-*.js`, worker PDF.js, `certificate-validate`, `lesson-video`, `program-page`, `tracking` tidak berubah. **Tidak ada entri Vite baru** (`vite.config.js` 0 byte); komponen unggah memakai Alpine inline.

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
| D9 | Satu komponen Blade `x-unggah-berkas` (Alpine inline) di tiga tempat. Pemeriksaan di browser dalam fase TANGKAP (`@change.capture`) dengan `stopPropagation`, sebelum pendengar `change` milik Livewire: berkas yang ditolak tidak pernah dikirim. Ukuran di dekat batas (mis. 10 MB + 1 byte) ditampilkan dalam KB ("10.241 KB, melebihi batas 10 MB"), bukan "10,0 MB, melebihi batas 10 MB". Event dipasang dengan `x-on:livewire-upload-*` | Perilaku sama di tiga form, tampilan idle tidak berubah, tanpa entri Vite. Sintaks singkat `@livewire-upload-*` dikira Blade direktif `@livewire` dan galat "Too few arguments to closure" saat render (jebakan terukur; dijaga tes). Perilaku lanjutan dari tinjauan: D19 sampai D22 dan D24 |
| D10 | `Show::submitTask()`: `required`, `file`, `mimes:pdf,doc,docx,xls,xlsx,zip,rar,jpg,jpeg,png`, `max:10240`, dan satu aturan penutup berkas 0 byte, dengan pesan Indonesia (wajib, tidak valid, jenis, ukuran, kosong, catatan) | U1. `mimes` memeriksa JENIS ISI berkas **bila dikenali** (PHP/HTML/SVG/GIF/HEIC bernama `.jpg` ditolak); isi yang tidak dikenali (teks biasa, biner acak, kosong) jatuh ke EKSTENSI nama berkas, jadi `mimes` BUKAN pemindai konten (terukur: teks bernama `.jpg` dan 500 huruf `A` bernama `.pdf` diterima; klaim awal "menolak dari ISI" berlebihan dan sudah diluruskan; lihat S26). Penyimpanan (disk privat `local`, `lesson_submissions`), aturan "sudah dinilai tidak dapat diganti", penjaga mode preview, dan jalur unduh serta izinnya: 0 baris berubah |
| D11 | `config/livewire.php` TIDAK diubah | Aturan bawaan unggahan sementara `file\|max:12288` (12 MB) cukup untuk 10 MB; 10 MB lolos (terukur), 11 MB ditolak browser. Konsekuensi: server harus punya `upload_max_filesize >= 12M` dan `post_max_size >= 16M` (checklist rilis) |
| D12 | Teks bantu di dua form tugas harian: "PDF, Word, Excel, ZIP, RAR, atau foto JPG/PNG (maksimal 10 MB)" dan "Lebih dari satu halaman? Gabungkan menjadi PDF atau ZIP."; `accept` memuat `.jpg,.jpeg,.png,image/jpeg,image/png`; TANPA atribut `capture` | Instruksi 4.3. Token MIME membantu iOS/Android menawarkan kamera atau pustaka foto (unverified). Tanpa `capture` peserta memilih kamera ATAU galeri |
| D13 | Target sentuh di HP: Previous/Next/Layar penuh 44x44, zoom 36x44 di bawah `sm` dan 44x44 dari `sm` sampai di bawah `lg` (tablet potret); "Unduh Berkas" dan tautan berkas Tugas Akhir 44 px; "Simpan Perubahan" 48 px | T16. Zoom 36 px agar lima kontrol muat di 320 px (S4). Tablet potret 640-1023 px sempat tinggal 40/36 px (temuan peninjau); urutan CSS menjaga `max-sm` terbit sesudah `max-lg` (dijaga tes) |
| D14 | `lang/id/validation.php`: atribut `files.0` => `berkas` | Galat unggahan sementara Livewire (PHP menolak berkas lebih dulu) memakai atribut `files.0`; tanpa terjemahan peserta melihat "taskFile gagal diunggah." Dijaga tes |
| D15 | Overlay "Loading PDF..." `max-lg:pointer-events-none`, spinner `sticky`; tempat A4 dipesan sebelum PDF dimuat (`.pdf-menunggu`) | Overlay lama menelan sentuhan. Tanpa tempat yang dipesan CLS 0,38 dan kinerja 67 (Lighthouse); sesudahnya CLS 0,001 |
| D16 | Tutup Layar penuh: penanda `sedangMenutup` (closure) dipasang SEBELUM `history.back()` dan dilepas di `selesaiTutup()`; cadangan 1 detik menutup langsung bila popstate tidak tiba | `history.back()` asinkron: klik dua kali atau Escape beruntun pada jeda itu mundur dua entri dan keluar dari kelas (terukur). Satu-satunya `history.back()` di berkas (dijaga tes) |
| D17 | Tiga aturan CSS dari `lg` (`h2/h3/h4/hr + .tabel-gulir > table`, `> .tabel-gulir:first-child > table`, `:last-child`) mengembalikan margin tabel yang dulu diatur selektor struktur typography | Pembungkus `display: contents` menyisip di antara tabel dan saudaranya, jadi `h3 + *`, `> :first-child`, `> :last-child` tidak lagi mengenai `<table>` (diukur; harness `struktur`). HP tidak tersentuh (aturan hanya di media `min-width: 1024px`) |
| D18 | `.materi-teks :is(td, th) { overflow-wrap: normal }` di bawah lg | `overflow-wrap` DIWARISI: sel di dalam blockquote/li yang `anywhere` ikut terpecah per huruf dan tabel menyusut alih-alih menggulir (diukur: sel 21 px) |
| D19 | Komponen unggah menolak pilihan berkas baru selama `sedang` (pesan "masih berjalan ... Batalkan"); `input.value` dikosongkan dan `stopPropagation` supaya Livewire tidak menerimanya | Livewire mengantre unggahan per properti dan menandai berkas BARU "selesai" begitu unggahan LAMA selesai (kartu B hijau, tersimpan A). Alternatif (membatalkan lalu mengganti) gagal: `livewire-upload-cancel` mengosongkan `input.value` sehingga unggahan B tidak pernah mulai |
| D20 | Pengawas macet: tanpa event kemajuan selama 25 detik saat `sedang`, tampil pesan (role=alert); disetel ulang oleh tiap `livewire-upload-progress`, dibersihkan saat selesai, galat, batal, dan bongkar | XHR unggah Livewire 3.7.3 hanya mendengar `progress` dan `load` (tidak ada `error`/`abort`/`timeout`). Status Livewire tidak diubah; peserta memutuskan (Batalkan) |
| D21 | Putusan server: `$wire.$hook('commit', ...)` membaca `memo.errors` pada snapshot SESUDAH permintaan kirim (bukan panggilan berawalan `_` atau `$`); galat untuk properti ini menandai kartu "ditolak"; memilih berkas baru menurunkan penanda | Berkas yang lolos browser lalu ditolak server (isi dikenali sebagai jenis lain) tidak boleh tetap hijau. Tanpa mengubah PHP: `SubmissionForm` tidak diubah; pratinjau yang tidak dapat didekode juga dibuang (`x-on:error` pada `<img>`) |
| D22 | Nama berkas > 150 BYTE ditolak di browser (`new Blob([nama]).size`) | Livewire menyisipkan base64 nama asli ke nama berkas sementara (30 + `-meta` + base64 + ekstensi); di atas 255 byte penyimpanan gagal, unggahan mengembalikan `{"paths":[""]}` berstatus 200 dan Kirim menghasilkan HTTP 500 (terukur: 144 karakter lolos, 164 gagal) |
| D23 | Aturan penutup `Closure` pada `taskFile`: berkas 0 byte ditolak ("Berkas kosong (0 byte). Pilih berkas yang lain."); berkas 1 byte tidak terkena | `required` dan `file` meloloskan 0 byte. `min:1` DITOLAK sebagai pilihan: satuannya KB, jadi menolak ZIP/PDF kecil di bawah 1 KB yang sah |
| D24 | Input unggah `aria-label="Pilih berkas tugas"`; zona `focus-within:ring-2`; teks bantu `max-lg:text-gray-600 max-lg:dark:text-gray-400`; status hijau `text-emerald-700` | Input `opacity-0` tanpa label tidak terbaca pembaca layar dan fokusnya tak terlihat; gray-400 (sekitar 2,5:1) dan emerald-600 (sekitar 3,8:1) di bawah 4,5:1. Desktop tidak berubah (hanya `max-lg:`; cincin hanya saat fokus) |
| D25 | Pesan gagal unggah klien: "... Bila berkas di bawah 10 MB tetap gagal berulang kali, hubungi admin (batas unggah server mungkin lebih kecil)."; pesan server jenis: "... atau foto JPG/PNG (foto HEIC dari iPhone: ubah ke JPG dulu)." | Nasihat "perkecil dulu" menyesatkan untuk berkas 6 MB yang ditolak `post_max_size` kecil; kalimat HEIC sebagai pernyataan umum membingungkan untuk PPTX/GIF/SVG |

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
| S22 | `lang/id/validation.php` atribut `files.0` | Ya (satu baris). **Berlaku untuk SEMUA komponen Livewire yang memakai unggahan sementara** (foto profil, gambar kursus, dokumen/video admin, Tugas Akhir), bukan hanya tugas harian; dampaknya perbaikan teks ("berkas gagal diunggah." menggantikan "files.0 gagal diunggah."); catat di PR | Hapus baris |
| S23 | Pergeseran tata letak saat memuat PDF di desktop (CLS 0,129 di 1440x900) sudah ada di kode dasar | Tidak diubah (desktop dikunci) | Pesan ukuran kanvas juga di desktop |
| S24 | Nama berkas TANPA ekstensi tetapi bertipe MIME JPEG/PNG/PDF diterima oleh pemeriksaan browser (berkas dari penyimpanan awan di Android kerap tanpa ekstensi). Server tetap memeriksa ISI | Ya | Hapus `ekstensiBerkas()` dan pakai ekstensi dari nama |
| S25 | `.materi-teks :is(...)` memerlukan `:is()` (iOS 14+, Chrome 88+). Di peramban lebih tua aturan tautan panjang dan `max-width` diabaikan; pembungkus luar L-16a tetap menjadi pengaman | Diterima | Tulis daftar selektor satu per satu (+ ukuran CSS) |
| S26 | `mimes` BUKAN pemindai konten: (a) JPEG sah yang disisipi kode PHP di ujung berkas diterima; (b) isi yang tidak dikenali (teks biasa, biner acak, kosong, kode PHP yang didahului teks) jatuh ke pemeriksaan EKSTENSI, jadi diterima sebagai `.jpg`/`.png`/`.pdf` (terukur oleh peninjau lewat unggahan nyata; dikunci tes `test_isi_yang_tidak_dikenali_mengikuti_ekstensi_...`). Aman: disimpan di disk privat dengan nama acak, disajikan hanya sebagai unduhan `attachment`, tidak pernah dieksekusi, tidak dapat diambil lewat URL publik; sama dengan Tugas Akhir dan dengan `.pdf`/`.zip` lama | Diterima | Aturan khusus `exif_imagetype()`/`getimagesize()` pada `$file->path()` untuk jpg/png (tanpa GD/Imagick), atau pindai/ubah ukuran gambar (butuh GD/Imagick); komentar dan dokumen sudah diluruskan |
| S27 | Panel instruktur hanya menyediakan unduhan foto (tanpa pratinjau di tempat) | Tidak diubah (L-16d) | Tambah pratinjau di `lesson-submission-manager` |
| S28 | Unggahan sementara Livewire berlaku `max_upload_time` = 5 menit (`config/livewire.php`): foto 10 MB gagal 401 di AKHIR (bilah sudah 97-100%) pada koneksi di bawah sekitar 35 KB/s, dan mencoba ulang tidak membantu (terukur dengan masa berlaku 1 menit: PDF 4 MB pada 40 KB/s gagal pada 97%). Batas 10 MB menggandakan paparan dibanding 5 MB lama | `config/livewire.php` TIDAK diubah (aturan hasil: config 0 byte kecuali terbukti perlu); dicatat di checklist rilis | `'max_upload_time' => 15` (satu baris; hanya memperpanjang masa berlaku tanda tangan) plus tes yang menjaga nilainya |
| S29 | Kirim ulang tugas harian sebelum dinilai meninggalkan berkas lama yatim di disk privat (`updateOrCreate` mengganti `file_path` tanpa menghapus yang lama; Tugas Akhir menghapusnya). Dengan batas 10 MB dan throttle 20 unggahan per menit, peserta terdaftar dapat menambah sekitar 200 MB per menit yang tidak pernah dibersihkan | Tidak diubah (perilaku lama di luar aturan validasi; di luar lingkup) | Hapus berkas lama setelah `updateOrCreate` seperti `SubmissionForm`, plus tes |
| S30 | Judul pelajaran 189 karakter tanpa spasi (`p.text-base.font-bold` di `div.lg:hidden`, kode L-16a) melebarkan halaman sampai 1917 px di 320 px | Tidak diubah (bukan materi teks; di luar lingkup L-16b) | `break-words` atau `overflow-wrap: anywhere` + `min-w-0` pada judul dan nama modul HP (L-16a/L-16d atau PR kecil) |
| S31 | `LocaleIndonesiaTest::pagination navigation is indonesian` gagal bila dijalankan sesudah tes yang berhenti sebelum render komponen berpaginasi dalam satu proses (status statis Paginator bocor): terukur di dasar `15fe595` DAN di cabang ini (`tests/Feature/Kewenangan` lalu `LocaleIndonesiaTest`). Suite penuh (urutan bawaan) tidak terpengaruh | Tes baru L-16b memulihkan Paginator di `tearDown`; tes lama tidak diubah | Pulihkan `Paginator::$defaultView` di `TestCase::tearDown` (PR tersendiri) |
| S32 | `MAX_PIXELS` tetap 16 MP, tetapi viewer kini selebar layar: puncak memori kanvas HP naik (390x844 dpr 3 zoom 300% = 15,99 MP, sekitar 64 MB RGBA; 768x1024 sejak zoom 200%); sebelumnya 12 MP. Batas tidak dilepas | Tidak diubah (instruksi menjaga `MAX_PIXELS`) | Turunkan batas efektif pada `pointer: coarse` (mis. 12 MP) atau batasi 300% pada dpr 3; perlu persetujuan; uji di HP RAM 2-3 GB |
| S33 | Saat unggahan sementara ditolak server (413/422/429) tampil dua baris: pesan klien "Berkas gagal diunggah ..." DAN galat milik form ("berkas tugas gagal diunggah."); 21 unggahan dalam semenit (throttle 20/menit) memberi pesan yang sama | Pesan klien diperbaiki (D25); baris kedua berasal dari `@error` milik form dan tidak diubah | Sembunyikan baris kedua saat pesan klien tampil |
| S34 | Tugas Akhir: pemeriksaan klien kini lebih ketat daripada server pada tepi (berkas JPEG sah bernama `tanpa-ekstensi` bertipe kosong ditolak klien; PDF bernama `.txt` ditolak) padahal sebelum L-16b server menerima menurut isi. Server dan aturan Tugas Akhir tidak berubah. Efek samping S24: `file_name` tersimpan tanpa ekstensi bila nama aslinya begitu | Diterima (pergeseran S12 yang disengaja) | Serahkan ke server bila nama tanpa ekstensi dan tipe kosong; atau tambahkan ekstensi dari MIME pada `file_name` |
| S35 | Pembungkus luar L-16a (`tabindex=0`, `role=region`, label "dapat digulir ke samping") kini tidak pernah menggulir (materi lebar ditangani pembungkus tabel), dan tiap tabel atau `pre` yang tidak melebihi wadah tetap diberi label yang sama: perhentian Tab dan label yang menyesatkan | Tidak diubah (menyentuh pembungkus L-16a dan semantik wilayah gulir) | Pasang atribut hanya bila `scrollWidth > clientWidth` (ResizeObserver) atau lepas dari pembungkus luar |
| S36 | CI hanya menjalankan PHPUnit (dan `npm run build` sebagai peringatan): perilaku JS (viewer PDF, komponen unggah) hanya dijaga harness Chromium di `docs/paket-e/harness-l16b/` yang dijalankan tangan; PHPUnit mengunci teks sumber | Dicatat; harness diperluas (suite `struktur`, `tablet`, skenario unggah) | Job Playwright ringan di CI untuk `e2e-pdf.cjs` dan `e2e.cjs`, atau tes unit JS dengan jsdom untuk fungsi murni (`selesaiSatuJari`, `kembaliKeAtas`, `periksa`) |
| S37 | Tabel lebar tanpa petunjuk visual bahwa dapat digulir ke samping (di 320 px tepat 4 dari 12 kolom tampak, tepi sejajar tepi wadah; bilah gulir overlay tersembunyi) | Tidak diubah (keputusan desain) | Bayangan tepi kanan pada `.tabel-gulir` di bawah lg (`background-attachment: local/scroll`) atau teks "geser untuk melihat kolom lain" |

## 5. Tes

**Baru (95 tes, 956 asersi, semua berkas baru; MariaDB dan MySQL 8):**

| Berkas | Tes | Menjaga |
|---|---|---|
| `Kelas/ViewerPdfHpStrukturTest` (bagian A) | 21 | Tanpa `h-[85vh]` polos, leluhur bar tanpa overflow, `wire:ignore`, satu `pdfViewer(`, bar sticky, Hand Tool, Layar penuh, `MAX_PIXELS` (nilai DAN syarat yang mengaktifkannya), `ZOOM_STEPS`, pembatalan render, objek PDF.js di closure, Pointer Events, `GESER_MIN`, jangkar zoom (ketuk dua kali dan cubit), gulir halaman sesudah pindah halaman, popstate dan `selesaiTutup` (turunkan `layarPenuh`), riwayat bertoken, **tutup beruntun hanya satu `history.back()` (penanda, urutan, cadangan)**, tombol bar 44 px (Previous/Next `max-lg`, zoom `max-lg` dan `max-sm:min-w-[36px]`), tanpa Fullscreen API |
| `Kelas/MateriTeksHpTest` | 12 | Tiap tabel (juga bersarang) terbungkus; contoh kode "<table>" tidak dibungkus; `pre` dapat difokus; tanpa tabel keluaran identik dengan `RichText::clean()`; isi database dan `RichText` tidak berubah; `prose lg:prose-lg`; pembungkus luar L-16a utuh; aturan CSS sumber (**tiga aturan margin tabel desktop, sel `normal`**) |
| `Kelas/UnggahTugasHarianTest` | 40 | JPG/PNG/PDF/Word/Excel/ZIP diterima dan tersimpan di disk privat `lesson_submissions`; 10240 KB lolos dan 10241 KB ditolak (pesan persis); PPTX/PPT/SVG/GIF/HTML/PHP/HEIC/EXE ditolak; 6 berkas menyamar ditolak dari ISI yang dikenali; **berkas 0 byte ditolak (1 byte tidak)**; **isi tak dikenali mengikuti ekstensi dan tetap privat (perilaku nyata dicatat)**; dua berkas ditolak; tugas dinilai terkunci; staf pratinjau ditolak; instruktur pemilik mengunduh foto dengan nama aslinya, instruktur lain 403, admin boleh; peserta lain tidak; **peserta yang akses kelasnya habis tidak dapat mengunduh lewat pelajaran tugas pratinjau**; tidak dapat diambil lewat URL publik; `config/livewire.php` tidak berubah; pesan galat tahap sementara |
| `Kelas/UnggahTugasHpStrukturTest` | 17 | `accept` di dua tempat, tanpa `capture`, teks bantu persis (kelas kontras HP), komponen (fase tangkap, `stopPropagation`, HEIC dari nama DAN tipe, `progressbar`, `createObjectURL`/`revokeObjectURL`, `$cancelUpload`), **penjaga unggahan berjalan, pengawas macet, putusan server, batas nama berkas, batas bawaan 10 MB (dengan koma penutup), tinggi zona, `aria-label` dan cincin fokus**, Tugas Akhir memakai komponen tanpa mengubah aturan dan teksnya; isi `x-data` komponen tidak memuat tanda kutip ganda mentah (satu tanda kutip memutus atribut dan Alpine mengevaluasi ekspresi terpotong; PHPUnit tidak menjalankan JS, hanya harness Chromium yang menangkapnya) |
| `Kelas/CssBuildL16bTest` | 5 | Kelas komponen unggah, form Tugas Akhir, dan aturan `.tabel-gulir`/`.materi-teks` (**termasuk margin desktop dan sel `normal`**) ada di CSS yang dikomit; urutan CSS `max-sm:min-w-[36px]` sesudah `max-lg:min-w-[44px]`; blok HP miring L-16b tidak menjadi blok landscape terakhir |

**Tes lama yang berubah: TIDAK ADA** (`git diff --name-status 15fe595...HEAD -- tests` hanya `A`). Tes lama yang berisiko dan lulus tanpa diubah: `KerangkaKelasHpTest` (mengambil blok `@media` landscape TERAKHIR: blok HP miring L-16b memakai penulisan kueri yang berbeda), `PenyintasMutasiKelasHpTest` M35 (kelas ada di CSS yang dikomit), `MarkCompleteButtonTest` (`pdfViewer(` <=> entri Vite), `ValidasiSertifikatBundelTest` (`MAX_PIXELS`, pendaftaran dua jalur), `ProgramPreviewScriptTest`/`FmsViewAssetsTest` (himpunan aset = manifest), `BladeViewsCompileTest`, `PenguatanMutasiKelasTest` (staf pratinjau), `SubmissionUploadSecurityTest`, `ReviewAuthorizationFindingsTest`, `LocaleIndonesiaTest`. Teks "Mark Complete" dan "Watch to Complete" tidak disentuh.

**Uji mutasi (tiga putaran).** (1) Bagian B awal (`bukti-l16b/mutasi-b.txt`): 32 dari 32 mutan mati oleh PHPUnit; enam mutan perilaku browser juga dijalankan terhadap harness: 5 mati, B17 (tanpa `stopPropagation`) setara perilaku. Bagian A: 33 dari 33 mati. (2) Audit mutasi independen pada komit `c003129`: 47 mutan; 36 mati oleh PHPUnit, 6 HANYA oleh harness (V11, V13, V15, V16, G09, G11b), 1 oleh tes lama (G14), **3 non-setara hidup di semua lapisan (V23 jangkar zoom, X1 HEIC lewat tipe MIME, X2 unduh tanpa `isEnrolled`)**, 1 setara (G11). (3) Tindak lanjut ini (`bukti-l16b/mutasi-tindaklanjut.txt`): 36 mutan (setiap perbaikan dan setiap mutan yang selamat) dijalankan terhadap lima berkas tes L-16b di salinan: **36 dari 36 mati** oleh PHPUnit (dasar 95 lulus); 15 mutan PERILAKU dijalankan terhadap harness Chromium pada salinan yang dilayani sendiri: **15 dari 15 mati** (H15, `aria-label` input, sempat hidup karena mutasi hanya menghapus satu dari dua kemunculan; diulang dengan keduanya dan mati).

**Batas tes yang jujur (S36):** PHPUnit mengunci TEKS SUMBER (struktur), bukan perilaku JS. Mutan viewer yang menyentuh gestur, riwayat, jangkar, dan `MAX_PIXELS` mati di PHPUnit karena string-nya, tetapi perilakunya hanya dibuktikan harness Chromium (yang tidak berjalan di CI). Setara perilaku di Chromium: V06 (`!meluap &&`: `touch-action: pan-x pan-y` sudah membuat peramban membatalkan pointer sebelum `selesaiSatuJari`, jadi hasilnya sama; dijaga tes sumber), V17/X4 (`wire:ignore` ganda saling menutupi; keduanya dijaga tes), V18 (pembatalan render hanya mengubah latensi), V20 dan X3 dan G08 (dulu buta di harness, kini ada pemeriksaan: klik kanan, kanvas tidak direset sesudah `$refresh`, `revokeObjectURL`).

**Harness Chromium pada build akhir** (dijalankan ulang pada HEAD untuk bukti; kode produksi sama dengan `7151021`): bagian B `e2e.cjs` **227/227** (teks 88, struktur 23, tugas 79, akhir 16, instruktur 6, desktop 15; 303 dtk); bagian A `e2e-pdf.cjs` **289/289** (pdf 227, layar-penuh 25, tablet 4, desktop 33); regresi harness L-16a **702/702** (kerangka 333, bar 178, menu 51, miring 127, desktop 13; DB segar). Keluaran: `bukti-l16b/e2e-keluaran.txt` (bagian B), `e2e-keluaran-pdf.txt` (bagian A), `regresi-l16a.txt`. Audit HP lima ukuran dan tangkapan sebelum/sesudah: bagian 12.

**Temuan tes (tidak ada bug aplikasi):** Livewire memasang tampilan paginasinya sebagai status STATIS saat komponen berpaginasi dirender dan memulihkannya sesudah render; aksi yang mengembalikan unduhan (`LessonSubmissionManager::downloadFile`) berhenti sebelum render sehingga tampilan itu tersisa. Terukur: bila tes unduhan berjalan sebelum `LocaleIndonesiaTest` dalam satu proses, tes "Navigasi Halaman" gagal. `UnggahTugasHarianTest` memulihkannya di `tearDown`. Kegagalan yang sama muncul di dasar `15fe595` bila `tests/Feature/Kewenangan` dijalankan lebih dulu (S31).

**Suite penuh** (`php artisan test` tanpa saringan, DB dan storage milik sendiri, `env -i`, pada komit `7151021`): **MariaDB 10.11: 6.816 lulus, 0 gagal (69.450 asersi); MySQL 8.0.46: 6.816 lulus, 0 gagal (69.450 asersi)**, dijalankan bersamaan pada DB dan storage terpisah (asersi 69.443 bila dijumlahkan dari baseline 68.487 + 956; selisih 7 tidak dilacak, cocok persis di kedua DB). Baseline terukur dasar `15fe595` = 6.721 lulus (68.487 asersi); + 95 tes (956 asersi) = 6.816. Rincian: `bukti-l16b/suite.txt`.

**Suite penuh diulang pada HEAD `d5ec82d`** (untuk bukti; kode produksi sama dengan `7151021`; `php artisan test` tanpa saringan, `env -i`, DB dan storage milik sendiri; dijalankan bersamaan dengan harness Chromium sehingga lebih lambat): **MariaDB 10.11: 6.816 lulus, 0 gagal (69.450 asersi; 1.279 dtk); MySQL 8.0.46: 6.816 lulus, 0 gagal (69.450 asersi; 1.608 dtk)**. Sama persis dengan lari pertama pada `7151021`. Rincian: `bukti-l16b/suite.txt`.

## 6. Berkas

Diubah: `app/Livewire/Classroom/Show.php` (satu aturan validasi dan pesan), `lang/id/validation.php` (+1 atribut), `resources/js/pdf-viewer.js`, `resources/css/app.css`, `resources/views/livewire/classroom/show.blade.php` (hanya blok dokumen, teks, dan dua form tugas; bar pelajaran, menu, tes, kuis tidak disentuh), `resources/views/livewire/classroom/submission-form.blade.php`, `resources/views/components/unggah-berkas.blade.php` (baru), `public/build/*`, tes baru, harness dan bukti. Alat bukti baru (tanpa kode produksi): `harness-l16b/bukti.cjs`, `rakit-bukti.py`, `ringkas-audit.py`.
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
- [ ] **Unggahan lambat (S28):** URL unggahan sementara Livewire berlaku `max_upload_time` = 5 menit (`config/livewire.php`, TIDAK diubah di PR ini). Foto 10 MB tidak akan pernah selesai pada koneksi di bawah sekitar 35 KB/s (280 kbps); pada 5 MB batasnya sekitar 17 KB/s (terukur: unggahan 4 MB pada 40 KB/s dengan masa berlaku 1 menit gagal 401 pada 97%). Bila ada keluhan, naikkan ke 15 (satu baris, aman: hanya memperpanjang masa berlaku tanda tangan).
- [ ] Rilis di luar jam ramai: peserta yang sedang mengerjakan tes masih memuat HTML dan aset lama.
- [ ] Bila `main` bergerak sebelum penggabungan: gabungkan `main` lalu BANGUN ULANG (`storage/framework/views/*.php` dikosongkan dulu, `npm run build`); jangan menyelesaikan konflik berkas `public/build` dengan tangan.
- [ ] Aset lama di `public/build/assets` (`app-C6hsQljM.css`, `pdf-viewer-ZVmU8nHj.js`) **jangan dihapus pada rilis yang sama**; hapus pada rilis berikutnya. (Aset antara yang pernah dikomit di cabang ini, `app-CKU0lWZ8.css` dan `pdf-viewer-BtcmUORB.js`, tidak pernah dirilis dan sudah digantikan.)
- [ ] Uji di iPhone nyata (Safari, iOS 16.4 ke atas): foto dari kamera DAN galeri (HEIC: apakah Safari mengirim JPG?), foto 10 MB, PDF 30 halaman (geser, cubit, ketuk dua kali, Layar penuh, tombol kembali), materi teks bertabel di 320 px. **Langkah rinci dan hasil yang diharapkan: bagian 12.5.**
- [ ] Uji di Android kelas menengah (Chrome): hal yang sama, serta tombol Kembali fisik saat Layar penuh terbuka (12.5).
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
- **Putus koneksi nyata di HP** dan pengawas macet 25 detik: hanya `route.abort` dan `Network.emulateNetworkConditions`; perilaku XHR pada jaringan seluler yang mati sebagian tidak teruji. Ambang 25 detik belum diuji di jaringan nyata.
- **`$wire.$hook('commit', ...)` dan bentuk `memo.errors`** (D21) diverifikasi hanya pada Livewire 3.7.3 (versi terpasang); pembaruan Livewire mayor dapat mengubahnya (dijaga harness, bukan PHPUnit).
- **Perilaku JS tidak dijalankan CI:** PHPUnit hanya mengunci teks sumber (struktur); gestur, riwayat, jangkar zoom, unggahan, pengawas macet, dan putusan server dijaga HARNESS Chromium yang dijalankan tangan (S36). Hijau PHPUnit saja BUKAN bukti perilaku JS.

## 10. Daftar fitur yang wajib tetap berfungsi (instruksi bagian 8)

Diperiksa di 390 px dan 1440 px. "Tidak disentuh" berarti berkas kodenya 0 byte terhadap `15fe595` (`git diff --stat`; yang berubah di `app/` hanya `Show.php`, dan di `show.blade.php` hanya blok dokumen, blok teks, dan dua form tugas: bar pelajaran, menu, video, tes, dan kuis berada di luar hunk) dan tes lama yang menjaganya lulus pada suite penuh (bagian 5). Yang disentuh L-16b diperiksa harness Chromium (12.3) dan, di desktop, perbandingan piksel (12.2). Hasil di bawah diukur ulang pada kode akhir untuk bukti ini.

| Fitur | 390 px | 1440 px |
|---|---|---|
| Video YouTube: putar, layar penuh, tombol selesai terkunci, pesan galat | Tidak disentuh (`lesson-video.js`, blok video, dan bar pelajaran 0 baris berubah); tes lama lulus. YouTube tidak terjangkau dari sandbox, jadi **tidak dijalankan di browser (unverified)** | Sama |
| Video unggahan (`<video controls>`) | Tidak disentuh; tes lama lulus | Sama |
| PDF: pindah halaman, zoom, tajam di layar 3x, Hand Tool di desktop | `e2e-pdf.cjs` pdf 390x844: 5 dari 5 tombol bar terjangkau; Next/Previous bekerja; Zoom In lalu Zoom Out 1,25 -> 1; bitmap/CSS = **3,00 pada DPR 3**; sesudah cubit 4,00 MP (<= `MAX_PIXELS`); kanvas tidak direset oleh pembaruan Livewire | Hand Tool **ada** dan menggeser dokumen dengan mouse (0,0 -> 100,100); Next -> halaman 2 dengan kontainer kembali ke atas; viewer 85vh; **0 piksel beda** (`pdf30`, `pdf30_p2`, `pdf1` pada 1440, 1280, 1024) |
| Materi teks, gambar, blok kode | `e2e.cjs` teks 390x844: tabel dibungkus (satu `div.tabel-gulir` per tabel), gambar 1600 px mengikuti kolom, blok kode menggulir sendiri dan dapat difokus, halaman tidak bergeser; isi database dan `RichText` tidak berubah | prose-lg 18 px/32 px; pembungkus tabel `display: contents`; **0 piksel beda** (`teks` dan `teks_struktur`) |
| Tugas harian dan Tugas Akhir: unduh soal, unggah, kirim ulang, status, umpan balik | `e2e.cjs` tugas 390x844 (64 pemeriksaan) dan akhir 390x844: unggah foto/PDF/ZIP, kirim ulang, status menunggu dan dinilai, "Unduh Berkas" 44 px; PowerPoint tetap diterima Tugas Akhir; PDF 4 MB terkirim | desktop 15 dari 15 dan akhir 1440x900; instruktur pemilik mengunduh foto (nama asli, isi utuh), instruktur lain 403, admin boleh; **0 piksel beda** pada tugas menunggu, tugas dinilai, dan Tugas Akhir (idle, form, menunggu, dinilai); beda yang disengaja hanya teks bantu unggah dan keadaan "berkas dipilih" (12.2) |
| Pre-Test, Post-Test, Kuis: mulai, acak soal, timer, simpan otomatis, jawaban tertunda saat luring, kirim, hasil, percobaan ulang, tinjau jawaban, Bank Soal per UK | Tidak disentuh (komponen tes dan kuis 0 byte); tes lama lulus; harness L-16a `kerangka`/`bar`/`menu`/`miring`/`desktop` **702/702** (333, 178, 51, 127, 13; `bukti-l16b/regresi-l16a.txt`) | Sama |
| Kunci urutan materi, pelajaran bonus, Mode Preview admin | Tidak ada logika yang diubah; peserta uji dikunci berurutan dan harness membuka pelajaran sesuai progres; staf pratinjau tetap ditolak mengunggah (`UnggahTugasHarianTest`, `PenguatanMutasiKelasTest`) | Sama |
| Syarat Kelulusan, modal selesai, sertifikat dan validasi QR | Tidak disentuh (`certificate-validate.js` 0 byte); tes lama lulus | Sama |
| Masa akses, Perpanjang Akses, Hubungi Admin | Tidak disentuh; tes lama lulus; peserta yang akses kelasnya habis tidak dapat mengunduh lewat pelajaran tugas (tes baru) | Sama |
| Notifikasi, Profil, Pusat Bantuan, Dashboard | Tidak disentuh | Tidak disentuh |
| Beli tamu, kode promo, Midtrans Snap, menunggu VA, bukti bayar, banner cookie, pelacakan (jumlah event tidak berubah) | Tidak disentuh; `tracking.js` 0 byte; satu-satunya permintaan jaringan baru adalah unggahan sementara Livewire yang sudah ada | Sama |
| Admin dan instruktur: menu sesuai peran dan aksi tabel | Tidak disentuh (harness `instruktur` 6 dari 6: unduh foto, 403 untuk instruktur kursus lain, admin boleh) | Sama |

## 11. Kriteria "Selesai bila" (instruksi 4.3)

Angka diukur ulang pada kode akhir (12.2); sebelum = server `15fe595` pada data yang sama.

| Kriteria | SEBELUM | SESUDAH | Sisa |
|---|---|---|---|
| Bar kontrol PDF terlihat tanpa menggulir | `scrollY = 0`: **tertutup** bar pelajaran di 320x568 (bar 501..550) dan 360x640 (562..611), 0 dari 5 tombol terjangkau; 640x360: bar 308..373 melewati tinggi layar 360; hanya 390x844 terlihat (735..784) | Terlihat dan **5 dari 5 tombol terjangkau** di 320x568 (bar 450..503), 360x640 (522..575), 390x844 (613..666), 640x360 (307..360, menempel di dasar); harness juga 412x915 dan 568x320 (5/5) dan 768x1024 (semua >= 44 px) | Perangkat nyata (bilah alamat Safari yang bergerak) |
| PDF 30 halaman bisa dibaca tanpa tombol | 29 geser kiri pada 360x640: **tetap halaman 1** (geser 200 px di 390x844: 1 -> 1) | 29 geser kiri: **halaman 30** (9,2 dtk; `e2e-pdf.cjs`) dan 29 geser kanan kembali ke halaman 1; geser 200 px di 390x844: 1 -> 2 | Geser jari nyata (di sini sentuhan sintetis CDP) |
| Tidak ada materi teks yang membuat halaman bergeser ke samping di 320 px | `docW = 320 = W` (L-16a menahannya di pembungkus luar), tetapi pembungkus luar 1.410 px dalam 288 px: **seluruh materi (judul, paragraf) ikut bergeser** saat tabel digeser (`judulKiri` -306 px) dan tautan 1.072 px terpotong | `docW = 320 = W`; pembungkus luar 288 = 288 (tidak menggulir); hanya tabel yang bergulir di wadahnya (887 px dalam 272 px), judul tetap di tempat (`judulKiri` 24 px); tautan 272 px (`anywhere`); tidak ada elemen di luar wadah gulir yang melewati tepi kanan | Perangkat nyata. Satu pengecualian di luar materi teks: judul pelajaran 189 karakter tanpa spasi melebarkan halaman (S30; L-16a/L-16d) |

## 12. Bukti sebelum dan sesudah, dan cara mengulang

Semua gambar dan angka di bagian ini diukur ULANG pada kode akhir untuk bukti ini (kode produksi identik dengan komit `7151021`; komit sesudahnya hanya mengubah dokumen dan bukti), bukan disalin dari tahap sebelumnya. Kecuali ditandai, pengukurannya begini:

- **SEBELUM** = salinan dasar `15fe595` (`git archive`; `app`, `resources`, `public`, `config`, `routes`, `database`, dan `lang` diperiksa sama dengan `15fe595`), `php -S` di port 8259.
- **SESUDAH** = HEAD, `php -S` di port 8258.
- Keduanya memakai DB MariaDB 10.11 sementara yang SAMA (`migrate`, `db:seed`, `seed-l16b.php`, `seed-pdf.php`) dan storage sementara yang sama, DIJALANKAN SERIAL; `upload_max_filesize=12M`, `post_max_size=16M`; PDF 30 halaman dan 1 halaman dibuat `make-pdf.php`.
- Chromium + Playwright. Di bawah 700 px lebar: emulasi sentuh (`hasTouch`, `isMobile`, `pointer: coarse` terbukti true), gestur lewat CDP `Input.dispatchTouchEvent` (satu dan dua titik); jaringan luar diblokir.

### 12.1 Tangkapan layar (JPEG; tiap berkas <= 150 kB, total 1,35 MB dalam 12 berkas; terbesar 145 kB)

Panel berjudul merah = SEBELUM, hijau = SESUDAH, abu-abu = keterangan tanpa pembanding (fitur baru). Dirakit oleh `harness-l16b/rakit-bukti.py` dari tangkapan `bukti.cjs` (HP) dan suite `shots` (desktop). Berkas biner baru di repo: hanya 12 JPEG gabungan ini (tiga JPEG lama diganti; sisanya teks); PDF dan berkas unggah uji dibuat generator dan tidak dikomit.

**PDF 30 halaman, 360x640 dan 320x568, tanpa menggulir** (`pdf-hp-360x640-sebelum-sesudah.jpg`, 80 kB). SEBELUM bar kontrol tertutup bar pelajaran (0 dari 5 tombol terjangkau); SESUDAH bar menempel tepat di atasnya (5 dari 5).

![PDF 30 halaman, 360x640 dan 320x568, tanpa menggulir](bukti-l16b/pdf-hp-360x640-sebelum-sesudah.jpg)

**PDF 30 halaman, 390x844: awal dan sesudah satu geser kiri 200 px** (`pdf-hp-390x844-sebelum-sesudah.jpg`, 92 kB). SEBELUM tetap halaman 1; SESUDAH halaman 2 dan tampilan kembali ke atas dokumen.

![PDF 30 halaman, 390x844: awal dan sesudah satu geser kiri 200 px](bukti-l16b/pdf-hp-390x844-sebelum-sesudah.jpg)

**Gestur sesudah (360x640)** (`pdf-hp-gestur-sesudah.jpg`, 101 kB). Halaman 30 dicapai hanya dengan geser; ketuk dua kali = 200%; geser pada 200% menggeser dokumen; cubit memperbesar dokumen.

![Gestur sesudah (360x640)](bukti-l16b/pdf-hp-gestur-sesudah.jpg)

**Layar penuh (hanya sesudah)** (`pdf-hp-layar-penuh-sesudah.jpg`, 110 kB). Lapisan `fixed` 360x640 dengan petunjuk "Putar HP agar lebih besar"; diputar ke 640x360 saat terbuka; HP miring tanpa Layar penuh.

![Layar penuh (hanya sesudah)](bukti-l16b/pdf-hp-layar-penuh-sesudah.jpg)

**PDF di HP miring 640x360** (`pdf-hp-miring-640x360-sebelum-sesudah.jpg`, 77 kB). SEBELUM bar melewati tinggi layar (308..373 dari 360); SESUDAH bar menempel di dasar (307..360).

![PDF di HP miring 640x360](bukti-l16b/pdf-hp-miring-640x360-sebelum-sesudah.jpg)

**Materi teks bertabel lebar dan tautan panjang, 320x568** (`teks-hp-320x568-sebelum-sesudah.jpg`, 142 kB). SEBELUM tabel terpotong dan, saat digeser, SELURUH materi ikut bergeser; SESUDAH hanya tabel yang bergulir di wadahnya dan tautan dipatahkan.

![Materi teks bertabel lebar dan tautan panjang, 320x568](bukti-l16b/teks-hp-320x568-sebelum-sesudah.jpg)

**Materi teks yang sama, 390x844** (`teks-hp-390x844-sebelum-sesudah.jpg`, 145 kB). Urutan sama dengan gambar di atas.

![Materi teks yang sama, 390x844](bukti-l16b/teks-hp-390x844-sebelum-sesudah.jpg)

**Tugas harian, 390x844** (`tugas-hp-390x844-sebelum-sesudah.jpg`, 116 kB). Zona unggah dengan teks bantu baru; foto dipilih (nama, ukuran, pratinjau); kemajuan nyata dengan Batalkan (PDF 4 MB pada 700 KB/s).

![Tugas harian, 390x844](bukti-l16b/tugas-hp-390x844-sebelum-sesudah.jpg)

**Tugas harian: pesan galat jenis dan ukuran** (`tugas-hp-galat-390x844-sebelum-sesudah.jpg`, 120 kB). SEBELUM JPG ditolak server setelah Kirim dan 13 MB gagal tanpa sebab yang jelas; SESUDAH SVG dan 13 MB ditolak di browser dengan pesan Indonesia, tanpa unggahan.

![Tugas harian: pesan galat jenis dan ukuran](bukti-l16b/tugas-hp-galat-390x844-sebelum-sesudah.jpg)

**Tugas Akhir, 390x844** (`akhir-hp-390x844-sebelum-sesudah.jpg`, 115 kB). Foto dipilih (kartu dan pratinjau menggantikan kotak hijau) dan 13 MB ditolak di browser; aturan server Tugas Akhir tidak berubah.

![Tugas Akhir, 390x844](bukti-l16b/akhir-hp-390x844-sebelum-sesudah.jpg)

**Desktop 1440x900: PDF 30 halaman dan materi teks** (`desktop-1440x900-pdf-teks-sebelum-sesudah.jpg`, 142 kB). 0 piksel beda.

![Desktop 1440x900: PDF 30 halaman dan materi teks](bukti-l16b/desktop-1440x900-pdf-teks-sebelum-sesudah.jpg)

**Desktop 1440x900: tugas harian dan Tugas Akhir** (`desktop-1440x900-tugas-akhir-sebelum-sesudah.jpg`, 110 kB). Tugas harian beda hanya karena satu baris teks bantu baru; formulir Tugas Akhir 0 piksel beda.

![Desktop 1440x900: tugas harian dan Tugas Akhir](bukti-l16b/desktop-1440x900-tugas-akhir-sebelum-sesudah.jpg)


### 12.2 Angka

**A. Viewer PDF, bar kontrol** (`audit.cjs`; tombol terjangkau = `elementFromPoint` di tengah tombol; `bukti.cjs`)

| Ukuran | Viewer (tinggi px) | Bar kontrol y (atas..bawah) | Terlihat tanpa gulir | Tombol terjangkau (dari 5) | Area gulir vertikal | Hand Tool |
|---|---|---|---|---|---|---|
| 320x568 | 483 -> 500 | 501..550 (absolute, tertutup bar pelajaran) -> 450..503 (sticky, di atas bar pelajaran) | TIDAK -> ya | **0 -> 5** | 0 -> 0 | tampak -> tersembunyi |
| 360x640 | 544 -> 557 | 562..611 -> 522..575 | TIDAK -> ya | **0 -> 5** | 0 -> 0 | tampak -> tersembunyi |
| 390x844 | 717 -> 599 | 735..784 -> 613..666 | ya -> ya | 5 -> 5 | 0 -> 0 | tampak -> tersembunyi |
| 640x360 | 306 -> 953 | 308..373 (melewati tinggi layar 360) -> 307..360 (menempel di dasar) | TIDAK -> ya | 5 -> 5 | **1 -> 0** | tampak -> tersembunyi |
| 1440x900 | 765 -> 765 | 820..885 -> 820..885 (absolute, tidak berubah) | ya -> ya | n/a | 2 -> 2 | tampak -> **tampak** |

Tinggi bar kontrol: 49 px (320-390 px) dan 65 px (640x360) -> 53 px di semua ukuran HP (tombol 44 px); 65 px di desktop (tidak berubah). Di 640x360 sebelumnya lima tombol "terjangkau" hanya karena pusat tombol masih di dalam layar: bar-nya sendiri terpotong 13 px.

**B. `scrollWidth` dokumen / elemen terpotong (`clip`) / wadah gulir mendatar (`hs`), per halaman, lima ukuran** (`audit.cjs`; format sel `docW/lebar layar, clip, hs`; `a -> b` hanya bila berubah)

| Halaman | 320x568 | 360x640 | 390x844 | 640x360 | 1440x900 |
|---|---|---|---|---|---|
| pdf30 | 320/320, 0, 0 | 360/360, 0, 0 | 390/390, 0, 0 | 640/640, 0, 0 | 1440/1440, 0, 0 |
| pdf1 | 320/320, 0, 0 | 360/360, 0, 0 | 390/390, 0, 0 | 640/640, 0, 0 | 1440/1440, 0, 0 |
| teks | 320/320, 0, 3 | 360/360, 0, 3 | 390/390, 0, 3 | 640/640, 0, 2 | 1440/1440, 0, 2 |
| tugas | 320/320, 0, 0 | 360/360, 0, 0 | 390/390, 0, 0 | 640/640, 0, 0 | 1440/1440, 0, 0 |
| tugas_pending | 320/320, 0, 0 | 360/360, 0, 0 | 390/390, 0, 0 | 640/640, 0, 0 | 1440/1440, 0, 0 |
| tugas_pending_form | 320/320, 0, 0 | 360/360, 0, 0 | 390/390, 0, 0 | 640/640, 0, 0 | 1440/1440, 0, 0 |
| tugas_graded | 320/320, 0, 0 | 360/360, 0, 0 | 390/390, 0, 0 | 640/640, 0, 0 | 1440/1440, 0, 0 |
| akhir | 320/320, 0, 0 | 360/360, 0, 0 | 390/390, 0, 0 | 640/640, 0, 0 | 1440/1440, 0, 0 |
| akhir_form | 320/320, 0, 0 | 360/360, 0, 0 | 390/390, 0, 0 | 640/640, 0, 0 | 1440/1440, 0, 0 |
| akhir_pending | 320/320, 0, 0 | 360/360, 0, 0 | 390/390, 0, 0 | 640/640, 0, 0 | 1440/1440, 0, 0 |
| akhir_pending_form | 320/320, 0, 0 | 360/360, 0, 0 | 390/390, 0, 0 | 640/640, 0, 0 | 1440/1440, 0, 0 |
| akhir_graded | 320/320, 0, 0 | 360/360, 0, 0 | 390/390, 0, 0 | 640/640, 0, 0 | 1440/1440, 0, 0 |

Tidak ada sel di atas yang berubah antara sebelum dan sesudah: `docW`, `clip`, dan `hs` identik pada 60 pengukuran (yang berubah ada di tabel berikut dan di catatan `hs`).

Ringkasan per ukuran (12 halaman x lima ukuran = 60 pengukuran; ringkasan JSON lengkap: `bukti-l16b/audit-ringkas.json`):

| Ukuran | `docW` > lebar layar | `clip` | `hs` | target < 44 px | isian < 16 px | tombol tanpa nama | galat JS |
|---|---|---|---|---|---|---|---|
| 320x568 | 0 -> 0 | 0 -> 0 | 3 -> 3 | 17 -> **0** | 0 -> 0 | 4 -> **0** | 0 -> 0 |
| 360x640 | 0 -> 0 | 0 -> 0 | 3 -> 3 | 17 -> **0** | 0 -> 0 | 4 -> **0** | 0 -> 0 |
| 390x844 | 0 -> 0 | 0 -> 0 | 3 -> 3 | 17 -> **0** | 0 -> 0 | 4 -> **0** | 0 -> 0 |
| 640x360 | 0 -> 0 | 0 -> 0 | 2 -> 2 | 17 -> **0** | 0 -> 0 | 0 -> 0 | 0 -> 0 |
| 1440x900 | 0 -> 0 | 0 -> 0 | 2 -> 2 | 60 -> 60 | 4 -> 4 (desktop, sudah ada) | 0 -> 0 | 0 -> 0 |

Syarat lulus instruksi bagian 9 butir 2 (`docW` <= lebar layar, `clip` = 0, `inp<16` = 0 di bawah 1024 px, tanpa galat JS baru): **terpenuhi pada 60 dari 60 pengukuran** (dihitung `ringkas-audit.py`, `syarat.lulus = true`). Catatan membaca `hs`: halaman materi teks sebelumnya menghitung pembungkus luar L-16a (1.410 px dalam 288 px) dan dua blok kode; sesudahnya menghitung `div.tabel-gulir` (887 px dalam 272 px) dan dua blok kode; jumlahnya sama (3), isinya berbeda: pembungkus luar tidak lagi menggulir (`scrollWidth` 288 = 288). Pembungkus luar sebelum dan sesudah, diukur langsung: 320 px: 1.410/288 -> 288/288; 360 px: 1.410/328 -> 328/328; 390 px: 1.410/358 -> 358/358; 640 px: 1.410/608 -> 608/608.

**C. Selisih piksel desktop** (`pixdiff.py`, toleransi 0; 87 tangkapan = 29 berkas x 3 ukuran: 13 adegan dalam layar biasa dan layar sangat tinggi 3400 px, ditambah `pdf30`, `pdf30_p2`, `pdf1`; keluaran `bukti-l16b/pixdiff-desktop.txt`)

**58 identik (0 piksel beda), 29 berbeda; yang berbeda semuanya disengaja dan dijelaskan di 2.4.**

| Adegan | 1440x900 | 1280x800 | 1024x768 |
|---|---|---|---|
| akhir | 0 piksel beda (2/2) | 0 piksel beda (2/2) | 0 piksel beda (2/2) |
| akhir_dipilih | BEDA (2 dari 2) | BEDA (2 dari 2) | BEDA (2 dari 2) |
| akhir_form | 0 piksel beda (2/2) | 0 piksel beda (2/2) | 0 piksel beda (2/2) |
| akhir_graded | 0 piksel beda (2/2) | 0 piksel beda (2/2) | 0 piksel beda (2/2) |
| akhir_pending | 0 piksel beda (2/2) | 0 piksel beda (2/2) | 0 piksel beda (2/2) |
| pdf1 | 0 piksel beda (1/1) | 0 piksel beda (1/1) | 0 piksel beda (1/1) |
| pdf30 | 0 piksel beda (1/1) | 0 piksel beda (1/1) | 0 piksel beda (1/1) |
| pdf30_p2 | 0 piksel beda (1/1) | 0 piksel beda (1/1) | 0 piksel beda (1/1) |
| teks | 0 piksel beda (2/2) | 0 piksel beda (2/2) | 0 piksel beda (2/2) |
| teks_struktur | 0 piksel beda (2/2) | 0 piksel beda (2/2) | 0 piksel beda (2/2) |
| tugas | BEDA (2 dari 2) | BEDA (2 dari 2) | BEDA (2 dari 2) |
| tugas_dipilih | BEDA (2 dari 2) | BEDA (2 dari 2) | BEDA (2 dari 2) |
| tugas_foto_dipilih | BEDA (2 dari 2) | BEDA (2 dari 2) | BEDA (2 dari 2) |
| tugas_graded | 0 piksel beda (2/2) | 0 piksel beda (2/2) | 0 piksel beda (2/2) |
| tugas_pending | 0 piksel beda (2/2) | 0 piksel beda (2/2) | 0 piksel beda (2/2) |
| tugas_pending_form | BEDA (2 dari 2) | BEDA (2 dari 2) | BEDA (1 dari 2) |

`tugas` dan `tugas_pending_form`: satu baris teks bantu baru ("Lebih dari satu halaman? ...") menggeser isi di bawahnya (di 1024x768 `tugas_pending_form` hanya varian layar sangat tinggi; di 1280x800 hanya 217 piksel di tepi bawah layar). `tugas_dipilih`, `tugas_foto_dipilih`, `akhir_dipilih`: kartu berkas menggantikan ketiadaan apa-apa (tugas harian) atau kotak hijau lama (Tugas Akhir); disengaja (S12). Viewer PDF desktop 9 dari 9 identik dan harness desktop 33 dari 33 (tinggi 85vh, Hand Tool ada, bar `absolute`).

**D. PDF 30 halaman dibaca tanpa tombol** (`bukti.cjs`, 360x640 dan 390x844; `e2e-pdf.cjs`)

| Uji | SEBELUM | SESUDAH |
|---|---|---|
| 29 geser kiri pada 100% (360x640) | **halaman 1** (0 halaman berpindah; halaman 2 sampai 30 hanya lewat tombol Next) | **halaman 30**, lalu 29 geser kanan kembali ke halaman 1; `e2e-pdf.cjs`: 9,2 dtk |
| Satu geser kiri 200 px (390x844) | halaman 1 -> 1 | halaman 1 -> 2, tampilan kembali ke atas dokumen |
| Ketuk dua kali | tanpa efek (baseline `pdf-probe.cjs`) | 100% -> 200% dengan titik di bawah jari tetap (selisih 0 px) |
| Cubit dua jari | memperbesar SELURUH halaman web (`visualViewport.scale` 1 -> 5; baseline) | memperbesar dokumen ke langkah zoom terdekat (cubit 70 -> 150 px: 200%), halaman web tidak ikut membesar |
| Geser pada zoom 200% | n/a | menggeser dokumen, halaman tetap 1 |
| Layar penuh | tidak ada | lapisan `fixed`; tombol Kembali (`history.back()`) menutupnya dan TETAP di halaman kelas; diputar ke 640x360 saat terbuka: bar di dasar layar |

**E. Aturan unggah tugas harian dan Tugas Akhir: jenis x ukuran x hasil** (`upload-probe.cjs` pada peserta kosong; 19 berkas x 2 form; pesan di kolom adalah teks persis; SEBELUM dan SESUDAH pada DB yang sama; tangkapan pesan per berkas ada di folder kerja, bukan di repo)

| Berkas | Ukuran | Tugas harian SEBELUM | Tugas harian SESUDAH | Tugas Akhir SEBELUM | Tugas Akhir SESUDAH |
|---|---|---|---|---|---|
| `foto-kecil.jpg` | 129 KB (131.807 B) | ditolak server (jenis) | diterima | diterima | diterima |
| `foto-kamera.jpg` | 6,6 MB (6.954.332 B) | ditolak server (jenis) | diterima | diterima | diterima |
| `foto.png` | 15 KB (15.049 B) | ditolak server (jenis) | diterima | diterima | diterima |
| `foto-lebar.png` | 11,0 MB (11.484.556 B) | ditolak server (jenis) | ditolak di browser (ukuran > 10 MB), tanpa unggah | ditolak server (ukuran > 10 MB) | ditolak di browser (ukuran > 10 MB), tanpa unggah |
| `pdf-4mb.pdf` | 4,0 MB (4.200.899 B) | diterima | diterima | diterima | diterima |
| `pdf-6mb.pdf` | 6,0 MB (6.298.051 B) | ditolak server (ukuran > 5 MB) | diterima | diterima | diterima |
| `foto-10mb-pas.jpg` | 10,0 MB (10.485.760 B) | ditolak server (jenis) | diterima | diterima | diterima |
| `foto-10mb-lebih1.jpg` | 10,0 MB (10.485.761 B) | ditolak server (jenis) | ditolak di browser (ukuran > 10 MB), tanpa unggah | ditolak server (ukuran > 10 MB) | ditolak di browser (ukuran > 10 MB), tanpa unggah |
| `foto-11mb.jpg` | 11,0 MB (11.534.336 B) | ditolak server (jenis) | ditolak di browser (ukuran > 10 MB), tanpa unggah | ditolak server (ukuran > 10 MB) | ditolak di browser (ukuran > 10 MB), tanpa unggah |
| `foto-13mb.jpg` | 13,0 MB (13.631.488 B) | unggahan sementara gagal 422 (> 12 MB): pesan mentah | ditolak di browser (ukuran > 10 MB), tanpa unggah | unggahan sementara gagal 422 (> 12 MB): pesan mentah | ditolak di browser (ukuran > 10 MB), tanpa unggah |
| `jawaban.zip` | 135 B (135 B) | diterima | diterima | diterima | diterima |
| `gambar.svg` | 124 B (124 B) | ditolak server (jenis) | ditolak di browser (jenis), tanpa unggah | ditolak server (jenis) | ditolak di browser (jenis), tanpa unggah |
| `animasi.gif` | 67 B (67 B) | ditolak server (jenis) | ditolak di browser (jenis), tanpa unggah | ditolak server (jenis) | ditolak di browser (jenis), tanpa unggah |
| `halaman.html` | 51 B (51 B) | ditolak server (jenis) | ditolak di browser (jenis), tanpa unggah | ditolak server (jenis) | ditolak di browser (jenis), tanpa unggah |
| `shell.php` | 21 B (21 B) | ditolak server (jenis) | ditolak di browser (jenis), tanpa unggah | ditolak server (jenis) | ditolak di browser (jenis), tanpa unggah |
| `shell-samaran.jpg` | 21 B (21 B) | ditolak server (jenis) | ditolak server (jenis) | ditolak server (jenis) | ditolak server (jenis) |
| `html-samaran.png` | 38 B (38 B) | ditolak server (jenis) | ditolak server (jenis) | ditolak server (jenis) | ditolak server (jenis) |
| `polyglot.jpg` | 7 KB (7.012 B) | ditolak server (jenis) | diterima | diterima | diterima |
| `foto-sintetis.heic` | 224 B (224 B) | ditolak server (jenis) | ditolak di browser (HEIC), tanpa unggah | ditolak server (jenis) | ditolak di browser (HEIC), tanpa unggah |

Pesan galat persis, dan hasil bilah kemajuan, ada di `bukti-l16b/unggah-aturan.md`. Catatan: tugas harian kini menerima PDF 6 MB (batas 10 MB untuk semua jenis, U1); `polyglot.jpg` (JPEG sah dengan kode PHP di ujung berkas) diterima tugas harian seperti Tugas Akhir sejak lama (S26: disimpan privat dengan nama acak, tidak pernah dieksekusi); PPT/PPTX tidak ditambahkan ke tugas harian.

HEIC iPhone ASLI tidak diuji (hanya berkas sintetis berkepala `ftypheic`): **unverified**; lihat 12.5.

**F. Hal lain yang diukur** (`e2e.cjs`, `e2e-pdf.cjs`): CLS saat PDF dimuat 0,0001 sampai 0,0002 (tanpa tempat yang dipesan: 0,38); bar kemajuan unggah memakai nilai nyata (`bukti.cjs`, PDF 4 MB pada 700 KB/s: nilai terbaca 34, 35, 37, 39, 41, 42, 44, 46 persen; sebelumnya bilah tanpa angka); zona unggah di 390x844: 308x186 -> 308x222 px (>= 48 px, satu baris teks bantu bertambah).

**G. Lighthouse seluler** (Lighthouse 13.9.1, simulasi throttling bawaan, cookie sesi peserta uji, font dan CDN diblokir, `php -S` lokal tanpa opcache; median; dijalankan saat tidak ada proses berat lain di mesin, SEBELUM dan SESUDAH bergantian per halaman; **angka mutlak BUKAN angka produksi**, hanya sebelum versus sesudah pada kondisi sama; berkas mentah di folder kerja, bukan di repo)

| Halaman | Putaran | Kinerja | Aksesibilitas | Praktik terbaik | LCP (ms) | TBT (ms) | CLS | Audit aksesibilitas yang gagal |
|---|---|---|---|---|---|---|---|---|
| pdf30 | 5 | 87 -> 86 | 92 -> **100** | 100 -> 100 | 3.113 -> 3.259 | 106 -> 55 | 0,017 -> 0,001 | button-name(2) -> - |
| tugas | 5 | 88 -> 86 | 88 -> **100** | 100 -> 100 | 3.098 -> 3.266 | 18 -> 54 | 0 -> 0 | color-contrast(1), label(1) -> - |
| teks | 3 | 100 -> 100 | 100 -> 100 | 100 -> 100 | 1.531 -> 1.531 | 29 -> 13 | 0 -> 0 | - -> - |
| akhir | 3 | 88 -> 88 | 98 -> 98 | 100 -> 100 | 3.119 -> 3.113 | 23 -> 7 | 0 -> 0 | heading-order(1) -> heading-order(1) |

Aksesibilitas naik di PDF (tombol Previous/Next bernama) dan tugas harian (label input unggah, kontras teks bantu); `heading-order` di Tugas Akhir sudah ada sebelumnya dan tidak diubah. **Kinerja tidak naik**: pdf30 sama dalam derau (87 -> 86), `tugas` turun 2 poin (88 -> 86; konsisten pada 5 putaran, LCP +168 ms), `teks` dan `akhir` sama. Kandidat penyebab pada `tugas`: CSS +9,9 KB dan komponen unggah (2.5); tidak diselidiki lebih jauh karena selisihnya kecil. Putaran pertama (3 putaran, dijalankan SAAT suite PHPUnit berjalan di mesin yang sama) memberi kinerja pdf30 87 -> 80 dan jauh lebih berderau (74-91): TIDAK dipakai; hanya skor aksesibilitas, yang tidak bergantung beban, konsisten di kedua pengukuran.

### 12.3 Harness Chromium pada HEAD

| Harness | Hasil | Berkas |
|---|---|---|
| `e2e.cjs` (bagian B, semua suite) | **227 dari 227 lulus, 0 gagal** (303 dtk): teks 88, struktur 23, tugas 79, akhir 16, instruktur 6, desktop 15 | `bukti-l16b/e2e-keluaran.txt` |
| `e2e-pdf.cjs` (bagian A, semua suite) | **289 dari 289 lulus, 0 gagal**: pdf 227, layar-penuh 25, tablet 4, desktop 33 | `bukti-l16b/e2e-keluaran-pdf.txt` |
| harness L-16a (regresi: `kerangka`, `bar`, `menu`, `miring`, `desktop`) | **702 dari 702 lulus, 0 gagal** (kerangka 333, bar 178, menu 51, miring 127, desktop 13; DB segar: migrate, db:seed, seed-l16a) | `bukti-l16b/regresi-l16a.txt` |
| `audit.cjs` (lima ukuran, 12 halaman) | syarat lulus bagian 9 butir 2 terpenuhi 60 dari 60 | `bukti-l16b/audit-ringkas.json` |
| Lighthouse seluler (pdf30, tugas, teks, akhir) | aksesibilitas pdf30 92 -> 100 dan tugas 88 -> 100; kinerja tidak naik (12.2 G) | tabel 12.2 G |
| `npm run build` dari arsip bersih HEAD (`git archive`, `storage/framework/views` kosong) | 10 dari 10 berkas aset identik dengan `public/build` yang dikomit (nama memuat hash isi: `app-Bqdg8ZiI.css`, `pdf-viewer-CHNONlNl.js`, ...); `manifest.json` hanya beda jalur `pdfjs-dist` karena `node_modules` di-symlink pada pemeriksaan ini | build kedua tidak mengubah `public/build` |
| `pixdiff.py` (desktop, toleransi 0) | 58 identik, 29 berbeda (disengaja) | `bukti-l16b/pixdiff-desktop.txt` |

### 12.4 Cara mengulang

```bash
# DB lokal khusus uji; server dengan batas unggah produksi (artisan serve tidak meneruskan opsi -d)
export SANDI_UJI="$(openssl rand -hex 12)"; export SEED_USER_PASSWORD="$SANDI_UJI"
php artisan migrate --force && php artisan db:seed --force
php docs/paket-e/harness-l16b/seed-l16b.php . --urls=/tmp/l16b-urls.json
php docs/paket-e/harness-l16b/seed-pdf.php . --urls=/tmp/l16b-pdf-urls.json
python3 docs/paket-e/harness-l16b/make-uploads.py /tmp/l16b-uploads
# server SESUDAH di :8258 dan server SEBELUM (git archive 15fe595 + vendor + node_modules) di :8259, DB dan storage yang SAMA
node docs/paket-e/harness-l16b/e2e.cjs http://127.0.0.1:8258 --urls /tmp/l16b-urls.json --uploads /tmp/l16b-uploads --app . --verbose
node docs/paket-e/harness-l16b/e2e-pdf.cjs http://127.0.0.1:8258 --urls /tmp/l16b-pdf-urls.json --verbose
for a in sebelum:8259 sesudah:8258; do   # SERIAL (adegan tugas dan akhir mengubah data)
  node docs/paket-e/harness-l16b/bukti.cjs http://127.0.0.1:${a##*:} --urls /tmp/l16b-urls.json --urls-pdf /tmp/l16b-pdf-urls.json \
       --uploads /tmp/l16b-uploads --app . --awalan ${a%%:*} --out /tmp/l16b-gambar
done
python3 docs/paket-e/harness-l16b/rakit-bukti.py --sebelum /tmp/l16b-gambar/sebelum --sesudah /tmp/l16b-gambar/sesudah \
     --desktop-sebelum <out e2e shots sebelum>/desktop --desktop-sesudah <out e2e shots sesudah>/desktop --out /tmp/l16b-jpeg
python3 docs/paket-e/harness-l16b/ringkas-audit.py audit-sebelum.json audit-sesudah.json --out audit-ringkas.json
python3 docs/paket-e/harness-l16c/pixdiff.py <shots sebelum>/desktop <shots sesudah>/desktop --tol 0
```

`audit.cjs` dan `upload-probe.cjs` adalah alat ukur tahap baseline (di luar repo; turunan `harness-l16/audit-hp.cjs`); hasilnya dirangkum di `audit-ringkas.json` dan 12.2.

### 12.5 Panduan uji perangkat nyata untuk pemilik (WAJIB sebelum rilis; tidak tergantikan sandbox)

Safari iOS dan HP fisik TIDAK terverifikasi di sini (bagian 9). Pakai satu **iPhone (Safari, iOS 16.4 ke atas)** dan satu **Android kelas menengah (Chrome)**, akun peserta pada kursus uji (PDF 30 halaman, materi teks bertabel lebar dan tautan panjang, tugas harian, Tugas Akhir). Catat model, versi OS/peramban, dan hasil tiap langkah; rekam video layar <= 3 menit per perangkat.

| # | Langkah | Yang diharapkan | Bila gagal, catat |
|---|---|---|---|
| **PDF 30 halaman** | | | |
| 1 | Buka pelajaran PDF, jangan menggulir | Bar (Previous/Next, 1 / 30, zoom, Layar penuh) terlihat di atas bar "Mark Complete"; tiap tombol dapat diketuk | tombol tertutup/terpotong, terutama saat bilah alamat Safari naik dan turun |
| 2 | Geser jari ke kiri, lalu ke kanan, sampai halaman 30 dan kembali | Halaman berganti tiap geser; gulir naik-turun tetap menggulir halaman web (tidak terkunci); halaman baru muncul dari atas dokumen | geser kerap tidak terbaca, gulir vertikal macet, melompat |
| 3 | Ketuk dua kali pada dokumen, ketuk dua kali lagi | 100% -> 200% -> 100%; titik yang diketuk tetap di bawah jari | Safari ikut memperbesar halaman web |
| 4 | Pada 200% geser jari mendatar | Dokumen bergeser, halaman TIDAK berganti | halaman berganti |
| 5 | Cubit dengan dua jari sampai 300%, lalu lepas | Dokumen membesar (bukan halaman web), lalu tajam dalam sekitar 1 detik; tidak macet atau putih | halaman web ikut membesar, kanvas putih/kehabisan memori (catat RAM HP) |
| 6 | Ketuk "Layar penuh"; putar HP ke miring; putar kembali | Lapisan memenuhi layar dengan petunjuk "Putar HP agar lebih besar"; miring: bar di dasar | bar terpotong, lapisan tidak menutup bilah alamat |
| 7 | Saat Layar penuh terbuka tekan Kembali (Android: tombol atau gestur; iPhone: geser dari tepi kiri) | Hanya menutup Layar penuh; TETAP di kelas; satu Kembali lagi baru keluar | keluar dari kelas, lapisan tersangkut |
| 8 | Ketuk X dua kali dengan cepat | Tetap di halaman kelas | keluar dari kelas |
| **Materi teks** | | | |
| 9 | Buka materi teks bertabel lebar (320-360 px) | Halaman tidak dapat digeser ke samping; judul dan paragraf diam; geser satu jari DI atas tabel menggulirkan hanya tabel; tautan panjang turun ke baris berikutnya; huruf nyaman dibaca | seluruh materi bergeser, teks terpotong |
| **Tugas harian** | | | |
| 10 | Ketuk zona unggah | iPhone: menawarkan Pustaka Foto, Ambil Foto, dan Pilih Berkas; Android: Kamera, Galeri, File (tidak ada atribut `capture`, jadi OS menawarkan pilihan) | kamera atau galeri tidak ditawarkan |
| 11 | **Ambil foto langsung dari kamera**, lalu Kirim Tugas | Kartu: nama, ukuran, pratinjau, "siap dikirim"; "Tugas berhasil diunggah"; instruktur dapat mengunduh dan membuka fotonya | foto tidak muncul, nama aneh |
| 12 | **Pilih foto dari galeri** (JPG dan PNG), lalu kirim | Sama dengan 11 | sama |
| 13 | **iPhone, foto HEIC**: ambil foto dengan Pengaturan > Kamera > Format > "Berkualitas Tinggi" (HEIC), lalu pilih; ulangi dengan "Paling Kompatibel" | Idealnya Safari mengirim JPG sehingga lolos. Bila yang terkirim HEIC: pesan "berformat HEIC (foto iPhone) ... Paling Kompatibel", tanpa unggahan dan tanpa tersimpan | **catat nama berkas dan jenis yang dikirim Safari** (ini jawaban S14) |
| 14 | Foto di atas 10 MB (kamera 48-50 MP, mode resolusi penuh) | Ditolak LANGSUNG dengan pesan ukuran (tanpa bilah kemajuan) | foto diunggah dulu baru ditolak |
| 15 | PDF 6 MB (dulu ditolak karena batas 5 MB) | Terkirim | gagal pada tahap unggahan sementara (cek `upload_max_filesize` dan `post_max_size`) |
| 16 | **Jaringan lambat** (seluler 3G/4G lemah, atau Network Link Conditioner di iOS Pengembang): unggah foto 6-8 MB | Bilah kemajuan naik bertahap dengan persen; Kirim nonaktif selama unggah; Batalkan membersihkan; putuskan jaringan di tengah: sesudah sekitar 25 detik muncul "Unggahan tampak macet" | bilah tanpa angka, macet tanpa pesan; **catat kecepatan dan lama sampai gagal** (S28: batas 5 menit) |
| 17 | Buka tugas yang sudah dinilai | Tanpa formulir unggah; nilai dan umpan balik tampil | formulir masih ada |
| **Tugas Akhir** | | | |
| 18 | Kumpulkan foto, lalu coba berkas 13 MB | Kartu dengan pratinjau; 13 MB ditolak dengan pesan | sama dengan 11 dan 14 |

Prasyarat server: `upload_max_filesize` >= 12M dan `post_max_size` >= 16M di cPanel (checklist rilis, bagian 8).

## 13. Tindak lanjut tinjauan dan audit mutasi

Tinjauan tiga lensa (viewer PDF dan desktop = **V**, tugas dan keamanan unggahan = **T**, materi teks dan fitur = **M**) dan audit mutasi menghasilkan 28 temuan dan 9 mutan yang selamat. Aturan: yang TERBUKTI dan kecil diperbaiki dengan tes yang gagal tanpa perbaikannya (dibuktikan dengan mutasi pada salinan, bukan pada worktree); yang di luar lingkup atau memerlukan keputusan pemilik dicatat sebagai usul (S28 dan seterusnya) dengan bawaan konservatif.

| Temuan | Tingkat | Tindakan |
|---|---|---|
| T-RI-1 berkas lain dipilih saat unggahan berjalan: kartu B "siap dikirim", tersimpan A | **major** | **Diperbaiki** (D19). PHPUnit + harness (400 KB/s) |
| M-R1 tabel sesudah h3/h4 turun 16/24 px di desktop (pembungkus memutus `h3 + *`) | **major** | **Diperbaiki** (D17). PHPUnit + harness `struktur` + adegan `teks_struktur` pixdiff |
| V-R1 tutup Layar penuh beruntun keluar dari kelas | minor | **Diperbaiki** (D16). PHPUnit + harness (klik dua kali, Escape, klik sinkron) |
| V-R3 tombol bar < 44 px di tablet potret | minor | **Diperbaiki** (D13). PHPUnit + CSS build + harness `tablet` |
| M-R2 sel tabel di blockquote/li terpecah per huruf | minor | **Diperbaiki** (D18). PHPUnit + harness |
| T-RI-2 putus koneksi: macet tanpa pesan | minor | **Diperbaiki** (D20). PHPUnit + harness (27 detik) |
| T-RI-6 = M-R3 kartu hijau dan ikon rusak sesudah server menolak isi | minor | **Diperbaiki** (D21). PHPUnit + harness |
| T-RI-8 nama berkas panjang: unggahan gagal diam-diam, Kirim HTTP 500 | minor | **Diperbaiki** (D22). PHPUnit + harness (174 karakter, 204 byte) |
| T-RI-4 klaim "`mimes` memeriksa ISI" berlebihan | minor | **Diluruskan** (komentar, docblock, dokumen) + tes perilaku nyata; opsi pemeriksaan sungguhan = S26 |
| T-RI-5 berkas 0 byte diterima server | nit | **Diperbaiki** (D23). PHPUnit |
| T-RI-7 pesan batas php.ini/429 menyesatkan dan ganda | minor | **Sebagian**: pesan klien diperbaiki (D25); baris kedua dari form = S33 |
| T-RI-11 pesan jenis selalu menyebut HEIC | nit | **Diperbaiki** (D25) |
| M-R4 input unggah tanpa nama aksesibel, fokus tak terlihat | minor | **Diperbaiki** (D24). PHPUnit + harness |
| M-R5 teks bantu dan status berkontras rendah | nit | **Diperbaiki** (D24); desktop tidak berubah |
| V-R2 / T-RI-12 PHPUnit hanya mengunci teks sumber; harness tidak di CI | minor / nit | **Diperkuat dan dicatat**: 5 mutan viewer kini mati di PHPUnit; harness diperluas; keterbatasan ditulis terang di bagian 5 dan 9 (S36) |
| V-R4 desktop bukan 0 piksel pada keadaan "berkas dipilih" | nit | **Dicatat jujur** di 2.4 (S12); adegan `tugas_dipilih`, `tugas_foto_dipilih`, `akhir_dipilih` ditambahkan ke harness |
| V-R5 puncak memori kanvas HP naik (MAX_PIXELS tetap 16 MP) | nit | **Dicatat** (S32); butuh persetujuan |
| T-RI-3 `max_upload_time` 5 menit: foto 10 MB gagal di akhir di bawah sekitar 35 KB/s | minor | **Dicatat** (S28) + checklist rilis; `config/` tetap 0 byte |
| T-RI-10 Tugas Akhir: klien lebih ketat daripada server pada tepi | nit | **Dicatat** (S34), pergeseran S12 yang disengaja |
| M-R6 label "dapat digulir" pada pembungkus yang tidak menggulir | nit | **Dicatat** (S35); menyentuh pembungkus L-16a |
| M-R7 tabel lebar tanpa petunjuk visual | nit | **Dicatat** (S37) |
| M-R9 `files.0` berlaku lintas komponen | nit | **Dicatat** di S22 dan body PR |
| T-RI-9 berkas lama yatim pada kirim ulang | minor | **Di luar lingkup** (S29) |
| M-R8 judul pelajaran panjang tanpa spasi melebarkan halaman | minor | **Di luar lingkup** (S30; L-16a/L-16d) |
| V-R6 = T-RI-13 `LocaleIndonesiaTest` gagal bergantung urutan, juga di dasar | nit | **Di luar lingkup** (S31) |

| Mutan yang selamat (audit mutasi) | Penyebab | Tindakan |
|---|---|---|
| V23 jangkar zoom | tidak dijaga PHPUnit, tes lama, maupun harness | **Mati**: tes sumber (tiga baris) + harness (selisih <= 6 px; mutan 280x224 px) |
| X1 HEIC lewat tipe MIME | regex PHPUnit cukup dipenuhi cek nama | **Mati**: tes sumber + harness `IMG_0001.jpg` bertipe `image/heic` |
| X2 unduh tanpa `isEnrolled` | tidak ada tes peserta akses habis | **Mati**: `test_peserta_dengan_akses_habis_...` |
| V11, V13, V15, V16 | hanya mati oleh harness | **Mati di PHPUnit** juga (asersi pada baris perilakunya) |
| G09 | `maks: 10485760` awalan dari `maks: 104857600` | **Mati**: asersi dengan koma penutup + `melebihi batas 10 MB` |
| G11b | tinggi zona hanya dicek lewat token p-8 | **Mati**: tidak ada `p-0`/`h-*`/`max-h-*`/`overflow-hidden` pada zona |
| Buta di harness: V06, V20, X3, G08 | harness tidak memeriksa | V20 (klik kanan), X3 (kanvas tidak direset), G08 (`revokeObjectURL`) **kini diperiksa harness**; V06 setara perilaku di Chromium (lihat bagian 5) |

## 14. Tambahan instruksi 4.4 (audit #73, disetujui pemilik 26 Des 2026)

Ditambahkan pemilik ke instruksi L-16 sesudah workflow L-16b selesai; dikerjakan di atas hasil workflow dan sesudah `main` (L-16c dan L-17) digabung.

| Butir | Perubahan | Penjaga |
|---|---|---|
| Cadangan `vh` untuk aturan HP miring L-16a | `resources/css/app.css`, aturan `body .kelas-video` di blok `@media (orientation: landscape) and (max-height: 500px) and (max-width: 1023px)`: `width` dan `max-height` masing-masing mendapat baris `vh` TEPAT sebelum baris `dvh`. Tanpa ini iOS < 15.4 dan Chrome < 108 mengabaikan baris `dvh` sehingga video kembali lebih tinggi dari layar saat HP dimiringkan. | `CadanganVhLayarMiringTest` (5 tes): setiap `dvh` di `app.css` harus didahului deklarasi `vh` yang sama persis atau berada di dalam `@supports (height: 100dvh)`; pemeriksanya sendiri diuji dengan contoh pelanggaran; empat baris aturan video dikunci urutannya; baris `vh` harus selamat di CSS hasil build yang di-commit. |
| Label tombol viewer PDF (S31 dari L-16c) | `show.blade.php`: tombol Sebelumnya dan Berikutnya diberi `aria-label="Halaman sebelumnya"` dan `aria-label="Halaman berikutnya"`. Tulisan yang terlihat ("Previous", "Next") tidak diubah, jadi desktop tetap 0 piksel. | Tes yang sama (tag pembuka kedua tombol dan tulisan yang terlihat). |

Audit mutasi butir ini (dijalankan sendiri): menghapus baris `width` `vh`, menghapus baris `max-height` `vh`, membalik urutan (`dvh` dulu), menghapus `aria-label` Berikutnya, dan menghapus `aria-label` Sebelumnya: 5 dari 5 mutan mati.

Pengukuran: `npm run build` dua kali menghasilkan `public/build` yang sama (CSS baru `app-6pQJXX5l.css`; `app-Bqdg8ZiI.css` dihapus dari repo, jangan dihapus di server pada rilis yang sama). Baris `vh` terbukti selamat dari peminimalisasi: `body .kelas-video{width:min(100%,calc(100vh * 16 / 9));width:min(100%,calc(100dvh * 16 / 9));max-width:none;max-height:100vh;max-height:100dvh;...}`.

**Yang tidak dapat diverifikasi di sini (unverified):** perilaku di iOS < 15.4 dan Chrome < 108 yang sebenarnya (Chromium sandbox mengenal `dvh`; yang dibuktikan hanya bahwa baris `vh` ada, berurutan, dan selamat sampai CSS yang dilayani). Ketika `vh` dipakai peramban lama, bilah alamat yang bergerak membuat tinggi `vh` bisa sedikit melebihi area terlihat; itu sebabnya `dvh` tetap menjadi nilai utama.

**Suite penuh sesudah gabung `main` 498df0c (L-16c dan L-17) dan butir 4.4** (HEAD `d3c08d3`, `env -i php artisan test`, DB dan storage baru, dijalankan bersamaan): MariaDB 10.11: 7.053 lulus (78.295 asersi), 0 gagal, 1.153 dtk; MySQL 8.0.46: 7.053 lulus (78.295 asersi), 0 gagal, 1.379 dtk. 7.053 = 6.816 (HEAD L-16b sebelum gabung) + 232 (L-17) + 5 (butir 4.4); tes L-16c sudah termasuk di 6.816 karena cabang ini dibuat di atas ujung L-16c. Tes lama yang berubah: tidak ada (`git diff --name-status origin/main HEAD -- tests` hanya `A`).
