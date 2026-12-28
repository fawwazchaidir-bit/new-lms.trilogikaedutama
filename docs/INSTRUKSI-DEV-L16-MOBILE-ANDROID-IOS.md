# Instruksi Developer L-16 — LMS nyaman di HP (Android dan iOS)

Tanggal: 25 Des 2026 · Basis: `main` @ `826df75` · Pemberi tugas: pemilik (Fawwaz)
Ukuran: ±34 jam, 4 PR wajib + 1 opsional. **Tanpa migrasi, tanpa perubahan aturan nilai, akses, harga, atau pembayaran.** Satu-satunya aturan yang berubah: jenis dan ukuran berkas tugas harian (U1, bagian 4.3).

## 1. Ringkasan

Pemilik melaporkan LMS belum optimal di HP. Audit 40 halaman di layar 360×640 (Chromium, sentuh) menemukan masalahnya **tidak merata**:

- **Sudah baik, jadikan acuan:** halaman program, checkout, pembayaran (Paket E, Desain D). Satu kolom, tombol besar menempel di bawah, target sentuh ≥ 44 px.
- **Lemah:** ruang kelas (`layouts/classroom`), tes, viewer PDF, dan panel admin. Semuanya memakai kerangka desktop yang dikecilkan.
- **Boros data:** beranda, daftar, masuk, dan tentang mengunduh gambar desktop berukuran 0,6–2,8 MB.

Prinsip: **ubah tata letak di bawah `lg` (1024 px), pertahankan desktop dan seluruh fungsi.** Bukan membuat versi HP terpisah.

### Bukti terukur

| # | Temuan | Ukuran | Lokasi |
|---|---|---|---|
| T1 | Kelas memakai halaman terkunci (`h-full overflow-hidden`) dengan area gulir di dalam kartu. Header, baris "Menu Materi", dan padding ganda menghabiskan layar | Saat tes: ruang baca soal **315 px** dari 640. HP miring: area materi **606×204** dari 640×360, video terlihat 58% | `layouts/classroom.blade.php:2,20,23,69`; `livewire/classroom/show.blade.php:509,550-571` |
| T2 | Bulatan pilihan jawaban gepeng, karena tidak ada `flex-shrink-0` | terlihat di `bukti-l16/tes-menu-dashboard-360.jpg` | `post-test-player.blade.php:194,259`; `pre-test-player.blade.php:124` |
| T3 | Pilihan jawaban menjorok 32 px (`ml-8`), sehingga lebarnya hanya 228 px; 12 soal menjadi gulungan 8.031 px | terukur | `post-test-player.blade.php:183,252`; `pre-test-player.blade.php:118` |
| T4 | Setelah menekan "Mulai", posisi gulir tidak kembali ke soal 1; soal 1 tertutup bar waktu | terlihat | kedua pemutar tes |
| T5 | Timer kuis `fixed top-4 right-4` menutupi menu akun | terlihat | `quiz-player.blade.php:76` |
| T6 | PDF: viewer 544 px di dalam area gulir 484 px (gulir bertingkat), sehingga bar Sebelumnya/Berikutnya/zoom jatuh di **y=649 pada layar setinggi 640** (tidak terlihat) | terukur | `show.blade.php:611` (`h-[85vh]`) |
| T7 | PDF: geser untuk ganti halaman tidak ada; "Hand Tool" hanya merespons mouse; cubit memperbesar seluruh halaman, bukan dokumen | diuji | `show.blade.php:620`; `resources/js/pdf-viewer.js` |
| T8 | Materi teks: tabel dan tautan panjang membuat seluruh area materi bergeser ke samping | 734 > 326 px | `show.blade.php:721` |
| T9 | Gambar yang tidak pernah tampil di HP tetap diunduh | daftar 1,8 MB, masuk 0,57 MB | `auth/register.blade.php:119`, `auth/login.blade.php:121` |
| T10 | Gambar hero terlalu besar | beranda 2,8 MB, tentang 2,3 MB + 0,6 MB + 0,4 MB | `welcome.blade.php:59`, `about.blade.php:92,267,272` |
| T11 | `h-screen` (100vh): di Safari iOS dan Chrome Android, bagian bawah tertutup bilah browser | pembacaan kode | `layouts/{app,user,admin}.blade.php:73,73,131` |
| T12 | Isian berhuruf < 16 px membuat iPhone memperbesar halaman sendiri saat disentuh | 36 isian di Edit Kursus, 10 di Post-Test, 1–6 di halaman admin lain; 2 di katalog; 1 di tugas, pembayaran, validasi sertifikat | lihat audit |
| T13 | Admin: tombol Pratinjau/Ubah/Hapus pelajaran hanya muncul saat *hover*, jadi **tidak terlihat di layar sentuh** | kode | `livewire/admin/course-curriculum.blade.php:297,308,318` (juga `:809` dan `help-center/article-manager.blade.php:272`) |
| T14 | Admin: isi terpotong dan **tidak bisa digulir**: tombol "Nilai" di Kurikulum, tab dan tombol "+ Tambah" di Edit Kursus, kolom GRADE di Nilai Peserta | terukur | `course-curriculum.blade.php:22-35`, `course-edit.blade.php`, `course-grade-viewer.blade.php:84` |
| T15 | Admin: 52 kontrol di Post-Test dan 27 di Pre-Test lebih kecil dari 24 px | terukur | `post-test-manager`, `pre-test-manager` |
| T16 | Menu materi tidak menggulir ke pelajaran yang sedang dibuka; ikon tutup kecil; 11 tombol ikon tanpa nama aksesibel di validasi sertifikat, 6 di beranda | terukur | `show.blade.php:25-74`, dll. |
| T17 | `favicon.ico` berukuran 0 byte, tidak ada ikon layar utama maupun `theme-color` | kode | `public/`, semua layout |

