# Harness L-8 email (pratinjau dua email konfirmasi dan kwitansi)

**Hanya untuk developer**, tidak ikut deploy dan bukan tes PHPUnit (tes PHP-nya ada di `tests/Feature/Fms/EmailL8*Test.php`; satu tes, `EmailL8HarnessTest`, menjaga agar `render-l8.php` tidak membusuk). Bukti yang dapat diulang untuk `docs/paket-e/L8E-EMAIL-KONFIRMASI-KWITANSI-FMS.md`. Pratinjau (`render-l8.php`, `shots.cjs`, `gambar-diblokir.cjs`, `rakit-bukti.py`) tidak pernah mengirim email, tidak memakai jaringan, tidak menyentuh `.env`, DB, atau storage repo. Dua bagian di bawah (panel admin dan bukti perilaku `e2e-alur.sh`) memakai server dan DB uji SEMENTARA di mesin lokal dan tidak boleh diarahkan ke DB nyata.

| Berkas | Fungsi |
|---|---|
| `render-l8.php` | Mem-boot aplikasi repo dengan lingkungan sementara (`APP_ENV=testing`, `sqlite :memory:` TANPA satu tabel pun, `MAIL_MAILER=array`, storage sementara yang dihapus saat selesai), lalu merender empat surat contoh dari KODE REPO (layout, templat, Mailable) ke `<nama>.html`, `<nama>.txt`, dan `<nama>.eml` (pesan MIME akhir, memuat PDF tiruan; dapat dibuka di klien email lokal). Karena DB tanpa tabel, render gagal keras bila templat menyentuh DB. Data contoh dari `tests/Feature/Fms/Concerns/MembuatDataEmailL8.php` (perlu `vendor` hasil `composer install` biasa dengan autoload-dev). Ketiga PNG disalin ke `<keluaran>/img`. Opsi `--varian` menambah 16 surat UJI TEKANAN (`v-*.html`: email 48 dan 90 karakter, judul dan nama 108 huruf tanpa spasi, nomor kwitansi 19, 20, 22, dan 80 karakter, URL kelas panjang, paket 40 kelas, gabungan ekstrem; domain data rekaan `contoh.test`) |
| `shots.cjs` | Tangkapan layar Chromium: desktop 700x1000, HP 375x812 (DPR 2), mode gelap (`prefers-color-scheme: dark`). **Gagal (kode keluar 1)** bila ada tampilan yang meluap mendatar (`scrollWidth` melebihi lebar layar) atau gambar yang tidak termuat. Argumen ketiga `tanpa-style` menyimpan tangkapan HP 320 dan 375 px dengan blok `<style>` dibuang. Argumen ketiga `gerbang` (tinjauan ronde 2: RE-2, RE-4 sampai RE-6; putaran kedua R2E-5) mengganti tangkapan layar dengan GERBANG LEBAR: setiap `.html` (termasuk `v-*`) diukur pada lebar layar 320, 360, 375, 414, dan 700 px dalam empat keadaan klien (normal, blok `<style>` dibuang, mode gelap, gambar diblokir); gagal bila pada kombinasi mana pun `scrollWidth` melebihi lebar layar, ada elemen yang keluar dari tabel pembungkus `wadah`, atau ada kata pendek (<= 24 karakter, dipecah juga di tanda hubung dan garis miring) yang terputus antarbaris (pada keadaan tanpa `<style>` hanya kata di sel label yang wajib utuh; kata lain dilaporkan sebagai INFO), dengan elemen atau kata penyebabnya dicetak |
| `gambar-diblokir.cjs` | Simulasi klien yang memblokir gambar jarak jauh (semua PNG digagalkan); memeriksa nama lembaga dan judul tetap terbaca |
| `rakit-bukti.py` | Menyandingkan PNG menjadi lembar JPEG kecil untuk `docs/paket-e/bukti-l8-email/`: empat lembar (konfirmasi, kwitansi susulan, varian, data panjang dan tanpa style; yang terakhir hanya bila PNG uji tekanan ada) dan `gambar-diblokir.jpg` bila `gambar-diblokir-desktop.png` ada. Semua diperkecil ke 80 persen dan disimpan pada kualitas 42: lima berkas email 694.384 byte, seluruh isi folder (dengan tiga JPEG panel admin) 883.679 byte (<= 900.000). Hasilnya **identik byte demi byte** dengan yang dikomit (diperiksa ulang dengan `cmp` pada komit ini), jadi bukti dapat diulang dari kode repo |
| `probe-batas-unduhan.php` | Bukti batas unduhan GET PDF (tinjauan TSU-03 dan TSU-06) terhadap server `php -S` nyata dan handler cURL Guzzle nyata: nyalakan sendiri server tiruan FMS (berkas ini sebagai router), jalankan empat skenario (badan kecil, PDF 2 MiB sah, Content-Length 300 MB, 300 MB tanpa Content-Length) sebagai proses anak dengan `memory_limit=128M`, lalu matikan server yang ia mulai. Hasil yang benar: dua skenario pertama `ok`, dua terakhir `invalid` tanpa fatal memori. Tambahkan `strace -f -e trace=openat` di depan perintah untuk memeriksa berkas sementara. Hasilnya dicatat di `docs/paket-e/bukti-l8-email/batas-unduhan.txt`. Perintah: `php docs/paket-e/harness-l8/probe-batas-unduhan.php [port]` (butuh `APP_KEY`; tanpa database) |
| `buat-aset.py` | Membuat ulang tiga PNG di `public/img/email` dari `public/img/trilogika.png` milik repo (Pillow, tanpa jaringan). Hasilnya identik byte demi byte dengan yang dikomit; tidak perlu dijalankan saat rilis |
| `e2e-alur.sh`, `e2e-alur.php`, `e2e-fms-tiruan.php`, `e2e-smtp-sink.py` | Bukti PERILAKU alur penuh pada DB lokal uji (webhook, pelunasan, outbox, perintah cron, email SMTP sungguhan ke penangkap lokal, FMS tiruan bertanda tangan FMS1-HMAC). Bagian terpisah di bawah ("Bukti perilaku") |

