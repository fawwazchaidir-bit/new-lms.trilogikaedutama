# D3 — Bukti uji (uang): merah sebelum perbaikan, hijau sesudah, dan uji mutasi

Semua angka dari sandbox pengembangan (MariaDB 10.11, PHPUnit, Midtrans dipalsukan; tidak ada koneksi ke Midtrans nyata). Lihat juga `D3-LATIHAN-MIGRASI.md` (migrasi dan balapan) dan `D3-NEEDS-REVIEW.md` (untuk pemilik).

## 1. Tes ditulis dulu dan dijalankan pada kode LAMA (merah)

Empat berkas tes ditulis sebelum kode diubah, lalu dijalankan pada cabang awal (`origin/main` = `b87a8ee`): **56 gagal, 7 lulus** (63 tes). Kegagalan intinya adalah galat produksi itu sendiri, bukan galat sintaks:

```
FAILED  OldTransactionCodeTest > a settlement on old code after promo grants access once …
Expected response status code [200] but received 404.
Failed asserting that 404 is identical to 200.
```

Webhook untuk kode **lama** dijawab 404 ("transaksi tidak ditemukan"), sehingga peserta yang membayar lewat token lama tidak mendapat akses. Pola yang sama pada tes (a), (a2), apply-remove-apply, bundle, (b) lima nominal, (b2), (b3), (d), (d2), dua webhook bersamaan, (e2), (e3), lima status non-pembayaran, expire kode lama, dan 503. Tes buku kode, pembatalan, `transactions:reconcile`, tampilan admin, dan migrasi gagal karena kelasnya/tabelnya/perintahnya belum ada.

Tujuh tes yang **lulus pada kode lama** (kontrol, memang tidak boleh berubah): (c) kode aktif tetap bekerja; (e) transaksi gratis (promo 100%) tidak terpengaruh; tanda tangan salah tetap 403 dan kode tak dikenal tetap 404; webhook untuk kode transaksi yang sudah dihapus tetap 404; pengaman regresi pasangan `order_id`/`gross_amount` yang dikirim ke Snap; tes saklar pembatalan (lulus karena kode lama memang tidak membatalkan apa pun; dibuktikan tidak kosong lewat mutan M8); catatan tinjauan tidak tampil ke pembeli.

Catatan jujur: pada kode lama, tes admin `syncMidtrans` memakai SDK Midtrans yang memanggil jaringan langsung; sandbox menolaknya (3 koneksi ke `api.sandbox.midtrans.com` ditolak, memakai kunci uji palsu). Kode baru memakai lapisan HTTP yang dipalsukan sehingga tes tidak lagi menyentuh jaringan.

Tes tambahan yang ditulis SETELAH implementasi (tidak lewat putaran merah; pembuktiannya lewat mutan di bawah): transaksi bertanda tanpa token (b4), kabar expire kode aktif untuk transaksi bertanda (b5), tab lama kembali dari token lama (3 tes), tanpa kunci server tidak memanggil Midtrans, sinkronisasi admin menarik kode lama, `regenerateToken` dan halaman sukses untuk transaksi bertanda.

## 2. Sesudah perbaikan (hijau)

Suite penuh: **793 lulus, 0 gagal** (baseline sebelum D3: 722 lulus, 0 gagal), 4077 assertions. Tidak ada koneksi keluar ke Midtrans selama suite.

## 3. Uji mutasi (perbaikan dikembalikan satu per satu; tes relevan harus gagal)

Setiap baris: satu bagian perbaikan dihapus/dibalik sementara, tes relevan dijalankan, lalu berkas dipulihkan. "Gagal" = jumlah tes yang menangkap mutan (harus ≥ 1).

| # | Mutan | Tes gagal |
|---|---|---|
| M1 | Hapus pengalihan ke penanganan kode lama di `applyGatewayStatus` | 22 |
| M2 | Abaikan perbandingan nominal kode lama (selalu cocok) | 8 |
| M3 | Hapus penjaga idempotensi `settled_at` (webhook ulang) | 11 |
| M4 | Status expire/cancel/deny kode lama ikut mengubah induk | 6 |
| M5 | Pembayaran ganda lewat kode lama tidak ditandai (hapus cabang `isPaid`) | 2 |
| M6 | `discardIfStale` membuang transaksi bertanda | 2 |
| M7 | Pembatalan order lama tanpa cek status `pending` | 1 |
| M8 | Pembatalan mengabaikan saklar `MIDTRANS_CANCEL_SUPERSEDED` | 1 |
| M9 | Kegagalan pembatalan menggagalkan promo (hapus `try/catch`) | 2 |
| M10 | Kode baru tidak dicatat saat `transactions.code` berganti | 6 |
| M11 | Promo/nominal kode itu tidak dipulihkan saat kode lama dibayar | 7 |
| M12 | `findOrCreate*` memperlakukan transaksi bertanda seperti biasa (hapus pengembalian dini) | 1 (setelah tes b4 ditambah; semula lolos) |
| M13 | Promo bisa diubah saat transaksi ditinjau | 1 |
| M14 | Webhook tidak mencari kode lama di buku kode | 26 |
| M15 | `transactions:reconcile` menerapkan juga pada dry-run | 3 |
| M16 | `--execute` tanpa `--yes` lolos | 1 |
| M17 | Reconcile ikut menerapkan baris `lunas-selisih` | 1 (setelah skenario "dibayar lebih" ditambah; semula lolos) |
| M18 | Reconcile mencetak email peserta | 1 |
| M19 | Admin bisa menghapus transaksi bertanda | 1 |
| M20 | Sinkronisasi admin meng-expire transaksi bertanda pada 404 | 1 |
| M21 | Halaman sukses melunasi transaksi bertanda | 1 |
| M22 | Kabar expire kode aktif melepas transaksi bertanda | 1 |
| M23 | URL/halaman kode lama tidak dikenali | 3 |
| M24 | `regenerateToken` diizinkan pada transaksi bertanda | 1 (setelah asersi pesan ditambah; semula lolos) |
| M25 | Tanpa kunci server tetap memanggil Midtrans saat promo | 1 |
| M26 | Halaman sukses kode lama memeriksa kode aktif, bukan kode yang dibayar | 1 |

Tiga mutan (M12, M17, M24) awalnya **selamat** (lolos tes): ketiganya mengungkap tes yang terlalu lemah, bukan celah di kode, lalu tesnya diperkuat dan mutan dijalankan ulang (tabel menunjukkan hasil akhir).

## 4. Mutan pada harness balapan (MariaDB sungguhan)

| Mutan | Hasil |
|---|---|
| `lockForUpdate` dihapus dari `applyGatewayStatus` | 20/20 putaran melanggar invarian (dua invoice, dua kode `applied`) |
| `lockForUpdate` dihapus dari `lockForPromoChange` (keadaan kode lama) | 9/60 putaran menimpa transaksi **yang sudah lunas** (nominal 135.000 dan promo terpasang padahal dibayar 150.000) |
| Kode sebenarnya | 0 pelanggaran, 0 respons 5xx (balapan webhook 20 putaran; webhook vs promo 40 putaran) |
