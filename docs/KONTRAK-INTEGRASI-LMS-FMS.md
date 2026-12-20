# Kontrak Integrasi LMS ↔ FMS (Financial Management System)

> **DIGANTIKAN (20 Des 2026)** oleh `docs/KONTRAK-INTEGRASI-LMS-FMS-v1.md` (branch `claude/jolly-brown-k2zgu0`, commit `52b6d9a`) beserta koreksi audit `docs/AUDIT-KONTRAK-LMS-FMS-v1.md`. Endpoint `participant-payments` dan alur invoice bayar belakangan di dokumen ini **tidak dipakai**. Dokumen ini dipertahankan sebagai arsip.

**Status:** RANCANGAN v1, 18 Des 2026. Menunggu keputusan finance/pemilik di bagian 11 sebelum dikerjakan.
**Pemilik:** CEO Trilogika Edutama
**Sistem:**
- **LMS** (`fawwazchaidir-bit/new-lms.trilogikaedutama`, Laravel 11): penjualan e-learning lewat Midtrans.
- **FMS** (`fawwazchaidir-bit/triogikaedutama-inv`, Next.js 16 + PostgreSQL): aplikasi finance internal untuk invoice, pembayaran, kas & bank, buku besar, dan pajak.

**Menggantikan:** rancangan generik E14/E15 di `docs/INSTRUKSI-DEV-KONVERSI-HALAMAN-PROGRAM.md` bagian 8.8–8.9, yang mengasumsikan vendor luar dengan webhook. Bila berbeda, ikuti dokumen ini.

## 0. Ringkasan

| | Keputusan rancangan |
|---|---|
| **Arah** | **LMS memanggil FMS.** FMS tidak memanggil LMS di fase 1 (tanpa webhook). LMS menanyakan status secara berkala |
| **Otentikasi** | Skema yang **sudah ada** di FMS: `FMS1-HMAC-SHA256` (`docs/INTEGRATION.md` di repo FMS), dengan `Idempotency-Key` wajib, anti-replay, scope per kredensial, dan batas laju. Klien PHP siap pakai: `docs/examples/fms-client.php` di repo FMS |
| **Sumber kebenaran** | **LMS**: pembayaran Midtrans dan akses kelas. **FMS**: nomor invoice resmi, status pelunasan invoice perusahaan, pembukuan, dan pajak |
| **Kontrol persetujuan FMS dihormati** | Invoice **perusahaan** tetap lewat alur FMS: staf menginput/melengkapi, Finance Manager menyetujui dan menerbitkan. LMS **tidak pernah** menerbitkan invoice perusahaan sendiri |
| **Kode uang LMS (D3) tidak berubah** | Semua panggilan ke FMS terjadi **setelah** transaksi LMS lunas (setelah commit), lewat antrean `finance`. Gagal ke FMS tidak pernah memengaruhi pembayaran atau akses pembeli |

Tiga alur:
- **A. Penjualan e-learning lunas lewat Midtrans** → dicatat di FMS sebagai penjualan + pembayaran.
- **B. Pembeli minta invoice resmi** atas transaksi yang sudah lunas (E7) → FMS membuat draf invoice untuk diproses staf finance.
- **C. Invoice perusahaan, bayar belakangan** (E15) → FMS menerbitkan invoice, dan LMS membuka akses saat FMS mencatat lunas.

## 1. Kondisi FMS saat ini (dicek 18 Des 2026, commit `7a7d490`)

