# Integrasi penjualan LMS ke FMS: outbox, pengirim, dan halaman admin (L-1 s.d. L-6)

Dokumen ringkas untuk pemilik, auditor, dan developer. Dasar: `docs/KONTRAK-INTEGRASI-LMS-FMS-v1.md` (DISETUJUI). Tidak memuat rahasia, Key ID, atau data pembeli.

**Keadaan bawaan: MATI.** Dengan `FMS_SYNC_ENABLED=false` (bawaan) setiap transaksi lunas tetap dicatat ke tabel `fms_outbox`, tetapi **tidak ada satu pun permintaan keluar** ke FMS. Checkout dan pelunasan tidak pernah memanggil FMS, jadi FMS yang mati atau salah konfigurasi tidak menghambat pembeli.

## 1. Yang dibangun

| Tugas | Isi | Berkas utama |
|---|---|---|
| L-1 Outbox | Tabel `fms_outbox` (aditif, ada `down()`), satu baris per (transaksi, target, `dedupe_key`). Observer `Transaction` (didaftarkan di `AppServiceProvider`, bukan di `Transaction::booted()` milik D3) menulis baris di dalam transaksi DB pelunasan. Payload dibekukan saat baris dibuat. | `app/Observers/TransactionFmsObserver.php`, `app/Services/Fms/FmsOutboxWriter.php`, `SalePayloadBuilder.php`, `AccessPeriodCalculator.php`, `app/Models/FmsOutbox.php`, migrasi `2026_12_25_110000_create_fms_outbox_table.php` |
| L-1 Halaman admin | Admin → **Outbox FMS** (`/admin/fms-outbox`, hanya admin, hanya baca). | `app/Livewire/Admin/FmsOutbox.php`, `resources/views/livewire/admin/fms-outbox.blade.php` |
| L-2 Pengirim | Klien FMS1-HMAC-SHA256, pengirim dengan klaim baris dan jadwal retry, perintah `fms:send-outbox`. | `app/Services/Fms/FmsClient.php`, `FmsSignature.php`, `FmsRetryPolicy.php`, `FmsOutboxSender.php`, `app/Console/Commands/SendFmsOutbox.php` |
| L-3 Kode produk | Kolom `courses.fms_product_code` (nullable), format `EL-[A-Z0-9]+(-[A-Z0-9]+)*`, diisi admin di form kursus. Kursus tanpa kode tetap bisa dibeli. | `CourseEdit`, migrasi `2026_12_25_100000_...` |
| L-4 Masa akses | Teks "Akses 12 bulan sejak pembelian" di halaman produk, ringkasan checkout, dan syarat pembelian, hanya bila `access_duration_days` terisi. Pembeli lama tidak berubah. | `App\Support\ProgramClaims::accessRule` |
| L-5 Batas Rp 5 juta | Hanya menandai (`OVER_LIMIT`); pembeli tidak ditolak dan `needs_review_at` tidak terisi oleh fitur ini. | `SalePayloadBuilder` |
| L-6 Bundle dan uji | Satu fungsi pembagi bundle untuk `item_details` Midtrans dan payload FMS; tes tiap jalur lunas. | `app/Support/BundleSplitter.php`, `tests/Feature/Fms`, `tests/Unit/Fms` |

Kode uang D3 tidak disunting (`applyGatewayStatus`, `applyOldCodePayment`, `transaction_codes`, `needs_review_at`, `Transaction::booted()`). Satu-satunya perubahan di `CheckoutService` adalah pembagian harga bundle di `findOrCreateBundleTransaction`, yang kini memanggil `BundleSplitter` dengan hasil `item_details` yang sama (dijaga tes karakterisasi).

## 2. Alur

