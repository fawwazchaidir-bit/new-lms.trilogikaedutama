# Audit Draf Kontrak Integrasi LMS → FMS v1

Tanggal: 20 Des 2026 · Auditor: Claude
Dokumen yang diaudit: `docs/KONTRAK-INTEGRASI-LMS-FMS-v1.md`, commit `52b6d9a`, branch `claude/jolly-brown-k2zgu0` (status DRAFT)
Dicocokkan dengan kode LMS di `main` @ `1f9a233`

## 1. Putusan

**Arah disetujui, kunci setelah koreksi A1–A5 dimasukkan.** Koreksi A1 dan A2 wajib, karena tanpa keduanya bisa ada uang masuk tanpa kwitansi atau kode uang D3 ikut berubah.

Yang sudah tepat dan dipertahankan:
- fase 1 hanya checkout LMS, dipicu transaksi lunas, bukan `/enroll` web utama (tidak ada pencatatan ganda);
- outbox dengan flag kirim bawaan mati dan status per target (staging/produksi);
- 422 tidak di-retry dan masuk "perlu ditinjau";
- mode bayangan lalu backfill sejak 1 Jan, bukan input manual;
- tugas FMS dikembangkan di branch selama pembekuan 23 Des – 5 Jan.

Dokumen ini menggantikan `docs/KONTRAK-INTEGRASI-LMS-FMS.md` (rancangan auditor 18 Des). Lihat bagian 4.

## 2. Koreksi

### A1 — WAJIB: kunci idempotensi per transaksi LMS, bukan per `order_id` Midtrans

**Fakta di kode:**
- `order_id` Midtrans = `transactions.code`, dan kode ini bisa berganti. Saat pembeli memasang promo, kode baru terbit (`CheckoutService`, `order_id => $newCode`), dan kode lama disimpan di `transaction_codes`.
- Pembayaran lewat kode lama diterima oleh `applyOldCodePayment` (D3).
- Bila dua kode untuk satu transaksi sama-sama dibayar, transaksi tercatat sebagai **pembayaran ganda**: uang masuk dua kali, akses hanya sekali, dan ditandai perlu tinjauan.

**Akibat bila kunci = `midtrans:<order_id>`:**
- Satu transaksi bisa punya dua `order_id` yang lunas.
- Uang kedua masuk Saldo Midtrans tanpa kwitansi dan tanpa jejak di FMS, sehingga baru ketahuan saat selisih harian (F-5).

**Ubah menjadi:**
- `Idempotency-Key: lms-tx:<transactions.id>`, dan FMS menjaga unik di kolom `lms_transaction_id`.
- `order_id` di payload diisi **kode yang benar-benar dibayar** (`gateway.order_id`), bukan kode aktif.
- Transaksi yang ditandai `needs_review_at` (D3: nominal tidak cocok, pembayaran ganda) **tidak** dikirim otomatis.
  - Outbox mencatatnya dengan status `perlu_ditinjau` dan alasannya.
  - Admin LMS menyelesaikannya dulu. Uang ganda dikembalikan lewat refund Midtrans oleh finance, bukan dibuatkan kwitansi.
- Tambahkan kode alasan `DUPLICATE_PAYMENT` di daftar §3 untuk dipakai di sisi LMS (bukan respons FMS).

### A2 — WAJIB: baris outbox dibuat tanpa menyunting kode uang D3

L-1 benar meminta baris outbox dibuat di transaksi DB yang sama saat lunas. Caranya jangan menyunting `CheckoutService::applyGatewayStatus`, `applyOldCodePayment`, atau logika `transaction_codes` / `needs_review_at`.

Pakai **satu titik** saat status transaksi berubah menjadi lunas (`Transaction::PAID_STATUSES`), misalnya model event `updated` yang memeriksa `wasChanged('status')`. Event ini berjalan di dalam transaksi DB yang sama, sehingga mencakup semua jalur lunas:
- webhook Midtrans;
- pembayaran lewat kode lama;
- sinkron status oleh admin (`TransactionManager`);
- `ReconcileTransactions`;
- pelunasan manual oleh admin.

