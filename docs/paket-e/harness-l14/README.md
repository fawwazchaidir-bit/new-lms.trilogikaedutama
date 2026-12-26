# Harness uji pemutar pratinjau (L-14)

**Hanya untuk developer**, tidak ikut deploy. Bukti Chromium yang dapat diulang untuk `docs/paket-e/L14-VIDEO-PRATINJAU-HERO.md`. Bukan tes PHPUnit (tes PHP-nya: `tests/Feature/ProgramPreviewPlayerTest.php` dan `ProgramPreviewScriptTest.php`). Dijalankan tangan terhadap server uji dengan database SEMENTARA; **jangan pernah diarahkan ke database nyata**.

YouTube, Google, dan Meta tidak dihubungi: semua host luar dipalsukan atau diblokir lewat `page.route` di `e2e.cjs` (sampul `i.ytimg.com` = PNG 1x1, `youtube-nocookie.com` = halaman palsu, `googletagmanager`/`facebook.net` = JS kosong, font dan host lain diblokir). `window.fbq` diganti perekam lewat `addInitScript` supaya panggilan Meta Pixel terbaca; `gtag` memakai kode asli aplikasi dan terbaca dari `dataLayer`. Satu skenario memakai snippet pixel nyata (tanpa perekam) dan membaca `fbq.queue`.

| Berkas | Fungsi |
|---|---|
| `seed.php` | mengisi DB uji: kursus `professional-trainer` (video pratinjau `AbCdEfGhIjK` + flyer dari thumbnail) dan `kelas-tanpa-video`. Menolak jalan bila `APP_ENV=production` atau nama DB tidak memuat `l14`/`test` |
| `e2e.cjs` | 91 asersi Playwright (95 bila `AXE_JS` diisi; 82 bila server tanpa pelacakan, kelompok event dilewati, atau 86 dengan axe; +2 bila argumen kedua `BASE_PLAIN` diberikan: 97 dengan pelacakan, `BASE_PLAIN`, dan axe). Keluar kode 0 bila semua lulus, 1 bila ada yang gagal, 2 bila skrip crash; mencetak `RINGKASAN: N lulus, M gagal` |

## Menjalankan (dari root repo; DB uji lokal, BUKAN produksi)

```bash
mysql -uroot -e "CREATE DATABASE lms_l14_e2e CHARACTER SET utf8mb4; GRANT ALL ON lms_l14_e2e.* TO 'lms'@'127.0.0.1';"
export DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=lms_l14_e2e DB_USERNAME=lms DB_PASSWORD=lms \
       SESSION_DRIVER=file CACHE_STORE=file QUEUE_CONNECTION=sync APP_ENV=local
php artisan migrate --force && php artisan storage:link && php docs/paket-e/harness-l14/seed.php

# Server DENGAN konfigurasi pelacakan (uji event dan banner persetujuan):
cd public && META_PIXEL_ID=1234567890 GA4_MEASUREMENT_ID=G-TEST123456 PHP_CLI_SERVER_WORKERS=4 \
    php -d variables_order=EGPCS -S 127.0.0.1:8000 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php &
cd ../docs/paket-e/harness-l14 && node e2e.cjs http://127.0.0.1:8000      # BASE juga bisa lewat variabel lingkungan BASE
```

Opsional (kursus fixture lain, atau server TANPA pelacakan berdampingan):

```bash
SLUG=nama-kursus-ber-video SLUG_NOVIDEO=nama-kursus-tanpa-video node e2e.cjs http://127.0.0.1:8000
node e2e.cjs http://127.0.0.1:8000 http://127.0.0.1:8001     # argumen kedua (BASE_PLAIN) = server tanpa META_PIXEL_ID/GA4_MEASUREMENT_ID
```

Bila `BASE` sendiri tidak punya konfigurasi pelacakan (tanpa `META_PIXEL_ID` dan `GA4_MEASUREMENT_ID`), harness mendeteksinya, melewati kelompok F (event), dan hanya menguji bahwa pemutar tetap jalan tanpa `tracking.js`.

Opsional, aksesibilitas otomatis: `AXE_JS=/jalur/ke/axe-core/axe.min.js node e2e.cjs http://127.0.0.1:8000` menjalankan axe-core (wcag2a/aa, 2.1, best-practice) pada kedua salinan pemutar sebelum dan sesudah klik (kelompok J5); tanpa `AXE_JS` kelompok itu dilewati. axe-core bukan dependensi repo.

Prasyarat: Node dengan paket `playwright` dan Chromium terpasang (`require('playwright')` harus bisa dimuat dari direktori ini, mis. lewat `NODE_PATH`). Harness tidak menulis ke repo; `seed.php` menulis ke DB uji dan ke `storage/app/public/thumbnails`.

## Cakupan (kelompok asersi)