1. **Pelunasan** (webhook, kode lama, sinkron admin, halaman tunggu/sukses, `transactions:reconcile`, pelunasan manual): saat status berpindah dari bukan-lunas ke lunas, nominal ditagih > 0, dan lunas pada atau sesudah `FMS_SYNC_START_AT`, observer menulis satu baris `sale` per target di `FMS_SYNC_TARGETS` (termasuk target yang belum dikirimi). Observer tidak memakai jaringan, tidak mengantre job, dan tidak melempar galat karena isi data yang cacat (baris dibuat `perlu_ditinjau` atau dilewati dengan peringatan log yang aman). **Galat database lain perkara**: deadlock, lock wait timeout, koneksi putus, atau galat tulis (di penulisan baris maupun di pembacaan terkunci enrollment oleh penyusun payload) **naik** dan membatalkan pelunasan, sehingga webhook dijawab 500 dan Midtrans mengulang. Menelannya berbahaya: pada deadlock InnoDB sudah membatalkan seluruh transaksi, dan sisa pelunasan (akses, kuota promo, tanda kode sudah dibayar) akan berjalan permanen di luar transaksi sementara statusnya tetap `pending`. Galat yang naik dibungkus `FmsOutboxWriteException` yang hanya membawa SQLSTATE dan kode driver (pesan `QueryException` aslinya memuat SQL beserta seluruh payload beku, yaitu nama, email, dan NPWP pembeli, dan dicatat apa adanya oleh webhook ke `storage/logs`). Transisi lunas kedua (admin menurunkan lalu melunasi lagi) tidak membuat baris kedua.
2. **Penandaan D3** (`needs_review_at`, mis. pembayaran ganda lewat dua kode): baris yang belum terkirim dipindah ke `perlu_ditinjau`. Bila penjualannya **sudah terkirim**, dibuat entri tinjauan terpisah (kind `review`, target `*`, `dedupe_key` `dup:<kode>`) yang **tidak pernah dikirim**: alasan `DUPLICATE_PAYMENT`, kode yang dibayar, dan nominalnya, supaya finance melihat uang kedua dan memprosesnya lewat refund Midtrans. Baris yang sudah terkirim tidak ditarik atau diubah. Catatan D3 bertambah satu baris tiap penandaan, jadi entri tinjauan umum (`dedupe_key` `review:<sha1 baris>`) dibuat **per baris catatan**, bukan per gabungan seluruh catatan: dua kejadian berturut-turut menghasilkan dua entri, tidak ada yang mengulang kejadian lain. Baris "Selesai ditinjau oleh admin" dan alamat email tidak disalin.
3. **Pengiriman** (`fms:send-outbox`, cron tiap menit): hanya baris `sale` berstatus `menunggu` yang sudah jatuh tempo. Sebelum kirim, keadaan diperiksa ulang (bertanda tinjauan, pembayaran ganda, manual, di atas batas, payload berubah): yang kini memenuhi alasan dipindah ke `perlu_ditinjau`, tidak dikirim.

## 3. Pengaturan `.env`

Semua dibaca lewat `config('fms.*')`. Rahasia hanya di `.env` server, **diserahkan langsung ke orang yang mengubah `.env` produksi**, bukan lewat chat, PR, atau dokumen.

| Variabel | Bawaan | Arti |
|---|---|---|
| `FMS_SYNC_ENABLED` | `false` | Saklar induk **pengiriman**. Mati: outbox terisi, nol permintaan keluar. Hanya `true`/`1`/`on`/`yes` yang menyalakan; salah ketik = mati. |
| `FMS_SYNC_TARGETS` | `staging,produksi` | Target yang barisnya **dibuat** (termasuk yang belum dikirimi, supaya produksi dapat dikuras kemudian). |
| `FMS_SYNC_SEND_TARGETS` | = `FMS_SYNC_TARGETS` | Target yang benar-benar **dikirimi** bila saklar menyala. Mode bayangan: `staging`. |
| `FMS_SYNC_START_AT` | `2027-01-01T00:00:00+07:00` | Hanya transaksi yang lunas pada atau sesudah waktu ini masuk outbox (kontrak bagian 2). |
| `FMS_ORDER_LIMIT` | `5000000` | Di atasnya baris `perlu_ditinjau` (`OVER_LIMIT`); pembeli tidak ditolak. |
| `FMS_STAGING_URL`, `FMS_STAGING_KEY_ID`, `FMS_STAGING_SECRET` | kosong | Kredensial target staging. URL penuh `https://<domain-fms>/api/integration/v1/lms-sales` (tanpa userinfo, query, atau fragmen; `http` hanya untuk host lokal). |
| `FMS_PRODUKSI_URL`, `FMS_PRODUKSI_KEY_ID`, `FMS_PRODUKSI_SECRET` | kosong | Kredensial target produksi. **Terpisah** dari staging; target A hanya memakai rahasia A. |
| `FMS_HTTP_TIMEOUT` | `12` | Batas waktu tiap permintaan (detik). |
| `FMS_SEND_BATCH` | `25` | Baris maksimal per eksekusi (`--limit` menimpanya). |

