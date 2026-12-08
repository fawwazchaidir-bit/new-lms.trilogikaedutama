# C5 — Bukti bundel PDF.js (Vite, tanpa CDN)

## Keputusan versi

| | |
|---|---|
| Versi final | **pdfjs-dist 5.4.149** (versi pasti, tanpa `^`; `package-lock.json` ikut di-commit) |
| Build | **legacy** (`pdfjs-dist/legacy/build/pdf.mjs` + `pdf.worker.min.mjs?url`) |
| `isEvalSupported` | `false` |
| Node untuk build | v22 (rilis 5.4.149 mensyaratkan `>=20.16` atau `>=22.3`) |

Mengapa bukan `latest` (6.5.438) dan bukan batas minimum 4.2.67:

- **6.5.438 gagal** pada simulasi "HP 2022/23" (API JavaScript terbaru tidak ada, mis. `Promise.withResolvers`): galat `Promise.withResolvers is not a function`, viewer tidak tampil. Versi 4.2.67, 4.10.38, dan 5.4.149 lolos simulasi yang sama.
- **4.2.67** (batas aman CVE-2024-4367) menarik dependensi opsional `canvas` → `@mapbox/node-pre-gyp` → `tar`/`glob`/`rimraf`. Itu hanya alat build Node (tidak ikut ke browser), tetapi `npm audit --omit=dev` melaporkan **6 temuan (1 critical)** dan GitHub/Dependabot akan terus memunculkan peringatan. Dengan 5.4.149: **0 temuan**.
- Lantai sintaks 5.4.149 sama dengan 4.10.38: ES2022 dengan `static {}` → Chrome/WebView ≥ 94, Safari/iOS ≥ **16.4**. (4.2.67 tidak memakai `static {}`, jadi lantainya Safari 15; itu satu-satunya keunggulan 4.2.67.)

**Konsekuensi yang perlu diketahui pemilik:** iPhone yang terhenti di iOS 15 (iPhone 6s/7/SE generasi pertama) dan WebView Android < 94 tidak akan bisa menjalankan viewer. Sintaks seperti ini tidak bisa di-polyfill; satu-satunya jalan adalah menurunkan ke 4.2.67 (dengan harga peringatan `npm audit` di atas) atau menambah jalur cadangan non-canvas. **Belum diuji di perangkat nyata**; uji simulasi saja. Usulan QA: satu iPhone iOS 15/16 dan satu Android lama sebelum rilis.

## Hasil uji (Chromium headless, build produksi, DB `lms_test`)

| Uji | Hasil |
|---|---|
| `e2e.cjs baru` (DPR 1/2/3, canvas bertahan setelah render ulang Livewire, 0 galat konsol, header endpoint, PDF 66 MB lewat Range) | 8/8 lulus |
| Permintaan ke `cdnjs.cloudflare.com` pada lesson dokumen | **0** |
| `bundle-compat.cjs`: mode normal | viewer tampil, 0 galat |
| `bundle-compat.cjs`: simulasi HP 2022/23 (tanpa `Promise.withResolvers/try`, `Array.fromAsync`, `Set` methods, `Object/Map.groupBy`, `Iterator`, dll.) | viewer tampil, 0 galat |
| Halaman `/dashboard`, `/courses`, `/courses/kursus-uji`, dan lesson `text` | **0** permintaan chunk PDF.js |
| Cold cache + "Slow 3G" (400 ms, 50 kB/s) tanpa kompresi (server `artisan serve`) | siap setelah **45 s**; tanpa galat selain font yang sengaja diblok |
| `php vendor/bin/phpunit` | 375 tes, 1937 assertions, lulus |

## Ukuran (`public/build/assets/`)

| Berkas | Mentah | gzip -9 |
|---|---|---|
| `pdf-viewer-*.js` (PDF.js + viewer) | 471 kB | 141 kB |
| `pdf.worker.min-*.js` | 1.092 kB | 304 kB |
| `app-*.js` (dimuat semua halaman, tidak berubah) | 36 kB | 15 kB |

Angka Slow 3G di atas **tanpa gzip**, jadi ±1,56 MB per kunjungan pertama. Dengan gzip di Apache (`mod_deflate` untuk `application/javascript`) transfer menjadi ±445 kB; waktu siap pada koneksi yang sama akan jauh lebih singkat, tetapi **belum diukur di hosting**. Cek di DevTools produksi: respons `pdf.worker.min-*.js` harus berheader `Content-Encoding: gzip` dan `Content-Type: application/javascript`.

## Catatan teknis

- Worker dikeluarkan sebagai `.js` (bukan `.mjs`) lewat `assetFileNames` di `vite.config.js` agar server dengan daftar MIME lama tidak menyajikannya sebagai `application/octet-stream`.
- `pdfViewer` didaftarkan lewat `Alpine.data` dengan dua jalur (`alpine:init` dan langsung bila Alpine sudah ada), karena skrip modul bisa dieksekusi sebelum atau sesudah Alpine/Livewire menyala.
- `npm audit` penuh (termasuk dev) melaporkan 15 temuan pada dependensi dev (axios, browserslist, picomatch, dll.), jumlah yang sama sebelum C5; tidak diubah di sini.