Tangkapan layar: `docs/paket-e/bukti-l16/`. Harness yang bisa diulang: `docs/paket-e/harness-l16/README.md`.

### Purwarupa sudah diuji

Kerangka baru untuk kelas dicoba dengan menimpa CSS di bawah 1024 px (`bukti-l16/purwarupa-kiri-sekarang-kanan-baru.jpg`):

| Ukuran | Sekarang | Purwarupa |
|---|---|---|
| Ruang baca soal (360×640) | 315 px | **471 px** (+50%) |
| Lebar pilihan jawaban | 228 px | **302 px** |
| Panjang gulir 12 soal | 8.031 px | **6.577 px** |
| Lebar video | 294 px | 336 px (target akhir 360, selebar layar) |
| Desktop 1440: posisi dan ukuran video | 1022×575, y=121 | **identik** |

Purwarupa hanya membuktikan arah. Jangan disalin; pakai kelas Tailwind di Blade.

## 2. Aturan main

1. **Desktop (≥ 1024 px) tidak berubah.** Bandingkan tangkapan layar 1440 px sebelum dan sesudah untuk tiap halaman yang disentuh.
2. **Tidak ada fitur yang hilang.** Bagian 8 adalah daftar yang harus dicentang di tiap PR. Kontrol yang disembunyikan di HP wajib punya pengganti yang setara.
3. **Jangan mengubah logika:** penilaian, timer server, simpan otomatis, gate, webhook, checkout, pelacakan. Pengecualian: aturan unggah tugas harian di 4.3.
4. Jangan mengubah tes lama. Teks `Mark Complete` dan `Watch to Complete` dijaga tes, jadi jangan diterjemahkan di sini. Bila tes lama terpaksa berubah, jelaskan alasannya di PR.
5. **Jangan memindahkan atau merender ulang iframe video** saat layar diputar; video akan mulai dari awal. Cukup CSS.
6. Jangan memakai `user-scalable=no` atau `maximum-scale=1`. Pengguna harus tetap bisa memperbesar halaman.
7. Kosongkan `storage/framework/views/*.php`, lalu `npm run build` dan commit `public/build`. PR #68 (L-14) dan L-15 juga menyentuh `public/build`: gabungkan `main` terbaru lalu **build ulang**, jangan menyelesaikan konflik berkas build dengan tangan.
8. Jangan deploy. Rilis dilakukan pemilik mengikuti `docs/SOP-RILIS-CPANEL.md`.
9. Satu PR per bagian, judul diawali `L-16a:` sampai `L-16e:`. Gabung dengan "Create a merge commit".