Target tanpa URL, Key ID, dan rahasia lengkap **tidak dikirimi** dan dilaporkan di halaman admin dan keluaran perintah; itu bukan galat fatal.

## 4. Cron

Satu entri crontab tersendiri (bukan antrean email, bukan `schedule:run`); keterangan lengkap di `docs/ops/CRON-CPANEL.md` bagian 13.

```cron
* * * * * /usr/local/bin/ea-php82 <APP>/artisan fms:send-outbox --limit=25 >> ~/fms-outbox.log 2>&1
```

Aman dijalankan tumpang tindih (klaim baris dengan kunci baris) dan berulang (Idempotency-Key sama). `--dry-run` menghitung tanpa mengirim dan tanpa mengubah baris; `--target=staging` membatasi target.

## 5. Status dan alasan

| Status | Arti |
|---|---|
| `menunggu` | Belum terkirim atau sedang dijadwalkan ulang. |
| `terkirim` | FMS menjawab 201/200 **dengan nomor kwitansi yang terbaca**; nomornya tersimpan. |
| `gagal` | 400/401/403 dari FMS (konfigurasi atau permintaan salah; 401 jam melenceng dan nonce terpakai dikecualikan, lihat di bawah): berhenti sampai diperbaiki. |
| `perlu_ditinjau` | Tidak dikirim otomatis; diselesaikan admin dan finance. |

`alasan_kode` bila lebih dari satu berlaku (yang tertinggi menjadi kode, semuanya dicatat di `alasan_catatan`): `DUPLICATE_PAYMENT` > `NEEDS_REVIEW` > `MANUAL_PAYMENT` > `PRODUCT_CODE_MISSING` > `OVER_LIMIT` > `ACCESS_PERIOD_MISSING` > `BUNDLE_SPLIT_INVALID` > `GROSS_AMOUNT_INVALID`. Dari FMS (422) alasan_kode = `reason` FMS (`PERIOD_CLOSED`, `PRODUCT_CODE_UNKNOWN`, `AMOUNT_MISMATCH`, `AMOUNT_OVER_LIMIT`, `ACCESS_PERIOD_INVALID`, `BEFORE_START_DATE`), atau `FMS_REJECTED` bila tidak dikenal (reason aslinya di kolom galat). `FMS_NO_RECEIPT`: FMS menjawab 200/201 tetapi nomor kwitansi tidak terbaca di respons (bentuk respons menyimpang dari kontrak).

Respons FMS dan tindakan pengirim:

| Respons | Tindakan |
|---|---|
| 201, 200 dengan `data.receipt_number` | `terkirim`. |
| 201, 200 **tanpa** nomor kwitansi yang terbaca | **Bukan** `terkirim`: `perlu_ditinjau` (`FMS_NO_RECEIPT`), tidak diulang (FMS idempoten, jawabannya akan sama). Penjualan kemungkinan sudah tercatat di FMS; finance mencocokkannya di Admin FMS dan memeriksa bentuk respons FMS. |
| 422 | **Tidak di-retry**; `perlu_ditinjau` dengan alasan dari `reason`. |
| 401 `TIMESTAMP_SKEW` (jam server melenceng) atau `NONCE_REPLAYED` | Gangguan sementara menurut `docs/INTEGRATION.md` FMS: **retry** dengan jadwal biasa (bukan `gagal`). `TIMESTAMP_SKEW` ikut pemutus sirkuit (berlaku untuk semua baris): sinkronkan jam server (NTP). |
| 400, 401 lain (`AUTH_FAILED`), 403 (dan 4xx/3xx lain yang deterministik) | `gagal`, berhenti (sesuai kontrak bagian 3). 401/403 juga menghentikan sisa baris target itu **pada eksekusi yang sama**. Baris `gagal` tidak diambil lagi, jadi kredensial salah yang dibiarkan menghanguskan **satu baris per eksekusi (per menit bila cron tiap menit)** sampai diperbaiki, dan tidak ada tombol untuk menjalankannya lagi (bagian 9). Karena itu: periksa dengan `--dry-run` dan satu penjualan percobaan di staging sebelum menyalakan saklar, dan perbaiki kredensial secepatnya bila `fms-outbox.log` mencatat "kredensial ditolak". |
| 409, 429, 5xx, timeout, koneksi gagal | Retry dengan isi yang sama persis, nonce dan tanda tangan baru, `Idempotency-Key` `lms-tx:<transactions.id>` yang sama. Jeda: 1 mnt, 5 mnt, 30 mnt, 2 jam, 6 jam, lalu harian. `Retry-After` (409, 429, 503) diikuti persis. Tiga gangguan beruntun menunda sisa baris target itu ke eksekusi berikutnya (FMS yang mati tidak menahan cron). |

