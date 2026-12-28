# Harness "Rapi-rapi: sisa audit L-16"

**Hanya untuk developer**, tidak ikut deploy. Bukti Chromium yang dapat diulang untuk `docs/paket-e/RAPI-RAPI-SISA-AUDIT-L16.md` (butir K1-K6, A1-A6, B1). Bukan tes PHPUnit (tes PHP-nya ada di `tests/Feature/Kelas/` dan `tests/Feature/Mobile/`, awalan `RapiRapi`). Jalankan **hanya** terhadap server uji LOKAL dengan database SEMENTARA (`APP_ENV=local`); **jangan pernah diarahkan ke produksi**. Kata sandi akun uji dibaca dari `SANDI_UJI` di lingkungan dan tidak pernah disimpan di repo.

| Berkas | Fungsi |
|---|---|
| `e2e.cjs` | Asersi Playwright per kelompok (K6, K1, K2, K3, K4, K5, A1-A6, B1, PX). Keluaran `LULUS`/`GAGAL`/`LEWAT`/`INFO` dan `RINGKASAN: N lulus, M gagal, K dilewati`; kode keluar 0 bila semua lulus, 1 bila ada gagal, 2 bila crash. Baris `INFO ... SEBELUM` mencetak angka pembanding dari server dasar (tidak dinilai) |
| `seed-rapi-rapi.php` | Data tambahan: pelajaran Teks dan artikel Pusat Bantuan masing-masing dengan TIGA gambar (A4), kepemilikan kursus per instruktur, superadmin sungguhan, dan satu admin biasa. Gambar dibuat lewat GD saat seed (tanpa berkas biner di repo). Idempoten; memulihkan isi baris `rr-*` miliknya |
| `bukti.cjs` + `rakit-bukti.py` | Tangkapan layar SEBELUM/SESUDAH (HP 390x844 DPR 2, desktop 1440x900), lalu disandingkan menjadi JPEG kecil |
| `xdata-perilaku.cjs` | Uji perilaku objek `x-data` Pre/Post-Test (K1-K3) dengan Node saja, tanpa peramban dan tanpa DB (`--mutan` menguji kepekaan) |

## Persiapan (DB uji sementara, bukan produksi)

```bash
export DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=lms_rr_bukti DB_USERNAME=lms DB_PASSWORD=lms \
       APP_ENV=local SESSION_DRIVER=file CACHE_STORE=file QUEUE_CONNECTION=sync
export SANDI_UJI="$(openssl rand -hex 12)" SEED_USER_PASSWORD="$SANDI_UJI"      # acak, tidak disimpan di repo
php artisan migrate:fresh --force && php artisan db:seed --force
php docs/paket-e/harness-l16a/seed-l16a.php . --urls=/tmp/l16a-urls.json        # persona peserta (david, eve, student1, ...) dan daftar alamat
php docs/paket-e/harness-rapi-rapi/seed-rapi-rapi.php                           # data tambahan harness ini
```

**Jangan** menjalankan `seed-l16d.php` pada DB yang sama: ia menambah akun yang bukan akun demo, lalu `SeedGuard` menolak `seed-l16a.php --reset` yang dipakai harness ini untuk mengatur ulang peserta setiap kali (guard itu sengaja tanpa jalan pintas). Karena itu "admin biasa" di sini adalah akun demo `mike@trilogika.id` yang dijadikan admin oleh `seed-rapi-rapi.php` (`AKUN_ADMIN` untuk mengganti).

Server uji (satu per versi, DB dan storage YANG SAMA; kunci Midtrans PALSU supaya banner galat konfigurasi pembayaran tidak menutupi layar pertama):