| Bagian | Kondisi |
|---|---|
| Lapisan integrasi mesin | **Ada:** `machineRoute({ scope })`, HMAC, idempotensi, audit atas nama `api:<keyId>`, kelola kredensial di Pengaturan → Integrasi |
| Endpoint bisnis | **Belum ada.** Hanya `GET /api/integration/v1/ping`. Scope `participant-payments:write` sudah didaftarkan tanpa endpoint |
| Webhook keluar | **Tidak ada** |
| Model pembayaran | `Payment` **selalu menempel pada `Invoice`** (`invoiceId` wajib). Jadi penjualan LMS harus punya "invoice" di FMS agar pembayarannya bisa dicatat |
| Invoice | Alur `DRAFT → SUBMITTED → ISSUED` (Finance Manager menerbitkan), dengan nomor dialokasikan saat terbit dan cakupan nomor (`numberScope`). Invoice lunas dicetak sebagai **KWITANSI** |
| Pengakuan pendapatan (buku akrual mulai 1 Jan 2027) | Tiap baris invoice punya `RevenueRecognition` `PROGRAM` (diakui proporsional selama periode program `programStart..programEnd`) atau `AT_ISSUE`. Rencana FMS sendiri (`docs/RENCANA-AKRUAL.md` §11) sudah menyebut: *"Transaksi Midtrans `paid` dari LMS dikirim sebagai pembayaran + pendapatan diterima di muka; diakui saat kelas selesai/periode akses."* |
| Pajak | `CompanySettings.isPkp` bawaan `false`. Tidak ada tarif yang diasumsikan |

## 2. Alur A — Penjualan e-learning lunas (Midtrans)

```
Pembeli bayar (Midtrans) → LMS applyGatewayStatus → transaksi PAID (sekali, D3)
    └─ setelah commit: antrekan job Finance\SyncPaidTransaction (antrean "finance")
           └─ POST FMS /api/integration/v1/participant-payments   (Idempotency-Key: lms-pay:<kode transaksi>)
                  FMS: buat invoice penjualan online (TERBIT + LUNAS, cakupan nomor khusus) + Payment ke akun kliring Midtrans
           └─ LMS simpan fms_sale_id + nomor → finance_sync_status = synced
```

**Perilaku FMS** (rekomendasi, butuh keputusan 11.1):
1. FMS membuat **satu invoice per transaksi LMS** dengan status `ISSUED` + `PAID`, di **cakupan nomor terpisah** (mis. `LMS-2027-000123`). Nomor invoice utama B2B tidak terpakai.
2. Penerbitan dilakukan **otomatis** oleh aktor sistem `api:<keyId>`, tanpa persetujuan manual. Ini aman karena uangnya sudah terverifikasi Midtrans dan tidak ada risiko piutang. Kontrolnya pindah ke **daftar tinjauan harian** penjualan online untuk Finance Manager (tidak menahan transaksi).
3. Pelanggan FMS untuk pembeli perorangan: **satu pelanggan kolektif "Peserta E-Learning (LMS)"**, dengan nama pembeli dicatat di *Product Description*. Ini menghindari ribuan data pelanggan perorangan di master FMS. Bila pembeli mengisi data perusahaan (E7), pelanggan = perusahaan itu (dicari/dibuat lewat aturan anti-duplikat FMS).
4. Baris invoice per kursus:
   - **produk** = `courses.finance_item_code` ↔ `Product.code` FMS;
   - **harga**, **diskon promo**, dan **total** sama persis dengan yang dibayar;
   - **periode program** = tanggal mulai akses s.d. `enrollments.expires_at` (E17), bila pengakuan `PROGRAM` (keputusan 11.2).
5. `Payment`:
   - nominal = `gross_amount` Midtrans (bilangan bulat rupiah);
   - tanggal = waktu lunas (`paid_at` LMS, WIB);
   - metode = kanal Midtrans;
   - referensi = `order_id` Midtrans yang benar-benar dibayar (bisa kode lama D3);
   - akun = **kas kliring "Saldo Midtrans"** (keputusan 11.4).
6. **Bundle** = satu invoice dengan satu baris per kursus. Nominal dibagi proporsional terhadap harga daftar dan dibulatkan ke bawah; sisa pembulatan masuk ke baris terakhir. Total baris harus sama persis dengan `gross_amount`.

**Yang tidak dikirim:** transaksi Rp 0 (promo 100% / gratis), transaksi bertanda `needs_review_at` sebelum diputuskan admin, dan pembayaran ganda D3. Setelah admin menyelesaikan tinjauan, transaksi dikirim lewat jalur kirim ulang.

