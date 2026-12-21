# Kontrak Integrasi LMS → FMS v1 dan Pembagian Tugas

Disusun 20 Des 2026, dikoreksi 21 Des 2026 berdasarkan `docs/AUDIT-KONTRAK-LMS-FMS-v1.md` (koreksi A1–A5 dan catatan C1–C5). **Status: DISETUJUI** (arah disetujui CEO; dikunci paling lambat 22 Des 2026). Sesudah dikunci, perubahan isi harus disepakati dua sisi (LMS dan FMS) dan dicatat di bagian 10.

Dasar: keputusan finance (lembar "Keputusan integrasi LMS–FMS"), `docs/INTEGRATION.md` dan `docs/RENCANA-AKRUAL.md` di repo FMS, serta kode LMS dan web utama (`main` @ `1f9a233`). Nama field di bawah adalah usulan; developer boleh menyesuaikan selama artinya sama dan disepakati dua sisi.

---

## 1. Keputusan yang menjadi dasar

| # | Keputusan |
|---|---|
| 1 | Satu kwitansi lunas per **transaksi LMS**, otomatis. Seri nomor terpisah dari invoice B2B (mis. `LMS-2027-000123`). Tinjauan harian berbasis pengecualian. |
| 2 | Pendapatan diakui selama masa akses (SAK EMKM). Masa akses 1 tahun untuk pembeli checkout LMS. Dasar pajak = Penjualan (saat dibayar), jadi FMS menyediakan laporan Penjualan dan Pendapatan Diakui. |
| 3 | Lembaga Non-PKP, tidak ada faktur pajak. Kwitansi atas nama perusahaan cukup. Invoice resmi tetap via email finance dan diinput manual Admin di FMS, dengan mencantumkan nomor kwitansi LMS (tidak boleh menambah pendapatan baru). Transaksi di atas Rp 5.000.000 (batas e-meterai) **tidak ditolak**: ditandai "perlu ditinjau" dan finance menangani e-meterai (C1). |
| 4 | Uang masuk ke akun kliring "Saldo Midtrans". Biaya Midtrans dicatat saat settlement lewat rekonsiliasi bank FMS yang sudah ada. |
| 5 | Jasa pelatihan/e-learning dibebaskan dari PPN (terverifikasi). Tidak ada perhitungan PPN di sistem. Bila omzet melewati Rp 4,8 M, faktur memakai kode 08. Form NIK/NPWP semua pembeli belum dibangun. |
| 6 | Tanggal pembukuan 1 Jan 2027. Go-live teknis menyusul setelah lolos uji staging. Transaksi yang terlewat di-backfill, bukan diinput manual. |
| 7 | Satu produk per kelas e-learning yang aktif dijual, kode `EL-[program]-[level]`. |
| 8 | Fase 1 hanya penjualan checkout LMS. Penjualan web utama (BNSP, DP, manual) tetap proses sekarang. |

## 2. Ruang lingkup v1

**Masuk:** transaksi lunas di checkout LMS (Midtrans), termasuk bundle (satu pesanan, beberapa item), dan transaksi yang dilunasi lewat kode lama yang diterima D3 (satu kali per transaksi, lihat §3).

**Tidak masuk:**
- Penjualan web utama. Pemicu pengiriman adalah transaksi lunas di checkout LMS, **bukan** panggilan `/enroll` dari web utama. Kalau dibalik, penjualan web utama bisa tercatat dua kali. Peserta dari web utama (akses tanpa batas) tidak masuk feed.
- Transaksi Rp 0 (kelas gratis, voucher 100%): tidak dikirim, tidak ada kwitansi.
- Transaksi yang ditandai perlu tinjauan oleh D3 (`needs_review_at`: nominal tidak cocok, pembayaran ganda): **tidak dikirim otomatis**, dicatat di outbox dengan status `perlu_ditinjau` (A1, lihat §3 dan §5 L-1).
- **Refund (C4): LMS tidak mengirim apa pun saat refund pada v1.** Finance mengerjakan refund di Midtrans, admin LMS mencabut akses secara manual seperti sekarang, dan pencatatan nota kredit di FMS mengikuti proses finance di sisi FMS (bukan bagian kontrak ini). Tidak ada alur refund yang perlu dibangun di LMS.
- Settlement dan biaya Midtrans: lewat rekonsiliasi bank FMS.
- Invoice perusahaan: manual oleh Admin FMS, lewat alur FMS yang sekarang.

