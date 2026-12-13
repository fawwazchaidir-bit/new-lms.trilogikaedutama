# D11 — Pemeriksa konfigurasi Midtrans

Dokumen ini untuk **pemilik** (cara menjalankan dan membaca hasil) dan **developer** (keputusan rancangan). Tidak memuat
kunci apa pun; semua contoh memakai kunci uji yang tidak pernah dicetak.

## Yang ditambahkan

| Bagian | Berkas | Fungsi |
|---|---|---|
| Pemeriksa | `app/Services/MidtransConfigCheck.php`, `MidtransConfigReport.php` | Satu sumber kebenaran, membaca **`config()`** (bukan `env()` atau `grep` pada `.env`), tanpa jaringan |
| Perintah | `php artisan midtrans:check` | Cetak hasil; kode keluar `1` bila ada galat |
| Banner | `resources/views/components/admin/midtrans-config-alert.blade.php` (di `layouts/admin.blade.php`) | Muncul hanya untuk **admin** dan hanya bila ada galat |
| Checkout | `CheckoutService` (4 titik di `findOrCreate*Transaction` dan satu di `regenerateSnap` untuk pasang/lepas promo bernominal), `Livewire\Payment\Show::regenerateToken` | Tolak membuat transaksi/token baru bila konfigurasi pasti membuat pembayaran gagal |
| Pesan pembeli | `CheckoutController::show`, `resources/views/courses/show.blade.php` | Galat checkout selalu kembali ke **halaman kursus** (bukan `back()`), dan halaman itu menampilkan flash `error`. `back()` mendaratkan pembeli yang masuk lewat tautan langsung (email, WhatsApp, sesudah login) di halaman lain tanpa pesan |

Nilai kunci **tidak pernah** dicetak, juga bukan awalan atau potongannya: keluaran hanya memuat "terisi/KOSONG" dan jenis
kunci sebagai kata `sandbox` atau `production`.

## Cara menjalankan (di produksi, oleh pemilik)

```bash
cd /home/trij1168/public_html/lms.trilogikaedutama.id
/usr/local/bin/ea-php82 artisan midtrans:check
```

Jalankan **segera setelah rilis ini dipasang**: bila hasilnya `TIDAK VALID` dan ada kalimat "Checkout untuk transaksi
baru DITOLAK", peserta yang membuka checkout akan melihat "Pembayaran sedang tidak tersedia, hubungi admin." sampai `.env`
diperbaiki (edit salinan `.env`, validasi sintaks, baru timpa; lalu `artisan optimize:clear`). Penjaga ini **tidak**
memblokir transaksi pending yang sudah punya token, kursus gratis, promo 100%, webhook, maupun pengecekan status. Tetapi
penjaga itu juga **tidak menyelamatkan** apa pun di sisi Midtrans: lihat "Pembayaran yang masuk saat kunci salah" di bawah.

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
| `is_production_bukan_boolean` | galat | ya (teks seperti `yes`, `no`, `off`: PHP membaca semuanya sebagai production) |
| `is_production_kosong` (baris `MIDTRANS_IS_PRODUCTION=` kosong, atau `null`) | peringatan | **tidak** (PHP membaca nilai kosong sebagai sandbox, persis seperti sebelum D11; kunci production dengan nilai kosong tetap ditolak lewat `server_key_beda_mode`) |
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

## Pembayaran yang masuk saat kunci salah (catatan untuk pemilik)

Penjaga D11 hanya menutup pembuatan transaksi baru. Ia tidak mengubah apa yang terjadi pada pembayaran yang **sudah** berjalan:

- Transaksi pending yang sudah punya token tetap bisa dibuka dan dibayar peserta (token itu sah di Midtrans).
- Bila yang salah adalah **server key** (kosong, berspasi, atau tidak cocok dengan mode), webhook dari Midtrans ditolak `403` (tanda tangan
  dihitung dengan server key yang dikonfigurasi, dan webhook menolak server key kosong), dan pengecekan status ke Midtrans memakai host dan
  kunci yang salah sehingga hasilnya `503` (bagian ini penalaran dari kode, tidak dijalankan terhadap Midtrans). Akibatnya pembayaran yang
  masuk selama kunci salah **bisa belum tercatat** di LMS walaupun sudah Settlement di dasbor Midtrans.
- Bila yang salah hanya **client key**, webhook tidak terpengaruh (client key hanya dipakai popup Snap di browser).

Karena itu setelah memperbaiki `.env`: buka dasbor Midtrans (daftar Settlement) dan cocokkan dengan transaksi `pending` di LMS. Setelah
PR D3 terpasang, `php artisan transactions:reconcile` (dry-run dulu) melakukan pencocokan itu. Banner admin memuat peringatan yang sama.

## Urutan gabung dengan PR lain (D3)

- **PR-3 (D3) digabung lebih dulu, PR-7 (D8 sampai D11) sesudahnya.** Dengan `git merge-tree`, PR ini dan cabang D3 bergabung **tanpa konflik teks**:
  blok D11 di `Livewire\Payment\Show::regenerateToken` ditaruh tepat sebelum pemanggilan gateway (setelah penyusunan `$params`), jauh dari penjaga
  status dan penjaga `needs_review_at` milik D3, sehingga tidak berebut baris. Metode `CheckoutService` yang disentuh keduanya
  (`findOrCreate*Transaction`, `regenerateSnap`) bergabung bersih.
