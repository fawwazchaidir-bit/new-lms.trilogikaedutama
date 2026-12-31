# Harness L-8 email (pratinjau dua email konfirmasi dan kwitansi)

**Hanya untuk developer**, tidak ikut deploy dan bukan tes PHPUnit (tes PHP-nya ada di `tests/Feature/Fms/EmailL8*Test.php`; satu tes, `EmailL8HarnessTest`, menjaga agar `render-l8.php` tidak membusuk). Bukti yang dapat diulang untuk `docs/paket-e/L8E-EMAIL-KONFIRMASI-KWITANSI-FMS.md`. Tidak pernah mengirim email, tidak memakai jaringan, tidak menyentuh `.env`, DB, atau storage repo.

| Berkas | Fungsi |
|---|---|
| `render-l8.php` | Mem-boot aplikasi repo dengan lingkungan sementara (`APP_ENV=testing`, `sqlite :memory:` TANPA satu tabel pun, `MAIL_MAILER=array`, storage sementara yang dihapus saat selesai), lalu merender empat surat contoh dari KODE REPO (layout, templat, Mailable) ke `<nama>.html`, `<nama>.txt`, dan `<nama>.eml` (pesan MIME akhir, memuat PDF tiruan; dapat dibuka di klien email lokal). Karena DB tanpa tabel, render gagal keras bila templat menyentuh DB. Data contoh dari `tests/Feature/Fms/Concerns/MembuatDataEmailL8.php` (perlu `vendor` hasil `composer install` biasa dengan autoload-dev). Ketiga PNG disalin ke `<keluaran>/img` |
| `shots.cjs` | Tangkapan layar Chromium: desktop 700x1000, HP 375x812 (DPR 2), mode gelap (`prefers-color-scheme: dark`). **Gagal (kode keluar 1)** bila ada tampilan yang meluap mendatar (`scrollWidth` melebihi lebar layar) atau gambar yang tidak termuat |
| `gambar-diblokir.cjs` | Simulasi klien yang memblokir gambar jarak jauh (semua PNG digagalkan); memeriksa nama lembaga dan judul tetap terbaca |
| `rakit-bukti.py` | Menyandingkan PNG menjadi tiga lembar JPEG kecil (total < 800.000 byte) untuk `docs/paket-e/bukti-l8-email/` |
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