**Berlaku untuk:** transaksi lunas bertanggal 1 Jan 2027 00.00 WIB atau sesudahnya.

## 3. Kontrak API

**Endpoint:** `POST https://<domain-fms>/api/integration/v1/lms-sales`

**Autentikasi:** skema `FMS1-HMAC-SHA256` sesuai `docs/INTEGRATION.md` (header `X-FMS-*`, nonce, tanda tangan). Contoh klien: `docs/examples/fms-client.php`.

**Idempotency-Key (A1):** `lms-tx:<transactions.id>` (id transaksi LMS, bilangan bulat), mis. `lms-tx:4567`. Kunci ini stabil untuk **satu penjualan = satu transaksi LMS**, tidak berubah walau kode transaksi berganti. FMS menjaga keunikan di kolom `lms_transaction_id` (lapis kedua di samping kunci idempotensi) dan menolak permintaan yang header kuncinya tidak sama dengan `lms_transaction_id` di body (400). `order_id` Midtrans **bukan** kunci: disimpan dan diindeks di FMS hanya untuk mencocokkan dengan laporan Midtrans.

> Alasan: `order_id` di LMS = `transactions.code`, dan kode itu bisa berganti (memasang promo menerbitkan kode baru; D3 menerima pembayaran lewat kode lama). Satu transaksi bisa punya dua `order_id` yang sama-sama lunas (pembayaran ganda). Dengan kunci per `order_id`, uang kedua masuk Saldo Midtrans tanpa kwitansi dan tanpa jejak di FMS.

**Body:**

```json
{
  "event": "sale.paid",
  "source": "lms_checkout",
  "lms_transaction_id": 4567,
  "order_id": "KODE-YANG-BENAR-BENAR-DIBAYAR",
  "midtrans_transaction_id": "…",
  "paid_at": "2027-01-12T14:03:22+07:00",
  "payment_method": "qris",
  "gross_amount": 299000,
  "voucher_code": null,
  "buyer": { "name": "Nama Pembeli", "email": "pembeli@contoh.id" },
  "company": { "is_company_paid": true, "name": "PT Contoh", "npwp": "00.000.000.0-000.000" },
  "items": [
    {
      "product_code": "EL-PTOT-L4",
      "lms_course_id": 123,
      "title": "E-Learning Professional Trainer ToT Level 4",
      "list_price": 299000,
      "discount": 0,
      "net_amount": 299000,
      "access_start": "2027-01-12T14:03:22+07:00",
      "access_end": "2028-01-12T14:03:22+07:00"
    }
  ]
}
```

