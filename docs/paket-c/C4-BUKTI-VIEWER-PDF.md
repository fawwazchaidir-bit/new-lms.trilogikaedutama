# Paket C4 — Bukti viewer PDF tajam

Tanggal uji: 7 Des 2026. Chromium headless (Playwright), PDF.js 3.11.174 (belum diganti; itu C5). Semua PDF sintetis.
Skrip dan cara mengulang: `docs/paket-c/harness-viewer-pdf/`.

## 1. Ketajaman (rasio bitmap terhadap piksel layar; 1,00 = 1:1 tajam, < 1 = diperbesar browser = buram)

Aplikasi sungguhan (`e2e.cjs`, halaman kelas asli, zoom bawaan):

| Layar | LAMA (zoom bawaan 60 %) | BARU (zoom 100 % = pas lebar) |
|---|---|---|
| 1× | 1,00 | 1,00 |
| 2× | **0,50** | **1,00** |
| 3× | **0,33** | **1,00** (bitmap 2499 px untuk CSS 833 px) |

Harness (`t1.cjs`, PDF contoh SOP bagian 5, versi lama diperbesar 4 klik agar ukuran CSS setara): lama 1,00 / 0,50 / 0,33; baru 1,00 / 1,00 / 0,94 (laptop lebar 1187 px pada 3× kena batas 16 juta piksel, jadi skala keluaran diturunkan otomatis ke 2,83×).
Tangkapan layar catatan kaki 7 pt: `docs/paket-c/c4-lama-vs-baru.png` (atas-bawah: DPR 1, 2, 3; tiap pasang lama lalu baru).

## 2. Ketahanan (`t2.cjs`, 20 pemeriksaan, semua lulus)

| Skenario | Hasil |
|---|---|
| Klik zoom 17× beruntun tanpa jeda (`render()` ganda) | tanpa error konsol; zoom akhir 300 %, ukuran CSS = (lebar kontainer − 32) × zoom; tombol zoom-in nonaktif di 300 %, zoom-out di 75 % |
| Klik "Next" 30× lalu sampai halaman 60 pada PDF 60 halaman | tanpa error; halaman akhir benar; heap JS 10 MB → 10 MB |
| Ubah ukuran: 700, 390 (ponsel potret), 800×390 (lanskap), 1300 px pada DPR 3 | tiap ukuran: halaman pas lebar, bitmap = CSS × DPR (2,83–3,00×); tanpa loop render (5 render total, stabil 1,5 dtk kemudian) |
| PDF tidak ada (404) | pesan inline "Dokumen tidak dapat dimuat. Muat ulang halaman atau hubungi admin."; tanpa `alert()`; spinner hilang |
| Listener `keydown` | didaftarkan tepat 1×; Ctrl+S diblok, tombol lain tidak; dilepas saat komponen dihancurkan |
| Range request (PDF 66 MB) | halaman 1 tampil dalam ±0,5 dtk; 10–14 permintaan Range (206), bukan mengunduh seluruh berkas dulu |

## 3. Uji end-to-end di aplikasi sungguhan (`e2e.cjs`)

| Pemeriksaan | LAMA | BARU |
|---|---|---|
| Kanvas bertahan setelah Livewire me-render ulang komponen (`$wire.$refresh()`, setara aksi seperti "Mark Complete") | **GAGAL**: kanvas ter-reset (lebar bitmap kembali 300 px, `style.width` kosong); kemungkinan morph Livewire membuang atribut `width`/`height`/`style` yang diisi JS | LULUS: tetap 1666 px (`wire:ignore` pada kontainer kanvas) |
| Error konsol | `Invalid PDF URL: undefined` (`init()` terpanggil otomatis oleh Alpine sebelum `x-init`) | tidak ada; tidak ada permintaan gagal selain font eksternal yang sengaja diblok uji |
| Header `GET /lesson-document/{id}` | `Cache-Control: max-age=3600, private`, tanpa `Access-Control-*`, `nosniff`, `Accept-Ranges: bytes` | sama (C2) |
| PDF 66 MB lewat Laravel (`BinaryFileResponse`) | 1 permintaan penuh 66 MB (`fetch` → ArrayBuffer) | 605 ms; 1 permintaan penuh lalu 20 permintaan Range (206) |

Catatan Range: PHP/Laravel menyajikan 206 dengan benar (juga dicakup `LessonDocumentTest::test_pdf_supports_range_requests_for_progressive_loading`). **Belum diverifikasi di Apache/cPanel produksi**: bila proxy/CDN hosting menghapus header `Range`/`Accept-Ranges`, viewer tetap berfungsi tetapi memuat seluruh berkas dulu; bila itu terjadi pakai `disableRange: true, disableStream: true` sesuai instruksi C4 butir 5 dan catat di laporan.

## 4. Matriks QA

| Perangkat | Status |
|---|---|
| Laptop 1× (Chromium headless, DPR 1) | diuji (otomatis) |
| Layar 2× (Chromium headless, DPR 2) | diuji (otomatis) |
| Layar 3× (Chromium headless, DPR 3, ukuran ponsel dan rotasi) | diuji (otomatis, emulasi; bukan perangkat nyata) |
| **Android 3× perangkat nyata** | **belum** — perlu dicoba pemilik/QA |
| **iPhone (Safari)** | **belum** — perlu dicoba; batas kanvas Safari iOS adalah alasan `MAX_PIXELS` 16 juta piksel |
| PDF 50+ halaman tidak membuat tab crash di HP | hanya diuji di Chromium desktop (heap stabil); belum di HP |
| Pinch-zoom browser di HP | batasan yang diterima (bitmap diperbesar browser); gunakan tombol zoom |

## 5. Yang berubah dibanding viewer lama

- Zoom: `scale 0.6` diganti `zoom` 100 % = pas lebar kontainer; langkah 75/100/125/150/200/300 %, tampil sebagai persen, tombol nonaktif di batas.
- Render sadar `devicePixelRatio` (maks. 3×, batas 16 juta piksel), ukuran CSS terpisah dari ukuran bitmap.
- `renderTask.cancel()` + penanda urutan: klik cepat tidak lagi memicu "Cannot use the same canvas during multiple render() operations".
- `ResizeObserver` (debounce 150 ms, hanya bila lebar berubah) dan `scrollbar-gutter: stable` untuk rotasi/ubah ukuran; posisi gulir dipertahankan saat zoom/rotasi pada halaman yang sama.
- Muat lewat `url` (Range/streaming), bukan `fetch → ArrayBuffer`.
- Galat tampil inline (Indonesia), bukan `alert()`; listener `keydown` sekali + `destroy()`.
- `wire:ignore` pada kontainer kanvas dan `init()` tunggal (bukan `x-init` ganda); `data-src` menggantikan argumen `init(url)`.
- Ctrl+S/Ctrl+P tetap diblok dan klik kanan tetap dimatikan **hanya sebagai kenyamanan, bukan proteksi** (siswa tetap bisa mengambil berkas dari tab Network).
