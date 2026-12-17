# E1 — Spike `enabled_payments` (metode pilihan layar 3 dibawa ke Snap)

**Status: TERVERIFIKASI di sandbox Midtrans (17 Des 2026), dengan catatan di bagian 5.** Fitur tetap dikirim **mati**
(`MIDTRANS_CARRY_METHOD=false`; layar 3 lalu tidak menampilkan pilihan dan Snap menampilkan semua metode). Yang menahan
penyalaannya bukan lagi kode, melainkan dua keputusan pemilik di bagian 5 (kanal aktif di akun produksi dan kanal yang belum
terpetakan).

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
| Virtual Account | `bca_va`, `bni_va`, `bri_va`, `permata_va`, `echannel`, `cimb_va`, `bsi_va`, `other_va` (tiga terakhir ditambahkan 17 Des 2026 setelah uji sandbox) |
| Kartu kredit/debit | `credit_card` |
| DANA | `dana` |
| Bayar di gerai (batas Rp10.000–Rp5.000.000) | `alfamart`, `indomaret` |
| Bayar nanti / paylater (min. Rp5.000) | `akulaku`, `kredivo` |

Tiga baris terakhir ditambahkan 17 Des 2026 (keputusan pemilik). Batas nominal dari sandbox; pilihan di luar batas disembunyikan
dan token dibuat tanpa pembatasan kanal. **Cek ulang batas di akun produksi.**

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

## 5. Hasil uji sandbox (17 Des 2026)

Dijalankan dengan server key **sandbox** dari lingkungan pengembangan (kunci disuntikkan proxy; tidak pernah ditampilkan atau
disimpan di repo). Daftar kanal diambil dari endpoint detail token Snap (`GET /snap/v1/transactions/{token}`), data yang sama
yang dipakai tampilan Snap. Tampilan Snap sendiri **tidak dirender** di sesi ini, dan **tidak ada pembayaran yang dijalankan**.
Selain lewat `curl`, jalur kode aplikasi diuji juga: `CheckoutService::enabledPaymentsFor()` + SDK `\Midtrans\Snap` lewat
`requestSnapToken()`, persis yang dipakai `Payment\Show::regenerateToken`.

| # | Uji | Hasil |
|---|---|---|
| a | `enabled_payments` = QRIS (`other_qris`, `gopay`, `shopeepay`) | HTTP 201, `token` + `redirect_url`. Snap hanya menawarkan `gopay`, `qris` (acquirer gopay dan shopeepay), `shopeepay`, `other_qris` |
| b | tampilan hanya kanal terpilih | terbukti lewat daftar kanal token (lihat atas), bukan render visual |
| c | VA (`bca_va`, `bni_va`, `bri_va`, `permata_va`, `echannel`) dan `credit_card` | 201; Snap hanya menawarkan kanal itu (kartu: hanya `credit_card`) |
| c2 | tanpa `enabled_payments` | 201; Snap menawarkan 19 kanal: `gopay`, `qris`, `bca_va`, `echannel`, `bni_va`, `bri_va`, `permata_va`, `cimb_va`, `bsi_va`, `other_va`, `credit_card`, `shopeepay`, `dana`, `other_qris`, `alfamart`, `indomaret`, `akulaku`, `kredivo` |
| d | `order_id` **sama** dibuat berulang sebelum dibayar | tiap permintaan dijawab **201 dengan token baru** (tidak ada galat), tetapi **token sebelumnya langsung tidak berlaku** (`GET` token lama: 404 `token not found`); hanya token TERAKHIR yang hidup |
| e1 | satu kanal sah + satu kanal tidak dikenal | 201; kanal tidak dikenal **diabaikan diam-diam**, kanal sah tetap |
| e2 | hanya kanal tidak dikenal | 201 tetapi token punya **0 kanal** (pembeli tidak punya cara membayar) |
| e3 | `enabled_payments: []` | 201 dan **0 kanal** (bukan "semua kanal") |
| app | `enabledPaymentsFor('qris'/'va'/'card'/null')` → SDK → Snap | sama dengan hasil `curl`: kanal sesuai pemetaan; `null` = semua kanal |

### Yang disimpulkan

1. **Mekanismenya bekerja.** Token pertama untuk sebuah `order_id` yang langsung membawa `enabled_payments` membatasi Snap ke
   kanal itu. Desain E1 (token transaksi baru ditunda sampai tombol Bayar) valid.
2. **Opsi 2 (token baru untuk kode yang sama) secara teknis bisa**, tetapi **mematikan token lama**: pembeli yang jendela
   Snap-nya masih terbuka di tab lain akan gagal membayar. Karena itu E1 tidak membuat token baru bila token sudah ada
   (`Payment\Show::regenerateToken` memakai ulang `snap_token`; audit E1-3). Pertahankan.
3. **Jangan pernah mengirim daftar kosong** dan pastikan pemetaan memuat setidaknya satu kanal yang aktif di akun produksi
   (hasil e2/e3). `enabledPaymentsFor()` sudah mengembalikan `null` bila pemetaan kosong, sehingga Snap menampilkan semua kanal.
4. **Kanal yang tidak aktif di akun tidak membuat permintaan gagal** selama masih ada satu kanal sah (hasil e1).

### Keputusan pemilik sebelum `MIDTRANS_CARRY_METHOD=true`

- **Kanal aktif di akun produksi** (pertanyaan #8): cocokkan pemetaan bagian 3 dengan dasbor produksi.
- **Kanal yang belum terpetakan ke tiga pilihan layar 3** akan **tidak terjangkau** bila fitur menyala, karena Snap hanya
  menampilkan kanal terpilih. Sudah dibereskan 17 Des 2026 (keputusan pemilik): `cimb_va`, `bsi_va`, `other_va` ditambahkan ke
  pilihan Virtual Account (diverifikasi di sandbox: Snap menawarkan persis kedelapan kanal VA). `dana`, gerai (`alfamart`,
  `indomaret`), dan paylater (`akulaku`, `kredivo`) juga sudah diberi pilihan sendiri di layar 3 (keputusan pemilik, 17 Des
  2026), dengan batas nominal (gerai Rp10.000–Rp5.000.000, paylater min Rp5.000; pilihan di luar batas disembunyikan dan token
  dibuat tanpa pembatasan kanal). Diverifikasi di sandbox: tiap pilihan menawarkan persis kanalnya, dan nominal di luar batas
  jatuh ke semua kanal. **Yang masih terbuka sebelum menyalakan fitur:** cocokkan kanal dan batas nominal dengan akun
  **produksi**. Bila SEMUA kanal sebuah pilihan tidak aktif di produksi (mis. `dana` dan pilihan DANA), pilihan itu tetap tampil
  tetapi token-nya punya 0 kanal (hasil e2): hapus pilihan yang tidak aktif dari `config/checkout.php`. Selama belum selesai
  dicocokkan, biarkan fitur mati: Snap menampilkan semua kanal (perilaku sekarang).