## 3. Alur B — Permintaan invoice resmi atas transaksi yang sudah lunas (E7)

Pembeli mencentang "Dibayar oleh perusahaan?" dan mengisi nama perusahaan, NPWP, alamat, dan email penagihan.

1. Alur A tetap terjadi, dengan **pelanggan = perusahaan** (bukan pelanggan kolektif), sehingga "invoice penjualan online" atas nama perusahaan dan langsung berstatus lunas.
2. Bila perusahaan butuh **invoice resmi format B2B** (nomor seri utama + tanda tangan Finance Manager), LMS menambahkan `invoice_request: true`. FMS lalu memasukkan transaksi itu ke **antrean "Permintaan invoice dari LMS"** untuk staf finance. Staf membuat/melengkapi invoice resmi, Finance Manager menerbitkannya, dan pembayarannya menempel pada pembayaran Alur A.

   Pilihan yang lebih sederhana (keputusan 11.3): kwitansi penjualan online atas nama perusahaan (dengan NPWP) **sudah dianggap invoice resmi**, sehingga tidak ada antrean.
3. LMS menanyakan status (bagian 5.4). Begitu FMS menerbitkan, LMS menyimpan nomor invoice dan menampilkan tombol **"Unduh invoice resmi"** di riwayat pembelian. PDF diambil dari FMS oleh server LMS; tautan FMS tidak pernah diberikan ke browser.
4. **Email ke `finance@trilogikaedutama.id` (E7)** tetap berjalan sebagai cadangan sampai integrasi ini live. Setelah itu dimatikan lewat konfigurasi.

## 4. Alur C — Invoice perusahaan, bayar belakangan (E15)

```
Pembeli pilih "Invoice perusahaan" (layar 3)
  → LMS buat transaksi pending + payment_channel=corporate_invoice (tanpa Snap, tanpa akses)
  → POST FMS /api/integration/v1/invoice-requests  (kind=pay_later, Idempotency-Key: lms-inv:<kode>)
        FMS: draf invoice SUBMITTED di antrean staf → Finance Manager terbitkan → invoice dikirim ke billing_email (oleh FMS / staf)
  → LMS polling GET /invoice-requests/{kode}: SUBMITTED → ISSUED (nomor, jatuh tempo) → paymentStatus PAID
        LMS: lunasi lewat jalur pelunasan D3 yang sama (kunci baris, cocokkan nominal, akses sekali, email sekali, Purchase sekali)
```

Aturan:
1. **Nominal ditentukan LMS** (harga setelah promo). FMS **tidak boleh** menerbitkan dengan nominal berbeda tanpa membatalkan permintaan. Bila nominal terbit ≠ nominal LMS, LMS menandai `needs_review_at` (sama seperti D3).
2. **Pelunasan sebagian** (`PARTIALLY_PAID`) **tidak** membuka akses. Akses baru dibuka saat `PAID`.
3. **Pembatalan di FMS** (`CANCELLED`) → transaksi LMS ditandai `cancelled` (bila belum lunas) atau `needs_review` (bila sudah lunas). LMS **tidak pernah** mencabut akses otomatis.
4. **Jatuh tempo** mengikuti standar B2B FMS (keputusan 11.5). LMS hanya menampilkannya.
5. Transaksi `corporate_invoice` dikecualikan dari kedaluwarsa otomatis 24 jam, `transactions:reconcile` Midtrans, tombol Sync Midtrans, dan pengingat checkout (sesuai instruksi E15).

## 5. Spesifikasi endpoint FMS (dibangun di repo FMS)

Semua endpoint memakai `machineRoute` FMS: alamat dasar `https://<domain-fms>/api/integration/v1`, header `X-FMS-*`, `Idempotency-Key` wajib untuk POST, respons sukses `{ "data": … }`, dan galat `{ "error": { code, message, requestId } }` (`docs/INTEGRATION.md` FMS §3). Nominal selalu **bilangan bulat rupiah** (string angka di JSON agar aman untuk BigInt). Tanggal `YYYY-MM-DD` (WIB), waktu ISO-8601 dengan zona waktu.