**Aturan isi:**
- **`order_id` (A1):** kode yang **benar-benar dibayar** (`order_id` pada notifikasi Midtrans yang melunasi, tersimpan di `transactions.raw_response`), bukan kode aktif transaksi. Bila tidak ada (pelunasan manual, lihat L-1), diisi `transactions.code`.
- **Nominal (A4):** rupiah bulat (integer). `gross_amount` = **yang ditagih Midtrans** untuk kode yang dibayar, yaitu `gross_amount` pada notifikasi/status Midtrans (disimpan di `raw_response`, berbentuk teks desimal seperti `"299000.00"`, dibulatkan ke integer), **bukan** `transactions.amount` mentah. Alasannya: harga LMS bisa berpecahan (mis. 99.999,50), sedangkan Snap menagih rupiah bulat (`Transaction::snapCents`). `gross_amount` = jumlah `net_amount` semua item. Bila nominal Midtrans berbeda dari nominal kode itu di luar pembulatan, D3 sudah menandai transaksi (`needs_review_at`) dan transaksi itu tidak dikirim.
- **Pembagian harga bundle per item (A3):** satu fungsi bersama di LMS dipakai oleh pembuat `item_details` Midtrans dan pembuat payload FMS, supaya keduanya selalu sama dan tidak memicu `AMOUNT_MISMATCH`. Aturannya sama dengan `item_details` bundle sekarang (`CheckoutService::findOrCreateBundleTransaction`): sebuah nominal bulat `T` dibagi rata ke `n` kursus, tiap item `round(T / n)`, **sisa pembulatan (`T − jumlah` item, bisa negatif) ditambahkan ke item pertama**. Dipakai tiga kali: `list_price` per item = bagi(harga bundle bulat, n); `discount` per item = bagi(total diskon promo, n) dengan total diskon = harga bundle bulat − `gross_amount`; `net_amount` = `list_price` − `discount`. Dengan begitu jumlah `net_amount` selalu = `gross_amount`. Fungsi tidak boleh menghasilkan nilai negatif untuk satu item (untuk diskon sangat kecil, pakai pembagian lantai dengan sisa ke item pertama), dan wajib punya tes: n = 1, tidak habis dibagi, harga berpecahan, diskon kecil. Catatan fakta kode: setelah promo dipasang, token Snap yang baru hanya membawa **satu** baris item untuk seluruh bundle (`regenerateSnap`); FMS tetap menerima pecahan per kursus, dan yang wajib sama di dua sisi adalah jumlahnya.
- **`payment_method` (C5):** diisi apa adanya dari `payment_type` Midtrans (mis. `qris`, `bank_transfer`, `credit_card`). FMS **tidak boleh menolak** nilai yang tidak dikenal.
- `company` boleh `null` bila pembeli individu. `npwp` dan `name` terisi bila `is_company_paid` true.
- **`access_start` / `access_end`** = periode yang dibeli oleh transaksi ini, dihitung dengan aturan yang sama dengan pemberian akses LMS (`Enrollment::grantByPurchase` dan `extendedExpiry`, E17). `access_end` = `access_start` + `courses.access_duration_days` hari (365 hari, bukan "tanggal yang sama tahun depan"; selalu pakai nilai yang dihitung LMS). **Pembelian baru atau diaktifkan lagi dari `cancelled`:** `access_start` = saat pembelian. **Perpanjangan (C3):** bila akses lama masih berlaku (boleh dalam 30 hari terakhir, E17), `access_start` = **tanggal habis akses lama**; bila akses lama sudah habis, LMS memulai dari sekarang, jadi `access_start` = saat pembelian (masa kosong di antaranya tidak diakui sebagai pendapatan). Wajib terisi (akses tanpa batas tidak diterima).
- `paid_at` = `Transaction::paidMoment()` (`paid_at`, lalu `settlement_time` Midtrans, lalu `updated_at`).
- Satu pesanan boleh punya banyak item (bundle); tiap item punya kode produk dan periode sendiri.

**Respons:**

| Kode | Arti | Tindakan LMS |
|---|---|---|
| 201 | Kwitansi dibuat; berisi `receipt_number` | Tandai terkirim |
| 200 | Pengiriman ulang yang sama (idempoten); isi sama dengan sebelumnya | Tandai terkirim |
| 422 + `reason` | Ditolak karena data: `PERIOD_CLOSED`, `PRODUCT_CODE_UNKNOWN`, `AMOUNT_MISMATCH`, `AMOUNT_OVER_LIMIT`, `ACCESS_PERIOD_INVALID`, `BEFORE_START_DATE` | **Jangan retry.** Tandai "perlu ditinjau" dan beri tahu finance |
| 401 / 400 | Tanda tangan atau kunci idempotensi salah | Jangan retry berulang; periksa konfigurasi |
| 409 / 429 / 5xx / timeout | Gangguan sementara (409 `IDEMPOTENCY_IN_PROGRESS`: tunggu `Retry-After`) | Retry dengan **Idempotency-Key yang sama**, **isi yang sama persis**, nonce dan tanda tangan baru. Jeda bertahap (1 mnt, 5 mnt, 30 mnt, 2 jam, 6 jam, lalu harian) |

Daftar kode galat umum mengikuti `docs/INTEGRATION.md` §3. Isi payload dibekukan di outbox saat baris dibuat dan tidak diubah antar-percobaan (pengiriman ulang dengan isi berbeda ditolak FMS sebagai `IDEMPOTENCY_KEY_REUSED`).

**Status outbox dan alasan di sisi LMS** (bukan respons FMS; nama usulan):

