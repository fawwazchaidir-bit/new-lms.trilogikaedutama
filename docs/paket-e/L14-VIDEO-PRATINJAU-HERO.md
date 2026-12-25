# L-14: video pratinjau tayang di hero halaman program (flyer tetap di kartu)

Instruksi: `docs/INSTRUKSI-DEV-L14-VIDEO-PRATINJAU-DI-HALAMAN-PROGRAM.md` (di branch auditor; belum di `main`), tata letak **versi B** yang disetujui pemilik. Basis `main` @ `826df75`. Hanya tampilan: tanpa migrasi, tanpa perubahan logika akses, harga, checkout, data, atau kode uang D3. `app/` (termasuk `app/Support/ProgramPage.php`), `routes/`, `config/`, `database/`, `composer.*`, `phpunit.xml`, dan `.github` **tidak disentuh** (diff 0 byte).

Keputusan pemilik (25 Des 2026): **U1** video diputar setelah diklik (facade), **U2** di ponsel video tampil setelah tombol Beli (layar pertama tidak berubah), **U3** flyer dipertahankan di atas harga, **U4** event pengukuran putar video hanya bila persetujuan cookie ada.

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
| `tests/Feature/ProgramPreviewPlayerTest.php`, `ProgramPreviewScriptTest.php` | BARU (42 tes) |
| `tests/Feature/ProgramFlyerViewTest.php` | dua tes lama diganti (bagian 4) |
| `docs/paket-e/harness-l14/` | harness Chromium mandiri (`e2e.cjs`, `seed.php`, `README.md`) |

### Perilaku

- **Desktop (lg ke atas, >= 1024 px):** pemutar 16:9 di kolom kiri hero, maksimal 680 px, sudut 18 px, bayangan lembut, jarak 28 px di atas dan 22 px di bawah (ke baris alumni). Kartu harga di kanan: flyer tetap di atas harga (E20, termasuk `--flyer-reserve`), tombol "Pratinjau Kelas" dihapus; tanpa flyer kartu langsung mulai dari harga. Kartu tetap sticky.
- **Ponsel (< 1024 px):** layar pertama tidak berubah (label, judul, harga, tombol Beli). Urutan setelah tombol Beli: **pemutar 16:9 selebar kartu, flyer (bila ada), kartu promo**. Bar beli melekat tidak berubah.
- **Facade:** awalnya hanya sampul + tombol play besar + label "Putar pratinjau kelas" (judul video di hero bila muat, dua baris; di ponsel hanya label). Saat diklik atau Enter/Spasi, iframe `https://www.youtube-nocookie.com/embed/{id}?autoplay=1&rel=0&playsinline=1` dibuat **di kotak 16:9 yang sama**, tanpa modal. **Tidak ada permintaan ke YouTube sebelum klik**; hanya gambar sampul yang dimuat. Sampul = `preview_poster` unggahan admin atau thumbnail YouTube `hqdefault` (yang sudah ada), tanpa `loading="lazy"`.
- **Aksesibilitas:** tombol sungguhan (`<button type="button">`), `aria-label="Putar pratinjau kelas"`, cincin fokus terlihat (`:focus-visible`), seluruh kotak 16:9 adalah target klik (kapsul label `min-h-[44px]`), iframe ber-`title="Pratinjau kelas"`, `allow="autoplay; encrypted-media; picture-in-picture; fullscreen"`, `allowfullscreen`; fokus pindah ke iframe sesudah diputar.
- **Pengukuran (U4):** saat diputar, **hanya bila persetujuan cookie sudah diberikan**: GA4 `video_start` (`video_title` dipotong 100 karakter, `course_id`) lewat `gtag` yang ada, dan Meta Pixel kustom `PreviewPlay` (`content_ids` = id kursus). Tanpa `currency`/`value`/`items`, tanpa data pribadi, tanpa CAPI (server tidak tersentuh; ada tes yang menjaga `PreviewPlay`/`video_start` tidak muncul di `app/`).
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
| D10 | Cincin fokus = elemen terpisah di atas gambar (`ring-4 ring-inset ring-white`, `opacity-0 group-focus-visible:opacity-100`) | `ring` pada `<button>` sendiri tertutup `<img>` dan `overflow-hidden` memotong ring luar |
| D12 | Pemutar dirender untuk semua pengunjung selama `preview()` tidak null (termasuk peserta terdaftar, kursus gratis, `contactAdmin`) | instruksi: "berlaku hanya bila preview() tidak null"; perilaku lama juga untuk semua pengunjung; tanpa percabangan baru (usulan S5) |