## 3. L-16a — Kerangka kelas dan tes (±12 jam) · kerjakan pertama

Dampak terbesar: setiap peserta memakai halaman ini setiap kali belajar.

### 3.1 Kerangka: halaman bergulir biasa di HP
- Di bawah `lg`, kunci tinggi dilepas dan **dokumen yang bergulir**, bukan kotak di dalam kartu. Dari `lg` ke atas, kerangka sekarang dipertahankan. Pola: `lg:h-full lg:overflow-hidden` menggantikan `h-full overflow-hidden` di `html`, `body`, pembungkus, `main`, dan rantai pembungkus di `show.blade.php`.
- Semua leluhur elemen `sticky` di HP harus tanpa `overflow: hidden/auto`. Kalau tidak, `sticky` mati.
- Kartu isi: di HP tanpa bingkai, tanpa sudut membulat, tanpa padding ganda. Isi memakai padding 16 px; video selebar layar.
- Header HP: satu baris ± 52 px, `sticky top-0`: kembali · judul pelajaran (dipotong rapi) · tombol **Materi** · akun. Baris "Menu Materi" yang terpisah dilebur ke sini. Nama lengkap pengguna disembunyikan di HP, inisial tetap.
- Setiap `fixed`/`sticky` di bawah memakai `pb-[env(safe-area-inset-bottom)]`, dan layout kelas memakai `viewport-fit=cover`. Beri padding kiri-kanan `env(safe-area-inset-left/right)` untuk iPhone berponi saat miring.

### 3.2 Menu materi (panel samping)
- Tetap panel geser dari kiri. Saat dibuka: gulir otomatis ke pelajaran aktif, kunci gulir latar, fokus masuk ke panel. Tutup lewat latar, tombol X (44 px, ber-`aria-label`), dan tombol Escape.
- Seluruh isi tetap ada: progres, masa akses dan Perpanjang, Pre-Test, modul, Post-Test, Tugas Akhir, tombol sertifikat, Syarat Kelulusan.

### 3.3 Bar navigasi pelajaran
- Di HP, tombol Sebelumnya · Mark Complete · Berikutnya menempel di bawah layar (`sticky bottom-0`), tinggi ≥ 48 px. Atur ulang **elemen yang sama** dengan CSS; jangan membuat salinan kedua, supaya `lessonVideo` dan `MarkCompleteButtonTest` tidak terpecah.
- Bar tidak tampil di halaman tes, karena tes punya barnya sendiri. Bar tidak boleh menutupi isi terakhir.

### 3.4 Layar miring
- `@media (orientation: landscape) and (max-height: 500px)`: header tidak `sticky`. Video dibatasi tinggi layar (`max-height: 100dvh`, rasio 16:9 terjaga, di tengah). Target: video terlihat utuh setelah digulir ke video.
- Tombol layar penuh YouTube tetap berfungsi (`allowfullscreen` tidak diubah).

### 3.5 Pre-Test, Post-Test, Kuis
- `flex-shrink-0` pada bulatan pilihan dan nomor soal (T2). Ini berlaku juga di desktop; bug yang sama.
- `ml-0 lg:ml-8` pada daftar pilihan (T3). Tinggi pilihan ≥ 48 px, teks 16 px, dan status terpilih langsung tampak saat disentuh (`wire:loading` atau kelas aktif), bukan menunggu server.
- Bar waktu: satu baris ± 40 px, menempel tepat di bawah header, memuat **sisa waktu dan jumlah terjawab**. Timer kuis pindah ke bar yang sama (T5). Hitung mundur dan sinkronisasi server **tidak diubah**.
- Bar kirim: menempel di dasar layar tanpa celah di bawahnya.
- Setelah "Mulai", gulir ke soal 1 (T4). Saat halaman dimuat ulang di tengah tes, jangan memaksa gulir.
- Saat menekan kirim dengan soal kosong, konfirmasi menyebut jumlahnya ("3 soal belum dijawab"). Pengiriman tetap diizinkan seperti sekarang.
- Perbandingan hasil `grid-cols-3` (`post-test-player.blade.php:110`): satu kolom atau angka diperkecil di < 400 px.
- Layar awal kuis menampilkan "0 pertanyaan" di judul (`quiz-player.blade.php:95`) dan jumlah yang benar di bawahnya (`:127`). Pakai sumber yang sama dengan baris 127.

