# Instruksi Developer L-17 — Notifikasi Midtrans: abaikan yang bukan milik LMS, jaring pengaman rekonsiliasi, dan indikator kesehatan

Tanggal: 26 Des 2026 · Basis: `main` @ `9cdaef5` · Pemberi tugas: pemilik (Fawwaz)
Ukuran: kecil. **Tanpa migrasi.** Tidak mengubah kode uang D3 (`CheckoutService::applyGatewayStatus`, `applyOldCodePayment`, `flagDuplicatePayment`, `Transaction::booted`).

## 1. Latar (temuan 26 Des 2026)

- **Kolom "Payment notification URL" di dashboard Midtrans Production ternyata KOSONG.** LMS tidak memakai override/append notification URL per transaksi, sehingga **webhook LMS tidak pernah dipanggil**. Semua pembayaran baru lunas setelah admin menekan **Sync Midtrans** di menu Pembayaran.
- **Akun Midtrans dipakai bersama dengan website utama** (`trilogikaedutama.id`), yang juga mengandalkan isian dashboard. Pemilik kini mengisi dua alamat dipisah koma:
  `https://trilogikaedutama.id/api/payments/midtrans/notification,https://lms.trilogikaedutama.id/api/midtrans/callback`.
  Akibatnya **setiap notifikasi website utama juga sampai ke LMS**, dan sebaliknya.
- **Perilaku `MidtransWebhookController::handle` sekarang** (`app/Http/Controllers/Api/MidtransWebhookController.php`):
  - tanda tangan salah → 403 (benar);
  - kode tidak dikenal → **404** + `Log::warning`.
  - Akibatnya:
    1. **"Test notification URL" di dashboard Midtrans selalu gagal** (pesanan tes `payment_notif_test_…` dijawab 404).
    2. **Setiap notifikasi milik website utama dijawab 404**, sehingga Midtrans **mengirim ulang berkali-kali** dan log LMS penuh peringatan palsu.
- **Rekonsiliasi `transactions:reconcile` (Paket D3) sudah aman untuk otomatis:** dengan `--execute --yes`, ia hanya menerapkan `lunas-cocok` lewat jalur idempoten yang sama dengan webhook. Tetapi perintah ini **belum dijadwalkan**, dan keluarannya berupa tabel panjang (tidak cocok untuk log cron per jam).
- **Hasil pengecekan pemilik** (dry-run 60 hari, 26 Des): 5 pending, 0 lunas yang terlewat (4 tidak ditemukan di Midtrans, 1 expire). Tidak ada uang yang hilang.

## 2. Yang dibuat

### 2.1 Webhook: notifikasi yang bukan milik LMS dijawab 200 "diabaikan"

Di `MidtransWebhookController::handle`, **setelah** pemeriksaan tanda tangan (jangan diubah urutannya):
1. **Kode milik LMS** = `order_id` yang cocok dengan pola kode LMS: `^(TRX|BDL)-[0-9A-Z]{26}$` (ULID dari `Transaction::generateCode`). Kode format lama yang masih ada di data juga dihitung, misalnya `TRX-1793278988-474`: `^(TRX|BDL)-\d{10}-\d{1,4}$` (periksa format lama yang benar di data/tes). Tulis polanya **di satu tempat**, misalnya `Transaction::isLmsCode(string): bool`, dan pakai juga di `TransactionCode` bila relevan.
2. **Bukan kode LMS** (misalnya `payment_notif_test_…` atau pesanan website utama) → jawab **200** `{"message":"Ignored: not an LMS order"}`.
   - **Tanpa** kueri ke tabel transaksi dan **tanpa** memanggil API Midtrans.
   - Log hanya pada level `info` (bukan `warning`), tanpa data pribadi, **maksimal satu baris per order_id per jam** (pakai `Cache::add` dengan kunci hash order_id), supaya log tidak banjir.
3. **Kode LMS yang tidak ditemukan** di `transactions` maupun `transaction_codes` → **tetap 404** + `Log::warning`. Ini kasus yang memang perlu diperhatikan, dan Midtrans mengulang notifikasinya.
4. **Tanda tangan salah tetap 403**, termasuk untuk kode bukan milik LMS. Pengirim palsu tidak boleh mendapat 200.
5. Perilaku lain (status otoritatif dari API Midtrans, 503 bila pengecekan status gagal, 500 tanpa pesan exception, kode lama lewat `transaction_codes`) **tidak berubah**.

