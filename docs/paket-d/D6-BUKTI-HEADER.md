# D6 — Bukti: header keamanan HTTP (`SecurityHeaders`)

Dokumen ini memuat bukti yang dijalankan di sandbox (DB uji lokal, bukan produksi), apa yang belum terbukti, dan langkah uji untuk pemilik setelah deploy. Tidak ada migrasi di item ini.

## Yang berubah

| Area | Perubahan |
|---|---|
| `App\Http\Middleware\SecurityHeaders` | Menambahkan `Referrer-Policy: strict-origin-when-cross-origin`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Permissions-Policy: camera=(), microphone=(), geolocation=()`. Header yang sudah dikirim controller (mis. `nosniff` pada PDF dan unduhan tugas) dibiarkan, jadi tidak ganda. Jalur `api/*` dikecualikan di dalam middleware. |
| `bootstrap/app.php` | Dipasang sebagai middleware **global pertama** (`$middleware->prepend(...)`), bukan di grup `web`. |
| `tests/Feature/Security/SecurityHeadersTest.php` | 29 tes (sebelumnya 23). |
| `docs/paket-d/harness-header-keamanan/` | `seed.php` dan `e2e.cjs` (26 pemeriksaan Playwright), supaya hasil di bawah bisa diulang. |

Content-Security-Policy sengaja tidak ditambahkan: Livewire/Alpine inline, Midtrans Snap, dan YouTube butuh rancangan tersendiri.

## Mengapa global, bukan grup `web` (temuan peninjau RV-H2 dan RV-H3)

Pemasangan awal (di awal grup `web`) membuat respons berikut **tanpa** keempat header, padahal pesan commit pertama menjanjikan "setiap respons":

| Respons | Alasan | Setelah perbaikan |
|---|---|---|
| 404 untuk URL yang tidak cocok rute | dilempar sebelum grup `web` jalan | membawa header |
| `/up` | rute kesehatan di luar grup `web` | membawa header |
| 503 mode pemeliharaan, 413 isi POST terlalu besar | middleware global, di luar grup `web` | membawa header |
| 419 CSRF | middleware di dalam grup `web`; membawa header **hanya bila** `SecurityHeaders` ada di urutan paling awal | membawa header |

Pelajaran RV-H3: tes lama tidak melindungi urutan. Mengganti `prepend` menjadi `append` pada pemasangan lama hanya menggagalkan 1 dari 23 tes, dan 419 tanpa header lolos tanpa terdeteksi. Kini ada tes 419 yang sungguhan (CSRF dinyalakan lagi di dalam tes, karena Laravel mematikannya saat PHPUnit) dan tes yang menegaskan `SecurityHeaders` adalah `getGlobalMiddleware()[0]`.

### Bukti tes gagal tanpa perbaikan (mutasi pada `bootstrap/app.php`, dijalankan ulang di sesi ini)

| Pemasangan | Hasil `SecurityHeadersTest` | Tes yang gagal |
|---|---|---|
| Kode sekarang (`prepend` global) | **29 lulus** | tidak ada |
| Pemasangan lama `web(prepend: ...)` | 6 gagal, 23 lulus | urutan global, 404 URL tak dikenal, 405, `/up`, 503, 413 |
| `web(append: ...)` (mutasi RV-H3) | 8 gagal, 21 lulus | semua di atas, ditambah redirect dan **419** |
| `append(...)` global (bukan `prepend`) | 3 gagal, 26 lulus | urutan global, 503, 413 |

Berkas dipulihkan setelah tiap mutasi (`git diff` hanya memuat perbaikan).

## Keluaran `curl -I` di server dev lokal (dijalankan ulang di sesi ini)

```
### curl -sI http://127.0.0.1:8121/login
HTTP/1.1 200 OK
Referrer-Policy: strict-origin-when-cross-origin
X-Content-Type-Options: nosniff
X-Frame-Options: SAMEORIGIN
Permissions-Policy: camera=(), microphone=(), geolocation=()

### curl -sI http://127.0.0.1:8121/tidak-ada-halaman-ini
HTTP/1.1 404 Not Found
Referrer-Policy: strict-origin-when-cross-origin
X-Content-Type-Options: nosniff
X-Frame-Options: SAMEORIGIN
Permissions-Policy: camera=(), microphone=(), geolocation=()

### curl -sI http://127.0.0.1:8121/up
HTTP/1.1 200 OK
Referrer-Policy: strict-origin-when-cross-origin
X-Content-Type-Options: nosniff
X-Frame-Options: SAMEORIGIN
Permissions-Policy: camera=(), microphone=(), geolocation=()

### curl -s -o /dev/null -D - -X POST -d a=b http://127.0.0.1:8121/login      (tanpa token CSRF)
HTTP/1.1 419 unknown status
Referrer-Policy: strict-origin-when-cross-origin
X-Content-Type-Options: nosniff
X-Frame-Options: SAMEORIGIN
Permissions-Policy: camera=(), microphone=(), geolocation=()

### curl -sI -H 'Accept: application/json' http://127.0.0.1:8121/api/v1/courses   (api/* sengaja tanpa header)
HTTP/1.1 401 Unauthorized
```

## Hasil harness Playwright (`harness-header-keamanan/e2e.cjs`)

**26 dari 26 pemeriksaan LULUS** pada aplikasi sungguhan (DB `lms_br_d56`, bukan produksi), Chromium bawaan sandbox. Kelompok pemeriksaan:

- 1 sampai 1e: tiga halaman publik, 404 URL tak dikenal, `/up`, 419 pada `POST /login` tanpa token, dan `api/*` tanpa header.
- 2: redirect 302 setelah login membawa header.
- 3 sampai 3e: halaman kelas YouTube membawa header, iframe `youtube-nocookie` terpasang dan **dimuat** (tidak diblokir `X-Frame-Options` atau `Permissions-Policy`), `Referer` ke embed berupa origin saja (`http://127.0.0.1:8121/`), bukan kosong.
- 4 dan 4b: `/livewire/update` (POST nyata setelah Mark Complete) dan `livewire.js` membawa header.
- 5 sampai 5d: halaman kelas PDF, `/lesson-document` (satu baris `X-Content-Type-Options`, tidak ganda, juga diperiksa di kabel), endpoint PDF sertifikat.
- 6 sampai 6e: halaman bayar dan iframe pihak ketiga yang dimuat di dalam halaman LMS (lihat batasan di bawah), `Referer` ke popup berupa origin saja.
- 7 dan 7b: konsol bersih dari pelanggaran `Permissions-Policy`, "refused to frame", atau `X-Frame-Options`; tidak ada galat JS.

Cara mengulang (di worktree, DB sandbox yang namanya diawali `lms_br_` atau `lms_test`; `seed.php` menolak DB lain karena ia menghapus isi tabel utama):

```
source <skrip-env> lms_br_d56 8121 && php artisan migrate --force
php docs/paket-d/harness-header-keamanan/seed.php
(cd public && PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8121 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php &)
BASE=http://127.0.0.1:8121 node docs/paket-d/harness-header-keamanan/e2e.cjs
```

Suite penuh di branch ini: **852 tes, 4630 assertion, lulus** (`DB_DATABASE=lms_test_d56 php artisan test`, shell bersih).

## Yang TIDAK terbukti di sandbox

Sandbox tidak punya internet bebas, jadi YouTube dan Midtrans memakai **stub**. Stub membuktikan bahwa header kita tidak memblokir iframe dan skrip pihak ketiga serta `Referer` yang dikirim; stub tidak membuktikan perilaku layanan aslinya.

1. **YouTube nyata belum diuji.** Belum terbukti bahwa video Unlisted dengan "Izinkan penyematan" terputar dengan `Referrer-Policy: strict-origin-when-cross-origin` (alasan nilai ini bukan `no-referrer`: error pemutar 153). Yang terbukti hanya `Referer` ke embed berupa origin.
2. **Midtrans Snap nyata belum diuji.** Skrip `snap.js` dan popup-nya diganti stub di domain `app(.sandbox).midtrans.com`; pembayaran sandbox sampai selesai belum dicoba.
3. **PDF sertifikat di browser: respons 500 di sandbox**, karena ekstensi `imagick` tidak terpasang (log: "You need to install the imagick extension to use this back end"). Pemeriksaan 5d tetap LULUS karena yang diuji adalah header pada respons itu (galat pun membawa header), **bukan** keberhasilan unduhan. Unduhan PDF sertifikat sungguhan hanya diuji lewat PHPUnit (Html2Pdf sungguhan, `certificate pdf endpoint carries the headers`). Apakah `imagick` ada di PHP 8.2 cPanel produksi belum diketahui; itu di luar lingkup D6.
4. **503 pemeliharaan dan 413** hanya diuji lewat PHPUnit (tiruan `MaintenanceMode` dan `CONTENT_LENGTH` besar), tidak di server dev.
5. **Hosting produksi belum diperiksa.** Apache/LiteSpeed atau `.htaccess` di cPanel bisa menambah header sendiri (mis. `Referrer-Policy: no-referrer`) sehingga muncul dua baris atau nilai yang bertabrakan. Hanya terlihat dengan `curl -I` ke domain asli.
6. Perangkat dan browser lain (Safari, iOS lama, Android lama) belum dicoba; yang dipakai hanya Chromium.

## Langkah uji untuk pemilik setelah deploy

1. `curl -I https://<domain-lms>/login`, lalu `curl -I https://<domain-lms>/halaman-acak-yang-tidak-ada` dan `curl -I https://<domain-lms>/up`. Ketiganya harus memuat **tepat satu baris** untuk masing-masing dari keempat header di atas dengan nilai persis seperti di dokumen ini. Dua baris `Referrer-Policy` atau nilai `no-referrer` berarti hosting menambahkannya; laporkan ke developer.
2. Buka kursus berisi video YouTube Unlisted (embed diizinkan) sebagai peserta terdaftar. Video harus terputar, tidak muncul pesan error 153, dan di akhir video tombol "Mark Complete" aktif.
3. Lakukan satu pembayaran di mode sandbox Midtrans sampai selesai: popup Snap harus terbuka dan transaksi harus kembali ke LMS.
4. Unduh satu PDF materi dan satu PDF sertifikat; keduanya harus terbuka.
5. Bila salah satu langkah 2 sampai 4 gagal setelah deploy, kirim keluaran `curl -I` halaman terkait dan tangkapan konsol browser (F12) ke developer.
