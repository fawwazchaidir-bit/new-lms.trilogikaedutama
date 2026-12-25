# L-14: video pratinjau tayang di hero halaman program (flyer tetap di kartu)

Instruksi: `docs/INSTRUKSI-DEV-L14-VIDEO-PRATINJAU-DI-HALAMAN-PROGRAM.md` (di branch auditor; belum di `main`), tata letak **versi B** yang disetujui pemilik. Basis `main` @ `826df75`. Hanya tampilan: tanpa migrasi, tanpa perubahan logika akses, harga, checkout, data, atau kode uang D3. `app/` (termasuk `app/Support/ProgramPage.php`), `routes/`, `config/`, `database/`, `composer.*`, `phpunit.xml`, dan `.github` **tidak disentuh** (diff 0 byte).

Tinjauan 18 temuan dan audit mutasi 36 mutan atas komit `5b9a234` sudah ditindaklanjuti: lihat **bagian 10** (tiap temuan, tindakan, dan buktinya). Satu temuan **major tidak dapat diselesaikan di PR ini** karena butuh perubahan di `app/` (bobot sampul unggahan admin, bagian 7 dan usulan S12); itu harus diputuskan pemilik.

Keputusan pemilik (25 Des 2026): **U1** video diputar setelah diklik (facade), **U2** di ponsel video tampil setelah tombol Beli (layar pertama tidak berubah), **U3** flyer dipertahankan di atas harga, **U4** event pengukuran putar video hanya bila persetujuan cookie ada.

## Ringkasan

Video pratinjau kini tayang langsung di halaman program: di kolom kiri hero pada desktop (di bawah subjudul, di atas baris alumni) dan sesudah tombol Beli pada ponsel, berupa **pemutar facade**: sampul + tombol play + label "Putar pratinjau kelas"; iframe `youtube-nocookie` baru dibuat saat diklik (atau Enter/Spasi), **di tempat, tanpa modal**, dan **tidak ada permintaan ke YouTube sebelum klik**. Flyer tetap di atas harga di kartu; hanya tombol "Pratinjau Kelas" di kartu yang dihapus. Kursus tanpa video tidak berubah (kursus C1: 0 piksel beda di 1440x900 dan 390x844). Satu PR, hanya view, JS kecil, tes, dokumen, dan `public/build`; `app/`, `routes/`, `config/`, `database/` 0 byte.

Hasil bukti (bagian 11; semuanya di sandbox tanpa internet, host luar dipalsukan):

- **Desktop 1440x900:** harga dan tombol "Beli Kelas Sekarang" terlihat tanpa scroll pada 10 kursus x 7 viewport (70 pengukuran), dan sisa ruang di bawah tombol Beli **bertambah** (kartu terpadat 229 -> 287 px; replika mockup 98 -> 156 px) karena tombol pratinjau di kartu hilang. Kecocokan dengan mockup yang disetujui: selisih rata-rata 1,0 sampai 2,8 dari 255 di luar isi sampul dan flyer, sama dengan derau baseline.
- **Ponsel 390x844:** layar pertama tidak berubah (0 piksel beda pada replika mockup di y0-650; pada kartu terpadat hanya angka hitung mundur batch yang berubah); urutan setelah Beli: pemutar 338x190, flyer, kartu promo.
- **Jaringan:** 0 permintaan ke YouTube/Google/Meta sebelum klik; **tepat satu** berkas sampul pada 1440 dan 390 (salinan tersembunyi hanya GIF data URI); CLS <= 0,0002.
- **Klik di Chromium:** harness 95 asersi lulus (97 dengan `BASE_PLAIN`), 0 gagal (seed harness, tiga kursus fixture, dan axe-core nol pelanggaran).
- **Suite PHP:** 6.320 lulus di MariaDB dan MySQL 8 (bagian 5, komit kode akhir `31b66e1`); tidak dijalankan ulang di tahap Bukti karena tidak ada perubahan kode atau tes sesudahnya.
- **Lighthouse ponsel: kriteria "LCP tidak lebih buruk" TIDAK terpenuhi bila sampul unggahan admin berat.** Dengan sampul 198 KB, LCP replika mockup 1.577 -> 2.851 ms (skor 100 -> 96) dan kartu terpadat 921 -> 1.034 ms; dengan sampul 58 KB setara sebelum. Kursus tanpa video setara; CLS 0 di semua. Penyebab dan usulan: S12 (bagian 7 dan 11.6), butuh keputusan pemilik karena perbaikannya di `app/`.

## 1. Yang berubah

Berlaku **hanya bila `ProgramPage::preview()` tidak null** (video perkenalan admin, atau pelajaran video YouTube pertama bertanda Pratinjau). Tanpa video: tampilan tidak berubah sama sekali.

| Berkas | Perubahan |
|---|---|
| `resources/views/components/program/preview-player.blade.php` | BARU. Pemutar facade (`variant` = `hero` atau `card`); tidak merender apa pun bila `preview` null |
| `resources/views/courses/show.blade.php` | pemutar hero disisipkan di kolom kiri hero, di bawah subjudul dan di atas baris alumni |
| `resources/views/components/program/buy-card.blade.php` | tombol "Pratinjau Kelas" di bawah flyer dan poster di atas harga (tanpa flyer) dihapus; salinan ponsel pemutar disisipkan sesudah tombol Beli dan catatannya, sebelum flyer dan kartu promo |
| `resources/views/components/program/preview.blade.php` | DIHAPUS (modal `<dialog>`); satu-satunya pemakai (`buy-card`) sudah dibuang |
| `resources/js/program-page.js` | `initPreview` modal diganti facade: klik/Enter/Spasi membuat iframe di tempat |
| `resources/js/tracking.js` | `detail.title`, `metaTrackCustom`, `gtagPlain`, pemetaan `preview_play` |
| `public/build/*` | dibangun ulang (lihat bagian 6) |
| `tests/Feature/ProgramPreviewPlayerTest.php`, `ProgramPreviewScriptTest.php` | BARU (47 tes: 39 + 8) |
| `tests/Feature/ProgramFlyerViewTest.php` | dua tes lama diganti (bagian 4) |
| `docs/paket-e/harness-l14/` | harness Chromium mandiri (`e2e.cjs`, `seed.php`, `README.md`) |

### Perilaku

- **Desktop (lg ke atas, >= 1024 px):** pemutar 16:9 di kolom kiri hero, maksimal 680 px, sudut 18 px, bayangan lembut, jarak 28 px di atas dan 22 px di bawah (ke baris alumni). Kartu harga di kanan: flyer tetap di atas harga (E20, termasuk `--flyer-reserve`), tombol "Pratinjau Kelas" dihapus; tanpa flyer kartu langsung mulai dari harga. Kartu tetap sticky.
- **Ponsel (< 1024 px):** layar pertama tidak berubah (label, judul, harga, tombol Beli). Urutan setelah tombol Beli: **pemutar 16:9 selebar kartu, flyer (bila ada), kartu promo**. Bar beli melekat tidak berubah.
- **Facade:** awalnya hanya sampul + tombol play besar + label "Putar pratinjau kelas" (judul video di hero bila muat, dua baris, sebagai saudara tombol bukan isinya, lihat D13; di ponsel hanya label). Saat diklik atau Enter/Spasi, iframe `https://www.youtube-nocookie.com/embed/{id}?autoplay=1&rel=0&playsinline=1` dibuat **di kotak 16:9 yang sama**, tanpa modal. **Tidak ada permintaan ke YouTube sebelum klik**; hanya gambar sampul yang dimuat. Sampul = `preview_poster` unggahan admin atau thumbnail YouTube `hqdefault` (yang sudah ada), tanpa `loading="lazy"`.
- **Aksesibilitas:** tombol sungguhan (`<button type="button">`), `aria-label="Putar pratinjau kelas"` dan teks terlihat di dalam tombol persis sama (WCAG 2.5.3; axe: nol pelanggaran pada kedua salinan, sebelum dan sesudah klik), cincin fokus terlihat (`:focus-visible`): cincin putih 4 px dengan lapis gelap di bawahnya (terlihat pada sampul putih) dan, pada mode warna paksa (Windows High Contrast), kontur transparan 2 px di dalam tepi di atas pita Canvas 6 px; segitiga putar memakai `currentColor` (terbaca pada warna paksa); seluruh kotak 16:9 adalah target klik (kapsul label `min-h-[44px]`), iframe ber-`title="Pratinjau kelas"`, `allow="autoplay; encrypted-media; picture-in-picture; fullscreen"`, `allowfullscreen`; fokus pindah ke iframe sesudah diputar.
- **Pengukuran (U4):** saat diputar, **hanya bila persetujuan cookie sudah diberikan dan masih berlaku saat klik** (pengunjung yang menarik persetujuan di halaman yang sama lewat tautan "Cookie" lalu "Tolak" tidak mengirim apa pun; D15): GA4 `video_start` (`video_title` dipotong 100 karakter, `course_id`) lewat `gtag` yang ada, dan Meta Pixel kustom `PreviewPlay` (`content_ids` = id kursus). Tanpa `currency`/`value`/`items`, tanpa data pribadi, tanpa CAPI (server tidak tersentuh; ada tes yang menjaga `PreviewPlay`/`video_start` tidak muncul di `app/`).
- **Hanya ID video** yang sampai ke halaman (`^[A-Za-z0-9_-]{11}$`, divalidasi server dan diperiksa ulang di JS); tidak ada tautan atau isi pelajaran lain. Judul pelajaran pratinjau sudah tampil sebagai `alt` sebelumnya, jadi bukan kebocoran baru; kini di-escape Blade pada teks dan atribut `data-track-title`.

## 2. Keputusan desain (dan dasar ukurnya)