## 6. Membaca halaman admin

Admin → **Outbox FMS**:

- Bagian atas: pengiriman menyala atau mati, keadaan tiap target (dikirimi, hanya terkumpul karena saklar mati atau mode bayangan, atau tidak dikirimi karena kredensial belum lengkap), dan "Percobaan kirim terakhir". Banner kuning muncul bila ada baris `menunggu` yang lewat jadwal lebih dari 15 menit: periksa cron dan `~/fms-outbox.log`.
- Empat kartu: menunggu, gagal, perlu ditinjau, terkirim, masing-masing dengan rincian per target. Kartu "perlu ditinjau" memuat juga hitungan **tinjauan internal (tidak dikirim)**.
- Daftar (20 per halaman) dengan filter status, target, alasan, dan pencarian kode transaksi atau kode yang dibayar. Kolom: kode transaksi, target, status, alasan dan catatan, nominal, kode dibayar, percobaan, jadwal berikut (WIB), galat terakhir (status HTTP, reason FMS, teks pendek). Entri tinjauan berpenanda **Tidak dikirim**.
- Tidak menampilkan nama, email, NPWP, atau isi payload pembeli, dan tidak ada tombol aksi. Halaman hanya admin (rute dan komponen).

## 7. Mode bayangan dan menyalakan pengiriman

1. Deploy kode dan migrasi dengan `FMS_SYNC_ENABLED=false`. Outbox terisi sejak `FMS_SYNC_START_AT`.
2. Isi kredensial **staging** (rahasia diserahkan langsung), `FMS_SYNC_SEND_TARGETS=staging`, `FMS_SYNC_ENABLED=true`, lalu pasang cron. Produksi tetap terkumpul di outbox dan belum dikirimi. Data pembeli asli ikut ke staging (kontrak bagian 7, C2): staging hanya internal, dihapus setelah mode bayangan, kredensial terpisah.
3. Periksa `--dry-run`, halaman admin, dan total harian dengan finance.
4. Sesudah lolos: isi kredensial produksi dan ubah `FMS_SYNC_SEND_TARGETS` ke `staging,produksi` (atau hanya `produksi`); cron menguras baris produksi yang terkumpul sejak 1 Jan.

## 8. Urutan deploy

1. **Migrasi lebih dulu**: `php artisan migrate --force` (dua migrasi aditif: `courses.fms_product_code` nullable dan tabel `fms_outbox`; latihan dan `down()` di `docs/paket-fms/L1-LATIHAN-MIGRASI.md`). Bila kode terpasang sebelum migrasi: pelunasan tetap berjalan (akses diberikan, webhook dijawab 200), tetapi **baris tidak tercatat** dan ada peringatan `fms.outbox_table_missing` di log (sekali per proses); halaman admin menampilkan petunjuk migrasi. Penjualan pada jeda itu tidak masuk outbox otomatis; tidak ada backfill di v1.
2. Bersihkan cache bila perlu (`optimize:clear` seperti deploy biasa; `config:clear` bila konfigurasi di-cache).
3. Admin mengisi **kode produk** (`EL-...`) di tiap kursus yang dijual dan `access_duration_days` 365 (prasyarat A5 kontrak). Kursus tanpa kode atau tanpa durasi tetap bisa dibeli; barisnya `perlu_ditinjau`.
4. Pasang cron hanya saat saklar akan dinyalakan.

## 9. Batas v1 (di luar lingkup)

