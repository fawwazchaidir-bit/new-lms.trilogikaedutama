# Harness L-16d (panel admin dan instruktur nyaman di HP)

**Hanya untuk developer**, tidak ikut deploy. Bukti Chromium yang dapat diulang untuk `docs/paket-e/L16D-PANEL-ADMIN-HP.md`. Bukan tes PHPUnit (tes PHP-nya ada di `tests/Feature/Mobile/`). Jalankan hanya terhadap server uji LOKAL dengan database SEMENTARA (`APP_ENV=local`); **jangan pernah diarahkan ke produksi**. Kata sandi akun uji dibaca dari `SANDI_UJI` di lingkungan dan tidak pernah disimpan di repo. `e2e.cjs` menyentuh data hanya satu kali: menyeret pelajaran di Kurikulum (uji Sortable), lalu memulihkan urutannya lewat aksi Livewire yang sama (`updateLessonOrder`), juga bila uji gagal di tengah jalan.

| Berkas | Fungsi |
|---|---|
| `e2e.cjs` | Asersi Playwright (keluaran `LULUS`/`GAGAL`/`LEWAT` dan `RINGKASAN: N lulus, M gagal`; kode 0 bila semua lulus, 1 bila ada gagal, 2 bila crash). Kelompok A (hover-none, kepala halaman, tab, tabel bergulir, handle seret, modal) dan kelompok B (kartu pengganti tabel dan kontrol Post/Pre-Test): lihat di bawah. `KELOMPOK=A`, `KELOMPOK=B`, atau bawaan `A,B` |
| `seed-l16d.php` | Data uji untuk kelompok B (dan pemeriksaan manual panel): akun per peran (superadmin sungguhan, admin, dua instruktur pemilik kursus berbeda, peserta, akun nonaktif), 37 peserta, 42 transaksi (pending/paid/expired/failed, promo, perlu tinjauan), 90 pendaftaran, 38 tugas harian, 22 tugas akhir, nilai, Pre/Post-Test 12 soal. Menolak jalan di luar `APP_ENV=local` atau tanpa `SANDI_UJI`; idempoten. Jalankan SESUDAH `migrate`, `db:seed`, dan `seed-l16.php` pada DB uji sementara |

Pemakaian ulang dari `docs/paket-e/harness-l16/` (`seed-l16.php`, data uji) dan `docs/paket-e/harness-l16c/pixdiff.py` (pembanding piksel, dipanggil A9).

## Menjalankan (dari root repo; DB uji lokal, BUKAN produksi)

```bash
export DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=lms_l16d_e2e DB_USERNAME=lms DB_PASSWORD=lms \
       SESSION_DRIVER=file CACHE_STORE=file QUEUE_CONNECTION=sync APP_ENV=local
export SANDI_UJI="$(openssl rand -hex 12)"           # acak, tidak disimpan di repo
php artisan migrate --force && php artisan db:seed --force && php docs/paket-e/harness-l16/seed-l16.php
# akun yang dipakai (bawaan seeder): superadmin@, admin@, instructor@ (pemilik kursus uji), sarah@ (instruktur lain) @trilogika.id;
# ganti lewat AKUN_SUPERADMIN, AKUN_ADMIN, AKUN_INSTRUKTUR, AKUN_INSTRUKTUR_LAIN. Peran superadmin sungguhan (admin + superadmin)
# dibuat lewat PengelolaAkun::jadikanSuperadmin; seeder repo hanya memberi peran admin.

php docs/paket-e/harness-l16d/seed-l16d.php      # data uji panel (kelompok B butuh transaksi, pengguna, pendaftaran, dan kiriman tugas)
# kunci Midtrans PALSU lokal supaya banner galat konfigurasi pembayaran (hanya untuk admin) tidak menutupi layar pertama HP
export MIDTRANS_SERVER_KEY=SB-Mid-server-uji MIDTRANS_CLIENT_KEY=SB-Mid-client-uji MIDTRANS_IS_PRODUCTION=false
cd public && PHP_CLI_SERVER_WORKERS=6 php -d variables_order=EGPCS -S 127.0.0.1:8000 \
    ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php &
cd ../docs/paket-e/harness-l16d
node e2e.cjs http://127.0.0.1:8000                    # tanpa SORTABLE: uji seret dilewati ("unverified")

# SortableJS ASLI (CDN jsdelivr tidak terjangkau dari sandbox): ambil dari registri npm, jawabkan lewat page.route.
# Ini BUKAN CDN dan BUKAN perangkat nyata; seret di iOS Safari dan Chrome Android tetap unverified.
(cd /tmp && npm pack sortablejs@1.15.0 && tar xzf sortablejs-1.15.0.tgz -C /tmp)   # => /tmp/package/Sortable.min.js
SORTABLE=/tmp/package/Sortable.min.js node e2e.cjs http://127.0.0.1:8000

# kelompok A saja / B saja:  KELOMPOK=A node e2e.cjs http://127.0.0.1:8000   |   KELOMPOK=B node e2e.cjs http://127.0.0.1:8000
# selisih piksel desktop (A9, B7) dan kewenangan identik (B8) butuh server DASAR (498df0c dari arsip git) pada DB dan storage YANG SAMA:
BASE_SEBELUM=http://127.0.0.1:8001 SORTABLE=... node e2e.cjs http://127.0.0.1:8000
```

