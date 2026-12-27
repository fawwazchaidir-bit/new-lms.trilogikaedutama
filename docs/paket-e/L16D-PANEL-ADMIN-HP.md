# L-16d: panel admin dan instruktur nyaman di HP

Bagian 6 dari "Instruksi Developer L-16: LMS nyaman di HP (Android dan iOS)". Dasar: `498df0c` (= `origin/main`: L-13, L-15, L-16a, L-16c, L-17). Hanya Blade, satu blok CSS, satu opsi JS inline, aset hasil build, dan tes: tanpa PHP produksi, tanpa migrasi, tanpa rute, Gate, Policy, atau middleware yang berubah.

Dokumen ini terbagi empat: **Bagian A** (di bawah; hover-none, kepala halaman, tab, tabel bergulir, handle seret, modal), **Bagian B** (kartu pengganti tabel harian dan kontrol Post/Pre-Test; ditulis pelaksana B), **Bagian C** (tindak lanjut tinjauan: nama aksesibel, kontras, judul membungkus, bilah modal 44 px, tautan Kurikulum, tes pembunuh mutan) dan **Bagian D** (bukti akhir sebelum/sesudah: tangkapan layar 390x844 dan 1440x900, angka audit 5 ukuran, selisih piksel desktop, kueri, matriks peran, e2e, daftar fitur, kriteria "Selesai bila", dan panduan uji perangkat nyata; lihat akhir dokumen).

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

SortableJS dimuat dari CDN jsdelivr di `layouts/admin.blade.php` (tidak terjangkau dari sandbox). Perilaku seret diukur dengan SortableJS 1.15.0 ASLI dari registri npm (`npm pack sortablejs@1.15.0`; sha256 tarball `sortablejs-1.15.0.tgz` = `cf7e45cc80e5760d9b327d72265cb4c7048826c3812b30e0116dc9e0c6f5cd1e`, sha256 `package/Sortable.min.js` hasil ekstraksi = `8a9889aecc2f011e15031fed87eeb35ac75e62655a7b4889ba247ee8ea872474`), dijawabkan lewat `page.route` untuk permintaan CDN, dan sentuh CDP `Input.dispatchTouchEvent` di 360x640. **Ini BUKAN CDN asli dan BUKAN perangkat nyata**; byte berkas yang disajikan jsdelivr tidak dibandingkan dengan salinan npm (CDN tidak terjangkau dari sandbox): `unverified`.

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
- `body .modal-hp-foot button` (Bagian C, K-F1): `min-height: 2.75rem`: tombol Simpan/Batal/Tutup di bilah, yang semula 36-40 px di beberapa modal, kini 44 px.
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

- `tests/Feature/Mobile/PanelAdminSentuhModalStrukturTest.php` (23 tes, tanpa DB; 27 sesudah Bagian C): tepat lima lokasi `opacity-0 group-hover:opacity-100` di seluruh `resources/views` dan semuanya berpenangkal; tidak ada pola hover-saja lain di panel; CSS build memuat penangkal sesudah `.group-hover`; kepala halaman, wadah tombol, tab, tabel Nilai, kolom pertama menempel; opsi Sortable dan handle; `.modal-hp` di dalam `@media (max-width: 1023.98px)`, `vh` tepat sebelum `dvh` (dan setiap deklarasi `dvh` L-16d berpasangan); 19 modal (jumlah panel dan bilah per berkas); kendala tes lama pada `app.css` (satu `font-size: 16px`, satu `fieldset {`, blok baru sebelum `.opsi-dipilih {`); kelas bervarian pada view yang diubah ada di CSS build yang di-commit.
- `tests/Feature/Mobile/PanelAdminSentuhModalPerPeranTest.php` (56 tes, DB, trait `BangunAkun`): per peran (tamu, peserta, instruktur pemilik, instruktur lain, admin, superadmin, admin nonaktif, superadmin nonaktif): kode respons rute Edit Kursus (4 tab), Kurikulum, Nilai sama seperti sebelum perubahan; peran berhak menerima penangkal sentuh, tab bertanda, tabel Nilai dibungkus gulir; peran lain tidak menerima apa pun di HTML (`assertDontSee` pada nama, email, dan nilai nyata yang unik, bukan teks generik); instruktur hanya melihat data kursusnya (Nilai, daftar Kursus); komponen ditolak bagi peserta dan akun nonaktif; modal berkelas HP hanya pada modal yang terbuka dan sah, pilihan peran modal Pengguna tetap mengikuti kewenangan (admin: Peserta, Instruktur; superadmin: + Admin).
- Dua tes bergantung pada `public/build` yang di-commit (`test_css_build_memuat_penangkal_hover_none_sesudah_group_hover`, `test_kelas_tailwind_bervarian_pada_view_yang_diubah_ada_di_css_terkompilasi_yang_di_commit`): lulus bila `public/build` dibangun dari keadaan Blade ini; build akhir dikomit pelaksana B / orkestrator.

Harness Chromium sentuh `docs/paket-e/harness-l16d/e2e.cjs` (README di sebelahnya): kelompok A0-A9 (lihat README). Hasil terakhir (SORTABLE dan BASE_SEBELUM diisi): **132 lulus, 0 gagal, 0 dilewati**; keluaran lengkap di `docs/paket-e/bukti-l16d/a-e2e-keluaran.txt`, angka dan tangkapan sebelum/sesudah di `docs/paket-e/bukti-l16d/a-angka.md` dan `a-*.jpg` (JPEG: 9 berkas, 35-63 KB per berkas, total 473.866 B = 463 KiB; tidak ada berkas biner lain).

## A.10 Usulan (S-nomor; bawaan paling konservatif dikerjakan)

Nomor S1-S14 mengikuti tahap desain; S1, S2, S4, S5, S8, S10, S12, S13 adalah lingkup/keputusan Bagian B atau di luar Bagian A.

| # | Usulan | Bawaan | Cara membalik |
|---|---|---|---|
| S3 | Papan ketik virtual: `interactive-widget=resizes-content` pada `<meta viewport>` admin (Chrome Android) atau pendengar `visualViewport` | **Tidak** (tidak terukur di sandbox) | tambah ke `layouts/admin.blade.php:6`; ukur di Chrome Android nyata |
| S4 | Kurangi padding kontainer admin di HP (`container mx-auto px-6` efektif 28 px oleh `.container` di `app.css`; `max-lg:!px-4` memberi +24 px lebar isi: 304 -> 328 px) | **Tidak** | tambah `max-lg:!px-4` pada `layouts/admin.blade.php:171` (desktop tetap 28 px) |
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

Ditulis pelaksana B. Dasar sama dengan Bagian A (`498df0c`); Bagian B menambah: kartu pengganti tabel untuk lima halaman (butir 3), kontrol Post/Pre-Test (T15, butir 4), tes struktur/peran/kueri, kelompok B di harness Chromium, build akhir `public/build`, dan dokumen ini. **Tanpa PHP produksi, tanpa migrasi, tanpa rute, Gate, Policy, atau middleware yang berubah** (`git diff --stat 498df0c..HEAD -- app routes database config composer.json composer.lock phpunit.xml .github vite.config.js resources/js` kosong; layouts, `livewire/classroom/**`, dan berkas kelas siswa tidak disentuh). Semua angka DIUKUR (Chromium Playwright sentuh `isMobile` + `hasTouch` dan desktop mouse; MariaDB 10.11; fixture `harness-l16d/seed-l16d.php`) kecuali yang ditandai `unverified`.

### B.1 Ringkasan keputusan (bagian B)

| # | Keputusan | Bukti terukur |
|---|---|---|
| D3 (butir 3) | **Kartu = satu loop, satu DOM**: `<table>/<thead>/<tbody>/<tr>/<td>` yang sama ditampilkan ulang di bawah lg dengan utilitas `max-lg:` saja, bukan daftar kedua. Lima halaman: Transaksi, Pengguna, Pendaftaran Manual, Tugas Harian, Tugas Akhir | Kueri, `wire:click`, `wire:key` IDENTIK dengan `498df0c` (B.6); desktop 1440/1280/1024 identik piksel; kontrol baris terjangkau tanpa gulir mendatar di 360x640: **4 dari 134 -> 134 dari 134** (B.2) |
| D5 (butir 4, T15) | Kontrol Post-Test dan Pre-Test >= 24 px; aksi utama 44 px di bawah lg | Kontrol < 24 px: Post-Test **52 -> 0**, Pre-Test **27 -> 0** di 4 ukuran HP, 4 peran; modal soal di 320: 356 -> 320 px (B.3) |
| D9 | Tes: struktur (33; 54 sesudah Bagian C), per peran (47; 79 sesudah Bagian C; trait `BangunAkun`), kueri (7); harness kelompok B (B0-B8) | B.5 |
| D10 | Build akhir `public/build` (komit terpisah); build kedua tidak mengubah apa pun | B.7 |

### B.2 Kartu pengganti tabel (butir 3)

**"Tugas Masuk" tidak ada sebagai teks di kode** (`grep -rni "tugas masuk" app resources routes tests` kosong). Pengumpulan tugas dikelola dua komponen: `lesson-submission-manager` = **Tugas Harian** dan `submission-manager` = **Tugas Akhir** (juga rute mandiri `admin.courses.submissions`, tautan email instruktur). Bawaan (usul S2): keduanya diberi kartu.

**Mengapa satu loop, bukan dua tampilan.** Catatan keras L-13: data yang disembunyikan CSS tetap ada di DOM. Pada dua tampilan setiap kolom, `@can`, dan tombol harus disalin dan dijaga dua kali (Pengguna punya lima `@can` per baris; Pendaftaran Manual punya editor batas akses sebaris yang terikat `wire:model="editingExpiryDate"`; dua salinan = dua isian untuk satu properti dan aksi ganda). Pada satu loop kartu ADALAH baris tabel: mustahil merender kolom atau tombol yang tidak dirender tabel untuk peran itu, tidak ada `id`/`for`/`wire:key` ganda, pembaca layar tidak membaca konten dua kali, dan tes lama yang menghitung teks tetap benar. Perbandingan terukur pada purwarupa desain (Transaksi, 15 baris): simpul DOM 530 (tabel) / 573 (satu loop) / 774 (dua tampilan); `wire:click` 49 / 49 / 92. Biaya satu loop: kelas `max-lg:` yang panjang (gzip hanya +0,2 s.d. +1,2 KB per halaman, `b-render.md`) dan `display: block` pada tabel menghilangkan semantik tabel di pembaca layar tertentu (Safari/VoiceOver: `unverified`); mitigasinya label teks dan `data-label`.

**Pola kelas (seragam; semua berawalan `max-lg:`).**

| Elemen | Tambahan di bawah lg |
|---|---|
| bingkai kartu putih pembungkus tabel | `max-lg:bg-transparent max-lg:border-0 max-lg:shadow-none max-lg:rounded-none max-lg:overflow-visible` |
| `div.overflow-x-auto` | `max-lg:overflow-visible` (tidak ada gulir mendatar lagi) |
| `<table>` / `<thead>` / `<tbody>` | `max-lg:block` / `max-lg:hidden` (label ada di kartu) / `max-lg:block max-lg:divide-y-0 max-lg:space-y-3` |
| `<tr>` data | `max-lg:grid max-lg:grid-cols-[1fr_auto] max-lg:gap-x-3 max-lg:gap-y-2 max-lg:p-4 max-lg:bg-white max-lg:rounded-xl max-lg:border max-lg:shadow-sm` |
| `<td>` | `max-lg:p-0` + penempatan `max-lg:col-start-N` / `max-lg:col-span-2` + `max-lg:row-start-N`; sel yang artinya tidak jelas: `data-label` + `max-lg:before:content-[attr(data-label)]` (+ gaya label kecil kapital) |
| sel Aksi | `max-lg:pt-3 max-lg:border-t max-lg:col-span-2` |
| tombol aksi | `max-lg:inline-flex max-lg:min-h-11 max-lg:min-w-11 max-lg:px-3 max-lg:bg-gray-50` + `<span class="hidden max-lg:inline text-sm font-medium">Label</span>` di dalam tombol + `aria-label` yang menyebut kode/nama baris |
| baris "kosong" | `<tr class="max-lg:block">` dan `<td ... max-lg:block>` (tanpa itu `td colspan` menyusut dan teks tidak di tengah) |

**Penempatan sel per halaman** (kiri = `col-start-1`, kanan = `col-start-2`, penuh = `col-span-2`):

| Halaman | Baris 1 | Baris 2 | Baris 3 | Baris 4 | Baris 5 |
|---|---|---|---|---|---|
| Transaksi | Kode (kiri) · Status + "Perlu tinjauan" (kanan, bertumpuk) | User: nama + email | Item + lencana promo | Jumlah (kiri, coret bila diskon) · Tanggal (kanan) | Aksi: Detail, Sinkron (hanya `pending`), Ubah status, Hapus (hanya belum lunas) |
| Pengguna | Nama + avatar (kiri) · ID (kanan) | Email | Peran + "Nonaktif" (kiri) · Bergabung (kanan) | Aksi: "Anda" ATAU Ubah, Nonaktifkan/Aktifkan kembali, Jadikan/Cabut superadmin (masing-masing di `@can` yang sama) | - |
| Pendaftaran Manual | User: avatar, nama, email | Kursus | Status (kiri) · Tanggal enroll (kanan) | Akses s.d.: tanggal + Ubah, ATAU editor sebaris (isian tanggal, Simpan, Batal; 44 px) | Aksi: Hapus (`wire:confirm` utuh) |
| Tugas Harian | Siswa: nama + email (kiri) · Status (kanan) | Materi tugas + modul | Berkas: tombol unduh (`downloadFile`) + ukuran | Tanggal kirim (kiri) · Nilai (kanan) | Aksi: Nilai Tugas (selebar kartu, 44 px) |
| Tugas Akhir | Siswa (kiri) · Status (kanan) | File: tautan unduh + ukuran | Tanggal submit + "Terlambat" (kiri) · Nilai (kanan) | Aksi: Beri Nilai (selebar kartu, 44 px) | - |