Wajib di PR:
- semua test D3 yang sudah ada tetap hijau **tanpa diubah**;
- test baru untuk setiap jalur di atas, termasuk webhook berulang yang tidak boleh membuat baris kedua.

### A3 — Pembagian harga bundle per item harus tertulis

Kontrak mewajibkan total `net_amount` = `gross_amount` tetapi tidak menyebut cara membagi harga bundle. LMS sudah punya aturan untuk `item_details` Midtrans (`CheckoutService`, sekitar baris 238–251): harga bundle dibagi rata per kursus, dibulatkan, dan sisa pembulatan ditambahkan ke **item pertama**.

Tulis aturan yang sama di §3, dan pakai satu fungsi bersama di LMS supaya tagihan Midtrans dan payload FMS selalu sama. Diskon promo pada bundle mengikuti aturan yang sama (dibagi rata, sisa ke item pertama).

### A4 — Nominal = yang ditagih Midtrans, rupiah bulat

Harga kursus di LMS bisa berpecahan (mis. 99.999,50). Snap menagih rupiah bulat (`Transaction::snapCents`).

`gross_amount` dan `net_amount` harus berasal dari nominal yang **ditagih**, yaitu `gross_amount` Midtrans untuk kode yang dibayar, bukan `transactions.amount` mentah. Bila keduanya berbeda di luar pembulatan, transaksi sudah ditandai D3 (A1) dan tidak dikirim.

### A5 — Prasyarat yang belum disebut: paket rilis Gelombang 3a harus live sebelum 1 Jan 2027

- L-4 mewajibkan masa akses 365 hari untuk penjualan mulai 1 Jan, dan FMS menolak akses tanpa batas (`ACCESS_PERIOD_INVALID`).
- Kolom `courses.access_duration_days` (E17) sudah ada di `main`, tetapi **produksi masih `412bcce`** (Paket D), yang belum punya kolom itu.

Bila paket 3a belum di-deploy sebelum 1 Jan, penjualan sejak 1 Jan tercatat dengan akses tanpa batas dan akan ditolak saat backfill.

Tambahkan di §7 Jadwal:
- **"Sebelum 31 Des: rilis Paket E Gelombang 3a ke produksi, admin mengisi 365 hari di semua kursus yang dijual, dan satu pembelian uji membuktikan `expires_at` terisi."**
- Untuk transaksi Januari yang terlanjur tanpa periode, backfill memakai `access_start = paid_at` dan `access_end = paid_at + 365 hari`. Hal ini harus disetujui finance dan dicatat di outbox.

## 3. Catatan kecil

- **C1. Batas Rp 5.000.000 (L-5):** pakai "tandai", bukan "cegah". Pesanan di atas batas tetap boleh dibeli dan masuk "perlu ditinjau", lalu finance menangani e-meterai. Harga e-learning saat ini jauh di bawah batas, jadi menolak pembeli tidak sebanding dengan risikonya.
- **C2. Mode bayangan:** LMS produksi mengirim data pembeli asli (nama, email, NPWP) ke FMS staging. Syaratnya:
  - staging hanya bisa diakses tim internal;
  - data uji dihapus setelah mode bayangan selesai;
  - kredensial HMAC staging dan produksi berbeda.
- **C3. Perpanjangan akses:** `access_start` untuk perpanjangan = tanggal habis akses lama, sesuai E17 (keputusan pemilik: beli ulang memperpanjang, boleh dalam 30 hari terakhir). Peserta dari web utama (tanpa batas) tidak masuk feed (§2).
- **C4. Refund:** kontrak menyebut refund "dicatat di FMS". Tambahkan bahwa LMS **tidak** mengirim apa pun saat refund pada v1, dan akses dicabut manual oleh admin seperti sekarang. Ini mencegah developer membangun alur refund yang tidak diminta.
- **C5. `payment_method`:** isi dari `payment_type` Midtrans apa adanya (mis. `qris`, `bank_transfer`, `credit_card`). FMS tidak boleh menolak nilai yang tidak dikenal.