| Status | Arti |
|---|---|
| `menunggu` | Belum terkirim atau sedang di-retry |
| `terkirim` | FMS menjawab 201/200 |
| `gagal` | 401/400 (konfigurasi): berhenti sampai diperbaiki |
| `perlu_ditinjau` | Tidak dikirim otomatis. Alasan (`alasan_kode`): `DUPLICATE_PAYMENT` (pembayaran ganda, ditandai D3), `NEEDS_REVIEW` (D3 lain, mis. nominal tidak cocok; salin `needs_review_note`), `OVER_LIMIT` (di atas Rp 5.000.000), `PRODUCT_CODE_MISSING` (kursus tanpa kode produk), `MANUAL_PAYMENT` (pelunasan manual), atau alasan dari 422 FMS |

Transaksi `perlu_ditinjau` diselesaikan admin LMS dan finance dulu. **Uang ganda dikembalikan lewat refund Midtrans oleh finance, bukan dibuatkan kwitansi.**

## 4. Aturan pencatatan di FMS

- Satu kwitansi lunas per **`lms_transaction_id`**, seri `LMS-YYYY-NNNNNN` terpisah dari invoice B2B. Tanggal = `paid_at` (WIB). Pelanggan = perusahaan bila diisi, selain itu pembeli.
- Uang masuk ke akun kliring "Saldo Midtrans". Kode akun ditentukan Finance Manager.
- Buku akrual: nilai masuk Pendapatan Diterima di Muka, lalu diakui harian dari `access_start` sampai `access_end` ke akun pendapatan e-learning. Periode ini memenuhi aturan FMS bahwa tiap baris invoice wajib punya periode program (K-3).
- Tanpa PPN. Tanpa faktur pajak.
- Buku kas tidak boleh bergeser (aturan main §2 `RENCANA-AKRUAL.md`). Cara akun kliring ditampilkan di buku kas perlu dipastikan developer FMS memenuhi aturan itu.
- Transaksi bertanggal di bulan yang sudah ditutup ditolak (`PERIOD_CLOSED`) dan muncul di daftar "perlu ditinjau".
- Backfill: transaksi bertanggal lampau (Januari) diterima selama periodenya belum ditutup.
- `payment_method` disimpan apa adanya; nilai yang tidak dikenal tidak ditolak (C5).

## 5. Tugas LMS

Dikerjakan **dalam satu PR dari `main`, sesudah rilis Paket E Gelombang 3a** (§7). Flag `FMS_SYNC_ENABLED` bawaannya **mati**: outbox terisi, tidak ada yang dikirim. PR diaudit seperti PR Paket E.

