# Instruksi Developer L-14 — Video pratinjau tayang langsung di halaman program (flyer tetap)

Tanggal: 25 Des 2026 · Basis: `main` @ `826df75` · Pemberi tugas: pemilik (Fawwaz) · Tata letak: **versi B** (disetujui pemilik)
Ukuran: sedang, hanya tampilan. **Tanpa migrasi, tanpa perubahan logika akses atau data.**

## 1. Latar

Pemilik ingin calon peserta **langsung melihat video pratinjau** di halaman program, tanpa harus menemukan tombol kecil "Pratinjau Kelas".
- **Sekarang:** video hanya dibuka lewat tombol di bawah flyer, di dalam modal.
  - `resources/views/components/program/buy-card.blade.php:105`: `<x-program.preview :compact="true">` di blok `data-flyer-block`.
  - Tanpa flyer: poster + tombol di atas harga (baris 23).
  - Sumber video: `ProgramPage::preview()` (`app/Support/ProgramPage.php`, `resolvePreview()`): video perkenalan admin (`intro_video_url`) lebih dulu, lalu pelajaran **video YouTube** pertama yang bertanda Pratinjau. Yang sampai ke halaman hanya ID video.
- **Video berformat landscape (16:9)**, sehingga terlalu kecil bila dimasukkan ke kartu harga yang sempit. Karena itu video dipindah ke **kolom kiri hero**, dan **flyer tetap di kartu harga**.

**Mockup yang disetujui** (dirender auditor di atas halaman produksi *Professional Trainer*; sampul video hanya contoh):
- `docs/paket-e/mockup-l14/desktop-1440-sebelum.jpg`: tampilan sekarang
- `docs/paket-e/mockup-l14/desktop-1440.jpg`: desktop sesudah
- `docs/paket-e/mockup-l14/hp-390-layar1.jpg`: HP, layar pertama (tidak berubah)
- `docs/paket-e/mockup-l14/hp-390-setelah-scroll.jpg`: HP, setelah tombol Beli: video, lalu flyer

## 2. Yang dibuat (berlaku hanya bila `ProgramPage::preview()` tidak null)

### 2.1 Desktop (`lg` ke atas)
- **Pemutar 16:9 di kolom kiri hero** (`resources/views/courses/show.blade.php`, blok hero merah):
  - letaknya di bawah subjudul (paragraf pembuka) dan **di atas** baris "Jejaring … alumni" (`$alumni`, sekitar baris 112);
  - lebar mengikuti kolom, maksimal ±680 px, sudut membulat (±18 px), bayangan lembut;
  - jarak atas ±28 px dan jarak bawah ±22 px ke baris alumni.
- **Kartu harga (kanan):**
  - **flyer tetap tampil di atas harga** (perilaku E20, termasuk batas tinggi `--flyer-reserve`);
  - **tombol "Pratinjau Kelas" di bawah flyer dihapus** (`buy-card.blade.php:105`);
  - tanpa flyer: kartu langsung mulai dari harga, dan poster/tombol pratinjau di kartu (baris 23) **tidak dirender**, karena video sudah tampil di hero.
- Perilaku sticky kartu harga tetap ada.
- **Syarat:** pada layar 1440×900, harga dan tombol "Beli Kelas Sekarang" tetap terlihat tanpa scroll (lihat mockup). Lampirkan pengukuran di PR.

### 2.2 Ponsel
- **Layar pertama 390×844 tidak berubah:** label, judul, harga, dan tombol Beli tetap terlihat (syarat E20).
- **Urutan setelah blok tombol Beli:** pemutar 16:9 selebar kartu → flyer (bila ada) → kartu promo.
- Bar beli yang menempel di bawah layar (`buy-bar`) tidak berubah.
- **Satu pemutar saja per halaman.** Bila developer merender dua salinan untuk desktop dan ponsel (misalnya `hidden lg:block` dan `lg:hidden`), yang tersembunyi tidak boleh memuat gambar atau iframe apa pun. Lebih baik satu elemen yang dipindah dengan urutan grid/flex. Pilih salah satu dan sebutkan di PR.

### 2.3 Pemutar bergaya *facade* (diputar setelah diklik, keputusan U1)
- **Awalnya** hanya gambar sampul plus tombol play besar dan label "Putar pratinjau kelas".
  - Sampul memakai yang sudah ada: config `preview_poster` (unggahan admin, disarankan 16:9) atau thumbnail YouTube `hqdefault`.
  - Tampilkan judul video (`$preview['title']`) bila muat; di ponsel boleh hanya label.