```bash
export LARAVEL_STORAGE_PATH=/tmp/rr-storage        # kerangka: framework/{cache/data,sessions,views,testing}, logs, app/{public,private}
export MIDTRANS_SERVER_KEY=SB-Mid-server-uji MIDTRANS_CLIENT_KEY=SB-Mid-client-uji MIDTRANS_IS_PRODUCTION=false
(cd public && PHP_CLI_SERVER_WORKERS=6 php -d variables_order=EGPCS -S 127.0.0.1:8278 \
    ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php &)       # SESUDAH = worktree ini
# SEBELUM = salinan dasar: git archive aed5efe | tar -x -C /tmp/rr-sebelum; vendor dan node_modules ditautkan (cp -al) dari worktree; .env disalin
# lalu server yang sama pada port lain (mis. 8270) dengan DB dan storage YANG SAMA.
# Berkas statis /storage/* (gambar artikel uji) perlu router yang menyajikan disk publik; alat router.php milik tahap bukti melakukannya tanpa symlink.
```

## Menjalankan

```bash
cd docs/paket-e/harness-rapi-rapi
export URLS=/tmp/l16a-urls.json            # keluaran seed-l16a.php --urls
export BASE_SEBELUM=http://127.0.0.1:8270  # opsional: kolom SEBELUM dan kelompok PX
export STORAGE_UJI=/tmp/rr-storage         # opsional: K4 (hitung berkas di app/private/lesson_submissions)
export BASE_BANNER=http://127.0.0.1:8271   # opsional: SESUDAH TANPA kunci Midtrans (banner tampil) untuk A2
node e2e.cjs http://127.0.0.1:8278                        # semua kelompok (PX hanya bila BASE_SEBELUM diisi)
SUITE=K1,K2 node e2e.cjs http://127.0.0.1:8278            # sebagian
KELUARAN=/tmp/rr-px SUITE=PX PX_FILTER='tugas-harian-modal' BASE_SEBELUM=... node e2e.cjs http://127.0.0.1:8278
node bukti.cjs http://127.0.0.1:8278 /tmp/rr-png && python3 rakit-bukti.py /tmp/rr-png /tmp/rr-jpeg
node xdata-perilaku.cjs --mutan                           # tanpa server
```

Harness memanggil `seed-l16a.php --reset=<email>` (php) dari proses ini, jadi lingkungan `DB_*` dan `APP_ENV=local` harus sama dengan server. Prasyarat: Node dengan `playwright` dan Chromium (`require('playwright')` harus bisa dimuat, mis. lewat `NODE_PATH`), `.cjs` karena `package.json` repo bertipe module, `python3` + Pillow + numpy (PX dan `rakit-bukti.py`), dan `node_modules` terpasang (CDN lama di server SEBELUM dijawab dari `trix` dan `sortablejs` di sana).

## Cakupan