| ID | Keputusan | Alasan |
|---|---|---|
| D1 | **Dua salinan server-side** (hero `hidden lg:block`, kartu `lg:hidden`) dalam satu komponen, bukan satu elemen yang dipindah | Hero (di dalam blok marun) dan kartu (`<aside>` putih sticky) adalah saudara grid yang berbeda: satu elemen tidak bisa menjadi anak keduanya, `order`/grid hanya mengatur anak langsung, dan `display: contents` pada `<aside>` menghapus latar/bayangan/sticky kartu serta mematahkan tes E20. Memindahkan lewat JS menggeser tata letak setelah cat pertama (CLS 0,038 sampai 0,064 terukur di tahap desain); dua salinan CLS 0 dan benar tanpa JS. **Dipilih dan disebut untuk PR** (instruksi 2.2 meminta menyebutkan pilihannya) |
| D2 | Sampul = `<picture>`: `<source media="(min-width: 1024px)">` (hero) dan `<source media="not all and (min-width: 1024px)">` (kartu); `<img src>` cadangan = GIF 1x1 data URI | **Salinan yang tersembunyi tidak boleh memuat gambar atau iframe apa pun.** `display:none` tidak cukup: `<img src>` biasa tetap diminta walau tersembunyi. `media` saling melengkapi persis di setiap lebar, juga lebar pecahan (zoom); sintaks rentang `(width < 1024px)` tidak dikenal Safari < 16.4 (sampul hilang), `(max-width: 1023.98px)` menyisakan celah |
| D3 | Penanda lama `data-preview-open` + `data-video-id` dipertahankan; baru: `data-preview-hero`/`-card` (pembungkus), `data-preview-box` (kotak 16:9), `data-track="preview_play"`, `data-track-source`, `data-track-title` | tes lama `ProgramPageDesignDTest` dan `CourseProgramContentAdminTest` mengunci penanda lama dan tidak boleh diubah |
| D4 | Pelacakan lewat **atribut `data-track` + pengubah klik tunggal di `tracking.js`**, bukan `CustomEvent('program:track')` baru di `program-page.js` | `TrackingAuditFixesTest` mengunci larangan itu (satu-satunya pengubah klik ada di `tracking.js`, supaya tidak ada event ganda). Pola identik dengan `initiate_checkout` pada tombol beli. Pendengar klik facade dipasang **langsung pada tombol** supaya `stopPropagation()` untuk ID tidak sah mencegah event |
| D5 | Sampul eager di kedua salinan; hero tanpa `fetchpriority` | prioritas awal Low menjadi High tanpa beda LCP terukur (sama dengan temuan E20); `lazy` pada kartu ponsel justru lebih lambat (sampul sudah sebagian di layar pertama) |
| D6 | Modal `x-program.preview` dan `initPreview` modal dihapus | hero dirender untuk **semua** kursus, jadi tidak ada kasus "pratinjau tanpa hero" yang memerlukan modal |
| D7 | Saat layar melewati batas `lg` ketika sedang diputar, sampul salinan yang kini tersembunyi dikembalikan dan iframe-nya dibuang | tanpa itu, memutar tablet (potret ke lanskap) menyisakan iframe `display:none` yang suaranya terus berbunyi dan dua "pemutar aktif" |
| D8 | `ProgramPage.php` dan `ProgramFlyerReserveTest` tidak diubah | aturan keras; konstanta `+58` kini konservatif (usulan S1) |
| D9 | Judul video hanya di salinan hero (`line-clamp-2`), kartu hanya label | instruksi: "bila muat; di ponsel boleh hanya label" |
| D10 | Cincin fokus = elemen terpisah di atas gambar (`ring-4 ring-inset ring-white` + lapis gelap `shadow-[inset_0_0_0_7px_rgba(0,0,0,0.45)]`, `opacity-0 group-focus-visible:opacity-100`) | `ring` dan kontur (outline) pada `<button>` sendiri tertutup `<img>` (anak absolut) dan `overflow-hidden` memotong yang di luar tepi; lapis gelap menjaga kontras pada sampul putih (F5) |
| D13 | **Judul video hero adalah saudara tombol** di kotak 16:9 (`z-10`, `pointer-events-none`, mendahului tombol di DOM; kotak ber-`isolate` supaya `z-10` lokal), bukan isi tombol | Instruksi mewajibkan dua hal yang bertabrakan menurut WCAG 2.5.3 (axe `label-content-name-mismatch`, serious): `aria-label` persis "Putar pratinjau kelas" **dan** judul terlihat. Bila judul ada di dalam tombol, nama aksesibel tidak memuat teks yang terlihat; `aria-hidden` pada judul tidak menolong (diuji, axe mengabaikannya). Dengan judul di luar tombol, teks terlihat di dalam tombol = `aria-label`, judul tetap tampil dan dibaca sebagai teks halaman, dan klik pada judul tembus ke tombol. Pilihan lain yang ditimbang: (a) terima pelanggaran, (b) `aria-label` hero memuat judul (menyimpang dari "persis"), (c) buang judul (menyimpang dari "tampilkan judul bila muat") |
| D14 | **Fokus pada mode warna paksa:** kontur transparan 2 px di dalam tepi dipasang pada elemen cincin (bukan pada `<button>`), di atas pita `Canvas` 6 px (`forced-colors:border-[color:Canvas]`) | Mode warna paksa menghapus `box-shadow`, sehingga cincin hilang. Saran tinjauan (`outline-offset` negatif pada tombol) **tidak cukup**: terukur di Chromium, piksel di empat sisi identik sebelum dan sesudah fokus, karena kontur tombol di dalam tepi tertutup `<img>` dan di luar tepi terpotong `overflow-hidden`. Kontur pada elemen di atas gambar terlihat nyata (selisih piksel di keempat sisi), dan pita Canvas menjamin kontras pada sampul apa pun (warna kontur emulasi Chromium berupa biru tua, tidak terlihat pada sampul biru tua tanpa pita) |
| D15 | Guard persetujuan `readConsent() === 'granted'` hanya pada `metaTrackCustom` dan `gtagPlain` (event baru L-14), bukan pada `metaTrack`/`gtagEvent` | Butir 4 instruksi (HANYA bila persetujuan sudah diberikan) berlaku untuk event baru. Event lama (`InitiateCheckout` dll.) memakai guard `metaLoaded`/`googleLoaded` sejak sebelum L-14 dan punya tes yang mengunci bentuknya; mengubahnya di luar cakupan (usulan S11) |
| D16 | URL sampul di `srcset` mengodekan spasi dan koma (`%20`, `%2C`) | `srcset` memisahkan kandidat dengan koma dan deskriptor dengan spasi; jalur config yang diketik developer boleh memuat keduanya (unggahan admin tidak terdampak: nama berkas berupa hash). Escape HTML tetap `{{ }}` (tanda kutip) |
| D12 | Pemutar dirender untuk semua pengunjung selama `preview()` tidak null (termasuk peserta terdaftar, kursus gratis, `contactAdmin`) | instruksi: "berlaku hanya bila preview() tidak null"; perilaku lama juga untuk semua pengunjung; tanpa percabangan baru (usulan S5) |

Penyimpangan dari rancangan (`DESAIN.md`) pada komit pertama: **tidak ada** pada perilaku atau markup. Tambahan pelaksana: tes bundel hasil build (bagian 5), skenario pixel nyata di harness, dan komentar `buy-card` yang menjelaskan bahwa `flyerReserve` kini konservatif. **Setelah tinjauan (bagian 10) ada dua penyimpangan markup yang disengaja dan terukur:** judul hero menjadi saudara tombol (D13) dan kontur fokus mode warna paksa pada elemen cincin (D14); geometri tidak berubah (judul tetap di posisi yang sama).

### Perubahan tampilan yang disengaja di luar "layar pertama"

- **Kursus ber-video TANPA flyer di ponsel berubah** (membaik): sebelumnya poster + tombol di atas harga mendorong harga ke y576 dan tombol Beli ke y727-783 (di 360x740 tombol Beli **tidak** terlihat tanpa scroll); sekarang harga y374-414 dan tombol Beli y525-581 (di 360x740 terlihat), sama dengan kursus tanpa video. Kartu desktop tanpa flyer juga lebih pendek (harga y362 menjadi y145). Ini sejalan U2, tetapi bukan "tidak berubah".
- **Elemen LCP ponsel berpindah** dari flyer (berkas milik sendiri) ke sampul pemutar, karena pemutar kini lebih awal di layar pertama. Lihat bagian 7 (risiko).

## 3. Usulan (belum diputuskan; bawaan paling konservatif dipakai)

| ID | Usulan | Bawaan | Cara membalik |
|---|---|---|---|
| S1 | Hapus `+58` (tombol pratinjau) dari `ProgramPage::flyerReserve` | **tidak diubah** | buang blok `preview !== null` di `flyerReserve`; ubah `ProgramFlyerReserveTest` (428 -> 370, 1091 -> 1033) dan docblock. Akibat bawaan: pada kursus bervideo `--flyer-reserve` terlalu besar 58 px, jadi flyer **paling banyak 58 px lebih pendek** dari yang muat pada layar pendek (1280x720: 249 px, bisa 307; 1366x768: 297 px, bisa 355); di 1440x900 tanpa efek (batas 420 px atau tinggi alami flyer lebih dulu). Aman: kartu sticky lebih longgar, tidak ada yang meluap. Docblock `flyerReserve` yang menyebut tombol pratinjau menjadi usang (file tidak boleh disentuh) |
| S2 | `<link rel="preconnect" href="https://i.ytimg.com">` hanya bila sampul = `i.ytimg.com` | tidak dipasang | `@push('head')` bersyarat di `show.blade.php`; JANGAN tak bersyarat (`test_poster_dari_config_dipakai_bila_berkasnya_ada` melarang `ytimg.com` di HTML saat sampul unggahan). Tidak terukur di sandbox, dan membuka koneksi ke Google saat halaman dibuka |
| S3 | Salinan kartu memakai `mqdefault.jpg` (320x180, tanpa pita hitam, ±10 KB) untuk sampul YouTube; hero tetap `hqdefault` | tidak (instruksi: `hqdefault` yang sudah ada) | turunkan URL di view hanya bila berawalan `https://i.ytimg.com/vi/` |
| S4 | Sembunyikan judul overlay bila sampul = unggahan admin (sampul 16:9 yang menarik biasanya sudah memuat judul besar, sehingga judul overlay bisa menumpuk) | judul tetap tampil | kondisi `str_starts_with($preview['poster'], 'https://i.ytimg.com/')` pada elemen judul. **Layak diputuskan pemilik**: terlihat pada fixture, judul overlay menimpa teks yang sudah ada di sampul |
| S5 | Sembunyikan pemutar bagi peserta yang sudah terdaftar | tampil untuk semua | `@unless ($page->enrolled)` pada dua pemanggilan komponen |
| S6 | `fetchpriority="high"` pada sampul hero | tidak dipasang | tambah atribut bila `$hero` |
| S7 | Sampul YouTube diminta sebelum persetujuan cookie (IP pengunjung sampai ke Google saat halaman dibuka), kini pada semua kursus bervideo (dulu hanya yang tanpa flyer) | dipertahankan (sesuai instruksi) | wajibkan unggah `preview_poster` atau salin thumbnail ke penyimpanan sendiri saat admin menandai pratinjau. Iframe/YouTube tetap 0 permintaan sebelum klik |
| S8 | Tautan cadangan tanpa JS (`<a href="https://youtu.be/ID" target="_blank" rel="noopener">` di sekitar sampul) | tanpa cadangan (sama dengan modal lama: butuh JS) | bungkus sampul dan `preventDefault` di JS |
| S9 | `hqdefault` (480 px) diregangkan ke 680 px, lembek di layar retina | tidak diubah; catatan konten: unggah `preview_poster` 16:9 960x540 dan <= 100 KB | `sddefault`/`maxresdefault` tidak selalu ada (404) dan butuh cadangan `onerror`: rumit, tidak disarankan |
| S10 | Layout program memuat Google Fonts (`fonts.googleapis.com`) saat halaman dibuka, sebelum persetujuan cookie. **Sudah begitu sebelum L-14**, tanpa kaitan dengan pemutar; ditemukan saat harness menghitung permintaan ke Google | tidak diubah (di luar cakupan) | host font sengaja dikecualikan dari hitungan "nol permintaan ke Google" di harness; bila pemilik ingin nol permintaan ke Google sebelum persetujuan, font harus disajikan dari server sendiri |
| S11 | Perluas guard persetujuan saat ini (`readConsent() === 'granted'`) ke semua event lama (`metaTrack`, `gtagEvent`: `InitiateCheckout`, `AddPaymentInfo`, `Contact`, `begin_checkout`) | **tidak diubah** (hanya event baru L-14, D15) | tambahkan syarat yang sama di dua pembantu itu; periksa `TrackingAuditFixesTest`, `MetaTrackingTest`, `GoogleTrackingTest` yang mengunci bentuknya. Bukan temuan baru L-14: tinjauan memastikan `InitiateCheckout` terkirim pada keadaan yang sama sebelum L-14 |
| S12 | **(dari temuan major Z1; butuh keputusan pemilik)** Bobot sampul unggahan admin: buat salinan WebP diperkecil (mis. 960 px, <= 60 KB) untuk `preview_poster` saat unggah, seperti `FlyerOptimizer` untuk flyer; atau batasi ukuran dan beri panduan di admin (sampul 16:9 <= 60 sampai 100 KB) | **tidak diubah** (butuh perubahan di `app/`: `CourseProgramContent`/`ProgramUploads`, dilarang di tahap ini). Akibat: kriteria "LCP ponsel tidak lebih buruk" terpenuhi hanya untuk sampul ringan (bagian 7) | tambah optimasi gambar pada unggah `preview_poster` (pola `FlyerOptimizer`), lalu `ProgramPage::resolvePreview()` memakai salinan itu. Perbaikan murni-view tidak ampuh: `loading="lazy"` tidak menolong karena sampul kartu sudah sebagian terlihat di layar pertama, `fetchpriority` tidak menolong karena jeda muat sudah 23 sampai 52 ms |
| S13 | Teks bantuan admin "Video perkenalan" masih berbunyi "menjadi video di kartu beli ..." (`resources/views/livewire/admin/course-program-content.blade.php:212`); setelah L-14 video tampil di hero, bukan di kartu beli desktop | **tidak diubah** (berkas admin di luar jalur yang diizinkan L-14) | PR kecil terpisah, mis. "Bila diisi, menjadi video pratinjau di halaman program (menggantikan pelajaran pratinjau). Video dimuat hanya saat diklik." Tidak ada tes yang mengunci kalimat itu |
| S14 | `App\Support\YouTube::id()` memakai regex `/^[A-Za-z0-9_-]{11}$/` tanpa modifier `D`, sehingga ID berakhiran newline (mis. `watch?v=AbCdEfGhIjK%0A`) lolos; halaman merender tombol dengan `data-video-id` berisi newline, JS (yang memeriksa ulang dengan regex berjangkar) menolaknya diam-diam, jadi sampul tampil tetapi klik tidak memutar | **tidak diubah** (`app/Support/` dilarang; ditemukan audit mutasi, bukan bagian diff L-14; hanya dapat dipicu isi tautan dari admin atau pengajar, risiko rendah) | pakai `\z` atau modifier `D` di `YouTube::id()`; pola yang sama sudah diperbaiki di L-13b (N6, id kategori berakhiran newline) |

Catatan konten untuk admin (bukan developer): saat ini baru *Professional Trainer* yang punya video pratinjau. Kursus lain menampilkan pemutar setelah admin menandai satu pelajaran video YouTube sebagai Pratinjau atau mengisi "Video perkenalan". **Sampul 16:9 <= 60 sampai 100 KB (mis. 960x540, WebP atau JPG terkompresi) sangat disarankan**: LCP ponsel kini ditentukan bobot sampul (bagian 7: sampul 50 KB setara sebelum, 198 KB memperburuk LCP 1,6 s menjadi 2,8 s).

## 4. Tes lama yang diubah (didaftar satu per satu)

Aturan: tes lama tidak boleh diubah kecuali yang mengunci "tombol pratinjau di bawah flyer" atau "poster pratinjau di kartu". Hanya **dua** tes, keduanya di `tests/Feature/ProgramFlyerViewTest.php`; diganti **minimal dan tidak lebih lemah** (asersi pengganti setara atau lebih ketat). Jumlah tes di berkas itu tetap 17. Berkas lain di `tests/` hanya **ditambah** (`git diff --name-status 826df75...HEAD -- tests`: 1 M, 2 A).