**Selesai bila:** ruang baca soal ≥ 440 px di 360×640; hanya ada satu area gulir vertikal; tes 30 menit bisa dikerjakan satu tangan sampai terkirim; layar terkunci 1 menit lalu dibuka: sisa waktu benar dan jawaban utuh.

## 4. L-16b — PDF, materi teks, tugas (±10 jam)

### 4.1 Viewer PDF (`resources/js/pdf-viewer.js`, `show.blade.php:611-705`)
- Di HP: `h-[85vh]` dilepas. Tinggi mengikuti halaman dokumen, halaman web yang bergulir, dan bar kontrol `sticky` di bawah sehingga **selalu terlihat**. Desktop tetap 85vh.
- **Geser kiri/kanan** pada zoom 100% mengganti halaman (ambang ± 60 px dan dominan mendatar). Di atas 100%, geser menggerakkan dokumen, bukan mengganti halaman.
- **Cubit** memperbesar dokumen, dibulatkan ke `ZOOM_STEPS` dan dirender ulang tajam. Ketuk dua kali: 100% ↔ 200%. Pakai Pointer Events dan `touch-action` yang tepat; gulir vertikal halaman tidak boleh terkunci.
- "Hand Tool" disembunyikan pada `pointer: coarse` karena geser jari sudah menggantikannya; di desktop tetap ada.
- Setelah pindah halaman, tampilan kembali ke atas dokumen. `scrollTop` kontainer saja tidak cukup lagi, karena yang bergulir kini halaman.
- Isi A4 pada lebar 360 px memang kecil. Sediakan tombol **"Layar penuh"** (lapisan `fixed inset-0`, bukan Fullscreen API karena iPhone tidak mendukungnya untuk elemen selain video), dengan petunjuk singkat "putar HP agar lebih besar". Tombol kembali Android menutup lapisan ini, bukan keluar dari kelas.
- **Jangan dilepas:** `wire:ignore`, batas `MAX_PIXELS` (HP lama kehabisan memori), pembatalan render, objek PDF.js di closure (bukan state Alpine), larangan klik kanan.

### 4.2 Materi teks
- Tabel dibungkus wadah `overflow-x-auto` lewat CSS atau JS **saat tampil**; jangan mengubah isi di database maupun aturan `RichText`. Tautan panjang: `overflow-wrap: anywhere`. `pre`, gambar, dan iframe: `max-width: 100%`.
- HP: `prose` 16–17 px, desktop tetap `prose-lg`.

### 4.3 Tugas
- Area unggah ≥ 48 px, nama dan ukuran berkas tampil sebelum dikirim, dan **bilah kemajuan** unggah memakai event Livewire `livewire-upload-progress`. Koneksi HP lambat; tanpa ini peserta mengira macet.
- Batas ukuran diperiksa di browser sebelum unggah, dengan pesan jelas. Validasi server tetap.
- **Tugas harian menerima foto (U1, disetujui pemilik 25 Des 2026).** Sekarang hanya dokumen dan ZIP/RAR, 5 MB (`app/Livewire/Classroom/Show.php:367`). Samakan dengan Tugas Akhir:
  - Validasi server: tambah `jpg,jpeg,png` dan `max:10240`. Batas 10 MB berlaku untuk semua jenis berkas agar aturannya satu. PPT/PPTX **tidak** ikut ditambahkan.
  - `accept` di **dua** tempat (`show.blade.php:861` dan `:899`) dan teks bantunya (`:867`, `:905`): "PDF, Word, Excel, ZIP, RAR, atau foto JPG/PNG (maksimal 10 MB)". Jangan memakai atribut `capture`, supaya peserta bisa memilih kamera **atau** galeri.
  - Tampilkan pratinjau kecil foto sebelum dikirim. Pesan galat berbahasa Indonesia untuk jenis dan ukuran yang ditolak.
  - Tetap satu berkas per pengumpulan. Tulis di teks bantu: "Lebih dari satu halaman? Gabungkan menjadi PDF atau ZIP."
  - Penyimpanan tetap di disk privat `local`, folder `lesson_submissions`, dan jalur unduh serta pemeriksaan izinnya tidak diubah. SVG, GIF, dan HTML tetap ditolak.
  - Foto iPhone berformat HEIC: uji di iPhone nyata bahwa Safari mengirim JPG. Bila yang terkirim HEIC, tampilkan pesan jelas; jangan membuka HEIC tanpa persetujuan pemilik.
  - Pemilik memastikan `upload_max_filesize` ≥ 12M dan `post_max_size` ≥ 16M di cPanel (MultiPHP INI Editor) sebelum rilis.
  - Tes: JPG dan PNG diterima dan tersimpan di disk privat; 10 MB lolos, di atasnya ditolak; SVG dan berkas PHP berganti nama `.jpg` ditolak; PDF tetap diterima; tugas yang sudah dinilai tetap tidak bisa diganti; instruktur bisa mengunduh fotonya.

