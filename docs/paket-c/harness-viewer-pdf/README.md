# Harness uji viewer PDF (Paket C4/C5)

Dipakai untuk membuktikan ketajaman dan ketahanan viewer PDF di kelas. **Hanya untuk developer**, tidak ikut deploy.
Semua PDF dibuat sintetis oleh `mkpdf.py` (jangan memakai materi asli/berbayar).

## Isi

| Berkas | Fungsi |
|---|---|
| `mkpdf.py` | membuat `sample.pdf` (teks 7-22 pt + gambar raster), `multi.pdf` (60 halaman) |
| `build_harness.py` | mengambil blok viewer (markup + JS) **langsung dari** `show.blade.php` dan memasangnya di halaman uji dengan CSS build yang sama; dipakai untuk versi lama (`git show <commit>:...`) dan baru |
| `rangeserver.py` | server statis kecil yang mendukung `Range` dan mencatat permintaan PDF (port 8765) |
| `t1.cjs` | ketajaman lama vs baru pada DPR 1/2/3 + tangkapan layar |
| `t2.cjs` | klik zoom cepat, klik Berikutnya 30x cepat (60 halaman), ubah ukuran/rotasi, galat muat, listener keydown, Range |
| `seed.php` | data uji lokal untuk uji end-to-end (siswa + kursus + 3 lesson dokumen) |
| `e2e.cjs` | uji end-to-end di aplikasi sungguhan: login, halaman kelas asli, Livewire `$refresh`, header endpoint PDF, PDF besar lewat Laravel |

## Persiapan (folder kerja di luar repo)

```bash
mkdir -p /tmp/harness && cd /tmp/harness
cp <repo>/docs/paket-c/harness-viewer-pdf/* .
npm init -y && npm i pdfjs-dist@3.11.174 alpinejs@3.14.9   # versi pdfjs sama dengan yang dimuat show.blade.php
pip install reportlab pillow && python3 mkpdf.py
cp <repo>/public/build/assets/app-*.css app.css            # CSS yang sama dengan produksi
python3 rangeserver.py &                                   # http://127.0.0.1:8765
```

Playwright (Chromium) sudah tersedia di lingkungan sesi; di laptop: `npm i playwright && npx playwright install chromium`.

## Menjalankan

```bash
# harness (halaman uji buatan): lama vs baru
git show <commit-lama>:resources/views/livewire/classroom/show.blade.php | python3 build_harness.py old.html
python3 build_harness.py new.html < <repo>/resources/views/livewire/classroom/show.blade.php
node t1.cjs && node t2.cjs

# end-to-end di aplikasi (pakai DB uji lokal, BUKAN produksi), dari root repo:
HARNESS_DIR=/tmp/harness php /tmp/harness/seed.php
php artisan serve --port=8001      # dengan DB_*/SESSION_DRIVER=file untuk DB uji
# lesson ke-2 dan ke-3 hanya bisa dibuka setelah lesson sebelumnya selesai (aturan urutan aplikasi):
# tandai di tabel lesson_progress untuk siswa uji, lalu:
node e2e.cjs baru
```

`e2e.cjs` memblokir font eksternal. Sejak Paket C5 (PDF.js dibundel Vite) viewer tidak lagi memuat apa pun dari `cdnjs`, sehingga
`e2e.cjs` dijalankan apa adanya tanpa `CDN=1` (pengalihan `cdnjs` ke `node_modules` hanya berlaku untuk bukti "lama" C4).
`bundle-compat.cjs` menguji bundel hasil build pada simulasi HP lama (API JavaScript baru dihapus) dan memastikan halaman non-dokumen
tidak memuat chunk PDF.js. Lihat `docs/paket-c/C5-BUKTI-BUNDEL-PDFJS.md`.