Server DASAR untuk A9, B7, B8: `git archive 498df0c | tar -x -C <direktori>`, `vendor` dan `node_modules` disalin/ditautkan dari worktree, lalu `php -S` pada port lain dengan DB dan storage YANG SAMA (aplikasi dasar hanya dibaca; tidak ada penulisan data).

Prasyarat: Node dengan paket `playwright` dan Chromium (`require('playwright')` harus bisa dimuat, mis. lewat `NODE_PATH`); `.cjs` karena `package.json` repo bertipe module; `python3` + Pillow + numpy untuk A9.

## Cakupan e2e kelompok A

- **A0** kode respons per peran tidak berubah (17 kombinasi tamu / instruktur pemilik / instruktur lain / admin / superadmin x rute Kurikulum, Nilai, Edit Kursus, Pengguna, Transaksi, Promo, Artikel Bantuan).
- **A1** T13: di konteks sentuh (`isMobile` + `hasTouch`; `(hover: none)` = true) pada 320x568, 360x640, 390x844, 640x360 semua tombol Pratinjau/Ubah/Hapus pelajaran (45 per kursus uji) berasasi opasitas 1, >= 44 px, di dalam layar; ketukan nyata pada Hapus memicu `wire:confirm` (dibatalkan, pelajaran tidak terhapus), pada Ubah membuka modal; Pratinjau menuju kelas di tab baru. Desktop 1440 (mouse, `(hover: none)` = false): opasitas 0 sebelum hover, 1 sesudah baris di-hover.
- **A2** kepala Kurikulum, Edit Kursus, Nilai: `flex-direction: column` di 360 dan 640, `row` di 1024 dan 1440; tidak ada tombol melewati layar di bawah lg.
- **A3** tab Edit Kursus (empat nilai `?tab=`) di 320, 360, 640: nav `overflow-x: auto`, bisa digulir, tepat satu `aria-current="page"` (tab yang benar), tab aktif tampak penuh, `<main>` tidak ikut tergulir; ketukan pada tab di luar layar berpindah halaman; desktop: nav tidak bergulir.
- **A4** tabel Nilai di 320, 360, 640: di dalam `div.overflow-x-auto`, bisa digulir, setelah digulir ke ujung kolom Grade, Status, Aksi dan tombol Hitung Ulang masuk ke wadah.
- **A5** kolom pertama tujuh tabel (Nilai, Kursus, Promo, Outbox FMS, In-House, Artikel Bantuan, Dasbor) `position: sticky` di 360 dan tetap di tepi kiri wadah setelah digulir 240 px, lebarnya <= 60% wadah; `static` di 1440. Sesudah tindak lanjut (Bagian C): untuk Nilai, Kursus, Artikel Bantuan, dan Dasbor tidak ada judul/nama/email kolom pertama yang berelipsis SATU baris (membungkus dua baris).
- **A6** SortableJS (butuh `SORTABLE`): opsi terpasang (handle, `delay: 150`, `delayOnTouchOnly`, `touchStartThreshold: 5`); handle 44 px; geser vertikal LANGSUNG dari handle menggulir halaman >= 50 px dan urutan tidak berubah (sentuh CDP `Input.dispatchTouchEvent`); geser dari badan baris sama; menahan 300 ms lalu menyeret mengubah urutan; urutan dipulihkan; desktop (mouse) handle tetap 32 px dan seret langsung tanpa penundaan.
- **A7** modal (16 pembuka x 3 ukuran: 360x640, 320x568, 640x360): `.modal-hp` selebar layar (`left = 0`, `width = innerWidth`), `top >= 0` dan `bottom <= innerHeight`, bilah `.modal-hp-foot` `position: sticky` dan terlihat penuh TANPA menggulir, tanpa gulir mendatar (baris opsi soal ditinjau di kelompok B/T15), tombol di bilah (Simpan/Batal/Tutup) >= 44 px; di 1440 panel tidak selebar layar dan bilah tidak sticky. Sesudah tindak lanjut (Bagian C) daftar modal juga memuat Tugas Akhir rute mandiri dan Kelola Pertanyaan (soal dan impor; URL kuis ditemukan dari baris pelajaran Kurikulum).
- **A8** audit halaman (4 ukuran HP x 17 halaman x peran yang melihatnya): status 200, `scrollWidth <= lebar`, `clip = 0`, isian < 16 px = 0, tanpa galat JS baru. Rumus `clip`/`inp<16` mengikuti `docs/paket-e/harness-l16/audit-hp.cjs` dengan SATU penyempurnaan yang dinyatakan: elemen yang terpotong OLEH leluhurnya di dalam layar (elipsis `truncate`, `overflow-hidden`) tidak dihitung sebagai terpotong di tepi layar (di Dasbor judul kursus sengaja dipotong dengan elipsis); `<main>` admin tidak dianggap pemotong karena dialah yang memotong diam-diam isi yang melebihi layar.
- **A9** (butuh `BASE_SEBELUM`) desktop >= 1024 tidak berubah: tangkapan layar 1440x900, 1280x800, 1024x768 untuk 14 halaman panel (isi penuh: layout admin mengunci tinggi, jadi viewport dibesarkan sampai tinggi `<main>` muat) sebelum vs sesudah, toleransi 8 tingkat per kanal.

