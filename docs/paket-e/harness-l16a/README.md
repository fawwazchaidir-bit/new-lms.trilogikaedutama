# Harness L-16a: kelas dan tes nyaman di HP

Harness Chromium untuk bagian L-16a (kerangka kelas, menu materi, bar navigasi pelajaran, layar miring). Mengukur angka sungguhan di
Chromium dengan emulasi sentuh dan mencetak angkanya, bukan hanya lulus/gagal. **Hanya untuk mesin lokal dengan database kosong khusus uji
(`APP_ENV=local`).** Jangan pernah dijalankan terhadap produksi atau staging: skrip data uji mengganti kata sandi SEMUA akun di database itu.

Batas yang jujur: ini Chromium, bukan Safari iOS dan bukan HP fisik. `env(safe-area-inset-*)` bernilai 0 di Chromium biasa dan `dvh` tidak
dapat dibuktikan terhadap bilah browser iOS yang naik-turun; keduanya hanya dijaga strukturnya (tes `tests/Feature/Kelas`). Font (bunny.net),
YouTube, Google, dan Meta diblokir; video YouTube tampak hitam. Pengujian di perangkat nyata tetap wajib (instruksi L-16, bagian 9).

## Berkas

| Berkas | Fungsi |
|---|---|
| `seed-l16a.php` | Data uji (kursus, pelajaran aneka tipe, Pre-Test/Post-Test 12 soal, kuis, persona peserta) dan `--reset=<email>` per peserta |
| `lib.cjs` | Pustaka bersama (browser, login, konteks ponsel, pemblokiran jaringan luar) |
| `e2e.cjs` | Suite: `kerangka`, `bar`, `menu`, `miring`, `putar`, `desktop` (bagian tes ditambahkan di bawah garis penanda) |

## Persiapan

```bash
export SANDI_UJI="$(openssl rand -hex 12)"          # acak, tidak disimpan di repo; dipakai juga sebagai kata sandi semua akun uji
export SEED_USER_PASSWORD="$SANDI_UJI"              # untuk db:seed
php artisan migrate:fresh && php artisan db:seed
php docs/paket-e/harness-l16a/seed-l16a.php . --urls=/tmp/l16a-urls.json     # memerlukan ffmpeg dan Html2Pdf (vendor) untuk video/PDF uji
PHP_CLI_SERVER_WORKERS=6 php artisan serve --port=8000 &                           # APP_ENV=local dan DB_* uji di .env
```

Playwright harus dapat di-`require` dari Node (mis. `npm i -g playwright && npx playwright install chromium`, atau `NODE_PATH` ke pemasangan global).
Aplikasi harus memakai bundel Vite (`public/build`); CDN tidak terjangkau dan memang diblokir harness.

## Menjalankan

```bash
node docs/paket-e/harness-l16a/e2e.cjs http://127.0.0.1:8000 --urls /tmp/l16a-urls.json --app .            # semua suite
node docs/paket-e/harness-l16a/e2e.cjs http://127.0.0.1:8000 --urls /tmp/l16a-urls.json --suite menu,bar --sizes 360x640
node docs/paket-e/harness-l16a/e2e.cjs http://127.0.0.1:8000 --urls /tmp/l16a-urls.json --out docs/paket-e/bukti-l16a --shots
```

`--app <dir>` dibutuhkan untuk pemeriksaan yang mengubah data (mis. menekan Mark Complete): peserta lalu diatur ulang lewat
`seed-l16a.php --reset`, yang harus bisa terhubung ke database yang SAMA dengan server (variabel `DB_*` dan `APP_ENV=local` di lingkungan).
Tanpa `--app`, pemeriksaan itu dilewati dan dicetak sebagai `LEWAT`.

Keluaran: ringkasan per suite, daftar pemeriksaan yang GAGAL beserta angkanya, `hasil.json` dan tangkapan layar di `--out`
(bawaan: `<dir sementara>/l16a-bukti`; bukti yang dikomit ada di `docs/paket-e/bukti-l16a/`). Kode keluar 1 bila ada yang gagal. `--verbose` mencetak juga yang lulus.

## Apa yang diperiksa

