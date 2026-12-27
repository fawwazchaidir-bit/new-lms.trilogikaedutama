# L-16d: panel admin dan instruktur nyaman di HP

Bagian 6 dari "Instruksi Developer L-16: LMS nyaman di HP (Android dan iOS)". Dasar: `498df0c` (= `origin/main`: L-13, L-15, L-16a, L-16c, L-17). Hanya Blade, satu blok CSS, satu opsi JS inline, aset hasil build, dan tes: tanpa PHP produksi, tanpa migrasi, tanpa rute, Gate, Policy, atau middleware yang berubah.

Dokumen ini terbagi dua: **Bagian A** (di bawah; hover-none, kepala halaman, tab, tabel bergulir, handle seret, modal) dan **Bagian B** (kartu pengganti tabel harian dan kontrol Post/Pre-Test; ditulis pelaksana B, lihat akhir dokumen).

Semua angka DIUKUR (Chromium Playwright, emulasi sentuh `isMobile` + `hasTouch`, data uji lokal pada MariaDB 10.11), kecuali yang ditandai `unverified`. Alat ukur dan fixture ada di luar repo; yang masuk repo adalah harness yang dapat diulang (`docs/paket-e/harness-l16d/`), tes PHPUnit, dan bukti (`docs/paket-e/bukti-l16d/`).

## A.1 Ringkasan keputusan (bagian A)

| # | Keputusan | Bukti terukur |
|---|---|---|
| D1 (T13) | `[@media(hover:none)]:opacity-100` pada atribut class yang memuat `opacity-0 group-hover:opacity-100`, di KELIMA lokasi. Desktop (hover tersedia) tetap hover | Sentuh 360x640: 45 kontrol aksi pelajaran per kursus (15 x Pratinjau/Ubah/Hapus) dari **0 tampak menjadi 45 tampak**, semuanya >= 44 px; desktop 1440 mouse: opasitas 0 lalu 1 saat baris di-hover |
| D2 (T14) | Kepala halaman `flex-col` di bawah lg dan `lg:flex-row` dari lg; wadah tombol `max-lg:flex-wrap`; tab Edit Kursus bergulir; tabel Nilai di `overflow-x-auto` | `clip` (elemen kasatmata terpotong di tepi kanan) 360x640: Kurikulum 6 -> 0, tab Edit Kursus 7 -> 0, Nilai 21 -> 0; 320x568: Kurikulum 16 -> 0, Edit Kursus tab Info 9 -> 0, Nilai 21 -> 0 |
| D4 | Tabel panel yang bukan kartu: kolom pertama `sticky` + bayangan tepi di bawah lg | Tujuh tabel: kolom pertama tetap di tepi kiri setelah digulir 240 px, lebar <= 60% wadah |
| D6 (butir 5) | Sortable: `delay: 150`, `delayOnTouchOnly: true`, `touchStartThreshold: 5`; handle `.drag-handle` 44 px di bawah lg | SortableJS ASLI 1.15.0 + sentuh CDP: gulir dari handle **0 -> 135 px**, seret setelah menahan 300 ms tetap mengubah urutan, mouse desktop tetap seret langsung |
| D7 (butir 6) | Dua kelas di `app.css` (`.modal-hp`, `.modal-hp-foot`) dipasang pada 19 dari 20 modal | 16 pembuka x 3 ukuran: panel `left = 0`, `width = layar`, tidak lebih tinggi dari layar, Simpan `sticky` dan terlihat tanpa menggulir |
| D8 | Tanpa PHP produksi, tanpa migrasi | `git diff 498df0c...HEAD -- app routes database config` kosong |

## A.2 T13: tombol yang hanya muncul saat hover

**Inventaris** (`grep -rn "group-hover" resources/views` dan penyisiran atribut `class`): tepat LIMA lokasi berpola `opacity-0 group-hover:opacity-100`, semuanya di panel admin:

| # | Berkas:baris (sesudah perubahan) | Elemen | Aksi |
|---|---|---|---|
| 1-3 | `livewire/admin/course-curriculum.blade.php` (baris pelajaran) | Pratinjau (`<a target=_blank>`), Ubah, Hapus (`wire:confirm`) | Mode Preview kelas, `openLessonModal`, `deleteLesson` |
| 4 | `livewire/admin/course-curriculum.blade.php` (modal pelajaran, jenis Teks) | hapus gambar artikel `w-6 h-6` | `removeArticleImage` |
| 5 | `livewire/admin/help-center/article-manager.blade.php` (modal artikel) | hapus gambar artikel `w-6 h-6` | `removeArticleImage` |