### 4.4 Tambahan dari audit #73 (disetujui pemilik 26 Des 2026)
- **Cadangan `vh` untuk aturan layar miring L-16a.** Di `resources/css/app.css` (blok `@media (orientation: landscape) and (max-height: 500px)`, aturan `body .kelas-video`, sekitar baris 418-420), tambahkan baris `vh` **tepat sebelum** dua baris `dvh`:
  ```css
  width: min(100%, calc(100vh * 16 / 9));
  width: min(100%, calc(100dvh * 16 / 9));
  max-height: 100vh;
  max-height: 100dvh;
  ```
  Tanpa ini, di iOS < 15.4 dan Chrome < 108 video kembali lebih tinggi dari layar saat HP dimiringkan. Tambahkan test struktur: setiap `dvh` di `resources/css/app.css` didahului cadangan `vh` atau berada di dalam `@supports (height: 100dvh)`.
- Tombol Sebelumnya/Berikutnya viewer PDF diberi `aria-label` (S31 dari L-16c).

**Selesai bila:** bar kontrol PDF terlihat tanpa menggulir; PDF 30 halaman bisa dibaca tanpa tombol; tidak ada materi teks yang membuat halaman bergeser ke samping di 320 px.

## 5. L-16c — Kerangka umum, gambar, formulir (±5 jam)

1. **Tinggi layar (T11):** `h-screen` di `layouts/{app,user,admin}` menjadi `h-screen h-[100dvh]` (`dvh` harus menang bila didukung; periksa urutan CSS hasil build). Preloader ikut `100dvh`, dan **tidak menahan halaman**: hilang pada `DOMContentLoaded` atau maksimal 1,5 detik, bukan menunggu semua gambar (`load`).
2. **Gambar yang tak tampil (T9):** `<picture>` dengan `media="(min-width:1024px)"` dan cadangan GIF 1×1, pola yang sama dengan L-14.
3. **Gambar besar (T10):** versi WebP 640/960/1440 px dengan `srcset` dan `sizes`, plus `width`/`height`. Gambar di bawah lipatan memakai `loading="lazy"`; gambar hero **tidak**. Berkas asli jangan dihapus dulu. Target: beranda dan tentang < 900 KB, daftar dan masuk < 350 KB (sekarang 3.426, 3.905, 1.972, 775 KB; tanpa font dan pihak ketiga).
4. **Isian (T12):** semua `input`, `select`, `textarea` ≥ 16 px di bawah `lg`, lewat satu aturan di `@layer base`. Desktop tetap.
5. **Papan ketik yang tepat:** `type="tel" inputmode="tel" autocomplete="tel"` pada telepon di Profil dan Daftar; lengkapi `autocomplete` nama, email, dan kata sandi baru.
6. **Dashboard peserta:** kartu "Lanjutkan belajar" muncul di layar pertama HP. Sekarang tertutup sapaan, empat kotak angka, dan dua tombol. Atur dengan `order` di HP; isi tidak dihapus.
7. `components/user/navbar.blade.php:18`: "About" menuju `#`; arahkan ke `route('about')`.
8. **Aksesibilitas (T16):** `aria-label` untuk semua tombol dan tautan ikon; target sentuh ≥ 44 px untuk aksi utama dan ≥ 24 px untuk yang lain.
9. **Identitas (T17):** `favicon.ico` yang sah, `apple-touch-icon` 180 px, dan `theme-color` di semua layout, lewat satu partial.
10. **Validasi sertifikat** (`certificate/validate.blade.php:107`): pakai PDF.js bundel Vite, bukan versi 3.11 dari CDN, dan render memakai `devicePixelRatio` agar tajam. Halaman ini dibuka verifikator lewat QR, jadi hampir selalu di HP.

