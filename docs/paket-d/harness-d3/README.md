# Harness D3 — bukti perilaku di MariaDB sungguhan

Skrip bantu untuk `docs/paket-d/D3-LATIHAN-MIGRASI.md`. **Hanya untuk database latihan** (nama harus berawalan `lms_br_` atau `lms_test_`; skrip menolak jalan di database lain). Midtrans DIPALSUKAN seluruhnya (`Http::fake` dan subkelas `CheckoutService` yang menimpa `requestSnapToken`/`cancelGatewayOrder`): tidak ada koneksi keluar dan tidak ada kunci nyata (kunci uji `SB-Mid-server-uji`).

| Berkas | Fungsi |
|---|---|
| `seed-before.php` | Isi data sintetis keadaan **sebelum rilis** (7 transaksi dengan `INSERT` mentah, tanpa `transaction_codes`): dijalankan sebelum migrasi D3 |
| `postrelease.php` | Alur pasca-rilis lewat layanan dan kernel HTTP sungguhan: pasang/lepas/pasang promo (4 kode), webhook kode lama diulang 3x, kode aktif, nominal tidak cocok, pembatalan order lama |
| `concurrency.php` + `worker.php` | **Balapan webhook**: kode lama dan kode baru (dan kode lama ganda) dikirim bersamaan dari proses PHP terpisah; memeriksa invarian satu akses, satu invoice, satu pemakaian promo |
| `concurrency2.php` + `worker-promo.php` | **Balapan webhook vs pembeli menekan "Terapkan promo"** pada saat yang sama (jitter 0 sampai 120 ms) |
| `concurrency3.php` (memakai `worker.php`) | **Balapan webhook kode lama berpromo sama**: K pembeli memasang lalu melepas promo yang sama, lalu K webhook kode lama dikirim serentak; harus 0 respons 5xx (deadlock kunci S lalu X pada baris promo sebelum perbaikan) |
| `BUKTI-UJI.md` | Tes ditulis dulu dan merah pada kode lama, hijau sesudahnya, dan 26 mutan yang harus ditangkap tes |

## Cara pakai (contoh)

```bash
# DB latihan kosong; sebelum migrasi D3: migrasikan sampai rilis b87a8ee saja (pindahkan dulu dua berkas migrasi 2026_12_13_*),
php artisan migrate:fresh --force
php docs/paket-d/harness-d3/seed-before.php        # data sintetis keadaan sebelum rilis
# kembalikan dua migrasi D3, lalu latihan: migrate --pretend, migrate, rollback --step=2, migrate
php docs/paket-d/harness-d3/postrelease.php
php docs/paket-d/harness-d3/concurrency.php 20     # 20 putaran balapan
php docs/paket-d/harness-d3/concurrency2.php 40
php docs/paket-d/harness-d3/concurrency3.php 20 4   # 20 putaran, 4 pembeli serentak; berdiri sendiri (membuat datanya sendiri)
```

Environment: `DB_CONNECTION=mysql DB_DATABASE=lms_br_xxx` (dst.), `APP_ENV=local`, `QUEUE_CONNECTION=sync` (notifikasi database tercatat langsung), `MAIL_MAILER=array`.

Catatan jujur: tiap putaran memakai penghalang waktu (semua proses menunggu satu detik mulai yang sama) tetapi PHP CLI tidak menjamin dua permintaan benar-benar tumpang tindih di milidetik yang sama. Karena itu harness diuji terhadap **mutan**: dengan kunci baris (`lockForUpdate`) dihapus dari `applyGatewayStatus`, 20 dari 20 putaran melanggar invarian (dua invoice, dua "lunas"); dengan kunci dihapus dari pemasangan promo, 9 dari 60 putaran menimpa transaksi yang sudah lunas. Dengan kode yang sebenarnya: 0 pelanggaran.
