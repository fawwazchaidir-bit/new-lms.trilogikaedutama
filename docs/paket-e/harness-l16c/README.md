# Harness L-16c (kerangka umum, gambar, formulir di HP)

**Hanya untuk developer**, tidak ikut deploy. Bukti Chromium yang dapat diulang untuk `docs/paket-e/L16C-KERANGKA-GAMBAR-FORMULIR-HP.md`. Bukan tes PHPUnit (tes PHP-nya ada di `tests/Feature/Mobile/`). Jalankan hanya terhadap server uji LOKAL dengan database SEMENTARA (`APP_ENV=local`); **jangan pernah diarahkan ke produksi**. Kata sandi akun uji dibaca dari `SANDI_UJI` di lingkungan dan tidak pernah disimpan di repo.

| Berkas | Fungsi |
|---|---|
| `e2e.cjs` | Asersi Playwright (keluaran `LULUS`/`GAGAL` dan `RINGKASAN: N lulus, M gagal`; kode 0 bila semua lulus, 1 bila ada gagal, 2 bila crash). Kelompok A: tinggi layar, preloader, isian 16 px, papan ketik, dashboard HP, nama aksesibel dan target sentuh, tautan About, identitas situs. Kelompok B: gambar responsif (nol unduhan gambar tersembunyi, bobot halaman, pilihan `srcset`, lazy, selisih piksel desktop) dan validasi sertifikat (PDF.js bundel, tajam di DPR 2 dan 3, malas, galat ramah, putar layar, formulir) |
| `make-webp.php` | Membuat 15 salinan WebP (640/960/1440 px; mutu 85) gambar hero beranda/tentang/masuk/daftar dan gambar tentang dengan GD. Idempoten (berkas yang isinya sama tidak ditulis ulang), skala terkali-alfa (RGB di bawah piksel transparan PNG hero berwarna hitam; skala biasa menimbulkan halo gelap), tidak pernah memperbesar, berkas asli tidak disentuh. `--cek` hanya memeriksa (tanpa GD): keluar 1 bila ada berkas hilang atau salah lebar. Hasilnya di-commit (produksi tanpa Node/GD) |
| `shoot.cjs` | Tangkapan layar set halaman (halaman penuh, deterministik, menggulir dulu agar gambar `loading="lazy"` termuat) ke `<keluaran>/<ukuran>/<halaman>.png` |
| `pixdiff.py` | Pembanding piksel dua direktori tangkapan (Pillow + numpy): bukti desktop (>= 1024 px) tidak berubah. Melaporkan piksel beda (`--tol`), persen, kotak selisih, dan MAD (rata-rata selisih kanal RGB, 0-255) |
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
CERT=<uuid> node e2e.cjs http://127.0.0.1:8000        # KELOMPOK=A atau KELOMPOK=B untuk satu kelompok saja
# selisih piksel desktop (B4) butuh server DASAR (komit 9cdaef5 dari arsip git) pada DB dan storage YANG SAMA:
BASE_SEBELUM=http://127.0.0.1:8001 CERT=<uuid> node e2e.cjs http://127.0.0.1:8000
# bobot dan pilihan srcset (B1, B2) dihitung di server ini; APP_DEBUG=true memuat livewire.js 350 KB (produksi: livewire.min.js 149 KB)
php docs/paket-e/harness-l16c/make-webp.php --cek     # salinan WebP ada dan berlebar benar (tanpa GD)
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
- **A2** preloader: gambar ditahan 6 dtk, preloader tetap hilang < 1,2 dtk; skrip aplikasi ditahan 4 dtk (DOMContentLoaded tertunda), preloader hilang paling lama 1,5 dtk + 0,6 dtk transisi, di layout user DAN admin; `pointer-events: none` saat memudar.
- **A3** `inp<16` = 0 di 320x568, 360x640, 390x844, 640x360 pada 11 halaman (publik, profil, admin); desktop 1024/1280/1440 tetap 14 px; 1023 px menjadi 16 px; kotak centang dikecualikan.
- **A4** papan ketik dan autocomplete (profil, daftar, token sah).
- **A5** dashboard: `#program-aktif` dimulai di dalam layar pertama portrait; tombol kartu ringkas "Kelas prioritas" ("Lanjutkan kelas", 44 px) TERLIHAT PENUH di 320x568, 360x640, 390x844 dan disembunyikan dari md ke atas; seluruh isi ada; urutan visual (sapaan, kartu ringkas, Program aktif, angka, tombol, selesai); dari md ke atas tata letak lama.
- **A6** `noname` = 0 di 8 halaman (360 dan 1440); hamburger/lonceng/tutup sidebar (peserta DAN admin) 44 px; CTA dashboard 44 px; `aria-expanded` Menu akun false -> true -> false; bilah atas desktop tidak bergeser.
- **A7** tautan About menuju `/about` dan dapat diklik.
- **A8** `favicon.ico` sah, `apple-touch-icon.png` 180x180, tepat satu ikon, apple-touch-icon, dan `theme-color` di setiap layout.