1. `test_tombol_pratinjau_di_bawah_flyer_dan_tidak_menimpanya` -> **`test_blok_flyer_tidak_lagi_memuat_tombol_pratinjau_dan_pemutar_ada_di_hero_dan_kartu_ponsel`**. Alasan: tes lama mengunci tombol "Pratinjau Kelas" sebagai anak langsung blok flyer, tepat satu `[data-preview-open]`, `data-preview-dialog` dan `data-preview-stage`; semua itu justru yang dihapus L-14 (terbukti: `assertCount(1, //*[@data-preview-open])` mendapat 2). Pengganti: flyer tetap ada; blok flyer hanya berisi satu anak (tautan flyer) tanpa `[data-preview-open|hero|card]`; teks "Pratinjau Kelas" tidak ada di halaman; tepat satu `[data-preview-hero]` di luar kartu (kelas `hidden lg:block`) dan satu `[data-preview-card]` di kartu (`lg:hidden`); dua tombol `<button>` ber-`data-video-id` = ID; tanpa `<iframe`, `<dialog`, dan penanda modal.
2. `test_tanpa_flyer_pratinjau_tetap_poster_dan_tombol_di_atas_seperti_e6` -> **`test_tanpa_flyer_kartu_mulai_dari_harga_dan_pemutar_pindah_ke_hero_dan_sesudah_catatan_beli`**. Alasan: tes lama mengunci "poster pratinjau di kartu, di atas harga" (E6), yang dihapus L-14. Tes itu sebenarnya tidak patah, tetapi lulus **kebetulan** (tombol hero kini lebih awal di DOM daripada `data-price`) dan namanya menyesatkan. Pengganti: tanpa `[data-flyer-block]`; anak pertama kartu memuat `[data-price]` tanpa gambar atau tombol pratinjau di atasnya; pemutar hero ada di luar kartu, pemutar kartu SESUDAH `[data-buy-note]`; sampul `hqdefault` hanya di `<source srcset>` (dua kali), bukan `<img src>`.

Semua tes lama lain tidak diubah dan lulus, termasuk yang paling berisiko: `ProgramFlyerReserveTest` (370+58, 1091), `ProgramPageDesignDTest` (`data-preview-open`, `data-video-id`, `ytimg.com` tidak ada saat sampul unggahan), `CourseProgramContentAdminTest`, `TrackingAuditFixesTest`, `GoogleTrackingTest`, `MetaTrackingTest`, `ProgramPageAuditFixesTest`.

## 5. Tes dan harness

- `ProgramPreviewPlayerTest` (39 kasus): video + flyer (pemutar di hero, flyer di kartu tanpa "Pratinjau Kelas", tanpa iframe dan modal); video tanpa flyer (kartu mulai dari harga); **tanpa video** (empat kasus, dengan dan tanpa flyer: tidak ada pemutar, `<picture>`, `<source>`, atau jejak YouTube; susunan anak kartu seperti sebelum L-14); video perkenalan admin menang atas pelajaran Pratinjau; peserta terdaftar, kursus gratis, dan `contactAdmin` tetap benar; hanya ID video yang sampai ke halaman; salinan tersembunyi hanya GIF data URI dan URL sampul hanya di `source/@srcset`; **tepat satu `<source>` cocok pada 13 lebar layar** (320 sampai 1920, termasuk 1023,98 dan 1024,02); tanpa `loading="lazy"`/`fetchpriority`; judul ber-HTML ter-escape (teks dan atribut); urutan DOM ponsel (tombol Beli, catatan, pemutar, flyer, kartu promo) dan hero (judul, subjudul, pemutar, alumni); tombol sungguhan, `aria-label`, target besar, cincin fokus; sampul unggahan admin vs `hqdefault`; komponen modal lama sudah tiada. **Tambahan tindak lanjut:** URL sampul berisi tanda kutip di-escape di `srcset` (audit mutasi M21); spasi dan koma dikodekan (R-H2); teks terlihat di dalam tombol = `aria-label` dan judul di luar tombol, tembus klik, mendahului tombol (F3); cincin fokus dua lapis dengan kontur untuk warna paksa dan cincin SESUDAH `<picture>` (F2, F5); segitiga putar `currentColor` (F2). Tes yang menulis ke `public/` memakai pembantu `putPublicFile()` + `tearDown()` yang memulihkan berkas asli developer dan membuang direktori yang dibuatnya, juga saat gagal (R-H5).
- `ProgramPreviewScriptTest` (8 tes): sumber `program-page.js` (regex ID, URL nocookie, `allow`, `focus`, `stopPropagation`, tanpa modal, tanpa `CustomEvent`, tanpa kelas `border-0`), sumber `tracking.js` (pemetaan tanpa `currency/value/items`, guard `metaLoaded`/`googleLoaded` **dan `readConsent() === 'granted'`** (F1), `trackCustom` dan `gtag('event')` polos hanya di dua pembantu, tanpa jaringan baru), bundel hasil build (`manifest.json` -> `PreviewPlay`, `video_start`, `youtube-nocookie.com/embed`, **guard persetujuan pada bundel yang di-commit**, kelas CSS pemutar termasuk `z-10`, `isolate`, kontur fokus, pita `Canvas`, lapis gelap; isi `public/build/assets` sama dengan manifest), dan `app/` tidak memuat `PreviewPlay`/`video_start`.

<details>
<summary>Tabel tes baru: 24 metode di <code>ProgramPreviewPlayerTest</code> (39 kasus dengan data provider) dan 8 di <code>ProgramPreviewScriptTest</code> (47 kasus seluruhnya)</summary>

| Berkas (baru) | Metode |
|---|---|
| `ProgramPreviewPlayerTest` | `test_video_dan_flyer_hero_memuat_pemutar_kartu_memuat_flyer_tanpa_tombol_pratinjau_kelas_dan_tanpa_iframe` |
| `ProgramPreviewPlayerTest` | `test_video_tanpa_flyer_hero_memuat_pemutar_dan_kartu_mulai_dari_harga` |
| `ProgramPreviewPlayerTest` | `test_tanpa_video_pratinjau_tidak_ada_pemutar_dan_kartu_serta_flyer_sama_dengan_sebelum` |
| `ProgramPreviewPlayerTest` | `test_video_perkenalan_admin_menang_atas_pelajaran_bertanda_pratinjau` |
| `ProgramPreviewPlayerTest` | `test_peserta_terdaftar_tetap_melihat_pemutar_sesudah_tombol_lanjutkan_belajar` |
| `ProgramPreviewPlayerTest` | `test_kursus_gratis_tetap_memuat_pemutar_sesudah_tombol_bergabung_gratis` |
| `ProgramPreviewPlayerTest` | `test_peserta_akses_habis_pada_kursus_tak_dapat_diperpanjang_melihat_hubungi_admin_dan_pemutar` |
| `ProgramPreviewPlayerTest` | `test_hanya_id_video_pratinjau_yang_sampai_ke_halaman_tanpa_tautan_atau_isi_pelajaran_lain` |
| `ProgramPreviewPlayerTest` | `test_salinan_tersembunyi_tanpa_sumber_gambar_nyata_url_sampul_hanya_di_source_srcset` |
| `ProgramPreviewPlayerTest` | `test_di_setiap_lebar_layar_tepat_satu_sampul_yang_diminta` |
| `ProgramPreviewPlayerTest` | `test_sampul_tanpa_loading_lazy_dan_tanpa_fetchpriority_di_kedua_salinan` |
| `ProgramPreviewPlayerTest` | `test_judul_pelajaran_berisi_html_di_escape_pada_teks_dan_atribut_dan_judul_panjang_tidak_merusak_markup` |
| `ProgramPreviewPlayerTest` | `test_judul_hanya_di_salinan_hero_dan_salinan_kartu_hanya_label` |
| `ProgramPreviewPlayerTest` | `test_urutan_dom_ponsel_tombol_beli_pemutar_flyer_lalu_kartu_promo` |
| `ProgramPreviewPlayerTest` | `test_urutan_hero_judul_subjudul_pemutar_lalu_baris_alumni` |
| `ProgramPreviewPlayerTest` | `test_tombol_sungguhan_berlabel_dengan_penanda_stabil_target_besar_dan_cincin_fokus` |
| `ProgramPreviewPlayerTest` | `test_sampul_unggahan_admin_dipakai_di_srcset_dan_tanpa_poster_memakai_hqdefault` |
| `ProgramPreviewPlayerTest` | `test_url_sampul_unggahan_berisi_tanda_kutip_di_escape_di_srcset_dan_tidak_menyuntik_atribut` |
| `ProgramPreviewPlayerTest` | `test_url_sampul_dengan_spasi_dan_koma_dikodekan_agar_srcset_tidak_terpotong` |
| `ProgramPreviewPlayerTest` | `test_teks_terlihat_di_dalam_tombol_sama_dengan_aria_label_dan_judul_ada_di_luar_tombol` |
| `ProgramPreviewPlayerTest` | `test_fokus_keyboard_terlihat_juga_pada_mode_warna_paksa_dan_pada_sampul_terang` |
| `ProgramPreviewPlayerTest` | `test_segitiga_putar_mengikuti_warna_teks_agar_terbaca_pada_mode_warna_paksa` |
| `ProgramPreviewPlayerTest` | `test_komponen_modal_lama_dihapus_dan_tidak_dipakai_lagi` |
| `ProgramPreviewPlayerTest` | `test_komponen_tidak_merender_apa_pun_tanpa_data_pratinjau` |
| `ProgramPreviewScriptTest` | `test_program_page_js_memutar_di_tempat_dengan_validasi_id_dan_tanpa_modal` |
| `ProgramPreviewScriptTest` | `test_program_page_js_tanpa_modal_dan_tanpa_pemancar_event_dan_tetap_memuat_fungsi_lain` |
| `ProgramPreviewScriptTest` | `test_tracking_js_memetakan_preview_play_ke_previewplay_dan_video_start_tanpa_data_ecommerce` |
| `ProgramPreviewScriptTest` | `test_tracking_js_pengubah_klik_tetap_satu_dan_hanya_menambah_judul_dan_tanpa_jaringan_baru` |
| `ProgramPreviewScriptTest` | `test_bundel_hasil_build_memuat_facade_dan_pelacakan_pratinjau_tanpa_sisa_modal` |
| `ProgramPreviewScriptTest` | `test_bundel_css_memuat_kelas_pemutar_yang_baru` |
| `ProgramPreviewScriptTest` | `test_manifest_menunjuk_berkas_yang_ada_dan_tidak_ada_berkas_berhash_yatim` |
| `ProgramPreviewScriptTest` | `test_server_tidak_mengirim_previewplay_atau_video_start_tanpa_capi` |

Tes lama yang diubah hanya dua, keduanya di `ProgramFlyerViewTest` (bagian 4).

</details>

- **Hasil akhir:** suite penuh **6.320 lulus (64.395 asersi) di MariaDB 10.11 dan 6.320 lulus (64.395 asersi) di MySQL 8.0.46, 0 gagal, 0 dilewati**, dijalankan pada komit `31b66e1` (kode, tes, dan bundel final; komit sesudahnya hanya dokumen). Baseline `826df75`: 6.273 lulus (63.009 asersi) di kedua DB; 6.273 + 47 tes baru = 6.320: tercapai. (Angka terarah di draf sebelumnya, 1.385 lulus, sudah digantikan angka suite penuh.)
- **Harness Chromium** `docs/paket-e/harness-l14/e2e.cjs` (mandiri; lihat README di sana): **95 asersi lulus dengan konfigurasi pelacakan dan axe (`AXE_JS`), 91 tanpa axe, 86 tanpa pelacakan dengan axe (82 tanpa keduanya), 0 gagal** (+2 asersi bila argumen kedua `BASE_PLAIN` diberikan: 97; diulang dan ditempel di bagian 11.5). Mencakup: nol permintaan ke YouTube/Google/Meta sebelum klik; satu sampul nyata per viewport (1440, 1024, 1023, 390: `currentSrc` salinan tersembunyi = GIF data URI, tepat satu permintaan sampul); klik, Enter, dan Spasi membuat iframe di kotak 16:9 yang sama (680x383 hero) tanpa modal, fokus pindah ke iframe, tanpa lonjakan ukuran; `aria-label` dan cincin fokus saat Tab; layar pertama ponsel dan urutan Beli -> pemutar -> flyer; harga dan Beli terlihat di 1440x900; CLS 0; event: belum memilih dan ditolak = 0, disetujui (cookie) = `PreviewPlay` {content_ids} dan `video_start` {video_title, course_id} tepat sekali tanpa `currency/value/items`, judul 150 karakter dipotong 100, **persetujuan ditarik di halaman yang sama = 0 event, Tolak lalu Setuju lagi = event sekali**, banner Setuju lalu putar, klik ganda, enam bentuk ID video tidak sah, pixel nyata tanpa perekam; ubah ukuran jendela setelah diputar (satu pemutar aktif, tanpa unduh ulang sampul, juga 900 <-> 1100 px); **kelompok J: label dalam nama, judul tembus klik, fokus keyboard pada mode warna paksa diukur lewat piksel (empat sisi), cincin dua lapis, iframe tanpa border, axe-core**; kursus tanpa video tidak berubah; 0 galat konsol aplikasi. Dijalankan terhadap kursus fixture A (kartu terpadat), A2 (replika mockup), dan B (sampul `i.ytimg.com`, tanpa flyer) pada tahap sebelumnya: semuanya lulus (68 asersi saat itu). Pada kode **sebelum** L-14 harness gagal (tidak ada pemutar hero), dan asersi tindak lanjut dijalankan lebih dulu pada kode sebelum perbaikan: 13 gagal bersih, 0 gagal sesudahnya. **Tahap Bukti memperkuat satu asersi harness (J2, fokus mode warna paksa):** dengan sampul unggahan fixture A dan A2 (198 KB, gelap bertekstur) asersi lama gagal palsu (satu titik 3 px dari tepi kebetulan bernada sama dengan garis kontur; selisih 35 dan 57 dari ambang 150, padahal cincin jelas terlihat pada tangkapan); kini tiap sisi dinilai dari selisih terbesar pada piksel ke-1, ke-3, dan ke-5, dan mutan (cincin dibuat tak terlihat) tetap digagalkan (selisih 0 di keempat sisi). Bagian 11.5.
- Catatan metode: Google, YouTube, dan Meta tidak terjangkau dari sandbox; semuanya dipalsukan lewat `page.route`, dan `fbq` diganti perekam (`addInitScript`) agar `fbevents.js` tidak diunduh. Salinan aplikasi untuk peninjau atau verifikator jangan dibuat dengan `git archive`: `.gitattributes` memuat `/.github export-ignore`, sehingga `FmsL7cDocsTest` ("batas waktu job tes ci ...") gagal palsu karena `.github/workflows/tests.yml` tidak ada; salin juga `.github` (R-H6, bukan cacat PR).

