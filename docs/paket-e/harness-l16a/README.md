# Harness L-16a: kelas dan tes nyaman di HP

Harness Chromium untuk bagian L-16a (kerangka kelas, menu materi, bar navigasi pelajaran, layar miring, Pre-Test, Post-Test, dan kuis). Mengukur angka sungguhan di
Chromium dengan emulasi sentuh dan mencetak angkanya, bukan hanya lulus/gagal. **Hanya untuk mesin lokal dengan database kosong khusus uji
(`APP_ENV=local`).** Jangan pernah dijalankan terhadap produksi atau staging: skrip data uji mengganti kata sandi SEMUA akun di database itu.

Batas yang jujur: ini Chromium, bukan Safari iOS dan bukan HP fisik. `env(safe-area-inset-*)` bernilai 0 di Chromium biasa; suite `aman` memberi inset
nyata lewat CDP (`Emulation.setSafeAreaInsetsOverride`) sehingga PEMAKAIAN `env()` terbukti, tetapi perilaku poni/bilah Home iPhone sungguhan tidak. `dvh` tidak
dapat dibuktikan terhadap bilah browser iOS yang naik-turun; hanya strukturnya yang dijaga (tes `tests/Feature/Kelas`). Font (bunny.net),
YouTube, Google, dan Meta diblokir; video YouTube tampak hitam. Pengujian di perangkat nyata tetap wajib (instruksi L-16, bagian 9).

## Berkas