| # | Tugas |
|---|---|
| L-1 | **Outbox pengiriman (A1, A2).** Tabel antrean berisi payload lengkap per **transaksi LMS** (`lms_transaction_id` unik per target). Status dicatat **per target** (staging dan produksi terpisah), nilai status di §3. Halaman admin menampilkan jumlah menunggu, gagal, dan perlu ditinjau. **Titik pembuatan baris (A2):** satu observer model `Transaction` yang menangkap event `updated` dengan `wasChanged('status')` saat status berpindah dari bukan-lunas ke lunas (`Transaction::PAID_STATUSES`) dan nominal yang ditagih > 0, lalu menulis baris outbox **di dalam transaksi DB yang sama**. Event model berjalan sinkron di dalam `save()`, jadi baris outbox dan status lunas commit atau batal bersama. Dicek di `main` @ `1f9a233`: semua jalur lunas lewat `CheckoutService::applyGatewayStatus` → `$tx->update(...)` di dalam `DB::transaction`, yaitu webhook Midtrans, pembayaran lewat kode lama (`applyOldCodePayment`), sinkron status oleh admin dan halaman tunggu/sukses (`handlePaymentSuccess`), `transactions:reconcile`, dan pelunasan manual admin. **Jangan menyunting** `CheckoutService::applyGatewayStatus`, `applyOldCodePayment`, `transaction_codes`, maupun `needs_review_at` (kode uang D3), dan daftarkan observer secara terpisah (mis. `Transaction::observe(...)` di service provider), bukan dengan menyunting `Transaction::booted()` milik D3. Syarat: observer hanya menulis ke DB (tanpa jaringan, tanpa `ShouldHandleEventsAfterCommit`); transisi ke lunas wajib lewat instans model (update massal lewat query builder tidak memicu event, dan hari ini tidak ada yang begitu). **Periode akses:** pemberian akses (`enrollFromTransaction`) berjalan **sesudah** status lunas ditulis (di dalam transaksi DB yang sama), jadi saat observer berjalan `enrollments.expires_at` belum berubah. Hitung `access_start` dan `access_end` dari keadaan enrollment saat itu dengan fungsi murni yang sama (`Enrollment::extendedExpiry`) dan `courses.access_duration_days`; hasilnya harus sama dengan `expires_at` yang kemudian disimpan `grantByPurchase` (selisih beberapa detik dapat diterima). **Isi baris:** `order_id` dari `raw_response.order_id` (kode yang dibayar; fallback `transactions.code`), `midtrans_transaction_id` dari `raw_response.transaction_id`, `gross_amount` dari `raw_response.gross_amount` (A4), item dan pembagian bundle sesuai §3 (A3). **Perlu tinjauan:** bila `needs_review_at` terisi, baris dibuat dengan status `perlu_ditinjau` (A1). Penandaan D3 bisa terjadi **sesudah** baris dibuat (di `applyGatewayStatus`, `status` lunas ditulis lebih dulu), jadi pemeriksaan diulang saat akan dikirim, dan observer tambahan pada perubahan `needs_review_at` memindahkan baris yang belum terkirim ke `perlu_ditinjau`. Baris yang sudah terkirim tidak ditarik kembali di v1. **Pelunasan manual** oleh admin (`payment_type = manual`, tanpa settlement Midtrans) ditangkap juga, dengan status awal `perlu_ditinjau` (`MANUAL_PAYMENT`): usulan bawaan, lihat §8 butir 6. |
| L-2 | **Klien pengirim** FMS1-HMAC-SHA256, kebijakan retry sesuai §3. Checkout tidak boleh terhambat bila FMS mati. |
| L-3 | **Kode produk FMS per kursus** (field baru, format `EL-…`). Kursus tanpa kode tetap bisa dibeli, tetapi transaksinya ditandai "perlu ditinjau" (`PRODUCT_CODE_MISSING`). |
| L-4 | **Masa akses:** isi `access_duration_days` = 365 untuk semua kursus yang dijual. Pastikan tidak ada kursus aktif dengan durasi kosong untuk penjualan setelah 1 Jan. Aturan baru tampil di halaman produk dan syarat pembelian. Pembeli lama tidak berubah. Prasyarat rilis dan backfill: lihat §7. |
| L-5 | **Batas Rp 5 juta (C1):** pesanan di atas Rp 5.000.000 (termasuk bundle) **tetap boleh dibeli**; transaksinya ditandai "perlu ditinjau" (`OVER_LIMIT`) dan finance menangani e-meterai. Jangan menolak pembeli. |
| L-6 | **Uji:** Midtrans sandbox end-to-end, pengiriman ulang idempoten, FMS mati lalu hidup, transaksi gagal tidak membuat baris outbox, perpanjangan akses menghasilkan periode yang benar. Tambahan dari koreksi: **semua test D3 yang sudah ada hijau tanpa diubah**; test baru **untuk setiap jalur lunas** (webhook, pembayaran lewat kode lama, sinkron admin/halaman tunggu, `transactions:reconcile`, pelunasan manual), termasuk **webhook berulang yang tidak boleh membuat baris kedua**; pembayaran ganda lewat dua kode tidak menghasilkan kwitansi kedua; `order_id` di payload = kode yang dibayar; periode di payload sama dengan `expires_at` hasil `grantByPurchase` untuk pembelian baru, perpanjangan saat akses masih berlaku, perpanjangan setelah akses habis, dan aktif ulang dari `cancelled`; `gross_amount` = nominal Midtrans untuk harga berpecahan; fungsi pembagian bundle (jumlah `net_amount` = `gross_amount`, termasuk dengan promo); transaksi `perlu_ditinjau` tidak terkirim. Sebelum FMS staging tersedia, pengujian pengiriman memakai FMS tiruan. |

**Tugas terpisah, bukan prasyarat integrasi:** aturan akses web utama sekarang tanpa batas (E17 di `EnrollmentApiController`). Untuk menerapkan 2 tahun, bagian itu diubah supaya hanya enrollment baru yang berbatas, dan panggilan ulang tidak memperpanjangnya.