## 6. Build `public/build` dan audit CSS

Hosting tanpa Node memakai `public/build` yang di-commit. Prosedur: kosongkan `storage/framework/views/*.php` (Tailwind ikut memindainya), pastikan `node_modules` ada, `npm run build`. **Build kedua dari keadaan bersih menghasilkan berkas identik** (hash sama), jadi job CI `build-check` akan sinkron.

| Berkas | Sebelum (`826df75`) | Sesudah |
|---|---|---|
| CSS | `app-BGFfTOuf.css` 167.335 B | `app-BKsuXD4n.css` 168.278 B |
| `program-page` | `program-page-B14JSYRy.js` 2.529 B | `program-page-Bso76M32.js` 2.673 B |
| `tracking` | `tracking-CQO8Vtr1.js` 3.805 B | `tracking-DD0q_lV5.js` 4.241 B |

Berkas di atas adalah hasil akhir setelah tindak lanjut tinjauan (build sebelumnya: `app-_tCiXosV.css`, `program-page-DiX5CyA7.js`, `tracking-BRwk6G0D.js`; diganti pada komit build tindak lanjut, build kedua dari keadaan bersih tetap identik).

**Selisih selektor CSS terhadap `826df75`: +32 dan -41** (dihitung ulang dengan `postcss`, selektor dibedakan menurut konteks at-rule: 2.063 -> 2.054; sebelum tindak lanjut +24 dan -41). Audit memakai `postcss` pada kedua berkas, lalu `grep` setiap kelas yang hilang di `resources/`, `app/`, `routes/`, `config/`, dan view paginasi vendor yang dipindai Tailwind (455 berkas), diulang pada build akhir: **0 pemakai untuk 41 dari 41 kelas**. Kontrol positif: regex yang sama menemukan ke-20 kelas modal pada `preview.blade.php` lama.

- **+24 milik pemutar:** `.bottom-3 .left-5 .mb-[22px] .mt-7 .h-[84px] .w-[84px] .max-w-[680px] .rounded-[inherit] .bg-[#1A0D0E] .bg-[#C80F2E] .bg-black/55 .from-black/55 .via-black/10 .to-black/55 .leading-[1.2]`, tiga `shadow-[...]`, `.ring .ring-4 .ring-inset .ring-white`, `[text-shadow:...]`, `.group-focus-visible:opacity-100`.
- **+8 dari tindak lanjut tinjauan:** `.isolate` (D13), `shadow-[inset_0_0_0_7px_rgba(0,0,0,0.45)]` (F5), empat utilitas kontur fokus `group-focus-visible:{outline, outline-2, -outline-offset-4, outline-transparent}` dan dua aturan `@media (forced-colors: active)` (`border-[6px]`, `border-[color:Canvas]`) (F2, D14). Catatan: kata "outline" polos di komentar Blade ikut dipindai Tailwind dan menghasilkan utilitas `.outline` yang tidak dipakai; komentar diganti "kontur" (kata "ring" polos di komentar menghasilkan `.ring` yang sama sejak build pertama).
- **-20 milik modal yang dihapus:** `-top-12 bottom-2.5 left-2.5 m-auto h-[26px] w-[26px] w-[min(92vw,900px)] min-w-[44px] overflow-visible bg-[#2B3A4F] bg-transparent pl-1.5 pr-3 backdrop:bg-black/70 lg:bottom-3 lg:left-3 lg:h-7 lg:w-7 lg:py-2 lg:pr-3.5`.
- **-21 yang sudah hilang pada build bersih dari `826df75` tanpa perubahan apa pun** (bukan akibat L-14): view yang dihapus L-13b (`admin/users/*`, `profile/partials/delete-user-form`) tidak lagi dipindai. `mr-4`, `w-3/4`, `border-green-400`, `border-red-100`, `border-red-300`, `text-red-600/70`, `focus:border-red-400`, `focus:ring-red-300`, dan 13 varian `dark:*` (`dark:border-{amber-700,green-600,red-800,red-900}`, `dark:bg-{amber-900/20,green-900/20,red-800,red-900/30}`, `dark:text-{amber-300,red-300,red-400/70}`, `dark:hover:bg-{gray-600,red-900/30}`). Itu benar dan diharapkan; kelas lama **tidak** dipaksa kembali.

## 7. Terukur pada kode akhir (Chromium, sandbox)

Fixture bersama (`professional-trainer-mockup` meniru produksi; huruf asli). "Beli" = bawah tombol "Beli Kelas Sekarang"; sisa = tinggi layar - bawah tombol.

| Kursus, viewport | Harga sebelum -> sesudah | Beli sebelum -> sesudah | Sisa sebelum -> sesudah |
|---|---|---|---|
| **A2** (mockup), **1440x900** | y577-628 -> y519-570 | y744-802 -> **y686-744** | 98 -> **156** |
| A2, 1366x768 | y514-565 -> y456-507 | y681-739 -> y623-681 | 29 -> 87 |
| A2, 1280x720 | y466-517 -> y408-459 | y633-691 -> y575-633 | 29 -> 87 |
| A2, 1024x768 | y514-565 -> y456-507 | y681-739 -> y623-681 | 29 -> 87 |
| A (kartu terpadat), 1440x900 | y377-428 -> y319-370 | y613-671 -> y555-613 | 229 -> 287 |
| A3 (flyer potret), 1440x900 | y637-688 -> y579-630 | y804-862 -> y746-804 | 38 -> 96 |
| B (video, tanpa flyer), 1440x900 | y362-412 -> y145-196 | y528-586 -> y312-370 | 314 -> 530 |
| C1/C2 (tanpa video), semua viewport | tidak berubah | tidak berubah | tidak berubah |

- **Desktop 1440x900 (A2):** pemutar y424-807, 680 x 382,5 (mockup: y424-807); jarak ke subjudul 28 px, ke baris alumni 22 px; bawah kartu y892 (mockup: 892). Harga dan tombol Beli terlihat tanpa scroll di 1440x900, 1366x768, 1280x720, dan 1024x768 untuk A, A2, A3, B, C1, C2. Di desktop kartu tidak pernah lebih tinggi dari sebelumnya (menyusut 58 px pada kursus ber-flyer karena tombol pratinjau hilang), jadi syarat 1440x900 tidak mungkin memburuk.
- **Ponsel 390x844 (A2):** judul, harga y374-414, dan Beli y525-581 **persis sama** dengan sebelum; pemutar y715-905 (338x190) mengambil tempat flyer, flyer mulai y917 (sebelumnya y715, dan tombol "Pratinjau Kelas" di bawahnya y1065-1111). Tablet 768x1024: pemutar y633-865 (412x232) sesudah tombol Beli, flyer y877 (sebelumnya y633).
- **Jaringan:** sebelum klik 0 permintaan ke YouTube/Google/Meta; satu permintaan sampul di 1440, 1024, 1023, dan 390 (harness: salinan tersembunyi `currentSrc` = GIF data URI; di tahap desain, `<img src>` biasa di dua salinan dengan URL berbeda memberi dua permintaan); sesudah klik satu permintaan `youtube-nocookie.com/embed/ID?autoplay=1&rel=0&playsinline=1`.
- **CLS 0** (dua salinan server-side; pemindahan lewat JS di tahap desain: 0,038 sampai 0,064).

### Risiko yang diketahui (hasil ukur tinjauan, Lighthouse 13.9.1, throttling simulasi, berselang-seling sebelum/sesudah, host luar diblokir)

Angka Lighthouse sandbox bersifat **perbandingan** (mesin yang sama, server yang sama), bukan angka produksi; rentang run dilaporkan karena mesin berbagi CPU. **LCP dengan `i.ytimg.com` sungguhan tidak dapat diverifikasi di sandbox (unverified).**

