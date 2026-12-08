# Instruksi Developer — Tindak Lanjut Paket C (sebelum deploy)

- **Konteks:** `main` (`f3143c7` atau lebih baru) sudah memuat PR 1 sampai 7: Paket A, B, C, integrasi web utama, dan perbaikan submit kuis. Kode dinilai siap, tetapi **belum ada bukti tes untuk gabungan akhir**, dan ada beberapa perbaikan kecil serta satu cabang kerja (`claude/brave-fermi-b9gfdv`) yang belum masuk `main`. Dokumen ini hanya memuat pekerjaan itu. **Ini bukan deploy.**
- **Estimasi total:** ±3,5 jam untuk TC1–TC6; TC7 opsional ±1–2 jam dan boleh menyusul setelah deploy.
- **Cara membaca dokumen ini dari sesi lain:**

  ```bash
  git fetch origin claude/lucid-pasteur-wjmdav
  git show origin/claude/lucid-pasteur-wjmdav:docs/INSTRUKSI-DEV-PAKET-C-LANJUTAN.md
  ```

## Ringkasan pekerjaan (urut dari yang tercepat)

| # | Pekerjaan | Est. | Mengubah kode? | Menahan deploy? |
|---|---|---|---|---|
| TC1 | Tes penuh di `main` + cek build `public/build` | 45 mnt | tidak (laporan) | **ya**: bila merah, berhenti dan lapor |
| TC2 | `.env.example` yang aman | 10 mnt | ya | tidak, tetapi masuk satu PR dengan TC3–TC4 |
| TC3 | Kompresi gzip di `public/.htaccess` | 15 mnt | ya | tidak |
| TC4 | Parameter versi `?v=` pada URL dokumen PDF | 30 mnt | ya | tidak |
| TC5 | Masukkan dokumen audit dari `brave-fermi` ke `main` (dokumen saja) | 30 mnt | tidak (dokumen) | tidak |
| TC6 | Commit performa kelas `b11431a` di atas `main` | 2 jam | ya | **tergantung keputusan pemilik** (lihat TC6) |
| TC7 | PR7-R1: jawaban kuis gagal tersimpan saat koneksi putus (opsional) | 1–2 jam | ya | tidak |

**Pengelompokan PR (semuanya "Create a merge commit", jangan squash):**

1. PR "Tindak lanjut C (siap deploy)": TC2 + TC3 + TC4, satu commit per item. TC1 hanya laporan.
2. PR dokumen: TC5.
3. PR terpisah: TC6.
4. PR terpisah: TC7.

TC6 sengaja terpisah agar bisa masuk atau ditunda tanpa menahan PR nomor 1.

## Aturan main

1. Jangan `force-push`, jangan `rebase` branch yang sudah di-push, jangan commit langsung ke `main`.
2. **Jangan deploy dan jangan menjalankan migrasi di produksi.** Dokumen ini tidak membawa migrasi baru.
3. **Jangan mengubah branch `claude/brave-fermi-b9gfdv`.** Itu milik sesi lain dan hanya menjadi sumber baca. Semua pekerjaan dibuat di branch baru dari `origin/main`.
4. Pesan commit berawalan `Tindak lanjut C (TCn):`. Jalankan `php artisan test` sebelum dan sesudah tiap item; angka dasarnya adalah hasil TC1.
5. Jangan menempel `.env`, kunci Midtrans, atau kredensial ke chat, tiket, atau commit.
6. Perubahan `public/.htaccess` (TC3) berdampak ke **seluruh situs** bila salah. Ikuti catatan keselamatan di TC3.

---

## TC1 — Tes penuh di `main` dan cek build (45 menit)

**Masalah.** PR 4 (Paket C) melaporkan 514 tes lulus pada tumpukan branch-nya; PR 6 (web utama) melaporkan 512 lulus pada tumpukan **tanpa** Paket C; PR 7 menambah perbaikan kuis. Ketiganya digabung baru di `main`, dan **belum ada laporan suite penuh untuk gabungan itu**. `public/build` juga di-commit, jadi hasil build harus cocok dengan sumbernya.

**Langkah.**

1. Sinkronkan dan catat commit yang diuji:

   ```bash
   git fetch origin
   git checkout main && git merge --ff-only origin/main
   git log -1 --format='%h %s'
   ```

2. Pasang dependensi persis sesuai lock (jangan `composer update`, jangan `npm install` yang mengubah lock):

   ```bash
   composer install --no-interaction
   npm ci
   ```