## 6. Tugas FMS (dikembangkan di branch terpisah, **jangan di-merge sebelum pembekuan berakhir 5 Jan 2027**)

| # | Tugas |
|---|---|
| F-1 | Scope baru `lms-sales:write` di `src/lib/integration/scopes.ts` bersama endpoint `lms-sales` (pola `machineRoute`). |
| F-2 | Validasi payload, kunci unik **`lms_transaction_id`** di database (header `Idempotency-Key` = `lms-tx:<lms_transaction_id>`; tidak sama → 400), idempotensi, kode `reason` sesuai §3. `order_id` diindeks, bukan kunci. `payment_method` tidak dikenal **tidak ditolak** (C5). |
| F-3 | Kwitansi lunas seri LMS, jurnal kliring dan rencana pengakuan harian sesuai §4. |
| F-4 | Master produk: kode `EL-…`; produk tidak dikenal menghasilkan `PRODUCT_CODE_UNKNOWN`. |
| F-5 | Tinjauan harian berbasis pengecualian: daftar "perlu ditinjau" dan peringatan bila total harian tidak cocok dengan laporan Midtrans. |
| F-6 | Laporan **Penjualan** bulanan (dasar pajak) di samping Pendapatan Diakui. Pantauan omzet kumulatif tahun berjalan terhadap Rp 4,8 M dengan peringatan di 80% (Rp 3,84 M). Pengaturan status PKP dengan tanggal berlaku (faktur kode 08 belum dibangun). |
| F-7 | Uji pola 3 lapis repo (hitung tangan, adversarial/SQL, fuzz dengan oracle), `db:reconcile` bersih, test emas kas tidak berubah. |

## 7. Jadwal

| Kapan | LMS | FMS |
|---|---|---|
| Sampai 22 Des | Kontrak ini DISETUJUI dan dikunci | Fokus deploy buku akrual |
| **Sebelum 31 Des (prasyarat, A5)** | Paket E Gelombang 3a (`1f9a233`) live di produksi. Admin mengisi masa akses **365 hari** di semua kursus yang dijual. Satu pembelian uji membuktikan `expires_at` terisi | |
| Setelah rilis 3a sampai 5 Jan (FMS beku) | L-1 sampai L-6 dalam satu PR dari `main`, flag kirim mati | Boleh dikembangkan di branch, **tidak di-merge** |
| 6 sampai ±20 Jan | Sambung ke FMS staging, Midtrans sandbox | Merge endpoint, uji di staging |
| Sampai akhir Jan | Mode bayangan 1–2 minggu (LMS produksi ke FMS staging, finance membandingkan dengan laporan Midtrans), lalu nyalakan ke produksi dan kuras outbox sejak 1 Jan | Finance mengecek total harian |

**Prasyarat A5, alasan:** L-4 mewajibkan masa akses 365 hari untuk penjualan mulai 1 Jan, dan FMS menolak akses tanpa batas (`ACCESS_PERIOD_INVALID`). Kolom `courses.access_duration_days` (E17) sudah ada di `main`, tetapi produksi pada saat audit (20 Des) masih `412bcce` (Paket D) yang belum punya kolom itu. Tanpa rilis 3a, penjualan sejak 1 Jan tercatat dengan akses tanpa batas dan ditolak saat backfill.

**Backfill transaksi Januari tanpa periode:** untuk transaksi yang terlanjur lunas tanpa periode akses, backfill memakai `access_start = paid_at` dan `access_end = paid_at + 365 hari`, **dengan persetujuan finance**, dan perlakuan itu dicatat di baris outbox (mis. kolom catatan backfill).

**Mode bayangan (C2):** LMS produksi mengirim data pembeli asli (nama, email, NPWP) ke FMS **staging**. Syaratnya: staging hanya bisa diakses tim internal; data dihapus setelah mode bayangan selesai; kredensial HMAC staging **terpisah** dari produksi.

**Batas keras:** backfill Januari selesai sebelum tutup buku Januari.

## 8. Masih terbuka (tidak menahan developer)