- **Z1 (major, belum selesai; usulan S12): LCP ponsel bergantung pada bobot sampul.** Elemen LCP berpindah dari flyer (WebP 800 px yang sudah dioptimalkan `FlyerOptimizer`) ke sampul unggahan admin yang tidak dioptimalkan. Kursus A2 (flyer 43,7 KB + sampul unggahan JPG 197,9 KB, meniru mockup): LCP median **1.577 ms sebelum (rentang 1.575 sampai 1.955) -> 2.776 ms sesudah (2.776 sampai 2.778)**, skor 100 -> 96, bobot halaman 255 -> 452 KiB; rentang tidak tumpang tindih dan hasilnya deterministik (+/-1 ms), jadi bukan derau. 2.776 ms juga melewati batas "baik" 2,5 detik. Kontrol bobot: A2 dengan sampul 50 KB LCP median 1.658 ms (setara sebelum dalam derau); kursus B (video tanpa flyer, sampul 50 KB) 1.426 -> 1.426 ms; kursus E (sampul 17 KB) 1.127 -> 1.126 ms. CLS 0 di semuanya. Angka tahap desain konsisten (1.576 -> 2.853 ms dengan sampul 198 KB; 1.335 ms dengan 10,7 KB). **Kesimpulan jujur: kriteria instruksi butir 5.8 ("LCP tidak lebih buruk") terpenuhi hanya untuk sampul ringan (<= ~50 KB); sampul berat memperburuk LCP ponsel.** Perbaikannya ada di `app/` (optimasi gambar saat unggah, atau panduan ukuran), jadi tidak dikerjakan di PR ini; mitigasi sementara: catatan konten (sampul 16:9 <= 60 sampai 100 KB, S9). Perbaikan murni-view tidak ampuh (lihat S12). Lighthouse tahap Bukti harus memakai sampul realistis (bukan hanya 10 KB). **Tahap Bukti mengulanginya dengan sampul 198 KB dan 58 KB (bagian 11.6): A2 1.577 -> 2.851 ms (skor 100 -> 96; dengan sampul 58 KB 1.728 ms, rentang tumpang tindih dengan sebelum), kartu terpadat A 921 -> 1.034 ms (58 KB: 930 ms). Temuan Z1 dikonfirmasi; tetap S12.**
- **Z2 (LCP desktop berpindah ke sampul 680x382 dan secara numerik lebih lambat).** Lighthouse desktop, 5 run: A2 LCP median 440 ms (elemen flyer) -> 581 ms (elemen sampul), skor 100 sebelum dan sesudah; B (video tanpa flyer, sampul 50 KB) 230 ms (h1) -> 420 ms (sampul). Selisih absolut kecil dan jauh di bawah ambang "baik", tetapi **lebih buruk daripada sebelum**; konsekuensi desain (gambar 16:9 besar di layar pertama). Pengungkitnya sama: bobot sampul.
- **Z3 (sampul kartu ponsel diunduh penuh walau hampir seluruhnya di bawah lipatan).** Kursus A (kartu terpadat) 390x844: sampul kartu mulai y782 (hanya ~41 sampai 62 px terlihat), tetap diunduh eager bersama flyer; bobot 263 -> 460 KiB (+197 KiB). LCP A tidak terpengaruh (10 run: median 924 ms [918-1.067] sebelum, 941 ms [922-1.055] sesudah, elemen LCP tetap subjudul), CLS 0, TBT 43 vs 41 ms, skor 100. Jadi beban data seluler, bukan regresi metrik inti; `loading="lazy"` tidak menolong karena sampul sebagian berada dalam viewport.
- **Z4 (nit, tidak diubah): tepi bawah hero jatuh di setengah piksel.** Pemutar 680 px x 9/16 = 382,5 px membuat tinggi hero 832,5 px di 1440x900; pada tangkapan DPR 1 baris piksel y=900 bernada ganda (garis samar di bawah kolom kiri). Tidak ada celah putih (kolom hero #8C1C1C sepanjang tepi). Membulatkan tinggi dengan tinggi tetap akan menyimpangkan 16:9 pada kolom yang lebih sempit (1024 sampai 1279 px); dampak visual sangat kecil, jadi dibiarkan.
- **Z5:** judul overlay hero menimpa teks yang sudah ada pada gambar sampul unggahan bertulisan (terlihat pada fixture, lebih menumpuk di 1024 px). Sudah dicatat sebagai **S4**; pada sampul terang judul tetap terbaca (gradien atas hitam 55 persen, kontras ~3,8:1 untuk teks besar tebal, plus bayangan teks).
- **Z6:** layar pertama ponsel pada kursus ber-video **tanpa flyer** berubah (membaik), sudah diungkapkan di bagian 2; kursus ber-flyer dan tanpa video identik.
- Tangkapan layar sebelum/sesudah (1440x900, 390x844, ponsel setelah scroll), pengukuran 10 kursus x 7 viewport, daftar permintaan jaringan, Lighthouse, dan keluaran harness dilampirkan tahap Bukti di `docs/paket-e/bukti-l14/`; ringkasannya di **bagian 11**.

## 8. Tidak dapat diverifikasi (jujur)

- **Peramban non-Chromium**: Firefox dan WebKit tidak terpasang. `<picture>` + `media`, `ring-inset`, `line-clamp`, `aspect-video` adalah fitur standar dan bentuk `not all and (...)` sengaja dipilih agar aman di Safari lama, tetapi tidak diuji di sana.
- **Jaringan sungguhan**: `i.ytimg.com`, `youtube-nocookie.com`, `connect.facebook.net`, `googletagmanager.com` tak terjangkau; seluruhnya dipalsukan. Pemutaran video nyata (kebijakan autoplay iOS/Android, `playsinline`), GA4 DebugView, dan Meta Pixel Helper dengan ID asli: belum diuji.
- **Perangkat sentuh dan pembaca layar nyata**: tidak diuji (hanya atribut ARIA, fokus keyboard, dan axe-core). `matchMedia('change')` diuji dengan `setViewportSize`, bukan memutar tablet. axe-core hanya menangkap sebagian masalah aksesibilitas.
- **Lighthouse tahap Bukti memblokir `i.ytimg.com`** (sandbox tanpa internet): sampul thumbnail YouTube (kursus B, D, E, F) tidak ikut terukur; hanya sampul unggahan admin (A, A2) yang terukur. Angka kursus B pada bagian 11.6 hanya membuktikan bahwa markup dan CSS baru tidak memperlambat render awal, bukan LCP dengan thumbnail sungguhan. Semua angka Lighthouse adalah perbandingan di mesin yang sama, bukan angka produksi.
- **Mode warna paksa** (Windows High Contrast) diuji lewat emulasi Chromium (`forcedColors: 'active'`), bukan Windows sungguhan. Warna sistem pada emulasi (kontur berwarna biru tua) berbeda dari tema HC nyata; karena itu pita `Canvas` dipasang di bawah kontur supaya kontras tidak bergantung pada tema atau sampul. Tidak diuji: tema HC hitam, Firefox, dan Edge.
- Warisan (bukan L-14), tinggal untuk **event lama**: bila pengunjung menarik persetujuan di halaman yang sama (membuka lagi banner lalu "Tolak"), skrip yang sudah dimuat tidak dibongkar dan event lama (`InitiateCheckout` dll.) tetap terkirim. Event **baru** L-14 (`PreviewPlay`, `video_start`) sudah tidak terkirim lagi sesudah penarikan (F1, D15); memperluasnya ke event lama adalah usulan S11.
- **Diterima, perilaku disengaja (F6):** bila pemutar sedang berjalan lalu lebar layar melewati 1024 px (zoom peramban, memutar tablet), iframe dibuang dan sampul salinan lain tampil; pengguna menekan putar lagi, dan pemutaran kedua menghasilkan event kedua (satu event per pemutaran). Hanya satu pemutar aktif per halaman (D7); mis. zoom 110 persen pada jendela 1126 px memotong video yang sedang berjalan.
- **Kebisingan konsol (F4):** Chromium mencatat peringatan "Allow attribute will take precedence over allowfullscreen" tiap iframe dibuat, karena `allow` memuat `fullscreen` dan `allowFullscreen = true` diset bersamaan. Itu persis kombinasi yang diwajibkan instruksi (butir 4) dan dipakai modal lama; bukan galat, tanpa efek fungsional, tanpa tindakan.

## 9. Cara membalik atau menyesuaikan

- **Balik semuanya:** `git revert` komit L-14 (kode, build, dokumen), lalu `public/build` kembali ke bundel lama. Tanpa migrasi, tidak ada data yang perlu dikembalikan.
- **Pemutar saja disembunyikan di ponsel atau bagi peserta:** S5 (`@unless ($page->enrolled)` pada dua pemanggilan komponen), lalu bangun ulang CSS bila ada kelas yang tak terpakai.
- **Tanpa pelacakan putar:** hapus atribut `data-track="preview_play"` di komponen; `tracking.js` tidak perlu diubah.
- **Judul kembali ke dalam tombol** (bila pemilik lebih memilih judul sebagai bagian nama tombol): pindahkan `<span ... line-clamp-2>` ke dalam `<button>` dan ubah `aria-label` hero menjadi "{judul} Putar pratinjau kelas" (urutan sama dengan tampilan; terukur pada tinjauan: axe 0 pelanggaran). `aria-label` persis "Putar pratinjau kelas" lalu tidak berlaku untuk hero (D13).
- **Sampul ringan (S12):** sampai ada optimasi gambar di unggah, minta admin mengunggah sampul 16:9 <= 60 sampai 100 KB.
- **Bila CSP dipasang di masa depan** (sekarang tidak ada CSP, dicatat sengaja di komentar `SecurityHeaders`): `img-src 'self' data: https://i.ytimg.com` (GIF data URI dan thumbnail), `frame-src https://www.youtube-nocookie.com`, dan skrip pelacakan seperti sebelumnya.

## 10. Tindak lanjut tinjauan dan audit mutasi (atas komit `5b9a234`)

Tinjauan menghasilkan 18 temuan; audit mutasi menjalankan 36 mutan. **Hanya temuan terbukti yang diterapkan, dan setiap perbaikan didahului tes yang gagal pada kode lama** (tes dijalankan lebih dulu, lalu perbaikan). Temuan di luar jalur yang diizinkan (`app/`, berkas admin) dicatat sebagai usulan (S11 sampai S14), bukan diperbaiki.

### 10.1 Temuan tinjauan

| ID | Tingkat | Temuan | Tindakan | Bukti |
|---|---|---|---|---|
| F1 | minor | `PreviewPlay`/`video_start` tetap terkirim setelah persetujuan ditarik di halaman yang sama (Cookie, Tolak) | **Diperbaiki** (D15): `readConsent() === 'granted'` pada `metaTrackCustom` dan `gtagPlain`; event lama dibiarkan (S11) | harness F (penarikan = nol event; Tolak lalu Setuju = sekali): gagal sebelum (1 `PreviewPlay` + 1 `video_start`), lulus sesudah; `ProgramPreviewScriptTest` (sumber dan bundel) |
| F2 | minor | fokus keyboard tak terlihat pada mode warna paksa; segitiga putar putih di atas lingkaran putih | **Diperbaiki** (D14): kontur transparan di dalam tepi pada elemen cincin, pita `Canvas`; segitiga `currentColor`. **Saran tinjauan (`outline-offset` negatif pada tombol) terbukti tidak cukup** dan tidak dipakai | harness J2: selisih piksel di empat sisi (0 tanpa kelas kontur, >= 254 dengan); asersi perbandingan buffer PNG saja ternyata lolos semu dan diperkuat; `ProgramPreviewPlayerTest` |
| F3 | minor | axe `label-content-name-mismatch` (serious) pada salinan hero | **Diperbaiki** (D13): judul saudara tombol, teks di dalam tombol = `aria-label` | axe (AXE_JS): satu pelanggaran sebelum, nol sesudah pada kedua salinan sebelum dan sesudah klik; harness J1; `ProgramPreviewPlayerTest` |
| F4 | nit | peringatan konsol "Allow attribute will take precedence over allowfullscreen" | **Tanpa tindakan**: kombinasi diwajibkan instruksi butir 4 dan sama dengan modal lama | bagian 8 |
| F5 | nit | cincin fokus putih nyaris tak terlihat pada sampul putih | **Diperbaiki**: lapis gelap 7 px di bawah cincin putih 4 px (D10) | harness J3, tangkapan sampul putih; `ProgramPreviewPlayerTest` |
| F6 | nit | pemutar berhenti saat lebar melewati 1024 px | **Diterima**, disengaja (D7), dicatat | bagian 8; harness G1 sampai G6 |
| Z1 | **major** | LCP ponsel 1.577 -> 2.776 ms dengan sampul unggahan 198 KB | **Belum selesai, butuh pemilik**: perbaikan ada di `app/` (usulan S12); dicatat jujur dengan angka, kriteria "LCP tidak lebih buruk" hanya terpenuhi untuk sampul <= ~50 KB | bagian 7 |
| Z2 | minor | LCP desktop berpindah ke sampul (A2 440 -> 581 ms; B 230 -> 420 ms) | **Dicatat dengan angka** (konsekuensi desain; pengungkit sama dengan Z1) | bagian 7 |
| Z3 | minor | sampul kartu ponsel diunduh penuh (+197 KiB pada kursus terpadat) | **Dicatat**; tanpa regresi metrik inti; mitigasi sama dengan Z1 | bagian 7 |
| Z4 | nit | tepi bawah hero di setengah piksel (832,5 px) | **Dicatat, tidak diubah** (alasan di bagian 7) | bagian 7 |
| Z5 | nit | judul overlay menimpa teks pada sampul bertulisan | Sudah **S4** (keputusan pemilik) | bagian 3 |
| Z6 | nit | layar pertama ponsel kursus ber-video tanpa flyer membaik | Sudah dicatat sebagai penyimpangan disengaja | bagian 2 |
| R-H1 | minor | teks bantuan admin masih menyebut "video di kartu beli" | **Di luar lingkup** (berkas admin): usulan **S13** | bagian 3 |
| R-H2 | nit | sampul rusak bila jalur berkas memuat spasi atau koma | **Diperbaiki** (D16) | `ProgramPreviewPlayerTest` (gagal sebelum) |
| R-H3 | nit | angka tes terarah usang (1.385 vs 1.388) | **Diperbaiki**: diganti angka suite penuh akhir (bagian 5) | bagian 5 |
| R-H4 | nit | kelas `border-0` di JS tidak ada di CSS build | **Diperbaiki**: kelas dihapus (preflight sudah menyetel border 0, terukur `0px`) | harness J4; `ProgramPreviewScriptTest` |
| R-H5 | nit | tes meninggalkan direktori kosong dan menimpa `poster.webp` asli | **Diperbaiki**: `putPublicFile()` + `tearDown()` memulihkan keadaan semula | tes dijalankan, `public/` tanpa sisa |
| R-H6 | nit | resep salinan `git archive` membuang `.github` (export-ignore) dan menggagalkan `FmsL7cDocsTest` palsu | **Dicatat** sebagai jebakan prosedur (bagian 5) | bagian 5 |

### 10.2 Audit mutasi (36 mutan, dikerjakan di salinan)

Garis dasar salinan audit: 167/167 tes PHP dan 68/68 asersi harness. **33 dari 36 mutan terbunuh, 3 selamat** (M21 survivor sungguhan; M22 dan M36 setara, tidak perlu tes). Skor non-setara 33/34 = 97,1 persen; berbasis perilaku (tanpa tes pencocok string sumber) 30/34 = 88,2 persen karena M25, M31, dan M35 hanya terbunuh oleh `ProgramPreviewScriptTest`. Penguat yang diterapkan (komit `fca1387`), diverifikasi ulang pada tindak lanjut:

| Mutan | Celah | Penguat | Verifikasi ulang |
|---|---|---|---|
| M21 | URL sampul berisi tanda kutip tidak pernah diuji (`{!! !!}` pada `srcset` lolos) | tes PHP: dua `<source>` tepat dua atribut, `srcset` persis, tanpa `onerror` tersuntik | mutan `{!! !!}` dipasang kembali: tes gagal ("atribut tersuntik"), lulus pada kode asli |
| M25 | regex ID di JS tanpa jangkar lolos (ID salah di harness terlalu pendek) | harness grup I: enam bentuk ID salah | bundel dimutasi: **5 asersi gagal**, kode asli lulus |
| M31 | pendengar `matchMedia(768)` lolos karena G1 melewati 768 dan 1024 sekaligus | harness G5 dan G6 (900 <-> 1100 px) | bundel dimutasi: **G5 dan G6 gagal** (iframe tersisa 1 dan 2) |
| M33 | harness crash (TypeError) alih-alih gagal bersih | harness grup F: `fb`/`gt` bergaya aman | kini gagal bersih |
| M35 | pemotongan 100 karakter `video_title` tidak diuji perilakunya (judul fixture 44 karakter) | harness F: judul 150 karakter | bundel dimutasi: **1 asersi gagal** |
| M22, M36 | setara | tidak perlu | |

Mutasi bundel diulang pada salinan aplikasi terpisah (hardlink) dengan harness akhir, bukan pada worktree. Pengamatan di luar diff L-14 (audit mutasi): `App\Support\YouTube::id()` menerima ID berakhiran newline: usulan **S14**.

### 10.3 Yang tidak diubah dan alasannya

`app/` (termasuk `ProgramPage.php`), `routes/`, `config/`, `database/`, `composer.*`, `phpunit.xml`, `.github`, dan berkas admin: diff 0 byte. Dua tes lama di `ProgramFlyerViewTest` tetap satu-satunya tes lama yang diubah (bagian 4). Tes baru hanya ditambahkan.

## 11. Bukti (tahap Bukti)

Semuanya dihasilkan dari worktree pada **komit kode akhir `31b66e1`** (komit sesudahnya hanya dokumen, bukti, dan harness; `git diff 31b66e1..HEAD` tidak menyentuh `app/`, `resources/`, `tests/`, atau `public/`), melawan salinan bersih `826df75` sebagai "sebelum" (dengan `public/build` bawaan komit itu), dengan **fixture dan DB yang sama** (MariaDB 10.11 sementara), Chromium Playwright, tanpa banner persetujuan, host luar (YouTube, Google, Meta, fonts) dipalsukan atau diblokir lewat `page.route`. **Sampul 16:9 pada fixture adalah gambar contoh buatan GD, bukan sampul asli.** Berkas ada di `docs/paket-e/bukti-l14/`.

### 11.1 Tangkapan layar (JPEG kualitas 80, 16 berkas, total 1,3 MB)

Kursus **A** = `professional-trainer` (kartu terpadat: flyer, batch, kuota, satu kartu promo), **A2** = replika mockup produksi (flyer + video, tanpa batch/kuota/promo), **C1** = tanpa video dengan flyer.

| Keadaan | Sebelum (`826df75`) | Sesudah (L-14) |
|---|---|---|
| A, desktop 1440x900 | [a-desktop-1440-sebelum.jpg](bukti-l14/a-desktop-1440-sebelum.jpg) | [a-desktop-1440-sesudah.jpg](bukti-l14/a-desktop-1440-sesudah.jpg) |
| A, ponsel 390x844 (layar pertama) | [a-hp-390-sebelum.jpg](bukti-l14/a-hp-390-sebelum.jpg) | [a-hp-390-sesudah.jpg](bukti-l14/a-hp-390-sesudah.jpg) |
| A, ponsel setelah scroll (Beli, pemutar, flyer, kartu promo) | [a-hp-390-sebelum-setelah-scroll.jpg](bukti-l14/a-hp-390-sebelum-setelah-scroll.jpg) | [a-hp-390-sesudah-setelah-scroll.jpg](bukti-l14/a-hp-390-sesudah-setelah-scroll.jpg) |
| A2 (replika mockup), desktop 1440x900 | [a2-desktop-1440-sebelum.jpg](bukti-l14/a2-desktop-1440-sebelum.jpg) | [a2-desktop-1440-sesudah.jpg](bukti-l14/a2-desktop-1440-sesudah.jpg); sesudah diklik: [a2-desktop-1440-sesudah-diputar.jpg](bukti-l14/a2-desktop-1440-sesudah-diputar.jpg) |
| A2, ponsel setelah scroll | [a2-hp-390-sebelum-setelah-scroll.jpg](bukti-l14/a2-hp-390-sebelum-setelah-scroll.jpg) | [a2-hp-390-sesudah-setelah-scroll.jpg](bukti-l14/a2-hp-390-sesudah-setelah-scroll.jpg); sesudah diklik: [a2-hp-390-sesudah-diputar.jpg](bukti-l14/a2-hp-390-sesudah-diputar.jpg) |
| C1 (tanpa video), desktop 1440x900 | [c1-desktop-1440-sebelum.jpg](bukti-l14/c1-desktop-1440-sebelum.jpg) | [c1-desktop-1440-sesudah.jpg](bukti-l14/c1-desktop-1440-sesudah.jpg) |
| C1, ponsel 390x844 | [c1-hp-390-sebelum.jpg](bukti-l14/c1-hp-390-sebelum.jpg) | [c1-hp-390-sesudah.jpg](bukti-l14/c1-hp-390-sesudah.jpg) |

Replika mockup, desktop sesudah (kiri) dan ponsel setelah scroll (kanan):

<img src="bukti-l14/a2-desktop-1440-sesudah.jpg" alt="Desktop 1440x900: pemutar di hero kiri, flyer di atas harga di kartu, harga dan tombol Beli terlihat" width="640"> <img src="bukti-l14/a2-hp-390-sesudah-setelah-scroll.jpg" alt="Ponsel 390x844 setelah scroll: tombol Beli, pemutar 16:9, lalu flyer" width="190">

**Perbandingan piksel (ImageMagick `compare`, 255 = beda maksimum).**

- **Kursus tanpa video (C1): 0 piksel beda** antara sebelum dan sesudah pada ketiga tangkapan (desktop, ponsel, ponsel setelah scroll): "tampilan tidak berubah sama sekali" terbukti, bukan hanya dinyatakan.
- **Layar pertama ponsel:** A2 **0 piksel beda** pada y0-650 (label, judul, harga, tombol Beli). A (kartu terpadat), y0-660: 371 piksel beda, seluruhnya di satu kotak 57x11 px di (278, 438), yaitu digit detik hitung mundur batch yang berjalan; tidak ada perbedaan lain.
- **Terhadap mockup yang disetujui (`desktop-1440.jpg`, A2 sesudah 1440x900), selisih rata-rata mutlak per piksel di luar isi sampul dan flyer:** bilah navigasi 1,04; header + hero (judul, subjudul) 1,99; baris alumni di bawah pemutar 1,77; kartu dari harga sampai tautan BNSP 2,77. Kontrol (mockup `desktop-1440-sebelum.jpg` terhadap tampilan sebelum): 1,98 dan 2,76. Jadi tata letak identik dengan mockup sampai derau JPEG dan antialias. Isi kotak pemutar (28,05) dan flyer (63,19) berbeda karena gambarnya contoh.

### 11.2 Kesesuaian dengan mockup

| Butir | Hasil |
|---|---|
| Desktop: pemutar 16:9 di kolom kiri hero, di bawah subjudul dan di atas baris alumni, maks. ±680 px, sudut ±18 px, bayangan lembut, jarak atas ±28 dan bawah ±22 px | **Sesuai.** A2: pemutar x144-824, y424-807 (680 x 382,5; mockup y424-807); jarak ke subjudul 28 px dan ke baris alumni 22 px (harness A7 dan A8); sudut 18 px dan bayangan `rgba(0,0,0,.35)` (A6) |
| Kartu desktop: flyer tetap di atas harga, tanpa tombol "Pratinjau Kelas", sticky tetap | **Sesuai.** A2: flyer y124-484 (360x360), harga y519-570, tombol Beli y686-744, bawah kartu y892 (mockup: sama; harga dan Beli naik 58 px dibanding sebelum karena tombol pratinjau hilang) |
| Harga dan tombol Beli terlihat tanpa scroll di 1440x900 | **Sesuai**, juga 1366x768, 1280x720, 1024x768 (11.3) |
| Ponsel: layar pertama tidak berubah | **Sesuai** (0 piksel beda pada A2, 11.1) |
| Ponsel: setelah Beli, pemutar selebar kartu, lalu flyer, lalu kartu promo | **Sesuai.** A2: pemutar 338 x 190 (mockup: 338 x 190), jarak ke flyer 12 px (mockup 12 px), flyer 338 x 338, lalu kartu promo (A) |
| Jarak catatan/tautan BNSP ke pemutar di ponsel | **Selisih kecil, dibiarkan.** Dari tautan BNSP (teks) ke tepi atas pemutar ±24 px; dari gambar mockup diperkirakan ±29 px (selisih ±5 px; mockup tidak menyebut angka, instruksi tidak mengunci) |
| Isi sampul: judul video, badge "PRATINJAU GRATIS", teks "contoh sampul", "Modul 1 · Professional Trainer" | **Berbeda menurut desain, bukan cacat:** pada mockup semua itu bagian gambar sampul contoh. Komponen hanya merender judul video (`$preview['title']`, dua baris, kiri atas, hanya di salinan hero), tombol play merah 84 px di tengah, dan kapsul "Putar pratinjau kelas" di kiri bawah (44 px). Badge dan baris modul tidak ada di data `preview()` (hanya `video_id`, `poster`, `title`), jadi tidak dirender |
| Judul overlay vs sampul yang sudah bertulisan | **Terlihat pada fixture:** judul overlay menumpuk dengan teks yang sudah ada di gambar sampul contoh (badge fixture "PRATINJAU GRATIS" tepat di bawah judul). Sudah tercatat sebagai Z5/**S4** (keputusan pemilik: sembunyikan judul overlay bila sampul = unggahan admin) |

### 11.3 Pengukuran tata letak (Chromium, `measure.cjs`; berkas lengkap [pengukuran-sebelum-sesudah.txt](bukti-l14/pengukuran-sebelum-sesudah.txt): 10 kursus x 7 viewport, sebelum dan sesudah)

"Sisa" = tinggi layar dikurangi bawah tombol "Beli Kelas Sekarang" (positif = terlihat tanpa scroll). **Pada 70 dari 70 pengukuran sesudah, harga dan tombol Beli terlihat tanpa scroll** (sebelum: 67 dari 70; tiga yang tidak terlihat adalah kursus ber-video tanpa flyer di 360x740, yang kini terlihat).

Desktop:

| Kursus | Viewport | Harga sebelum -> sesudah | Tombol Beli sebelum -> sesudah | Sisa sebelum -> sesudah |
|---|---|---|---|---|
| **A** (kartu terpadat) | **1440x900** | y377-428 -> y319-370 | y613-671 -> **y555-613** | 229 -> **287** |
| A | 1366x768 | sama | sama | 97 -> 155 |
| A | 1280x720 | sama | sama | 49 -> 107 |
| A | 1024x768 | sama | sama | 97 -> 155 |
| **A2** (replika mockup) | **1440x900** | y577-628 -> y519-570 | y744-802 -> **y686-744** | 98 -> **156** |
| A2 | 1366x768 | y514-565 -> y456-507 | y681-739 -> y623-681 | 29 -> 87 |
| A2 | 1280x720 | y466-517 -> y408-459 | y633-691 -> y575-633 | 29 -> 87 |
| A2 | 1024x768 | y514-565 -> y456-507 | y681-739 -> y623-681 | 29 -> 87 |
| A3 (flyer potret) | 1440x900 | y637-688 -> y579-630 | y804-862 -> y746-804 | 38 -> 96 |
| B (video tanpa flyer) | 1440x900 | y362-412 -> y145-196 | y528-586 -> y312-370 | 314 -> 530 |
| B | 1366x768 / 1280x720 / 1024x768 | y362-412 -> y145-196 | y528-586 -> y312-370 | 182 -> 398 / 134 -> 350 / 182 -> 398 |
| C1, C2, H (tanpa video) | semua | tidak berubah | tidak berubah | tidak berubah |

Ponsel (layar pertama):

| Kursus | Viewport | Harga | Tombol Beli | Sisa sebelum -> sesudah |
|---|---|---|---|---|
| A | 390x844 / 360x740 | y374-414 | y592-648 / y631-687 | 196 -> 196 / 53 -> 53 (**tidak berubah**) |
| A2 | 390x844 / 360x740 | y374-414 | y525-581 / y545-601 | 263 -> 263 / 139 -> 139 (**tidak berubah**) |
| A3 | 390x844 / 360x740 | y335-374 / y357-397 | y485-541 / y528-584 | 303 -> 303 / 156 -> 156 (**tidak berubah**) |
| B, E (video tanpa flyer) | 390x844 | y576-616 -> y374-414 | y727-783 -> y525-581 | 61 -> **263** (membaik, sengaja, bagian 2) |
| B, E | 360x740 | y559-599 -> y374-414 | y730-786 -> y545-601 | **-46 (tidak terlihat)** -> **139 (terlihat)** |
| F (judul HTML, tanpa flyer) | 390x844 / 360x740 | y537-576 -> y335-374 | y687-743 -> y485-541 | 101 -> 303 / -6 -> 179 |
| C1, C2, H (tanpa video) | semua | tidak berubah | tidak berubah | tidak berubah |

Tablet 768x1024: harga dan Beli identik sebelum dan sesudah (pemutar tampil sesudah Beli, bagian 7). Pada semua pengukuran sesudah: **0 iframe, 0 `<dialog>`, tanpa overflow horizontal, tepat satu pemutar tampil pada kursus bervideo (hero di >= 1024 px, kartu di bawahnya; ukuran 680x382,5 / 528x297 / 412x231,8 / 338x190 / 308x173), nol pemutar pada kursus tanpa video**.

### 11.4 Jaringan sebelum klik, LCP dan CLS (PerformanceObserver)

- **Nol permintaan ke YouTube, Google, dan Meta sebelum klik** pada 70 dari 70 pengukuran sesudah (`youtubeRequests` = 0, `trackerRequests` = 0). Daftar lengkap permintaan satu halaman: [jaringan-sebelum-klik.txt](bukti-l14/jaringan-sebelum-klik.txt).
- **Tepat satu berkas sampul.** A pada 1440x900: dokumen, CSS, logo, flyer, `program-page-Bso76M32.js`, **`poster-fixture.jpg` (satu kali)**; pada 390x844: daftar yang sama, sampul yang sama satu kali (salinan yang tersembunyi tidak meminta apa pun: `currentSrc` = GIF data URI). Kursus B (tanpa unggahan sampul): tepat satu `i.ytimg.com/vi/<id>/hqdefault.jpg` di kedua viewport. Pembanding sebelum: A tanpa sampul sama sekali (dua permintaan gambar: logo dan flyer), jadi L-14 menambah **satu** permintaan gambar pada kursus ber-flyer.
- **Kursus bervideo dengan flyer kini ikut meminta thumbnail `i.ytimg.com` sebelum persetujuan cookie** bila tidak ada sampul unggahan (kursus D: 0 -> 1 permintaan; dulu flyer menyembunyikan poster). Sudah dicatat sebagai **S7**; yang diminta hanya gambar, bukan iframe atau skrip.
- **CLS <= 0,0002 pada 70 dari 70 pengukuran sesudah** (sebelum: <= 0,0002); tidak ada pergeseran dari dua salinan server-side.
- **Kandidat LCP (Chromium, elemen):** A 1440 dan 1024: `<h1>` -> `<img>` sampul unggahan; A 390: `<p>` subjudul (tidak berubah); A2 (1440, 1024, 390): `<img>` flyer -> `<img>` sampul unggahan (inilah akar Z1); B: `<h1>` (1440) atau thumbnail (1024, 390) -> thumbnail `hqdefault`; C1: `<img>` flyer, sama. Angka milidetik Chromium tanpa throttling tidak dikutip (jaringan lokal, tidak bermakna); angka bermakna ada di Lighthouse (11.6).

### 11.5 Uji klik di Chromium (harness `docs/paket-e/harness-l14/e2e.cjs`)

Dijalankan terhadap server uji (`php -S`, DB sementara) dengan konfigurasi pelacakan (`META_PIXEL_ID`, `GA4_MEASUREMENT_ID`), server kedua tanpa pelacakan (`BASE_PLAIN`), dan axe-core. Keluaran lengkap: [e2e-keluaran.txt](bukti-l14/e2e-keluaran.txt).

| Konfigurasi | Hasil |
|---|---|
| Seed harness, pelacakan + `BASE_PLAIN` + axe | **97 lulus, 0 gagal** |
| Seed harness, pelacakan + axe (angka acuan bagian 5) | **95 lulus, 0 gagal** |
| Seed harness, pelacakan tanpa axe | **91 lulus, 0 gagal** |
| Seed harness, server tanpa pelacakan + axe | **86 lulus, 0 gagal** |
| Kursus fixture A (kartu terpadat), A2 (replika mockup), B (sampul `i.ytimg.com`, tanpa flyer), pelacakan + `BASE_PLAIN` + axe | **97 lulus, 0 gagal** pada ketiganya |

Yang dibuktikan (butir 7 instruksi): setelah klik, **iframe `youtube-nocookie` muncul di kotak yang sama (hero 680x383, tanpa lonjakan ukuran), tanpa modal**, fokus pindah ke iframe, Enter dan Spasi sama dengan klik, permintaan YouTube baru muncul **sesudah** aksi dan hanya ke `www.youtube-nocookie.com/embed/<id>?autoplay=1&rel=0&playsinline=1`; di ponsel klik ganda = satu iframe di salinan kartu; event: belum memilih dan ditolak = nol event, disetujui = `PreviewPlay` {content_ids} dan `video_start` {video_title, course_id} tepat sekali tanpa `currency/value/items`, persetujuan ditarik di halaman yang sama = nol event; ID video tidak sah = tanpa iframe dan tanpa event; axe: nol pelanggaran pada kedua salinan sebelum dan sesudah klik; kursus tanpa video: tidak ada pemutar, `<picture>`, iframe, atau `<dialog>`.

**Temuan tahap Bukti pada harness (T1, diperbaiki).** Dengan harness komit `268abcf` (HEAD sebelum tahap Bukti), kursus fixture A dan A2 mendapat **2 kegagalan** pada J2 (fokus keyboard mode warna paksa; selisih piksel per sisi [325, 57, 68, 35] dan [138, 60, 74, 730], ambang 150). Bukan cacat produk: tangkapan Chromium pada sampul itu memperlihatkan cincin putih (pita `Canvas` 6 px) dengan garis kontur gelap, jelas terlihat. Asersi lama hanya mengambil satu titik 3 px dari tepi, tepat di tengah garis kontur 2 px, yang pada sampul gelap bertekstur kebetulan bernada sama (kegagalan palsu). Perbaikan: tiap sisi dinilai dari **selisih terbesar pada piksel ke-1, ke-3, dan ke-5** (dua di dalam pita `Canvas`, satu di garis kontur). Tidak melemahkan: **uji mutan** (cincin dibuat tak terlihat dengan `opacity: 0 !important` sementara gaya terhitung tetap `solid`, sehingga hanya pengukuran piksel yang dapat menangkapnya) menghasilkan selisih [0, 0, 0, 0] dan asersi J2 tetap **gagal** pada kedua salinan; pada kode asli semuanya lulus.

<details>
<summary>Keluaran harness, konfigurasi pertama (nama asersi; detail JSON ada di e2e-keluaran.txt)</summary>

```
BASE=http://127.0.0.1:8165 pelacakan ADA; BASE_PLAIN=http://127.0.0.1:8175
LULUS  A1 desktop: nol permintaan ke YouTube/Google/Meta sebelum klik
LULUS  A2 tanpa iframe dan tanpa <dialog> sebelum klik
LULUS  A3 tepat satu tombol putar terlihat (salinan hero)
LULUS  A4 tombol sungguhan dengan aria-label
LULUS  A5 target klik >= 44 px dan kotak 16:9 maksimal 680 px
LULUS  A6 sudut 18 px dan bayangan lembut
LULUS  A7 pemutar di bawah subjudul (jarak atas ~28 px)
LULUS  A8 baris alumni di bawah pemutar (jarak ~22 px)
LULUS  A9 harga dan tombol Beli terlihat tanpa scroll di 1440x900
LULUS  A10 kartu tetap sticky; flyer di atas harga; tanpa tombol "Pratinjau Kelas"
LULUS  A11 CLS 0 (tanpa pergeseran tata letak)
LULUS  A12 tanpa galat konsol aplikasi
LULUS  B 1440x900: tepat satu salinan tampil (hero) dengan sampul nyata
LULUS  B 1440x900: salinan tersembunyi hanya GIF data URI (tanpa gambar)
LULUS  B 1440x900: tepat satu permintaan sampul, nol ke YouTube/Google/Meta
LULUS  B 1024x768: tepat satu salinan tampil (hero) dengan sampul nyata
LULUS  B 1024x768: salinan tersembunyi hanya GIF data URI (tanpa gambar)
LULUS  B 1024x768: tepat satu permintaan sampul, nol ke YouTube/Google/Meta
LULUS  B 1023x768: tepat satu salinan tampil (kartu) dengan sampul nyata
LULUS  B 1023x768: salinan tersembunyi hanya GIF data URI (tanpa gambar)
LULUS  B 1023x768: tepat satu permintaan sampul, nol ke YouTube/Google/Meta
LULUS  B 390x844: tepat satu salinan tampil (kartu) dengan sampul nyata
LULUS  B 390x844: salinan tersembunyi hanya GIF data URI (tanpa gambar)
LULUS  B 390x844: tepat satu permintaan sampul, nol ke YouTube/Google/Meta
LULUS  C klik: iframe youtube-nocookie di kotak hero yang sama
LULUS  C klik: title, allow, allowfullscreen
LULUS  C klik: ukuran kotak sama (tanpa lonjakan tata letak) dan tanpa modal
LULUS  C klik: fokus pindah ke iframe
LULUS  C klik: permintaan YouTube baru muncul SETELAH aksi, hanya ke embed nocookie
LULUS  C klik: tanpa galat konsol aplikasi
LULUS  C Enter: iframe youtube-nocookie di kotak hero yang sama
LULUS  C Enter: title, allow, allowfullscreen
LULUS  C Enter: ukuran kotak sama (tanpa lonjakan tata letak) dan tanpa modal
LULUS  C Enter: fokus pindah ke iframe
LULUS  C Enter: permintaan YouTube baru muncul SETELAH aksi, hanya ke embed nocookie
LULUS  C Enter: tanpa galat konsol aplikasi
LULUS  C Spasi: iframe youtube-nocookie di kotak hero yang sama
LULUS  C Spasi: title, allow, allowfullscreen
LULUS  C Spasi: ukuran kotak sama (tanpa lonjakan tata letak) dan tanpa modal
LULUS  C Spasi: fokus pindah ke iframe
LULUS  C Spasi: permintaan YouTube baru muncul SETELAH aksi, hanya ke embed nocookie
LULUS  C Spasi: tanpa galat konsol aplikasi
LULUS  D1 Tab mencapai tombol putar dan cincin fokus terlihat (opacity 1, ring putih)
LULUS  D2 cincin fokus tidak tampil tanpa fokus
LULUS  E1 ponsel: nol permintaan ke YouTube/Google/Meta sebelum klik
LULUS  E2 layar pertama 390x844 tidak berubah: judul, harga, dan tombol Beli terlihat
LULUS  E3 urutan ponsel: tombol Beli, lalu pemutar selebar kartu, lalu flyer
LULUS  E4 ponsel: kotak 16:9
LULUS  E5 ponsel: klik ganda = tepat satu iframe, di salinan kartu, tanpa modal
LULUS  E6 ponsel: tanpa galat konsol aplikasi
LULUS  F belum memilih: nol event PreviewPlay dan nol video_start
LULUS  F ditolak: nol event PreviewPlay dan nol video_start
LULUS  F disetujui (cookie): PreviewPlay tepat sekali dengan content_ids = [id kursus] saja
LULUS  F disetujui (cookie): video_start tepat sekali (video_title, course_id) tanpa currency/value/items
LULUS  F pixel nyata (tanpa perekam): antrean fbq memuat trackCustom PreviewPlay sekali
LULUS  F banner Setuju lalu putar: kedua event terkirim sekali
LULUS  F klik ganda cepat: satu iframe dan satu event
LULUS  F ID video tidak sah: tanpa iframe dan tanpa event
LULUS  F judul video 150 karakter: video_title dipotong tepat 100 karakter
LULUS  F persetujuan ditarik di halaman yang sama (Cookie, Tolak): pemutar tetap jalan, nol PreviewPlay dan nol video_start
LULUS  F ditolak lalu disetujui di halaman yang sama (Cookie, Setuju): kedua event terkirim sekali
LULUS  F tanpa konfigurasi pelacakan: tidak ada tracking-config dan banner
LULUS  F tanpa konfigurasi pelacakan: pemutar tetap jalan tanpa galat
LULUS  G1 390 -> 1440 setelah diputar: iframe tersembunyi dibuang, sampul hero tampil
LULUS  G2 kembali ke 390: sampul kartu tampil dan tanpa iframe
LULUS  G3 putar ulang sesudah reset berhasil (satu iframe)
LULUS  G4 melewati batas lg tidak mengunduh ulang sampul (tetap satu permintaan)
LULUS  G5 900 -> 1100 (tanpa melewati 768) setelah diputar: iframe tersembunyi dibuang, sampul hero tampil
LULUS  G6 1100 -> 900 setelah diputar di hero: iframe dibuang, sampul kartu tampil
LULUS  I ID "AbCdEfGhIjK!!" tidak sah: tanpa iframe, tanpa permintaan YouTube, tanpa event
LULUS  I ID "AbCdEfGhIjKX" tidak sah: tanpa iframe, tanpa permintaan YouTube, tanpa event
LULUS  I ID "AbCdEfGhIj" tidak sah: tanpa iframe, tanpa permintaan YouTube, tanpa event
LULUS  I ID "AbCdEfGhIjK&x=1" tidak sah: tanpa iframe, tanpa permintaan YouTube, tanpa event
LULUS  I ID "../AbCdEfGhIjK" tidak sah: tanpa iframe, tanpa permintaan YouTube, tanpa event
LULUS  I ID "AbCdEfGhIjK/../x" tidak sah: tanpa iframe, tanpa permintaan YouTube, tanpa event
LULUS  J1 hero: teks terlihat di dalam tombol sama dengan aria-label (WCAG 2.5.3)
LULUS  J1 hero: judul video tampil di atas sampul, di luar tombol, tembus klik (pointer-events none)
LULUS  J1 hero: klik tepat pada judul tetap memutar (satu iframe)
LULUS  J2 hero: mode warna paksa, fokus keyboard: keempat sisi berubah jelas di dalam tepi (outline di atas gambar)
LULUS  J2 hero: mode warna paksa: segitiga putar tidak sewarna latarnya (lingkaran dan kapsul)
LULUS  J3 hero: cincin fokus putih dengan lapis gelap di dalamnya (terlihat pada sampul terang)
LULUS  J4 hero: iframe tanpa border dan seukuran kotak 16:9
LULUS  J5 hero: axe sebelum klik: nol pelanggaran
LULUS  J5 hero: axe sesudah klik: nol pelanggaran
LULUS  J1 card: teks terlihat di dalam tombol sama dengan aria-label (WCAG 2.5.3)
LULUS  J2 card: mode warna paksa, fokus keyboard: keempat sisi berubah jelas di dalam tepi (outline di atas gambar)
LULUS  J2 card: mode warna paksa: segitiga putar tidak sewarna latarnya (lingkaran dan kapsul)
LULUS  J3 card: cincin fokus putih dengan lapis gelap di dalamnya (terlihat pada sampul terang)
LULUS  J4 card: iframe tanpa border dan seukuran kotak 16:9
LULUS  J5 card: axe sebelum klik: nol pelanggaran
LULUS  J5 card: axe sesudah klik: nol pelanggaran
LULUS  H 1440x900: tanpa video: tidak ada pemutar, picture, source, iframe, dialog
LULUS  H 1440x900: tanpa video: blok flyer hanya berisi tautan flyer
LULUS  H 1440x900: tanpa video: nol permintaan ke ytimg/YouTube/Google/Meta, tanpa galat
LULUS  H 390x844: tanpa video: tidak ada pemutar, picture, source, iframe, dialog
LULUS  H 390x844: tanpa video: blok flyer hanya berisi tautan flyer
LULUS  H 390x844: tanpa video: nol permintaan ke ytimg/YouTube/Google/Meta, tanpa galat
RINGKASAN: 97 lulus, 0 gagal
```

</details>

### 11.6 Lighthouse ponsel (Lighthouse 13.9.1, Moto G Power 412x823, DSF 1,75, CPU 4x, throttling simulasi bawaan; kategori performa)

Kondisi **identik** sebelum dan sesudah: server `php -S` lokal tanpa opcache, DB fixture yang sama, host luar diblokir (fonts, gtm, google-analytics, facebook, youtube, ytimg), tanpa banner persetujuan, **5 run per sel, dijalankan berselang-seling** (sesudah A, sebelum A, sesudah C1, sebelum C1, dst.) pada mesin yang sama (beban 0,4 sampai 1,5). Sel = median [terendah-tertinggi]. Rentang yang tumpang tindih berarti beda tidak bermakna. Per run dan elemen LCP: [lighthouse-sebelum-sesudah.txt](bukti-l14/lighthouse-sebelum-sesudah.txt). **Bukan angka produksi** (tanpa internet; yang bermakna hanya perbandingan).

| Kursus | Kondisi | Skor | LCP (ms) | CLS | FCP (ms) | TBT (ms) | Bobot |
|---|---|---|---|---|---|---|---|
| **A** (kartu terpadat, sampul unggahan 198 KB) | sebelum | 100 [99-100] | **921** [915-932] | 0 | 921 [915-932] | 76 [56-108] | 263 KiB |
| A | sesudah | 100 [100-100] | **1.034** [1.010-1.052] | 0 | 1.034 [1.010-1.052] | 0 [0-32] | 462 KiB |
| A | sesudah, sampul 58 KB (kontrol) | 100 [100-100] | **930** [917-1.053] | 0 | 930 [917-1.053] | 47 [24-68] | 325 KiB |
| **C1** (tanpa video) | sebelum | 100 [100-100] | **1.427** [1.426-1.733] | 0 | 844 [828-857] | 23 [0-34] | 236 KiB |
| C1 | sesudah | 100 [92-100] | **1.430** [1.428-1.801] | 0 | 773 [765-846] | 30 [4-349] | 237 KiB |
| A2 (replika mockup, sampul 198 KB) | sebelum | 100 [99-100] | **1.577** [1.575-1.957] | 0 | 922 [913-1.021] | 51 [0-94] | 255 KiB |
| A2 | sesudah | **96** [95-96] | **2.851** [2.777-2.910] | 0 | 1.015 [957-1.036] | 36 [0-45] | 453 KiB |
| A2 | sesudah, sampul 58 KB (kontrol) | 100 [99-100] | **1.728** [1.726-2.026] | 0 | 937 [928-1.028] | 36 [29-39] | 317 KiB |
| B (video tanpa flyer; thumbnail `ytimg` diblokir) | sebelum | 100 | 836 [762-862] | 0 | 836 [762-862] | 22 [0-84] | 194 KiB |
| B | sesudah | 100 | 851 [840-855] | 0 | 851 [840-855] | 18 [0-24] | 198 KiB |

**Pembacaan jujur:**

- **CLS: 0 di semua sel**, sebelum dan sesudah. Kriteria CLS terpenuhi.
- **LCP lebih buruk bila sampul unggahan berat.** Kartu terpadat **A: +113 ms** (921 -> 1.034; rentang tidak tumpang tindih, elemen LCP tetap paragraf subjudul, tetapi FCP ikut bergeser) dan replika mockup **A2: +1.274 ms** (1.577 -> 2.851; skor 100 -> 96; melewati batas "baik" 2,5 detik), dengan elemen LCP berpindah dari flyer WebP 44 KB yang sudah dioptimalkan ke sampul JPG 198 KB yang tidak. **Kriteria butir 5.8 instruksi ("LCP tidak lebih buruk") tidak terpenuhi pada sampul berat.**
- **Dengan sampul 58 KB (960x540) LCP kembali setara sebelum:** A 930 ms (rentang 917-1.053 tumpang tindih dengan 915-932), A2 1.728 ms (rentang 1.726-2.026 tumpang tindih dengan 1.575-1.957; median +151 ms di dalam derau). Jadi pengungkitnya **bobot sampul**, bukan markup, CSS, atau JS (dokumen +3,8 KB, CSS +1 KB, `program-page.js` +144 B; `tracking.js` tidak dimuat pada server tanpa pelacakan).
- **C1 (tanpa video) setara** (LCP 1.427 vs 1.430 ms). Skor 92 pada satu run sesudah adalah satu lonjakan TBT 349 ms (derau mesin berbagi CPU); median skor 100.
- **B** tidak terukur untuk thumbnail sungguhan (ytimg diblokir): hanya membuktikan markup baru tidak memperlambat render awal (836 vs 851 ms, rentang tumpang tindih).
- TBT dan FCP: perbedaan kecil dan acak (TBT A sebelum 76 ms vs sesudah 0 ms tidak ditafsirkan; tidak ada JS baru yang berat).
- **Penyebab dan usulan:** akar masalahnya bobot sampul unggahan admin (**S12**, perbaikan di `app/` berupa optimasi gambar saat unggah seperti `FlyerOptimizer`, butuh keputusan pemilik); mitigasi tanpa kode: admin mengunggah sampul 16:9 **<= 60 sampai 100 KB** (S9, bagian 12). Perbaikan murni-view tidak ampuh (bagian 3, S12). Ini tidak dikerjakan di PR ini karena dilarang menyentuh `app/`.

### 11.7 Ringkasan temuan tahap Bukti

| ID | Tingkat | Temuan | Tindakan |
|---|---|---|---|
| T1 | minor | asersi harness J2 gagal palsu pada fixture A dan A2 (satu titik sampel bertemu warna kontur pada sampul gelap) | **Diperbaiki** di harness (3 kedalaman, selisih terbesar per sisi); mutan tetap digagalkan; 97/97 pada A, A2, B (11.5) |
| T2 | **major (belum selesai)** | LCP ponsel lebih buruk dengan sampul unggahan 198 KB: A2 +1.274 ms, A +113 ms; setara dengan sampul 58 KB | **Dicatat dengan angka**; butuh keputusan pemilik (S12); catatan konten untuk admin (S9, bagian 12) |
| T3 | nit | judul overlay menumpuk dengan teks yang sudah ada pada sampul contoh | Sudah Z5/**S4** (keputusan pemilik) |
| T4 | nit | jarak tautan BNSP ke pemutar di ponsel ±5 px lebih rapat daripada mockup (perkiraan dari gambar) | Dibiarkan (tidak dikunci instruksi) |
| T5 | info | kursus bervideo dengan flyer kini meminta thumbnail `i.ytimg.com` sebelum persetujuan bila tanpa sampul unggahan (D: 0 -> 1) | Sudah **S7** |

## 12. Langkah rilis, rollback, dan catatan konten

### 12.1 Rilis (cPanel tanpa SSH dan tanpa Node)

Perubahan produksi hanya berkas tampilan dan `public/build` (`git diff --name-status 826df75..HEAD -- resources public app routes config database`): **tanpa migrasi, tanpa perubahan `.env`, `config/`, `app/`, atau data**.

1. **Pasang kode** (Git Version Control cPanel, File Manager, atau FTP): `resources/views/courses/show.blade.php`, `resources/views/components/program/buy-card.blade.php`, `resources/views/components/program/preview-player.blade.php` (baru), `resources/views/components/program/preview.blade.php` (**dihapus**), `resources/js/program-page.js` dan `resources/js/tracking.js` (ikut repo; produksi memakai bundelnya).
2. **Pasang `public/build/` seutuhnya** dari komit ini (`manifest.json` dan `assets/`): CSS menjadi `app-BKsuXD4n.css`, JS menjadi `program-page-Bso76M32.js` dan `tracking-DD0q_lV5.js`. **CSS `app` dipakai semua halaman**: diff selektornya +32/-41 (bagian 6): 41 yang hilang tidak dipakai view mana pun yang tersisa, 32 yang bertambah milik pemutar. Jangan menghapus aset lama (`app-BGFfTOuf.css`, `program-page-B14JSYRy.js`, `tracking-CQO8Vtr1.js`) pada rilis yang sama bila ada CDN atau cache halaman yang masih merujuknya; hapus setelah cache lewat.
3. **Kosongkan cache tampilan:** hapus isi `storage/framework/views/` (hanya berkas `*.php`; Blade dikompilasi ulang otomatis). Tanpa SSH, lewat File Manager.
4. **Cache peramban/CDN bila ada:** purge `/courses/*` dan `/build/*` (nama aset ber-hash, jadi CSS/JS baru otomatis dipakai, tetapi HTML yang di-cache masih merujuk aset lama).
5. **Tidak perlu perintah `artisan` apa pun** (tanpa `migrate`, `config:cache`, `route:cache`, `view:cache`, `storage:link`).
6. **Cek sesudah rilis** (halaman `/courses/professional-trainer`): (a) desktop: pemutar di hero kiri, flyer di atas harga, tanpa tombol "Pratinjau Kelas", harga dan Beli terlihat tanpa scroll; (b) ponsel: layar pertama seperti biasa, pemutar sesudah tombol Beli, lalu flyer; (c) DevTools, tab Network, sebelum klik: tidak ada `youtube.com`/`youtube-nocookie.com`, hanya satu gambar sampul; (d) klik: video diputar di tempat, tanpa modal; (e) kursus tanpa video tidak berubah; (f) bila GA4 dan Pixel aktif dan cookie disetujui: GA4 DebugView `video_start` dan Meta Pixel Helper `PreviewPlay` (**belum diuji dengan ID asli**, bagian 8).

### 12.2 Rollback

Kembalikan komit L-14 (`git revert`, atau pasang ulang berkas dari rilis sebelumnya: tiga view, `preview.blade.php`, dan `public/build/`), lalu kosongkan `storage/framework/views/` lagi. **Tidak ada data yang berubah**, jadi tidak ada yang perlu dikembalikan di basis data. Opsi sebagian: bagian 9.

### 12.3 Catatan konten untuk admin (bukan pekerjaan developer)

- Saat ini baru **Professional Trainer** yang punya video pratinjau. Kursus lain menampilkan pemutar setelah admin **menandai satu pelajaran video YouTube sebagai Pratinjau**, atau **mengisi "Video perkenalan"** (video perkenalan menang atas pelajaran Pratinjau).
- **Unggah sampul 16:9 yang menarik** (mis. foto trainer + judul besar) di pengaturan halaman program. Agar LCP ponsel tidak memburuk (11.6): **ukuran 960x540, WebP atau JPG terkompresi, sebaiknya <= 60 sampai 100 KB** (S9, S12). Tanpa unggahan, sampul memakai thumbnail YouTube `hqdefault`.
- Judul video (judul pelajaran Pratinjau) tampil di atas sampul pada desktop; bila sampul sudah memuat judul besar, judul overlay bisa menumpuk (S4: keputusan pemilik).