3. Jalankan suite penuh (MySQL `lms_test`, sesuai `phpunit.xml`) dan simpan ringkasannya:

   ```bash
   php artisan test 2>&1 | tail -40
   ```

   Bila ada yang merah: **jangan memperbaikinya diam-diam dalam PR lain.** Catat nama tes dan pesan galat, dan lapor ke pemilik. Tes yang gagal karena interaksi antar-PR (mis. dua fitur yang tidak pernah berjalan bersama) boleh diperbaiki di PR sendiri setelah pemilik tahu.
4. Pastikan bundel yang di-commit sama dengan hasil build dari sumber:

   ```bash
   npm run build
   git status --short public/build
   ls public/build/assets
   ```

   - **Harapan:** `git status` bersih; `assets/` memuat `app-*`, `lesson-video-*`, `pdf-viewer-*`, `pdf.worker.min-*` (semuanya `.js`, tidak ada `.mjs`).
   - Bila berbeda: artinya bundel yang ter-commit tidak sinkron dengan sumber. Commit hasil build ulang di PR TC2–TC4 dan sebutkan di laporan; jangan membiarkan produksi memakai bundel yang tidak sesuai sumbernya.
5. Opsional tetapi disarankan: jalankan ulang harness Playwright di `docs/paket-c/harness-viewer-pdf` dan `docs/paket-c/harness-video-youtube` terhadap build `main` (cara pakai ada di README masing-masing). Laporkan jumlah pemeriksaan yang lulus.
6. Latihan migrasi (T5 dari dokumen tindak lanjut B): bila belum pernah dikerjakan, tulis "belum" di laporan. Pemilik akan menjalankan query duplikat baca-saja di produksi sebagai pengganti; latihan di salinan database produksi hanya perlu bila hasil query itu tidak kosong.

**Selesai bila:** laporan berisi hash commit yang diuji, jumlah lulus/gagal, dan hasil `git status public/build`.

---

## TC2 — `.env.example` yang aman (10 menit)

**Masalah.** `.env.example` berisi `APP_DEBUG=true` dan `MAIL_MAILER=log`. Jika berkas ini disalin menjadi `.env` di produksi: halaman debug Laravel menampilkan isi request termasuk password dan API key, dan email atur-password, invoice, serta notifikasi hanya ditulis ke log (tidak pernah terkirim).

**Langkah.** Ubah **hanya** yang berikut di `.env.example`; nilai lain jangan disentuh (agar setup lokal dan tes tidak berubah):

1. `APP_DEBUG=true` menjadi `APP_DEBUG=false`, dengan komentar di atasnya:

   ```
   # Hanya true di komputer lokal. Produksi WAJIB false (halaman debug menampilkan isi request, termasuk password dan API key).
   ```

2. Komentar (tanpa mengubah nilainya) di atas `APP_ENV`: `# local untuk komputer developer; produksi WAJIB production.`
3. Komentar (tanpa mengubah nilainya) di atas `MAIL_MAILER`: `# log = email TIDAK terkirim (hanya dicatat). Produksi WAJIB smtp: email atur-password, invoice, dan notifikasi bergantung padanya.`

Berkas `.env` produksi adalah berkas terpisah dan tidak berubah oleh langkah ini; pemilik memeriksanya lewat checklist deploy.

**Selesai bila:** `grep -nE "^APP_DEBUG|^APP_ENV|^MAIL_MAILER" .env.example` menunjukkan `APP_DEBUG=false`, dan `php artisan test` tetap hijau.

---

## TC3 — Kompresi gzip di `public/.htaccess` (15 menit)

**Masalah.** `public/.htaccess` tidak punya aturan kompresi. Bundel PDF.js dan worker-nya ±1,5 MB mentah (±445 kB gzip); pengukuran Slow 3G di dokumen C5 dilakukan **tanpa gzip** (45 detik). Sebagian hosting sudah mengompresi otomatis; sebagian tidak, dan kita belum tahu.

**Langkah.** Tambahkan blok ini di **akhir** `public/.htaccess` (di luar blok `mod_rewrite`):

```apache
# Kompres berkas teks (JS/CSS/HTML/JSON) agar bundel PDF.js tidak berat di koneksi lambat.
# Dibungkus IfModule: bila modul tidak ada, direktif dilewati (tidak menyebabkan galat 500).
<IfModule mod_deflate.c>
    AddOutputFilterByType DEFLATE text/html text/plain text/css text/xml text/javascript application/javascript application/json application/xml image/svg+xml
</IfModule>
```

