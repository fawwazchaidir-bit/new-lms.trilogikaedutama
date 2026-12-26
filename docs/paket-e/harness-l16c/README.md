# Harness L-16c (kerangka umum, gambar, formulir di HP)

**Hanya untuk developer**, tidak ikut deploy. Bukti Chromium yang dapat diulang untuk `docs/paket-e/L16C-KERANGKA-GAMBAR-FORMULIR-HP.md`. Bukan tes PHPUnit (tes PHP-nya ada di `tests/Feature/Mobile/`). Jalankan hanya terhadap server uji LOKAL dengan database SEMENTARA (`APP_ENV=local`); **jangan pernah diarahkan ke produksi**. Kata sandi akun uji dibaca dari `SANDI_UJI` di lingkungan dan tidak pernah disimpan di repo.

| Berkas | Fungsi |
|---|---|
| `e2e.cjs` | Asersi Playwright (keluaran `LULUS`/`GAGAL` dan `RINGKASAN: N lulus, M gagal`; kode 0 bila semua lulus, 1 bila ada gagal, 2 bila crash). Kelompok A: tinggi layar, preloader, isian 16 px, papan ketik, dashboard HP, nama aksesibel dan target sentuh, tautan About, identitas situs. Kelompok B (gambar responsif, validasi sertifikat) ditambahkan di PR yang sama |
| `shoot.cjs` | Tangkapan layar set halaman (halaman penuh, deterministik, menggulir dulu agar gambar `loading="lazy"` termuat) ke `<keluaran>/<ukuran>/<halaman>.png` |
| `pixdiff.py` | Pembanding piksel dua direktori tangkapan (Pillow + numpy): bukti desktop (>= 1024 px) tidak berubah |
| `make-icons.php` | Membuat `public/favicon.ico` (ICO berisi PNG 16/32/48) dan `public/apple-touch-icon.png` (180 px, opak) dengan GD dari `public/img/TE.png`. Deterministik; `--cek` hanya memeriksa. Hasilnya di-commit (produksi tanpa Node) |

Pemakaian ulang dari `docs/paket-e/harness-l16/`: `seed-l16.php` (data uji, mencetak `CERT <uuid>`) dan `audit-hp.cjs` (audit 360x640: `scrollWidth`, `clip`, `hs`, `<24`, `<44`, `inp<16`, `noname`).

## Menjalankan (dari root repo; DB uji lokal, BUKAN produksi)

```bash
mysql -uroot -e "CREATE DATABASE lms_l16c_e2e CHARACTER SET utf8mb4; GRANT ALL ON lms_l16c_e2e.* TO 'lms'@'127.0.0.1';"
export DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=lms_l16c_e2e DB_USERNAME=lms DB_PASSWORD=lms \
       SESSION_DRIVER=file CACHE_STORE=file QUEUE_CONNECTION=sync APP_ENV=local
export SANDI_UJI="$(openssl rand -hex 12)"           # acak, tidak disimpan di repo
php artisan migrate --force && php artisan db:seed --force
php docs/paket-e/harness-l16/seed-l16.php            # mencetak "CERT <uuid>"; memasang SANDI_UJI untuk semua akun uji

# server uji (php -S tidak mengisi $_ENV: variables_order wajib EGPCS)
cd public && PHP_CLI_SERVER_WORKERS=6 php -d variables_order=EGPCS -S 127.0.0.1:8000 \
    ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php &
cd ../docs/paket-e/harness-l16c
CERT=<uuid> node e2e.cjs http://127.0.0.1:8000        # KELOMPOK=A untuk satu kelompok saja
```

Prasyarat: Node dengan paket `playwright` dan Chromium (`require('playwright')` harus bisa dimuat, mis. lewat `NODE_PATH`); `.cjs` karena `package.json` repo bertipe module. Akun uji: `student1@trilogika.id` dan `superadmin@trilogika.id` (dibuat seeder repo).

## Bukti desktop tidak berubah (sebelum/sesudah)

```bash
# SEBELUM: server dari commit dasar (git worktree/arsip dengan DB dan storage YANG SAMA), SESUDAH: server dari cabang ini
SANDI_UJI=... node shoot.cjs http://127.0.0.1:8001 /tmp/sebelum 1440x900,1280x800,1024x768
SANDI_UJI=... node shoot.cjs http://127.0.0.1:8000 /tmp/sesudah 1440x900,1280x800,1024x768
python3 pixdiff.py /tmp/sebelum /tmp/sesudah --diff-dir /tmp/selisih
```

Selisih yang WAJAR dan bukan akibat perubahan: angka acak `+x%` di Dashboard Admin (`rand()` di view) dan hitung mundur di halaman pembayaran (`Sisa waktu ...`). Selebihnya harus 0 piksel pada halaman tanpa gambar baru.

## Cakupan e2e kelompok A

- **A1** `h-screen supports-[height:100dvh]:h-[100dvh]`: nilai `height:100dvh` dan `100vh` di CSS hasil build ditukar (123 px dan 456 px) lewat `page.route`, lalu `getComputedStyle` dibaca: dvh harus menang di layout user, admin, dan app. (Chromium tanpa kepala tidak punya bilah dinamis sehingga vh = dvh; hanya urutan kaskade yang dapat dibuktikan di sini. Perilaku di Safari iOS dan Chrome Android: **unverified**.)
- **A2** preloader: gambar ditahan 6 dtk, preloader tetap hilang < 1,2 dtk; skrip aplikasi ditahan 4 dtk (DOMContentLoaded tertunda), preloader hilang paling lama 1,5 dtk + 0,6 dtk transisi; `pointer-events: none` saat memudar.
- **A3** `inp<16` = 0 di 320x568, 360x640, 390x844, 640x360 pada 11 halaman (publik, profil, admin); desktop 1024/1280/1440 tetap 14 px; 1023 px menjadi 16 px; kotak centang dikecualikan.
- **A4** papan ketik dan autocomplete (profil, daftar, token sah).
- **A5** dashboard: `#program-aktif` terlihat di layar pertama 360x640, 390x844, 640x360; seluruh isi ada; urutan visual; dari md ke atas tata letak lama.
- **A6** `noname` = 0 di 8 halaman (360 dan 1440); hamburger/lonceng/tutup sidebar 44 px; CTA dashboard 44 px; bilah atas desktop tidak bergeser.
- **A7** tautan About menuju `/about` dan dapat diklik.
- **A8** `favicon.ico` sah, `apple-touch-icon.png` 180x180, tepat satu ikon, apple-touch-icon, dan `theme-color` di setiap layout.