## Menjalankan (dari root repo)

```bash
php docs/paket-e/harness-l8/render-l8.php /tmp/l8-html                        # HTML + teks + .eml; gambar dari ./img
node docs/paket-e/harness-l8/shots.cjs /tmp/l8-html /tmp/l8-png               # 12 tampilan (4 surat x 3); gagal bila meluap atau gambar rusak
php docs/paket-e/harness-l8/render-l8.php /tmp/l8-tekan --varian                # 4 surat contoh + 16 surat uji tekanan
node docs/paket-e/harness-l8/shots.cjs /tmp/l8-tekan /tmp/l8-tekan-png gerbang  # 20 surat x 5 lebar x 4 keadaan = 400 kombinasi; gagal bila ada yang meluap, elemen keluar dari wadah, atau kata pendek terputus
node docs/paket-e/harness-l8/gambar-diblokir.cjs /tmp/l8-html/pendaftaran-terkonfirmasi.html /tmp/l8-png/gambar-diblokir-desktop.png
# Lembar 'data panjang dan tanpa style' (opsional): PNG v-email-48 dan v-judul-108 dari shots.cjs bawaan, v-email-48 dari shots.cjs ... tanpa-style
node docs/paket-e/harness-l8/shots.cjs /tmp/l8-pilih /tmp/l8-png                 # /tmp/l8-pilih = v-email-48.html, v-judul-108.html, img/
node docs/paket-e/harness-l8/shots.cjs /tmp/l8-pilih /tmp/l8-png tanpa-style     # v-email-48-tanpa-style-320.png dan -375.png
python3 -I docs/paket-e/harness-l8/rakit-bukti.py /tmp/l8-png docs/paket-e/bukti-l8-email
```

Prasyarat: Node dengan `playwright` dan Chromium (berkas `.cjs` karena `package.json` repo bertipe module), Python 3 dengan Pillow. Font di Chromium Linux berbeda dari klien email nyata (nama `Segoe UI` dan `Roboto` jatuh ke font cadangan); pembungkusan baris di Gmail, Outlook, dan Apple Mail nyata **unverified**.

## Catatan