## 6. L-16d — Panel admin dan instruktur (±7 jam)

Sasaran: pekerjaan mendesak bisa dilakukan dari HP. Penyusunan kursus dan bank soal tetap paling nyaman di desktop, tetapi tidak boleh ada yang **tidak bisa** diakses.

1. **T13:** tombol yang hanya muncul saat *hover* selalu tampak pada `@media (hover: none)`; desktop tetap *hover*. Berlaku untuk kelima lokasi.
2. **T14:** kepala halaman menjadi `flex-col lg:flex-row` dengan tombol `flex-wrap`. Tab Edit Kursus bisa digulir ke samping. Tabel Nilai dibungkus `overflow-x-auto`.
3. **Kartu pengganti tabel di HP** untuk pekerjaan harian: Transaksi, Pengguna, Pendaftaran Manual, Tugas Masuk. Tampilkan 3–4 data inti dan tombol aksi. **Satu loop data dengan CSS**, atau dua tampilan tanpa kueri tambahan. Hati-hati `wire:key` dan `id` ganda. Tabel lain cukup bergulir ke samping dengan kolom pertama menempel dan bayangan tepi sebagai petunjuk.
4. **T15:** kontrol Post-Test dan Pre-Test ≥ 24 px, aksi utama ≥ 44 px.
5. Menyeret urutan pelajaran (SortableJS) bentrok dengan menggulir di layar sentuh. Pakai `handle` khusus dengan `delay: 150, delayOnTouchOnly: true`.
6. Modal di HP: selebar layar, tinggi maksimal `100dvh`, dengan tombol Simpan yang menempel di bawah sehingga tidak tertutup papan ketik.

## 7. L-16e — Opsional: pasang di layar utama (±2 jam, hanya bila U2 disetujui)

`manifest.webmanifest` (nama, ikon 192/512/maskable, `display: standalone`, `start_url: /dashboard`) dan petunjuk pasang satu kali yang bisa ditutup. **Tanpa service worker dan tanpa mode luring:** halaman tes, pembayaran, dan CSRF tidak boleh tersaji dari cache. Uji login, Midtrans, dan unduhan sertifikat dalam mode terpasang, karena perilakunya berbeda di iPhone.

## 8. Daftar fitur yang wajib tetap berfungsi

Centang di setiap PR, di 390 px **dan** 1440 px:

- [ ] Video YouTube: putar, layar penuh, tombol selesai terkunci sampai syarat tonton terpenuhi, pesan galat
- [ ] Video unggahan (`<video controls>`)
- [ ] PDF: pindah halaman, zoom, tajam di layar 3x, Hand Tool di desktop
- [ ] Materi teks, gambar, blok kode
- [ ] Tugas harian dan Tugas Akhir: unduh soal, unggah, kirim ulang, status, umpan balik
- [ ] Pre-Test, Post-Test, Kuis: mulai, acak soal, timer, simpan otomatis, jawaban tertunda saat luring, kirim, hasil, percobaan ulang, tinjau jawaban, Bank Soal per UK
- [ ] Kunci urutan materi, pelajaran bonus, Mode Preview admin
- [ ] Syarat Kelulusan, modal selesai, sertifikat dan validasi QR
- [ ] Masa akses, Perpanjang Akses, Hubungi Admin
- [ ] Notifikasi, Profil, Pusat Bantuan, Dashboard
- [ ] Beli tamu, kode promo, Midtrans Snap, menunggu VA, bukti bayar, banner cookie, pelacakan (jumlah event tidak berubah)
- [ ] Admin dan instruktur: semua menu sesuai peran, semua aksi di tabel