### 5.1 `POST /participant-payments` — scope `participant-payments:write` (sudah terdaftar)

Kunci alami unik di FMS: `source` + `transactionCode`.

```json
{
  "source": "lms",
  "transactionCode": "TRX-01J...",
  "paidOrderId": "TRX-01J...",
  "paidAt": "2027-01-05T10:15:00+07:00",
  "grossAmount": "299000",
  "channel": "bank_transfer:bca",
  "buyer": { "name": "Rina Kusuma", "email": "rina@contoh.com", "phone": "6281234567890" },
  "company": null,
  "invoiceRequest": false,
  "promoCode": "HEMAT10",
  "items": [
    {
      "productCode": "ELRN-TOT4",
      "title": "Professional Trainer (ToT Level 4) — E-Learning Mandiri",
      "listPrice": "299000",
      "discount": "0",
      "amount": "299000",
      "accessStart": "2027-01-05",
      "accessEnd": "2028-01-05"
    }
  ]
}
```

- `company` (bila diisi): `{ "name", "npwp", "address", "billingEmail" }`. NPWP berisi 15/16 digit tanpa tanda baca.
- `accessEnd` bernilai `null` untuk akses tanpa batas (pengakuan pendapatan mengikuti keputusan 11.2).
- **Validasi FMS:**
  - jumlah `items[].amount` = `grossAmount`;
  - `productCode` dikenal dan aktif;
  - `grossAmount` > 0;
  - tanggal `paidAt` tidak di bulan yang sudah ditutup buku. Bila sudah ditutup, FMS menjawab `409 PERIOD_CLOSED`, dan LMS menandai sinkronisasi gagal untuk ditangani finance manual.
- **Respons 201:**

```json
{ "data": { "saleId": "uuid", "invoiceNumber": "LMS-2027-000123", "status": "ISSUED", "paymentStatus": "PAID", "invoiceRequestStatus": null } }
```

- **Galat bisnis:** `422 VALIDATION` (rincian per field), `422 UNKNOWN_PRODUCT`, `409 PERIOD_CLOSED`, `409 DUPLICATE_DIFFERENT_PAYLOAD` (kunci alami sama, isi berbeda).

### 5.2 `GET /participant-payments/{transactionCode}` — scope `participant-payments:read` (baru)

Membaca hasil Alur A/B untuk rekonsiliasi dan polling Alur B. Respons: `saleId`, `invoiceNumber`, `grossAmount`, `paymentStatus`, dan bila ada permintaan invoice resmi: `invoiceRequest { status: QUEUED|SUBMITTED|ISSUED|CANCELLED, officialInvoiceNumber, issuedAt, pdfAvailable }`.

### 5.3 `POST /invoice-requests` — scope `invoice-requests:write` (baru)

Alur C (`kind: "pay_later"`). Badan sama dengan 5.1, **tanpa** `paidAt`/`paidOrderId`/`channel`, dengan `company` wajib dan `kind`. FMS membuat draf invoice berstatus `SUBMITTED` di antrean staf. Respons 201: `{ requestId, status: "SUBMITTED" }`. Kunci alami: `source` + `transactionCode`.

### 5.4 `GET /invoice-requests/{transactionCode}` — scope `invoice-requests:read` (baru)

```json
{ "data": {
  "status": "ISSUED",
  "invoiceNumber": "00434",
  "issuedAt": "2027-01-06T09:00:00+07:00",
  "dueDate": "2027-01-20",
  "totalAmount": "299000",
  "paymentStatus": "PAID",
  "paidAmount": "299000",
  "paidAt": "2027-01-15",
  "cancelReason": null,
  "pdfAvailable": true
} }
```

### 5.5 `GET /invoices/{invoiceNumber}/pdf?transactionCode=…` — scope `invoice-requests:read`

Mengalirkan PDF invoice resmi (hanya status `ISSUED`, dan hanya bila invoice itu memang berasal dari `transactionCode` LMS tersebut). Dipanggil oleh server LMS. Pembeli mengunduh lewat rute LMS yang memeriksa kepemilikan transaksi.