- **A** desktop 1440x900: nol permintaan ke YouTube/Google/Meta sebelum klik; tanpa iframe/`<dialog>`; satu tombol putar terlihat; `aria-label`; kotak 16:9 maksimal 680 px, sudut 18 px, bayangan; jarak 28 px (atas) dan 22 px (ke baris alumni); harga dan tombol Beli terlihat tanpa scroll; kartu sticky, flyer di atas harga, tanpa "Pratinjau Kelas"; CLS 0; tanpa galat konsol aplikasi.
- **B** 1440, 1024, 1023, dan 390 px: tepat satu salinan tampil dengan sampul nyata, salinan tersembunyi hanya GIF data URI, tepat satu permintaan sampul.
- **C** klik, Enter, dan Spasi: iframe `youtube-nocookie` dengan URL persis, `title`/`allow`/`allowfullscreen`, di kotak hero yang sama dengan ukuran sama, tanpa modal, fokus pindah ke iframe, permintaan YouTube baru hanya SETELAH aksi.
- **D** fokus keyboard: Tab mencapai tombol dan cincin fokus tampil (hanya saat fokus).
- **E** ponsel 390x844: layar pertama (judul, harga, Beli terlihat), urutan Beli -> pemutar -> flyer, klik ganda = satu iframe di salinan kartu.
- **F** event (U4): belum memilih dan ditolak = 0 event; disetujui = `PreviewPlay` {content_ids} dan `video_start` {video_title, course_id} tepat sekali tanpa `currency/value/items`; banner Setuju lalu putar; pixel nyata; klik ganda; ID video tidak sah; judul 150 karakter dipotong 100; **persetujuan ditarik di halaman yang sama (Cookie, Tolak) = 0 event** dan Tolak lalu Setuju lagi = event sekali (tinjauan F1); tanpa konfigurasi pelacakan.
- **G** ubah ukuran jendela setelah diputar: satu pemutar aktif, tanpa unduh ulang sampul; G5/G6: batas `lg` tepat 1024 px (900 <-> 1100 tanpa melewati 768; audit mutasi M31).
- **I** enam bentuk ID video salah (11 karakter sah di dalamnya, terlalu panjang/pendek, `../`, `&x=1`): ditolak JS tanpa iframe, tanpa permintaan YouTube, tanpa event (audit mutasi M25).
- **J** aksesibilitas tambahan (tinjauan F2, F3, F5, R-H4), pada hero 1440x900 dan kartu 390x844: teks terlihat di dalam tombol = `aria-label` (WCAG 2.5.3) dan judul hero di luar tombol, tembus klik, klik pada judul memutar; mode warna paksa (`forcedColors: 'active'`): fokus keyboard mengubah piksel di keempat sisi (outline di atas gambar, diukur lewat tangkapan, bukan hanya gaya terhitung; tiap sisi dinilai dari selisih terbesar pada piksel ke-1, ke-3, dan ke-5 dari tepi, karena satu titik bisa kebetulan bernada sama dengan warna kontur pada sampul yang sangat gelap) dan segitiga putar tidak sewarna latarnya; cincin fokus putih + lapis gelap; iframe tanpa border dan seukuran kotak 16:9; axe-core (opsional, `AXE_JS`).
- **H** kursus tanpa video: tanpa pemutar/`<picture>`/iframe/`<dialog>`, blok flyer hanya berisi tautan flyer, tanpa permintaan ke ytimg/YouTube/Google/Meta.

Permintaan ke `fonts.googleapis.com` (layout program, sudah ada sebelum L-14) sengaja tidak dihitung sebagai permintaan Google di harness; lihat usulan S10 di dokumen L-14.

Keterbatasan: hanya Chromium; pemutaran video nyata, GA4 DebugView, dan Meta Pixel Helper dengan ID asli tidak diuji.

## Catatan L-15: dua asersi digantikan sebagian

L-15 (butir 2.5) mengubah dua perilaku yang dikunci harness ini, jadi `e2e.cjs` L-14 **tidak lagi seluruhnya benar** pada HEAD sesudah L-15 (harness manual, tidak ikut CI; berkasnya sengaja tidak diubah supaya jumlah asersi 91/95 yang didokumentasikan tetap sama):

- **A4** (aria-label hero = "Putar pratinjau kelas"): kini aria-label hero = label terlihat "Putar: {judul}"; kartu ponsel tetap "Putar pratinjau kelas".
- **J1** (judul di atas sampul, klik pada judul memutar; teks = nama = "Putar pratinjau kelas"): judul di atas sampul DIHAPUS (bertumpuk dengan teks sampul); judul ada di label bawah hero dan aria-label sama persis.

Penggantinya: bagian **F** di `docs/paket-e/harness-l15/e2e.cjs`. Asersi L-14 lain tidak terpengaruh.