| Suite | Ukuran | Pemeriksaan (angka diukur) |
|---|---|---|
| `kerangka` | 320x568, 360x640, 390x844 | hanya satu area gulir vertikal (dokumen) dan nol kotak gulir dalam kartu; `html`/`body` overflow visible; nol leluhur tombol selesai yang overflow hidden/auto; dokumen tidak melebihi lebar layar; header 52 px dan tetap di y=0 setelah digulir; `viewport-fit=cover` tanpa `user-scalable`/`maximum-scale`; kembali/Materi/akun >= 44 px; video selebar layar; judul panjang tetap satu baris; tanpa galat JS baru |
| `bar` | idem | Mark Complete, Sebelumnya, Berikutnya masing-masing tepat satu elemen; bar menempel di dasar layar di awal, tengah, dan akhir gulir; kontrol >= 48 px; urutan tampil Sebelumnya, Mark Complete, Berikutnya; isi terakhir tidak tertutup; tidak ada bar di halaman tes dan tugas akhir; (dengan `--app`) klik Mark Complete lewat Livewire lalu menu tetap sehat |
| `menu` | idem | tertutup = di luar layar dan `inert`; terbuka dari kiri; dialog berlabel; fokus masuk ke panel; gulir latar terkunci (roda tidak menggeser halaman); pelajaran aktif tepat di tengah daftar; 48 kali Tab tidak keluar panel; Escape, sentuhan di latar, dan tombol X menutup dan fokus kembali ke tombol Materi; diperbesar ke 1100 px saat terbuka melepas kunci; isi panel lengkap |
| `miring` | 640x360, 568x320 | header dan bar tidak sticky; video 16:9, tidak lebih tinggi dari layar, di tengah; terlihat 100% setelah digulir ke video; `allowfullscreen` tetap |
| `putar` | 360x640 <-> 640x360 | simpul iframe/video sama, nol mutasi anak pembungkus, nol permintaan Livewire, nol navigasi bingkai setelah empat kali memutar |
| `desktop` | 1440x900, 1280x800, 1024x768 | kerangka lama utuh (header 64 px statis, `body` overflow hidden, panel statis, tanpa tombol Materi, video 1022x575 di y=121 pada 1440); dengan `--banding <URL>`: selisih piksel dan rect kunci terhadap server kode SEBELUM harus 0 |

### Perbandingan desktop dengan kode sebelum perubahan

```bash
git worktree add /tmp/kelas-dasar 826df75          # lalu salin vendor dan node_modules (atau tautkan), dan pakai public/build bawaannya
(cd /tmp/kelas-dasar && PHP_CLI_SERVER_WORKERS=6 php artisan serve --port=8001) &      # .env yang sama (database yang sama) dengan server utama
node docs/paket-e/harness-l16a/e2e.cjs http://127.0.0.1:8000 --urls /tmp/l16a-urls.json --suite desktop --banding http://127.0.0.1:8001
```

Kedua server harus memakai database yang sama (peserta dan waktu yang sama), supaya perbedaan hanya berasal dari kode. Jam hitung mundur, iframe,
dan video disembunyikan, animasi dimatikan, dan pengambilan diulang sampai 3 kali sebelum dianggap berbeda (tepi bulat beranti-alias kadang beda
beberapa piksel). Perbedaan yang disengaja didaftarkan dengan `--izinkan <kunci halaman>` dan harus dijelaskan di dokumen bagian itu.

## Catatan teknis

- `app.css` memasang `scroll-behavior: smooth`; probe harness menggulir dengan `behavior: 'instant'`, kalau tidak angka diukur sebelum gulir selesai.
- Galat yang diabaikan: `Failed to load resource`, `net::ERR_*` (CDN dan font diblokir) dan `Sortable is not defined` (Sortable dari CDN). Galat JS lain membuat pemeriksaan gagal.
- Sesi login disimpan di `<dir sementara>/l16a-harness-state` (tanpa kata sandi) supaya batas laju login tidak tertembus; hapus folder itu bila sesi kedaluwarsa.
- Harness menolak BASE_URL selain `127.0.0.1` atau `localhost`.
