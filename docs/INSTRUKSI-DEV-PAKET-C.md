# Instruksi Developer — Paket C: Media E-Learning (Video YouTube Unlisted + PDF Tajam)

- **Latar belakang (permintaan pemilik):**
  1. Lesson video harus bisa menampilkan video **YouTube berstatus Unlisted** yang di-embed.
  2. Materi **PDF** harus tampil di layar dengan **ukuran file terkompres tetapi tidak buram**.
- **Estimasi total:** ±3 hari kerja (C1–C7), tanpa migrasi database, tanpa perubahan `.env`.
- **Cara membaca dokumen ini dari sesi lain:**

  ```bash
  git fetch origin claude/lucid-pasteur-wjmdav
  git show origin/claude/lucid-pasteur-wjmdav:docs/INSTRUKSI-DEV-PAKET-C.md
  git show origin/claude/lucid-pasteur-wjmdav:docs/SOP-KOMPRES-PDF-MATERI.md
  ```

## Temuan pemeriksaan kode (dasar dari semua item di bawah)

| # | Temuan | Lokasi (branch `main`) |
|---|---|---|
| 1 | **Buram bukan terutama karena kompresi, melainkan karena viewer.** Viewer merender halaman ke `<canvas>` dengan `scale: 0.6`, tanpa `devicePixelRatio`, dan ukuran CSS canvas sama dengan jumlah pikselnya. Di layar HP/laptop beresolusi 2× (hampir semua perangkat siswa), bitmap kecil itu diperbesar browser → buram. Zoom-in hanya menambah 0,25 per klik, tetap tanpa DPR. | `resources/views/livewire/classroom/show.blade.php:688` (`scale: 0.6`), `:796-797` (`canvas.width/height = viewport…`), `:830` (`zoomIn`) |
| 2 | Library PDF.js **3.11.174 dimuat dari CDN cdnjs** (versi lama, ketergantungan pihak ketiga, tidak ada fallback jika CDN diblokir/lambat). Seluruh PDF diunduh dulu via `fetch → ArrayBuffer` (tidak progresif). Error ditampilkan dengan `alert()`. Listener `keydown` ditambahkan setiap `init`. | `:675`, `:678`, `:735`, `:779` |
| 3 | Endpoint PDF mengirim `Access-Control-Allow-Origin: *` tanpa perlu (viewer same-origin), dan **tidak memeriksa tipe lesson maupun awalan folder** berkas. | `app/Http/Controllers/LessonDocumentController.php:35-50` |
| 4 | **Path berkas bisa dimanipulasi:** `saveLesson()` memakai `$this->lessonContent` (properti Livewire publik, bisa diubah dari browser) sebagai `content` saat edit lesson tipe berkas **tanpa upload baru**; validasi berkas dilewati pada kondisi itu. | `app/Livewire/Admin/CourseCurriculum.php:383-406` |
| 5 | **URL video bocor lewat API:** `GET /api/courses/{id}` mengirim semua kolom lesson, termasuk `content` (URL YouTube). Untuk video Unlisted ini fatal: "Unlisted" hanya berarti *siapa pun yang punya link bisa menonton*. | `app/Http/Controllers/Api/CourseApiController.php:33` |
| 6 | Video: URL yang bukan YouTube langsung dimasukkan ke `<iframe src>` (validasi hanya `required|url`); regex ID tidak di-anchor; blok IFrame API gagal bila `window.YT` sudah ada tetapi `YT.Player` belum siap. | `show.blade.php:562-569`, `:1122-1150`; `CourseCurriculum.php:380` |
| 7 | Konten lesson tipe `text` dirender `{!! … !!}` tanpa sanitasi (audit H2). Tidak ada paket sanitizer terpasang. | `show.blade.php:855` |
| 8 | Tidak ada header `Referrer-Policy` di aplikasi (bagus untuk embed YouTube), tetapi **hosting/CDN bisa menambahkannya** → lihat QA C6. | `app/Http/Middleware`, `bootstrap/app.php`, `public/.htaccess` |

**Bukti temuan #1** (percobaan di Chromium headless, layar 2×, PDF contoh yang sama persis, belum dikompres): logika lama menghasilkan teks buram; logika DPR-aware menghasilkan teks tajam. Snippet pengujiannya ada di Lampiran A. Artinya: **memperbaiki viewer (C4) adalah kunci "tidak buram"; kompresi (C3) hanya aman bila mengikuti aturan SOP.**

## Ringkasan pekerjaan (urut dari yang tercepat)

| # | Pekerjaan | Est. | Menyentuh | Terkait permintaan pemilik |
|---|---|---|---|---|
| C1 | Hentikan kebocoran `content` lesson di API | 30 mnt | `CourseApiController` | ★ prasyarat keamanan video Unlisted |
| C2 | Kunci endpoint PDF + jangan percaya path dari browser | 1 jam | `LessonDocumentController`, `CourseCurriculum` | ★ PDF |
| C3 | Validasi SOP kompres PDF pada 3 berkas nyata + petunjuk di form upload | 1,5 jam | `docs/SOP-KOMPRES-PDF-MATERI.md`, view form lesson | ★ PDF terkompres |
| C4 | Viewer PDF tajam: fit-width, DPR-aware, tahan klik zoom cepat | 2,5 jam | `show.blade.php` (blok `pdfViewer`) | ★ PDF tidak buram |
| C5 | Bundel PDF.js via Vite (hapus CDN, naik versi aman) | 3,5 jam | `package.json`, `vite.config.js`, `resources/js`, `public/build` | ★ PDF |
| C6 | Sanitasi HTML lesson `text` + artikel Help Center (H2) | 3,5 jam | `composer.json`, 2 view, 2 komponen Livewire | keamanan konten |
| C7 | Video YouTube Unlisted: validasi, embed aman, IFrame API, pesan error | 4,5 jam | `App\Support\YouTube`, `CourseCurriculum`, `show.blade.php` | ★ YouTube Unlisted |