### 5.6 `GET /participant-payments?date=YYYY-MM-DD` — scope `participant-payments:read`

Daftar ringkas penjualan LMS pada tanggal itu (`transactionCode`, `grossAmount`, `invoiceNumber`) untuk rekonsiliasi harian. Maksimal 500 baris per halaman (`cursor`).

### 5.7 Kredensial

**Dua kredensial terpisah** di FMS (least privilege, dan bisa dirotasi sendiri-sendiri):

| Kredensial | Scope |
|---|---|
| "LMS — penjualan" | `participant-payments:write`, `participant-payments:read` |
| "LMS — invoice perusahaan" | `invoice-requests:write`, `invoice-requests:read` |

- **Daftar IP** = IP server LMS.
- **Batas laju** 120/menit.

## 6. Pemetaan data

| LMS | FMS | Catatan |
|---|---|---|
| `transactions.code` | kunci alami `transactionCode` + referensi invoice | Selalu kode **aktif** transaksi |
| Kode yang benar-benar dibayar (bisa kode lama D3, `transaction_codes`) | `paidOrderId` → `Payment.reference` | Untuk mencocokkan settlement Midtrans |
| `transactions.amount` (setelah promo) | `grossAmount`, total invoice | Rupiah bulat |
| `courses.finance_item_code` (kolom aditif, admin) | `Product.code` | **Wajib diisi** sebelum integrasi aktif. Kursus tanpa kode → sinkronisasi gagal dan tampil di admin |
| Bundle | satu invoice, banyak baris | Alokasi proporsional (bagian 2 butir 6) |
| `enrollments` dibuat/diperpanjang (E17) | `accessStart`/`accessEnd` → periode program | Perpanjangan = penjualan baru dengan periode baru |
| `users.name/email/phone` | Product Description (pelanggan kolektif) atau kontak pelanggan perusahaan | Data pribadi seperlunya |
| `company_*` (E7) | Pelanggan perusahaan (+ NPWP) | Aturan anti-duplikat FMS (nama ternormalisasi + kota) |
| Kanal Midtrans | `Payment.method` | `qris`, `bank_transfer:bca`, `credit_card`, … |

## 7. Idempotensi dan pengiriman ulang

- **`Idempotency-Key`:**
  - Alur A/B: `lms-pay:<transactionCode>`;
  - Alur C: `lms-inv:<transactionCode>`.

  Tetap sama untuk setiap percobaan ulang. Nonce dan tanda tangan selalu baru.
- **Lapis kedua:** kunci alami unik `source + transactionCode` di FMS (aturan FMS §5 butir 2).
- **Job LMS:** `$tries = 4`, `backoff = [60, 300, 1800, 7200]`, lalu antrean **`finance`**, yang diproses **setelah** `default`. Gagal permanen → `finance_sync_status = failed`, notifikasi admin, dan tombol **"Kirim ulang"**.
- **Status FMS:** `5xx`/`429`/timeout → coba lagi. `4xx` bisnis → gagal permanen (deterministik, jangan dicoba ulang tanpa perbaikan data).

## 8. Keamanan

- **`Key ID` dan rahasia FMS** hanya di `.env` LMS (`FMS_BASE_URL`, `FMS_SALES_KEY_ID`, `FMS_SALES_SECRET`, `FMS_INVOICE_KEY_ID`, `FMS_INVOICE_SECRET`). Tidak pernah masuk repository, log, chat, atau dokumen. Kosong = integrasi mati, dan perilaku LMS tidak berubah.
- **`INTEGRATION_MASTER_KEY` FMS** diisi di server FMS sesuai `docs/INTEGRATION.md` FMS §1.
- **Data pribadi yang dikirim** hanya yang perlu untuk pembukuan dan invoice: nama, email, telepon, data perusahaan. FMS tidak mengembalikan data pribadi lain ke LMS.
- **Audit:**
  - FMS mencatat setiap perubahan atas nama `api:<keyId>`;
  - LMS mencatat setiap panggilan di tabel `finance_syncs` (tanpa rahasia, badan dipangkas, dan tanpa nomor NPWP penuh di log).