| Kelompok | Yang dibuktikan (angka dicetak) |
|---|---|
| K6 | `<html lang="id">` pada beranda, `/about`, `/courses`, Pusat Bantuan, validasi sertifikat (semua memakai layout symposium), login, register, dasbor peserta (layout user), dasbor admin; kolom SEBELUM: `en` pada layout symposium |
| K1 | Post-Test dan Pre-Test di jaringan 3000 ms (`/livewire/update` ditahan): "n/N terjawab" (bar waktu) dan "x/y soal dijawab" (bar kirim) berubah <= 200 ms (SEBELUM: ~3130 ms); S1 dua ketukan soal berbeda (hitungan tidak turun), S2 ganti jawaban soal yang sama (dihitung sekali), S3 server membalas 500 (kembali ke angka server), S5 ketukan tepat saat poll tertahan (balasan basi tidak memundurkan); kuis tidak berubah |
| K2 | teks dialog kirim yang SEBENARNYA (`confirm()` ditangkap): saat waktu ada, saat klien 0 detik (tanpa "Selama waktu masih ada", memuat "Waktu sudah habis" dan peringatan), dan saat semua terjawab; peringatan "1 kali" (Pre) / "tidak dapat diubah" (Post) di semua cabang |
| K3 | `aria-pressed` menjadi `true` <= 200 ms sesudah ketukan (SEBELUM ~3130 ms), setiap pilihan punya `true`/`false`, jumlah `true` = jumlah terjawab |
| K4 | kirim tugas harian 3 kali lewat peramban: tepat 1 berkas baru di disk privat (SEBELUM: 3); berkas peserta lain tidak tersentuh |
| K5 | kanvas viewer PDF zoom 100/200/300%: 390x844 DPR 3 sentuh 15,99 -> 9,00 juta piksel; 360x640 DPR 2 dan desktop 1440x900 (12,05 juta) tidak berubah |
| A1 | `min-width` pembungkus judul kursus `0px` di 1440/1280/1024/360 (SEBELUM `auto` di desktop) |
| A2 | lebar isi admin 360: 304 -> 328; 320: 264 -> 288; 390: 334 -> 358; 1440 (1128) dan 1024 (712) tetap; banner Midtrans sejajar (dengan `BASE_BANNER`) |
| A3 | Tab sungguhan ke baris pelajaran: opasitas Pratinjau/Ubah/Hapus 0,0,0 -> 1,1,1 (1440 dan 1024), blur kembali 0; tombol hapus gambar di modal Kurikulum dan Artikel Bantuan |
| A4 | tombol hapus gambar 24 -> 44 px di 320/360/390/640x360, menutup 9% gambar 80 px, 100% titik lingkaran terjangkau, tanpa irisan label, tanpa gulir mendatar; desktop tetap 24; di irisan dengan bilah Simpan/Batal ketukan tetap milik bilah |
| A5 | `<form>` `display: block` membungkus kotak info; jarak info -> isian 24 (SEBELUM 0), isian -> isian 16, isian -> bilah 16; klik "Unduh Hasil Tugas" hanya `downloadFile`; per peran: instruktur pemilik dan admin 200, instruktur lain 403 |
| A6 | Hitung Ulang 61x44 di 360/320 (SEBELUM 37x32), desktop 74x16; instruktur pemilik masih melihatnya |
| B1 | nol permintaan ke unpkg/jsdelivr, dua aset `admin-editor-*` dari origin sendiri, `window.Sortable`/`window.Trix`, Sortable terpasang di semua daftar; seret mouse (urutan berubah dan tersimpan), seret sentuh (geser dari handle menggulir, tahan 300 ms lalu seret mengubah urutan), modul ditahan 3000 ms, Trix tampil/mengetik/disimpan (pelajaran dan artikel), situs publik dan kelas tidak memuat bundel admin |
| PX | 35 halaman x 3 ukuran desktop (1440x900, 1280x800, 1024x768) x peran (superadmin, admin, instruktur pemilik, instruktur lain, publik, peserta), SEBELUM vs SESUDAH (`harness-l16c/pixdiff.py`): asersi = tidak ada selisih > 1 tingkat per kanal; angka pada toleransi 0 dicetak terpisah (derau render 1 tingkat pada beberapa piksel tidak deterministik, lihat dokumen bagian 8); layout admin mengunci tinggi, jadi viewport dibesarkan sampai isi `<main>` muat; timer Pre/Post-Test disembunyikan (`visibility`) |

## Yang tidak dapat dibuktikan di sandbox (unverified)

Safari iOS dan Chrome Android nyata (dialog `confirm()`, sentuh Sortable, `aria-pressed` oleh pembaca layar); HP fisik; papan ketik virtual (tombol Simpan modal, S3 sengaja tidak dikerjakan); VoiceOver/TalkBack; jaringan lambat nyata (di sini `page.route` menahan balasan); memori nyata HP RAM kecil (K5 diukur sebagai ukuran kanvas); byte CDN asli (unpkg dan jsdelivr tidak terjangkau dari sandbox: server SEBELUM menjawab dari berkas npm versi sama); dialog `confirm()` asli di tangkapan layar (headless hanya memberi teksnya, dicatat di `dialog-k2.json`).

## Bukti yang disimpan

`docs/paket-e/bukti-rapi-rapi/`: `e2e-keluaran.txt` (putaran akhir: 99 lulus, 0 gagal), `e2e-keluaran-putaran1.txt`, `piksel-desktop.txt`, `tes-keluaran.txt`, `xdata-perilaku-keluaran.txt`, `dialog-k2.json`, dan delapan JPEG SEBELUM | SESUDAH. Ringkasan, keputusan, usulan, dan checklist rilis: `docs/paket-e/RAPI-RAPI-SISA-AUDIT-L16.md`.
