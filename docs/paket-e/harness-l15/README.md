# Harness uji L-15 (admin tahu video mana yang tayang sebagai pratinjau)

**Hanya untuk developer**, tidak ikut deploy. Bukti Chromium yang dapat diulang untuk L-15. Bukan tes PHPUnit (tes PHP-nya: `tests/Feature/ProgramPreviewSourceTest.php`, `CourseCurriculumPratinjauTest.php`, `CourseProgramContentPratinjauTest.php`). Dijalankan tangan terhadap server uji dengan database SEMENTARA; **jangan pernah diarahkan ke database nyata**.

Tidak ada kata sandi di repo: `seed.php` dan `e2e.cjs` membaca kata sandi uji dari lingkungan `SANDI_UJI` (acak, minimal 12 karakter, buat sendiri). Semua host luar dipalsukan atau diblokir lewat `page.route` (Sortable dan Trix di CDN = stub kosong, gambar YouTube = PNG 1x1, font dan host lain diblokir), jadi harness tidak menghubungi YouTube, Google, Meta, maupun CDN.

| Berkas | Fungsi |
|---|---|
| `seed.php` | mengisi DB uji: akun `admin@`, `pemilik@`, `lain@`, `peserta@l15.test` dan kursus `h15-*` (K1 perkenalan kosong + satu pratinjau, K2 perkenalan terisi, K3 dua pratinjau, K4 pratinjau PDF saja, K5 perkenalan tidak sah, RP skenario laporan pemilik, KD draf, KX milik instruktur lain). Menolak jalan bila `APP_ENV=production`, `SANDI_UJI` pendek, atau nama DB tidak memuat `l15`/`test`. Menulis peta kursus ke `$PETA` |
| `e2e.cjs` | asersi Playwright (66 untuk bagian admin). Keluar kode 0 bila semua lulus, 1 bila ada yang gagal, 2 bila skrip crash; mencetak `RINGKASAN: N lulus, M gagal` |

## Menjalankan (dari root repo; DB uji lokal, BUKAN produksi)

```bash
mysql -uroot -e "CREATE DATABASE lms_l15_e2e CHARACTER SET utf8mb4; GRANT ALL ON lms_l15_e2e.* TO 'lms'@'127.0.0.1';"
export DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=lms_l15_e2e DB_USERNAME=lms DB_PASSWORD=lms \
       SESSION_DRIVER=file CACHE_STORE=file QUEUE_CONNECTION=sync APP_ENV=local \
       SANDI_UJI="$(openssl rand -hex 12)" PETA=/tmp/harness-l15-courses.json
php artisan migrate --force && php artisan storage:link && php docs/paket-e/harness-l15/seed.php

cd public && PHP_CLI_SERVER_WORKERS=6 php -d variables_order=EGPCS -S 127.0.0.1:8000 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php &
cd ../docs/paket-e/harness-l15 && node e2e.cjs http://127.0.0.1:8000      # BASE juga bisa lewat variabel lingkungan BASE
```

Pakai nilai `SANDI_UJI` dan `PETA` yang SAMA saat menjalankan `seed.php` dan `e2e.cjs`. Opsional: `SHOTS=/tmp/bukti-l15` menyimpan tangkapan layar (kotak keterangan, modal, status isi program).

`php -S` memerlukan `PHP_CLI_SERVER_WORKERS` (Livewire memanggil banyak permintaan paralel) dan `-d variables_order=EGPCS` (agar `$_ENV` terisi). Kursus `h15-rp` DIUBAH oleh e2e (skenario laporan pemilik) dan `h15-k1` diubah lalu dikembalikan; jalankan ulang `seed.php` untuk memulihkan sebelum mengulang.

Prasyarat: Node dengan paket `playwright` dan Chromium terpasang (`require('playwright')` harus bisa dimuat dari direktori ini, mis. lewat `NODE_PATH`). Server harus memakai `public/build` yang sudah dibangun (`npm run build`) bila kelas Tailwind baru dipakai.

## Cakupan (kelompok asersi, bagian admin)

- **K** Kurikulum sebagai admin untuk K1 sampai K5 dan KD: tepat satu kotak keterangan; `data-sumber` (`pelajaran`, `perkenalan`, `kosong`); teks persis menurut instruksi; lencana "Tayang di halaman program" hanya di pelajaran yang benar (dicari lewat baris pelajarannya); **kotak SAMA dengan video yang benar-benar tayang di halaman publik** (ID video dibaca dari tombol pemutar hero tanpa login); tautan "Lihat halaman program" (halaman publik, tab baru, `rel=noopener`) dan "Ubah Video perkenalan" (halaman isi program, `#pc-video`, dan benar-benar membuka kolom itu); catatan "terisi tetapi bukan tautan YouTube yang sah" (K5); kursus draf tanpa tautan (halaman publiknya 404) dengan catatan; tanpa galat JavaScript.
- **M** modal pelajaran: peringatan kuning (teks persis, latar amber) hanya terlihat saat saklar "Izinkan Pratinjau Gratis" menyala (mati lalu menyala lagi), tidak ada bila URL perkenalan tidak sah; catatan abu-abu non-YouTube (PDF); catatan "pratinjau paling awal: ..." pada pelajaran yang kalah urutan dan tidak pada pelajaran yang sedang tayang.
- **T** pembaruan tanpa muat ulang halaman: penanda `window.__sentinel` dan hitungan navigasi bertahan setelah simpan; kotak dan lencana berubah seketika; halaman publik ikut berubah.
- **P** halaman isi program: status `terisi`, `kosong`, `tidak-sah` dengan kalimat persis; teks bantu baru ("video pratinjau di halaman program"), bukan "kartu beli"; mengisi dan mengosongkan kolom lalu menyimpan memperbarui status tanpa muat ulang dan mengubah video di halaman publik.
- **S** skenario laporan pemilik (tabel instruksi bagian 1) langkah demi langkah lewat antarmuka, tiap langkah dibandingkan dengan halaman publik; langkah 6 (pratinjau dimatikan, perkenalan masih terisi) kini terbaca di Kurikulum sebagai sumber Video perkenalan.
- **W** kewenangan L-13: instruktur pemilik melihat kotak tanpa tautan "Ubah Video perkenalan" dan halaman edit-nya tanpa bagian isi program; instruktur lain 403 di kursus orang lain dan 200 di kursusnya sendiri; peserta 403.

Bagian lain L-15 (sampul pratinjau yang dikecilkan, pemutar tanpa judul bertumpuk, tinggi flyer) dibuktikan oleh tahap berikutnya di berkas yang sama.

Keterbatasan: hanya Chromium; seret-lepas urutan pelajaran tidak diuji di peramban (Sortable di-stub; urut ulang dan hapus diuji lewat tes Livewire); tombol hapus bergantung pada dialog konfirmasi dan tidak dijalankan di sini.