## Cakupan e2e kelompok B (butuh data dari `seed-l16d.php`; akun peserta `student1@trilogika.id`, ganti lewat `AKUN_PESERTA`)

- **B0** kode respons per peran tidak berubah: tiga halaman admin-saja (Transaksi, Pengguna, Pendaftaran Manual) dan tiga halaman kursus (Tugas Harian, Tugas Akhir di tab dan rute mandiri) x superadmin, admin, instruktur pemilik, instruktur lain, peserta, tamu.
- **B1** kartu di bawah 1024 px dan tabel dari 1024 px: gaya terhitung baris data (`grid` / `table-row`), `thead` (`none` / tampak), `table` (`block` / `table`), tidak ada sel `display: none`, tidak ada `id` atau `wire:key` ganda, kartu di dalam layar; 5 halaman x peran yang melihatnya x 6 ukuran (320x568, 360x640, 390x844, 640x360, 1024x768, 1440x900). Tepat SATU kotak pencarian tampak per halaman (tidak ada tampilan kedua yang menggandakan isian).
- **B2** halaman berkartu di 4 ukuran HP: status 200, `scrollWidth` <= lebar, `clip` = 0, isian >= 16 px, tanpa galat JS (rumus `UKUR` sama dengan A8).
- **B2b** (Bagian C) akun beremail 65 huruf dan bernama 60+ huruf tanpa spasi (id 52 dan 53 pada `seed-l16d.php`; jatuh di halaman 2+ daftar Pengguna sehingga B2 tidak mengukurnya) dicari lewat kotak pencarian di Pengguna, Pendaftaran Manual, dan Transaksi: kartu di dalam layar, tanpa gulir mendatar, `clip` = 0, kontrol >= 44 px di 4 ukuran HP.
- **B3** setiap tombol dan tautan di baris kartu >= 44 x 44 px dan di dalam layar (terjangkau tanpa gulir mendatar), 4 ukuran HP.
- **B4** ketukan sentuh nyata (360x640) TANPA mengubah data: Transaksi (Detail dan Ubah status membuka modal selebar layar dan ditutup; Hapus memicu `wire:confirm` yang dibatalkan, jumlah baris tetap; Sinkron tidak diketuk karena memanggil Midtrans), Pengguna (Ubah, Nonaktifkan dengan konfirmasi dibatalkan), Pendaftaran Manual (Ubah akses membuka editor sebaris tunggal, Batal menutupnya, Hapus dibatalkan), Tugas Harian dan Tugas Akhir (modal penilaian terbuka dan ditutup).
- **B5** per peran: admin biasa tanpa tombol Jadikan/Cabut superadmin dan tanpa tombol pada kartu akun admin/superadmin, superadmin punya tombol itu, kartu diri sendiri "Anda" tanpa tombol; nama siswa yang HANYA ada di kursus instruktur lain tidak ada di HTML instruktur pemilik; peran tanpa hak mendapat 403 dan HTML penolakan tidak memuat email peserta, kode transaksi, atau baris kartu.
- **B6** T15: Post-Test dan Pre-Test x instruktur pemilik dan superadmin x 4 ukuran HP: kontrol < 24 px = 0, tombol Edit/Hapus/Arsipkan/Pulihkan per soal >= 44 px, tanpa gulir mendatar, `clip` = 0; modal Tambah Soal selebar layar tanpa gulir mendatar di 320, 360, dan 640x360 dengan bulatan huruf 44x44; di 1440 tombol Edit tetap kecil.
- **B7** (butuh `BASE_SEBELUM`) desktop identik piksel: 14 halaman x peran (Transaksi, Pengguna, Pendaftaran Manual, Tugas Harian, Tugas Akhir, Post-Test, Pre-Test) dan 12 modal (Detail/Ubah Status Transaksi, Ubah/Tambah Pengguna, Nilai Tugas Harian/Akhir, Tambah/Impor/Edit Soal Post-Test dan Pre-Test) pada 1440x900, 1280x800, 1024x768, toleransi 8 tingkat per kanal.
- **B8** (butuh `BASE_SEBELUM`) kewenangan identik dengan sebelum: 8 halaman x 6 peran, HTML kedua server dibandingkan: kode respons, kumpulan aksi Livewire (`wire:click`), email, jumlah uang, dan id baris.

