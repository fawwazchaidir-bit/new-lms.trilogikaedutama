# D11 — Pemeriksa konfigurasi Midtrans

Dokumen ini untuk **pemilik** (cara menjalankan dan membaca hasil) dan **developer** (keputusan rancangan). Tidak memuat
kunci apa pun; semua contoh memakai kunci uji yang tidak pernah dicetak.

## Yang ditambahkan

| Bagian | Berkas | Fungsi |
|---|---|---|
| Pemeriksa | `app/Services/MidtransConfigCheck.php`, `MidtransConfigReport.php` | Satu sumber kebenaran, membaca **`config()`** (bukan `env()` atau `grep` pada `.env`), tanpa jaringan |
| Perintah | `php artisan midtrans:check` | Cetak hasil; kode keluar `1` bila ada galat |
| Banner | `resources/views/components/admin/midtrans-config-alert.blade.php` (di `layouts/admin.blade.php`) | Muncul hanya untuk **admin** dan hanya bila ada galat |
| Checkout | `CheckoutService` (4 titik), `Livewire\Payment\Show::regenerateToken` | Tolak membuat transaksi/token baru bila konfigurasi pasti membuat pembayaran gagal |
| Pesan pembeli | `resources/views/courses/show.blade.php` | Menampilkan flash `error` (sebelumnya pesan dari `back()->with('error')` tidak terlihat di halaman ini) |

Nilai kunci **tidak pernah** dicetak, juga bukan awalan atau potongannya: keluaran hanya memuat "terisi/KOSONG" dan jenis
kunci sebagai kata `sandbox` atau `production`.

## Cara menjalankan (di produksi, oleh pemilik)

```bash
cd /home/trij1168/public_html/lms.trilogikaedutama.id
/usr/local/bin/ea-php82 artisan midtrans:check
```

Jalankan **segera setelah rilis ini dipasang**: bila hasilnya `TIDAK VALID` dan ada kalimat "Checkout untuk transaksi
baru DITOLAK", peserta yang membuka checkout akan melihat "Pembayaran sedang tidak tersedia, hubungi admin." sampai `.env`
diperbaiki (edit salinan `.env`, validasi sintaks, baru timpa; lalu `artisan optimize:clear`). Transaksi pending yang
sudah punya token, kursus gratis, promo 100%, webhook, dan pengecekan status **tidak** terpengaruh.

## Contoh keluaran (kunci uji)

Konfigurasi benar (sandbox, `APP_URL` https, `APP_ENV=local`), kode keluar 0:

```
  Server key              : terisi (jenis sandbox)
  Client key              : terisi (jenis sandbox)
  MIDTRANS_IS_PRODUCTION  : mode sandbox (uji coba)
  APP_URL                 : https
  APP_ENV                 : local
URL notifikasi pembayaran yang harus terpasang di dasbor Midtrans (Payment Notification URL):
  https://lms.contoh.test/api/midtrans/callback
HASIL: konfigurasi valid (0 peringatan).
```

Konfigurasi salah (server key sandbox + mode production, client key kosong, `APP_URL` http), kode keluar 1:

```
  Server key              : terisi (jenis sandbox)
  Client key              : KOSONG
  MIDTRANS_IS_PRODUCTION  : mode production (uang nyata)
  APP_URL                 : bukan https
GALAT (3):
  - [client_key_kosong] MIDTRANS_CLIENT_KEY kosong: popup pembayaran Snap tidak bisa dibuka.
  - [server_key_beda_mode] Server key berjenis sandbox tetapi MIDTRANS_IS_PRODUCTION menetapkan mode production: ...
  - [app_url_bukan_https] APP_URL bukan https padahal Midtrans berada di mode production: ...
HASIL: konfigurasi TIDAK VALID (3 galat, 0 peringatan). Checkout untuk transaksi baru DITOLAK sampai diperbaiki.
```

## Apa yang memblokir checkout

| Kode | Tingkat | Memblokir checkout |
|---|---|---|
| `server_key_kosong`, `client_key_kosong` | galat | ya (spasi saja dihitung kosong) |
| `server_key_berspasi`, `client_key_berspasi` | galat | ya (spasi/baris baru di dalam kunci) |
| `is_production_bukan_boolean` | galat | ya (mis. `yes`, `no`, `off`, kosong: PHP membaca `no`/`off` sebagai production) |
| `server_key_beda_mode`, `client_key_beda_mode` | galat | ya (kunci `SB-` dengan `true`, atau `Mid-` dengan `false`) |
| `kunci_beda_jenis` | galat | ya (server key dan client key beda lingkungan) |
| `app_url_bukan_https` | galat bila mode production, peringatan bila sandbox | **tidak** |
| `is_production_angka` (`1`/`0`) | peringatan | tidak (perilakunya sama dengan true/false di PHP) |
| `server_key_tidak_dikenali`, `client_key_tidak_dikenali` | peringatan | tidak (format kunci lama/baru yang tidak dikenal) |
| `sandbox_di_produksi` (`APP_ENV=production` tetapi mode sandbox) | peringatan | tidak |

**Keputusan `APP_URL`:** dokumen Paket D menyebutnya sebagai inkonsistensi yang dilaporkan. Dijadikan **galat hanya bila
`is_production=true`** (kode keluar 1 dan banner muncul), tetapi **tidak memblokir checkout**: `APP_URL` tidak dipakai untuk
membuat token Snap, jadi memblokir pembayaran karena itu hanya menambah risiko tanpa manfaat. Ia dipakai tautan di email
dari worker dan URL notifikasi yang ditampilkan perintah ini.

## Yang TIDAK bisa diperiksa dari kode

- Apakah kunci benar-benar diterima Midtrans (tidak memanggil gateway).
- **Payment Notification URL di dasbor Midtrans**: perintah mencetak URL yang seharusnya terpasang; pemilik mencocokkannya
  secara manual. Ini juga jawaban atas pertanyaan terbuka "apakah notifikasi pembayaran sampai ke LMS".
- Apakah ada pembayaran Settlement yang belum tercatat (itu pekerjaan D3 `transactions:reconcile`).

## Uji

- `tests/Feature/MidtransConfigCheckTest.php`: pemeriksa, perintah (kunci acak, keluaran tidak memuat nilai/awalan/
  potongan 4 karakter), banner admin (tampil/tidak, admin vs instruktur).
- `tests/Feature/MidtransCheckoutGuardTest.php`: checkout ditolak tanpa baris `transactions` baru, log
  `midtrans.config_invalid`, pesan terlihat di halaman kursus, dan jalur yang tidak boleh terblokir (kursus gratis,
  promo 100%, transaksi pending bertoken, webhook, redirect balik dari Midtrans).
- `tests/TestCase.php` kini memasang konfigurasi Midtrans uji yang valid sebagai titik awal semua tes, supaya hasil tes
  tidak bergantung pada `.env` mesin pengembang atau CI.
- Manual di sandbox: `config:cache` (jalur cache terisolasi) lalu `midtrans:check` tetap benar dan `env()` mengembalikan
  kosong; banner dan pesan pembeli diuji di browser (Chromium) dengan konfigurasi salah dan benar.
  Midtrans nyata (Snap, dasbor, webhook asli) **tidak** terverifikasi di sandbox.