| Berkas | Fungsi |
|---|---|
| `seed-l16a.php` | Data uji (kursus, pelajaran aneka tipe, Pre-Test/Post-Test 12 soal, kuis, persona peserta) dan `--reset=<email>` per peserta |
| `lib.cjs` | Pustaka bersama (browser, login, konteks ponsel, pemblokiran jaringan luar) |
| `e2e.cjs` | Suite: `kerangka`, `bar`, `menu`, `miring`, `putar`, `tes`, `tes-miring`, `tes-desktop`, `visibilitas`, `aman`, `kunci`, `desktop` |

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
node docs/paket-e/harness-l16a/e2e.cjs http://127.0.0.1:8000 --urls /tmp/l16a-urls.json --app . --suite tes,tes-miring,tes-desktop
node docs/paket-e/harness-l16a/e2e.cjs http://127.0.0.1:8000 --urls /tmp/l16a-urls.json --app . --suite kunci --kunci post --detik 65   # layar terkunci 65 detik NYATA
node docs/paket-e/harness-l16a/e2e.cjs http://127.0.0.1:8000 --urls /tmp/l16a-urls.json --out docs/paket-e/bukti-l16a --shots
```

`--app <dir>` dibutuhkan untuk pemeriksaan yang mengubah data (mis. menekan Tandai Selesai): peserta lalu diatur ulang lewat
`seed-l16a.php --reset`, yang harus bisa terhubung ke database yang SAMA dengan server (variabel `DB_*` dan `APP_ENV=local` di lingkungan).
Tanpa `--app`, pemeriksaan itu dilewati dan dicetak sebagai `LEWAT`.

Suite `tes`, `tes-miring`, `tes-desktop`, dan `kunci` MENGUBAH data peserta (mulai tes, menjawab, mengirim) lalu mengaturnya ulang; semuanya memerlukan `--app`
dan lingkungan DB yang sama dengan server. Percobaan "sedang berjalan" (`david`, `eve`) dibuat 1 menit sebelum seeder dijalankan dan berbatas 30 menit, jadi
suite ini mengaturnya ulang tepat sebelum dipakai. Suite `kunci` memakan sekitar 90 detik per target (`post`, `pre`, `kuis`).

Keluaran: ringkasan per suite, daftar pemeriksaan yang GAGAL beserta angkanya, `hasil.json` dan tangkapan layar di `--out`
(bawaan: `<dir sementara>/l16a-bukti`; bukti yang dikomit ada di `docs/paket-e/bukti-l16a/`). Kode keluar 1 bila ada yang gagal. `--verbose` mencetak juga yang lulus.

## Apa yang diperiksa

| Suite | Ukuran | Pemeriksaan (angka diukur) |
|---|---|---|
| `kerangka` | 320x568, 360x640, 390x844 | hanya satu area gulir vertikal (dokumen) dan nol kotak gulir dalam kartu; `html`/`body` overflow visible; nol leluhur tombol selesai yang overflow hidden/auto; dokumen tidak melebihi lebar layar; header 52 px dan tetap di y=0 setelah digulir; `viewport-fit=cover` tanpa `user-scalable`/`maximum-scale`; kembali/Materi/akun >= 44 px; video selebar layar; judul panjang tetap satu baris; wilayah gulir ke samping materi teks dapat difokus dan berlabel (`tabindex=0`, `role=region`); tanpa galat JS baru |
| `bar` | idem | Tandai Selesai, Materi Sebelumnya, Materi Berikutnya masing-masing tepat satu elemen; bar menempel di dasar layar di awal, tengah, dan akhir gulir; kontrol >= 48 px; urutan tampil Materi Sebelumnya, Tandai Selesai, Materi Berikutnya; isi terakhir tidak tertutup; tidak ada bar di halaman tes dan tugas akhir; (dengan `--app`) klik Tandai Selesai lewat Livewire lalu menu tetap sehat, dan sesudah pembaruan Livewire (Tandai Selesai pada video) iframe dan pembungkusnya simpul yang sama dengan nol mutasi (`wire:ignore`) |
| `menu` | idem | tertutup = di luar layar dan `inert`; terbuka dari kiri; dialog berlabel (peran pada `<div>` di dalam `<aside>`, `<aside>` tanpa `role`); fokus masuk ke panel; gulir latar terkunci (roda tidak menggeser halaman); pelajaran aktif tepat di tengah daftar; 48 kali Tab tidak keluar panel; Escape (juga saat fokus jatuh ke `BODY` sesudah menyentuh bagian panel yang tidak dapat difokus), sentuhan di latar, dan tombol X menutup dan fokus kembali ke tombol Materi; diperbesar ke 1100 px saat terbuka melepas kunci; isi panel lengkap; semua kontrol di panel >= 44 px |
| `miring` | 640x360, 568x320 (tepat 16:9), 740x360, 812x375, 844x390 (lebih lebar, seperti HP nyata) | header dan bar tidak sticky; video 16:9, tidak lebih tinggi dari layar, di tengah; pada layar lebih lebar dari 16:9 lebar video mengikuti TINGGI layar; terlihat 100% setelah digulir ke video; `allowfullscreen` tetap |
| `putar` | 360x640 <-> 640x360 | simpul iframe/video sama, nol mutasi anak pembungkus, nol permintaan Livewire, nol navigasi bingkai setelah empat kali memutar |
| `tes` | 320x568, 360x640, 390x844 | tes berjalan (`posttest_jalan`, `pretest_jalan`): satu area gulir; muat ulang di tengah tes tidak memaksa gulir; ruang baca soal >= 440 px di 360x640 (380 di 320, 640 di 390); header 52 px; bar waktu 40 px menempel TEPAT di bawah header dan memuat sisa waktu + "n/12 terjawab"; bar kirim menempel di dasar tanpa celah; lebar pilihan >= 302 px; pilihan >= 48 px dan 16 px; bulatan 20x20 dan nomor 24x24; nomor soal tetap 24x24 walau teks soal berisi token panjang tanpa spasi; pilihan satu baris (teks pendek) tetap >= 48 px; fokus papan ketik (30 Tab maju + 30 mundur) tidak mendarat di balik header, bar waktu, atau bar kirim; dialog konfirmasi menyebut jumlah soal kosong dan syarat sebenarnya; server tetap menolak kirim dengan soal kosong dan pesannya terlihat di bar kirim. Layar awal (`posttest_awal`, `pretest_awal`): setelah Mulai kartu soal 1 terlihat di bawah bar waktu; sentuhan tampak terpilih < 100 ms pada jaringan yang ditunda 1500 ms; ganti jawaban; tanpa kedipan saat peralihan ke kelas dari server; tes 12 soal dikerjakan hanya dengan sentuhan sampai terkirim (0 sentuhan tertutup bar). `posttest_lulus`: grid perbandingan 1 kolom di < 480 px (diperiksa di 320, 360, 390, 412, 480, 640) dan angka tidak meluber dari kotaknya. Pilihan yang sudah dikonfirmasi server lalu ditinggalkan: bulatannya langsung netral. Kuis: bar timer sticky 40 px di bawah header tanpa elemen fixed, judul tanpa "0 pertanyaan"; di kelima soal dokumen tidak melebihi lebar layar nominal, Submit Quiz satu baris, kotak nomor aktif tidak tertutup header dan bar waktu |
| `tes-miring` | 640x360 | header tidak sticky, bar waktu menempel di y=0, bar kirim tidak sticky, pilihan dapat disentuh |
| `tes-desktop` | 1440x900, 1280x800, 1024x768 | bulatan 20x20, pilihan tetap 14 px, bar waktu bentuk lama, header 64 px statis; timer kuis tetap kartu melayang di kanan atas (16 px dari atas dan kanan) |
| `visibilitas` | 360x640 | layar HP dibuka sesudah 60 detik TANPA menunggu interval: jam digeser 60 detik dan interval 1 detik dibekukan (tidak pernah berdetak), hanya `visibilitychange` yang boleh memperbarui; sisa waktu Post-Test dan Pre-Test turun 60 detik (suite `kunci` tidak membedakan ini karena interval memperbaiki tampilan dalam <= 1 detik) |
| `aman` | 390x844 (bawah 34 px), 812x375 (kiri/kanan 47 px) | `env(safe-area-inset-*)` bernilai nyata lewat CDP: bar navigasi pelajaran, bar kirim Pre/Post-Test, dan kartu panel menu memakai padding bawah >= 34 px (bar kirim tetap menempel di dasar); header, kolom utama, dan panel menu memberi ruang poni >= 47 px di kiri dan kanan. Dilewati bila Chromium tidak mendukung perintah CDP itu |
| `kunci` | 360x640 | layar HP terkunci (seluruh JS dihentikan lewat CDP `Debugger.pause`) selama `--detik` (65) NYATA pada Post-Test, Pre-Test, dan kuis: JS benar-benar beku; sisa waktu yang tampil sesudah dibuka sama dengan sisa waktu seharusnya (selisih <= 2 dtk, dihitung dari waktu dinding); jawaban utuh di layar; sesudah satu siklus poll tetap benar; jawaban tersimpan di server (muat ulang) |
| `desktop` | 1440x900, 1280x800, 1024x768 | kerangka lama utuh (header 64 px statis, `body` overflow hidden, panel statis, tanpa tombol Materi, video 1022x575 di y=121 pada 1440); dengan `--banding <URL>`: selisih piksel dan rect kunci terhadap server kode SEBELUM harus 0 untuk 25 halaman (pelajaran dan tes), kecuali yang diizinkan |

### Perbandingan desktop dengan kode sebelum perubahan

```bash
git worktree add /tmp/kelas-dasar 826df75          # lalu salin vendor dan node_modules (atau tautkan), dan pakai public/build bawaannya
(cd /tmp/kelas-dasar && PHP_CLI_SERVER_WORKERS=6 php artisan serve --port=8001) &      # .env yang sama (database yang sama) dengan server utama
node docs/paket-e/harness-l16a/e2e.cjs http://127.0.0.1:8000 --urls /tmp/l16a-urls.json --suite desktop --banding http://127.0.0.1:8001
```

Kedua server harus memakai database yang sama (peserta dan waktu yang sama), supaya perbedaan hanya berasal dari kode. Jam hitung mundur, iframe,
dan video disembunyikan, animasi dimatikan, dan pengambilan diulang sampai 3 kali sebelum dianggap berbeda (tepi bulat beranti-alias kadang beda
beberapa piksel). Perbedaan yang disengaja didaftarkan dengan `--izinkan <kunci halaman>` dan harus dijelaskan di dokumen bagian itu. Untuk L-16a (3.5):
`--izinkan kuis_tanpa_batas,menu_lengkap,posttest_jalan,pretest_jalan`: judul kuis tidak lagi "0 pertanyaan" (dua halaman memuat kuis), dan bulatan
pilihan Pre/Post-Test aktif kini bundar 20x20 (bukan gepeng 10-14 px) sehingga teks pilihan bergeser; semua rect kunci tetap identik. Teks
sisa waktu disembunyikan pada tangkapan (berubah tiap detik).

## Catatan teknis

- `app.css` memasang `scroll-behavior: smooth`; probe harness menggulir dengan `behavior: 'instant'`, kalau tidak angka diukur sebelum gulir selesai.
- Galat yang diabaikan: `Failed to load resource`, `net::ERR_*` (CDN dan font diblokir) dan `Sortable is not defined` (Sortable dari CDN). Galat JS lain membuat pemeriksaan gagal.
- Sesi login disimpan di `<dir sementara>/l16a-harness-state` (tanpa kata sandi) supaya batas laju login tidak tertembus; hapus folder itu bila sesi kedaluwarsa.
- Harness menolak BASE_URL selain `127.0.0.1` atau `localhost`.

## Bukti yang dikomit (`docs/paket-e/bukti-l16a/`)

| Berkas | Asal |
|---|---|
| `e2e-keluaran.txt` | keluaran `e2e.cjs --verbose` pada komit `46d1e07`, dua lari: (1) `--suite kerangka,bar,menu,miring,putar,tes,tes-miring,tes-desktop,visibilitas,aman,kunci --app <salinan>` = 981/981; (2) `--suite desktop,tes-desktop --banding <server 826df75> --izinkan kuis_tanpa_batas,menu_lengkap,posttest_jalan,pretest_jalan` = 106/106. Spasi akhir baris dibuang, jalur sementara diganti `<keluaran>` dan `<alamat>`. |
| `*-sebelum-sesudah.jpg` | 27 gambar perbandingan (kiri `826df75`, kanan HEAD) dari skrip tangkapan di luar repo, dua server pada database yang sama; JPEG kualitas 78. Daftar dan isi: dokumen L-16a bagian 16.2. |
| `audit-sebelum-sesudah.txt`, `desktopdiff-keluaran.txt`, `lock-keluaran.txt` | ringkasan keluaran audit pemilik (versi parametris), `desktopdiff`, dan skenario layar terkunci 60 detik; alatnya di luar repo (lihat dokumen bagian 16.1). |

Catatan: `app.css` memasang `scroll-behavior: smooth`. Tangkapan layar yang diambil tepat setelah `window.scrollTo` dapat memotret header `sticky` bergeser sekitar 11 px di tengah animasi gulir halus; gulir dengan `behavior: 'instant'` (probe `e2e.cjs` sudah begitu) atau tunggu animasi selesai sebelum memotret.