## Yang tidak dapat dibuktikan di sandbox (unverified)

Safari iOS dan HP fisik; seret SortableJS nyata di iOS dan Chrome Android (di sini: Chromium + SortableJS asli dari npm lewat `page.route`); papan ketik virtual yang menutup tombol Simpan modal (Chromium tanpa kepala tidak punya papan ketik virtual; yang dibuktikan hanya Simpan menempel di dasar panel); `100dvh` dinamis dengan bilah alamat (di Chromium tanpa kepala `100vh` = `100dvh`); pembaca layar; jaringan lambat.

## Bukti akhir terhadap HEAD (Bagian D dokumen L-16d)

Putaran penuh terakhir (dua server pada SATU basis data uji MariaDB: SEBELUM = `git archive 498df0c` pada port 8260, SESUDAH = worktree pada port 8268; storage sementara terpisah; `SORTABLE` = SortableJS 1.15.0 asli dari npm; `KELUARAN` menunjuk direktori sementara supaya `bukti-l16d/` tidak tertimpa):

```bash
cd docs/paket-e/harness-l16d
SORTABLE=/tmp/package/Sortable.min.js BASE_SEBELUM=http://127.0.0.1:8260 KELUARAN=/tmp/l16d-e2e node e2e.cjs http://127.0.0.1:8268
# keluaran yang disimpan: docs/paket-e/bukti-l16d/d-e2e-keluaran.txt  ->  RINGKASAN: 293 lulus, 0 gagal (A 148, B 145; tanpa dilewati)
```

Berkas `docs/paket-e/bukti-l16d/d-*` (angka audit 5 ukuran, selisih piksel desktop, kueri, matriks peran, modal, Lighthouse, tangkapan layar 390x844 dan 1440x900) dihasilkan alat ukur di luar repo (audit per halaman x peran x ukuran, tangkapan layar, hitung kueri dengan `DB::listen`, pembanding piksel); yang di repo hanya `e2e.cjs` dan `seed-l16d.php`. Cara kerja dan keterbatasannya dijelaskan di Bagian D dokumen.