### 2.2 Rekonsiliasi terjadwal (jaring pengaman per jam)

1. Tambah opsi `--ringkas` pada `transactions:reconcile`:
   - mencetak **satu baris** ringkasan, misalnya `2026-12-26 10:23 WIB reconcile: diperiksa=5 lunas-cocok-diterapkan=0 lunas-selisih=0 lunas-ganda=0 pending=0 ditutup=1 tidak-ditemukan=4 galat=0`;
   - tanpa tabel, dan tanpa email/nama/user_id.
   - Bawaan perintah (tabel lengkap, dry-run) **tidak berubah**.
2. Bila ada **`lunas-selisih`**, **`lunas-ganda`**, atau **`lunas-cocok` yang diterapkan oleh cron**: tulis `Log::warning` (kode transaksi dan kategori saja), dan **kirim email ringkas** ke alamat admin yang sudah dipakai untuk peninjauan.
   - Pakai `FMS_REVIEW_NOTIFY_EMAIL` bila terisi, atau kunci baru `RECONCILE_NOTIFY_EMAIL` (kosong = tanpa email).
   - Maksimal satu email per kode per hari.
   - Alasannya: `lunas-cocok` yang diterapkan cron berarti **webhook gagal** untuk transaksi itu, jadi admin perlu tahu.
3. **Dokumentasikan baris cron** di `docs/ops/CRON-CPANEL.md` sebagai bagian baru (gaya bagian 13), **belum dipasang otomatis**, dan dipasang ops saat rilis:

   ```
   23 * * * * /usr/bin/flock -n "$HOME/.lms-reconcile.lock" /usr/local/bin/ea-php82 <APP>/artisan transactions:reconcile --execute --yes --days=3 --limit=100 --ringkas >> ~/lms-reconcile.log 2>&1
   ```

   Sertakan cara memeriksa tanpa menulis (tanpa `--execute`), rotasi `~/lms-reconcile.log` (pola bagian 9), dan alasan per jam (webhook adalah jalur utama; cron hanya jaring pengaman).
4. **Jangan** memakai `schedule:run` (produksi sengaja belum memasangnya).

### 2.3 Indikator kesehatan notifikasi di menu Pembayaran (admin)

- Setiap notifikasi **sah untuk kode LMS** (tanda tangan benar dan transaksi ditemukan) mencatat waktu terakhir diterima, misalnya `Cache::forever('midtrans.webhook.last_ok', now())` (atau tabel kecil bila cache tidak persisten di produksi; jelaskan pilihannya).
- Di halaman **Pembayaran** (`TransactionManager`), tampilkan baris kecil:
  - **"Notifikasi Midtrans terakhir diterima: {waktu WIB} ({x} menit lalu)"**;
  - bila belum pernah atau lebih dari 7 hari padahal ada transaksi lunas sejak itu: kotak kuning **"LMS belum menerima notifikasi Midtrans. Periksa Payment notification URL di dashboard Midtrans (Settings → Payment → Notification URL) memuat `https://lms.trilogikaedutama.id/api/midtrans/callback`."**
- Hanya admin (kewenangan L-13: `keuangan.lihat` atau setara).

### 2.4 Dokumentasi pengaturan Midtrans

Tambahkan ke `docs/ops/` (atau `docs/SOP-RILIS-CPANEL.md`) satu bagian **"Pengaturan dashboard Midtrans"**:
- isi Payment notification URL (dua alamat dipisah koma, karena akun dipakai bersama website utama);
- arti "Test notification URL" (setelah L-17 harus **hijau** untuk alamat LMS);
- cara membaca *View notification history*;
- langkah bila webhook mati (Sync per transaksi, atau `transactions:reconcile`).

## 3. Batasan

- **Tanpa migrasi** (kecuali penyimpanan indikator 2.3 memang membutuhkan tabel; bila begitu, tabel kecil aditif dan sebutkan di PR).
- Tidak mengubah kode uang D3, jalur lunas, email, FMS outbox, maupun `fetchMidtransStatus`.
- Tidak mengubah perilaku bawaan `transactions:reconcile` tanpa opsi baru.
- **Jangan mengubah test lama**, kecuali test yang mengunci "kode tidak dikenal → 404" untuk kode **bukan** milik LMS. Sebutkan satu per satu di PR beserta alasannya.