## 4. Dokumen yang digantikan

| Dokumen | Status |
|---|---|
| `docs/KONTRAK-INTEGRASI-LMS-FMS.md` (rancangan auditor 18 Des, endpoint `participant-payments`, alur invoice bayar belakangan) | **DIGANTIKAN** oleh v1. Dipertahankan sebagai arsip |
| Paket E bagian 8.8 (E14) | Diganti tugas LMS **L-1 s.d. L-6** di kontrak v1 + koreksi audit ini |
| Paket E bagian 8.9 (E15 invoice perusahaan bayar belakangan) | **DIBATALKAN** sesuai keputusan finance 3: invoice perusahaan manual oleh Admin FMS. Kode yang sudah memeriksa `payment_channel = corporate_invoice` (E10) aman dibiarkan karena kolomnya tidak pernah ada |

## 5. Langkah berikutnya

1. Penyusun kontrak memasukkan A1–A5 (dan C1–C5 bila disetujui) ke `KONTRAK-INTEGRASI-LMS-FMS-v1.md`, lalu status diubah dari DRAFT menjadi DISETUJUI.
2. Developer LMS mengerjakan L-1 s.d. L-6 dalam satu PR dari `main` setelah rilis 3a. Auditor mengaudit PR itu seperti PR Paket E.
3. Auditor menyiapkan paket rilis Gelombang 3a + checklist deploy, target live sebelum 31 Des (A5).

## 6. Audit ulang: PR #45, kontrak v1 DISETUJUI (21 Des 2026)

Head `b2e7b8e`, satu berkas `docs/KONTRAK-INTEGRASI-LMS-FMS-v1.md`. Isinya hanya dokumentasi, jadi tidak perlu CI.

**Putusan: layak merge.** A1–A5 dan C1–C5 masuk lengkap, dan tabel perubahannya ada di §10.

Tambahan penyusun yang dicek auditor ke kode di `1f9a233`:
- Status lunas hanya ditulis di **satu tempat**: `CheckoutService::applyGatewayStatus` (`$tx->update(['status' => 'paid', ...])`), di dalam `DB::transaction`. Pelunasan manual admin (`TransactionManager`) juga lewat fungsi itu dengan `payment_type = manual`. Tidak ditemukan update massal lewat query builder ke status lunas. Jadi observer `updated` + `wasChanged('status')` menangkap semua jalur. **Benar.**
- `Transaction::paidMoment()` ada. **Benar.**
- Pada pelunasan manual, `raw_response.gross_amount` = `transactions.amount`, yang bisa berpecahan. Ini aman karena baris manual berstatus `perlu_ditinjau` (`MANUAL_PAYMENT`).

**Catatan A1-b (untuk PR L-1; tidak mengubah API FMS, jadi tidak perlu membuka kunci kontrak):**
- Pembayaran ganda selalu terjadi **sesudah** transaksi lunas. D3 (`flagDuplicatePayment`) menandai `needs_review_at` pada transaksi yang biasanya sudah punya baris outbox **terkirim**.
- Aturan L-1 sekarang hanya memindahkan baris yang **belum** terkirim ke `perlu_ditinjau`. Akibatnya uang kedua tidak muncul sama sekali di halaman outbox admin LMS dan baru terlihat lewat selisih harian F-5.
- **Wajib di PR L-1:** bila `needs_review_at` terisi pada transaksi yang barisnya sudah terkirim, buat entri tinjauan terpisah yang tidak dikirim ke FMS, dengan status `perlu_ditinjau`, alasan `DUPLICATE_PAYMENT`, kode yang dibayar, dan nominalnya. Finance melihatnya di daftar yang sama lalu memproses refund Midtrans.
- Ditambah test: lunas → terkirim → pembayaran kedua lewat kode lama → muncul satu entri tinjauan, tanpa kwitansi kedua.