1. Akun Midtrans LMS dan web utama sama atau beda (menentukan satu atau dua akun kliring, dan cara memisahkan sumber saat rekonsiliasi).
2. Konfirmasi akuntan: nomor 2 (SAK EMKM, pengakuan selama masa akses) dan perlakuan paket BNSP bila nanti web utama ikut feed.
3. Konsultan pajak: setelah PKP, apakah faktur kode 08 harus per transaksi untuk pembeli perorangan atau boleh digunggung. Pemicu: peringatan omzet 80%.
4. ~~Cek apakah jadwal pembekuan FMS (23 Des sampai 5 Jan) masih berlaku.~~ Tertutup: pembekuan FMS dikonfirmasi, developer FMS tidak merge sebelum 5 Jan.
5. Aturan akses web utama (2 tahun) sebagai tugas terpisah di LMS.
6. **Pelunasan manual oleh admin** (`payment_type = manual`): tidak ada uang masuk lewat Midtrans, sehingga kwitansi otomatis akan mendebit Saldo Midtrans tanpa settlement. Usulan bawaan dalam kontrak ini: baris outbox dibuat dengan status `perlu_ditinjau` (`MANUAL_PAYMENT`) dan finance memutuskan. Perlu konfirmasi finance sebelum L-1 dikerjakan.

## 9. Dokumen yang digantikan dan status Paket E

| Dokumen | Status |
|---|---|
| `docs/KONTRAK-INTEGRASI-LMS-FMS.md` (rancangan auditor 18 Des, endpoint `participant-payments`, alur invoice bayar belakangan) | **DIGANTIKAN** oleh v1. Dipertahankan sebagai arsip |
| Paket E bagian 8.8 (E14) | Diganti tugas LMS **L-1 s.d. L-6** di kontrak ini |
| Paket E bagian 8.9 (E15, invoice perusahaan bayar belakangan) | **DIBATALKAN** sesuai keputusan finance 3: invoice perusahaan tetap manual oleh Admin FMS. Kode yang sudah memeriksa `payment_channel = corporate_invoice` (E10) aman dibiarkan karena kolomnya tidak pernah ada |

## 10. Catatan perubahan dari draf 20 Des (hasil audit)

| Koreksi | Isi | Bagian |
|---|---|---|
| A1 | Kunci idempotensi `lms-tx:<transactions.id>`, unik di `lms_transaction_id`; `order_id` = kode yang dibayar; transaksi `needs_review_at` tidak dikirim otomatis (`perlu_ditinjau`) | §2, §3, §4, §5 L-1, §6 F-2 |
| A2 | Outbox dari satu observer `updated` + `wasChanged('status')` di dalam transaksi DB yang sama; kode uang D3 tidak disunting; test D3 tetap hijau; test per jalur lunas | §5 L-1, L-6 |
| A3 | Pembagian harga bundle: satu fungsi bersama, rata per kursus, sisa ke item pertama, diskon dibagi sama | §3 |
| A4 | Nominal = `gross_amount` Midtrans untuk kode yang dibayar (rupiah bulat) | §3 |
| A5 | Prasyarat rilis 3a, 365 hari, satu pembelian uji; backfill `paid_at` s.d. `paid_at + 365 hari` dengan persetujuan finance | §7 |
| C1 | Batas Rp 5 juta: tandai, jangan tolak | §1, §5 L-5 |
| C2 | Mode bayangan: staging internal, data dihapus, kredensial HMAC terpisah | §7 |
| C3 | Perpanjangan: `access_start` = tanggal habis akses lama bila akses masih berlaku (E17); bila sudah habis, saat pembelian | §3 |
| C4 | Refund: LMS tidak mengirim apa pun di v1; akses dicabut manual | §2 |
| C5 | `payment_method` apa adanya; FMS tidak menolak nilai tak dikenal | §3, §4, §6 F-2 |

Tambahan penyusun dari pemeriksaan kode (bukan dari daftar audit, perlu dikonfirmasi): urutan penandaan `needs_review_at` terhadap status lunas dan pemeriksaan ulang saat kirim (§5 L-1); `order_id` dan nominal dibaca dari `raw_response` karena `transaction_codes.settled_at` baru ditulis sesudah status lunas; aturan periode untuk perpanjangan setelah akses habis (mulai saat pembelian, sesuai `extendedExpiry`) dan perhitungan periode sebelum akses diberikan (§3, §5 L-1); catatan bahwa token Snap sesudah promo hanya satu baris item (§3); perlakuan pelunasan manual (§8 butir 6); 409 pada daftar retry (§3).