- **Saat diklik** (atau ditekan Enter/Spasi), iframe `https://www.youtube-nocookie.com/embed/{id}?autoplay=1&rel=0&playsinline=1` dimuat **di tempat**, menggantikan sampul pada kotak 16:9 yang sama. **Tanpa modal.**
- **Tidak ada permintaan ke YouTube sebelum diklik.** Hanya gambar sampul yang dimuat, dan **tanpa `loading="lazy"`** di desktop, karena pemutar ada di layar pertama.
- `aria-label="Putar pratinjau kelas"`, fokus terlihat, dan target klik minimal 44 px.
- Komponen `x-program.preview` (modal) boleh dihapus bila tidak dipakai lagi, atau dipertahankan untuk kursus tanpa hero. Sebutkan di PR.

### 2.4 Pengukuran (keputusan U4)
Saat pemutar diklik, **hanya bila persetujuan cookie sudah diberikan**:
- kirim event GA4 `video_start` (parameter `video_title`, `course_id`) lewat `gtag` yang sudah ada;
- kirim event Meta Pixel kustom `PreviewPlay` (`content_ids` = id kursus).

Tanpa data pribadi, dan tanpa CAPI.

## 3. Bila tidak ada video pratinjau

**Tampilan tidak berubah sama sekali** (perilaku E20 sekarang): flyer di kartu harga, dan tidak ada pemutar di hero.

## 4. Batasan

- Hanya view/komponen program (`courses/show.blade.php`, `components/program/*`) dan JS kecil di `resources/js` (misalnya `program.js` atau `tracking.js`).
- Build ulang `public/build`: kosongkan `storage/framework/views/*.php` dulu, lalu `npm run build`.
- Tidak mengubah `ProgramPage::preview()` (sumber dan urutan video tetap), checkout, harga, logika akses, data, maupun kode uang D3.
- **Hanya ID video yang sampai ke halaman.** Tidak ada tautan atau isi pelajaran lain yang bocor (aturan yang sudah ada).
- **Jangan mengubah test lama**, kecuali test E6/E20 yang memang mengunci "tombol pratinjau ada di bawah flyer" atau "poster pratinjau di kartu". Sebutkan satu per satu di PR beserta alasannya.

## 5. Test dan bukti

1. Kursus **dengan** video pratinjau dan flyer:
   - hero memuat pemutar (sampul + tombol, dengan atribut misalnya `data-preview-hero`);
   - tidak ada `<iframe>` sebelum diklik;
   - kartu harga memuat flyer, **tanpa** tombol "Pratinjau Kelas".
2. Kursus **dengan** video, **tanpa** flyer: hero memuat pemutar, dan kartu mulai dari harga.
3. Kursus **tanpa** video: tidak ada pemutar di hero; flyer dan kartu sama persis dengan sebelum L-14.
4. Video perkenalan admin lebih diutamakan daripada pelajaran bertanda Pratinjau (aturan lama tetap).
5. HTML halaman hanya memuat ID video, tidak memuat URL atau isi pelajaran lain.
6. **Tangkapan layar 1440×900 dan 390×844**, sebelum dan sesudah, untuk *Professional Trainer* dan satu kursus tanpa video. Sertakan juga satu tangkapan HP setelah scroll (urutan tombol Beli → video → flyer). Tampilan harus sesuai mockup §1.
7. Uji klik di Chromium: setelah klik, iframe `youtube-nocookie` muncul di kotak yang sama, tanpa modal.
8. Lighthouse ponsel untuk halaman program: LCP dan CLS tidak lebih buruk dari sekarang (lampirkan angka sebelum dan sesudah).
9. Seluruh suite lulus di MySQL 8, dan GitHub CI hijau.

## 6. Selesai bila

- [ ] Desktop: video di hero kiri, flyer di atas harga tanpa tombol pratinjau, dan harga + tombol Beli terlihat di 1440×900.
- [ ] HP: layar pertama tidak berubah; setelah tombol Beli tampil video, lalu flyer.
- [ ] Pemutar facade: tanpa request YouTube sebelum diklik, dan diputar di tempat.
- [ ] Kursus tanpa video tidak berubah.
- [ ] Event `video_start` / `PreviewPlay` hanya dengan persetujuan cookie.
- [ ] Satu PR, judul diawali `L-14:`.

## 7. Keputusan pemilik (25 Des 2026)

| ID | Keputusan |
|---|---|
| U1 | Video diputar **setelah diklik**, tidak otomatis |
| U2 | Di HP, video tampil **setelah tombol Beli** (layar pertama tidak berubah) |
| U3 | **Flyer dipertahankan di atas harga** (versi B); hanya tombol "Pratinjau Kelas" di bawah flyer yang dihapus |
| U4 | Ada event pengukuran putar video, **hanya bila persetujuan cookie ada** |

**Catatan konten (untuk admin, bukan developer):** saat ini baru *Professional Trainer* yang punya video pratinjau. Kursus lain baru menampilkan pemutar setelah admin menandai satu pelajaran video YouTube sebagai Pratinjau, atau mengisi "Video perkenalan". Sampul 16:9 yang menarik (foto trainer + judul besar) bisa diunggah di pengaturan halaman program.