## Cakupan e2e kelompok B

- **B1** HP (360x640 dan 390x844, DPR 3): nol permintaan `hero1/hero2/hero22/hero3` (png, jpeg, webp) di beranda, tentang, masuk, daftar; bobot halaman < 900/900/350/350 KB (byte badan respons asal sendiri, tanpa font dan pihak ketiga); tidak ada PNG/JPEG > 150 KB; gambar bawah lipatan tentang berupa WebP; probe umum: tidak ada `<img>` TERSEMBUNYI yang tetap diunduh di 14 halaman (publik, peserta, admin).
- **B2** desktop dan tablet (1024x768, 1280x800, 1440x900 DPR 1 dan 2, 1920x1080): hero tampil sebagai WebP, hanya SATU kandidat diunduh, tipe `image/webp`, kandidat sesuai kebutuhan x DPR (smallest-fit; kandidat terbesar bila tak ada yang cukup); kebutuhan hero dihitung dari GEOMETRI tampil (sisi terpanjang kotak), bukan `naturalWidth`, supaya nilai `sizes` yang salah tidak lolos (mutan G8), berkas asli tidak diunduh; kotak hero tidak berubah (900x672, 900x900, kolom 672x852); `about1` memilih kandidat yang tepat di 360/390 (DPR 3), 768 (DPR 2), 1440.
- **B3** `loading="lazy"` + `width`/`height` pada gambar bawah lipatan; hero tidak lazy; tidak ada gambar yang gagal dimuat setelah digulir. (Chromium tanpa informasi jaringan memakai ambang lazy 3000 px, jadi "baru diminta saat didekati" di jaringan 4G nyata: **unverified**.)
- **B4** (butuh `BASE_SEBELUM`) selisih piksel desktop 1440/1280/1024 pada 10 halaman: halaman tanpa gambar baru harus 0 piksel; halaman bergambar baru: piksel > 16/255 beda <= 0,2% dan MAD <= 1 (galat pengodean WebP, bukan perubahan tata letak).
- **B5** validasi sertifikat: kanvas berisi, bitmap = lebar CSS x min(DPR, 3) di DPR 3, 2, dan 1; nol permintaan CDN; PDF.js dan worker dari `/build/assets`; tanpa galat JS; diputar ke lanskap dirender ulang; hasil nomor dan formulir kosong TIDAK mengunduh PDF.js (malas); lewat formulir (UUID diketik); PDF gagal -> pesan ramah + "Coba lagi" >= 44 px, lalu berhasil setelah pemblokiran dicabut; entri Vite gagal dimuat -> pesan "Muat ulang halaman" (bukan spinner abadi); noname 0 dan enam tombol bagikan 44x44 di 320/360/390 tanpa halaman melebar.
- **B6** regresi viewer PDF kelas (jalankan sendiri dengan `KELOMPOK=B6`): `pdf-viewer.js` tidak diubah, tetapi PDF.js-nya kini di chunk bersama dengan validasi sertifikat. Di 390x844 (DPR 3) dan 1440x900: halaman 1 dirender (bitmap = CSS x min(DPR,3), berisi teks), `pdf-viewer`, chunk bersama, dan worker datang dari `/build/assets` tanpa CDN, "Next" memindahkan halaman, tanpa galat JS.

Catatan teknis: pemantau jaringan membatasi `response.body()` 4 detik, karena peramban membatalkan aliran PDF kelas yang diminta bertahap oleh PDF.js dan `body()` dapat menggantung untuk respons yang dibatalkan.

## Keluaran terlampir dan bukti sebelum/sesudah

`docs/paket-e/bukti-l16c/e2e-keluaran.txt` adalah keluaran `e2e.cjs` (kelompok A dan B, dengan `BASE_SEBELUM`) terhadap komit `1d9be47`: **274 lulus, 0 gagal**. Dibuat dengan
`... node e2e.cjs http://127.0.0.1:8000 2>&1 | sed -e 's/[[:space:]]*$//'` (spasi akhir baris dibuang supaya `git diff --check` bersih) dan diberi empat baris keterangan di awal.
Pada tiap putaran B4 menulis 60 PNG ke `/tmp/l16c-px-*` dan tidak menghapusnya: hapus sendiri sesudah dipakai.

Bukti sebelum/sesudah lainnya (audit 41 halaman x 5 ukuran, bobot per jenis, preloader dengan gambar ditahan, probe validasi sertifikat, Lighthouse berselang-seling, tangkapan layar gabungan JPEG)
dibuat dengan alat sementara di luar repo pada server dasar (`git archive 9cdaef5`, port berbeda) dan server cabang ini yang memakai DB dan storage YANG SAMA; ringkasannya ada di
`docs/paket-e/bukti-l16c/` (`a-angka.md`, `b-angka.md`, `audit-ringkas.json`, `*.jpg`). Rumus kolom audit (`clip`, `hs`, `<24`, `<44`, `inp<16`, `noname`) sama dengan `docs/paket-e/harness-l16/audit-hp.cjs`.
