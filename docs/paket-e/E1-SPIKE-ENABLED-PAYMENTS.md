# E1 — Spike `enabled_payments` (metode pilihan layar 3 dibawa ke Snap)

**Status: BELUM TERVERIFIKASI di sandbox Midtrans.** Fitur dikirim **mati** (`MIDTRANS_CARRY_METHOD=false`); layar 3 lalu tidak
menampilkan pilihan dan Snap menampilkan semua metode (fallback yang diizinkan instruksi E1). Nyalakan hanya setelah langkah
verifikasi di bagian 4 lolos.

**Percobaan 17 Des 2026 (sesi perbaikan audit):** host `app.sandbox.midtrans.com` dan `api.sandbox.midtrans.com` sudah dibuka di
jaringan sesi dan server key sandbox disimpan sebagai kredensial lingkungan (proxy menyuntikkannya; nilainya tidak pernah terlihat
oleh sesi). Permintaan `POST /snap/v1/transactions` sampai ke Midtrans tetapi dijawab **HTTP 401 `Unauthorized`**
(`X-Proxy-Error: upstream auth failed`): Midtrans menolak kunci yang tersimpan. Penyebab yang paling mungkin: kunci yang
dimasukkan bukan server key **sandbox** (`SB-Mid-server-…`), atau salah ketik/spasi, atau tertukar dengan client key, atau
dimasukkan di kolom kata sandi (Midtrans memakai Basic auth: server key sebagai **username**, kata sandi **kosong**). Matriks (a)–(e)
di bawah **belum dijalankan**; tidak ada hasil yang diklaim.

## 1. Yang diperiksa di kode

| Jalur | Berkas | Temuan |
|---|---|---|
| Token awal saat transaksi dibuat | `CheckoutService::findOrCreateCourseTransaction` → `generateSnapToken` → `requestSnapToken` → `\Midtrans\Snap::getSnapToken($params)` | `$params` diteruskan apa adanya ke SDK (JSON ke `/snap/v1/transactions`), jadi kunci `enabled_payments` ikut terkirim. |
| Token ulang untuk **kode baru** (pasang/lepas promo) | `CheckoutService::regenerateSnap` | Jalur D3: kode transaksi berganti, kode lama masuk `transaction_codes`, order Midtrans lama dibatalkan. **Tidak diubah** di PR ini. |
| Token untuk **kode yang sama** saat belum ada token | `Payment\Show::regenerateToken` (sudah ada) | Dipanggil tombol Bayar bila `snap_token` kosong. Inilah satu-satunya tempat yang dipakai E1 untuk menyisipkan `enabled_payments`. |

## 2. Pilihan yang dievaluasi (instruksi E1)

1. **Token dibuat/dibuat ulang saat Bayar lewat jalur D3** (kode baru + buku kode + pembatalan order lama): tidak dipilih.
   Tiap pilihan metode akan mengganti kode transaksi dan membatalkan order di Midtrans; itu menambah risiko di kode uang
   untuk manfaat kecil.
2. **Token baru untuk order yang sama tanpa mengganti kode**: perilaku Midtrans untuk `order_id` yang sama **tidak dapat
   dipastikan tanpa sandbox**, jadi tidak diandalkan untuk mengganti token yang sudah ada.
3. **Dipilih (varian aman dari 2)**: untuk transaksi **baru** dari checkout tamu, pembuatan token **ditunda** sampai tombol
   Bayar. Token pertama untuk `order_id` itu langsung memakai `enabled_payments` sesuai pilihan. Tidak ada order ganda, tidak
   ada kode berganti, `applyGatewayStatus`/`applyOldCodePayment`/buku kode/penguncian baris/`needs_review_at` tidak disentuh
   (suite D3 dan D11 hijau tanpa diubah).

**Batas yang disengaja (fallback terdokumentasi):** bila token sudah ada saat Bayar (mis. pembeli memasang kode promo, yang
membuat token baru lewat `regenerateSnap`), Snap menampilkan **semua metode**; metode pilihan tetap dicatat di
`transactions.selected_method` untuk laporan dan event `AddPaymentInfo`.

## 3. Pemetaan metode → kanal (`config/checkout.php`)

| Metode di layar 3 | `enabled_payments` |
|---|---|
| QRIS | `other_qris`, `gopay`, `shopeepay` |
| Virtual Account | `bca_va`, `bni_va`, `bri_va`, `permata_va`, `echannel` |
| Kartu kredit/debit | `credit_card` |

Pemetaan ini harus dicocokkan dengan **kanal yang aktif di akun Midtrans produksi** (pertanyaan pemilik #8). Kanal yang tidak
aktif di akun bisa diabaikan Midtrans atau membuat permintaan ditolak bila tidak ada kanal yang tersisa.

## 4. Verifikasi yang harus dijalankan sebelum menyalakan (±15 menit, dari mesin yang menjangkau sandbox)

Pakai **server key sandbox** (`SB-Mid-server-…`); jangan menempelkannya ke chat atau PR.

```bash
curl -s -u "$SB_SERVER_KEY:" -H "Content-Type: application/json" -H "Accept: application/json" \
  -d '{"transaction_details":{"order_id":"SPIKE-'"$(date +%s)"'","gross_amount":10000},
       "enabled_payments":["other_qris","gopay","shopeepay"]}' \
  https://app.sandbox.midtrans.com/snap/v1/transactions
```

Periksa: (a) respons berisi `token` dan `redirect_url`; (b) buka `redirect_url`: **hanya** kanal QRIS/GoPay/ShopeePay yang tampil;
(c) ulangi dengan `["bca_va","bni_va","bri_va","permata_va","echannel"]` dan `["credit_card"]`; (d) ulangi dengan **order_id yang
sama** dua kali sebelum membayar dan catat apakah Midtrans menjawab token baru atau galat (menentukan apakah opsi 2 layak
dipakai nanti); (e) kanal yang tidak aktif di akun: catat apakah diabaikan atau ditolak.

Bila (a)–(c) lolos dan kanal produksi cocok: set `MIDTRANS_CARRY_METHOD=true` di `.env` produksi, lalu `php artisan config:clear`.
Bila ada yang gagal: biarkan `false` dan catat hasilnya di PR berikutnya; tidak ada perubahan kode yang diperlukan.