- **Satu tes D3 harus disesuaikan** setelah keduanya bergabung (berkas milik PR-3, tidak ada di cabang ini, jadi tidak diubah di PR ini):
  `tests/Feature/Security/OldTransactionCodeTest.php`, `test_no_midtrans_call_at_all_when_the_server_key_is_not_configured`. Tes itu
  mengosongkan `services.midtrans.server_key` **sebelum** membuat transaksi (`$this->checkout($buyer)`) lalu memasang promo 10%. Sejak D11 keduanya
  ditolak karena server key kosong adalah konfigurasi tidak valid ("Pembayaran sedang tidak tersedia, hubungi admin."): membuat transaksi baru
  (`checkout.kursus.baru`) dan meminta token baru untuk promo bernominal (`checkout.promo`). Pada pohon gabungan (`git merge-tree` cabang ini
  dengan cabang D3; suite penuh 941 tes) tes itu satu-satunya yang gagal, dengan `CheckoutException` dari `checkout()`. Penyesuaian yang sudah
  dicoba pada pohon gabungan dan lulus (tujuan tes tetap: tidak ada panggilan ke Midtrans sama sekali saat server key kosong; kini ditegaskan bersama
  penolakan D11):

  ```php
  public function test_no_midtrans_call_at_all_when_the_server_key_is_not_configured(): void
  {
      $buyer = $this->makeUser('student');
      $this->promo();
      $trx = $this->checkout($buyer); // konfigurasi valid: D11 menolak transaksi baru bila server key kosong
      $kode = $trx->code;

      config(['services.midtrans.server_key' => '']);

      // D11: pasang promo bernominal butuh token baru, jadi ditolak dengan pesan jelas SEBELUM gateway disentuh.
      $this->actingAs($buyer)->postJson(route('promo.validate'), ['code' => 'HEMAT10', 'transaction_code' => $kode])
          ->assertOk()
          ->assertJson(['success' => false, 'message' => \App\Services\MidtransConfigCheck::PESAN_PEMBELI]);

      $this->assertSame([], $this->statusCalls);
      $this->assertSame([], $this->cancelled);
      $this->assertSame($kode, $trx->fresh()->code);
  }
  ```

  Perbaikan ini sebaiknya masuk di PR-3 sebelum digabung (atau sebagai satu commit susulan segera setelah PR-7 digabung); PR-3 sendiri tetap hijau karena
  penjaga D11 belum ada di dalamnya.

## Yang TIDAK bisa diperiksa dari kode

- Apakah kunci benar-benar diterima Midtrans (tidak memanggil gateway).
- **Payment Notification URL di dasbor Midtrans**: perintah mencetak URL yang seharusnya terpasang; pemilik mencocokkannya
  secara manual. Ini juga jawaban atas pertanyaan terbuka "apakah notifikasi pembayaran sampai ke LMS".
- Apakah ada pembayaran Settlement yang belum tercatat (itu pekerjaan D3 `transactions:reconcile`).

## Uji

- `tests/Feature/MidtransConfigCheckTest.php`: pemeriksa, perintah (kunci acak, keluaran tidak memuat nilai/awalan/
  potongan 4 karakter), banner admin (tampil/tidak, admin vs instruktur).
- `tests/Feature/MidtransCheckoutGuardTest.php`: checkout ditolak tanpa baris `transactions` baru, log
  `midtrans.config_invalid` (dengan kode alasan yang memblokir saja), pesan terlihat di halaman kursus (juga lewat tautan
  langsung tanpa Referer), pasang/lepas promo bernominal ditolak dengan pesan yang sama tanpa menyentuh transaksi, urutan penjaga di
  halaman pembayaran (penolakan berhenti di situ), dan jalur yang tidak boleh terblokir (kursus gratis, promo 100%,
  transaksi pending bertoken untuk kursus dan bundel, webhook, redirect balik dari Midtrans).
- Tes kebocoran kunci: teks banner dan keluaran perintah diperiksa terhadap setiap potongan 4 karakter bagian acak kunci (teks
  tidak memuat potongan heksa 4 karakter sehingga tidak ada peluang kebetulan sama); HTML satu halaman admin penuh hanya diperiksa
  terhadap potongan 12 karakter, karena potongan 4 karakter heksa acak bisa kebetulan sama dengan data heksa di halaman (path SVG, id;
  ±0,1% per jalan, tes gagal acak).
- `tests/TestCase.php` kini memasang konfigurasi Midtrans uji yang valid sebagai titik awal semua tes, supaya hasil tes
  tidak bergantung pada `.env` mesin pengembang atau CI.
- Manual di sandbox: `config:cache` (jalur cache terisolasi) lalu `midtrans:check` tetap benar dan `env()` mengembalikan
  kosong; banner dan pesan pembeli diuji di browser (Chromium) dengan konfigurasi salah dan benar.
  Midtrans nyata (Snap, dasbor, webhook asli) **tidak** terverifikasi di sandbox.