**Catatan urutan.** Tabel diurutkan berdasarkan estimasi waktu. C7 paling akhir hanya karena paling besar; ia **hanya bergantung pada C1**. Bila pemilik ingin video lebih dulu: kerjakan C1 lalu C7. C5 bergantung pada C4 (C4 dulu agar perbaikan "tidak buram" bisa rilis lebih cepat walau C5 mundur).

## Aturan main

1. Mulai dari `main` **setelah PR #2 ter-merge dan Tindak Lanjut B (T1–T5) selesai**. Buat branch baru `claude/paket-c-media`. Jangan `force-push`, jangan commit langsung ke `main`, jangan `rebase` branch yang sudah di-push (gunakan merge).
2. Satu item = satu commit (C4 dan C5 boleh dua commit sendiri-sendiri). Pesan commit berawalan `Paket C<n>:`. Jalankan `php artisan test` sebelum dan sesudah tiap item; semua harus hijau.
3. **Tidak ada migrasi** dan **tidak ada perubahan `.env`** di paket ini. Bila Anda merasa perlu salah satunya, berhenti dan tanyakan ke pemilik.
4. Perubahan JS/CSS wajib `npm run build` dan **commit `public/build/`** (server tanpa SSH/Node). Perubahan `composer.json` (C6) wajib commit `composer.lock`, dan `vendor/` (di-`.gitignore`) diunggah ke server dengan cara yang sama seperti paket-paket sebelumnya.
5. Jangan menempel `.env`, kunci Midtrans, atau kredensial ke chat/tiket/commit. Jangan memakai PDF/video asli siswa atau materi berbayar di repo; gunakan berkas contoh.
6. Anda tidak dapat men-deploy sendiri. Deploy mengikuti bagian "Urutan deploy" di bawah, setelah persetujuan pemilik.

---

## C1 — Hentikan kebocoran `content` lesson di API (30 menit)

**Masalah.** `Course::with(['category', 'modules.lessons'])` mengembalikan seluruh kolom lesson, termasuk `content`: URL YouTube Unlisted, path berkas, HTML materi. Situs utama yang menampilkan/meng-cache respons ini otomatis membuka seluruh video berbayar ke publik. (Audit M5 butir 1; di sini diprioritaskan karena video Unlisted tidak punya perlindungan lain.)

**Langkah.**

1. Di `app/Http/Controllers/Api/CourseApiController.php::show()` (`:33`) ganti dengan kolom eksplisit. Kolom kunci relasi (`course_id`, `module_id`) **harus ikut** agar relasi terhubung:

   ```php
   $course = Course::with([
       'category',
       'modules:id,course_id,title,order',
       'modules.lessons:id,module_id,title,slug,type,duration,is_preview,order',
   ])->where('status', 'published')->find($id);
   ```

   Cocokkan nama kolom dengan migrasi `course_modules` dan `lessons` (jangan menebak); sesuaikan bila berbeda.
2. Periksa metode `index()` di file yang sama dan semua tempat lain yang menserialisasi lesson ke JSON:

   ```bash
   grep -rnE "modules\.lessons|->lessons|lessons\(\)" app routes resources/views | grep -viE "count|exists|sum"
   ```

   Catat hasilnya di laporan; perbaiki jika ada response/JSON lain yang membawa `content`.
3. **Tes** `tests/Feature/ApiCourseContentTest.php` (ikuti pola header API key dari `ApiKeyMiddlewareTest`): buat course `published` dengan satu lesson `content = 'https://www.youtube.com/watch?v=AAAAAAAAAAA'`; panggil `GET /api/courses/{id}`; pastikan respons 200, memuat `title` lesson, dan `assertJsonMissingPath('data.modules.0.lessons.0.content')`. Tambahkan juga `assertDontSee('AAAAAAAAAAA', false)` pada body respons.

**Selesai bila:** tes hijau dan hasil `grep` di langkah 2 sudah dibahas di laporan.

---

## C2 — Kunci endpoint PDF dan jangan percaya path dari browser (1 jam)

**C2a. `LessonDocumentController::show()`** (`:35-50`):

1. Tolak lesson yang bukan dokumen dan path di luar folder dokumen **sebelum** menyentuh storage:

   ```php
   abort_unless($lesson->type === 'document', 404);

   $path = (string) $lesson->content;
   abort_unless(
       Str::startsWith($path, 'lesson_documents/') && !Str::contains($path, ['..', '\\']),
       404
   );
   ```

   **Cek data lama dulu** (read-only, di phpMyAdmin produksi): `SELECT id, content FROM lessons WHERE type='document' AND content NOT LIKE 'lesson_documents/%';` Harus 0 baris. Jika ada, catat di laporan dan **jangan** menegakkan awalan sebelum pemilik memutuskan.
2. Hapus ketiga header `Access-Control-Allow-*` (di dua tempat). Viewer memanggil dari origin yang sama; header itu tidak diperlukan.
3. Ganti dengan header yang benar, dan paksa cache **private**. `response()->file()` membuat `BinaryFileResponse`, yang menurut pengetahuan penyusun memanggil `setPublic()` di konstruktornya sehingga `private` yang hanya ditaruh di array header bisa tertimpa (belum diverifikasi di lingkungan penyusun; **buktikan lewat tes header**, jangan percaya klaim ini mentah-mentah):

   ```php
   $response = response()->file($fullPath, [
       'Content-Type' => 'application/pdf',
       'Content-Disposition' => 'inline; filename="materi.pdf"',
       'X-Content-Type-Options' => 'nosniff',
   ]);
   $response->setPrivate();
   $response->setMaxAge(3600);
   return $response;
   ```

   Gabungkan dua blok `local` dan `public` yang kini duplikat menjadi satu perulangan `foreach (['local', 'public'] as $disk)`.