Penyimpangan dari rancangan (`DESAIN.md`): **tidak ada** pada perilaku atau markup. Tambahan pelaksana: tes bundel hasil build (bagian 5), skenario pixel nyata di harness, dan komentar `buy-card` yang menjelaskan bahwa `flyerReserve` kini konservatif.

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

Catatan konten untuk admin (bukan developer): saat ini baru *Professional Trainer* yang punya video pratinjau. Kursus lain menampilkan pemutar setelah admin menandai satu pelajaran video YouTube sebagai Pratinjau atau mengisi "Video perkenalan". Sampul 16:9 <= 100 KB (mis. 960x540) disarankan: LCP ponsel kini ditentukan bobot sampul.

## 4. Tes lama yang diubah (didaftar satu per satu)

Aturan: tes lama tidak boleh diubah kecuali yang mengunci "tombol pratinjau di bawah flyer" atau "poster pratinjau di kartu". Hanya **dua** tes, keduanya di `tests/Feature/ProgramFlyerViewTest.php`; diganti **minimal dan tidak lebih lemah** (asersi pengganti setara atau lebih ketat). Jumlah tes di berkas itu tetap 17. Berkas lain di `tests/` hanya **ditambah** (`git diff --name-status 826df75...HEAD -- tests`: 1 M, 2 A).

1. `test_tombol_pratinjau_di_bawah_flyer_dan_tidak_menimpanya` -> **`test_blok_flyer_tidak_lagi_memuat_tombol_pratinjau_dan_pemutar_ada_di_hero_dan_kartu_ponsel`**. Alasan: tes lama mengunci tombol "Pratinjau Kelas" sebagai anak langsung blok flyer, tepat satu `[data-preview-open]`, `data-preview-dialog` dan `data-preview-stage`; semua itu justru yang dihapus L-14 (terbukti: `assertCount(1, //*[@data-preview-open])` mendapat 2). Pengganti: flyer tetap ada; blok flyer hanya berisi satu anak (tautan flyer) tanpa `[data-preview-open|hero|card]`; teks "Pratinjau Kelas" tidak ada di halaman; tepat satu `[data-preview-hero]` di luar kartu (kelas `hidden lg:block`) dan satu `[data-preview-card]` di kartu (`lg:hidden`); dua tombol `<button>` ber-`data-video-id` = ID; tanpa `<iframe`, `<dialog`, dan penanda modal.
2. `test_tanpa_flyer_pratinjau_tetap_poster_dan_tombol_di_atas_seperti_e6` -> **`test_tanpa_flyer_kartu_mulai_dari_harga_dan_pemutar_pindah_ke_hero_dan_sesudah_catatan_beli`**. Alasan: tes lama mengunci "poster pratinjau di kartu, di atas harga" (E6), yang dihapus L-14. Tes itu sebenarnya tidak patah, tetapi lulus **kebetulan** (tombol hero kini lebih awal di DOM daripada `data-price`) dan namanya menyesatkan. Pengganti: tanpa `[data-flyer-block]`; anak pertama kartu memuat `[data-price]` tanpa gambar atau tombol pratinjau di atasnya; pemutar hero ada di luar kartu, pemutar kartu SESUDAH `[data-buy-note]`; sampul `hqdefault` hanya di `<source srcset>` (dua kali), bukan `<img src>`.

Semua tes lama lain tidak diubah dan lulus, termasuk yang paling berisiko: `ProgramFlyerReserveTest` (370+58, 1091), `ProgramPageDesignDTest` (`data-preview-open`, `data-video-id`, `ytimg.com` tidak ada saat sampul unggahan), `CourseProgramContentAdminTest`, `TrackingAuditFixesTest`, `GoogleTrackingTest`, `MetaTrackingTest`, `ProgramPageAuditFixesTest`.

## 5. Tes dan harness