Yang lain di panel hanya mengganti warna/skala (`dashboard.blade.php` ikon, `course-curriculum` `group-hover:scale-110`); `layouts/admin.blade.php` dan `components/admin/*` tidak memuat `group-hover`. Di LUAR panel hanya `components/floating-whatsapp.blade.php` (label WhatsApp `hidden sm:block group-hover:block`: di bawah 640 px label baru muncul saat hover, di HP tak pernah): dicatat sebagai usul S7, tidak dikerjakan di PR ini.

**Cara.** Varian arbitrer Tailwind `[@media(hover:none)]:opacity-100` ditambahkan pada atribut class yang sama. Ia terbit PALING AKHIR di CSS (sesudah `.opacity-0` dan sesudah `.group:hover .group-hover:opacity-100`), jadi menang pada spesifisitas sama. Ditolak: `future.hoverOnlyWhenSupported` (mengubah CSS seluruh situs), kelas hook di `app.css` (titik konflik dengan #74), dan "selalu tampak" (mengubah desktop).

**Konteks emulasi.** Di konteks Playwright `isMobile + hasTouch`, `matchMedia('(hover: none)')` dan `(pointer: coarse)` benar-benar `true`; di desktop keduanya `false`. `Emulation.setEmulatedMedia` CDP TIDAK mengubah hover/pointer di Chromium ini, jadi harness memakai konteks sentuh. Di perangkat nyata iOS Safari dan Chrome Android melaporkan `hover: none` untuk layar sentuh utama (`unverified`); laptop sentuh yang penunjuk utamanya mouse melaporkan `hover: hover` dan tetap memakai hover (bukan regresi).

**Kurikulum di HP (agar tombol yang kini tampak benar-benar terpakai).** Di bawah lg baris pelajaran dibungkus: aksi pindah ke baris kedua selebar penuh, tiap tombol 44 px berlatar putih dan berbingkai, judul boleh membungkus, lencana "Tayang di halaman program" boleh membungkus, ikon jenis 40 px, padding baris 12 px; tombol Ubah/Hapus modul 44 px. Ketukan sentuh nyata: Hapus memunculkan konfirmasi `wire:confirm` (dibatalkan; pelajaran tidak terhapus), Ubah membuka modal pelajaran, Pratinjau menuju kelas di tab baru.

## A.3 T14: kepala halaman, tab Edit Kursus, tabel Nilai

Terukur SEBELUM di 360x640: Kurikulum `clip` 6 (tombol Nilai, Tugas Harian, Tugas Akhir, Tambah Modul melewati layar), tab Edit Kursus 7 (terpotong dan tidak dapat digulir: "Tugas Harian" di luar layar), tabel Nilai Peserta 21 (9 kolom 844 px di kotak `overflow-hidden`: Grade, Status, Aksi tak terjangkau). `<main>` admin (`overflow-x-hidden`) memotong isi tanpa gulir mendatar, jadi `scrollWidth` selalu sama dengan lebar layar dan hanya angka `clip` yang mengukurnya.

| Berkas | Perubahan (semua tanpa efek di >= lg) |
|---|---|
| `course-curriculum`, `admin/courses/edit`, `course-grade-viewer` (kepala) | `flex flex-col max-lg:gap-* lg:flex-row lg:items-center lg:justify-between`; wadah tombol Kurikulum `flex max-lg:flex-wrap` (awalan `max-lg:` WAJIB pada `flex-wrap`/`gap`: tanpa itu tombol Kurikulum pecah dua baris di 1024-1440, tertangkap pembanding piksel pada purwarupa) |
| `user-manager` (kepala) | `md:flex-row md:items-center` -> `lg:flex-row lg:items-center` dan kontrol `max-lg:flex-wrap` (di 640-1023 isian cari + peran + status + tombol meluber) |
| Kepala satu-tombol (Kursus, Kategori, Promo, Artikel dan Kategori Bantuan) dan kepala daftar soal (Post-Test, Pre-Test, Kelola Pertanyaan) | `max-lg:flex-wrap max-lg:gap-*` |
| `admin/courses/edit` (tab) | `<nav class="-mb-px flex flex-nowrap space-x-1 max-lg:overflow-x-auto">`, tautan `shrink-0 whitespace-nowrap`, tab aktif `aria-current="page"` dan digulirkan ke tengah lewat `x-init="$nextTick(...)"`. `$nextTick` WAJIB: saat `x-init` berjalan induk masih `x-cloak` (`display:none`), ukuran belum ada dan gulir tak berefek. Hanya `<nav>` yang digulir (`scrollLeft`), bukan `scrollIntoView` yang ikut menggulir `<main>`. Tab Edit Kursus ada di halaman pembungkus, bukan di komponen `course-edit` |
| `course-grade-viewer` (tabel) | `<div class="overflow-x-auto">` DI DALAM kotak bersudut bulat `overflow-hidden` |
| `course-edit` (thumbnail), `course-program-content`, `course-instructor-profile`, `course-testimonial-manager`, `alumni-code-checker`, filter `course-manager` dan `promo-code-manager` | perbaikan 320 px: baris thumbnail membungkus; isian berkas `max-lg:w-full max-lg:min-w-0`; `max-lg:min-w-0` pada isian `flex-1`; `min-w-[min(280px,100%)]` (sama dengan 280 px di desktop, tidak melebihi kotak di 320) |

**Sesudah** (e2e A2-A4): kepala `flex-direction: column` di 360 dan 640, `row` di 1024 dan 1440, tanpa tombol melewati layar; di 320, 360, 640 nav tab `overflow-x: auto`, bisa digulir, tepat satu `aria-current="page"` (yang benar untuk keempat nilai `?tab=`), tab aktif tampak penuh (`scrollLeft` 284 di 360x640 untuk "Tugas Harian"), `main.scrollTop` tetap 0; ketukan sentuh pada tab di luar layar berpindah halaman; desktop: nav tidak bergulir. Tabel Nilai: bisa digulir, setelah digulir ke ujung kolom Grade, Status, Aksi dan tombol "Hitung Ulang" masuk ke wadah (320, 360, 640).

## A.4 Tabel lain: gulir ke samping dengan kolom pertama menempel

Hampir semua tabel panel sudah di `overflow-x-auto` (lebar 521-1184 px di wadah 304 px), tanpa petunjuk. Di bawah lg `th` dan `td` kolom pertama `sticky left-0` (th latar abu, td putih) dengan bayangan statis `shadow-[2px_0_4px_-2px_rgba(0,0,0,0.15)]` sebagai petunjuk gulir, padding dipersempit. Tanpa JS. Bayangan gulir murni CSS (`background-attachment: local`) tidak dipilih: sel berlatar putih menutup latar pembungkus sehingga bayangannya tak terlihat.

Tujuh tabel: Nilai, Kursus, Promo, Outbox FMS, In-House, Artikel Bantuan, Dasbor (kursus teratas). Lebar kolom pertama dibatasi (8-9,5 rem) lewat pembungkus DALAM sel dengan teks `truncate` (`max-width` pada `td` tidak dihormati algoritma tabel otomatis). Di tabel Kursus sampul ditumpuk di atas judul (tidak disembunyikan). Nama/judul yang terlalu panjang diringkas dengan elipsis hanya di bawah lg (usul S14). Tabel Kategori dan Kategori Bantuan hanya bergulir (menghilangkan kolom ID/Order = menghapus data). Keempat tabel harian (Transaksi, Pengguna, Pendaftaran Manual, Tugas Harian/Akhir) diganti kartu di Bagian B.

Terukur (e2e A5, 360x640): setelah digulir 240 px, kolom pertama tetap di tepi kiri wadah (selisih 0 px), lebarnya 96-176 px dari wadah 302 px; di 1440 `position: static`.

## A.5 SortableJS (urutan pelajaran)

Opsi di `course-curriculum.blade.php`: `handle: '.drag-handle'` (tetap), `animation: 150` (tetap), **`delay: 150`, `delayOnTouchOnly: true`, `touchStartThreshold: 5`**; handle 44 px dan `text-gray-500` di bawah lg (`text-gray-300` hampir tak terlihat di HP). Tanpa `touch-action: none` (mematikan gulir dari handle sepenuhnya).

SortableJS dimuat dari CDN jsdelivr di `layouts/admin.blade.php` (tidak terjangkau dari sandbox). Perilaku seret diukur dengan SortableJS 1.15.0 ASLI dari registri npm (`npm pack sortablejs@1.15.0`, sha256 `8a9889aecc2f011e15031fed87eeb35ac75e62655a7b4889ba247ee8ea872474`), dijawabkan lewat `page.route` untuk permintaan CDN, dan sentuh CDP `Input.dispatchTouchEvent` di 360x640. **Ini BUKAN CDN asli dan BUKAN perangkat nyata.**

| Skenario | Sebelum (delay 0) | Sesudah |
|---|---|---|
| (A) geser vertikal LANGSUNG dari handle (niat menggulir) | halaman **tidak tergulir (0 px)**, urutan tetap: gestur ditelan Sortable | tergulir **135 px**, urutan tetap |
| (B) tahan 300 ms lalu seret melewati baris berikut (niat menyusun ulang) | urutan berubah (`2,1,3,4,110,111`) | urutan berubah (`2,1,3,4,110,111`) |
| (C) geser dari badan baris | tergulir 135 px | tergulir 135 px |
| Desktop (mouse `dragTo`), handle 32 px | urutan berubah | urutan berubah, tanpa penundaan (`delayOnTouchOnly`) |

Urutan dipulihkan lewat `updateLessonOrder` sesudah uji. `unverified`: seret nyata di iOS Safari (jalur fallback sentuh Sortable) dan Chrome Android nyata.

## A.6 Modal di HP (butir 6)

**Inventaris** (`grep -rn "fixed inset-0\|position: fixed\|isOpen\|show.*Modal" resources/views/livewire/admin`): 20 modal, tanpa `x-show`/`<x-modal>` (semua `@if` Livewire), tiga pola struktur: (A) gaya inline `position: fixed` + pembungkus panel + kartu (kategori, modul, pelajaran, kursus, peserta kursus, promo, artikel, kategori bantuan; bundel); (B) overlay `fixed inset-0 flex` + panel Tailwind dengan bilah aksi bersarang di `p-5/p-6` (Nilai Tugas Harian/Akhir, soal dan impor Post/Pre-Test, Kelola Pertanyaan); (C) bilah aksi anak langsung panel (Detail dan Ubah Status Transaksi, Pengguna). **19 dicakup**; `bundle-manager` dikecualikan karena rute `admin.bundles` dikomentari di `routes/web.php` (kode mati).

**SEBELUM** (360x640, 41 kombinasi peran x halaman): 0 modal selebar layar (margin 16-20 px, sudut membulat), 20 lebih tinggi dari layar, tombol Simpan tak terlihat tanpa menggulir pada 24 dari 39 modal berombol, dan modal Import Soal di Kelola Pertanyaan lebih tinggi dari layar dan TIDAK dapat digulir (tombol Import tak terjangkau).

**Cara** (`resources/css/app.css`, SATU blok di antara `@layer components` dan "Symposium Theme", di luar `@layer`, di dalam `@media (max-width: 1023.98px)`, tanpa `!important`, tanpa `font-size: 16px`, tanpa `fieldset {`):

- `body .modal-hp`: `width: 100%; max-width: none; margin: 0; border-radius: 0; max-height: 100vh; max-height: 100dvh; overflow-y: auto; overscroll-behavior: contain`. `max-height: 100vh` TEPAT sebelum `max-height: 100dvh`: iOS < 15.4 dan Chrome < 108 tidak mengenal `dvh` (aturan keras 9). Awalan `body` menaikkan spesifisitas di atas `max-w-lg`, `mx-4`, `max-h-[90vh]` yang terbit sesudah CSS biasa di berkas build.
- `body .modal-hp-foot`: `position: sticky; bottom: 0`, latar putih selebar panel lewat `box-shadow: 0 0 0 100vmax #fff` + `clip-path: inset(0 -100vmax)` (bilah bersarang di dalam padding), `padding-bottom: calc(1rem + env(safe-area-inset-bottom, 0px))`.
- Modal bergaya inline (pola A) diganti kelas Tailwind yang setara desktop (`relative z-[9999] w-full max-w-[480px] m-5 [max-h-[90vh] overflow-y-auto]`): gaya inline tidak dapat dikalahkan tanpa `!important`.
- Pembungkus `fixed` modal Modul dan Pelajaran digeser 24 px oleh margin `space-y-6` induk sehingga bilah Simpan 12 px keluar layar: `max-lg:!mt-0` (hanya di HP, usul S9).
- Modal Pengguna (pola Tailwind UI, pembungkus yang menggulir): di bawah lg dipaksa flex-tengah tanpa padding (`max-lg:!flex max-lg:items-center max-lg:!min-h-full max-lg:p-0`), span trik 100vh `max-lg:!hidden`.
- Modal Peserta Kursus tidak punya bilah aksi: tombol X 44 px (di HP panel penuh layar, tidak ada latar yang bisa diketuk untuk menutup).
- Temuan tambahan dari uji: isian poin "Yang akan dipelajari" di modal Kursus `flex-1` tanpa `min-w-0` melebarkan panel jadi 413 px di 360 (`min-w-0`); bilah Simpan Tugas Harian di 640x360 terjebak di form yang baru mulai di bawah layar (`max-lg:contents` pada form: usul S16).

**SESUDAH** (e2e A7, 16 pembuka x 360x640, 320x568, 640x360): panel `left 0`, `width` = layar, `top >= 0` dan `bottom <= innerHeight`, bilah `sticky` terlihat penuh tanpa menggulir, tanpa gulir mendatar. Tidak ada modal setinggi lebih dari layar tanpa gulir di dalam. Di 1440 panel tidak selebar layar dan bilah tidak `sticky`. Papan ketik virtual: yang dijamin hanya Simpan tidak lagi terkubur di dasar isi panjang; Simpan tidak dinaikkan di atas papan ketik (usul S3; `unverified`, Chromium tanpa kepala tidak punya papan ketik virtual).

## A.7 Angka sebelum/sesudah (audit L-16: 86 halaman x peran per ukuran; syarat bagian 9)

`clip` = halaman dengan elemen kasatmata terpotong di tepi kanan tanpa wadah gulir; sebelum = `498df0c`, sesudah = cabang ini (sesudah Bagian A).

| Ukuran | halaman `clip>0` | elemen terpotong | `scrollWidth > lebar` | isian < 16 px |
|---|---|---|---|---|
| 320x568 | 54 -> **10** | 408 -> **92** | 0 -> 0 | 0 -> 0 |
| 360x640 | 42 -> **4** | 178 -> **20** | 0 -> 0 | 0 -> 0 |
| 390x844 | 35 -> **3** | 125 -> **5** | 0 -> 0 | 0 -> 0 |
| 640x360 | 16 -> **0** | 90 -> **0** | 0 -> 0 | 0 -> 0 |

Sisa setelah Bagian A, seluruhnya di luar lingkup A: (1) Dasbor 320/360/390 (5/5/1-3 elemen): POSITIF PALSU, judul kursus di `p.truncate` yang sengaja dipotong dengan elipsis; rumus asli harness menghitung `span` di dalam `truncate` sebagai terpotong, harness L-16d tidak (leluhur yang memotong di dalam layar dikecualikan, dinyatakan di kodenya); (2) Post-Test 320 (12 tombol "Hapus" per soal): lingkup T15 Bagian B. Per halaman (360x640): Kurikulum 6 -> 0, Edit Kursus tab Kurikulum 7 -> 0, Tugas Akhir/Harian 1 -> 0, Nilai 21 -> 0, Kode Alumni 1 -> 0, Kelola Pertanyaan 1 -> 0; 320x568: Kurikulum 16 -> 0, Edit Kursus tab Info 9 -> 0 (instruktur 4 -> 0), tab Kurikulum 17 -> 0, Nilai 21 -> 0, Kursus/Promo 1 -> 0.

## A.8 Desktop (>= 1024 px) tidak berubah

Tangkapan layar ISI PENUH 1440x900, 1280x800, 1024x768 (layout admin mengunci tinggi, jadi viewport dibesarkan sampai tinggi `<main>` muat), data dan peran sama (superadmin 30 halaman, admin 30, instruktur pemilik 13 = 219 berkas), SEBELUM (`498df0c`) vs SESUDAH, `compare.py` toleransi 0 dengan topeng derau lencana acak Dasbor:

- **216 dari 219 identik piksel**. Tiga yang berbeda: tabel Nilai Peserta di 1024x768 untuk ketiga peran (SENGAJA: tabel kini berada di pembungkus gulir; selisih 7.052 piksel dengan selisih maksimum 8 tingkat warna, hanya 27 piksel > 3 tingkat: antialias tepi bayangan sidebar dan garis pemisah). Di 1280 dan 1440 identik.
- Modal desktop: 94 tangkapan (1440x900 dan 1024x768, superadmin/admin/instruktur) sebelum vs sesudah: 91 identik; tiga berbeda 97-123 piksel dengan selisih 1 tingkat warna (titik status berdenyut/antialias di latar belakang modal), bukan di panel modal.
- Dua kebocoran kelas tanpa awalan `max-lg:` ke desktop (`break-all` dan `flex-wrap`/`gap` polos) tertangkap HANYA oleh pembanding piksel pada purwarupa desain dan sudah dikoreksi; pembanding ini wajib dijalankan sebelum komit (e2e A9 mengotomatiskannya).

## A.9 Tes dan harness

Tes baru (semua berkas baru; tes lama TIDAK diubah):

- `tests/Feature/Mobile/PanelAdminSentuhModalStrukturTest.php` (23 tes, tanpa DB): tepat lima lokasi `opacity-0 group-hover:opacity-100` di seluruh `resources/views` dan semuanya berpenangkal; tidak ada pola hover-saja lain di panel; CSS build memuat penangkal sesudah `.group-hover`; kepala halaman, wadah tombol, tab, tabel Nilai, kolom pertama menempel; opsi Sortable dan handle; `.modal-hp` di dalam `@media (max-width: 1023.98px)`, `vh` tepat sebelum `dvh` (dan setiap deklarasi `dvh` L-16d berpasangan); 19 modal (jumlah panel dan bilah per berkas); kendala tes lama pada `app.css` (satu `font-size: 16px`, satu `fieldset {`, blok baru sebelum `.opsi-dipilih {`); kelas bervarian pada view yang diubah ada di CSS build yang di-commit.
- `tests/Feature/Mobile/PanelAdminSentuhModalPerPeranTest.php` (56 tes, DB, trait `BangunAkun`): per peran (tamu, peserta, instruktur pemilik, instruktur lain, admin, superadmin, admin nonaktif, superadmin nonaktif): kode respons rute Edit Kursus (4 tab), Kurikulum, Nilai sama seperti sebelum perubahan; peran berhak menerima penangkal sentuh, tab bertanda, tabel Nilai dibungkus gulir; peran lain tidak menerima apa pun di HTML (`assertDontSee` pada nama, email, dan nilai nyata yang unik, bukan teks generik); instruktur hanya melihat data kursusnya (Nilai, daftar Kursus); komponen ditolak bagi peserta dan akun nonaktif; modal berkelas HP hanya pada modal yang terbuka dan sah, pilihan peran modal Pengguna tetap mengikuti kewenangan (admin: Peserta, Instruktur; superadmin: + Admin).
- Dua tes bergantung pada `public/build` yang di-commit (`test_css_build_memuat_penangkal_hover_none_sesudah_group_hover`, `test_kelas_tailwind_bervarian_pada_view_yang_diubah_ada_di_css_terkompilasi_yang_di_commit`): lulus bila `public/build` dibangun dari keadaan Blade ini; build akhir dikomit pelaksana B / orkestrator.

Harness Chromium sentuh `docs/paket-e/harness-l16d/e2e.cjs` (README di sebelahnya): kelompok A0-A9 (lihat README). Hasil terakhir (SORTABLE dan BASE_SEBELUM diisi): **132 lulus, 0 gagal, 0 dilewati**; keluaran lengkap di `docs/paket-e/bukti-l16d/a-e2e-keluaran.txt`, angka dan tangkapan sebelum/sesudah di `docs/paket-e/bukti-l16d/a-angka.md` dan `a-*.jpg` (JPEG, 35-63 KB per berkas, total 556 KB; tidak ada berkas biner lain).

## A.10 Usulan (S-nomor; bawaan paling konservatif dikerjakan)

Nomor S1-S14 mengikuti tahap desain; S1, S2, S4, S5, S8, S10, S12, S13 adalah lingkup/keputusan Bagian B atau di luar Bagian A.

| # | Usulan | Bawaan | Cara membalik |
|---|---|---|---|
| S3 | Papan ketik virtual: `interactive-widget=resizes-content` pada `<meta viewport>` admin (Chrome Android) atau pendengar `visualViewport` | **Tidak** (tidak terukur di sandbox) | tambah ke `layouts/admin.blade.php:6`; ukur di Chrome Android nyata |
| S6 | `group-focus-within:opacity-100` pada tombol hover (pengguna papan ketik desktop kini tak melihat fokus) | **Tidak** (mengubah desktop) | tambah kelas pada kelima lokasi |
| S7 | Label WhatsApp melayang (`floating-whatsapp.blade.php:13`) hanya muncul saat hover | **Tidak** (di luar panel) | penangkal serupa pada komponen itu |
| S9 | Pembungkus fixed modal Modul/Pelajaran bergeser 24 px karena `space-y-6` induk, juga di desktop | **Hanya di HP** (`max-lg:!mt-0`) | hapus `max-lg:` bila desktop boleh bergeser 12 px |
| S11 | Sortable (jsdelivr) dan Trix (unpkg) dimuat dari CDN tanpa cadangan | **Tidak** (bundel lokal lewat Vite butuh perubahan `package.json`) | bundel lokal |
| S14 | Nama/judul di kolom pertama menempel diringkas dengan elipsis di bawah lg | **Dipakai** | hapus `truncate` |
| S15 | Tombol hapus gambar artikel (lokasi 4 dan 5) tetap 24 px (memenuhi WCAG 2.5.8 >= 24, belum 44) | **Dibiarkan 24 px** (44 px menutupi separuh gambar 80 px) | `max-lg:w-11 max-lg:h-11` dan geser keluar gambar |
| S16 | Form Nilai Tugas Harian `max-lg:contents` mengubah jarak antar isian di HP dari 16 ke 24 px | **Dipakai** | pindahkan `<form>` agar membungkus kotak info dan isian |
| S17 | Tombol "Hitung Ulang" per baris tabel Nilai (teks `text-xs` tanpa padding) belum 44 px | **Tidak** (aksi sekunder; tabel kini dapat diakses) | `max-lg:min-h-11 max-lg:px-3` |

## A.11 Yang tidak dapat diverifikasi di sandbox (`unverified`)

Safari iOS dan HP fisik; seret SortableJS nyata di iOS dan Chrome Android (di sini: Chromium + SortableJS asli dari npm); papan ketik virtual yang menutup Simpan; `100dvh` dinamis dengan bilah alamat (di Chromium tanpa kepala `100vh` = `100dvh`); VoiceOver pada tabel; axe; jaringan lambat; CDN asli (`Sortable is not defined` di sandbox hanya karena CDN diblokir). MySQL 8: tes PHP lulus di MariaDB dan MySQL 8 (lihat laporan); Blade/CSS tidak bergantung basis data.

## A.12 Build dan rilis

`public/build` dibangun dari `storage/framework/views` yang dikosongkan (Tailwind memindainya): `rm -f storage/framework/views/*.php && npm run build`. CSS 180.930 -> 183.284 B (+2.354 B; gzip -9: 26.523 -> 26.985 B, +462 B) untuk Bagian A. **Aset berhash lama (`app-C6hsQljM.css`) dihapus dari repo** (`ProgramPreviewScriptTest` mensyaratkan isi `public/build/assets` = manifest); **di produksi JANGAN menghapus aset lama pada rilis yang sama** (halaman yang masih ter-cache menunjuk ke hash lama). Bentrok `public/build` dan `resources/css/app.css` dengan PR #74 (L-16b) diselesaikan dengan menggabung `main` lalu membangun ulang, bukan hand-merge; blok CSS L-16d disisipkan antara baris 90 dan 92, jauh dari area #74.

---

## Bagian B (kartu pengganti tabel harian dan kontrol Post/Pre-Test)

<!-- BAGIAN B: diisi pelaksana B (kartu Transaksi, Pengguna, Pendaftaran Manual, Tugas Harian, Tugas Akhir; T15 Pre/Post-Test; tes peran kartu; kueri tidak bertambah). -->