4. Pemeriksaan akses (enrollment `grantsAccess()` dari PR #2) **jangan diubah**; pastikan tetap ada setelah merge.

**C2b. `CourseCurriculum::saveLesson()`** (`:370`, penetapan `$content` di `:406`): untuk tipe berkas, `content` tidak boleh berasal dari properti publik.

1. Untuk `document`, `task`, dan `video` dengan sumber `upload`: bila tidak ada `$this->lessonFile`, pakai `content` lama dari database, bukan `$this->lessonContent`:

   ```php
   $isFileType = in_array($this->lessonType, ['document', 'task'], true)
       || ($this->lessonType === 'video' && $this->lessonVideoSource === 'upload');

   $content = $this->lessonContent;
   if ($isFileType && !$this->lessonFile) {
       $content = $this->lessonId ? Lesson::findOrFail($this->lessonId)->content : null;
   }
   ```
2. Jika tipe atau sumber lesson **berubah** saat edit (mis. `text` → `document`) maka berkas baru wajib: perluas kondisi `!$this->lessonId || $this->lessonFile` di blok validasi (kondisi di `:383`, `:388`, `:392`) menjadi `|| $oldLesson->type !== $this->lessonType`.
3. Terapkan pola yang sama pada `LessonTaskDownloadController` (awalan `lesson_tasks/`, tolak `..`), karena alur penyimpanannya identik.

**Tes.**

- `LessonDocumentTest`: (a) siswa terdaftar → 200, header `Content-Type: application/pdf`, **tanpa** `Access-Control-Allow-Origin`, `Cache-Control` mengandung `private` dan tidak mengandung `public`, `X-Content-Type-Options: nosniff`; (b) bukan siswa → 403; (c) lesson tipe `video`/`text` yang diakses lewat route ini → 404; (d) `content` berisi `../.env` atau `task_submissions/x.pdf` → 404.
- Tes Livewire `CourseCurriculum`: edit lesson `document` tanpa upload sambil memanipulasi `lessonContent` ke path lain → `content` di database **tidak berubah**.

**Selesai bila:** semua tes hijau dan `curl -I` ke endpoint (dari sesi login) memperlihatkan `Cache-Control` berisi `private`.

---

## C3 — Validasi SOP kompres PDF + petunjuk di form upload (1,5 jam)

SOP lengkap sudah ditulis di **`docs/SOP-KOMPRES-PDF-MATERI.md`** untuk dibagikan ke instruktur. Prinsipnya: teks tetap **vektor** dengan font tertanam, hanya gambar/foto yang diturunkan ke ±150 dpi, jangan pernah menjadikan seluruh halaman gambar. **Perintah di SOP belum diuji oleh penyusun** (Ghostscript tidak terpasang di lingkungan penyusun), jadi tugas Anda:

1. Minta pemilik 3 PDF materi nyata (atau buat sendiri): (a) hasil PowerPoint/Canva penuh gambar, (b) dokumen Word banyak teks + tabel, (c) hasil scan. Jangan masukkan ke repo.
2. Di laptop Anda, jalankan perintah SOP bagian 3 pada ketiganya. Untuk **setiap** berkas catat: ukuran sebelum/sesudah, keluaran `pdffonts` (semua font `emb yes`), `pdfimages -list` (kolom `x-ppi` ≈150 untuk gambar badan), dan apakah `pdftotext` masih menghasilkan teks (kecuali scan).
3. Buka hasilnya di viewer baru (setelah C4) pada layar 2× dengan zoom 100% dan 200%; bandingkan dengan aslinya. Terima hasil bila teks tidak terlihat lebih lembut. Isi tabel "Hasil uji" di akhir SOP dan koreksi perintah yang ternyata keliru.
4. Form upload dokumen (view `resources/views/livewire/admin/course-curriculum.blade.php`, blok tipe `document`): tambahkan teks bantu *"Maksimal 10 MB. Kompres dulu sesuai SOP agar teks tetap tajam: [tautan SOP]."* dan pesan validasi berbahasa Indonesia untuk batas ukuran, agar instruktur tidak melihat pesan bawaan Livewire.
5. **Jangan** membangun kompresi otomatis di server. Cukup cek sekali apakah hosting punya Ghostscript, lewat cron sekali-jalan: `which gs; gs --version > ~/gs-check.txt 2>&1`; laporkan hasilnya. Kompresi otomatis ditunda sampai ada keputusan pemilik.
6. Batas upload 10 MB **tidak dinaikkan**. PDF lebih besar sebaiknya dipecah per bab (juga memperbaiki pelacakan progres siswa).

**Selesai bila:** tabel "Hasil uji" SOP terisi dari 3 berkas nyata, teks bantu terpasang, dan hasil cek `gs` ada di laporan.

---

## C4 — Viewer PDF tajam (2,5 jam)

**Tujuan:** tulisan 7 pt pada PDF contoh tetap terbaca tajam di layar 1×, 2×, dan 3×, termasuk saat zoom, rotasi layar, dan klik zoom cepat. **Pada commit ini library tetap PDF.js 3.11.174 (CDN)** agar perbaikan ini bisa rilis sendiri; penggantian library ada di C5.

**Perubahan di `show.blade.php` (blok `pdfViewer`, `:675-845`):**

1. **Ganti `scale: 0.6` (`:688`) dengan `zoom: 1`**, yang berarti *pas lebar kontainer*. Tombol zoom bergerak di anak tangga `[0.75, 1, 1.25, 1.5, 2, 3]` dan menampilkan persen (`100%`), bukan angka `scale` mentah.
2. **Render sadar DPR.** Ukuran bitmap = ukuran CSS × `devicePixelRatio`; ukuran CSS diatur terpisah lewat `style`. Teruji pada `pdfjs-dist` 6.5.438 (Chromium headless, layar 2×); `render({ canvasContext, viewport })` identik di 3.11.174:

   ```js
   // dua variabel ini di closure (BUKAN state reaktif Alpine), sama seperti pdfDocument
   let renderTask = null, renderSeq = 0;

   async renderPage(num) {
       const seq = ++renderSeq;
       renderTask?.cancel();                               // klik zoom cepat: batalkan render lama
       const page = await pdfDocument.getPage(num);
       if (seq !== renderSeq) return;

       const canvas = this.$refs.canvas;                   // beri x-ref="canvas" pada <canvas id="pdf-canvas">
       const avail  = this.$refs.container.clientWidth - 32;
       const base   = page.getViewport({ scale: 1 });
       const cssScale = (avail / base.width) * this.zoom;
       const cssW = base.width * cssScale, cssH = base.height * cssScale;

       let out = Math.min(window.devicePixelRatio || 1, 3);
       const MAX_PIXELS = 16_000_000;                      // batas aman canvas di HP (Safari iOS ketat)
       if (cssW * cssH * out * out > MAX_PIXELS) out = Math.sqrt(MAX_PIXELS / (cssW * cssH));

       const viewport = page.getViewport({ scale: cssScale * out });
       canvas.width  = Math.floor(viewport.width);
       canvas.height = Math.floor(viewport.height);
       canvas.style.width  = Math.floor(cssW) + 'px';
       canvas.style.height = Math.floor(cssH) + 'px';

       renderTask = page.render({ canvasContext: canvas.getContext('2d'), viewport });
       try { await renderTask.promise; }
       catch (e) { if (e?.name !== 'RenderingCancelledException') throw e; }
   }
   ```

   Yang **sudah diuji** pada percobaan penyusun adalah perhitungan DPR + ukuran CSS; pola `cancel()`/`renderSeq` adalah pola standar PDF.js yang **belum** dijalankan penyusun. Uji sendiri dengan mengklik zoom 10× cepat: tidak boleh muncul error *"Cannot use the same canvas during multiple render() operations"*.
3. **Render ulang saat ukuran berubah:** `ResizeObserver` pada `$refs.container`, debounce ±150 ms, hanya bila lebar (dibulatkan) benar-benar berubah (cegah loop akibat scrollbar). Rotasi HP harus menghasilkan halaman tajam tanpa reload.
4. **Rapikan yang rusak di sekitarnya:** ganti `alert('Error loading PDF…')` (`:779`) dengan pesan inline di dalam kontainer viewer (Indonesia: "Dokumen tidak dapat dimuat. Muat ulang halaman atau hubungi admin."); daftarkan listener `keydown` (`:735`) **sekali** dan lepaskan saat komponen dihancurkan (`destroy()`). Pertahankan `@contextmenu.prevent` dan blok Ctrl+S/P apa adanya — itu penghalang kenyamanan, **bukan** proteksi (siswa tetap bisa mengambil berkas dari tab Network). Jangan menjanjikan proteksi itu ke siapa pun.
5. **Muat via `url`, bukan `fetch → ArrayBuffer`:** `pdfjsLib.getDocument({ url, isEvalSupported: false })` agar PDF.js memakai Range request dan halaman pertama tampil sebelum seluruh berkas selesai diunduh. `BinaryFileResponse` mendukung Range. Pertahankan `pdfDocument` di variabel closure (itu yang dulu mencegah error *private member #d*). Jika Range bermasalah di hosting (mis. proxy memotong header), pakai `disableRange: true, disableStream: true` dan catat di laporan.
6. Pinch-zoom browser pada HP akan membuat bitmap diperbesar (buram lagi). Itu batasan yang diterima; sediakan tombol zoom dan jangan menambah handler gestur kustom pada paket ini.

**Tes (manual + bukti).** JS ini tidak tercakup tes PHP; sertakan di PR:

- Tangkapan layar **sebelum/sesudah** dari PDF contoh (SOP bagian 5) pada DPR 1, 2, dan 3 memakai harness Lampiran A. Untuk DPR 3, bandingkan juga hasil `pdftoppm -r 216`.
- Matriks QA (isi di laporan): laptop 1×, laptop/Retina 2×, Android 3×, iPhone (Safari); zoom 75–300%; rotasi; PDF 50+ halaman tidak membuat tab crash saat berpindah halaman cepat.

**Selesai bila:** tulisan 7 pt di PDF contoh terbaca jelas pada DPR 2 dan 3 pada zoom 100%, matriks QA terisi, dan tidak ada error konsol pada klik zoom cepat.

---

## C5 — Bundel PDF.js via Vite, hapus CDN (3,5 jam)

**Masalah.** Dua baris `<script>` ke `cdnjs.cloudflare.com` (`:675`, `:678`) membuat viewer bergantung pada pihak ketiga dan memakai versi 3.11.174. PDF.js versi sebelum **4.2.67** rentan **CVE-2024-4367** (eksekusi JavaScript dari PDF berbahaya; karena instruktur bisa mengunggah PDF, ini relevan).

**Langkah.**

1. Pasang **versi pasti** (tanpa `^`): `npm install --save-exact pdfjs-dist@<versi>`. Versi minimal **4.2.67**. Saat dokumen ini ditulis, `latest` di npm adalah **6.5.438** dan `package.json`-nya menyatakan `engines.node >= 22.13`; jika build Anda memakai Node lebih lama, pilih rilis stabil terbaru yang kompatibel. Catat versi final di laporan; `package-lock.json` ikut di-commit.
2. **Build legacy atau modern?** Paket menyediakan `pdfjs-dist/legacy/build/…` untuk browser lama. Siswa kita banyak memakai HP Android/iOS lama, maka **pakai build `legacy`** kecuali QA membuktikan tidak diperlukan. Percobaan penyusun hanya memakai build modern di Chromium terbaru, jadi **uji build legacy** di setidaknya satu perangkat lama.
3. Pindahkan logika `pdfViewer()` ke `resources/js/pdf-viewer.js`; muat hanya pada halaman lesson dokumen (`@vite('resources/js/pdf-viewer.js')` di dalam `@push('scripts')`, tambahkan sebagai `input` baru di `vite.config.js`). Worker: `import workerUrl from 'pdfjs-dist/legacy/build/pdf.worker.min.mjs?url'; pdfjsLib.GlobalWorkerOptions.workerSrc = workerUrl;`.
4. **Jebakan balapan Alpine.** Modul ES berjalan setelah Alpine/Livewire siap; `x-data="pdfViewer()"` akan gagal dengan *"pdfViewer is not defined"* pada koneksi lambat. Daftarkan sebagai `Alpine.data('pdfViewer', …)` pada **dua jalur**: `document.addEventListener('alpine:init', daftar)` **dan** langsung `daftar()` bila `window.Alpine` sudah ada. Uji dengan throttling "Slow 3G" di DevTools.
5. Opsi aman: `isEvalSupported: false`. Jika QA menunjukkan huruf non-tertanam tampil berbeda, salin folder `standard_fonts` dan `cmaps` dari paket ke `public/pdfjs/` dan set `standardFontDataUrl`, `cMapUrl`, `cMapPacked: true`. Jangan menambah ini bila tidak diperlukan.
6. Hapus dua tag CDN dan fungsi inline lama. Jalankan `npm run build`, **commit `public/build/`**, dan catat ukuran (gzip) chunk PDF.js serta worker di laporan. Chunk ini tidak boleh ikut termuat di halaman selain lesson dokumen.

**Selesai bila:** tab Network pada lesson dokumen tidak memuat satu pun permintaan ke `cdnjs`; viewer berfungsi pada cold cache + "Slow 3G"; semua cek QA C4 diulang pada build baru dan lulus; halaman non-dokumen tidak memuat chunk PDF.js.

---

## C6 — Sanitasi HTML lesson `text` dan artikel Help Center (3,5 jam)

**Masalah.** `{!! $activeLesson->content !!}` (`show.blade.php:855`) dan `{!! $article->content !!}` (`help-center/index.blade.php:77`) menampilkan HTML apa adanya. Instruktur (atau akun instruktur yang diretas) dapat menyisipkan `<img onerror=…>` yang berjalan di sesi siswa dan admin → eskalasi ke admin. Detail risiko: audit H2.

**Langkah.**

1. Pasang sanitizer (`composer require mews/purifier`, atau `symfony/html-sanitizer` jika Anda lebih nyaman) di laptop; commit `composer.lock`; siapkan `vendor/` untuk diunggah. Pastikan folder cache sanitizer berada di `storage/` dan dapat ditulis di cPanel.
2. Sanitasi **saat render** (aman untuk data lama) di dua titik di atas, dan **saat simpan** di `CourseCurriculum::saveLesson()` (tipe `text`, sebelum `$content = $this->lessonContent;` di `:406`) dan `Admin\HelpCenter\ArticleManager`.
3. Daftar putih elemen sesuai keluaran editor Trix (`div, p, br, strong, em, del, a[href|rel|target], h1, h2, h3, blockquote, pre, ul, ol, li, figure, figcaption, img[src|alt|width|class]`) ditambah `table` bila ditemukan pada data lama. **Tolak** `iframe`, `script`, `style`, `svg`, atribut `on*`, URL `javascript:` dan `data:`. Paksa `rel="noopener noreferrer"` pada tautan `target=_blank`. Catatan: `CourseCurriculum.php:337` menyisipkan `<img … class='rounded-xl shadow-md mb-6'>` — pastikan `class` pada `img` tidak ikut terbuang.
4. **Dry-run sebelum aktif:** buat perintah artisan sementara (jangan di-commit, atau commit dengan nama jelas) yang membaca semua `lessons.content` bertipe `text` dan semua artikel, lalu mencetak ID yang isinya **berubah** setelah disanitasi (abaikan perbedaan spasi). Kirim jumlah dan 3–5 contoh ke pemilik sebelum deploy, agar tidak ada materi lama yang rusak diam-diam.

**Tes** `HtmlSanitizationTest`: payload `<script>`, `<img src=x onerror=alert(1)>`, `<a href="javascript:alert(1)">`, `<svg onload=…>`, `<iframe src=…>`, `<style>`, `<a href="data:text/html,…">` → semuanya hilang/ternetralkan di halaman kelas dan Help Center; konten sah (judul, tebal, daftar, gambar artikel, tautan biasa) tetap utuh.

**Selesai bila:** tes hijau, laporan dry-run terkirim, dan tidak ada `{!! … content !!}` tanpa sanitasi pada dua view tersebut.

---

## C7 — Video YouTube Unlisted (4,5 jam)

Perbaikan ini menggabungkan audit H2 butir 3–4 dengan beberapa koreksi hasil pemeriksaan kode (ditandai **[koreksi]**). Prasyarat: **C1 selesai**.

### C7.0 Fakta Unlisted yang harus dipahami semua pihak

- *Unlisted* = tidak muncul di pencarian/halaman channel, tetapi **siapa pun yang punya link dapat menonton**. Itu **bukan DRM** dan bukan proteksi konten berbayar.
- Siswa terdaftar dapat melihat ID video lewat `src` iframe (view-source/DevTools) lalu membagikannya. Aplikasi tidak bisa mencegah ini. C1 hanya menutup kebocoran **massal** (API); kebocoran per-siswa tetap mungkin.
- Syarat di sisi YouTube per video: Visibilitas **Unlisted** (bukan *Private* — Private tidak bisa diputar di embed), dan **Allow embedding / Izinkan penyematan** aktif. Video dengan batasan usia tidak dapat diputar di embed. Jika channel dimonetisasi, **iklan dapat muncul di embed**; cek pengaturan video kursus.
- Sepengetahuan penyusun, YouTube standar tidak menyediakan pembatasan domain untuk embed. Jika pemilik kelak butuh proteksi sungguhan untuk kursus unggulan, opsinya layanan video berbayar dengan pembatasan domain/URL bertanda tangan. Itu **keputusan bisnis di luar Paket C** (lihat "Keputusan pemilik").

### C7.1 Satu helper, satu sumber kebenaran

Buat `app/Support/YouTube.php` (kelas `final`, metode statis) dan **pakai di tiga tempat**: aturan validasi, render, tes. Jangan menyalin regex ke banyak tempat.

- `YouTube::id(?string $url): ?string`: `parse_url`; skema `http`/`https`; **tolak** bila ada `user`/`pass` pada URL (trik `https://youtube.com@evil.com/…`); host (huruf kecil) harus **persis** salah satu dari `youtube.com`, `www.youtube.com`, `m.youtube.com`, `youtube-nocookie.com`, `www.youtube-nocookie.com`, `youtu.be`. ID dari: `youtu.be/{id}`; `/watch?v={id}`; `/embed/{id}`, `/shorts/{id}`, `/live/{id}`, `/v/{id}`. ID wajib cocok `^[A-Za-z0-9_-]{11}$`. Selain itu `null` (termasuk `/playlist?list=…`, channel, host menyerupai seperti `youtube.com.evil.com`).
- `YouTube::canonicalUrl(string $id): string` → `https://www.youtube.com/watch?v={id}`.
- `YouTube::embedUrl(string $id, string $origin): string` → `https://www.youtube-nocookie.com/embed/{id}?enablejsapi=1&rel=0&playsinline=1&origin={urlencode($origin)}`.

### C7.2 Validasi dan penyimpanan (`CourseCurriculum.php:380`)

- Ganti `'required|url'` dengan aturan yang memanggil `YouTube::id()`; pesan: *"Gunakan tautan video YouTube (watch, youtu.be, atau embed)."* Buat sebagai `App\Rules\YoutubeUrl`.
- Saat simpan, **normalisasi ke `YouTube::canonicalUrl($id)`**. Tanpa kolom baru dan tanpa migrasi: kolom `content` tetap menyimpan URL, sehingga logika edit (`:184`, deteksi `startsWith 'http'`) tetap berlaku. Parameter pelacak (`?si=`, `&list=`) otomatis terbuang.
- Teks bantu di form (Indonesia, dengan nama menu bisa berbeda per versi YouTube Studio): *"Di YouTube Studio: Konten → pilih video → Visibilitas: Tidak publik (Unlisted). Di Detail → Tampilkan lainnya → centang 'Izinkan penyematan'. Jangan gunakan Pribadi (Private)."*
- **Data lama:** sebelum deploy jalankan (read-only) `SELECT id, content FROM lessons WHERE type='video' AND content LIKE 'http%' AND content NOT REGEXP 'youtu';`. Laporkan jumlah dan contoh ke pemilik. Lesson non-YouTube lama **tidak** diubah otomatis; render akan menampilkan placeholder (C7.3).

### C7.3 Render (`show.blade.php:558-574`)

Ganti blok video dengan satu variabel `$videoId` (variabel yang sama dipakai blok `x-data` pada `:1123`):

```blade
@php($videoId = \App\Support\YouTube::id($activeLesson->content))
@if($videoId)
    <iframe id="youtube-player" title="{{ $activeLesson->title }}"
        src="{{ \App\Support\YouTube::embedUrl($videoId, request()->getSchemeAndHttpHost()) }}"
        class="w-full h-full" frameborder="0"
        allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen"
        referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
@elseif(!\Illuminate\Support\Str::startsWith($activeLesson->content, 'http'))
    {{-- video unggahan: tetap seperti sekarang --}}
@else
    <div class="flex items-center justify-center h-full text-white text-sm">
        Video belum dapat ditampilkan. Silakan hubungi instruktur.
    </div>
@endif
```

- **[koreksi] `origin`:** audit memakai `config('app.url')`. Bila `APP_URL` di cPanel berbeda dari host yang dibuka siswa (`www` vs tanpa `www`, `http` vs `https`), `origin` tidak cocok dan pesan IFrame API tidak sampai. Pakai `request()->getSchemeAndHttpHost()`.
- **[koreksi] `sandbox`:** audit menyarankan `sandbox="allow-scripts allow-same-origin allow-presentation"`. Itu boleh dipakai, tetapi **wajib diuji**: video harus bisa diputar, fullscreen berfungsi, dan tautan "Tonton di YouTube" jangan mati (jika mati, tambahkan `allow-popups allow-popups-to-escape-sandbox`). Jika ragu, jangan pakai `sandbox`: host sudah dibatasi oleh `YouTube::id()`. `modestbranding` tidak dipakai (parameter itu sudah tidak berfungsi); `autoplay` dihapus dari `allow` karena tidak dipakai.
- **Video unggahan (MP4)** tidak berubah di paket ini; penanganannya (audit M5 butir 2, rekomendasi tetap memakai YouTube untuk video besar) menunggu keputusan pemilik.

### C7.4 IFrame API yang benar (`show.blade.php:1122-1150`)

**Bug saat ini:** bila `window.YT` sudah ada tetapi `YT.Player` belum siap, `new YT.Player(...)` melempar error, dan `window.onYouTubeIframeAPIReady` hanya diset pada cabang pertama. Perbaiki dengan satu helper pemuat berbasis Promise (muat skrip sekali; antrekan pemanggil sampai `YT.Player` ada), lalu komponen Alpine kecil `lessonVideo({ videoId })` yang:

1. Membuat `new YT.Player('youtube-player', { events: { onStateChange, onError } })`.
2. `onStateChange`: `ENDED` → `canComplete = true` (**perilaku "Mark Complete" tidak diubah**; keputusan M1 masih di pemilik).
3. `onError`: tampilkan pesan Indonesia di atas player: kode `100` = "Video tidak ditemukan atau berstatus Pribadi"; `101`/`150` = "Pemilik video menonaktifkan penyematan"; `153` = "Pemutar tidak dapat memverifikasi sumber halaman (referrer)"; lainnya = "Video sedang bermasalah. Hubungi admin." Catat kode ke `console.warn`.
4. Menghancurkan player saat komponen dilepas.

Boleh ditulis inline di `@push('scripts')` (mengikuti pola `pdfViewer()` lama) atau sebagai modul Vite; pilih yang tidak menambah risiko build.

### C7.5 Opsional (kerjakan hanya bila waktu sisa)

- **Pratinjau thumbnail** di form admin setelah URL valid: `https://i.ytimg.com/vi/{id}/hqdefault.jpg` (dimuat browser, tanpa panggilan server). Berguna sebagai petunjuk visual bagi instruktur.
- **Cek keterbacaan sisi server** lewat endpoint oEmbed YouTube saat simpan, hanya sebagai **peringatan** (jangan memblokir): `Http::timeout(3)`, cache 10 menit, gagal jaringan = diam (fail-open, karena hosting bisa memblokir outbound). **Perilaku oEmbed untuk video Public/Unlisted-embed-on/Unlisted-embed-off/Private belum diverifikasi penyusun.** Jika dibangun, buktikan dulu dengan 4 video uji dari pemilik dan tulis hasilnya di laporan; jika hasilnya tidak konsisten, jangan dirilis.

### C7.6 Tes

- `YouTubeTest` (unit): valid → ID benar: `watch?v=`, `youtu.be/`, `/embed/`, `/shorts/`, `/live/`, `m.youtube.com`, `youtube-nocookie.com`, dengan `&list=`/`?si=`/`&t=10s`. Tidak valid → `null`: host lain, `https://evil.com/?u=youtube.com/watch?v=AAAAAAAAAAA`, `https://youtube.com.evil.com/watch?v=AAAAAAAAAAA`, `https://youtube.com@evil.com/watch?v=AAAAAAAAAAA`, ID 10/12 karakter, hanya playlist, `javascript:…`, string kosong/null.
- Tes Livewire `CourseCurriculum`: URL valid tersimpan dalam bentuk kanonik; URL non-YouTube ditolak dengan pesan validasi; manipulasi `lessonVideoSource`/`lessonContent` tidak menembus aturan.
- Tes halaman kelas: siswa terdaftar melihat `youtube-nocookie.com/embed/{id}` dan **tidak** melihat URL mentah; lesson dengan `content` non-YouTube lama → tidak ada `<iframe`, ada teks placeholder; siswa tanpa akses tetap ditolak (tes yang ada tidak boleh rusak).

### C7.7 QA manual (wajib, tidak tertangkap tes otomatis)

Siapkan 4 video uji di YouTube (Public, Unlisted + embed ON, Unlisted + embed OFF, Private) dan lampirkan hasil di laporan:

| Video | Hasil yang diharapkan |
|---|---|
| Unlisted + embed ON | Terputar di desktop dan HP; `ENDED` mengaktifkan "Mark Complete" |
| Unlisted + embed OFF | Pesan error Indonesia dari `onError` (kode 101/150) |
| Private / dihapus | Pesan error Indonesia (kode 100) |
| Public | Terputar (sebagai pembanding) |

Cek juga: (1) `curl -I https://domain/` dan tab Network — **tidak** ada `Referrer-Policy: no-referrer` dari hosting/CDN (bila ada, minta pemilik/penyedia hosting mengubahnya, karena embed bisa gagal dengan error 153); (2) APP_URL berbeda dari host yang dibuka tidak merusak pelacakan `ENDED`; (3) tidak ada permintaan ke `www.youtube.com/embed` (hanya `youtube-nocookie.com`) dan tidak ada cookie YouTube sebelum video diputar; (4) respons `GET /api/courses/{id}` tidak memuat URL video (C1).

**Selesai bila:** semua tes hijau, matriks QA terisi dengan 4 video uji, dan tidak ada iframe yang dapat diarahkan ke host selain YouTube dari input instruktur.

---

## Urutan deploy (setelah PR Paket C di-merge dan disetujui pemilik)

1. Pastikan PR #2 (Paket A+B) dan migrasinya sudah sukses di produksi; **Paket C tidak membawa migrasi**.
2. Cek data lama (read-only): query C2a (awalan folder dokumen) dan C7.2 (video non-YouTube). Hasil dikirim ke pemilik; lanjut hanya bila tidak ada kejutan.
3. Unggah kode + `public/build/` (C4/C5/C7) + `vendor/` (C6). Jalankan `php artisan optimize:clear` via cron sekali-jalan (tanpa SSH).
4. Smoke test di produksi dengan akun siswa uji: buka satu lesson dokumen (cek tajam di HP), satu lesson video Unlisted (terputar), halaman Help Center (render normal), `GET /api/courses/{id}` (tanpa `content`).
5. Pantau `storage/logs` 24 jam pertama. **Rollback:** revert merge commit PR Paket C, unggah ulang `public/build/` dari commit sebelumnya, `optimize:clear`. Tidak ada data yang perlu dipulihkan.

## Keputusan pemilik yang masih terbuka

1. **Terima kompromi Unlisted?** Link bisa dibagikan siswa terdaftar (C7.0). Untuk kursus entry/mid ini lazim diterima; untuk kursus unggulan berbayar tinggi pertimbangkan layanan video berbayar dengan pembatasan domain. Ini keputusan terpisah; **tidak** menghambat Paket C.
2. **Video non-YouTube lama** (hasil query C7.2): diganti oleh instruktur ke YouTube, atau dibiarkan menampilkan placeholder?
3. **Materi uji:** 3 PDF nyata (slide, dokumen, scan) dan 4 video uji YouTube untuk QA.
4. **M1 (belum diputuskan):** apakah "Mark Complete" harus menuntut durasi tonton/baca minimum? Paket C **tidak** mengubah perilakunya.

## Di luar Paket C (jangan dikerjakan sekarang)

Disiapkan untuk **Paket D**: CI GitHub Actions + MySQL dan README/runbook cPanel yang nyata; H6 (kode sertifikat acak, throttle halaman validasi, cache PDF sertifikat); M4 (riwayat `order_id` saat promo diubah) dan reservasi kuota promo; normalisasi data `success → paid` dengan backup; N+1 pada player kelas (M6) dan dashboard siswa (M7); pembersihan kode mati.

---

## Laporan balik ke pemilik (template)

```
Paket C — status
C1: [selesai/belum]  commit: ___  hasil grep serialisasi lesson lain: ___  tes ApiCourseContentTest hijau? [ya/tidak]
C2: [selesai/belum]  commit: ___  data lama dokumen di luar 'lesson_documents/': ___ baris
    Cache-Control endpoint PDF: ___  CORS header sudah hilang? [ya/tidak]  tes tamper lessonContent hijau? [ya/tidak]
C3: [selesai/belum]  hasil uji 3 PDF (sebelum → sesudah, KB): ___ → ___, ___ → ___, ___ → ___
    font tertanam semua? [ya/tidak]  x-ppi gambar badan: ___  teks lebih lembut di zoom 200%? [ya/tidak]
    koreksi perintah SOP: ___  `gs` tersedia di hosting? [ya/tidak/tidak diketahui]
C4: [selesai/belum]  commit: ___  screenshot sebelum/sesudah DPR 1/2/3 terlampir? [ya/tidak]
    matriks QA (laptop 1x, 2x, Android, iPhone): ___  error klik zoom cepat: [tidak ada/ada: ___]
C5: [selesai/belum]  commit: ___  versi pdfjs-dist: ___  build: [legacy/modern]  ukuran gzip chunk + worker: ___
    permintaan ke cdnjs: [nol/ada]  uji Slow 3G tanpa 'pdfViewer is not defined'? [ya/tidak]  uji perangkat lama: ___
C6: [selesai/belum]  commit: ___  paket sanitizer + versi: ___  dry-run: ___ lesson/artikel berubah (contoh: ___)
C7: [selesai/belum]  commit: ___  video non-YouTube lama: ___ lesson  opsional (thumbnail/oEmbed) dibuat? [ya/tidak]
    matriks 4 video uji: ___  Referrer-Policy dari hosting/CDN: [tidak ada/ada: ___]
Hasil `php artisan test`: ___ lulus / ___ gagal (sebelum Paket C: ___ lulus / 0 gagal)
Hal yang menyimpang dari instruksi ini dan alasannya: ___
```

---

## Lampiran A — Harness uji ketajaman PDF (Chromium headless, DPR 2)

Dipakai penyusun untuk membuktikan temuan #1; pakai untuk bukti sebelum/sesudah di PR C4. Taruh di folder sementara **di luar repo**, `npm i pdfjs-dist playwright`, sajikan folder dengan server statis (`python3 -m http.server 8765 --bind 127.0.0.1`).

`view.html` (membandingkan logika lama vs baru pada PDF yang sama):

```html
<canvas id="old"></canvas> <canvas id="neu"></canvas>
<script type="module">
import * as pdfjsLib from './node_modules/pdfjs-dist/build/pdf.mjs';
pdfjsLib.GlobalWorkerOptions.workerSrc = './node_modules/pdfjs-dist/build/pdf.worker.mjs';
const page = await (await pdfjsLib.getDocument({ url: './sample.pdf', isEvalSupported: false }).promise).getPage(1);
{ const c = old, v = page.getViewport({ scale: 0.6 });                      // LAMA
  c.width = v.width; c.height = v.height; await page.render({ canvasContext: c.getContext('2d'), viewport: v }).promise; }
{ const c = neu, cssW = 560, dpr = devicePixelRatio || 1, s = cssW / page.getViewport({ scale: 1 }).width; // BARU
  const v = page.getViewport({ scale: s * dpr }); c.width = Math.floor(v.width); c.height = Math.floor(v.height);
  c.style.width = cssW + 'px'; await page.render({ canvasContext: c.getContext('2d'), viewport: v }).promise; }
document.title = 'done';
</script>
```

`shot.cjs`:

```js
const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch();
  const p = await (await b.newContext({ viewport: { width: 1300, height: 900 }, deviceScaleFactor: 2 })).newPage();
  await p.goto('http://127.0.0.1:8765/view.html');
  await p.waitForFunction(() => document.title === 'done');
  await p.screenshot({ path: 'cmp.png' });
  await b.close();
})();
```

Ubah `deviceScaleFactor` ke 1 dan 3 untuk matriks DPR. PDF contoh (teks 7 pt + gambar raster) dapat dibuat dengan skrip ReportLab pada SOP bagian 5.