- **Jam server** kedua sisi disinkronkan NTP (selisih maksimal 300 detik).

## 9. Operasional

| Hal | Rancangan |
|---|---|
| **Polling status** (Alur B/C) | Perintah LMS `finance:poll-invoice-requests` setiap 15 menit, hanya untuk permintaan yang belum final. Karena `schedule:run` LMS belum dipasang, **pemilik menambahkan satu baris crontab**: `*/15 * * * * /usr/local/bin/ea-php82 <APP>/artisan finance:poll-invoice-requests >> ~/finance-poll.log 2>&1` |
| **Antrean** | Crontab worker produksi diubah menjadi `--queue=default,sales,finance` (antrean `sales` dari E8) |
| **Rekonsiliasi harian** | `finance:reconcile --date=…` (dry-run bawaan) membandingkan transaksi LMS lunas dengan 5.6 dan melaporkan selisih ke admin |
| **Settlement Midtrans** | Uang masuk ke akun kliring "Saldo Midtrans" di FMS. Saat Midtrans menyetorkan ke rekening bank, finance mencatat **transfer** kliring → bank dan **biaya MDR** Midtrans sebagai beban, lewat rekonsiliasi rekening koran FMS yang sudah ada |
| **Refund** | LMS belum punya refund. Refund dikerjakan manual di Midtrans dan dicatat finance di FMS (`REFUND`, yang otomatis membuat nota kredit di buku akrual). Akses kelas dicabut manual oleh admin LMS bila perlu |
| **Cut-over** | Hanya transaksi LMS yang lunas **sejak tanggal aktif integrasi** yang dikirim. Penjualan sebelumnya dicatat finance seperti sekarang. Pengiriman massal data lama: perintah terpisah `finance:backfill --from=… --dry-run`, hanya atas persetujuan finance |

## 10. Pembagian kerja

### Di repo FMS (developer FMS)

| Paket | Isi | Estimasi |
|---|---|---|
| **FMS-1** | Endpoint 5.1 + 5.2 + 5.6. Pelanggan kolektif, cakupan nomor `LMS`, penerbitan otomatis oleh sistem, akun kliring Midtrans, daftar tinjauan harian penjualan online. Test integrasi + vektor uji | 3–4 hari |
| **FMS-2** | Antrean "Permintaan invoice dari LMS" (Alur B) dan status di 5.2 | 1–2 hari |
| **FMS-3** | Endpoint 5.3 + 5.4 + 5.5 (Alur C), scope baru `invoice-requests:*` | 2–3 hari |
| **FMS-4** | Staging FMS berjalan (`fms-staging.trilogikaedutama.id`), kredensial staging untuk LMS, dan produk e-learning dibuat di master produk | 1 hari + ops |

### Di repo LMS (developer LMS), menggantikan E14/E15 lama

| Paket | Isi | Estimasi |
|---|---|---|
| **E14 (revisi)** | `FmsClient` (port `fms-client.php` FMS) di balik kontrak `FinanceGateway`. Kolom `courses.finance_item_code` + isian admin. Job `SyncPaidTransaction` (Alur A/B) setelah commit pada titik yang sama dengan `sendPaymentNotifications()`. Tabel `finance_syncs`, status dan tombol kirim ulang di admin, `finance:reconcile`, unduh invoice resmi (5.5) untuk pemilik transaksi | 4–5 hari |
| **E15 (revisi)** | Opsi "Invoice perusahaan" di layar 3. Transaksi `corporate_invoice` + pengecualiannya. `invoice-requests` (5.3). `finance:poll-invoice-requests` (5.4) dengan pelunasan lewat jalur D3 | 3–4 hari |

**Urutan:** FMS-1 + FMS-4 → E14 → uji end-to-end di staging → FMS-2 → FMS-3 → E15.
**E7 (email ke finance) tetap jadi cadangan** sampai E14 live.