- **Refund**: LMS tidak mengirim apa pun; akses dicabut manual (kontrak C4).
- **Penjualan web utama** dan `/enroll`: tidak masuk feed. **Invoice perusahaan**: manual oleh Admin FMS.
- **Tindakan lepas/tutup/kirim ulang** baris dari halaman admin dan **backfill** transaksi yang terlewat: belum ada. Konsekuensinya: baris `gagal` (401/403/400) berhenti sampai penyebabnya diperbaiki dan **tidak ada tombol untuk menjalankannya lagi**; sementara, developer dapat mengembalikannya ke `menunggu` lewat tinker setelah konfigurasi benar (diperkirakan aman untuk 401/403 karena otentikasi mendahului kunci idempotensi di FMS; belum dikonfirmasi ke FMS). Baris 422 tidak dapat dikirim ulang dengan kunci yang sama (FMS memutar ulang jawaban 4xx bisnis); butuh kunci baru, yaitu tugas lanjutan.
- **Pemberitahuan aktif** ke finance untuk 422: belum ada email; finance melihat halaman Outbox FMS dan log (`fms.send_not_accepted`, tanpa data pembeli).
- **Pelunasan manual** admin: `perlu_ditinjau` (`MANUAL_PAYMENT`) sampai finance memutuskan (kontrak bagian 8 butir 6).
- **Retry tanpa batas** (harian) untuk gangguan sementara; tidak ada penutupan otomatis.
- **Pemulihan baris `gagal` dari 401/403 tanpa penahan otomatis** (temuan KS-3 yang tidak diubah): kontrak bagian 3 menetapkan `gagal` untuk 400/401, dan tindakan lepas/tutup/kirim ulang di luar tugas ini. Yang diubah hanya 401 sementara (`TIMESTAMP_SKEW`, `NONCE_REPLAYED`) menjadi retry.
- **Privasi**: payload beku memuat nama, email, dan NPWP pembeli, dan **tetap tersimpan di `fms_outbox` walau akun pembeli dihapus** (tidak ada foreign key, sengaja: jejak keuangan tidak boleh hilang diam-diam). Halaman admin dan log tidak memuatnya. Pemilik perlu memutuskan kebijakan retensi (KS-7): belum ada perintah yang mengosongkan `payload_json` baris lama atau menghapus data mode bayangan staging (kontrak bagian 7, C2). Usulan tindak lanjut: perintah terjadwal yang mengosongkan `payload_json` baris terkirim lebih tua dari N hari (`payload_sha256` dipertahankan) dan prosedur penghapusan baris mode bayangan; diputuskan pemilik, bukan bagian PR ini.

## 10. Yang tidak terverifikasi

- **Belum pernah berbicara dengan FMS sungguhan** (staging belum ada; endpoint `lms-sales` belum ada di repo FMS). Tanda tangan dicocokkan dengan klien contoh FMS lewat vektor emas; bentuk respons (`error.reason`, `data.receipt_number`) mengikuti kontrak dan `docs/INTEGRATION.md`, dan perlu diperiksa saat tersambung ke staging (bila bentuknya beda, baris tampil `perlu_ditinjau` dengan `FMS_NO_RECEIPT`, bukan `terkirim`).
- Midtrans sandbox sungguhan tidak dipakai; seluruh tes memakai Midtrans dan FMS palsu (`Http::fake`) tanpa jaringan.
- Dijalankan di MariaDB 10.11 dan PHP 8.3 (sandbox); CI memakai MySQL 8 dan PHP 8.2/8.3, produksi PHP 8.2. Cron cPanel belum dicoba.
- Beban: belum diukur dengan ribuan baris; `--limit` dan `FMS_HTTP_TIMEOUT` diatur lewat `.env`.

## 11. Tes

`tests/Feature/Fms/*` dan `tests/Unit/Fms/*` (tanda tangan vs klien contoh FMS, klien, pengirim, perintah, halaman admin, outbox untuk tiap jalur lunas, pembayaran ganda A1-b, alasan, periode akses, bundle, ketahanan observer) serta `BundleSplitterTest`, `FmsAccessPeriodCalculatorTest`, `FmsOutboxModelTest`, `FmsConfigTest`, `CourseFmsProductCodeTest`, `AccessRuleTextTest`. Tidak ada tes lama yang diubah. Tes baru tidak memakai jaringan.