## 9. Pengujian

1. **Otomatis:** seluruh suite lulus di MySQL 8 dan CI hijau. Tambah tes view untuk struktur yang dijaga: `flex-shrink-0` pada pilihan, tidak ada `h-[85vh]` tanpa awalan `lg:`, tidak ada `opacity-0 group-hover` tanpa penangkal layar sentuh, `<picture>` di masuk dan daftar.
2. **Harness L-16** sebelum dan sesudah, di 320×568, 360×640, 390×844, 640×360, dan 1440×900. Syarat lulus:
   - `scrollWidth` dokumen ≤ lebar layar dan `clip` = 0 di semua halaman (selain hiasan);
   - `inp<16` = 0 di bawah `lg`;
   - tidak ada galat JS baru. `Sortable is not defined` di sandbox hanya karena CDN diblokir.
3. **Perangkat nyata (wajib, tidak tergantikan emulator):** satu iPhone (Safari, iOS 16.4 ke atas) dan satu Android kelas menengah (Chrome). Jalankan alur: masuk → video → PDF 30 halaman → materi teks → tugas dengan unggahan → tes berbatas waktu dengan layar dikunci di tengah → sertifikat; lalu satu pembelian sampai layar pembayaran. Lampirkan video layar ≤ 3 menit per perangkat. Bila developer tidak punya perangkatnya, tulis di PR dan pemilik yang menguji sebelum rilis.
4. Lampirkan tangkapan layar sebelum dan sesudah di 390 px dan 1440 px.

## 10. Urutan, estimasi, rilis

| PR | Isi | Est. | Migrasi | Bergantung pada |
|---|---|---|---|---|
| L-16a | Kerangka kelas, menu, navigasi, tes | 12 jam | tidak | #68 masuk lebih dulu bila memungkinkan (bentrok hanya di `public/build`) |
| L-16b | PDF, teks, tugas | 10 jam | tidak | L-16a |
| L-16c | Kerangka umum, gambar, formulir | 5 jam | tidak | — (boleh paralel) |
| L-16d | Admin | 7 jam | tidak | L-16c (tinggi layar) |
| L-16e | Pasang di layar utama | 2 jam | tidak | U2 |

Rilis boleh per PR. Rilis di luar jam ramai, karena peserta yang sedang mengerjakan tes memuat aset lama. Aset lama di `public/build/assets` **jangan dihapus** pada rilis yang sama. Pembatalan: pasang kembali paket sebelumnya; tidak ada data yang berubah.

## 11. Keputusan pemilik

Developer memakai nilai bawaan bila belum dijawab, sehingga pekerjaan tidak tertahan.

| # | Pertanyaan | Bawaan |
|---|---|---|
| U1 | Tugas harian boleh berupa foto (JPG/PNG, 10 MB) seperti Tugas Akhir? | **DISETUJUI pemilik, 25 Des 2026.** Rincian di 4.3 |
| U2 | Tambah "Pasang di layar utama" (L-16e)? | Tidak dikerjakan dulu |
| U3 | Tabel admin mana yang jadi kartu? | Transaksi, Pengguna, Pendaftaran Manual, Tugas Masuk |
| U4 | Seragamkan teks kelas ke bahasa Indonesia ("Next Lesson", "lessons completed", "Log Out")? | Tidak di paket ini; perlu mengubah tes lama, jadi PR tersendiri |

## 12. Batas audit ini

- Diukur di Chromium dengan emulasi sentuh pada data contoh. **Safari iOS dan HP fisik belum diuji**; T11 dan T12 berasal dari kode dan perilaku iOS yang dikenal.
- Font, YouTube, dan Midtrans diblokir di sandbox. Bobot halaman di atas belum termasuk itu, dan popup Snap di HP belum diperiksa.
- Beberapa nilai berasal dari satu ukuran layar (360×640). Isi kursus produksi bisa lebih panjang.
- Belum ada data porsi peserta HP dan titik mereka berhenti. Bila GA4 sudah aktif, pemilik bisa menambahkannya untuk menilai hasil sesudah rilis.