Jangan mendaftarkan PDF, gambar raster, atau font (sudah terkompresi). PDF materi disajikan PHP dan tidak lewat aturan ini.

**Catatan keselamatan (wajib):**

- Salah ketik di `.htaccess` dapat membuat **seluruh situs 500**. Pertahankan pembungkus `<IfModule>`, dan bila ada Apache lokal, periksa dengan `apachectl configtest` (atau setara).
- Saat deploy, `.htaccess` diunggah **terakhir**, lalu langsung buka beranda, halaman login, dan satu lesson dokumen. **Simpan salinan `.htaccess` lama** untuk dipulihkan lewat File Manager bila ada masalah.
- Bila ternyata hosting sudah mengompresi, blok ini tidak berbahaya (tidak dikompres dua kali), dan boleh tetap dipertahankan.

**Verifikasi pasca-deploy (dikerjakan pemilik/QA, bukan developer):**

```bash
curl -sI -H 'Accept-Encoding: gzip' https://DOMAIN-LMS/build/assets/NAMA-WORKER.js | grep -iE 'content-encoding|content-type'
```

`NAMA-WORKER.js` = berkas `pdf.worker.min-*.js` di `public/build/assets`. Harapan: `content-encoding: gzip` dan `content-type` berisi `javascript`.

**Selesai bila:** blok terpasang, diuji sintaksnya bila memungkinkan, dan catatan keselamatan dicantumkan di deskripsi PR.

---

## TC4 — Parameter versi `?v=` pada URL dokumen PDF (30 menit)

**Masalah.** Endpoint PDF mengirim `Cache-Control: private, max-age=3600` (C2). Saat instruktur mengganti berkas, siswa yang sudah membukanya bisa melihat **PDF lama sampai 1 jam**, karena URL-nya tidak berubah. URL viewer: `resources/views/livewire/classroom/show.blade.php` (atribut `data-src` pada elemen `x-data="pdfViewer()"`, ±baris 594).

**Langkah.**

1. Ubah `data-src` menjadi:

   ```blade
   data-src="{{ route('lesson.document', ['lesson' => $activeLesson, 'v' => substr(md5((string) $activeLesson->content), 0, 10)]) }}"
   ```

   Alasan: berkas pengganti selalu disimpan dengan **nama acak baru** oleh `store()`, jadi hash dari path `content` berubah, URL berubah, dan browser mengambil versi baru. Rumus ini **sengaja identik** dengan yang dipakai commit performa `b11431a` (TC6) supaya tidak ada konflik makna.
2. Jangan mengubah `Cache-Control` di sini.
3. Tes (tambahkan di `tests/Feature/LessonDocumentTest.php` atau berkas tes kelas yang sesuai):
   - halaman kelas untuk lesson dokumen memuat `lesson-document/{id}?v=` diikuti 10 karakter heksadesimal;
   - setelah `content` lesson diganti ke path lain, nilai `v` berubah;
   - endpoint tetap 200 dengan query string `?v=...` (rute mengabaikan parameter itu).
4. Jalankan harness viewer (TC1 langkah 5) sekali: viewer harus tetap memuat PDF dengan URL ber-query.

**Selesai bila:** tiga tes di atas hijau dan harness viewer lulus.

---

## TC5 — Masukkan dokumen audit dari `brave-fermi` ke `main` (30 menit)

**Konteks.** Branch `claude/brave-fermi-b9gfdv` memuat 14 commit yang belum ada di riwayat `main` (satu di antaranya sudah setara dengan isi `main`): dokumen audit/spesifikasi (sembilan berkas baru di `docs/`) dan **satu commit kode**, `b11431a` (ditangani di TC6). **Jangan menggabungkan branch itu secara utuh**: ia dibuat di atas kode lama dan akan menimpa pekerjaan Paket C (mis. mengembalikan header CORS di endpoint PDF).

Berkas `docs/AUDIT-KEAMANAN-PERFORMA-LMS.md` ada di kedua sisi dengan **isi identik** (dibandingkan penyusun: tidak ada selisih), jadi tidak perlu dibawa.

**Langkah.**

