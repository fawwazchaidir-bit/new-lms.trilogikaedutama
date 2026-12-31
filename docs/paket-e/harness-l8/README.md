# Harness L-8 email (pratinjau dua email konfirmasi dan kwitansi)

**Hanya untuk developer**, tidak ikut deploy dan bukan tes PHPUnit (tes PHP-nya ada di `tests/Feature/Fms/EmailL8*Test.php`; satu tes, `EmailL8HarnessTest`, menjaga agar `render-l8.php` tidak membusuk). Bukti yang dapat diulang untuk `docs/paket-e/L8E-EMAIL-KONFIRMASI-KWITANSI-FMS.md`. Tidak pernah mengirim email, tidak memakai jaringan, tidak menyentuh `.env`, DB, atau storage repo.

| Berkas | Fungsi |
|---|---|
| `render-l8.php` | Mem-boot aplikasi repo dengan lingkungan sementara (`APP_ENV=testing`, `sqlite :memory:` TANPA satu tabel pun, `MAIL_MAILER=array`, storage sementara yang dihapus saat selesai), lalu merender empat surat contoh dari KODE REPO (layout, templat, Mailable) ke `<nama>.html`, `<nama>.txt`, dan `<nama>.eml` (pesan MIME akhir, memuat PDF tiruan; dapat dibuka di klien email lokal). Karena DB tanpa tabel, render gagal keras bila templat menyentuh DB. Data contoh dari `tests/Feature/Fms/Concerns/MembuatDataEmailL8.php` (perlu `vendor` hasil `composer install` biasa dengan autoload-dev). Ketiga PNG disalin ke `<keluaran>/img` |
| `shots.cjs` | Tangkapan layar Chromium: desktop 700x1000, HP 375x812 (DPR 2), mode gelap (`prefers-color-scheme: dark`). **Gagal (kode keluar 1)** bila ada tampilan yang meluap mendatar (`scrollWidth` melebihi lebar layar) atau gambar yang tidak termuat |
| `gambar-diblokir.cjs` | Simulasi klien yang memblokir gambar jarak jauh (semua PNG digagalkan); memeriksa nama lembaga dan judul tetap terbaca |
| `rakit-bukti.py` | Menyandingkan PNG menjadi tiga lembar JPEG kecil (total < 800.000 byte) untuk `docs/paket-e/bukti-l8-email/` |
| `probe-batas-unduhan.php` | Bukti batas unduhan GET PDF (tinjauan TSU-03 dan TSU-06) terhadap server `php -S` nyata dan handler cURL Guzzle nyata: nyalakan sendiri server tiruan FMS (berkas ini sebagai router), jalankan empat skenario (badan kecil, PDF 2 MiB sah, Content-Length 300 MB, 300 MB tanpa Content-Length) sebagai proses anak dengan `memory_limit=128M`, lalu matikan server yang ia mulai. Hasil yang benar: dua skenario pertama `ok`, dua terakhir `invalid` tanpa fatal memori. Tambahkan `strace -f -e trace=openat` di depan perintah untuk memeriksa berkas sementara. Hasilnya dicatat di `docs/paket-e/bukti-l8-email/batas-unduhan.txt`. Perintah: `php docs/paket-e/harness-l8/probe-batas-unduhan.php [port]` (butuh `APP_KEY`; tanpa database) |
| `buat-aset.py` | Membuat ulang tiga PNG di `public/img/email` dari `public/img/trilogika.png` milik repo (Pillow, tanpa jaringan). Hasilnya identik byte demi byte dengan yang dikomit; tidak perlu dijalankan saat rilis |

## Menjalankan (dari root repo)

```bash
php docs/paket-e/harness-l8/render-l8.php /tmp/l8-html                        # HTML + teks + .eml; gambar dari ./img
node docs/paket-e/harness-l8/shots.cjs /tmp/l8-html /tmp/l8-png               # 12 tampilan (4 surat x 3); gagal bila meluap atau gambar rusak
node docs/paket-e/harness-l8/gambar-diblokir.cjs /tmp/l8-html/pendaftaran-terkonfirmasi.html /tmp/l8-png/gambar-diblokir-desktop.png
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
| `panel-admin.cjs` | 43 asersi Playwright: kotak dan tombol hanya di baris yang sah, tanpa data pembeli (halaman maupun permintaan Livewire), alur klik (catatan wajib, dialog konfirmasi, status berubah, riwayat di kotak dan di tabel induk dengan label "Kirim ulang email"), HP 390 px tanpa luapan mendatar, instruktur dan peserta 403, tamu dialihkan. `SHOTS=<dir>` menyimpan tiga JPEG bukti (`panel-admin-*.jpg` di `docs/paket-e/bukti-l8-email/`) |

```bash
mysql -uroot -e "CREATE DATABASE lms_l8_b CHARACTER SET utf8mb4; GRANT ALL ON lms_l8_b.* TO 'lms'@'127.0.0.1';"
export DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=lms_l8_b DB_USERNAME=lms DB_PASSWORD=lms \
       SESSION_DRIVER=file CACHE_STORE=file QUEUE_CONNECTION=sync MAIL_MAILER=array APP_ENV=local \
       FMS_SYNC_ENABLED=true FMS_SYNC_TARGETS=produksi FMS_SYNC_SEND_TARGETS=produksi FMS_SYNC_START_AT=2020-01-01T00:00:00+07:00 \
       FMS_PRODUKSI_URL=https://fms-produksi.example.test/api/integration/v1/lms-sales FMS_PRODUKSI_KEY_ID=fmsk_uji_palsu_000000000001 \
       FMS_PRODUKSI_SECRET=fmss_uji_palsu_rahasia_001 FMS_RECEIPT_EMAIL_ENABLED=true \
       SANDI_UJI="$(openssl rand -hex 12)" PETA=/tmp/harness-l8-panel.json
php artisan migrate --force && php docs/paket-e/harness-l8/siapkan-panel-admin.php

cd public && PHP_CLI_SERVER_WORKERS=4 php -d variables_order=EGPCS -S 127.0.0.1:8282 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php &
cd ../docs/paket-e/harness-l8 && SHOTS=/tmp/bukti-panel node panel-admin.cjs http://127.0.0.1:8282
```

Pakai `SANDI_UJI` dan `PETA` yang SAMA untuk seed dan uji; jalankan ulang seed sebelum mengulang uji (alur klik mengubah baris "gagal"). Hentikan server dan hapus DB sementara sesudahnya.