## 11. Keputusan finance/pemilik yang dibutuhkan

| # | Pertanyaan | Rekomendasi |
|---|---|---|
| 11.1 | **Penjualan online LMS di FMS:** invoice per transaksi yang **terbit + lunas otomatis** (tanpa persetujuan manual, cakupan nomor `LMS`, ditinjau harian), atau rekap harian satu invoice? | **Per transaksi, otomatis.** Uang sudah pasti masuk, dan setiap pembeli punya kwitansi yang bisa dilacak. Rekap harian menyulitkan refund, permintaan invoice perusahaan, dan pencocokan Midtrans |
| 11.2 | **Pengakuan pendapatan e-learning** (buku akrual 1 Jan 2027): selama **periode akses** (12 bulan, proporsional), **saat kelas selesai**, atau **saat dibayar** (`AT_ISSUE`)? | Diputuskan bersama akuntan. LMS mengirim `accessStart`/`accessEnd`, sehingga ketiganya bisa. **Periode akses** paling sesuai prinsip K-3 FMS dan rencana FMS §11 |
| 11.3 | Untuk pembeli perusahaan yang **sudah bayar**: apakah kwitansi penjualan online atas nama perusahaan + NPWP **sudah cukup** sebagai invoice resmi, atau tetap perlu invoice seri utama yang diterbitkan Finance Manager (antrean Alur B)? | Tanyakan ke finance. Bila cukup, FMS-2 tidak perlu dikerjakan (hemat 1–2 hari) |
| 11.4 | Akun kas kliring **"Saldo Midtrans"** di FMS, dengan transfer ke bank dan biaya MDR dicatat saat settlement | **Ya.** Pendapatan tercatat bruto, biaya Midtrans terlihat jelas, dan rekonsiliasi bank tetap berjalan |
| 11.5 | **Status PKP / PPN** dan apakah harga e-learning sudah termasuk pajak; **jatuh tempo standar** invoice perusahaan | Dari finance/konsultan pajak. FMS tidak mengasumsikan tarif |
| 11.6 | **Tanggal aktif integrasi** (cut-over) | Selaras dengan awal buku akrual FMS, **1 Januari 2027**, bila FMS-1 dan E14 siap |
| 11.7 | **Kode produk FMS** untuk setiap kursus e-learning | Finance membuat produk di FMS, admin LMS mengisi `finance_item_code` |

## 12. Uji end-to-end (staging) sebelum aktif

- [ ] `GET /ping` dengan kredensial staging → 200. Tanda tangan salah → 401 `AUTH_FAILED`.
- [ ] Bayar Rp 299.000 lewat Midtrans sandbox → muncul **satu** invoice `LMS-…` terbit + lunas di FMS, dengan pembayaran di akun kliring dan nomor tersimpan di LMS.
- [ ] Webhook Midtrans 3×, tombol Sync admin, dan job diulang → tetap **satu** invoice dan **satu** pembayaran di FMS.
- [ ] Promo 10% → total FMS = nominal dibayar. Bundle 2 kursus → total baris = `grossAmount`.
- [ ] Pembayaran lewat kode lama (D3) → `Payment.reference` = kode lama, dan invoice tetap satu.
- [ ] FMS mati / 5xx → pembeli tetap mendapat akses dan email, sinkronisasi diulang otomatis, lalu tercatat setelah FMS hidup.
- [ ] Produk tidak dikenal / bulan sudah tutup buku → gagal permanen, tampil di admin, dan bisa dikirim ulang setelah diperbaiki.
- [ ] Alur C: permintaan → staf melengkapi → Finance Manager terbitkan → finance mencatat lunas → dalam ≤ 15 menit akses terbuka **sekali**, email selamat datang sekali, dan `Purchase` sekali.
- [ ] Alur C dibatalkan di FMS → transaksi LMS `cancelled`, tanpa akses.
- [ ] `finance:reconcile` hari uji → 0 selisih.
- [ ] Unduh invoice resmi oleh pemilik transaksi → berhasil. Pengguna lain → 404.