1. Buat branch dari `main` dan ambil hanya berkas dokumen:

   ```bash
   git fetch origin
   git checkout -b claude/docs-audit-review origin/main
   git checkout origin/claude/brave-fermi-b9gfdv -- \
     docs/AUDIT-GELOMBANG-1-FINAL.md docs/AUDIT-PR7-SUBMIT-KUIS.md docs/AUDIT-ULANG-C1-C3.md \
     docs/AUDIT-VERIFIKASI-C1-C2.md docs/AUDIT-VERIFIKASI-C3.md docs/AUDIT-VERIFIKASI-C4.md \
     docs/INSTRUKSI-DEV-PERBAIKAN-PR7-R1.md docs/INSTRUKSI-DEV-PERBAIKAN-SUBMIT-KUIS.md \
     docs/SPEK-BANK-SOAL-PER-UK.md
   ```

2. Pastikan hanya sembilan berkas di bawah `docs/` yang masuk:

   ```bash
   git status --short
   git diff --cached --stat | tail -12
   ```

   Tidak boleh ada perubahan di `app/`, `resources/`, `routes/`, `tests/`, atau `public/`.
3. **Baca sekilas isi tiap berkas sebelum commit.** Jangan meng-commit berkas yang memuat kredensial, kunci API, atau data pribadi peserta; bila ada, jangan di-commit dan lapor ke pemilik.
4. Commit (`Tindak lanjut C (TC5): dokumen audit dan spesifikasi dari branch review`), push, buka PR dokumen saja, merge dengan merge commit.

**Selesai bila:** PR berisi tepat sembilan berkas dokumen dan tidak ada satu pun berkas kode.

---

## TC6 — Commit performa kelas `b11431a` di atas `main` (2 jam)

**Isi commit** (pesan commit-nya sendiri): halaman kelas mengambil daftar seluruh lesson **beserta kolom `content`** 6–7 kali per pembukaan materi, ditambah 1 query per modul untuk sidebar. Pada kursus berisi materi besar, itu bisa menghabiskan memori (`Allowed memory size exhausted`) di batas 128 MB hosting bersama. Perbaikannya: dua properti `#[Computed]` (`orderedLessons` satu query tanpa `content`, `modulesWithLessons` dua query), hitungan soal pre/post-test memakai `COUNT`, dan caching PDF dengan `?v=`. Hasil ukur penulisnya: sebelum crash (atau ±170 ms / 96 MB tanpa limit, 30 query), sesudah ±25 ms / 30 MB, 14 query. **Commit itu tidak menyertakan satu pun tes.**

**Keputusan jadwal ada di pemilik.** Kerjakan di PR terpisah. Jika ada kursus di produksi dengan materi teks besar yang sudah pernah crash, rilis ini bernilai tinggi; bila tidak, ia boleh menyusul setelah deploy dasar stabil.

**Hasil percobaan penyusun:** `git cherry-pick b11431a` ke `main` menghasilkan konflik di **dua berkas** saja (`app/Livewire/Classroom/Show.php` otomatis menyatu):

| Berkas | Konflik | Cara menyelesaikan |
|---|---|---|
| `app/Http/Controllers/LessonDocumentController.php` | 1 hunk | **Ambil versi `main` seluruhnya** (pemeriksaan tipe lesson, awalan folder, `nosniff`, tanpa CORS dari Paket C2). Dari commit perbaikan ini hanya ambil **304 revalidation**: panggil `$response->isNotModified(request())` sebelum `return`. **Jangan** mengembalikan header `Access-Control-Allow-*` (commit itu dibuat sebelum C2 dan menambahkannya lagi; tes `LessonDocumentTest` memeriksa bahwa header itu tidak ada). Pertahankan `private` dan `max-age=3600`; angka lain bebas selama tetap `private`. |
| `resources/views/livewire/classroom/show.blade.php` | 2 hunk | Terima hunk `$allLessons`, `$this->modulesWithLessons`, dan `questions()->count()`. Untuk hunk `x-init="init(route(... 'v' ...))"`: **pertahankan versi `main`** (`data-src`, viewer membaca `dataset.src`) dengan `?v=` dari TC4 (rumusnya sama). |

**Tes yang wajib ditambahkan** (commit asli tidak punya):

