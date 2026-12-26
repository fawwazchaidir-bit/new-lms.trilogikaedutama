# L-16c: kerangka umum, gambar, formulir di HP

Instruksi: "Instruksi Developer L-16: LMS nyaman di HP (Android dan iOS)", bagian 5 (sepuluh butir; semuanya dikerjakan). Basis `9cdaef5` (= `main`, memuat L-14 / PR #68). Hanya tampilan: **tanpa migrasi**, tanpa perubahan aturan nilai, akses, harga, pembayaran, pelacakan, atau PHP aplikasi (`app/`, `routes/`, `config/`, `database/` selisih 0 byte). Prinsip L-16: ubah tata letak di bawah `lg` (1024 px), pertahankan desktop dan seluruh fungsi.

Angka diukur di sandbox (Chromium + Playwright, PHP 8.3, MariaDB 10.11; MySQL 8.0.46 untuk suite). Bukti rinci: `docs/paket-e/bukti-l16c/a-angka.md` (kerangka, formulir, identitas) dan `b-angka.md` (gambar, validasi sertifikat), tangkapan layar `a-*.jpg` dan `b-*.jpg` di folder yang sama, harness `docs/paket-e/harness-l16c/`. Yang tidak dapat diverifikasi di sandbox ditandai **unverified** (bagian 10).

## Ringkasan hasil

| Butir | Sebelum | Sesudah |
|---|---|---|
| 1 Tinggi layar (T11) | `h-screen` = 100vh; preloader menunggu `load` (semua gambar): 5.663 ms bila gambar ditahan | `h-screen supports-[height:100dvh]:h-[100dvh]` di tiga layout (dvh terbukti menang di CSS hasil build); preloader hilang pada `DOMContentLoaded` atau paling lama 1,5 dtk: **707 ms** |
| 2 Gambar tak tampil (T9) | hero beranda, tentang, masuk, daftar diunduh di HP walau `hidden lg:block` (2.781 + 2.300 + 569 + 1.766 KB) | `<picture>` + GIF 1x1: **0 permintaan** di HP; 0 `<img>` tersembunyi yang diunduh di 41 halaman |
| 3 Gambar besar (T10) | HP 360: beranda 3.427, tentang 3.906, masuk 776, daftar 1.973 KB | **650, 729, 211, 211 KB** (target < 900/900/350/350); 15 WebP 631 KB; Lighthouse skor/LCP tidak berubah, bobot -72% sampai -89% |
| 4 Isian (T12) | 85 isian < 16 px di 41 halaman | **0** di 320x568, 360x640, 390x844, 640x360; desktop tetap 14 px |
| 5 Papan ketik | telepon Profil `type="text"`; tanpa `autocomplete` | `type="tel" inputmode="tel" autocomplete="tel"`; `name`, `email`, `current-password`, `new-password` di Profil, Daftar, Lupa sandi |
| 6 Dashboard | kartu "Program aktif" di y=763 (layar 640) | y=**323** (317 px terlihat); tombol "Lanjutkan belajar" pertama tetap di bawah lipatan (usul S7) |
| 7 About | `href="#"` | `route('about')` (peserta dan admin) |
| 8 Aksesibilitas (T16) | 92 tombol/tautan ikon tanpa nama di 360x640 | **16** (10 di kerangka kelas milik L-16a, 6 positif palsu harness); validasi sertifikat 11 -> 0; aksi utama >= 44 px di HP |
| 9 Identitas (T17) | `favicon.ico` 0 byte; tanpa apple-touch-icon dan theme-color | ICO sah (16/32/48), apple-touch-icon 180 px, `theme-color #8C1C1C`, lewat satu partial di 11 dokumen HTML |
| 10 Validasi sertifikat | PDF.js 3.11 dari CDN; bitmap = ukuran CSS (buram di 2x/3x) | PDF.js bundel Vite (malas, chunk dibagi dengan viewer kelas); bitmap = CSS x min(DPR,3): rasio **3,00** di DPR 3; 0 permintaan CDN; galat ramah + "Coba lagi" |

Desktop (>= 1024 px) tidak berubah: selisih piksel 0 pada semua halaman tanpa gambar baru; pada empat halaman dengan WebP baru <= 0,2% piksel beda (> 16/255) dan MAD <= 1 (galat pengodean, tata letak sama). Tes lama: **nol berkas tes lama diubah** (`git diff --name-status 9cdaef5...HEAD -- tests`: 9 `A`, tidak ada `M`/`D`). Suite penuh: lihat bagian 4.

## 1. Yang berubah

| Berkas | Perubahan |
|---|---|
| `resources/views/layouts/partials/identitas.blade.php` | BARU. `rel="icon"` (`favicon.ico`), `rel="apple-touch-icon"`, `theme-color #8C1C1C` |
| `resources/views/layouts/{app,user,admin,blank,classroom,guest,landing,program,symposium}.blade.php`, `auth/{login,register}.blade.php` | satu `@include` partial identitas sesudah `<title>` (di `classroom` HANYA satu baris, supaya tidak bentrok dengan L-16a); dua `shortcut icon` lama di `program` dan `symposium` dibuang |
| `resources/views/layouts/{app,user,admin}.blade.php` | `h-screen supports-[height:100dvh]:h-[100dvh]`; CSS `#preloader` `height:100vh` lalu `100dvh`; skrip preloader baru; `<noscript>` di akhir `<head>` |
| `resources/css/app.css` | SATU aturan di `@layer base`: isian >= 16 px di `max-width: 1023.98px` |
| `resources/views/welcome.blade.php`, `about.blade.php`, `auth/login.blade.php`, `auth/register.blade.php` | hero `<picture>` desktop-saja; `about1` dan `contact` WebP + `srcset`/`sizes` + lazy; thumbnail kursus unggulan lazy |
| `public/img/symposium/images/{hero,contact-page}/*.webp` | BARU: 15 berkas WebP (631 KB). Berkas asli TIDAK dihapus |
| `docs/paket-e/harness-l16c/make-webp.php`, `make-icons.php` | pembuat WebP dan ikon (GD), dapat diulang; hasilnya di-commit |
| `public/favicon.ico`, `public/apple-touch-icon.png` | favicon.ico 0 -> 1.081 B (ICO berisi PNG 16/32/48); apple-touch-icon 180x180 opak, 766 B |
| `resources/views/profile/edit.blade.php`, `auth/register.blade.php`, `auth/forgot-password.blade.php` | `type="tel" inputmode="tel"`, `autocomplete` |
| `resources/views/livewire/user/dashboard.blade.php` | `max-md:contents` + `max-md:order-1..5`; CTA 44 px di HP |
| `resources/views/components/{user,admin}/{navbar,sidebar}.blade.php`, `components/frontend/{navbar,mobile-menu,footer}.blade.php`, `livewire/notifications-dropdown.blade.php`, `courses/index.blade.php`, `about.blade.php` | About -> `route('about')`; `aria-label`; target sentuh HP |
| `resources/js/certificate-validate.js`, `vite.config.js` | BARU: entri Vite validasi sertifikat; terdaftar di `input` |
| `resources/views/livewire/certificate/validate.blade.php` | tanpa CDN; `certificatePdf`, `data-src`, `@push('scripts') @vite`; "Coba lagi"; tombol bagikan ber-`aria-label`, `shrink-0`, `flex-wrap` |
| `public/build/*` | dibangun ulang (komit terakhir kode; bagian 9) |
| `tests/Feature/Mobile/*Test.php` | BARU: 9 berkas (bagian 4) |
| `docs/paket-e/harness-l16c/{README.md,e2e.cjs,shoot.cjs,pixdiff.py}`, `docs/paket-e/bukti-l16c/*` | harness Chromium dan bukti |

Selisih 0 byte (diperiksa dengan `git diff --stat 9cdaef5...HEAD -- <jalur>`): `routes/`, `config/`, `database/`, `composer.json`, `composer.lock`, `package.json`, `package-lock.json`, `phpunit.xml`, `.github/`, `app/`, `resources/js/pdf-viewer.js`, `resources/views/livewire/classroom/*`, pemutar tes dan kuis. Kode uang D3, `Enrollment.php`, FMS, dan Gate/Kewenangan tidak tersentuh.

## 2. Keputusan (dan dasar ukurnya)

| ID | Keputusan | Alasan dan bukti |
|---|---|---|
| D1 | Tinggi layar: `h-screen supports-[height:100dvh]:h-[100dvh]`, **bukan** bentuk literal `h-screen h-[100dvh]` dari instruksi | Di CSS hasil build, Tailwind menerbitkan `.h-[100dvh]` (posisi 42.705) dan `.h-dvh` SEBELUM `.h-screen` (43.042), sehingga `vh` tetap menang pada spesifisitas yang sama. Bukti di Chromium (nilai `100dvh` -> 123 px dan `100vh` -> 456 px ditukar di CSS hasil build lalu `getComputedStyle`): literal = **456 px (vh menang: gagal)**; varian `supports-` = **123 px (dvh menang)** di layout user, admin, dan app. Varian terbit di area varian (±143.700), sesudah `.h-screen`; peramban tanpa dvh melewati blok `@supports` dan tetap memakai `h-screen`. Tidak menyentuh `app.css` (L-16a menambah di sana). Dijaga tes urutan CSS hasil build |
| D2 | Preloader: hilang pada `DOMContentLoaded` atau paling lama 1,5 dtk, bukan `load`; `pointer-events: none` saat memudar; `height:100vh; height:100dvh`; `<noscript>` menyembunyikannya | `load` menunggu semua gambar. Terukur (360x640): gambar ditahan 5-6 dtk: hilang 5.663 -> **707 ms**; `DOMContentLoaded` ditahan 4 dtk: **2.179 ms** (= 1.500 + 600 + ±80; batas yang dijanjikan); JavaScript mati: `display: none`. `<noscript>` awalnya salah tempat (sebelum CSS `#preloader`, terukur `flex`): dipindah ke akhir `<head>` dan dijaga tes |
| D3 | Isian >= 16 px: SATU aturan di `@layer base` dalam `@media (max-width: 1023.98px)`, tetapi **selektor ditinggikan**: `:is(input:not([type=checkbox],...), select, textarea):not([hidden])` (spesifisitas 0,2,1) | Bentuk sederhana `input, select, textarea` di `@layer base` TERBUKTI tidak cukup: di Tailwind 3 `@layer base` hanya memindahkan aturan ke posisi `@tailwind base`, sehingga utilitas `text-sm`/`text-xs` (0,1,0) mengalahkan selektor elemen (0,0,1) pada `select` dan `textarea`: 85 -> **24** isian < 16 px. Dengan selektor ditinggikan: **0**. Menyimpang dari "di `@layer base`"? Tidak: aturannya tetap satu dan di `@layer base`; yang ditambah hanya spesifisitas. Kotak centang, radio, rentang, warna, berkas, tersembunyi, gambar, dan tombol dikecualikan. Tidak ada isian ber-`text-base/lg/xl` (290 tag diperiksa): aturan tidak pernah memperkecil. Desktop: media query tidak aktif; selisih piksel Edit Kursus (36 isian) 0,000% di 1024/1280/1440. Di 768 dan 1023 px isian 14 -> 16 px (disengaja: "di bawah lg", termasuk tablet). Dukungan `:is()` dan daftar di `:not()`: Safari >= 14 / Chrome >= 88; peramban lebih lama membuang aturan itu (kembali ke keadaan sekarang, bukan lebih buruk) |
| D4 | Identitas: SATU partial di 11 dokumen HTML; ikon dari GD: huruf **putih** di atas marun `#8C1C1C` **opak** (turunan `public/img/TE.png`) | `TE.png` berhuruf hitam di latar transparan; iOS mengisi latar transparan dengan HITAM sehingga huruf hitam hilang. `#8C1C1C` = `primary` di `tailwind.config.js`. Tanpa `manifest.webmanifest` (itu L-16e, U2). Satu nilai `theme-color` untuk semua layout (S4) |
| D5 | Gambar: `<picture>` dengan dua `<source media="(min-width: 1024px)">` (WebP `srcset` berdeskriptor w + `sizes`, lalu berkas asli sebagai cadangan peramban tanpa WebP) dan `<img src>` GIF 1x1; `loading="lazy"` hanya di bawah lipatan; hero tanpa lazy, ber-`fetchpriority="high"` dan `width`/`height` | Pola L-14 (`preview-player.blade.php`): `display:none` pada pembungkus TIDAK mencegah `<img src>` diminta; tanpa `<source>` yang cocok, `<img>` memakai GIF (nol permintaan). Bentuk `(min-width: 1024px)` = breakpoint `lg` Tailwind dan dikenal semua peramban (bentuk rentang tidak dikenal Safari lama). `sizes`: hero beranda dan tentang `900px` (kotak `w-[900px]` tetap); kolom masuk/daftar `max(50vw, 100vh)` (sisi persegi yang dibutuhkan `object-cover`). Bukti pilihan kandidat di `b-angka.md`; di peramban tanpa dukungan `max()` di `sizes`, nilai tidak sah dan peramban jatuh ke `100vw` (memilih kandidat lebih besar, aman) |
| D6 | WebP mutu **85**, skala **terkali-alfa**, dibuat oleh `make-webp.php` (GD), hasilnya di-commit | RGB di bawah piksel transparan PNG hero berwarna HITAM; skala GD biasa mencampur hitam ke tepi potongan (halo gelap; SSIM 0,940). Skrip menskalakan komposit di atas hitam dan putih lalu memulihkan warna dan alfa: SSIM 0,990. Mutu 85 dipilih karena anggaran tidak menekan (total 631 KB << 3 MB): SSIM >= 0,972 (foto) dan >= 0,982 (ilustrasi); titik lutut q80, q85 = +25% ukuran untuk +0,004 SSIM demi paritas desktop. Idempoten (dijalankan dua kali: sha256 identik), tidak pernah memperbesar (`hero3` 640/960/**1024**, `contact` 526), berkas asli tidak disentuh. `bg-hero-multisquare.png` (45 KB) tidak diubah (S5) |
| D7 | Papan ketik: Profil `tel`+`inputmode`+`autocomplete="tel"`; `name`, `email`, `current-password`, `new-password`; **Daftar TIDAK punya isian telepon** (S1) | `auth/register` dan `RegisteredUserController` hanya `name`, `email`, `password`; menambah telepon = mengubah formulir, validasi, dan data. `ProfileUpdateRequest` (`phone` `nullable|string|max:20`) aman untuk `type="tel"`. Login, reset sandi, checkout (`tel-national`), dan inhouse sudah benar dan tidak diubah |
| D8 | Dashboard HP: `max-md:contents` pada `<header>` dan pembungkus dalamnya + `max-md:order-1..5`; DOM tidak berubah | `order` hanya bekerja antar saudara; kotak angka dan tombol ada DI DALAM `<header>`. `display: contents` menjadikannya saudara kartu tanpa memindahkan DOM (urutan Tab dan pembaca layar sama seperti sebelumnya; tautan "Lewati ke daftar program aktif" tetap pertama). Kartu "Program aktif" y=763 -> **323** (360x640), 709 -> 301 (390x844). Tombol "Lanjutkan belajar" pertama 1527 -> 1091: **tetap di bawah lipatan** (kartu kursus setinggi ±730 px di HP; memadatkannya menyentuh kotak thumbnail yang dikunci `DashboardThumbnailPersegiTest` dari L-12; usul S7). Dampak urutan Tab: fokus keyboard visual berbeda dari urutan DOM di HP (jarang dipakai; mitigasi tautan lewati) |
| D9 | `aria-label` Indonesia pada tombol/tautan ikon di komponen bersama; target sentuh >= 44 px aksi utama dan >= 24 px lainnya, hanya di HP (`max-md:`/`max-lg:`), dengan padding + margin negatif agar desktop tidak bergeser | Daftar diambil dari probe harness (kolom `noname`). Frasa "Lanjutkan belajar" tidak dipakai di atribut baru (tes lama menghitungnya tepat 2 kali). Ikon sosial footer, logo, dan "ke atas" tetap 40 px (di atas minimum 24 px) |
| D10 | Validasi sertifikat: entri Vite `certificate-validate.js` memuat PDF.js MALAS lewat impor dinamis dari chunk yang DIBAGI dengan `pdf-viewer.js` (tidak diubah); bitmap = CSS x min(DPR,3), batas 16 juta piksel; objek PDF.js di closure; `ResizeObserver`; galat ramah + "Coba lagi"; `@push('scripts') @vite` tak bersyarat | Halaman dibuka verifikator lewat QR di HP. Impor dinamis menjaga entri 3 KB: halaman tanpa pratinjau (formulir kosong, hasil nomor) TIDAK mengunduh PDF.js 468 KB dan worker 1.092 KB (diukur). `@push` di dalam akar komponen dan tak bersyarat karena hasil pencarian bisa muncul sesudah muat lewat Livewire. **Bug ditemukan harness dan diperbaiki:** `this.$el` di dalam metode yang dipanggil dari handler anak (`@click="retry()"`) menunjuk TOMBOL, bukan akar x-data ("getDocument - no url parameter provided"): akar kini diambil sekali di `init()` (dijaga tes). Bila entri sendiri gagal dimuat (jaringan putus), `x-data` cadangan menampilkan "Muat ulang halaman", bukan spinner abadi |
| D11 | `public/build` dibangun di komit TERAKHIR kode; berkas hash lama dihapus | Hash CSS berubah pada tiap perubahan view; `ProgramPreviewScriptTest` mensyaratkan himpunan berkas `assets/` == manifest. Build dari `storage/framework/views` kosong (Tailwind memindai tampilan terkompilasi); build kedua tidak mengubah `git status public/build`. `pdf-viewer-*.js` menyusut 471 KB -> 3,7 KB karena PDF.js pindah ke chunk bersama (sumber `pdf-viewer.js` tidak diubah satu byte); `@vite` otomatis menambah `modulepreload` untuk chunk itu |

## 3. Hasil ukur (ringkas; tabel lengkap di `a-angka.md` dan `b-angka.md`)

### Harness audit 41 halaman x 5 ukuran (sebelum -> sesudah)

| Ukuran | `inp<16` | `noname` | `clip` | `<24` | `<44` | doc > layar | galat JS |
|---|---|---|---|---|---|---|---|
| 320x568 | 85 -> **0** | 92 -> 16 | 66 -> 79 (a) | 104 -> 88 | 347 -> 293 | 0 -> 0 | 1 -> 1 (b) |
| 360x640 | 85 -> **0** | 92 -> 16 | 25 -> 24 | 104 -> 88 | 349 -> 296 | 0 -> 0 | 1 -> 1 (b) |
| 390x844 | 85 -> **0** | 92 -> 16 | 12 -> 11 | 104 -> 88 | 352 -> 299 | 0 -> 0 | 1 -> 1 (b) |
| 640x360 | 85 -> **0** | 90 -> 14 | 4 -> 3 | 110 -> 94 | 377 -> 324 | 0 -> 0 | 1 -> 1 (b) |
| 1440x900 | 85 -> 85 (desktop tetap) | 63 -> 10 | 2 -> 2 | 178 -> 177 | 585 -> 567 | 0 -> 0 | 1 -> 1 (b) |

(a) hanya halaman admin yang memang sudah terpotong (Edit Kursus 22 -> 35, Post-Test 13 -> 14): isian 16 px lebih lebar secara intrinsik di 320 px; di 360 px ke atas tidak bertambah. Perbaikan tata letaknya milik L-16d (baris `flex` tanpa `min-w-0`).
(b) `Sortable is not defined` di Kurikulum admin (CDN diblokir di sandbox): sama dengan sebelum. Syarat instruksi bagian 9.2: `docW` <= lebar layar di semua halaman dan ukuran (terpenuhi); `inp<16` = 0 di bawah `lg` (terpenuhi); tidak ada galat JS baru (terpenuhi). `clip` = 0 "selain hiasan": di luar halaman admin hanya tersisa satu `div` dekoratif di dashboard; sisanya di halaman admin (dashboard, kurikulum, edit kursus, nilai: milik L-16d).
`noname` sisa 16 di 360x640: 10 di `layouts/classroom.blade.php` (tautan kembali di 9 halaman kelas dan tombol tutup toast: L-16a) dan 6 positif palsu harness (tautan di `<details>` tertutup).

### Bobot halaman (HP 360x640, byte badan respons asal sendiri, tanpa font dan pihak ketiga)

| Halaman | Sebelum | Sesudah | Ambang | Lighthouse seluler (skor; LCP; 5 kali, median): sebelum -> sesudah |
|---|---|---|---|---|
| beranda | 3.427 KB | **650 KB** | < 900 | 98 -> 98; 2.045 -> 2.042 ms; bobot 3.430 -> 654 KiB |
| tentang | 3.906 KB | **729 KB** | < 900 | 100 -> 100; 1.531 -> 1.531 ms; 3.910 -> 733 KiB |
| masuk | 776 KB | **211 KB** | < 350 | 100 -> 100; 1.380 -> 1.382 ms; 778 -> 214 KiB |
| daftar | 1.973 KB | **211 KB** | < 350 | 100 -> 100; 1.381 -> 1.380 ms; 1.975 -> 214 KiB |

Jujur: skor dan LCP **tidak berubah** (gambar tersembunyi dulu bukan elemen LCP); yang berubah adalah kuota data pengunjung HP. Angka dengan `APP_DEBUG=true` (`livewire.js` 350 KB); di produksi `livewire.min.js` 149 KB menggantikannya (perkiraan, **belum diukur**). Halaman validasi sertifikat bertambah berat saat pratinjau tampil (590 -> 2.376 KB; PDF.js 468 + worker 1.092 + PDF 266): sebelumnya pratinjau tidak pernah tampil di sandbox (CDN diblokir); di produksi pustaka CDN lama berbobot setara, kini dari asal sendiri dengan cache panjang. Bobot halaman lain +2-4 KB (CSS app +6 KB).

### Desktop >= 1024 px

41 halaman x 1440x900/1280x800/1024x768 = 123 tangkapan: 120 identik per piksel (bagian A; 3 beda = hitung mundur halaman pembayaran). Bagian B (toleransi 16/255): halaman tanpa gambar baru 0 piksel; beranda 0,018-0,027% (MAD 0,09-0,14), tentang 0,084-0,113% (0,22-0,28), masuk 0,127-0,162% (0,61-0,65), daftar 0,044-0,074% (0,52-0,54): galat pengodean WebP q85 dan penskalaan pada daerah gambar; kotak hero tidak bergeser (900x672, 900x900, kolom 672x852). Ambang yang didokumentasikan: piksel > 16/255 beda <= 0,2% dan MAD <= 1.

## 4. Tes

**Baru (`tests/Feature/Mobile/`, 9 berkas, 57 metode; lulus di MariaDB DAN MySQL 8; tanpa HTTP keluar; tiap berkas diuji dengan mutasi):**

| Berkas | Metode | Menjaga |
|---|---|---|
| `TinggiLayarDanPreloaderTest` | 7 | kelas `supports-` di tiga layout dan tidak ada `h-screen` tanpa varian; CSS build memuat `@supports` SESUDAH `.h-screen`; CSS `#preloader`; skrip preloader (`DOMContentLoaded`, 1500, tanpa `load`); `<noscript>` terakhir; viewport tanpa `user-scalable`/`maximum-scale` |
| `IdentitasSitusTest` | 7 | partial; SETIAP dokumen HTML di `resources/views` (kecuali `emails/`) memuat partial tepat sekali; tanpa `shortcut icon`; ICO sah (>= 2 entri PNG valid); apple-touch-icon 180 px opak; `make-icons.php --cek`; tiga tag tepat sekali di enam halaman nyata |
| `AturanIsianHpTest` | 3 | satu aturan di `@layer base` dengan pengecualian dan `:not([hidden])`; ada di CSS build; tidak ada `!text-xs`/`!text-sm` pada isian |
| `PapanKetikDanAutocompleteTest` | 6 | `tel`/`inputmode`/`autocomplete` Profil; `name`/`email`/`new-password` Daftar dan TIDAK ada telepon (menjaga S1); Login tetap; Lupa sandi; checkout `tel-national`; semua token dalam daftar putih HTML |
| `DashboardUrutanHpTest` | 4 | kelas `max-md:contents`/`order-1..5`; akar `flex flex-col ... md:block`; seluruh isi tetap ada; urutan DOM tidak berubah; "Lanjutkan belajar" tetap 2 kali |
| `TautanAboutNavbarTest` | 4 | navbar peserta dan admin: `route('about')`, bukan `#` |
| `NamaAksesibelTombolIkonTest` | 9 | pemeriksa nama aksesibel = 0 di beranda, tentang, katalog, bantuan, dashboard, profil, dashboard admin; label spesifik; target sentuh |
| `GambarResponsifTest` | 8 | struktur `<picture>` di empat halaman; hero tanpa lazy dan berdimensi; gambar bawah lipatan lazy + srcset/sizes; thumbnail kursus lazy; setiap URL srcset ada, lebar == deskriptor, tidak memperbesar; berkas asli tidak dihapus, total WebP <= 3 MB dan tiap berkas <= 150 KB; alfa terjaga; `make-webp.php --cek` keluar 0 |
| `ValidasiSertifikatBundelTest` | 9 | tanpa CDN/`pdfjsLib`; `certificatePdf` + `data-src` + entri Vite + Coba lagi + cadangan; entri tak bersyarat tetapi chunk PDF.js tidak ada di HTML (malas); manifest (impor dinamis, chunk bersama, satu berkas > 400 KB); sumber memakai DPR, `MAX_PIXELS`, `$el` hanya di `init()`; entri < 8 KB; tombol bagikan; mode nomor tetap tanpa pratinjau dan tanpa UUID |

Penjaga tes yang membaca `public/build` memakai manifest/`Vite::asset`, bukan nama berhash: tetap benar sesudah build ulang.

**Tes lama yang berubah: TIDAK ADA** (`git diff --name-status 9cdaef5...HEAD -- tests` = 9 `A`). Teks "Mark Complete" dan "Watch to Complete" tidak disentuh. Tes lama yang dekat dengan perubahan dan sudah lulus tanpa diubah: `ProgramPreviewScriptTest` (himpunan berkas `assets/` == manifest; bundel `tracking`/`program-page` tidak berubah), `MarkCompleteButtonTest` (`Vite::asset('resources/js/pdf-viewer.js')` tetap di HTML), `Certificates/CertificateValidationTest` (mode nomor tanpa `pdfjsLib`/UUID/`whatsapp`; mode UUID memuat rute PDF dan tautan bagikan), `EnrollmentRenewalWindowTest` (frasa "Lanjutkan belajar" 2 kali), `DashboardThumbnailPersegiTest`, `AdminSidebarAlpineTest`, `Kewenangan/PenjagaStrukturKelasTest`, `QueueStuckBannerTest`, `BladeViewsCompileTest`, `Fms/FmsViewAssetsTest`, `GuestCheckoutTest`.

**Suite penuh** (`env -i`, DB dan storage milik sendiri; baseline `9cdaef5` = 6.320 lulus, 64.395 asersi, 0 gagal di kedua DB):

| DB | Lulus | Gagal | Asersi |
|---|---|---|---|
| MariaDB 10.11 | **6.377** | **0** | 65.665 |
| MySQL 8.0.46 | **6.377** | **0** | 65.665 |

Lulus = 6.320 + 57 tes baru = 6.377 (asersi 64.395 -> 65.665). Dijalankan pada komit `9ee4a76` (komit build); komit sesudahnya hanya harness (`docs/paket-e/harness-l16c/e2e.cjs`) dan dokumen: tidak ada kode aplikasi atau tes yang berubah.

**Harness Chromium** (`docs/paket-e/harness-l16c/e2e.cjs`): **262 lulus, 0 gagal** pada build final (kelompok A 90; kelompok B 172: B1 27, B2 68, B3 5, B4 32, B5 34, B6 6); B4 membandingkan dengan server dasar `9cdaef5` pada DB dan storage yang sama. Tangkapan layar dan angka: `bukti-l16c/`.

## 5. Daftar fitur yang wajib tetap berfungsi (instruksi bagian 8)

L-16c tidak mengubah ruang kelas, tes, pembayaran, atau logika apa pun; yang menyentuh halaman itu hanya satu baris `@include` di `<head>` dan atribut/kelas di komponen bersama. Hasil di bawah memisahkan apa yang DIBUKTIKAN dari apa yang tidak.

| Fitur | Hasil | Dasar |
|---|---|---|
| Video YouTube (putar, layar penuh, tombol selesai terkunci, pesan galat) | tidak diubah; halaman kelas termuat tanpa galat JS baru di 5 ukuran | audit 41 halaman; suite lama (termasuk `MarkCompleteButtonTest`) lulus. Pemutaran sungguhan YouTube: **unverified** (diblokir di sandbox) |
| Video unggahan `<video controls>` | tidak diubah | suite lama lulus; **unverified** di peramban (tanpa fixture video) |
| PDF kelas (pindah halaman, zoom, tajam di 3x, Hand Tool) | **bekerja** dengan chunk PDF.js bersama | e2e B6 di Chromium: halaman 1 dirender (bitmap = CSS x min(DPR,3), teks terbaca), "Next" pindah halaman, tanpa CDN, tanpa galat JS, di 390x844 DPR 3 dan 1440x900. Hand Tool dan zoom: `pdf-viewer.js` tidak diubah; **unverified** secara interaktif |
| Materi teks, gambar, blok kode | tidak diubah | audit: halaman `text` termuat; `hs` (tabel lebar 734 > 326) sama dengan sebelum (milik L-16b) |
| Tugas harian dan Tugas Akhir | tidak diubah | halaman `task` dan `final` termuat; suite lama lulus; unggah sungguhan di HP: **unverified** |
| Pre-Test, Post-Test, Kuis | tidak diubah | halaman termuat; suite lama (penilaian, timer, simpan otomatis) lulus; perilaku timer di HP fisik: **unverified** |
| Kunci urutan materi, pelajaran bonus, Mode Preview admin | tidak diubah | suite lama lulus |
| Syarat Kelulusan, modal selesai, sertifikat dan validasi QR | validasi QR **diperbaiki** (butir 10) | e2e B5; `CertificateValidationTest` lulus; PDF sertifikat tetap dari rute yang sama |
| Masa akses, Perpanjang Akses, Hubungi Admin | tidak diubah | suite lama lulus; "Lanjutkan belajar" tetap 2 kali di dashboard |
| Notifikasi, Profil, Pusat Bantuan, Dashboard | berfungsi; kini bernama aksesibel dan 44 px di HP | e2e kelompok A (90 asersi) dan B5; Profil: `type="tel"` tidak mengubah validasi `phone` |
| Beli tamu, kode promo, Midtrans Snap, menunggu VA, bukti bayar, banner cookie, pelacakan | tidak diubah (jumlah event pelacakan sama) | suite lama (`GuestCheckoutTest`, `TrackingAuditFixesTest`, checkout, pembayaran) lulus; halaman `checkout`, `payment`, `waiting`, `success` termuat; popup Snap dan banner cookie di HP: **unverified** (Midtrans diblokir) |
| Admin dan instruktur: semua menu sesuai peran, semua aksi di tabel | tidak diubah selain aturan isian >= 16 px (global) dan target sentuh hamburger/lonceng | suite lama (`Kewenangan/*`, `AdminSidebarAlpineTest`) lulus; 15 halaman admin termuat |

Pemeriksaan di 390 px **dan** 1440 px: e2e A/B dan audit memakai 360x640, 390x844, 320x568, 640x360, dan 1440x900. Pemeriksaan di **perangkat nyata** (instruksi bagian 9.3: iPhone Safari iOS 16.4+ dan Android Chrome; alur masuk -> video -> PDF -> materi -> tugas -> tes berbatas waktu dengan layar dikunci -> sertifikat; satu pembelian sampai layar pembayaran) **belum dilakukan oleh developer**; **pemilik menguji sebelum rilis**.

## 6. Kriteria instruksi (butir demi butir)

| # | Kriteria dari instruksi | Status |
|---|---|---|
| 1 | `dvh` menang bila didukung (periksa urutan CSS); preloader tidak menahan halaman (DOMContentLoaded atau <= 1,5 dtk) | **Terpenuhi** dengan bentuk `supports-[height:100dvh]:` (bentuk literal terbukti gagal: D1). Perilaku di Safari iOS/Chrome Android: **unverified** |
| 2 | `<picture>` `media="(min-width:1024px)"` + GIF 1x1 | **Terpenuhi** di beranda, tentang, masuk, daftar; probe 41 halaman: 0 gambar tersembunyi yang diunduh |
| 3 | WebP 640/960/1440 + `srcset`/`sizes` + `width`/`height`; lazy di bawah lipatan; hero tidak lazy; asli tidak dihapus; beranda dan tentang < 900 KB, daftar dan masuk < 350 KB | **Terpenuhi**: 650 / 729 / 211 / 211 KB (di sandbox, `APP_DEBUG=true`). Catatan: `hero3` maksimum 1024 (lebar asli) dan `contact` 526 (lebar asli) |
| 4 | semua input/select/textarea >= 16 px di bawah `lg`, satu aturan di `@layer base`; desktop tetap | **Terpenuhi**: 0 di empat ukuran HP; aturan satu dan di `@layer base`, selektor ditinggikan (D3). Zoom-saat-fokus iOS: **unverified** |
| 5 | `tel`/`inputmode`/`autocomplete` pada telepon di Profil **dan Daftar**; lengkapi `autocomplete` nama, email, sandi baru | **Sebagian, disengaja**: Profil selesai; **Daftar tidak punya isian telepon** (S1: tidak ditambah); `autocomplete` nama/email/sandi lengkap |
| 6 | kartu "Lanjutkan belajar" muncul di layar pertama HP (360x640); `order` di HP; isi tidak dihapus | **Sebagian**: kartu "Program aktif" naik ke layar pertama (y 763 -> 323, 317 px terlihat; 390x844: 544 px); tombol "Lanjutkan belajar" kursus pertama **tetap di bawah lipatan** di 360x640 (usul S7). Isi tidak dihapus; DOM tidak berubah |
| 7 | About -> `route('about')` | **Terpenuhi** (peserta dan admin) |
| 8 | `aria-label` semua tombol/tautan ikon; sentuh >= 44 px aksi utama, >= 24 px lainnya | **Terpenuhi untuk lingkup L-16c** (92 -> 16; sisa 10 di kerangka kelas L-16a dan 6 positif palsu); ikon per halaman admin milik L-16d. Aksi utama di halaman yang disentuh >= 44 px; sisa `<44` adalah kolom isian/ikon 40 px yang bukan aksi utama atau berada di lingkup PR lain |
| 9 | `favicon.ico` sah, `apple-touch-icon` 180 px, `theme-color` di semua layout lewat satu partial | **Terpenuhi** (11 dokumen HTML; dijaga tes yang menyisir seluruh `resources/views`). Tampilan ikon di iOS dan warna bilah: **unverified** |
| 10 | PDF.js bundel Vite (bukan CDN 3.11), render `devicePixelRatio` | **Terpenuhi**; rasio 3,00 di DPR 3; jalur galat ramah; bug "Coba lagi" ditemukan dan diperbaiki |

## 7. Usulan (S) dan bawaan konservatif (tidak berhenti untuk bertanya)

| # | Usulan | Bawaan | Cara membalik |
|---|---|---|---|
| S1 | "Daftar" tidak punya isian telepon (instruksi butir 5 menyebutnya) | TIDAK menambah isian (ubah formulir, validasi `RegisteredUserController`, dan data); `autocomplete` nama/email/`new-password` dilengkapi | PR terpisah bila pemilik ingin telepon saat daftar (kolom `users.phone` ada dan nullable) |
| S1b | `autocomplete` alamat Profil (`street-address`, `address-level1/2`, `postal-code`, `organization`) | tidak dikerjakan (tidak diminta) | tambah token di `profile/edit.blade.php` |
| S2 | tautan About `#` di `components/admin/navbar.blade.php` | ikut diperbaiki (berkas yang sama disentuh untuk `aria-label`) | kembalikan satu baris |
| S3 | rupa ikon situs | "TE" putih di atas marun `#8C1C1C` opak | ubah parameter `make-icons.php`, jalankan ulang, commit biner |
| S4 | `theme-color` satu nilai untuk semua layout (admin dan kelas ikut) | `#8C1C1C` | partial menerima `$themeColor` |
| S5 | `bg-hero-multisquare.png` (45 KB, atas lipatan) ke WebP | tidak diubah (target tercapai tanpanya; hemat ±35 KB di HP) | tambah ke `DAFTAR` di `make-webp.php` dan `<img srcset>` di `welcome:6`, `about:7` |
| S6 | `loading="lazy" decoding="async"` pada thumbnail kursus unggulan beranda | beranda saja (katalog dan dashboard tidak diubah) | hapus atribut atau perluas |
| S7 | tombol "Lanjutkan belajar" kursus pertama di layar pertama 360x640 | tidak dikejar (butuh memadatkan kartu kursus; menyentuh kotak thumbnail yang dikunci `DashboardThumbnailPersegiTest` dari L-12) | desain terpisah: thumbnail 96 px di samping judul di HP + ubah tes L-12 |
| S8 | target sentuh >= 44/24 px pada halaman lingkup L-16c | dikerjakan, hanya HP, margin negatif | hapus kelas |
| S9 | `min-h-screen` (100vh) di `layouts/guest`, masuk, daftar, validasi, hero beranda/tentang | tidak diubah (butir 1 hanya `h-screen`) | varian `supports-[height:100dvh]:min-h-[100dvh]` (JANGAN dipasang bersama `min-h-screen` tanpa varian: vh menang) |
| S10 | positif palsu harness: tautan di `<details>` tertutup dihitung `noname` | diperbaiki di `harness-l16c` saja | - |
| S11 | pratinjau sertifikat di HP hanya 208-238 px lebar (kartu bertumpuk `p-6` + `p-6` + `px-7`) | tidak diubah | `p-3 sm:p-6` pada kartu dalam (+23%) |
| S12 | `autofocus` di masuk/daftar/lupa sandi membuka papan ketik otomatis di Android | tidak diubah | hapus `autofocus` di bawah `lg` |
| S13 | sidebar off-canvas peserta/admin masih bisa difokus saat tertutup | tidak diubah | `x-bind:inert` di bawah `lg` |
| S14 | `rel="noopener"` pada tautan `target="_blank"` di footer dan tombol bagikan | ditambahkan bersama `aria-label` | hapus atribut |
| S15 | MIME `.webp` dan `.ico` di cPanel | `public/.htaccess` tidak diubah; periksa dengan `curl -I` sesudah rilis (bagian 9) | tambah `AddType image/webp .webp` |
| S16 | `livewire.js` dimuat di beranda dan tentang tanpa komponen Livewire | tidak diubah (layout `symposium` dipakai halaman Livewire juga) | pisahkan `@livewireScripts` per halaman |
| S17 | **BARU (B)**: `welcome.blade.php:310` merujuk `img/symposium/images/testimonials/testimonials-01.png` yang **tidak ada di repo** (404; ditemukan saat menulis tes "semua rujukan gambar ada") | tidak diubah (bukan lingkup; sudah ada sebelum PR ini) | tambah berkasnya atau ganti rujukan ke `testimonials-profile.png` |
| S18 | **BARU (B)**: tautan panah "Flexibel Learning" di `about.blade.php` ber-`href="#"` (kini bernama aksesibel, tujuannya belum ada) | tidak diubah | isi tujuan atau hapus tautan |
| S19 | **BARU (B)**: paginasi "Berikutnya" 38 px (tampilan paginasi bawaan framework) | tidak diubah | publikasikan tampilan paginasi dan tambah `min-h-[44px]` |

## 8. Cara membalik

Tidak ada migrasi dan tidak ada data yang berubah: pembatalan = memasang kembali paket sebelumnya. Per butir (revert komit lalu bangun ulang `public/build` dari `storage/framework/views` kosong):

- Tinggi layar/preloader: kembalikan kelas `h-screen` dan skrip `load` di tiga layout. Isian 16 px: hapus satu aturan di `app.css`. Dashboard: hapus kelas `max-md:*`. About/aria/sentuh: kembalikan atribut.
- Gambar: kembalikan `<img src>` asli di empat view (empat komit gambar); berkas WebP boleh tetap (tidak dirujuk, tidak berbahaya).
- Validasi sertifikat: revert komit validasi (kembali ke CDN 3.11) dan bangun ulang.
- Identitas: hapus `@include` di layout; `favicon.ico` 0 byte kembali bila perlu.

## 9. Langkah rilis

1. Rilis di luar jam ramai (peserta yang sedang mengerjakan tes memuat aset lama).
2. Ikuti `docs/SOP-RILIS-CPANEL.md`. Berkas biner yang ikut paket: `public/build/*` (baru), `public/img/symposium/images/**/*.webp` (15 berkas), `public/favicon.ico`, `public/apple-touch-icon.png`. Produksi tanpa Node/GD: semuanya sudah di-commit.
3. **Aset lama di `public/build/assets` JANGAN dihapus pada rilis yang sama** (`app-BKsuXD4n.css`, `pdf-viewer-C4jLnPV1.js`): halaman yang sedang terbuka masih memuatnya. Tes manifest di repo mensyaratkan komit tanpa berkas lama; penghapusan di server mengikuti SOP.
4. Sesudah rilis, periksa dengan `curl -I` (S15, **unverified**): `.../img/symposium/images/hero/hero1-960.webp` bertipe `image/webp`; `/favicon.ico` bertipe ikon (`image/x-icon` atau `image/vnd.microsoft.icon`); `/apple-touch-icon.png` 200 PNG; `/build/assets/pdf.worker.min-*.js` bertipe JavaScript (sudah dikeluarkan sebagai `.js`, bukan `.mjs`). Bila `.webp` bertipe salah, tambah `AddType image/webp .webp` di `public/.htaccess` (rilis `.htaccess` terpisah, SOP langkah 7).
5. Cache favicon: peramban dapat menahan `favicon.ico` 0 byte lama sampai kedaluwarsa; ikon baru muncul belakangan (tanpa `?v=`).
6. Uji di perangkat nyata (bagian 5): iPhone Safari iOS 16.4+ dan Android Chrome: tinggi layar (bilah alamat), tidak ada zoom-saat-fokus pada isian, ikon layar utama, pratinjau validasi sertifikat dari QR di jaringan lambat.

## 10. Yang tidak dapat diverifikasi di sandbox (**unverified**)

- Safari iOS dan Chrome Android sungguhan, HP fisik: `dvh` dengan bilah alamat bergerak (Chromium tanpa kepala: `vh` = `dvh`; yang dibuktikan hanya urutan kaskade); zoom-saat-fokus iOS pada isian < 16 px (diukur lewat ukuran huruf terhitung); tampilan `apple-touch-icon` dan warna `theme-color`; WebP dan `<picture>` di iOS 16.4; modul worker PDF.js di iOS; kanvas besar di perangkat berkapasitas rendah; `max()` di atribut `sizes` (peramban yang tidak mengenalnya memakai `100vw`: aman).
- `loading="lazy"`: "baru diminta saat didekati" di jaringan 4G nyata (ambang 1.250 px); Chromium tanpa informasi jaringan memakai ambang 3.000 px sehingga gambar di y=3.046 sudah diminta saat muat. Atribut dan perilaku setelah digulir terbukti.
- Bobot dengan kompresi server dan `livewire.min.js` produksi; font produksi (Inter, Plus Jakarta, Outfit); YouTube, Midtrans (popup Snap di HP), Meta, GA; MIME `.webp`/`.ico` di cPanel.
- Pembanding desktop halaman validasi sertifikat dengan pratinjau berhasil di kedua sisi (sebelum: pratinjau tak dapat tampil di sandbox). Ketajaman "lama" pada `b-sertifikat-kanvas-dpr3-lama-baru.jpg` disimulasikan (kode baru dengan DPR dipaksa 1) karena pustaka CDN lama tidak terjangkau.
- Hasil suite di CI GitHub (replika lokal MySQL 8 lulus).

## 11. Cara mengulang

```bash
php docs/paket-e/harness-l16c/make-webp.php            # membuat/memperbarui 15 WebP (idempoten); --cek hanya memeriksa
php docs/paket-e/harness-l16c/make-icons.php           # favicon.ico + apple-touch-icon.png; --cek hanya memeriksa
# Chromium: lihat docs/paket-e/harness-l16c/README.md (server uji lokal + DB sementara; KELOMPOK=A|B, CERT=<uuid>, BASE_SEBELUM=<server dasar>)
SANDI_UJI=... CERT=<uuid> BASE_SEBELUM=http://127.0.0.1:8001 node docs/paket-e/harness-l16c/e2e.cjs http://127.0.0.1:8000
env -i PATH="$PATH" HOME="$HOME" DB_DATABASE=<db uji> LARAVEL_STORAGE_PATH=<storage uji> php artisan test tests/Feature/Mobile
```