**Hal yang ditangani.** (1) `wire:key`: baris tetap `txn-{id}` dan `enroll-{id}`; baris yang sebelumnya tanpa kunci (Pengguna, kedua tabel Tugas) TIDAK diberi kunci baru (perilaku morph tidak diubah); `dupKey = 0` dan `dupId = 0` di setiap halaman (harness B1). (2) Aksi ganda: tidak ada; editor akses sebaris tepat satu (tes per peran dan B4). (3) Tidak ada kolom yang disembunyikan di HP: jumlah sel baris = jumlah kolom (tes struktur), tidak ada sel `display: none` (B1); hanya `thead` yang dibuang (digantikan label). (4) Label teks tombol berada di dalam tombol yang dijaga `@can`/`@if` yang sama, jadi peran tanpa hak tidak menerima labelnya; label "Hapus" tidak dipakai di halaman Pengguna (akun tidak pernah dihapus permanen; `HapusPermanenDihilangkanTest`). (5) Paginasi dan keadaan kosong tidak berubah. (6) Aksi utama halaman (Tambah User, Enroll Sekarang, Ekspor CSV, Pengaturan Tugas Akhir, Back to Courses) naik ke 44 px di bawah lg.

**Terukur (360x640, sentuh).** Kontrol di baris data yang berada di dalam lebar layar tanpa gulir mendatar (`b-jangkau.md`): Transaksi 0 -> **35 dari 35**, Pengguna 0 -> **21 dari 21**, Pendaftaran Manual 0 -> **30 dari 30**, Tugas Harian 0 -> **20 dari 20**, Tugas Akhir 4 -> **28 dari 28**. Sebelumnya, lebar tabel 642-1282 px di layar 304 px berarti kolom Aksi 1-3 lebar layar jauhnya. Audit L-16 (`b-angka.md`, 4 peran x 4 ukuran): `scrollWidth` dokumen <= lebar di semua sel, `clip` = 0, isian < 16 px = 0; kontrol < 24 px Tugas Akhir 9-10 -> 0 (semua ukuran) dan Tugas Harian 1-7 -> 0; gulir mendatar halaman (`hs`) pada Transaksi, Pengguna, Pendaftaran Manual, Tugas Akhir rute mandiri 1 -> 0. Ketukan sentuh nyata (harness B4): Detail membuka modal Detail Transaksi selebar layar, Ubah status membuka modalnya, Hapus meminta konfirmasi dan membatalkannya tanpa mengubah data (juga Nonaktifkan di Pengguna dan Hapus di Pendaftaran Manual), Ubah akses membuka editor sebaris tunggal, Nilai Tugas dan Beri Nilai membuka modal penilaian.

### B.3 T15: Post-Test dan Pre-Test (butir 4)

Pembuat kontrol kecil terukur persis: Post-Test 52 = 12 kotak pilih-soal 16 px + 12 Edit + 12 Arsipkan + 12 Hapus (tinggi 20 px, tanpa padding) + 4 kotak pengaturan (label 20 px); Pre-Test 27 = 12 Edit + 12 Hapus + 3 kotak. Di bawah lg:

- tombol teks per soal (Edit, Hapus, Arsipkan, Pulihkan, Hapus arsip) menjadi tombol 44 px berbingkai, membungkus; baris soal menumpuk (teks soal memakai lebar penuh, tombol di bawah); opsi jawaban satu kolom di bawah `sm`;
- kotak pilih-soal 24 px di dalam `<label>` 44 px yang diletakkan di pojok kanan atas kartu soal (`max-lg:absolute`; kartu `max-lg:relative`); dari lg label `display: contents` sehingga kotak tetap di kiri seperti semula (identik piksel);
- label kotak pengaturan 44 px (kotak 24 px); Simpan, Tambah Soal, Import Massal, Pindahkan ke UK, Arsipkan/Pulihkan terpilih, Atur kuota, filter Aktif/Arsip, tombol modal, dan tautan "Kembali ke Curriculum": `min-h-11`;
- modal soal: bulatan huruf `flex-shrink-0` (gepeng di 360, sama dengan T2) dan 44 px, isian opsi `min-w-0`, tombol hapus opsi 44 px dengan `aria-label`: panel modal tidak lagi melebihi layar di 320 (**356 -> 320 px**).

Baris `<select wire:model="moveTargetModuleId" class="min-w-0 max-w-full ` tidak disentuh (dikunci `AturanIsianHpTest`); tidak ada `text-base` pada isian. **Terukur** (`b-angka.md`; superadmin, admin, instruktur pemilik, instruktur lain; 320x568, 360x640, 390x844, 640x360): `<24` Post-Test 52 -> **0**, Pre-Test 27 -> **0**; `<44` Post-Test 66-76 -> 9-12 dan Pre-Test 34-36 -> 5; sisanya isian teks 38 px (usul S8), tombol akun navbar 32 px (usul S10). Di 320: `clip` Post-Test 13 -> 0 (tombol "+ Tambah Soal"). Harness B6: tombol per soal >= 44 px, modal soal selebar layar tanpa gulir mendatar dengan bulatan huruf 44x44, dan di 1440 tombol Edit tetap kecil (desktop tidak berubah).

### B.4 Kewenangan L-13: tidak berubah (matriks PERAN x HALAMAN x KOLOM/TOMBOL)

Prinsip: kartu memakai **koleksi, kueri, `@can`/`@if`, dan aksi Livewire yang sama** dengan tabel (PHP produksi tidak disentuh; otorisasi sisi server, penjaga komponen, dan middleware rute tidak berubah). Bukti HTML sungguhan per peran, SEBELUM (arsip git 498df0c pada server uji) vs SESUDAH, DB sama: `b-matriks-peran.md` (**48 dari 48** kombinasi halaman x peran identik: kode respons, kolom, aksi Livewire, email dan jumlah uang di HTML) dan harness B8 (kode, aksi, email, uang, id baris). Ringkasan (kolom tabel = kolom kartu; angka = aksi di halaman pertama fixture):

| Halaman | Superadmin | Admin | Instruktur pemilik | Instruktur lain | Peserta | Akun nonaktif / tamu |
|---|---|---|---|---|---|---|
| Transaksi (kode, user + email, item, jumlah, status, tanggal; Detail 15, Ubah status 15, Sinkron 2 [pending], Hapus 3 [belum lunas]) | 200, semua | 200, semua (sama) | 403 | 403 | 403 | 302 login |
| Pengguna (ID, nama, email, peran, bergabung; Ubah 10, Nonaktifkan 8, Aktifkan 2, **Jadikan superadmin 1**; baris diri "Anda" tanpa tombol) | 200, semua tombol per `UserPolicy` | 200; Ubah 8, Nonaktifkan 7, Aktifkan 1, **tanpa tombol superadmin**, tanpa tombol pada kartu admin/superadmin | 403 | 403 | 403 | 302 |
| Pendaftaran Manual (user + email, kursus, status, tanggal, akses; Ubah akses 15, Hapus 15; editor sebaris satu) | 200 | 200 | 403 | 403 | 403 | 302 |
| Tugas Harian (materi, siswa + email, berkas, tanggal, status, nilai; Unduh 10, Nilai Tugas 10) | 200, semua kursus | 200, semua kursus | 200, HANYA kursusnya | 403 | 403 | 302 |
| Tugas Akhir (siswa + email, file, tanggal, status, nilai; Beri Nilai 14) | 200, semua kursus | 200, semua kursus | 200, HANYA kursusnya | 403 | 403 | 302 |
| Post-Test / Pre-Test (kontrol T15) | 200 | 200 | 200, hanya kursusnya | 403 | 403 | 302 |

Yang TIDAK boleh bocor dan buktinya: (a) email, nama, kode, jumlah uang, nama berkas nyata TIDAK ada di HTML 403/302 untuk peran tanpa hak (`KartuAdminPerPeranTest` memakai `assertDontSee` pada nilai nyata, bukan teks generik; harness B5 memeriksa pola email peserta, kode transaksi, dan baris kartu pada HTML penolakan); (b) nama siswa kursus lain tidak ada di HTML instruktur pemilik (B5: nama yang HANYA ada di kursus B tidak ditemukan di HTML kursus A, dan sebaliknya); (c) admin biasa tidak punya tombol Jadikan/Cabut superadmin di kartu mana pun dan tidak punya tombol apa pun pada kartu akun admin/superadmin (`KartuAdminPerPeranTest::test_pengguna_tombol_kartu_mengikuti_gate_untuk_setiap_akun` mencocokkan HTML dengan `Gate::forUser($pelaku)->allows(...)` untuk setiap akun, bukan salinan aturan); (d) peserta, tamu, dan akun nonaktif ditolak oleh rute seperti sebelumnya. Satu mutasi per jenis dicoba untuk memastikan tes menggigit: melonggarkan `@can('akun.jadikan-superadmin')` (4 tes gagal) dan mencabut pembatasan kursus di `SubmissionManager` (4 tes gagal); keduanya dipulihkan.

### B.5 Tes

Tiga berkas baru (tes lama TIDAK diubah: `git diff --name-status 498df0c...HEAD -- tests` hanya `A`):

| Berkas | Tes | Isi |
|---|---|---|
| `tests/Feature/Mobile/KartuAdminStrukturTest.php` | 33 (tanpa DB; 54 sesudah Bagian C) | satu loop per halaman, semua kolom ada dan ditempatkan, aksi dan `@can` persis yang ada (tiap satu kali), tanpa `hasRole`/`@role`, tombol 44 px dan bernama, label teks di dalam tombol yang dijaga, kelas ada di CSS build, T15 (tombol, kotak centang, bulatan, kendala `AturanIsianHpTest`) |
| `tests/Feature/Mobile/KartuAdminPerPeranTest.php` | 47 (DB, `BangunAkun`; 79 sesudah Bagian C) | per halaman x tamu, peserta, instruktur pemilik, instruktur lain, admin, superadmin, admin nonaktif, superadmin nonaktif: kode rute, data inti dan tombol, `assertDontSee` nilai nyata, instruktur hanya kursusnya, tombol Pengguna = keputusan Gate, editor akses sebaris satu |
| `tests/Feature/Mobile/KartuAdminKueriTest.php` | 7 (DB) | kueri satu render penuh (2 dan 9 baris) tidak melebihi angka dasar yang diukur pada `498df0c` dengan tes yang sama (11, 3, 5, 10/17, 6, 10/11, 3; hasil pada cabang ini identik) dan tidak tumbuh lebih cepat menurut jumlah baris |

**Tes lama yang berubah: tidak ada.** Tes lama yang secara analisis rapuh (`AturanIsianHpTest`: satu `font-size: 16px`, satu `fieldset {`, baris `new_takeaway` dan `moveTargetModuleId`, tak ada `text-base` pada isian; `TesHpStrukturTest`/`KerangkaKelasHpTest`: `.opsi-dipilih` dan blok `orientation: landscape`; `HapusPermanenDihilangkanTest`; `PenjagaStrukturAkunTest`; `FmsViewAssetsTest`, `ProgramPreviewScriptTest`) tetap lulus tanpa diubah.

Harness Chromium (`docs/paket-e/harness-l16d/e2e.cjs`, kelompok B; README di sebelahnya): B0 kode respons per peran (6 peran x 3 halaman admin-saja + 3 halaman kursus), B1 kartu di bawah 1024 dan tabel dari 1024 (`tr` grid/table-row, `thead` none/tampak, tanpa sel tersembunyi, tanpa `id`/`wire:key` ganda; 5 halaman x peran x 6 ukuran), B2 `scrollWidth`/`clip`/isian/galat JS di 4 ukuran HP, B3 semua kontrol baris >= 44 px dan di dalam layar, B4 ketukan sentuh nyata (modal, konfirmasi dibatalkan, editor sebaris), B5 per peran (tombol superadmin, data kursus lain tidak ada di HTML, HTML penolakan bersih), B6 T15, B7 desktop identik piksel (14 halaman x peran + 12 modal, x 3 ukuran x 2 server), B8 kewenangan identik dengan sebelum. Hasil: Dijalankan terhadap server uji lokal (`php -S`, MariaDB, fixture `seed-l16d.php`) dengan `BASE_SEBELUM` (arsip git 498df0c pada DB yang sama) dan `SORTABLE` (SortableJS 1.15.0 ASLI dari npm, bukan CDN dan bukan perangkat nyata): **kelompok A 132 lulus, 0 gagal, 0 dilewati** (sama dengan hasil Bagian A; A9 42 dari 42 tangkapan identik) dan **kelompok B 141 lulus, 0 gagal, 0 dilewati** (B0 1, B1 60, B2 5, B3 40, B4 16, B5 4, B6 12, B7 1, B8 1). Putaran pertama (A+B) = 272 lulus, 1 gagal: satu asersi B5 salah asumsi harness (pencarian substring `admin@trilogika.id` menampilkan tiga akun, bukan satu), bukan galat produk; harness diperbaiki dan kelompok B diulang penuh. Keluaran: `docs/paket-e/bukti-l16d/b-e2e-keluaran.txt`..

### B.6 Desktop (>= 1024 px) tidak berubah; kueri tidak berubah

- **Piksel**: tangkapan ISI PENUH 1440x900, 1280x800, 1024x768 SEBELUM (server arsip git 498df0c, DB sama) vs SESUDAH untuk 5 halaman kartu x peran yang melihatnya (superadmin, admin, instruktur pemilik) + Post/Pre-Test (+ kursus kedua): `compare.py` toleransi 0: **34 dari 34 tangkapan identik** di tiap ukuran (`SAMA`; halaman berkartu, Edit Kursus, Post/Pre-Test dua kursus), dan 12 modal (Detail dan Ubah Status Transaksi, Ubah dan Tambah Pengguna, Nilai Tugas Harian dan Akhir, Tambah/Impor/Edit Soal Post-Test dan Pre-Test) di 1440 dan 1024: 22 dari 24 identik; dua sisanya berselisih paling banyak **1 tingkat warna** pada gradasi latar halaman di belakang modal (888 dan 11 piksel), bukan pada panel modal. e2e B7: **78 dari 78 tangkapan identik** (14 halaman x peran dan 12 modal, x 1440/1280/1024, toleransi 8 tingkat per kanal; A9 42 dari 42). Satu kebocoran dini tertangkap oleh pembanding ini dan dikoreksi sebelum komit: `flex-shrink-0` tanpa awalan pada bulatan opsi di daftar soal memperbaiki bulatan yang gepeng DI DESKTOP juga (selisih piksel 2-4 px pada teks opsi); sekarang `max-lg:flex-shrink-0` (usul S18).
- **Kueri**: `KartuAdminKueriTest` (angka dasar diukur pada arsip git 498df0c) dan `b-render.md`: TransactionManager 13, UserManager 3, ManualEnrollment 5, LessonSubmissionManager 10, SubmissionManager 7, PostTestManager 12, PreTestManager 3 kueri; sama sebelum dan sesudah; `wire:click` dan `wire:key` juga sama. Kenaikan HTML 7-31 KB mentah per halaman (gzip +0,2 s.d. +1,2 KB) dan simpul DOM +0 s.d. +35 (label teks tombol).