- Jangan menjalankan `vendor/bin/pint` pada seluruh `docs/` tanpa `--test`: banyak skrip harness lama tidak sesuai gaya Pint dan akan ikut tertulis ulang.
- Empat surat contoh: konfirmasi dengan lampiran (`pendaftaran-terkonfirmasi`), konfirmasi tanpa lampiran untuk akun baru dan nomor kwitansi belum ada (`...-tanpa-lampiran`), paket tiga kelas dengan tautan sosial dinyalakan hanya untuk pratinjau opsi `EMAIL_BRAND_SOSIAL=true` (`...-bundel`), dan kwitansi susulan (`kwitansi-susulan`).
- Berkas `.eml` berisi PDF tiruan (`%PDF-1.4` dan pengisi), bukan kwitansi sungguhan.

## Panel admin: "Email konfirmasi dan kwitansi" + "Kirim ulang email" (bagian backend, komit C7)

Dua berkas tambahan menguji **halaman rincian outbox FMS** di Chromium. Berbeda dari harness pratinjau di atas, yang ini memakai **server aplikasi uji dan database SEMENTARA** (jangan pernah diarahkan ke database nyata). Tombol hanya MENJADWALKAN: tidak ada email dan tidak ada permintaan ke FMS (semua nilai FMS palsu, host `.example.test`). Tes PHP-nya: `tests/Feature/Fms/FmsReceiptEmailAdminTest.php`.

| Berkas | Fungsi |
|---|---|
| `siapkan-panel-admin.php` | Mengisi DB uji: akun `admin@`, `instruktur@`, `peserta@`, dan pembeli bernama khas di `contoh.test`; satu kelas; empat transaksi lunas: **terkirim** (email gabungan sudah keluar), **gagal** (`FMS_403_IZIN`), **dilewati** (di atas Rp 5.000.000), dan **tanpa baris email**. Menolak jalan bila `APP_ENV=production`, `SANDI_UJI` pendek, nama DB tidak memuat `l8_`/`test`, atau sakelar FMS dan `FMS_RECEIPT_EMAIL_ENABLED` tidak menyala. Menulis peta akun dan id baris ke `$PETA` |
| `panel-admin.cjs` | 46 asersi Playwright: kotak dan tombol hanya di baris yang sah, label kiriman gabungan (satu email bersama PDF, tanpa klaim "tanpa lampiran"), tanpa data pembeli (halaman maupun permintaan Livewire), alur klik (catatan wajib, dialog konfirmasi, status berubah, riwayat di kotak dan di tabel induk dengan label "Kirim ulang email"), HP 390 px tanpa luapan mendatar, instruktur dan peserta 403, tamu dialihkan. `SHOTS=<dir>` menyimpan tiga JPEG bukti (`panel-admin-*.jpg` di `docs/paket-e/bukti-l8-email/`) |

```bash
mysql -uroot -e "CREATE DATABASE lms_l8_b CHARACTER SET utf8mb4; GRANT ALL ON lms_l8_b.* TO 'lms'@'127.0.0.1';"
export DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=lms_l8_b DB_USERNAME=lms DB_PASSWORD=lms \
       SESSION_DRIVER=file CACHE_STORE=file QUEUE_CONNECTION=sync MAIL_MAILER=smtp MAIL_HOST=127.0.0.1 MAIL_PORT=2525 APP_ENV=local \
       FMS_SYNC_ENABLED=true FMS_SYNC_TARGETS=produksi FMS_SYNC_SEND_TARGETS=produksi FMS_SYNC_START_AT=2020-01-01T00:00:00+07:00 \
       FMS_PRODUKSI_URL=https://fms-produksi.example.test/api/integration/v1/lms-sales FMS_PRODUKSI_KEY_ID=fmsk_uji_palsu_000000000001 \
       FMS_PRODUKSI_SECRET=fmss_uji_palsu_rahasia_001 FMS_RECEIPT_EMAIL_ENABLED=true \
       SANDI_UJI="$(openssl rand -hex 12)" PETA=/tmp/harness-l8-panel.json
php artisan migrate --force && php docs/paket-e/harness-l8/siapkan-panel-admin.php

cd public && PHP_CLI_SERVER_WORKERS=4 php -d variables_order=EGPCS -S 127.0.0.1:8282 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php &
cd ../docs/paket-e/harness-l8 && SHOTS=/tmp/bukti-panel node panel-admin.cjs http://127.0.0.1:8282
```