1. **Perilaku sidebar dan navigasi tetap sama.** Buat kursus 3 modul × 4 lesson (pakai pembuat data uji yang sudah ada). Sebagai siswa terdaftar: urutan lesson sesuai kolom `order`; tombol sebelumnya/berikutnya benar di lesson pertama, tengah, dan terakhir; persentase progres = selesai ÷ total seluruh modul; lesson terkunci karena akses berurutan tetap ditolak.
2. **Penjaga jumlah query.** `DB::enableQueryLog()`, buka satu lesson, lalu `assertLessThanOrEqual(N, ...)` dengan `N` = angka terukur + selisih kecil; tuliskan angkanya di deskripsi PR. Tambahkan juga pemeriksaan bahwa daftar lesson sidebar tidak memuat kolom `content` (periksa SQL di log).
3. **Hitungan soal** pre/post-test pada sidebar tetap menampilkan jumlah yang benar.
4. **Ukuran memori.** Ulangi pengukuran penulis aslinya: kursus 10 modul × 6 lesson dengan total `content` ±14 MB, `php -d memory_limit=128M`, sebelum (`main`) dan sesudah. Laporkan angkanya.
5. Setelah semua tes hijau, jalankan ulang harness viewer dan video (TC1 langkah 5) karena `show.blade.php` ikut berubah.

**Selesai bila:** tes baru dan seluruh suite hijau, angka memori sebelum/sesudah dilaporkan, dan diff `LessonDocumentController.php` hanya menambah pemeriksaan 304.

---

## TC7 — PR7-R1: jawaban kuis gagal tersimpan saat koneksi putus (opsional, boleh setelah deploy)

Instruksi lengkap dan patch teruji ada di `docs/INSTRUKSI-DEV-PERBAIKAN-PR7-R1.md` (tersedia di `main` setelah TC5). Prioritas **sedang**: bila koneksi peserta putus saat memilih jawaban, layar menampilkan 20/20 terjawab tetapi server hanya menyimpan 19, lalu submit ditolak dengan pesan umum.

Penyusun sudah memeriksa **patch di dokumen itu masih bisa diterapkan di `main`** (`git apply --check` bersih pada `QuizPlayer.php`, `quiz-player.blade.php`, dan `tests/Feature/Security/QuizAnswerPolicyTest.php`). Ikuti dokumennya; satu PR terpisah, merge commit.

---

## Di luar dokumen ini (jangan dikerjakan sekarang)

- Deploy dan migrasi produksi: mengikuti `docs/integrasi-web-utama/CHECKLIST-DEPLOY-L1.md` dan bagian urutan deploy di dokumen Paket B dan C, setelah pemilik menjalankan pengecekan baca-saja di produksi (migrasi yang sudah jalan, duplikat B3, versi `EnrollmentApiController`).
- Pengecekan pasca-deploy (4 video YouTube nyata, header `Referrer-Policy`, HP nyata, `php artisan content:sanitize-dry-run --all`, sandbox Midtrans).
- Mematikan `GET /api/v1/auth`, reset akun lama (L-6), dan keputusan M1: menunggu keputusan pemilik.
- Paket D: CI dan README, sertifikat (H6), kuota promo, normalisasi `success` ke `paid`, N+1 lanjutan (M6/M7), pembersihan kode mati.

---

## Laporan balik ke pemilik (template)

```
Tindak lanjut Paket C — status
TC1: [selesai/belum]  commit main yang diuji: ___  hasil `php artisan test`: ___ lulus / ___ gagal
     tes gagal (jika ada): ___
     `git status --short public/build` setelah build: [bersih/berbeda: ___]  ada berkas .mjs di assets? [tidak/ya]
     harness viewer: ___/___ lulus   harness video: ___/___ lulus   T5 (latihan migrasi): [belum/selesai]
TC2: [selesai/belum]  commit: ___  APP_DEBUG di .env.example: ___
TC3: [selesai/belum]  commit: ___  configtest Apache lokal: [dilakukan/tidak ada Apache lokal]
TC4: [selesai/belum]  commit: ___  3 tes hijau? [ya/tidak]  harness viewer dengan ?v= lulus? [ya/tidak]
TC5: [selesai/belum]  PR: ___  jumlah berkas: ___ (harus 9)  ada kredensial/data pribadi di dokumen? [tidak/ya: ___]
TC6: [selesai/belum/ditunda atas keputusan pemilik]  PR: ___
     memori sebelum: ___ MB  sesudah: ___ MB   query sebelum: ___  sesudah: ___ (batas tes: ___)
     konflik diselesaikan sesuai tabel? [ya/tidak, jika tidak: ___]
TC7: [selesai/belum/ditunda]  PR: ___
Hasil `php artisan test` akhir: ___ lulus / ___ gagal (dasar dari TC1: ___ lulus)
Hal yang menyimpang dari instruksi ini dan alasannya: ___
```