- `ProgramPreviewPlayerTest` (34 kasus): video + flyer (pemutar di hero, flyer di kartu tanpa "Pratinjau Kelas", tanpa iframe dan modal); video tanpa flyer (kartu mulai dari harga); **tanpa video** (empat kasus, dengan dan tanpa flyer: tidak ada pemutar, `<picture>`, `<source>`, atau jejak YouTube; susunan anak kartu seperti sebelum L-14); video perkenalan admin menang atas pelajaran Pratinjau; peserta terdaftar, kursus gratis, dan `contactAdmin` tetap benar; hanya ID video yang sampai ke halaman; salinan tersembunyi hanya GIF data URI dan URL sampul hanya di `source/@srcset`; **tepat satu `<source>` cocok pada 13 lebar layar** (320 sampai 1920, termasuk 1023,98 dan 1024,02); tanpa `loading="lazy"`/`fetchpriority`; judul ber-HTML ter-escape (teks dan atribut); urutan DOM ponsel (tombol Beli, catatan, pemutar, flyer, kartu promo) dan hero (judul, subjudul, pemutar, alumni); tombol sungguhan, `aria-label`, target besar, cincin fokus; sampul unggahan admin vs `hqdefault`; komponen modal lama sudah tiada.
- `ProgramPreviewScriptTest` (8 tes): sumber `program-page.js` (regex ID, URL nocookie, `allow`, `focus`, `stopPropagation`, tanpa modal, tanpa `CustomEvent`), sumber `tracking.js` (pemetaan tanpa `currency/value/items`, guard `metaLoaded`/`googleLoaded`, `trackCustom` dan `gtag('event')` polos hanya di dua pembantu, tanpa jaringan baru), bundel hasil build (`manifest.json` -> `PreviewPlay`, `video_start`, `youtube-nocookie.com/embed`, kelas CSS pemutar, isi `public/build/assets` sama dengan manifest), dan `app/` tidak memuat `PreviewPlay`/`video_start`.
- Dijalankan di **MariaDB 10.11 dan MySQL 8.0.46**: berkas tes terarah (59 berkas: program, flyer, pratinjau, tracking, header keamanan, YouTube, masa akses) **1.385 lulus (8.841 asersi) di kedua DB**. Baseline suite penuh di `826df75`: 6.273 lulus (63.009 asersi) di kedua DB; target = 6.273 + 42 tes baru = 6.315, 0 gagal (suite penuh dijalankan tahap berikutnya).
- **Harness Chromium** `docs/paket-e/harness-l14/e2e.cjs` (mandiri; lihat README di sana): 68 asersi lulus dengan konfigurasi pelacakan, 62 tanpa (kelompok event dilewati), 0 gagal. Mencakup: nol permintaan ke YouTube/Google/Meta sebelum klik; satu sampul nyata per viewport (1440, 1024, 1023, 390: `currentSrc` salinan tersembunyi = GIF data URI, tepat satu permintaan sampul); klik, Enter, dan Spasi membuat iframe di kotak 16:9 yang sama (680x383 hero) tanpa modal, fokus pindah ke iframe, tanpa lonjakan ukuran; `aria-label` dan cincin fokus saat Tab; layar pertama ponsel dan urutan Beli -> pemutar -> flyer; harga dan Beli terlihat di 1440x900; CLS 0; event: belum memilih dan ditolak = 0, disetujui (cookie) = `PreviewPlay` {content_ids} dan `video_start` {video_title, course_id} tepat sekali tanpa `currency/value/items`, banner Setuju lalu putar, klik ganda, ID video tidak sah, pixel nyata tanpa perekam; ubah ukuran jendela setelah diputar (satu pemutar aktif, tanpa unduh ulang sampul); kursus tanpa video tidak berubah; 0 galat konsol aplikasi. Dijalankan terhadap kursus fixture A (kartu terpadat), A2 (replika mockup), dan B (sampul `i.ytimg.com`, tanpa flyer): semuanya lulus. Pada kode **sebelum** L-14 harness gagal (tidak ada pemutar hero), jadi bukan asersi kosong.
- Catatan metode: Google, YouTube, dan Meta tidak terjangkau dari sandbox; semuanya dipalsukan lewat `page.route`, dan `fbq` diganti perekam (`addInitScript`) agar `fbevents.js` tidak diunduh.

## 6. Build `public/build` dan audit CSS

Hosting tanpa Node memakai `public/build` yang di-commit. Prosedur: kosongkan `storage/framework/views/*.php` (Tailwind ikut memindainya), pastikan `node_modules` ada, `npm run build`. **Build kedua dari keadaan bersih menghasilkan berkas identik** (hash sama), jadi job CI `build-check` akan sinkron.

| Berkas | Sebelum (`826df75`) | Sesudah |
|---|---|---|
| CSS | `app-BGFfTOuf.css` 167.335 B | `app-_tCiXosV.css` 167.459 B |
| `program-page` | `program-page-B14JSYRy.js` 2.529 B | `program-page-DiX5CyA7.js` 2.682 B |
| `tracking` | `tracking-CQO8Vtr1.js` 3.805 B | `tracking-BRwk6G0D.js` 4.207 B |