## 4. Test

1. **Webhook:**
   - tanda tangan benar + `order_id` = `payment_notif_test_xxx` → 200 "Ignored", tanpa kueri transaksi dan tanpa panggilan HTTP ke Midtrans (`Http::fake` dengan `assertNothingSent`);
   - tanda tangan benar + kode website utama (misalnya `ORD-2026…` atau UUID) → 200 "Ignored";
   - tanda tangan **salah** + kode bukan LMS → **403**;
   - tanda tangan benar + kode LMS (ULID) yang tidak ada → **404**;
   - tanda tangan benar + kode LMS format lama yang ada → diproses seperti sekarang;
   - kode lama di `transaction_codes` → diproses seperti sekarang;
   - log "Ignored" hanya sekali per order_id per jam.
2. **Rekonsiliasi:**
   - `--ringkas` mencetak satu baris tanpa PII;
   - `--execute --yes --ringkas` dengan satu `lunas-cocok` menerapkan, mencatat warning, dan mengirim satu email (bila alamat diisi); jalan kedua tidak mengirim email lagi untuk kode yang sama;
   - tanpa `--execute`: tidak ada perubahan data.
3. **Indikator:** notifikasi sah memperbarui waktu terakhir; halaman Pembayaran menampilkan baris waktu; kotak kuning muncul bila belum pernah ada notifikasi; instruktur dan peserta tidak bisa melihatnya.
4. Seluruh suite lulus di MySQL 8, dan GitHub CI hijau.

## 5. Langkah rilis (untuk checklist)

1. Pasang kode.
2. **Dashboard Midtrans Production → Settings → Payment → Notification URL:** pastikan berisi kedua alamat. Klik **Test notification URL**: alamat LMS harus berhasil (200).
3. Pasang baris cron §2.2.3. Jalankan sekali tanpa `--execute` untuk memastikan jalan.
4. Isi `RECONCILE_NOTIFY_EMAIL` (atau pastikan `FMS_REVIEW_NOTIFY_EMAIL`) bila ingin email peringatan.
5. Setelah pembayaran pertama: halaman Pembayaran menampilkan "Notifikasi Midtrans terakhir diterima: … menit lalu", dan transaksinya lunas tanpa tombol Sync.

## 6. Untuk dikonfirmasi pemilik (default dalam kurung)

| ID | Isi | Default |
|---|---|---|
| U1 | Notifikasi bukan milik LMS dijawab 200 "diabaikan" (bukan 404) | **Ya** |
| U2 | Rekonsiliasi otomatis **setiap jam**, 3 hari terakhir | **Ya** |
| U3 | Email peringatan bila cron meluluskan atau menemukan selisih/ganda | **Ya**, ke alamat peninjauan yang sama dengan FMS |
| U4 | Indikator "notifikasi terakhir diterima" di menu Pembayaran | **Ya** |

**Catatan untuk developer website utama (di luar repo ini):** disarankan perlakuan serupa. Notifikasi berkode LMS (`TRX-…`/`BDL-…`) dijawab 200 "diabaikan" oleh website utama, supaya Midtrans tidak mengirim ulang ke sana.

## 7. Keputusan pemilik (26 Des 2026)

Pemilik **menyetujui U1–U4 sesuai default**:
- **U1:** notifikasi yang bukan milik LMS dijawab 200 "diabaikan" (tanda tangan salah tetap 403; kode LMS yang tidak ditemukan tetap 404).
- **U2:** rekonsiliasi otomatis setiap jam untuk transaksi 3 hari terakhir.
- **U3:** email peringatan ke alamat peninjauan yang sama dengan FMS (`FMS_REVIEW_NOTIFY_EMAIL`, atau `RECONCILE_NOTIFY_EMAIL` bila diisi).
- **U4:** indikator "notifikasi Midtrans terakhir diterima" di menu Pembayaran, khusus admin.

Developer **tidak perlu** menulis berkas usulan keputusan untuk butir-butir ini; ajukan hanya penyimpangan baru.