**`MAIL_MAILER` harus `smtp`** (di sini tanpa server di port 2525: tombol hanya menjadwalkan, tidak ada email yang dikirim). Dengan `log` atau `array` jalur kwitansi dianggap tidak siap (`MAILER_TIDAK_NYATA`, tinjauan TSU-04): kotak menampilkan peringatan "Jalur email kwitansi belum siap" dan tombol "Kirim ulang email" TIDAK tampil, sehingga `panel-admin.cjs` gagal pada asersi tombol. (Petunjuk lama di berkas ini memakai `array` dan membusuk sejak komit 568fd2e (TSU-04); diperbaiki dan dijalankan ulang pada kode akhir. Sesudah perubahan label panel ronde 2 (F6): 46 asersi lulus, dan tiga JPEG bukti dibuat ulang.) Selesai uji, hentikan server berdasarkan PID yang Anda mulai sendiri.

Pakai `SANDI_UJI` dan `PETA` yang SAMA untuk seed dan uji; jalankan ulang seed sebelum mengulang uji (alur klik mengubah baris "gagal"). Hentikan server dan hapus DB sementara sesudahnya.

## Bukti perilaku: alur penuh dari webhook sampai kotak masuk (`e2e-alur.sh`)

Pratinjau di atas membuktikan TAMPILAN. Bagian ini membuktikan PERILAKU dengan kode repo yang sama, pada DB lokal sementara: pembeli membayar lewat webhook Midtrans bertanda tangan, LMS melunasi dan mencatat baris email, dua perintah cron (proses artisan terpisah, seperti cPanel) mengirim penjualan ke FMS dan mengirim email, lalu email dibaca dari kotak masuk penangkap.

| Berkas | Fungsi |
|---|---|
| `e2e-alur.sh` | Pembungkus. Membangun lingkungan dari nol dengan `env -i` (kunci acak tiap jalan; kunci pelacakan, webhook luar, dan email internal di `.env` dikosongkan), storage sementara, lalu menjalankan `e2e-alur.php`; direktori sementara dihapus saat selesai. `E2E_SALIN_KOTAK=<direktori>` menyalin kotak masuk uji (`.eml` dan lampiran) sebelum dihapus; `E2E_DB_PORT=3307` untuk MySQL 8; `E2E_FMS_PORT` (bawaan 8287) dan `E2E_SMTP_PORT` (bawaan 8289) |
| `e2e-alur.php` | Pelaksana dan pemeriksa (91 asersi, kode keluar 0 bila semua lulus, 1 bila ada yang gagal, 2 bila harness sendiri error). Menolak jalan bila `APP_ENV=production`, nama DB tidak memuat `l8_` atau `test`, host DB atau FMS atau SMTP bukan lokal, atau mailer bukan `smtp` (mailer `log` dan `array` ditolak jalur kwitansi). **Mengosongkan DB itu** (`migrate:fresh`) |
| `e2e-fms-tiruan.php` | FMS tiruan (router `php -S`): `POST /api/integration/v1/lms-sales` dan `GET .../{id}/pdf` dengan bentuk respons dari instruksi pemilik (`invoiceNumber`, `documentType`, `fileName`, `pdfBase64`; 404 bila belum ada). Memeriksa tanda tangan FMS1-HMAC-SHA256, cap waktu, dan nonce dengan implementasi SENDIRI (bukan kode LMS), jadi LMS yang menandatangani salah ditolak 401. Tiga mode: `ok`, `pdf404`, `mati` (503). Ledger permintaan tanpa rahasia. PDF yang dilayani sah (dicek `pdfinfo`), bukan kwitansi sungguhan |
| `e2e-smtp-sink.py` | Penangkap SMTP lokal (tanpa TLS dan autentikasi; tidak meneruskan ke mana pun). Menyimpan tiap pesan dan lampirannya dan ringkasannya (subjek, lampiran, awalan `%PDF-`, sha256) |

```bash
mysql -uroot -e "CREATE DATABASE lms_l8_e2e CHARACTER SET utf8mb4; GRANT ALL ON lms_l8_e2e.* TO 'lms'@'127.0.0.1';"
bash docs/paket-e/harness-l8/e2e-alur.sh lms_l8_e2e > /tmp/e2e-keluaran.txt; echo "kode keluar $?"
# MySQL 8 (port 3307): E2E_DB_PORT=3307 bash docs/paket-e/harness-l8/e2e-alur.sh lms_l8_e2e8
```

Skenario (tiap pembeli memakai alamat `@example.test`; sekitar 8 detik per jalan):