**Selisih selektor CSS: +24 dan -41** (2.058 -> 2.041 selektor). Audit memakai `postcss` pada kedua berkas, lalu `grep` setiap kelas yang hilang di `resources/`, `app/`, `routes/`, `config/`, dan view paginasi vendor yang dipindai Tailwind (455 berkas): **0 pemakai untuk 41 dari 41 kelas**. Kontrol positif: regex yang sama menemukan ke-20 kelas modal pada `preview.blade.php` lama.

- **+24 milik pemutar:** `.bottom-3 .left-5 .mb-[22px] .mt-7 .h-[84px] .w-[84px] .max-w-[680px] .rounded-[inherit] .bg-[#1A0D0E] .bg-[#C80F2E] .bg-black/55 .from-black/55 .via-black/10 .to-black/55 .leading-[1.2]`, tiga `shadow-[...]`, `.ring .ring-4 .ring-inset .ring-white`, `[text-shadow:...]`, `.group-focus-visible:opacity-100`.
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

### Risiko yang diketahui

- **LCP ponsel bergantung pada bobot sampul.** Elemen LCP berpindah dari flyer ke sampul. Angka tahap desain (Lighthouse 13.9.1, emulasi ponsel, throttling simulasi, kursus A2, median): sebelum 1.576 ms; sesudah dengan sampul unggahan berat 198 KB **2.853 ms (lebih buruk)**; dengan sampul 10,7 KB (setara `hqdefault`) **1.335 ms (lebih baik)**; CLS 0 di semuanya. Kesimpulan: sampul <= ~40 KB setara flyer WebP 44 KB, sampul berat memperburuk LCP. Mitigasi: catatan konten (sampul 16:9 <= 100 KB, S9) dan opsi S2/S3. Angka Lighthouse sandbox bersifat perbandingan, bukan angka produksi; **LCP dengan `i.ytimg.com` sungguhan tidak dapat diverifikasi di sandbox (unverified)**. Lighthouse akhir 5 kali per kursus ada di `docs/paket-e/bukti-l14/` (tahap Bukti; belum ada pada komit ini).
- Tangkapan layar sebelum/sesudah (1440x900, 390x844, ponsel setelah scroll), diff HTML kursus tanpa video terhadap `826df75`, dan pengukuran 7 viewport lengkap juga dilampirkan tahap Bukti di `docs/paket-e/bukti-l14/`.

## 8. Tidak dapat diverifikasi (jujur)

- **Peramban non-Chromium**: Firefox dan WebKit tidak terpasang. `<picture>` + `media`, `ring-inset`, `line-clamp`, `aspect-video` adalah fitur standar dan bentuk `not all and (...)` sengaja dipilih agar aman di Safari lama, tetapi tidak diuji di sana.
- **Jaringan sungguhan**: `i.ytimg.com`, `youtube-nocookie.com`, `connect.facebook.net`, `googletagmanager.com` tak terjangkau; seluruhnya dipalsukan. Pemutaran video nyata (kebijakan autoplay iOS/Android, `playsinline`), GA4 DebugView, dan Meta Pixel Helper dengan ID asli: belum diuji.
- **Perangkat sentuh dan pembaca layar nyata**: tidak diuji (hanya atribut ARIA dan fokus keyboard). `matchMedia('change')` diuji dengan `setViewportSize`, bukan memutar tablet.
- Warisan (bukan L-14): bila pengunjung menarik persetujuan di halaman yang sama (membuka lagi banner lalu "Tolak"), skrip yang sudah dimuat tidak dibongkar dan event berikutnya tetap terkirim; berlaku untuk semua event yang ada.

## 9. Cara membalik atau menyesuaikan

- **Balik semuanya:** `git revert` komit L-14 (kode, build, dokumen), lalu `public/build` kembali ke bundel lama. Tanpa migrasi, tidak ada data yang perlu dikembalikan.
- **Pemutar saja disembunyikan di ponsel atau bagi peserta:** S5 (`@unless ($page->enrolled)` pada dua pemanggilan komponen), lalu bangun ulang CSS bila ada kelas yang tak terpakai.
- **Tanpa pelacakan putar:** hapus atribut `data-track="preview_play"` di komponen; `tracking.js` tidak perlu diubah.
- **Bila CSP dipasang di masa depan** (sekarang tidak ada CSP, dicatat sengaja di komentar `SecurityHeaders`): `img-src 'self' data: https://i.ytimg.com` (GIF data URI dan thumbnail), `frame-src https://www.youtube-nocookie.com`, dan skrip pelacakan seperti sebelumnya.