### B.7 Build dan rilis

`public/build` dibangun dari `storage/framework/views` yang dikosongkan: `rm -f storage/framework/views/*.php && npm run build` (komit terpisah). CSS `app-C6hsQljM.css` 180.930 B -> `app-DI9Rj_BC.css` 186.229 B (+5.299 B; gzip -9: 26.523 -> 27.375 B, +852 B) untuk bagian A dan B. Build kedua dari keadaan bersih menghasilkan berkas yang sama dan tidak mengubah `git status public/build` (terukur). **Bagian C** membangun ulang sekali lagi: `app-DI9Rj_BC.css` (186.229 B) -> `app-CyRTFI9K.css` (186.436 B, +207 B; gzip -9 27.411 B), dengan syarat yang sama (storage/framework/views dikosongkan; build kedua tidak mengubah apa pun); aset berhash `app-DI9Rj_BC.css` pun JANGAN dihapus di produksi pada rilis yang sama. Hanya `manifest.json` dan `app-*.css` yang berubah; berkas JS tidak. Berkas biner baru: 6 JPEG bukti bagian B (35-56 KB per berkas, total 287 KB; B.10), tidak ada yang lain. Bila `main` berubah (PR #74/L-16b menyentuh `public/build`): gabungkan `main`, lalu bangun ulang; jangan menggabung berkas build dengan tangan.

### B.8 Usulan (bawaan paling konservatif dikerjakan)

| # | Usulan | Bawaan | Cara membalik |
|---|---|---|---|
| S1 | Kartu juga untuk daftar Kursus (`course-manager`: pintu masuk instruktur ke Kurikulum; kolom Aksi 3,9 lebar layar jauhnya) | **Tidak**: hanya kolom pertama menempel + gulir (Bagian A, D4). **Rekomendasi kuat**: instruktur masuk ke Kurikulum lewat sini | pola B.2 pada `course-manager.blade.php` dengan `@can` yang sama (`kursus.atur-harga`, `kursus.hapus`) dan tes peran serupa |
| S2 | "Tugas Masuk" = Tugas Harian + Tugas Akhir | **Keduanya diberi kartu** | hapus perubahan `submission-manager.blade.php` (hanya Tugas Harian) |
| S5 | Padatkan atas halaman Transaksi di HP: enam kartu statistik + filter memakan ~1250 px sebelum kartu pertama | **Tidak** | statistik `grid-cols-3` di bawah `sm` dengan `p-3` dan filter lipat |
| S8 | Tinggi minimum 44 px untuk SEMUA isian di bawah lg (aturan global `@layer base`) | **Tidak** (hanya aksi utama; isian 38-42 px) | aturan global; berisiko bagi `AturanIsianHpTest` dan mengubah semua halaman |
| S10 | Tombol akun navbar admin 32 px (`components/admin/navbar.blade.php:51`) | **Tidak** (tautan "Kembali"/"Back to Courses" di halaman yang disentuh sudah 44 px) | `max-lg:w-11 max-lg:h-11` pada navbar |
| S12 | Label teks pada tombol aksi kartu ("Hapus", "Nonaktifkan", ...) | **Dipakai** (di dalam tombol yang dijaga kondisi yang sama; tanpa "Hapus" pada Pengguna) | hapus `<span class="hidden max-lg:inline ...">` (ikon + `aria-label` saja) |
| S13 | Sisa `hasRole('admin')` langsung di `components/admin/midtrans-config-alert.blade.php:7` dan `queue-alert.blade.php:7` (bukan Gate) | **Dicatat saja** (di luar L-16d) | `Gate::allows('keuangan.lihat')` |
| S18 | `flex-shrink-0` pada bulatan opsi di daftar soal Post/Pre-Test juga di desktop (bulatan itu gepeng pada opsi panjang di desktop) | **Hanya di HP** (`max-lg:flex-shrink-0`; desktop tidak boleh berubah) | hapus awalan `max-lg:` (selisih piksel 2-4 px pada teks opsi) |
| S19 | Tombol paginasi vendor ("Berikutnya »" 38 px) dan isian filter 38-42 px di halaman berkartu | **Tidak** (tampilan paginasi dipakai seluruh situs) | `max-lg:min-h-11` pada tampilan paginasi bersama |

Nomor lain (S3, S4, S6, S7, S9, S11, S14-S17) ada di Bagian A (A.10).

### B.9 Cara membalik

Semua perubahan bagian B ada di Blade dan satu komit build, tanpa migrasi dan tanpa data yang berubah: pasang kembali paket sebelumnya (atau `git revert` komit kartu, T15, dan build, lalu bangun ulang) sudah cukup. Membalik hanya kartu: hapus kelas `max-lg:` dan label teks pada kelima berkas (kolom, aksi, dan `@can` tidak berubah, jadi tidak ada logika yang harus dikembalikan). Membalik hanya satu halaman: kembalikan berkas Blade-nya dari `498df0c` lalu bangun ulang `public/build`.

### B.10 Checklist rilis

- [ ] Gabungkan `main` terbaru (PR #74 menyentuh `public/build`) lalu bangun ulang `public/build` dari `storage/framework/views` kosong; JANGAN menggabung berkas build dengan tangan; pastikan `git status public/build` bersih sesudah build kedua.
- [ ] Rilis di luar jam ramai (peserta yang sedang mengerjakan tes memuat aset lama). **Aset lama di `public/build/assets` JANGAN dihapus pada rilis yang sama** (di repo aset berhash lama dihapus karena `ProgramPreviewScriptTest`; di server produksi biarkan `app-C6hsQljM.css` tetap ada sampai rilis berikutnya).
- [ ] Uji di HP NYATA (iPhone Safari >= 16.4 dan Android Chrome), sebagai ADMIN dan sebagai INSTRUKTUR: Transaksi (Detail, Ubah status, konfirmasi Hapus), Pengguna (Ubah, Nonaktifkan; sebagai admin biasa TIDAK ada tombol superadmin), Pendaftaran Manual (Ubah akses sebaris, Hapus), Tugas Harian dan Tugas Akhir (unduh, nilai), Post/Pre-Test (Edit, Hapus, Arsipkan, kotak pilih-soal), Kurikulum (Bagian A).
- [ ] Lampirkan video layar <= 3 menit per perangkat (instruksi L-16 bagian 9.3); bila perangkat tidak ada, pemilik yang menguji sebelum rilis.
- [ ] Tidak ada perubahan `.env`, `php.ini`, atau migrasi.
- Bukti sebelum/sesudah: `docs/paket-e/bukti-l16d/b-*.jpg` (360x640; 6 berkas JPEG, total 287 KB): `b-transaksi`, `b-pengguna`, `b-pendaftaran`, `b-tugas-harian`, `b-tugas-akhir`, `b-post-test`.

### B.11 Yang tidak dapat diverifikasi di sandbox (`unverified`)

Safari iOS dan HP fisik apa pun (VoiceOver pada tabel `display: block`: konten bangkit `::before` dari `data-label` terukur ada di pohon aksesibilitas Chromium, di Safari belum; `100dvh` dinamis dengan bilah alamat; iPhone berponi); papan ketik virtual yang menutup tombol Simpan modal (Chromium tanpa kepala tidak punya; yang terbukti hanya `sticky` di dasar panel; usul S3 di Bagian A); seret SortableJS nyata (Bagian A); CDN asli (jsdelivr/unpkg); axe dan pembaca layar; jaringan lambat; data produksi yang jauh lebih besar (paginasi 10-15 baris per halaman membatasi biaya kartu). MySQL 8: Blade/CSS tidak bergantung basis data; suite PHP lulus di MariaDB dan MySQL 8 (B.14).

### B.12 Daftar fitur yang tetap berfungsi (instruksi L-16 bagian 8)

> Diperbarui dengan hasil ukur akhir di **D.10** (dua tabel di bawah ini adalah keadaan sesudah Bagian B).

| Butir | Hasil |
|---|---|
| Video YouTube, video unggahan, PDF, materi teks, Tugas harian/akhir (sisi peserta), Pre-Test/Post-Test/Kuis (sisi peserta), Kunci urutan, Syarat Kelulusan, sertifikat, Masa akses, Beli tamu/promo/Midtrans, banner cookie, pelacakan | Tidak disentuh: `git diff` 0 byte untuk `resources/views/livewire/classroom/**`, `layouts/classroom.blade.php`, `resources/js/**`, `app/**`, `routes/**`; suite penuh lulus (B.14). Pemeriksaan di HP/1440 untuk butir ini adalah lingkup PR L-16a/b/c |
| Notifikasi, Profil, Pusat Bantuan (admin), Dashboard | Tidak berubah di bagian B; Pusat Bantuan dan Dasbor admin: Bagian A (kolom pertama menempel, T13), terbukti identik di desktop |
| **Admin dan instruktur: semua menu sesuai peran** | `layouts/admin.blade.php` dan `components/admin/sidebar.blade.php` tidak diubah (diff 0 byte); menu per peran sama (kode respons 48/48 identik, `b-matriks-peran.md`) |
| **Admin dan instruktur: semua aksi di tabel** | Transaksi: Detail, Sinkron, Ubah status, Hapus (aksi dan syarat tampil sama: Sinkron hanya pending, Hapus hanya belum lunas); Pengguna: Ubah, Nonaktifkan, Aktifkan kembali, Jadikan/Cabut superadmin (per `UserPolicy`); Pendaftaran Manual: Ubah akses (editor sebaris), Hapus; Tugas Harian: Unduh, Nilai Tugas; Tugas Akhir: Unduh, Beri Nilai; Post/Pre-Test: Edit, Hapus, Arsipkan, Pulihkan, pilih-soal, Pindahkan ke UK, Atur kuota. Aksi Livewire dan `wire:confirm` identik (`wire:click` sama persis sebelum/sesudah, B.6); ketukan sentuh nyata berfungsi (B4) |

### B.13 Kriteria "Selesai bila" (instruksi L-16 bagian 6)

> Diisi ulang dengan angka ukur akhir di **D.11**.

| Kriteria | Hasil |
|---|---|
| Transaksi dapat dikerjakan dari HP | Ya: kartu; 35 dari 35 kontrol terjangkau tanpa gulir mendatar; Detail, Ubah status, Hapus (konfirmasi) diketuk nyata (B4) |
| Pengguna dapat dikerjakan dari HP | Ya: kartu; 21 dari 21; Ubah dan Nonaktifkan (konfirmasi); tombol superadmin hanya untuk superadmin (B5) |
| Pendaftaran Manual dapat dikerjakan dari HP | Ya: kartu; 30 dari 30; editor akses sebaris, Hapus (konfirmasi) |
| Tugas masuk (Harian dan Akhir) dapat dikerjakan dari HP | Ya: kartu; 20 dari 20 dan 28 dari 28; unduh dan modal nilai selebar layar dengan Simpan di dasar (Bagian A, A7) |
| Nilai dan Kurikulum dapat dikerjakan dari HP | Ya (Bagian A): tabel Nilai bergulir (21 -> 0 elemen terpotong), tombol pelajaran tampak di sentuh (45 dari 45), kepala tidak terpotong |
| TIDAK ADA yang tidak bisa diakses | Audit 4 ukuran HP x 4 peran x halaman panel: `scrollWidth` <= lebar dan isian >= 16 px di semua sel; `clip` = 0 di semua halaman berkartu dan Post/Pre-Test. Pengecualian jujur: (1) daftar Kursus tetap tabel bergulir dengan kolom pertama menempel; kolom Aksi (tautan ke Kurikulum) harus digulir, jalur lain: ketuk judul membuka modal berisi tautan pengaturan (usul S1); (2) Dasbor mencatat `clip` 1-5 di 320-390 px yang POSITIF PALSU (judul kursus `truncate`; Bagian A.7) |
| Penyusunan kursus dan bank soal | Terjangkau di HP (tombol, tab, tabel); paling nyaman di desktop seperti yang dimaksud instruksi |

### B.14 Hasil suite penuh

Suite penuh (`php artisan test`, tanpa `--filter`, `env -i` dengan DB dan storage milik sendiri) pada komit `de9c27f` (kode, tes, dan build akhir; komit sesudahnya hanya harness, seeder, bukti, dan dokumen):

| Basis data | Hasil | Durasi |
|---|---|---|
| MariaDB 10.11 (`lms_test_d16h`) | **7119 lulus, 0 gagal**, 79.155 asersi | 1.135 dtk |
| MySQL 8.0.46 (`lms_test_d168h`, port 3307, replika CI) | **7119 lulus, 0 gagal**, 79.155 asersi | 1.365 dtk |

Hitungan: dasar `498df0c` 6953 lulus (77.307 asersi; catatan tahap baseline) + 79 tes Bagian A (`PanelAdminSentuhModal*`: 23 + 56) + 87 tes Bagian B (33 + 47 + 7) = **7119**. Tes lama tidak ada yang diubah, dilewati, atau dihapus.

Hasil sesudah tindak lanjut tinjauan (Bagian C): C.7 (7176 lulus di kedua basis data).

**Putaran pertama gagal pada satu tes LAMA, dan sebabnya ada di tes baru PR ini.** Pada pohon `a8a8176` (7118 lulus, 1 gagal, di kedua basis data) `Notifications/LocaleIndonesiaTest::test_pagination_navigation_is_indonesian` gagal (label `Pagination Navigation` tidak diterjemahkan), padahal lulus bila dijalankan sendirian. Dibuktikan berpasangan lalu per tes: gagal hanya bila didahului `KartuAdminPerPeranTest` atau `PanelAdminSentuhModalPerPeranTest` (Bagian A, tes baru juga). Sebab: Livewire memasang `Paginator::$defaultView = 'livewire::tailwind'` (statik PHP) saat memuat komponen berpaginasi dan tidak mengembalikannya bila komponen ditolak (403) sebelum selesai dirender; kedua tes per peran memuat Transaksi/Pengguna/Kursus sebagai peran yang ditolak, sehingga tampilan paginasi bawaan di tes berikutnya adalah tampilan Livewire yang ber-aria-label bahasa Inggris (terukur: sesudah tes penolak `Paginator::$defaultView` = `livewire::tailwind`, pada proses baru `pagination::tailwind`). Perbaikan (komit `de9c27f`): `tearDown()` di kedua berkas mengembalikan `Paginator::defaultView('pagination::tailwind')` dan `defaultSimpleView('pagination::simple-tailwind')`; `LocaleIndonesiaTest` dan PHP produksi tidak disentuh. Sesudahnya `tests/Feature/Mobile` diikuti `LocaleIndonesiaTest` = 268 lulus dan suite penuh di atas hijau di kedua basis data. Catatan untuk tes lain di masa depan: tes yang memuat komponen berpaginasi sebagai peran yang ditolak mewarisi hal yang sama.

---

## Bagian C (tindak lanjut tinjauan)

Dikerjakan sesudah tinjauan tiga lensa (kewenangan-peran, desktop-fungsi-aksi, kualitas-HP: 17 temuan) dan audit mutasi (35 mutan). Dasar sama (`498df0c`). **Tanpa PHP produksi, tanpa migrasi, tanpa rute, Gate, Policy, atau middleware yang berubah** (`git diff 498df0c...HEAD -- app routes database config` kosong; tidak ada `@can` atau `hasRole` baru). Yang berubah: atribut `aria-label` dan kelas di 12 berkas Blade, satu tautan baru (Kurikulum; rute dan syarat sama dengan yang sudah ada), satu aturan CSS, `public/build`, tes, dan harness. Semua angka DIUKUR (Chromium Playwright sentuh dan desktop; MariaDB 10.11 untuk browser; fixture yang sama dengan Bagian A dan B) kecuali yang ditandai `unverified`.

Penamaan: R1-R3 = lensa kewenangan-peran; D-F1..D-F5 = lensa desktop-fungsi-aksi; K-F1..K-F9 = lensa kualitas-HP (nomor F pada kedua lensa terakhir bentrok di laporan tinjauan, jadi diberi awalan).

### C.1 Keputusan per temuan

| Temuan | Keputusan | Perubahan | Bukti |
|---|---|---|---|
| **R1, D-F1, K-F2** label dalam nama (WCAG 2.5.3): `aria-label` menggantikan teks tampak ("Sinkron", "Jadikan superadmin", nama berkas) | **Diperbaiki** | aria-label dimulai dengan teks tampak: `Sinkron Midtrans <kode>`, `Jadikan superadmin: <nama>`, `<nama berkas dipotong>, unduh berkas tugas <siswa>` dan `... unduh file tugas akhir <siswa>` (ekspresi `Str::limit` yang SAMA dengan teks tampak). Nama siswa di aria-label sudah tampak di baris yang sama untuk peran yang sama: tidak ada data baru | `KartuAdminPerPeranTest::test_nama_aksesibel_*` pada HTML sungguhan 12 peran x halaman (teks tampak ada di dalam nama; `wire:loading` tidak dihitung); probe Chromium 390x844: ketidakcocokan 0 pada Transaksi, Pengguna, Pendaftaran, Tugas Harian, Tugas Akhir; 4 mutasi aria-label dibunuh |
| **R2** + mutan M04, M05, M10, M13, M14, M15, M21, M24 (selamat) | **Tes ditambah**, logika tidak diubah | lihat C.4 | 27 mutasi pada berkas kerja (dipulihkan sesudahnya), semuanya dibunuh |
| **R3** tabel Nilai berubah piksel di 1024x768 | **Tidak ada perbaikan**; pengecualian dari "desktop tidak berubah" dinyatakan eksplisit di C.2 | - | A.8 (7.052 piksel; sama dengan angka peninjau) |
| **D-F2** aturan `.modal-hp` di CSS build tidak dijaga tes | **Diperbaiki** | tes membaca CSS HASIL BUILD (yang disajikan cPanel tanpa Node) dan menuntut blok `@media(max-width:1023.98px){body .modal-hp{...}body .modal-hp-foot{...}body .modal-hp-foot button{...}}` persis sama dengan `app.css`, `vh` tepat sebelum `dvh` | `PanelAdminSentuhModalStrukturTest::test_css_build_memuat_aturan_modal_hp_persis...`; 3 mutasi CSS build dibunuh |
| **D-F3, K-F7** instruktur ke Kurikulum dari daftar Kursus: kolom Aksi 3,9 lebar layar jauhnya, target 36 px | **Diperbaiki sebagian** (kartu untuk Kursus tetap S1) | tautan teks "Kurikulum" 44 px di kolom pertama yang menempel, hanya di HP (`hidden max-lg:inline-flex`), `route('admin.courses.curriculum')` yang sama dengan kolom Aksi, tanpa `@can`/kondisi baru (tautan di kolom Aksi juga tanpa kondisi; rute dijaga middleware yang sama) | sentuh nyata 390x844 sebagai instruktur A: tautan 69x44 px di x=41, di dalam layar, ketukan membuka `/admin/courses/1/curriculum` (sebelumnya: tautan 36 px di x=717, harus digulir); `test_daftar_kursus_tautan_kurikulum_kolom_pertama_mengikuti_kursus_yang_boleh_dilihat` (instruktur: hanya kursusnya, tidak ada tautan kursus lain; admin dan superadmin: semua) |
| **D-F4, K-F4** judul/nama/email kolom pertama diringkas jadi 10-13 huruf tanpa `title` | **Diperbaiki** | Dasbor, Kursus, Artikel Bantuan: `max-lg:line-clamp-2 max-lg:break-words` (slug `break-all`), lebar kolom TIDAK diubah (<= 60% wadah tetap berlaku); Nilai Peserta: nama `break-words`, email `break-all` (terbaca utuh). Desktop tetap `truncate` | Chromium 390x844 SESUDAH: elemen berelipsis satu baris 0 di keempat tabel (peninjau mengukur sebelum tindak lanjut: Nilai 33 dari 40 baris, Kursus 10 dari 10, Artikel 20 dari 20); Nilai: 60 elemen, tidak ada yang terpotong; sisanya masih terpotong di baris ke-3 (Kursus 9 dari 20 elemen, Artikel 18 dari 20 termasuk slug panjang): judul penuh tersedia lewat modal Ubah (`c-verifikasi.md` bagian 3) |
| **D-F5** utilitas tanpa `max-lg:` bisa tampil di desktop | **Diperbaiki** untuk yang hanya dimaksudkan HP | `min-w-0` (modal Kursus, kolom pertama Kursus, opsi soal Post/Pre-Test), `flex-shrink-0` (bulatan huruf dan tombol hapus opsi), `justify-center` (Beri Nilai Tugas Akhir) kini berawalan `max-lg:`. Nomor S4 yang dirujuk tapi tanpa baris: ditulis (A.10) | `test_utilitas_penyelamat_hp_*` dan `test_modal_soal_bulatan_*`; 3 mutasi dibunuh; desktop identik piksel (C.3) |
| **K-F1** Simpan/Batal/Tutup modal 36-40 px | **Diperbaiki** | `body .modal-hp-foot button { min-height: 2.75rem }` di dalam `@media (max-width: 1023.98px)`, tanpa `!important`; bilah modal hanya memuat `<button>` (diperiksa) | e2e A7: tombol bilah terkecil >= 44 px pada 19 pembuka modal x 3 ukuran (73 asersi A7, C.3); modal Pengguna di 640x360 (38 px karena `sm:` menang atas ukuran HP) kini >= 44 px; 3 mutasi (CSS build dan `app.css`) dibunuh |
| **K-F3** kontras label kartu 2,54:1 dan akun nonaktif tampak dinonaktifkan | **Diperbaiki** | label `max-lg:before:text-gray-400` -> `gray-500` (4,83:1 di atas putih; 4,55:1 di atas gray-50) di lima halaman; kartu akun nonaktif di HP `max-lg:opacity-100 max-lg:bg-gray-50` (desktop tetap `opacity-60`), lencana "Nonaktif" `max-lg:text-gray-600` | axe 360x640 pada Pengguna (dua akun nonaktif di halaman 1): `color-contrast` 0 pelanggaran; `test_kartu_akun_nonaktif_abu_dan_tidak_dipudarkan_di_hp...` |
| **K-F8** ketidakcocokan dokumen | **Diperbaiki** | total JPEG bagian A 473.866 B (bukan 556 KB); sha256 `Sortable.min.js` vs tarball dibedakan (A.5), dan `unverified` untuk byte CDN | - |
| **K-F5** kontrol < 24 px yang tersisa di Kurikulum (tautan "Lihat halaman program", "Ubah Video perkenalan", "Dipakai N soal"), Kelola Pertanyaan (Edit/Hapus per soal 25x20 dan 43x20), flyer Edit Kursus, Dasbor ("Lihat Semua") | **Di luar lingkup** (`in_scope: false`), dicatat usul S21 | - | - |
| **K-F6** paginasi: halaman baru tidak kembali ke atas, layout-shift naik | **Tidak dikerjakan**, usul S20 | tampilan paginasi dipakai seluruh situs (S19); layout-shift terukur < 0,1 | - |
| **K-F9** tombol ikon pelajaran bernama Inggris lewat `title`, handle seret tanpa pengganti papan ketik | **Di luar lingkup**, usul S22 | - | - |
| **Temuan tambahan** (ditemukan saat e2e A7 ikut mengukur modal Kelola Pertanyaan) | **Diperbaiki** | baris opsi di modal Kelola Pertanyaan (kuis pelajaran): isian `flex-1` tanpa min-w-0 melebarkan panel 4 px di 320 px dan bulatan huruf gepeng, seperti Post/Pre-Test; `max-lg:min-w-0` dan `max-lg:flex-shrink-0` | probe 320x568: `scrollWidth` panel 324 -> 320; desktop 1440 dan 1024 (halaman, modal soal, modal impor): 0 piksel beda sebelum vs sesudah; `test_modal_kelola_pertanyaan_baris_opsi_*` |

### C.2 Desktop (>= 1024 px) tidak berubah, dengan SATU pengecualian yang dinyatakan

Pengecualian: tabel Nilai Peserta di 1024-sekitar 1250 px kini dapat digulir ke samping (pembungkus `overflow-x-auto` di dalam kotak `overflow-hidden`); sebelumnya kolom Grade, Status, Aksi terpotong diam-diam. Pada peramban dengan bilah gulir klasik (Windows) bilah gulir mendatar tampak di rentang itu. Ini SENGAJA (data yang tak terjangkau lebih buruk daripada bilah gulir); untuk menolaknya cukup `overflow-x-auto` -> `max-lg:overflow-x-auto` pada `course-grade-viewer.blade.php` (kolom di desktop kembali terpotong seperti sebelumnya).

Utilitas tanpa awalan `max-lg:` yang masih ada di diff dan alasannya netral di desktop: `overflow-x-auto` pada tabel Nilai (pengecualian di atas); `min-w-[min(280px,100%)]` pada isian cari Kursus dan Promo (sama dengan `min-w-[280px]` bila wadah >= 280 px, selalu terpenuhi dari 1024 px); kelas `modal-hp`, `relative z-[9999] w-full max-w-[...] m-5` pengganti gaya inline (identik piksel, A.8); `max-sm:grid-cols-1` (hanya < 640 px).

### C.3 Bukti Chromium sesudah tindak lanjut

Dijalankan terhadap server uji lokal (`php -S`, MariaDB, klon fixture `seed-l16d.php`), dengan `SORTABLE` (SortableJS 1.15.0 ASLI dari npm; bukan CDN dan bukan perangkat nyata) dan `BASE_SEBELUM` (arsip git `498df0c`, DB dan storage yang sama). Harness diperluas (README di sebelah `e2e.cjs`): A5 (judul kolom pertama membungkus, 4 asersi), A7 (tombol bilah >= 44 px pada setiap modal; tiga modal baru: Tugas Akhir rute mandiri, Kelola Pertanyaan soal dan impor), B1 (tepat satu kotak pencarian tampak), B2b (akun beremail 65 huruf, 4 asersi).

| Keluaran | Hasil |
|---|---|
| `c-e2e-keluaran.txt`: e2e PENUH (A + B, dengan SORTABLE dan BASE_SEBELUM) | **293 lulus, 0 gagal, 0 dilewati**. Kelompok A 148 (A0 1, A1 13, A2 12, A3 14, A4 3, A5 18, A6 8, A7 73, A8 5, A9 1) dan kelompok B 145 (B0 1, B1 60, B2 5, B2b 4, B3 40, B4 16, B5 5, B6 12, B7 1, B8 1); dibanding Bagian A dan B (132 + 141): +16 di A (A5 +4, A7 +12) dan +4 di B (B2b). **A9: 42 dari 42 tangkapan identik; B7: 78 dari 78 identik** (toleransi 8 tingkat per kanal); B8 kewenangan identik dengan sebelum |
| `c-e2e-b-ulang-keluaran.txt`: kelompok B diulang setelah B1/B2b diperkuat (menambah ukuran tepi kanan ISI kartu `isiKanan` dan `main.scrollWidth`, lihat di bawah), tanpa `BASE_SEBELUM` (B7 dan B8 dilewati) | **143 lulus, 0 gagal, 2 dilewati** (B7, B8: butuh server dasar; keduanya lulus pada putaran penuh di atas) |
| `c-verifikasi.md`: label dalam nama, axe `color-contrast`, tautan Kurikulum instruktur, judul membungkus, modal Kelola Pertanyaan, desktop Kelola Pertanyaan | lihat berkas |
| `c-mutasi.md` | 27 dari 27 mutasi dibunuh |

**Asersi harness yang gagal tanpa perbaikan.** (1) Putaran e2e pertama sesudah memperluas A7 GAGAL pada `A7 Kelola Pertanyaan: soal 320x568` (`gulirX: true`, panel `scrollWidth` 324 px) dan lulus sesudah `max-lg:min-w-0`/`max-lg:flex-shrink-0` pada baris opsi. (2) Mutan M15 (membuang `max-lg:break-all` pada email Pengguna): `clip` dan `docW` TIDAK mendeteksinya (`<main>` admin memotong diam-diam isi yang melebihi layar); yang mendeteksinya adalah ukuran tepi kanan ISI kartu: pada akun beremail 65 huruf di 360x640 `isiKanan` 315 px (utuh) vs **492 px** dan `main.scrollWidth` 360 vs **492** (mutan). Ukuran itu kini bagian B1 dan B2b. Akun id 52 dan 53 jatuh di halaman 2+ daftar Pengguna, itu sebabnya B2 (halaman pertama) tidak pernah mengukurnya; B2b mencarinya lewat kotak pencarian (juga di Pendaftaran Manual dan Transaksi).

### C.4 Tes baru (57; tes lama tidak diubah: `git diff --name-status 498df0c...HEAD -- tests` hanya `A`)

| Berkas | Tes baru | Mutan yang dibunuh |
|---|---|---|
| `KartuAdminPerPeranTest` (+32) | telepon/kota peserta tidak ada di HTML 12 peran x halaman (M04); id kiriman kursus lain ditolak lewat aksi Livewire, untuk instruktur dan admin, kiriman sendiri berfungsi, termasuk unduhan (M05); Item dan tanggal kartu Transaksi (M13); nama, email, peran, tanggal bergabung tiap akun di kartu Pengguna (M14); nama aksesibel memuat teks tampak pada HTML nyata (R1) x 12; akun nonaktif abu dan tidak dipudarkan (F3) x 2; tautan Kurikulum per peran (F7); tombol superadmin dan Sinkron | M04 (2 varian), M05 (2), M13 (2), M14, R1 (4), F3, F7 |
| `KartuAdminStrukturTest` (+21) | email/kode/berkas berawalan `max-lg:break-all` pada elemen yang merendernya (M15) x 5; satu isian pencarian dan tidak ada `wire:model` ganda (M10) x 5; setiap tautan Post/Pre-Test `max-lg:min-h-11` (M24) x 2; aria-label dimulai teks tampak; label gray-500 x 5; kartu nonaktif; utilitas berawalan `max-lg:`; baris opsi Kelola Pertanyaan | M10, M15, M24, F3 (2), F5 (3) |
| `PanelAdminSentuhModalStrukturTest` (+4) | bayangan tepi pada `th` DAN `td` (M21, memperketat tes yang ada); judul membungkus (F4); tautan Kurikulum kolom pertama (F7); CSS BUILD memuat blok `.modal-hp` persis (D-F2); tombol bilah 44 px di `app.css` dan hanya `<button>` di bilah (K-F1) | M21, F4, F7, D-F2 (2), K-F1 (2) |

Dua tes yang mengunci string yang kini berawalan `max-lg:` disesuaikan: `KartuAdminStrukturTest::test_modal_soal_bulatan_huruf_*` (bulatan huruf dan isian opsi Post/Pre-Test; juga menolak utilitas tak berawalan) dan `PanelAdminSentuhModalStrukturTest::test_isi_modal_tidak_melebar_*` (isian poin modal Kursus). Keduanya milik PR ini (berkas baru di L-16d), jadi daftar tes LAMA yang berubah tetap kosong.

Mutasi (dijalankan pada berkas kerja lalu dipulihkan; `git status` bersih sesudahnya; keluaran lengkap `bukti-l16d/c-mutasi.md`): **27 dari 27 dibunuh**. Dua mutan audit yang semula hanya dibunuh tes LAMA (M05 `courseSubmissions`, M14) kini dibunuh juga oleh tes baru. M34 (`env(safe-area-inset-bottom)` kode mati karena layout admin tanpa `viewport-fit=cover`) dan M07 (otorisasi ulang di `PengelolaAkun`) tetap setara.

### C.5 Usulan baru (bawaan paling konservatif dikerjakan)

| # | Usulan | Bawaan | Cara membalik |
|---|---|---|---|
| S20 | Paginasi di halaman berkartu: gulirkan `<main>` ke awal daftar saat pindah halaman (`scrollIntoView` Livewire menargetkan `body`, bukan `<main>` yang menggulir di layout admin) | **Tidak** (tampilan paginasi dipakai seluruh situs, S19) | pilihan `scrollTo` Livewire diarahkan ke `main` atau pendengar kecil di layout admin |
| S21 | Kontrol < 24 px yang tersisa di halaman yang disentuh L-16d tetapi di luar T15: Kurikulum (tautan "Lihat halaman program" 133x16, "Ubah Video perkenalan" 135x16, "Dipakai N soal" 154x20 per modul), Kelola Pertanyaan (Edit 25x20, Hapus 43x20 per soal), flyer Edit Kursus (22 px), Dasbor ("Lihat Semua" 99x20) | **Tidak** (di luar T15) | `max-lg:min-h-6` (atau `min-h-11` untuk Edit/Hapus soal) dan `max-lg:py-1.5` pada tautan itu |
| S22 | Kurikulum: nama aksesibel Indonesia untuk tombol ikon pelajaran ("Pratinjau pelajaran: ...", kini `title` Inggris) dan tombol "Naikkan/Turunkan" 44 px sebagai pengganti seret bagi pengguna papan ketik/pembaca layar (handle seret hanya dapat dioperasikan dengan penunjuk) | **Tidak** (sudah demikian sebelum PR ini; PR ini hanya membuat tombolnya tampak di sentuh) | tambah `aria-label` dan dua tombol yang memanggil `updateLessonOrder` yang sama |
| S1 | (tetap) kartu penuh untuk daftar Kursus | **Tidak**; kini ada tautan Kurikulum 44 px di kolom pertama | lihat B.8 |

### C.6 Yang tidak dapat diverifikasi di sandbox (`unverified`)

Sama dengan A.11 dan B.11 (Safari iOS, HP fisik, VoiceOver/TalkBack dan kendali suara nyata, papan ketik virtual, seret SortableJS nyata, `100dvh` dinamis, jaringan lambat, byte CDN asli). Label dalam nama diukur dengan nama aksesibel yang dihitung sendiri (aria-label vs teks tampak), bukan dengan kendali suara nyata.

### C.7 Hasil suite penuh (sesudah tindak lanjut)

Suite penuh (`php artisan test`, tanpa `--filter`, `env -i`, DB dan storage milik sendiri, kedua basis data BERSAMAAN pada DB dan storage berbeda) pada komit `095e8be` (kode, tes, dan build akhir; komit sesudahnya hanya dokumen, harness, dan bukti):

| Basis data | Hasil | Durasi |
|---|---|---|
| MariaDB 10.11 (`lms_test_d16g`) | **7176 lulus, 0 gagal**, 79.588 asersi | 926 dtk |
| MySQL 8.0.46 (`lms_test_d168g`, port 3307, replika CI) | **7176 lulus, 0 gagal**, 79.588 asersi | 1.071 dtk |

Hitungan: dasar `498df0c` 6953 lulus + 79 (Bagian A) + 87 (Bagian B) + 57 (Bagian C) = **7176**. Tes lama tidak ada yang diubah, dilewati, atau dihapus (`git diff --name-status 498df0c...HEAD -- tests`: hanya `A`). `public/build`: build kedua dari `storage/framework/views` kosong tidak mengubah `git status public/build`. Diff 0 byte terhadap `498df0c` untuk `app`, `routes`, `database`, `config`, `composer.*`, `phpunit.xml`, `.github`, `vite.config.js`, `resources/js`, `resources/views/livewire/classroom`, dan `resources/views/layouts`.

---

## Bagian D (bukti akhir sebelum/sesudah dan panduan uji perangkat nyata)

Dikerjakan sebagai pembuat bukti, SESUDAH Bagian A, B, dan C selesai. **Tidak ada kode produksi, tes, atau `public/build` yang diubah di bagian ini**: hanya bukti (`docs/paket-e/bukti-l16d/d-*`) dan dokumen ini. Semua angka DIUKUR ulang pada HEAD kode `91c2761` (kode produksi, tes, dan `public/build` identik dengan `095e8be`/`f7b27a5`; komit sesudahnya hanya dokumen, harness, dan bukti), kecuali yang ditandai `unverified`.

**Cara mengukur.** Satu basis data uji MariaDB 10.11 (klon fixture `seed-l16d.php`, 55 akun, 42 transaksi, 90 pendaftaran, 38 tugas harian, 22 tugas akhir) dipakai DUA server `php -S` sekaligus: SEBELUM = `git archive 498df0c` (port 8260) dan SESUDAH = worktree ini pada HEAD (port 8268), masing-masing dengan salinan `storage` sendiri (`LARAVEL_STORAGE_PATH`) dan kunci Midtrans PALSU lokal (supaya banner galat konfigurasi pembayaran tidak menutupi layar pertama). Jadi data, peran, dan waktu sama; yang berbeda hanya kode. Chromium Playwright: konteks sentuh `isMobile` + `hasTouch` di bawah 1024 px (`(hover: none)` dan `(pointer: coarse)` benar-benar `true`), desktop dengan mouse dari 1024 px, host luar diblokir. Alat ukur (`d16-audit.cjs`, `d16-shot.cjs`, `d16-modals.cjs`, `d16-peran.cjs`, `d16-qcount.php`) ada di luar repo; yang masuk repo adalah harness `harness-l16d/e2e.cjs` dan hasil ukurnya. Sesudah pengukuran: urutan pelajaran di basis data uji pulih (`1,2,3,4,5,6`), akun nonaktif tetap nonaktif, server dihentikan.

### D.1 Ringkasan angka akhir (SEBELUM -> SESUDAH)

| Butir | SEBELUM (`498df0c`) | SESUDAH (HEAD) | Bukti |
|---|---|---|---|
| T13 kontrol pelajaran yang hilang di layar sentuh (Pratinjau, Ubah, Hapus) | 45 per kursus (kursus 2: 42) | **0**; e2e A1: 45 tombol x 4 ukuran x 2 peran, semuanya opasitas 1, >= 44 px, di dalam layar. Desktop (mouse) tetap hover: opasitas 0, lalu 1 saat baris di-hover | D.3, `d-t13-t14-t15.md`, e2e A1 |
| T14 halaman dengan elemen terpotong (`clip > 0`), 320 / 360 / 390 / 640 px | 54 / 42 / 35 / 16 | **4 / 4 / 3 / 0** (sisa: Dasbor, positif palsu `truncate`) | D.3, `d-angka.md` |
| T14 tab Edit Kursus (isi / wadah, 360x640) | 475 / 304 px, terpotong, TIDAK bisa digulir | 588 / 304 px, bisa digulir, tab aktif digulirkan ke tampak | `d-t13-t14-t15.md`, e2e A3 |
| T14 tombol kepala Kurikulum yang melewati layar (360 px) | 4 (Nilai, Tugas Harian, Tugas Akhir, Tambah Modul) | **0** (kepala `flex-col`, tombol membungkus) | `d-t13-t14-t15.md`, e2e A2 |
| T14 tabel Nilai Peserta (360x640) | 844 px dalam kotak `overflow-hidden`: Grade, Status, Aksi tak terjangkau; 21 elemen terpotong | 759 px dalam `overflow-x-auto`: bisa digulir, kolom pertama menempel; 0 terpotong | D.3, e2e A4 |
| Kartu: kontrol baris yang terjangkau tanpa gulir mendatar (360x640) | 4 dari 134 | **134 dari 134** (Transaksi 35, Pengguna 21, Pendaftaran Manual 30, Tugas Harian 20, Tugas Akhir 28) | [d-jangkau.md](bukti-l16d/d-jangkau.md); e2e B3 (4 ukuran) |
| T15 kontrol < 24 px: Post-Test / Pre-Test | 52 / 27 | **0 / 0** (4 ukuran HP, 4 peran) | D.3, e2e B6 |
| Modal selebar layar (41 kombinasi peran x halaman) | 0 dari 41 | **41 dari 41** (360x640, 390x844, 640x360); lebih tinggi dari layar 20 -> 12 (360x640); modal tak bisa digulir 2 -> 0; Simpan terlihat tanpa menggulir dan menempel 15 -> 39 dari 39 (360x640), 30 -> 39 dari 39 (390x844) | D.5 |
| Sortable: geser vertikal langsung dari handle (360x640, SortableJS 1.15.0 ASLI, bukan CDN) | halaman tidak tergulir (0 px) | **tergulir 135 px**; menahan 300 ms lalu menyeret tetap mengubah urutan; desktop mouse tetap seret langsung | A.5, e2e A6 |
| Desktop >= 1024 px identik piksel (tangkapan isi penuh, toleransi 0) | - | **216 dari 219** (3 sengaja: tabel Nilai 1024x768); modal **94 dari 94** | D.4 |
| Jumlah kueri per komponen | - | **0 selisih** di 5 komponen berkartu x (GET, mount, cari, halaman 2) dan 16 kasus lain | D.6 |
| Kewenangan per peran | - | rute 33 x 8 pelaku identik; **0 kebocoran** pada 86 pemuatan x 207 nilai nyata; kartu 90 dari 90 identik; 19 halaman peserta/publik/kelas identik | D.7 |
| e2e Chromium | - | **293 lulus, 0 gagal, 0 dilewati** | D.8 |

### D.2 Tangkapan layar sebelum/sesudah (390x844 dan 1440x900)

Semua di `docs/paket-e/bukti-l16d/` (JPEG kualitas 76, 37-83 KB per berkas; 20 berkas baru, total 1.214.621 B; bersama 15 berkas bagian A dan B total JPEG di folder ini 1.975.542 B). Pita merah = SEBELUM (`498df0c`), pita hijau = SESUDAH (HEAD); data, peran, dan waktu sama. Tangkapan HP = satu layar (viewport 390x844, dipotong tingginya) pada posisi gulir yang sama di kedua sisi; tangkapan desktop = layar pertama 1440x900 diperkecil 50%.

| Berkas | Peran | Yang dilihat |
|---|---|---|
| [d-hp-390x844-kurikulum-kepala.jpg](bukti-l16d/d-hp-390x844-kurikulum-kepala.jpg) | instruktur A | Kepala Kurikulum: sebelum, tombol Pre-Test, Post-Test, Nilai... meluber ke kanan layar; sesudah, tombol menumpuk tanpa terpotong |
| [d-hp-390x844-kurikulum-pelajaran.jpg](bukti-l16d/d-hp-390x844-kurikulum-pelajaran.jpg) | instruktur A | Baris pelajaran: sebelum tidak ada tombol (opasitas 0 di sentuh); sesudah Pratinjau/Ubah/Hapus 44 px tampak, plus handle seret 44 px di kiri |
| [d-hp-390x844-edit-kursus-tab.jpg](bukti-l16d/d-hp-390x844-edit-kursus-tab.jpg) | instruktur A | Tab Edit Kursus: sebelum "Tugas Harian" di luar layar dan tak bisa digulir; sesudah bilah tab bergulir, tab aktif tampak |
| [d-hp-390x844-nilai-instruktur.jpg](bukti-l16d/d-hp-390x844-nilai-instruktur.jpg) | instruktur A | Nilai Peserta kursus 1 (hanya peserta kursus ini): sebelum terpotong; sesudah bergulir dengan kolom Peserta menempel; panel ketiga digulir ke kolom Grade dan Status |
| [d-hp-390x844-transaksi.jpg](bukti-l16d/d-hp-390x844-transaksi.jpg) | superadmin | Transaksi: tabel terpotong -> kartu (kode, status, pembeli, item, jumlah, tanggal, Detail/Sinkron/Ubah status/Hapus) |
| [d-hp-390x844-pengguna.jpg](bukti-l16d/d-hp-390x844-pengguna.jpg) | superadmin | Pengguna: kartu (nama, ID, email, peran, tanggal bergabung); akun nonaktif bertanda "Nonaktif" dengan Ubah dan Aktifkan kembali |
| [d-hp-390x844-pendaftaran-manual.jpg](bukti-l16d/d-hp-390x844-pendaftaran-manual.jpg) | superadmin | Pendaftaran Manual: kartu dengan Ubah (akses) dan Hapus |
| [d-hp-390x844-tugas-harian-instruktur.jpg](bukti-l16d/d-hp-390x844-tugas-harian-instruktur.jpg) | instruktur A | Tugas Harian kursus 1: kartu dengan unduh berkas dan Nilai Tugas; hanya siswa kursus ini |
| [d-hp-390x844-tugas-akhir-instruktur.jpg](bukti-l16d/d-hp-390x844-tugas-akhir-instruktur.jpg) | instruktur A | Tugas Akhir kursus 1 (rute mandiri): kartu dengan unduh dan Beri Nilai |
| [d-hp-390x844-post-test.jpg](bukti-l16d/d-hp-390x844-post-test.jpg) | instruktur A | Post-Test: kotak pilih-soal 24 px di pojok kartu; Edit/Arsipkan/Hapus 44 px; opsi jawaban satu kolom |
| [d-hp-390x844-modal-pelajaran.jpg](bukti-l16d/d-hp-390x844-modal-pelajaran.jpg) | instruktur A | Modal Ubah Pelajaran: sebelum kartu bermargin, Simpan di dasar isi setinggi 1.534 px (360x640); sesudah selebar layar, bilah Batal/Simpan menempel di dasar |
| [d-hp-390x844-modal-nilai-tugas.jpg](bukti-l16d/d-hp-390x844-modal-nilai-tugas.jpg) | instruktur A | Modal Nilai Tugas Harian: selebar layar, bilah Batal/Simpan 44 px |
| [d-hp-390x844-kolom-pertama-menempel.jpg](bukti-l16d/d-hp-390x844-kolom-pertama-menempel.jpg) | superadmin | Daftar Kursus digulir 240 px ke kanan: sebelum kolom judul ikut hilang; sesudah kolom Kursus menempel di kiri |
| [d-desktop-1440x900-kurikulum-hover.jpg](bukti-l16d/d-desktop-1440x900-kurikulum-hover.jpg) | instruktur A | Kurikulum desktop dengan baris pertama di-hover: Pratinjau/Ubah/Hapus muncul hanya pada baris itu, sama di kedua sisi |
| [d-desktop-1440x900-transaksi-tabel.jpg](bukti-l16d/d-desktop-1440x900-transaksi-tabel.jpg), [pengguna](bukti-l16d/d-desktop-1440x900-pengguna-tabel.jpg), [pendaftaran-manual](bukti-l16d/d-desktop-1440x900-pendaftaran-manual-tabel.jpg), [tugas-harian](bukti-l16d/d-desktop-1440x900-tugas-harian-tabel.jpg), [nilai](bukti-l16d/d-desktop-1440x900-nilai-tabel.jpg), [post-test](bukti-l16d/d-desktop-1440x900-post-test.jpg) | superadmin / instruktur A | Desktop tetap TABEL (kolom, jarak, dan tombol sama persis); selisih piksel di D.4 |

### D.3 Audit HP: angka per halaman (5 ukuran x 4 peran x 30 halaman panel)

Audit L-16 (rumus `clip`, `hs`, `<24`, `<44`, `inp<16` dari `harness-l16/audit-hp.cjs`), 430 pemuatan per sisi (5 ukuran x 86 halaman x peran), semua HTTP 200. Berkas lengkap: [d-angka.md](bukti-l16d/d-angka.md) (per halaman x 5 ukuran untuk `clip`, `hs`, `<24`, `<44`), [d-audit-ringkas.json](bukti-l16d/d-audit-ringkas.json) (nilai per peran: `docW`, lebar, `clip`, `hs`, `<24`, `<44`, `inp<16`, galat JS, sebelum dan sesudah), [d-t13-t14-t15.md](bukti-l16d/d-t13-t14-t15.md).

**Syarat lulus (instruksi bagian 9 butir 2).**

| Ukuran | halaman `docW > lebar` | halaman `clip > 0` | elemen terpotong | `inp<16 > 0` | galat JS baru |
|---|---|---|---|---|---|
| 320x568 | 0 | 54 -> **4** | 408 -> **20** | 0 | 0 (`Sortable is not defined` pada 10 halaman Kurikulum: sama, CDN diblokir) |
| 360x640 | 0 | 42 -> **4** | 178 -> **20** | 0 | 0 |
| 390x844 | 0 | 35 -> **3** | 125 -> **5** | 0 | 0 |
| 640x360 | 0 | 16 -> **0** | 90 -> **0** | 0 | 0 |
| 1440x900 | 0 | 0 | 0 | 60 (di atas `lg`, tidak berlaku; sama dengan sebelum) | 0 |

`scrollWidth` dokumen sama dengan lebar layar pada seluruh 430 pemuatan (sebelum dan sesudah). Catatan (A.3): `<main>` admin memotong isi yang melebihi layar tanpa gulir mendatar, jadi `scrollWidth` memang tidak pernah melebihi lebar; yang membedakan sebelum dan sesudah adalah `clip` dan keterjangkauan kontrol, bukan angka ini. Total target < 24 px di 86 halaman x peran: 624 -> **78** (320 dan 360), 664 -> **78** (390), 678 -> **78** (640); target < 44 px: 1285 -> 600, 1307 -> 620, 1371 -> 645, 1483 -> 747 (1440: 1206 dan 2609, tidak berubah).

**Sisa `clip > 0` seluruhnya positif palsu di Dasbor** (judul kursus di `p.truncate` yang SENGAJA dipotong dengan elipsis: 5, 5, 3 elemen pada 320, 360, 390 px untuk tiap peran; rumus asli harness menghitung `span` di dalam `truncate` sebagai terpotong; e2e A8 memakai rumus yang menyisihkan pemotongan oleh leluhur di dalam layar dan memberi `clip = 0` di semua halaman). Jadi bunyi syarat "`clip` = 0 di semua halaman (selain hiasan)" terpenuhi hanya dengan pengecualian itu.

**Per halaman, 390x844** (nilai terburuk antar peran; `a -> b` = sebelum -> sesudah; 5 ukuran di `d-angka.md`):

| halaman | `docW`/lebar | `clip` | `hs` | `<24` | `<44` | `inp<16` |
|---|---|---|---|---|---|---|
| Dasbor | 390/390 | 3 | 1 | 1 | 2 | 0 |
| Kursus (daftar) | 390/390 | 0 | 1 | 0 | 12 | 0 |
| Edit Kursus, tab Info | 390/390 | 1 -> 0 | 0 -> 1 | 6 -> 5 | 37 -> 36 | 0 |
| Edit Kursus, tab Kurikulum | 390/390 | 3 -> 0 | 0 -> 1 | 5 | 14 -> 13 | 0 |
| Edit Kursus, tab Tugas Akhir | 390/390 | 1 -> 0 | 1 | 10 -> 0 | 19 -> 3 | 0 |
| Edit Kursus, tab Tugas Harian | 390/390 | 1 -> 0 | 1 | 7 -> 0 | 16 -> 5 | 0 |
| Kurikulum | 390/390 | 2 -> 0 | 0 | 4 -> 5 | 13 | 0 |
| Post-Test | 390/390 | 0 | 0 | 52 -> 0 | 72 -> 12 | 0 |
| Pre-Test | 390/390 | 0 | 0 | 27 -> 0 | 34 -> 5 | 0 |
| Nilai Peserta | 390/390 | 21 -> 0 | 0 -> 1 | 0 | 5 -> 6 | 0 |
| Tugas Akhir (rute mandiri) | 390/390 | 0 | 1 -> 0 | 9 -> 0 | 18 -> 3 | 0 |
| Kelola Pertanyaan (kuis) | 390/390 | 0 | 0 | 2 | 4 | 0 |
| Pengguna | 390/390 | 0 | 1 -> 0 | 0 | 6 -> 5 | 0 |
| Transaksi | 390/390 | 0 | 1 -> 0 | 0 | 7 -> 6 | 0 |
| Pendaftaran Manual | 390/390 | 0 | 1 -> 0 | 0 | 8 -> 7 | 0 |
| Kode Promo | 390/390 | 0 | 1 | 0 | 1 | 0 |
| Kategori | 390/390 | 0 | 1 | 0 | 1 | 0 |
| Outbox FMS | 390/390 | 0 | 1 | 0 | 5 | 0 |
| Outbox FMS (detail) | 390/390 | 0 | 0 | 0 | 1 | 0 |
| Permintaan In-House | 390/390 | 0 | 1 | 0 | 6 | 0 |
| Kode Alumni | 390/390 | 0 | 0 | 0 | 3 | 0 |
| Pusat Bantuan: Kategori | 390/390 | 0 | 1 | 0 | 1 | 0 |
| Pusat Bantuan: Artikel | 390/390 | 0 | 1 | 0 | 2 | 0 |
| Profil | 390/390 | 0 | 0 | 0 | 15 | 0 |

Kenaikan yang tampak di tabel bukan kontrol baru: kontrol yang dulu berada di luar layar (di kolom kanan yang terpotong atau di kepala halaman yang meluber) kini masuk layar sehingga baru terhitung oleh audit (misalnya Kurikulum `<24` 4 -> 5: tautan "Dipakai N soal" per modul 154x20; Nilai `<44` 5 -> 6: tombol "Hitung Ulang Semua" 304x36 yang dulu di luar layar; daftar Kursus di 640x360 `<44` 13 -> 23: tombol status "Published" 96x28 dan jumlah siswa 44x32 yang kini berada di dalam layar karena kolom pertama dipersempit). Semuanya di luar T15 (usul S21 dan S23).

**T13.** `acurr`/`aedit_curr`/`acurr2`, semua peran, 360x640 dan 390x844: elemen `group-hover` 48 (kursus 2: 45), tidak tampak 45 -> **0** (42 -> 0), kontrol hilang 45 -> **0**. Di 1440x900 (mouse) angkanya SAMA dengan sebelum (45 tersembunyi tanpa hover): desktop tetap hover. **T14.** Tab: 4 tab, terpotong dan tidak bisa digulir -> bisa digulir di 320, 360, 640; kepala Kurikulum: arah `row` -> `column` di bawah lg, tombol melewati layar 4 -> 0 (320, 360, 390), 1 -> 0 (640); tabel Nilai: terpotong -> bisa digulir di 320, 360, 390, 640. **T15.** Post-Test `<24` 52 -> 0 dan `<44` 67-72 -> 10-12; Pre-Test `<24` 27 -> 0 dan `<44` 34 -> 5 (superadmin, admin, instruktur A dan B; 320, 360, 390, 640); `clip` Post-Test 320: 13 -> 0. Sisa `<44` = isian teks 38-42 px (usul S8), tombol akun navbar 32 px (S10), paginasi vendor (S19).

### D.4 Desktop (>= 1024 px) tidak berubah: selisih piksel

| Bukti | Hasil |
|---|---|
| Tangkapan ISI PENUH 1440x900, 1280x800, 1024x768; superadmin (30 halaman), admin (30), instruktur A (13) = 219 berkas per sisi; `compare.py` toleransi 0 dengan topeng derau lencana acak Dasbor | **216 identik**; 3 berbeda: tabel Nilai Peserta di 1024x768 untuk ketiga peran (7.052 piksel, selisih maksimum 8 tingkat warna, 27 piksel > 3 tingkat). SENGAJA: tabel kini di pembungkus gulir (pengecualian yang dinyatakan di C.2). 1280 dan 1440: identik. [d-desktop-piksel-halaman.txt](bukti-l16d/d-desktop-piksel-halaman.txt) |
| 94 tangkapan modal terbuka (1440x900 dan 1024x768; superadmin, admin, instruktur A), penunjuk dipindah dari pembuka dan jeda 1,4 dtk | **94 dari 94 identik** (toleransi 0). [d-desktop-piksel-modal.txt](bukti-l16d/d-desktop-piksel-modal.txt) |
| Putaran pertama modal (penunjuk dibiarkan di atas pembuka, jeda 0,9 dtk) | 88 dari 94 identik; 6 berbeda 109-14.393 piksel, SEMUANYA di LATAR belakang di balik lapisan gelap (tombol "Tambah Kategori"/"Tambah User" dan ikon Ubah baris, 1-84 tingkat warna): transisi warna hover tombol yang masih berjalan karena penunjuk tertinggal di atas pembuka; panel modal sendiri tidak berbeda: 0 dari semua piksel yang berbeda berada di dalam persegi panel modal (dihitung terhadap `modal.json`). Dibuktikan dengan putaran kedua di atas (0 beda). [d-desktop-piksel-modal-putaran1.txt](bukti-l16d/d-desktop-piksel-modal-putaran1.txt) |
| e2e A9 dan B7 (toleransi 8 tingkat per kanal, menyerap antialias) | A9 **42 dari 42**; B7 **78 dari 78** (14 halaman x peran dan 12 modal, 1440/1280/1024) |

Jadi: selisih piksel desktop nol di 310 dari 313 tangkapan (219 halaman + 94 modal); tiga sisanya satu penyebab yang disengaja dan dijelaskan.

### D.5 Modal di HP (butir 6): inventaris saat runtime

Inventaris saat runtime dengan `d16-modals.cjs` (membuka tiap pembuka modal pada halaman segar; peran superadmin dan instruktur A; 41 kombinasi peran x halaman; SEBELUM dan SESUDAH diukur pada waktu dan dengan alat yang sama). Tabel lengkap, catatan pengukuran, dan daftar modal yang masih lebih tinggi dari layar: [d-modal.md](bukti-l16d/d-modal.md).

| ukuran | modal terbuka | selebar layar | lebih tinggi dari layar | tak bisa digulir | berombol utama | Simpan terlihat tanpa gulir | Simpan menempel | tertutup papan ketik tanpa jalan gulir (simulasi) | isian < 16 px |
|---|---|---|---|---|---|---|---|---|---|
| 360x640 | 41 | 0 -> 41 | 20 -> 12 | 2 -> 0 | 39 | 15 -> 39 | 0 -> 39 | 0 | 0 |
| 390x844 | 41 | 0 -> 41 | 9 | 0 | 39 | 30 -> 39 | 0 -> 39 | 2 -> 0 | 0 |
| 640x360 | 41 | 0 -> 41 | 28 -> 19 | 2 -> 0 | 39 -> 37 | 1 -> 37 | 0 -> 37 | 0 | 0 |
| 1440x900 | 41 | 0 | 7 | 0 | 39 | 32 | 0 | 0 | 39 |

Hasil: 41 dari 41 modal selebar layar di ketiga ukuran HP (sebelum 0); modal yang lebih tinggi dari layar tinggal 12 / 9 / 19 dan SEMUANYA menggulir di dalam panelnya dengan Simpan menempel (sebelumnya dua modal Import Soal di Kelola Pertanyaan lebih tinggi dari layar dan tidak bisa digulir: tombol Import tak terjangkau); Simpan terlihat tanpa menggulir pada 39 dari 39 (360x640 dan 390x844) dan 37 dari 37 (640x360, ditambah dua modal Pengguna yang diperiksa langsung); dua kasus "tertutup papan ketik tanpa jalan gulir" pada simulasi 390x844 menjadi 0; isian < 16 px = 0. Desktop 1440x900: tidak selebar layar, tanpa bilah menempel, tidak berubah (D.4). Dua modal tanpa tombol utama (Peserta Kursus, Detail Transaksi) hanya punya tombol tutup 44 px. Catatan alat: pada putaran pertama alat asli salah memilih tombol "+ Tambah ..." sebagai tombol utama pada empat modal setelah bilah menempel (D.13); putaran D.5 memakai pemilihan yang dikoreksi dan e2e A7 memeriksa bilahnya langsung.

Tangkapan: [d-hp-390x844-modal-pelajaran.jpg](bukti-l16d/d-hp-390x844-modal-pelajaran.jpg) dan [d-hp-390x844-modal-nilai-tugas.jpg](bukti-l16d/d-hp-390x844-modal-nilai-tugas.jpg). e2e A7 (73 asersi) memeriksa langsung pembuka modal x 3 ukuran HP: panel `left = 0`, lebar = layar, tidak lebih tinggi dari layar tanpa gulir di dalam, bilah `.modal-hp-foot` `sticky` dan terlihat penuh tanpa menggulir, tombol bilah >= 44 px; di 1440 panel tidak selebar layar dan bilah tidak `sticky`. `unverified`: papan ketik virtual NYATA (simulasi hanya memendekkan viewport ke 60%).

### D.6 Jumlah kueri per komponen berkartu

Dihitung dengan `DB::listen` (halaman penuh lewat kernel HTTP sebagai peran itu, lalu `Livewire::test` mount, cari, halaman 2; `--repeat 3`, cache Blade hangat). Tabel lengkap: [d-kueri.md](bukti-l16d/d-kueri.md).

| Komponen | GET | mount | cari | halaman 2 | HTML (B) | simpul DOM |
|---|---|---|---|---|---|---|
| Transaksi | 15 | 13 | 11 | 13 | 122.546 -> 151.802 | 1745 -> 1815 |
| Pengguna | 5 | 3 | 3 | 3 | 108.751 -> 126.492 | 1315 -> 1357 |
| Pendaftaran Manual | 7 | 5 | 5 | 5 | 111.804 -> 142.481 | 1454 -> 1484 |
| Tugas Harian (kursus 1) | 18 | 11 | 6 | 10 | 92.317 -> 110.740 | 1166 -> 1166 |
| Tugas Akhir (kursus 1) | 15 | 8 | 8 | 6 | 111.818 -> 133.673 | 1432 -> 1432 |
| Tugas Akhir (rute mandiri) | 10 | - | - | - | 108.591 -> 129.952 | 1383 -> 1383 |

Jumlah kueri **sama sebelum dan sesudah di semua sel** (juga untuk admin dan instruktur A pada komponen yang sama, dan 10 halaman lain yang disentuh). Harga kartu: HTML +17 s.d. +31 KB mentah per halaman (label teks tombol dan kelas `max-lg:`), simpul DOM +0 s.d. +70; tidak ada kueri tambahan.

### D.7 Matriks peran hasil ukur (siapa melihat apa, sebelum vs sesudah)

Tiga lapis bukti, semuanya SEBELUM vs SESUDAH pada basis data yang sama:

1. **Kartu: 15 halaman x 6 peran = 90 kombinasi** ([d-matriks-peran.md](bukti-l16d/d-matriks-peran.md)): kode respons, kolom tabel (`th`), aksi Livewire per nama dan jumlah, jumlah email dan uang unik di `<main>`: **90 dari 90 identik** (43 berisi). Ringkasan (angka = aksi di halaman pertama):

| Halaman | Superadmin | Admin | Instruktur pemilik | Instruktur lain | Peserta | Tamu |
|---|---|---|---|---|---|---|
| Transaksi | 200: Detail 15, Ubah status 15, Sinkron 2, Hapus 3; 13 email, 13 jumlah uang | 200, sama | 403 | 403 | 403 | 302 |
| Pengguna | 200: Ubah 10, Nonaktifkan 8, Aktifkan 2, **Jadikan superadmin 1**; 10 email | 200: Ubah 8, Nonaktifkan 7, Aktifkan 1, **tanpa tombol superadmin** | 403 | 403 | 403 | 302 |
| Pendaftaran Manual | 200: Ubah akses 15, Hapus 15; 6 email | 200, sama | 403 | 403 | 403 | 302 |
| Tugas Harian / Tugas Akhir kursus 1 | 200: Nilai 10 / 14, Unduh 10 | 200, sama | 200, **hanya kursusnya**; 10 / 14 email | 403 | 403 | 302 |
| Tugas Harian kursus 2 (pemilik: instruktur B) | 200: Nilai 7, Unduh 7 | 200, sama | 200 untuk instruktur B (pemilik): 7 | 403 untuk instruktur A | 403 | 302 |
| Nilai Peserta, Kurikulum, Post-Test, Pre-Test | 200 | 200 | 200 hanya kursus miliknya | 403 pada kursus orang lain | 403 | 302 |

2. **Rute: 33 rute panel x 8 pelaku** (tamu, peserta, akun nonaktif, admin yang dinonaktifkan sesudah sesi hidup, instruktur A, instruktur B, admin, superadmin): matriks kode respons **identik** dengan sebelum ([d-peran-rute.md](bukti-l16d/d-peran-rute.md)). Peserta 403 di semua rute `/admin/*`; tamu dan akun nonaktif 302 ke `/login`; sesi admin yang dinonaktifkan sesudah masuk langsung 302 di SEMUA rute; instruktur hanya kursus miliknya (kursus orang lain 403) dan 403 di semua rute admin-saja; menu sidebar identik (D.10).
3. **Kebocoran data: 86 pemuatan** (instruktur A 13, B 13, admin 30, superadmin 30 halaman) dicari terhadap **207 nilai nyata** (peserta yang hanya ada di satu kursus, judul kursus/tugas, kode transaksi dan promo, email/telepon In-House, NPWP, nomor kwitansi, email staf dan akun nonaktif, jumlah uang) di HTML MENTAH: **0 temuan** sebelum dan sesudah; kontrol positif 6 dari 6 benar. Di tingkat PHPUnit hal yang sama dikunci per peran oleh `KartuAdminPerPeranTest` dan `PanelAdminSentuhModalPerPeranTest` (`assertDontSee` pada nilai nyata).

Tambahan: HTML halaman **peserta dan publik** (Beranda, Daftar kursus, Halaman program, Pusat Bantuan, Dasbor peserta, Profil, delapan halaman kelas dalam pratinjau staf: video, teks, kuis, PDF, tugas, Post-Test, Pre-Test, Tugas Akhir) diambil dari kedua server, dinormalkan (token CSRF, id Livewire, nama berkas CSS berhash, port), dan **identik pada 19 dari 19 halaman** ([d-peserta-identik.md](bukti-l16d/d-peserta-identik.md)): PR ini tidak mengubah apa pun yang dilihat peserta.

### D.8 Harness e2e terhadap HEAD

`node docs/paket-e/harness-l16d/e2e.cjs http://127.0.0.1:8268` dengan `SORTABLE` (SortableJS 1.15.0 ASLI dari npm, sha256 `Sortable.min.js` = `8a9889aecc2f011e15031fed87eeb35ac75e62655a7b4889ba247ee8ea872474`; BUKAN CDN dan BUKAN perangkat nyata) dan `BASE_SEBELUM` (server `498df0c`, DB sama). Keluaran lengkap: [d-e2e-keluaran.txt](bukti-l16d/d-e2e-keluaran.txt) (spasi akhir baris dibuang).

**RINGKASAN: 293 lulus, 0 gagal, 0 dilewati.** Kelompok A 148 (A0 1, A1 13, A2 12, A3 14, A4 3, A5 18, A6 8, A7 73, A8 5, A9 1) dan kelompok B 145 (B0 1, B1 60, B2 5, B2b 4, B3 40, B4 16, B5 5, B6 12, B7 1, B8 1): sama dengan hasil Bagian C (C.3). Ringkasan hasil kunci: A1 45 tombol pelajaran tampak di 4 ukuran x 2 peran; A6 gulir dari handle 135 px dan seret setelah menahan 300 ms mengubah urutan (dipulihkan); A7 modal selebar layar dengan bilah menempel; A8 22 halaman x peran x 4 ukuran dengan `clip = 0` dan isian >= 16 px; B3 134 kontrol baris >= 44 px dan di dalam layar; B4 ketukan sentuh nyata (Detail, Ubah status, Ubah akun, Ubah akses, Nilai Tugas, Beri Nilai membuka modal/editor; Hapus, Nonaktifkan, dan Hapus enrollment memunculkan konfirmasi yang dibatalkan tanpa mengubah data); B5 admin biasa tanpa tombol superadmin dan instruktur hanya melihat siswa kursusnya; B8 48 kombinasi halaman x peran identik. Urutan pelajaran di basis data uji sesudah e2e: `1,2,3,4,5,6` (pulih).

Build: `public/build` yang di-commit dibandingkan dengan build ulang dari salinan bersih HEAD (`storage/framework/views` kosong, `npm run build`): ke-10 aset termasuk `app-CyRTFI9K.css` (186.436 B) **identik byte demi byte**; satu-satunya selisih `manifest.json` adalah jalur kunci `node_modules/pdfjs-dist` akibat tautan simbolik `node_modules` pada salinan uji (bukan isi build).

### D.9 Lighthouse seluler (informasi; bukan syarat lulus)

Lighthouse 13.9.1 (pengaturan seluler bawaan), median 3 run per halaman, SEBELUM lalu SESUDAH berurutan pada DB yang sama, cookie sesi dari login form, font, CDN, dan pelacak diblokir. Berkas: [d-lighthouse.md](bukti-l16d/d-lighthouse.md).

| halaman | kinerja | aksesibilitas | praktik terbaik | LCP (ms) | TBT (ms) | CLS | audit aksesibilitas gagal (sesudah) | audit praktik terbaik gagal (sesudah) |
|---|---|---|---|---|---|---|---|---|
| Transaksi (superadmin) | 97 -> 96 | 91 | 100 | 1980 -> 2130 | 104 -> 102 | 0 | color-contrast(5), select-name(1) | - |
| Pengguna (superadmin) | 97 | 96 -> 100 | 100 | 1980 -> 1981 | 39 -> 53 | 0 | - | - |
| Pendaftaran Manual (superadmin) | 97 -> 96 | 90 | 100 | 1982 -> 2132 | 72 -> 58 | 0 | color-contrast(2), label(1) | - |
| Tugas Harian, tab Edit Kursus (superadmin) | 98 -> 97 | 95 | 100 | 1830 -> 1981 | 58 -> 52 | 0 | select-name(2) | - |
| Kurikulum (instruktur A) | 94 | 93 | 96 | 2430 -> 2431 | 48 -> 54 | 0 | color-contrast(4), heading-order(1) | errors-in-console(3) |
| Post-Test (instruktur A) | 97 -> 96 | 94 | 100 | 1982 -> 2130 | 104 -> 98 | 0 | label(5) | - |
| Nilai Peserta (instruktur A) | 98 -> 97 | 91 -> 95 | 100 | 1830 -> 1981 | 55 -> 56 | 0 | select-name(1) | - |

Kinerja ikut derau CPU sandbox (satu poin dan LCP +-150 ms ada di dalam derau; tidak ada regresi bermakna). Aksesibilitas: Pengguna 96 -> 100 (dua kegagalan `color-contrast` hilang: akun nonaktif tidak lagi dipudarkan di HP, Bagian C K-F3) dan Nilai 91 -> 95 (`color-contrast` 5 -> 0; kartu statistik tidak berubah di diff, jadi penyebab tidak diselidiki dan dicatat apa adanya); halaman lain sama. Satu-satunya penambahan: Kurikulum `color-contrast` 3 -> 4 (tombol "Tugas Akhir", usul S24, D.13). Galat konsol Kurikulum (3) = `Sortable is not defined` (CDN diblokir di sandbox), sama dengan sebelum.

### D.10 Daftar fitur yang wajib tetap berfungsi (instruksi L-16 bagian 8), hasil ukur akhir

Diperiksa di 390 px (HP) dan 1440 px (desktop). Butir sisi peserta TIDAK disentuh PR ini; buktinya diperiksa sebagai ketiadaan perubahan.

| Butir | Hasil NYATA |
|---|---|
| Video YouTube, video unggahan, PDF, materi teks, Tugas harian dan Tugas Akhir (sisi peserta), Pre-Test/Post-Test/Kuis (sisi peserta), kunci urutan, Mode Preview admin, Syarat Kelulusan, sertifikat, masa akses, Beli tamu/promo/Midtrans, banner cookie, pelacakan | **Tidak berubah**: `git diff 498df0c..HEAD` = 0 byte untuk `app/`, `routes/`, `database/`, `config/`, `resources/js/`, `resources/views/layouts/`, `resources/views/livewire/classroom/`; HTML 19 halaman peserta/publik/kelas (video, teks, kuis, PDF, tugas, Post-Test, Pre-Test, Tugas Akhir dalam pratinjau staf) identik sesudah normalisasi (D.7); suite penuh 7176 lulus di MariaDB dan MySQL 8 (C.7). Perilaku di HP/iOS NYATA bagi butir ini adalah lingkup L-16a/b/c dan `unverified` di sini |
| Notifikasi, Profil, Pusat Bantuan, Dasbor (peserta) | Halaman Profil, Pusat Bantuan publik, dan Dasbor peserta identik (D.7). Pusat Bantuan dan Dasbor ADMIN: bagian A (kolom pertama menempel; `clip` Artikel Bantuan 0; desktop identik piksel) |
| **Admin dan instruktur: semua menu sesuai peran** | Audit 430 pemuatan: butir menu sidebar **identik sebelum/sesudah pada semua pemuatan**. Superadmin dan admin: 12 butir (Dashboard, Courses, Categories, Promo Codes, Pembayaran, Permintaan In-House, Outbox FMS, Enrollment, Kode Alumni, Users, Settings, Pengaturan Profil); instruktur A dan B: 3 butir (Dashboard, Kursus Saya, Pengaturan Profil). Matriks kode respons 33 rute x 8 pelaku identik; peserta dan akun nonaktif ditolak seperti sebelumnya (D.7) |
| **Admin dan instruktur: semua aksi di tabel** | **230 tabel** pada 430 pemuatan: nama aksi Livewire pada baris pertama (`wire:click`) IDENTIK (0 selisih); satu-satunya tambahan: tautan "Kurikulum" di daftar Kursus (rute `admin.courses.curriculum` yang sama dengan kolom Aksi; Bagian C, D-F3). Per halaman x peran: 90 dari 90 kombinasi identik (kolom, aksi, email, uang). Ketukan sentuh NYATA (e2e B4 dan A1): Transaksi (Detail, Ubah status, Hapus dengan konfirmasi), Pengguna (Ubah, Nonaktifkan dengan konfirmasi), Pendaftaran Manual (Ubah akses sebaris, Hapus dengan konfirmasi), Tugas Harian dan Tugas Akhir (modal nilai), Kurikulum (Pratinjau di tab baru, Ubah membuka modal, Hapus dengan konfirmasi). Tidak diketuk (memanggil Midtrans): Sinkron, hanya dipastikan ada pada transaksi pending (2) |

### D.11 Kriteria "Selesai bila" (instruksi L-16 bagian 6), diisi angka ukur akhir

| Kriteria | Hasil NYATA |
|---|---|
| Transaksi dapat dikerjakan dari HP | **Ya.** Kartu; 35 dari 35 kontrol terjangkau tanpa gulir mendatar di 320/360/390/640; Detail membuka modal selebar layar, Ubah status membuka modalnya, Hapus meminta konfirmasi (B3, B4) |
| Pengguna dapat dikerjakan dari HP | **Ya.** 21 dari 21 (superadmin; admin 16 karena tanpa tombol superadmin); Ubah membuka modal, Nonaktifkan meminta konfirmasi; admin biasa tanpa tombol Jadikan/Cabut superadmin (B5) |
| Pendaftaran Manual dapat dikerjakan dari HP | **Ya.** 30 dari 30; editor akses sebaris (satu isian, satu Simpan, satu Batal, 44 px), Hapus dengan konfirmasi (B4) |
| Tugas Masuk (Harian dan Akhir) dapat dikerjakan dari HP | **Ya.** Tugas Harian 20 dari 20, Tugas Akhir 28 dari 28; unduh berkas dan modal nilai selebar layar dengan Simpan menempel (B3, B4, A7); instruktur hanya melihat siswa kursusnya (B5: 10 siswa kursus 1 terlihat, 3 nama siswa kursus lain TIDAK ada di HTML) |
| Nilai dan Kurikulum dapat dikerjakan dari HP | **Ya.** Nilai: 21 -> 0 elemen terpotong, Grade/Status/Aksi dan Hitung Ulang terjangkau setelah digulir (A4); Kurikulum: tombol kepala 4 -> 0 melewati layar, 45 dari 45 tombol pelajaran tampak dan >= 44 px (A1, A2), urutan pelajaran lewat handle 44 px dengan penundaan 150 ms hanya untuk sentuh (A6; seret di perangkat nyata `unverified`) |
| TIDAK ADA yang tidak bisa diakses | Audit 4 ukuran HP x 4 peran x 86 halaman: `scrollWidth` <= lebar di 430 dari 430 pemuatan; `inp<16` = 0; `clip` 54/42/35/16 -> 4/4/3/0 halaman dengan sisa hanya positif palsu Dasbor (D.3); tabel lain bergulir dengan kolom pertama menempel; modal: 0 -> 41 dari 41 selebar layar dan 2 -> 0 modal yang terkunci (D.5). Pengecualian jujur: daftar Kursus tetap tabel (kolom Aksi harus digulir; jalur lain: tautan "Kurikulum" 44 px di kolom pertama dan modal Ubah; usul S1); sisa target < 44 px non-aksi-utama (D.3, usul S8, S10, S19, S23) |
| Penyusunan kursus dan bank soal boleh tetap lebih nyaman di desktop | Terjangkau di HP: Edit Kursus (tab bergulir, 4 tab terjangkau), Post/Pre-Test (kontrol >= 24 px, aksi >= 44 px), Kelola Pertanyaan (modal selebar layar, dapat digulir) |

### D.12 Panduan uji perangkat nyata (untuk pemilik, sebelum rilis)

Instruksi L-16 bagian 9 butir 3 mewajibkan perangkat nyata; developer di sandbox hanya punya Chromium. **Belum dilakukan oleh siapa pun** (`unverified`): Safari iOS, Chrome Android, HP fisik. Uji satu iPhone (Safari, iOS 16.4 ke atas) dan satu Android kelas menengah (Chrome), di lingkungan uji atau akun uji (jangan mengubah data peserta sungguhan; Sinkron Midtrans dan Hapus memakai transaksi uji). Rekam layar <= 3 menit per perangkat dan catat model, versi OS, dan peramban.

**A. Masuk sebagai INSTRUKTUR pemilik kursus** (menu hanya Dashboard, Kursus Saya, Pengaturan Profil):

1. Kursus Saya -> ketuk tautan **Kurikulum** (di bawah judul kursus; tidak perlu menggulir ke kanan).
2. Kepala Kurikulum: tombol Pre-Test, Post-Test, Nilai, Tugas Harian, Tugas Akhir, Tambah Modul menumpuk dan seluruhnya tampak.
3. Baris pelajaran: tombol **Pratinjau, Ubah, Hapus tampak tanpa menekan lama** (ini inti T13). Ketuk Hapus -> muncul konfirmasi -> Batal. Ketuk Ubah -> modal Ubah Pelajaran selebar layar; **tombol Simpan menempel di dasar**; ketuk isian Judul (papan ketik terbuka) lalu periksa: Simpan masih terjangkau (gulir di dalam modal), bilah alamat tidak menutupinya, dan iPhone TIDAK memperbesar halaman sendiri saat isian diketuk.
4. **Ubah urutan pelajaran:** (a) geser jari vertikal dengan cepat mulai dari handle 6 titik di kiri baris: halaman harus menggulir, urutan TIDAK berubah; (b) tahan sebentar (sekitar 0,15 detik) pada handle lalu seret naik/turun dan lepas: urutan berubah dan tetap setelah halaman dimuat ulang. Ini bagian yang paling perlu perangkat nyata (di sini hanya SortableJS asli di Chromium).
5. Nilai: geser tabel ke samping; kolom Peserta menempel di kiri; kolom Grade, Status, dan tombol Hitung Ulang terjangkau.
6. Edit Kursus -> geser bilah tab ke kanan -> **Tugas Harian** dan **Tugas Akhir** (Tugas Masuk): kartu per kiriman; ketuk unduh berkas; Nilai Tugas / Beri Nilai membuka modal; isi nilai dan Simpan dengan papan ketik terbuka.
7. Post-Test / Pre-Test: kotak pilih-soal, Edit, Arsipkan, Hapus mudah disentuh tanpa salah ketuk; Tambah Soal -> modal selebar layar.
8. Pastikan HANYA siswa dan data kursus sendiri yang terlihat (tidak ada siswa kursus instruktur lain).

**B. Masuk sebagai ADMIN biasa, lalu SUPERADMIN:**

1. **Transaksi:** kartu (kode, status, pembeli, item, jumlah, tanggal); Detail -> modal; Ubah status -> modal; Hapus -> konfirmasi (batalkan); Sinkron hanya pada transaksi pending (di lingkungan uji saja).
2. **Pengguna:** Ubah -> modal; Nonaktifkan -> konfirmasi (batalkan atau pakai akun uji). **Admin biasa TIDAK melihat tombol Jadikan/Cabut superadmin** dan tidak punya tombol pada kartu admin/superadmin; superadmin melihat Jadikan superadmin pada kartu yang boleh.
3. **Pendaftaran Manual:** Ubah (akses) -> editor sebaris tunggal; Batal; Hapus -> konfirmasi (batalkan).
4. **Modal dengan papan ketik terbuka** (Tambah User, Ubah Akun, Nilai Tugas): ketuk Nama atau Nilai, periksa Simpan tetap terjangkau dan isian yang sedang diketik tidak tertutup papan ketik (usul S3: belum ada penyesuaian papan ketik; `unverified`).
5. Putar layar ke miring (landscape) pada Transaksi, Kurikulum, dan sebuah modal: tidak ada konten yang terpotong tanpa bisa digulir.

**C. Yang dicatat untuk tiap perangkat:** konten terpotong yang tidak bisa digulir; zoom otomatis saat mengetuk isian (iPhone); tombol yang tidak bisa disentuh karena terlalu kecil atau tertutup bilah alamat; modal yang terlalu tinggi; perbedaan perilaku seret handle antara iOS dan Android. Temuan masuk sebagai usul baru (S25 dan seterusnya), bukan perubahan kode di PR ini.

### D.13 Catatan jujur dan temuan pengukuran

- **Positif palsu `clip` Dasbor** masih tercatat oleh rumus asli harness (5, 5, 3 elemen di 320, 360, 390 px; D.3). Bukan cacat produk; rumus e2e A8 menyisihkannya.
- **Kenaikan `<24` dan `<44` di beberapa halaman** (D.3) adalah kontrol yang dulu di luar layar, bukan kontrol baru. Yang nyata dan belum dikerjakan: **usul S23** (baru): aksi utama halaman yang masih < 44 px di HP, yaitu "Hitung Ulang Semua" di Nilai (304x36), tombol status "Published" (28 px) dan jumlah siswa (32 px) di daftar Kursus. Bawaan: **tidak** (di luar T15; Nilai dan Kursus kini dapat diakses). Cara membalik: `max-lg:min-h-11` pada tombol itu.
- **Kontras tombol kepala Kurikulum (usul S24, baru).** Lighthouse mencatat satu audit `color-contrast` TAMBAHAN di Kurikulum (3 -> 4): tombol "Tugas Akhir" (putih di atas `bg-indigo-500` = 4,46:1, di bawah 4,5). Warnanya lama; dulu tombol itu di luar layar (terpotong `<main>`) sehingga tidak teruji, kini tampak. Tombol Pre-Test (3,67), Post-Test (2,14), dan Nilai (2,53) di kepala yang sama sudah gagal SEBELUM PR ini. Bawaan: **tidak** (mengubah warna desain; di luar lingkup). Cara membalik: naikkan ke `bg-indigo-600` dan seterusnya pada keempat tombol.
- **Putaran pertama perbandingan piksel modal** menghasilkan 6 selisih yang bukan dari kode (transisi hover latar; D.4); pembanding modal sebaiknya memindahkan penunjuk dari pembuka sebelum memotret. Heuristik "tombol utama" pada alat inventaris modal memilih tombol bermaksud "+ Tambah ..." di dalam isian pada 4 modal (Kursus, soal Post/Pre-Test) bila bilah menempel berada di atasnya di layar; dikoreksi pada putaran D.5 dan diperiksa langsung oleh e2e A7.
- **Heuristik `nBtn`/`rows` kepala halaman** pada alat audit hanya memuat tombol dalam 160 px di bawah judul, sehingga tidak dipakai sebagai angka bukti; yang dipakai "tombol melewati layar" dan e2e A2. Kepala Edit Kursus pada audit memasukkan tautan tab (yang kini sengaja bergulir).
- **`unverified` (tidak dapat dibuktikan di sandbox):** Safari iOS dan HP fisik; seret SortableJS di iOS dan Chrome Android nyata (di sini SortableJS 1.15.0 asli dari npm lewat `page.route`; byte CDN jsdelivr asli tidak dibandingkan); papan ketik virtual yang menutup Simpan; `100dvh` dinamis dengan bilah alamat (di Chromium tanpa kepala `100vh` = `100dvh`); VoiceOver/TalkBack; jaringan lambat; MySQL 8 untuk bagian browser (browser memakai MariaDB; Blade/CSS tidak bergantung basis data, dan suite PHP lulus di keduanya, C.7).
- **Rilis:** `public/build` harus dibangun ulang sesudah menggabung `main` (PR #74 sudah masuk dan menyentuh `public/build` dan `resources/css/app.css`): gabungkan `main`, kosongkan `storage/framework/views`, `npm run build`, jangan menggabung berkas build dengan tangan. Seluruh bukti di bagian D diukur pada build SEBELUM penggabungan itu; ulangi `e2e.cjs` dan perbandingan piksel desktop sesudah penggabungan.