| Kode | Skenario | Yang diperiksa |
|---|---|---|
| S1 | Lunas biasa, webhook dikirim dua kali, cron diulang | akses terbuka, dua notifikasi dalam aplikasi, nol email saat lunas, satu email L-8 dengan lampiran PDF (terdekode `%PDF-`, `%%EOF`, sha256 sama dengan yang dilayani FMS, `pdfinfo` membukanya), dua email lama tidak terkirim, satu POST dan satu GET, semua tanda tangan sah, tetap satu email setelah diulang |
| S2 | FMS menjawab 404 untuk PDF lebih dari 15 menit | 404 menjadi backoff tanpa email; menit ke-14 belum ada email; menit ke-16 satu email konfirmasi TANPA lampiran dan nomor "Menyusul"; cron berikutnya tanpa email ganda; FMS pulih: satu kwitansi susulan dengan PDF; tiga kali 404 lalu satu 200 di FMS |
| S3 | FMS mati penuh (POST dan GET 503) | outbox dijadwalkan ulang; menit ke-16 konfirmasi tanpa lampiran walau FMS mati; akses kelas tidak tertunda; FMS pulih: nomor kwitansi lalu kwitansi susulan |
| S4 | Di atas Rp 5.000.000 | dua email lama terkirim, baris `dilewati` (`DILEWATI_OUTBOX_OVER_LIMIT`), nol email L-8 |
| S5 | Dua proses `fms:send-receipt-email` serentak | satu email dan satu GET PDF (satu proses kalah kunci cache; balapan klaim baris diuji di `FmsReceiptEmailConcurrencyTest`) |
| S6 | Sakelar mati pada pelunasan | dua email lama, tanpa baris email, cron tidak menambah permintaan GET PDF |
| akhir | Privasi | storage (log, cache, berkas) tanpa `%PDF-`, `JVBERi0`, nama, email, rahasia FMS, atau kata sandi; `jobs` dan `failed_jobs` kosong; tabel tanpa kolom nama, email, atau PDF; `last_error` hanya kode; kunci log `fms.receipt_email_*` dicetak apa adanya |

Yang NYATA: kode aplikasi dan rute webhook (kernel HTTP sungguhan, tanda tangan SHA-512 sah), pelunasan, outbox, kedua perintah sebagai proses terpisah, `FmsClient` (HMAC FMS1) lewat HTTP lokal, transport SMTP Symfony ke penangkap lokal, MariaDB dan MySQL 8. Yang DIPALSUKAN atau disederhanakan, dan harus dibaca sebagai batas bukti ini:

- **Midtrans**: hanya jawaban API status (`Http::fake` untuk `api.sandbox.midtrans.com`; permintaan keluar lain yang tersesat dilarang). Midtrans sandbox asli dan token Snap tidak dipakai (transaksi pending dibuat langsung): **unverified**.
- **FMS**: tiruan buatan harness ini. Bentuk respons PDF berasal dari instruksi pemilik, bukan dari FMS asli: **unverified**.
- **Jam**: "menit ke-14, 16, 20" disimulasikan dengan menggeser `created_at` dan `next_attempt_at` (dan jadwal coba ulang outbox pada S3) lewat SQL pada baris uji; tidak ada jam palsu di proses cron. Tenggat dihitung dari `created_at`, jadi ini setara menunggu. Menunggu sungguhan 15 menit tidak dilakukan.
- **S5** membuktikan kunci anti tumpang tindih tingkat cron, bukan balapan klaim baris (yang dikunci tes PHPUnit).
- **S6** mematikan sakelar hanya pada proses webhook (config); proses cron tetap berlingkungan menyala, sekaligus membuktikan cron tidak menyentuh transaksi tanpa baris.
- **PHP 8.2 produksi, SMTP produksi (Exim cPanel), klien email nyata**: **unverified**.

Pembuktian bahwa asersi bergigi (dijalankan sekali saat harness dikembangkan, tidak diulang otomatis): rahasia tanda tangan FMS tiruan sengaja dibuat berbeda dari milik LMS menghasilkan 401 dari tiruan, 25 asersi gagal, dan kode keluar 1. Keluaran jalan resmi pada kode akhir ada di `docs/paket-e/bukti-l8-email/e2e-keluaran.txt` (MariaDB 10.11.14 dan MySQL 8.0.46).
