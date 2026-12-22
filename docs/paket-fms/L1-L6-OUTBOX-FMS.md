# Integrasi penjualan LMS ke FMS: outbox, pengirim, halaman admin, dan sisa kontrak (L-1 s.d. L-7)

Dokumen ringkas untuk pemilik, auditor, dan developer. Dasar: `docs/KONTRAK-INTEGRASI-LMS-FMS-v1.md` (DISETUJUI) dan keputusan pemilik 21 Des 2026 (K-U1 s.d. K-U4). Tidak memuat rahasia, Key ID, atau data pembeli. Nama berkas ini dipertahankan dari L-1 s.d. L-6; isi L-7 ada di bagian 12 sampai 15, dan perubahan L-7 pada bagian lama ditandai "(L-7)". Deviasi dari kontrak atau instruksi yang menunggu keputusan pemilik ada di `docs/paket-fms/USULAN-KEPUTUSAN-L7.md` (disebut "U-n" di bawah).

**Keadaan bawaan: MATI.** Dengan `FMS_SYNC_ENABLED=false` (bawaan) setiap transaksi lunas tetap dicatat ke tabel `fms_outbox`, tetapi **tidak ada satu pun permintaan keluar** ke FMS. Checkout dan pelunasan tidak pernah memanggil FMS, jadi FMS yang mati atau salah konfigurasi tidak menghambat pembeli. Ini berlaku juga untuk semua jalur L-7 (tindakan admin, backfill, retensi, email ringkasan): tidak satu pun membuat permintaan ke FMS; hanya `fms:send-outbox` yang mengirim, dan hanya bila saklar menyala.

## 1. Yang dibangun

| Tugas | Isi | Berkas utama |
|---|---|---|
| L-1 Outbox | Tabel `fms_outbox` (aditif, ada `down()`), satu baris per (transaksi, target, `dedupe_key`). Observer `Transaction` (didaftarkan di `AppServiceProvider`, bukan di `Transaction::booted()` milik D3) menulis baris di dalam transaksi DB pelunasan. Payload dibekukan saat baris dibuat. | `app/Observers/TransactionFmsObserver.php`, `app/Services/Fms/FmsOutboxWriter.php`, `SalePayloadBuilder.php`, `AccessPeriodCalculator.php`, `app/Models/FmsOutbox.php`, migrasi `2026_12_25_110000_create_fms_outbox_table.php` |
| L-1 Halaman admin | Admin → **Outbox FMS** (`/admin/fms-outbox`, hanya admin, daftar hanya baca). | `app/Livewire/Admin/FmsOutbox.php`, `resources/views/livewire/admin/fms-outbox.blade.php` |
| L-2 Pengirim | Klien FMS1-HMAC-SHA256, pengirim dengan klaim baris dan jadwal retry, perintah `fms:send-outbox`. | `app/Services/Fms/FmsClient.php`, `FmsSignature.php`, `FmsRetryPolicy.php`, `FmsOutboxSender.php`, `app/Console/Commands/SendFmsOutbox.php` |
| L-3 Kode produk | Kolom `courses.fms_product_code` (nullable), format `EL-[A-Z0-9]+(-[A-Z0-9]+)*`, diisi admin di form kursus. Kursus tanpa kode tetap bisa dibeli. | `CourseEdit`, migrasi `2026_12_25_100000_...` |
| L-4 Masa akses | Teks "Akses 12 bulan sejak pembelian" di halaman produk, ringkasan checkout, dan syarat pembelian, hanya bila `access_duration_days` terisi. Pembeli lama tidak berubah. | `App\Support\ProgramClaims::accessRule` |
| L-5 Batas Rp 5 juta | Hanya menandai (`OVER_LIMIT`); pembeli tidak ditolak dan `needs_review_at` tidak terisi oleh fitur ini. | `SalePayloadBuilder` |
| L-6 Bundle dan uji | Satu fungsi pembagi bundle untuk `item_details` Midtrans dan payload FMS; tes tiap jalur lunas. | `app/Support/BundleSplitter.php`, `tests/Feature/Fms`, `tests/Unit/Fms` |
| L-7 Skema (a, b, c) | Dua migrasi aditif: 9 kolom baru di `fms_outbox` dan tabel riwayat `fms_tindakan_admin` (tanpa kunci asing). Status baru `ditutup`. Latihan migrasi: `docs/paket-fms/L7-LATIHAN-MIGRASI.md`. | `database/migrations/2026_12_26_*`, `app/Models/FmsOutbox.php`, `FmsTindakanAdmin.php` |
| L-7 Tindakan admin (a, b) | Halaman rincian per baris dengan empat tindakan: **Lepas ke antrean**, **Tutup tanpa kwitansi**, **Coba lagi**, **Kirim ulang manual** (kunci `lms-tx:<id>:r<n>`). Tabel transisi tunggal, layanan tindakan, pembangunan ulang payload, dan penyelesai periode pasca-pembelian. | `app/Livewire/Admin/FmsOutboxDetail.php`, `app/Services/Fms/FmsOutboxActions.php`, `FmsOutboxTransitions.php`, `FmsPayloadRefresher.php`, `PostPurchasePeriodResolver.php`, `PayloadCompleteness.php`, `app/Support/FmsNoteSanitizer.php` |
| L-7 Tanda setelah kirim (c) | `ditandai_setelah_kirim_at` dan catatannya untuk tanda D3 yang jatuh sesudah baris `terkirim`; baris tidak berubah statusnya. | `FmsOutboxWriter::onReviewFlagged`, `FmsOutboxSender::record` |
| L-7 Backfill (d) | `fms:outbox-backfill [--dry-run] [--apply] [--from=] [--chunk=]`: bawaan hanya melaporkan, idempoten, pembangun payload dan aturan alasan yang sama dengan observer. | `app/Console/Commands/OutboxBackfillFms.php`, `app/Services/Fms/FmsOutboxBackfill.php` |
| L-7 Email ringkasan (e) | `fms:notify-review`: satu email hitungan ke finance bila ada baris `perlu_ditinjau` baru. Mati bila alamat kosong. | `app/Console/Commands/NotifyFmsReview.php`, `app/Services/Fms/FmsReviewNotifier.php`, `app/Mail/FmsReviewSummaryMail.php`, `resources/views/emails/fms-review-summary.blade.php` |
| L-7 Retensi (f, K-U2) | `fms:outbox-prune [--dry-run] [--days=] [--limit=]`: nama, email, dan NPWP pembeli di payload baris `terkirim` atau `ditutup` yang berumur lebih dari 90 hari dikosongkan. | `app/Console/Commands/PruneFmsOutbox.php`, `app/Services/Fms/FmsOutboxPruner.php` |

Kode uang D3 tidak disunting (`applyGatewayStatus`, `applyOldCodePayment`, `transaction_codes`, `needs_review_at`, `Transaction::booted()`); L-7 tidak menyentuh `CheckoutService`, `Transaction`, maupun `TransactionCode`. Satu-satunya perubahan di `CheckoutService` sepanjang L-1 s.d. L-6 adalah pembagian harga bundle di `findOrCreateBundleTransaction`, yang kini memanggil `BundleSplitter` dengan hasil `item_details` yang sama (dijaga tes karakterisasi).

## 2. Alur

1. **Pelunasan** (webhook, kode lama, sinkron admin, halaman tunggu/sukses, `transactions:reconcile`, pelunasan manual): saat status berpindah dari bukan-lunas ke lunas, nominal ditagih > 0, dan lunas pada atau sesudah `FMS_SYNC_START_AT`, observer menulis satu baris `sale` per target di `FMS_SYNC_TARGETS` (termasuk target yang belum dikirimi). Observer tidak memakai jaringan, tidak mengantre job, **tidak mengirim email**, dan tidak melempar galat karena isi data yang cacat (baris dibuat `perlu_ditinjau` atau dilewati dengan peringatan log yang aman). **Galat database lain perkara**: deadlock, lock wait timeout, koneksi putus, atau galat tulis (di penulisan baris maupun di pembacaan terkunci enrollment oleh penyusun payload) **naik** dan membatalkan pelunasan, sehingga webhook dijawab 500 dan Midtrans mengulang. Menelannya berbahaya: pada deadlock InnoDB sudah membatalkan seluruh transaksi, dan sisa pelunasan (akses, kuota promo, tanda kode sudah dibayar) akan berjalan permanen di luar transaksi sementara statusnya tetap `pending`. Galat yang naik dibungkus `FmsOutboxWriteException` yang hanya membawa SQLSTATE dan kode driver (pesan `QueryException` aslinya memuat SQL beserta seluruh payload beku, yaitu nama, email, dan NPWP pembeli, dan dicatat apa adanya oleh webhook ke `storage/logs`). Transisi lunas kedua (admin menurunkan lalu melunasi lagi) tidak membuat baris kedua. **(L-7)** Kolom L-7 hanya dipakai di jalur ini bila ada pada baris yang dimuat, jadi kode L-7 yang terpasang sebelum `php artisan migrate` tidak membatalkan pelunasan (dijaga `FmsL7LegacySchemaHotPathTest`).
2. **Penandaan D3** (`needs_review_at`, mis. pembayaran ganda lewat dua kode): baris yang belum terkirim dipindah ke `perlu_ditinjau`. Bila penjualannya **sudah terkirim**, dibuat entri tinjauan terpisah (kind `review`, target `*`, `dedupe_key` `dup:<kode>`) yang **tidak pernah dikirim**: alasan `DUPLICATE_PAYMENT`, kode yang dibayar, dan nominalnya, supaya finance melihat uang kedua dan memprosesnya lewat refund Midtrans. Baris yang sudah terkirim tidak ditarik atau diubah. Catatan D3 bertambah satu baris tiap penandaan, jadi entri tinjauan umum (`dedupe_key` `review:<sha1 baris>`) dibuat **per baris catatan**, bukan per gabungan seluruh catatan: dua kejadian berturut-turut menghasilkan dua entri, tidak ada yang mengulang kejadian lain. Baris "Selesai ditinjau oleh admin" dan alamat email tidak disalin. **(L-7)** Pada baris `terkirim`, tanda itu juga dicatat di baris itu sendiri: `ditandai_setelah_kirim_at` (tanda pertama dipertahankan) dan `ditandai_setelah_kirim_catatan` (tanpa data pribadi, idempoten, dipotong 1000 karakter), tanpa mengubah status, nomor kwitansi, payload, atau `sent_at`. Baris `ditutup` dilewati (final). Menekan "Selesai ditinjau" di D3 **tidak** melepas atau menutup baris outbox (kontrak bagian 3); admin menindak keduanya.
3. **Pengiriman** (`fms:send-outbox`, cron tiap menit): hanya baris `sale` berstatus `menunggu` yang sudah jatuh tempo. Sebelum kirim, keadaan diperiksa ulang (bertanda tinjauan, pembayaran ganda, manual, di atas batas, payload berubah): yang kini memenuhi alasan dipindah ke `perlu_ditinjau`, tidak dikirim. **(L-7)** Alasan keadaan yang sudah **disetujui saat Lepas** (kolom `alasan_disetujui`) tidak menahan lagi; alasan baru (kejadian D3 sesudahnya) tetap menahan dan menggugurkan persetujuan. Kunci Idempotency berasal dari `FmsOutbox::idempotencyKey()` (bagian 12).
4. **Tindakan admin, backfill, retensi, dan email ringkasan (L-7)**: bagian 12 sampai 15.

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
| `FMS_RETENTION_DAYS` **(L-7)** | `90` | Umur (hari) baris `terkirim` atau `ditutup` sebelum `fms:outbox-prune` mengosongkan nama, email, dan NPWP pembeli di payload (K-U2). Nilai kurang dari 1 jatuh ke 90. Bukan rahasia. |
| `FMS_REVIEW_NOTIFY_EMAIL` **(L-7)** | kosong = **mati** | Alamat penerima email ringkasan `fms:notify-review`. Satu alamat yang sah; kosong atau tidak sah = tidak ada email dan tidak ada penanda yang ditulis. Sengaja **bukan** `FINANCE_EMAIL` (kotak masuk permintaan invoice; U-14). |
| `FMS_REVIEW_NOTIFY_INTERVAL` **(L-7)** | `60` | Jeda minimal antar email ringkasan (menit); nilai kurang dari 1 jatuh ke 60. |

Target tanpa URL, Key ID, dan rahasia lengkap **tidak dikirimi** dan dilaporkan di halaman admin dan keluaran perintah; itu bukan galat fatal.

## 4. Cron

Entri crontab tersendiri (bukan antrean email, **bukan `schedule:run`**, dan tidak ada yang didaftarkan di `routes/console.php`); keterangan lengkap di `docs/ops/CRON-CPANEL.md` bagian 13.

```cron
* * * * * /usr/local/bin/ea-php82 <APP>/artisan fms:send-outbox --limit=25 >> ~/fms-outbox.log 2>&1
17 2 * * * /usr/local/bin/ea-php82 <APP>/artisan fms:outbox-prune >> ~/fms-prune.log 2>&1
5 * * * * /usr/local/bin/ea-php82 <APP>/artisan fms:notify-review >> ~/fms-notify.log 2>&1
```

- `fms:send-outbox` (tiap menit): pasang hanya saat saklar akan dinyalakan.
- `fms:outbox-prune` (L-7, sekali sehari): retensi K-U2; berjalan terlepas dari saklar pengiriman dan tidak pernah memakai jaringan.
- `fms:notify-review` (L-7, tiap jam): pasang bila `FMS_REVIEW_NOTIFY_EMAIL` diisi; bila kosong ia hanya mencetak satu baris "mati" per eksekusi.
- `fms:outbox-backfill` (L-7) **bukan cron**: dijalankan sekali, manual, sebelum pengiriman dinyalakan (bagian 14).

Semuanya aman dijalankan tumpang tindih dan berulang. `--dry-run` menghitung tanpa menulis (dan tanpa mengirim); `fms:send-outbox --target=staging` membatasi target. Produksi **belum** disentuh oleh L-7: entri cron di atas dipasang oleh pemilik.

## 5. Status dan alasan

| Status | Arti |
|---|---|
| `menunggu` | Belum terkirim atau sedang dijadwalkan ulang. |
| `terkirim` | FMS menjawab 201/200 **dengan nomor kwitansi yang terbaca**; nomornya tersimpan. Final. |
| `gagal` | 400/401/403 dari FMS (konfigurasi atau permintaan salah; 401 jam melenceng dan nonce terpakai dikecualikan, lihat di bawah): berhenti sampai diperbaiki, lalu admin memakai **Coba lagi** (L-7). |
| `perlu_ditinjau` | Tidak dikirim otomatis; diselesaikan admin dan finance lewat **Lepas ke antrean**, **Kirim ulang manual**, atau **Tutup tanpa kwitansi** (L-7). |
| `ditutup` **(L-7)** | Selesai ditinjau **tanpa kwitansi** (mis. uangnya dikembalikan). Final: tidak pernah dikirim dan tidak ada tindakan yang membukanya lagi. Hanya tindakan Tutup yang menulisnya. **Satu pengecualian (U-23, tinjauan F8)**: bila FMS ternyata sudah membuat kwitansi untuk permintaan yang masih berjalan saat baris ditutup (tanda D3 menahan baris yang sedang dikirim, lalu admin menutupnya sebelum jawaban tiba), pengirim mencatat nomor kwitansinya dan baris menjadi `terkirim` ("terkirim menang"; `ditutup_at` dipertahankan): kwitansi yang ada di FMS tanpa catatan di LMS tidak akan terlihat siapa pun. |

`FmsOutbox::STATUSES` tetap empat nilai awal (dikunci tes L-1); daftar lengkap lima status ada di `FmsOutbox::ALL_STATUSES` (U-16).

`alasan_kode` bila lebih dari satu berlaku (yang tertinggi menjadi kode, semuanya dicatat di `alasan_catatan`): `DUPLICATE_PAYMENT` > `NEEDS_REVIEW` > `MANUAL_PAYMENT` > `PRODUCT_CODE_MISSING` > `OVER_LIMIT` > `ACCESS_PERIOD_MISSING` > `BUNDLE_SPLIT_INVALID` > `GROSS_AMOUNT_INVALID`. Dari FMS (422) alasan_kode = `reason` FMS (`PERIOD_CLOSED`, `PRODUCT_CODE_UNKNOWN`, `AMOUNT_MISMATCH`, `AMOUNT_OVER_LIMIT`, `ACCESS_PERIOD_INVALID`, `BEFORE_START_DATE`), atau `FMS_REJECTED` bila tidak dikenal (reason aslinya di kolom galat). `LMS_TRANSACTION_CONFLICT` (409; tinjauan F1): kwitansi untuk transaksi ini sudah ada di FMS dengan isi berbeda. `FMS_NO_RECEIPT`: FMS menjawab 200/201 tetapi nomor kwitansi tidak terbaca di respons (bentuk respons menyimpang dari kontrak).

Respons FMS dan tindakan pengirim:

| Respons | Tindakan |
|---|---|
| 201, 200 dengan `data.receipt_number` | `terkirim`. |
| 201, 200 **tanpa** nomor kwitansi yang terbaca | **Bukan** `terkirim`: `perlu_ditinjau` (`FMS_NO_RECEIPT`), tidak diulang (FMS idempoten, jawabannya akan sama). Penjualan kemungkinan sudah tercatat di FMS; finance mencocokkannya di Admin FMS dan memeriksa bentuk respons FMS. Satu-satunya tindakan admin: **Tutup tanpa kwitansi** (tidak ada tombol "tandai terkirim manual"; U-15). |
| 422 | **Tidak di-retry otomatis**; `perlu_ditinjau` dengan alasan dari `reason`. Pemulihannya **Kirim ulang manual** dengan kunci baru `lms-tx:<id>:r<n>` (bagian 12), karena FMS memutar ulang jawaban 4xx bisnis untuk kunci yang sama. |
| 409 `LMS_TRANSACTION_CONFLICT` **(tinjauan F1)** | Kwitansi untuk `lms_transaction_id` ini sudah ada di FMS dengan isi berbeda. **Tidak di-retry**: `perlu_ditinjau` dengan alasan `LMS_TRANSACTION_CONFLICT`, tanpa jadwal. Satu-satunya tindakan: **Tutup tanpa kwitansi** sesudah finance mencocokkannya di Admin FMS (Lepas dan Kirim ulang ditolak `hanya_tutup`: isi lain dengan kunci lain hanya menghasilkan 409 lagi atau kwitansi ganda). |
| 401 `TIMESTAMP_SKEW` (jam server melenceng) atau `NONCE_REPLAYED` | Gangguan sementara menurut `docs/INTEGRATION.md` FMS: **retry** dengan jadwal biasa (bukan `gagal`). `TIMESTAMP_SKEW` ikut pemutus sirkuit (berlaku untuk semua baris): sinkronkan jam server (NTP). |
| 400, 401 lain (`AUTH_FAILED`), 403 (dan 4xx/3xx lain yang deterministik) | `gagal`, berhenti (sesuai kontrak bagian 3). 401/403 juga menghentikan sisa baris target itu **pada eksekusi yang sama**. Baris `gagal` tidak diambil lagi oleh pengirim, jadi kredensial salah yang dibiarkan menghanguskan **satu baris per eksekusi (per menit bila cron tiap menit)** sampai diperbaiki. Setelah konfigurasi benar, admin memakai **Coba lagi** per baris (L-7; kunci dan isi tidak berubah). Karena itu: periksa dengan `--dry-run` dan satu penjualan percobaan di staging sebelum menyalakan saklar, dan perbaiki kredensial secepatnya bila `fms-outbox.log` mencatat "kredensial ditolak". |
| 409 lain (`IDEMPOTENCY_IN_PROGRESS`, tanpa kode), 429, 5xx, timeout, koneksi gagal | Retry dengan isi yang sama persis, nonce dan tanda tangan baru, `Idempotency-Key` yang sama (`lms-tx:<transactions.id>`, atau `lms-tx:<id>:r<n>` sesudah Kirim ulang manual). Jeda: 1 mnt, 5 mnt, 30 mnt, 2 jam, 6 jam, lalu harian. `Retry-After` (409, 429, 503) diikuti persis. Tiga gangguan beruntun menunda sisa baris target itu ke eksekusi berikutnya (FMS yang mati tidak menahan cron). Kontrak bagian 3 menghendaki 413 menjadi `perlu_ditinjau`; klasifikasi pengirim yang dikunci tes lama (413 `gagal`, `PAYLOAD_TOO_LARGE`) **tidak diubah** (U-3). |

## 6. Membaca halaman admin

Admin → **Outbox FMS** (daftar, **hanya baca**: tanpa tombol, form, atau aksi):

- Bagian atas: pengiriman menyala atau mati, keadaan tiap target (dikirimi, hanya terkumpul karena saklar mati atau mode bayangan, atau tidak dikirimi karena kredensial belum lengkap), dan "Percobaan kirim terakhir". Banner kuning muncul bila ada baris `menunggu` yang lewat jadwal lebih dari 15 menit: periksa cron dan `~/fms-outbox.log`. **(L-7)** Banner lain muncul bila migrasi L-7 belum dijalankan (daftar tetap tampil).
- **(L-7)** Lima kartu: menunggu, gagal, perlu ditinjau, terkirim, ditutup, masing-masing dengan rincian per target. Kartu "perlu ditinjau" memuat juga hitungan **tinjauan internal (tidak dikirim)**.
- Daftar (20 per halaman) dengan filter status (lima), target, alasan, dan pencarian kode transaksi atau kode yang dibayar. Kolom: kode transaksi, target, status, alasan dan catatan, nominal, kode dibayar, percobaan, jadwal berikut (WIB), galat terakhir (status HTTP, reason FMS, teks pendek). Entri tinjauan berpenanda **Tidak dikirim**. **(L-7)** Lencana: "Ditandai D3 sesudah terkirim" (dengan waktu WIB dan catatan), "Ditutup", "Dikirim ulang manual r<n>", "Dilepas", "Dibersihkan K-U2", dan catatan backfill; plus tautan **Rincian** per baris.
- Tidak menampilkan nama, email, NPWP, atau isi payload pembeli. Halaman hanya admin (rute dan komponen).

**Halaman rincian (L-7)**: `/admin/fms-outbox/{id}` (hanya admin; tindakannya di bagian 12). Memuat data baris tanpa data pembeli, kunci Idempotency saat ini, ringkasan isi payload (kode produk, judul kursus, periode, nilai bersih per item; tanpa nama, email, NPWP), jejak L-7, form catatan, tombol tindakan yang berlaku untuk baris itu, dan riwayat 50 tindakan terakhir.

## 7. Mode bayangan dan menyalakan pengiriman

1. Deploy kode dan migrasi dengan `FMS_SYNC_ENABLED=false`. Outbox terisi sejak `FMS_SYNC_START_AT`.
2. **(L-7)** Bila ada penjualan lunas sejak `FMS_SYNC_START_AT` yang belum punya baris (kode terpasang terlambat, atau jeda deploy), jalankan **backfill** (bagian 14): laporan dulu, lalu `--apply`, **sebelum** saklar dinyalakan.
3. Isi kredensial **staging** (rahasia diserahkan langsung), `FMS_SYNC_SEND_TARGETS=staging`, `FMS_SYNC_ENABLED=true`, lalu pasang cron. Produksi tetap terkumpul di outbox dan belum dikirimi. Data pembeli asli ikut ke staging (kontrak bagian 7, C2): staging hanya internal, dihapus setelah mode bayangan, kredensial terpisah. **Penghapusan data staging sesudah mode bayangan tetap prosedur manual di luar L-7** (U-13); retensi K-U2 berlaku per baris menurut umur tanpa memandang target.
4. Periksa `--dry-run`, halaman admin, dan total harian dengan finance.
5. Sesudah lolos: isi kredensial produksi dan ubah `FMS_SYNC_SEND_TARGETS` ke `staging,produksi` (atau hanya `produksi`); cron menguras baris produksi yang terkumpul sejak 1 Jan.

## 8. Urutan deploy

1. **Migrasi lebih dulu**: `php artisan migrate --force` (empat migrasi aditif: `courses.fms_product_code` nullable, tabel `fms_outbox`, dan **(L-7)** sembilan kolom baru di `fms_outbox` serta tabel `fms_tindakan_admin`; latihan dan `down()` di `docs/paket-fms/L1-LATIHAN-MIGRASI.md` dan `docs/paket-fms/L7-LATIHAN-MIGRASI.md`). Bila kode terpasang sebelum migrasi: pelunasan tetap berjalan (akses diberikan, webhook dijawab 200). Tanpa migrasi L-1, **baris tidak tercatat** dan ada peringatan `fms.outbox_table_missing` di log (sekali per proses); backfill (bagian 14) kemudian mengisi yang terlewat. Tanpa migrasi L-7, pelunasan, hold, dan pengirim tetap berjalan; halaman admin, tindakan, backfill, prune, dan email memberi petunjuk "Migrasi L-7 belum dijalankan" tanpa galat dan tanpa menulis apa pun.
2. Bersihkan cache bila perlu (`optimize:clear` seperti deploy biasa; `config:clear` bila konfigurasi di-cache).
3. Admin mengisi **kode produk** (`EL-...`) di tiap kursus yang dijual dan `access_duration_days` 365 (prasyarat A5 kontrak). Kursus tanpa kode atau tanpa durasi tetap bisa dibeli; barisnya `perlu_ditinjau`.
4. Pasang cron `fms:outbox-prune` (aman kapan saja sesudah migrasi L-7) dan, bila alamat finance diisi, `fms:notify-review`. Pasang cron `fms:send-outbox` hanya saat saklar akan dinyalakan.

### Rollback (tinjauan F8)

Urutan membatalkan L-7, dari yang paling aman:

1. **Matikan dulu yang menulis atau mengirim**: hapus entri cron `fms:outbox-prune` dan `fms:notify-review` (dan `fms:send-outbox` bila saklar sempat menyala; atau `FMS_SYNC_ENABLED=false`). Backfill tidak berjalan sendiri. Pembayaran dan checkout tidak terpengaruh.
2. **Deploy kode lama** (sebelum L-7). Kolom dan tabel L-7 yang tersisa tidak mengganggu kode lama (migrasi aditif): baris `ditutup` dan baris yang dibersihkan K-U2 tetap ada, tetapi kode lama tidak mengenal status `ditutup` (tampil sebagai nilai asing dan tidak pernah dikirim).
3. **Hanya bila perlu mengembalikan skema**: `php artisan migrate:rollback --step=2` (membuang kolom L-7 di `fms_outbox` dan tabel `fms_tindakan_admin`; `down()` aman dijalankan ulang, lihat `docs/paket-fms/L7-LATIHAN-MIGRASI.md`). **Peringatan**: ini **membuang seluruh riwayat tindakan admin** (siapa, kapan, catatan) dan penanda `ditutup_at`, `dilepas_at`, `pii_purged_at`, `finance_notified_at`, serta catatan backfill. Data pembeli yang sudah dikosongkan retensi **tidak dapat dipulihkan** dengan cara apa pun. Cadangkan tabel `fms_tindakan_admin` lebih dulu bila riwayatnya perlu disimpan. Baris berstatus `ditutup` yang tersisa sesudah rollback skema harus dipulihkan manual (status itu tidak dikenal kode lama).

## 9. Batas yang masih berlaku

- **Refund**: LMS tidak mengirim apa pun; akses dicabut manual (kontrak C4). Uang kedua pada pembayaran ganda hanya tampak sebagai entri tinjauan internal; refund lewat Midtrans oleh finance.
- **Penjualan web utama** dan `/enroll`: tidak masuk feed. **Invoice perusahaan**: manual oleh Admin FMS.
- **Pemberitahuan aktif** ke finance: hanya email ringkasan hitungan (bagian 15, mati bawaan). Rincian tetap di halaman Outbox FMS dan log (`fms.send_not_accepted`, tanpa data pembeli).
- **Pelunasan manual** admin: `perlu_ditinjau` (`MANUAL_PAYMENT`) sampai finance memutuskan (kontrak bagian 8 butir 6); admin memutuskan lewat **Lepas ke antrean** atau **Tutup tanpa kwitansi**.
- **Retry tanpa batas** (harian) untuk gangguan sementara; tidak ada penutupan otomatis.
- **Baris `menunggu` tidak punya tombol henti** (U-4): Tutup hanya dari `perlu_ditinjau` dan Coba lagi hanya dari `gagal`. Baris `gagal` yang tidak terpulihkan (mis. 413) hanya bisa berputar `gagal` → Coba lagi → `gagal` dan **tidak pernah final**, jadi tidak pernah terkena retensi K-U2 (nama, email, NPWP tetap tersimpan); keputusannya ada di pemilik (U-4, usulan mengizinkan Tutup dari `gagal`).
- **Koreksi periode setelah `ACCESS_PERIOD_INVALID` tidak didukung** (U-18): Kirim ulang manual membangun ulang payload, tetapi periode yang dibekukan saat pembelian **menang** (periode pendapatan yang benar tidak boleh bergeser karena dihitung ulang pasca-akses). Koreksi periode adalah keputusan finance di FMS.
- **Tidak ada tindakan massal** dan tidak ada tombol "tandai terkirim manual" (U-15).
- **413** belum sesuai kontrak (tetap `gagal`; U-3, bagian 5). 409 `LMS_TRANSACTION_CONFLICT` sudah sesuai sejak tinjauan F1.
- **Tanda D3 yang jatuh sesudah SEMUA baris penjualan ditutup** tidak meninggalkan jejak di outbox (baris `ditutup` final dan dilewati; U-8, U-31): uang itu hanya terlihat di D3 (`needs_review_at`) sampai pemilik memutuskan lain.
- **Catatan tindakan admin** (`fms_tindakan_admin.catatan`) tersimpan permanen dan tidak ikut retensi K-U2 (U-32); pembersih hanya menyamarkan email, NPWP/NIK, dan telepon, bukan nama.
- **Privasi dan retensi (K-U2)**: payload beku memuat nama, email, dan NPWP pembeli, dan **tetap tersimpan di `fms_outbox` walau akun pembeli dihapus** (tidak ada foreign key, sengaja: jejak keuangan tidak boleh hilang diam-diam). Sejak L-7 `fms:outbox-prune` mengosongkan tiga bidang itu pada baris `terkirim` atau `ditutup` yang berumur lebih dari 90 hari (bagian 13). Baris yang belum final (`menunggu`, `gagal`, `perlu_ditinjau`) **tidak disentuh**: payloadnya tetap memuat data pembeli sampai final lalu menua. Nama perusahaan di payload dipertahankan (U-12). Halaman admin, log, dan email tidak memuat data pembeli; **nama** yang diketik admin di kolom catatan tidak dapat dideteksi otomatis (U-2): form memberi peringatan, dan hanya email serta pola NPWP yang disamarkan.

## 10. Yang tidak terverifikasi

- **Belum pernah berbicara dengan FMS sungguhan** (staging belum ada; endpoint `lms-sales` belum ada di repo FMS). Tanda tangan dicocokkan dengan klien contoh FMS lewat vektor emas; bentuk respons (`error.reason`, `data.receipt_number`) mengikuti kontrak dan `docs/INTEGRATION.md`, dan perlu diperiksa saat tersambung ke staging (bila bentuknya beda, baris tampil `perlu_ditinjau` dengan `FMS_NO_RECEIPT`, bukan `terkirim`).
- **(L-7) Kunci `lms-tx:<id>:r<n>` dan jawaban 200 dengan nomor kwitansi yang sama belum dikonfirmasi developer FMS** (kontrak bagian 8 butir 7): perilaku FMS tiruan di tes mengikuti kontrak, bukan FMS sungguhan. Termasuk jawaban 409 `LMS_TRANSACTION_CONFLICT` untuk isi berbeda. Diuji di staging (I-1) sebelum Kirim ulang manual dipakai di produksi.
- **(L-7) Email ringkasan**: saluran belum dikonfirmasi (pertanyaan 0-B). Hanya diuji dengan `Mail::fake` dan transport tiruan; pengiriman SMTP sungguhan, kotak masuk, dan perilaku cron cPanel belum dicoba.
- Midtrans sandbox sungguhan tidak dipakai; seluruh tes memakai Midtrans dan FMS palsu (`Http::fake`) tanpa jaringan.
- Dijalankan di MariaDB 10.11 dan PHP 8.3 (sandbox); CI memakai MySQL 8 dan PHP 8.2/8.3, produksi PHP 8.2. **Latihan migrasi L-7 belum dilatih di MySQL 8.** Cron cPanel belum dicoba. `npm run build` tidak dijalankan (tinjauan F5): view L-7 hanya memakai kelas Tailwind yang **sudah ada** di `public/build` yang di-commit (dijaga tes `FmsViewAssetsTest`); kelas baru yang belum dibangun akan gagal di tes itu lebih dulu. Hosting cPanel tanpa Node memakai `public/build` apa adanya.
- **Rujukan kontrak (tinjauan F8)**: dokumen ini dan `USULAN-KEPUTUSAN-L7.md` merujuk **kontrak final** bagian 3, 5, 6, 7, 8 (kunci `:r<n>`, status `ditutup`, siklus `perlu_ditinjau`, backfill). Dokumen itu berasal dari Paket 0-A yang **belum digabung**; `docs/KONTRAK-INTEGRASI-LMS-FMS-v1.md` di repo masih versi lama tanpa bagian itu. Sampai 0-A digabung, rujukan bagian-bagian itu merujuk lampiran kontrak final.
- Beban: belum diukur dengan ribuan baris; `--limit`, `--chunk`, dan `FMS_HTTP_TIMEOUT` diatur lewat opsi dan `.env`.

## 11. Tes

`tests/Feature/Fms/*` dan `tests/Unit/Fms/*` (tanda tangan vs klien contoh FMS, klien, pengirim, perintah, halaman admin, outbox untuk tiap jalur lunas, pembayaran ganda A1-b, alasan, periode akses, bundle, ketahanan observer) serta `BundleSplitterTest`, `FmsAccessPeriodCalculatorTest`, `FmsOutboxModelTest`, `FmsConfigTest`, `CourseFmsProductCodeTest`, `AccessRuleTextTest`.

**L-7** (semua berkas baru; tidak ada tes lama yang diubah): `FmsL7MigrationTest`, `FmsOutboxTransitionsTest`, `FmsOutboxActionsTest`, `FmsManualResendKeyTest`, `FmsPostSendFlagTest`, `FmsDuplicatePaymentActionsTest`, `FmsPayloadRefresherTest`, `FmsPostPurchasePeriodResolverTest`, `PayloadCompletenessTest`, `FmsNoteSanitizerTest` (skema dan layanan); `FmsOutboxActionsPageTest`, `FmsOutboxListPageL7Test` (halaman, otorisasi Livewire, klik ganda, privasi); `FmsOutboxBackfillTest`, `FmsOutboxPruneTest`, `FmsBackfillPruneLegacySchemaTest` (perintah); `FmsReviewNotifyTest` (email); `FmsL7FlagOffTest` (nol permintaan keluar untuk semua jalur baru), `FmsL7PrivacyTest` (satu alur utuh tanpa data pembeli di log, keluaran, HTML, email, catatan, dan riwayat), `FmsL7LegacySchemaHotPathTest` dan `FmsL7DeployOrderTest` (kode terpasang sebelum migrasi). Semua memakai FMS tiruan (`Http::fake`) tanpa jaringan.

**Tindak lanjut tinjauan dan audit mutasi** (berkas baru): `FmsConflict409Test` (F1), `FmsPurgedDetailTest` (F4), `FmsViewAssetsTest` (F5), `FmsPruneShapeTest` (SEC-2), `FmsNoteSanitizerHardeningTest` (SEC-3), `FmsActionLockingTest` (F3: `FOR UPDATE` di dalam transaksi dan atomisitas), `FmsReleaseResendHardeningTest` (F-1, SEC-1, F7, F-5, N04, M27, N07), `FmsL7PartialSchemaTest` (RV-D3-1), `FmsTestTimezoneTest` (F-3), `FmsMutantSurvivorsTest` dan `FmsOutboxTransitionsLockBoundaryTest` (N09, N20, N26, N27, N29, N32, P07, P22). `phpunit.xml` mengunci `APP_TIMEZONE=UTC` (F-3).

## 12. Tindakan admin (L-7, butir a dan b)

Dilakukan di halaman rincian `/admin/fms-outbox/{id}`, **bukan** di daftar (daftar tetap hanya baca; dikunci tes L-1, U-1). Tindakan **tidak pernah mengirim**: ia hanya mengubah status dan jadwal (`next_attempt_at` = sekarang); yang mengirim tetap cron `fms:send-outbox`, dan hanya bila saklar menyala (U-5). Jadi permintaan admin tidak menggantung pada FMS.

| Tindakan | Untuk baris | Dari | Ke | Efek |
|---|---|---|---|---|
| **Lepas ke antrean** | `sale` yang belum pernah ditolak FMS (`OVER_LIMIT`, `MANUAL_PAYMENT`, `NEEDS_REVIEW`, `DUPLICATE_PAYMENT` pertama, `PRODUCT_CODE_MISSING`, `ACCESS_PERIOD_MISSING`, `GROSS_AMOUNT_INVALID`, dst.) | `perlu_ditinjau` | `menunggu` | Payload beku dikirim apa adanya bila lengkap; kunci tidak berubah. Alasan keadaan yang berlaku saat itu dicatat di `alasan_disetujui` supaya pengirim tidak menahan baris itu lagi (U-17). |
| **Tutup tanpa kwitansi** | `sale` atau entri tinjauan internal `review` | `perlu_ditinjau` | `ditutup` | Final. Mencatat `ditutup_at`. Satu-satunya tindakan untuk `FMS_NO_RECEIPT` dan untuk entri `review`. |
| **Coba lagi** | `sale` | `gagal` | `menunggu` | Setelah konfigurasi diperbaiki. Isi, kunci, dan hitungan percobaan tidak berubah. |
| **Kirim ulang manual** | `sale` yang ditolak FMS (alasan dari `reason` 422 atau `FMS_REJECTED`) | `perlu_ditinjau` | `menunggu` | `percobaan_manual` naik satu (`n`), payload **dibangun ulang**, kunci Idempotency baru `lms-tx:<id>:r<n>`. |

Berlaku untuk semua tindakan:

- **Hanya admin.** Peran admin diperiksa ulang di **setiap** permintaan Livewire (termasuk permintaan lanjutan, jadi pencabutan peran di tengah sesi ditolak 403), di awal tiap tindakan, dan sekali lagi di layanan `FmsOutboxActions` dari database. Id baris berasal dari properti terkunci (`#[Locked]`), metode tindakan tanpa parameter (klien tidak dapat menyebut id lain), baris dicari ulang dan **dikunci (`lockForUpdate`) di dalam transaksi**, dan statusnya dibaca ulang di dalam kunci itu. Keluaran di-escape.
- **Catatan wajib**: 5 sampai 500 karakter setelah dibersihkan. Alamat email (juga yang ditulis tersamar: `a @ b . com`, `[at]`/`[dot]`, `(at)`, `@` lebar penuh) diganti `[email]`, pola NPWP/NIK (15 atau 16 digit, boleh dipisah titik, garis, garis miring, atau satu spasi) diganti `[npwp]`, dan nomor telepon (awalan `0`, `62`, atau `+62`) diganti `[telepon]`; **nama tidak dapat dideteksi**, jadi form menulis "jangan menulis nama, email, atau NPWP pembeli" (U-2). Catatan tidak pernah dicatat ke log.
- **Siapa dan kapan** tercatat: satu baris di `fms_tindakan_admin` per tindakan berhasil (admin, aksi, dari dan ke status, alasan sebelumnya, catatan bersih, kunci dan nomor percobaan untuk Kirim ulang, sha payload sebelum dan sesudah, waktu). Tabel hanya bertambah dan tidak memuat data pembeli; nama admin dibaca dari `users.name` saat ditampilkan ("(admin dihapus)" bila akunnya hilang).
- **Transisi tidak sah ditolak dengan pesan jelas, tanpa efek samping dan tanpa baris riwayat.** Dari `menunggu`, `terkirim`, dan `ditutup` tidak ada tindakan. Klik ganda atau dua admin serentak: yang kedua membaca status baru dan ditolak (`percobaan_manual` naik tepat sekali per tindakan berhasil). Baris yang **sedang dikirim** (`locked_until` di masa depan) dan baris yang **sudah dibersihkan K-U2** ditolak untuk semua tindakan.
- **Payload dibangun ulang hanya bila perlu**: Lepas membangun ulang hanya bila payload tidak lengkap **dan** belum pernah dicoba (`attempts = 0`; mis. kode produk baru diisi sesudahnya); Kirim ulang manual selalu. Periode yang dibekukan saat pembelian menang atas hasil pembangunan ulang; yang kosong diisi oleh `PostPurchasePeriodResolver` (bukan `AccessPeriodCalculator`, yang mengasumsikan keadaan sebelum akses diberikan; U-18). Identitas (kode yang dibayar, nominal, id Midtrans) dan komposisi bundle dijaga: bila berbeda dari baris, pembangunan ulang ditolak. Percobaan **otomatis** tetap memakai isi beku dan kunci yang sama persis (nonce dan tanda tangan baru).
- **Periode cadangan butuh persetujuan eksplisit** (kotak centang di form): `access_start` = tanggal bayar dan `access_end` = tanggal bayar + 365 hari, dengan catatan "perlu persetujuan finance" (kontrak bagian 7). Persetujuan tercatat di riwayat dan di `catatan_backfill`.
- **Pembayaran ganda**: yang dilepas hanya pembayaran **PERTAMA** (isi baris `sale` dibekukan dari pembayaran pertama). Entri `review` (uang kedua) hanya bisa ditutup. Penjaga tambahan: kode yang dibayar baris tidak boleh bertanda duplikat di `transaction_codes` (`pembayaran_kedua`), dan identitas pembangunan ulang harus sama. Saat Lepas pada baris `DUPLICATE_PAYMENT`, entri tinjauan `dup:<kode>` untuk uang kedua dipastikan ada (idempoten, tidak pernah dikirim; U-7) supaya refund tidak terlupa.
- **Uang kedua yang bukan pembayaran ganda** (tinjauan SEC-1; mis. kode lama dibayar dengan nominal berbeda, hasil D3 `mismatch`): saat Lepas pada baris yang ditahan tanda D3 (`NEEDS_REVIEW`), baris catatan D3 sisa juga dijadikan entri tinjauan internal `review:<sha1 baris>` (kunci yang sama dengan jalur sesudah terkirim, jadi satu kejadian = satu entri), karena pengirim mengosongkan `alasan_catatan` begitu baris terkirim.
- **Yang disetujui = yang dilihat** (tinjauan F-1): halaman menyimpan sidik jari alasan saat dimuat (properti terkunci; hash status, alasan, catatan, dan alasan keadaan yang dapat disetujui) dan mengirimnya ke layanan. Bila alasan berubah sesudah itu (mis. tanda D3 baru), Lepas dan Kirim ulang ditolak `alasan_berubah` tanpa efek samping sampai admin membaca alasan terbaru (sidik jari diperbarui sesudah tiap tindakan). Tutup dan Coba lagi tidak menyetujui alasan dan tidak dibatasi.
- **Kirim ulang tidak lagi menampilkan alasan penolakan lama** (tinjauan F7): `alasan_kode` dikosongkan dan `alasan_catatan` menjadi "Dikirim ulang manual ke-n"; alasan lama tersimpan di riwayat (`alasan_sebelum`).
- **Persetujuan periode cadangan** dibaca dari dua tanda (tinjauan F-5): `ACCESS_PERIOD_MISSING` pada `alasan_catatan` **atau** tanda cadangan pada `catatan_backfill` (yang tidak ikut terpotong atau tertimpa).
- D3 yang menandai lagi sesudah dilepas menahan baris itu kembali ke `perlu_ditinjau` dan menggugurkan persetujuan lama (admin harus melepas lagi dengan catatan baru).

**Kunci Idempotency** (`FmsOutbox::idempotencyKey()`, satu-satunya tempat kunci diturunkan): `lms-tx:<transactions.id>` untuk percobaan otomatis dan `lms-tx:<id>:r<n>` sesudah Kirim ulang manual ke-n. Body tetap memuat `lms_transaction_id`. Bila FMS menjawab 200 dengan nomor kwitansi yang sama (kunci baru, penjualan sama), LMS mencatatnya sebagai `terkirim` dengan nomor itu; tidak ada baris atau kwitansi baru di LMS. `attempts` tidak direset dan `n` tidak dibatasi (U-9, U-21). Perilaku FMS sungguhan belum dikonfirmasi (bagian 10).

## 13. Retensi data pembeli (L-7, butir f, K-U2)

`php artisan fms:outbox-prune [--dry-run] [--days=N] [--limit=N]` (bawaan: `--days` = `FMS_RETENTION_DAYS` (90), `--limit` 1000 baris per eksekusi, sisanya dikerjakan eksekusi berikutnya).

- **Yang dibersihkan**: baris `sale` berstatus `terkirim` (umur dihitung dari `sent_at`) atau `ditutup` (dari `ditutup_at`) yang berumur **lebih dari** N hari (tepat 90 hari belum). Di `payload_json` **tepat tiga bidang** diganti `null`: `buyer.name`, `buyer.email`, `company.npwp`. Waktunya dicatat di `pii_purged_at`.
- **Yang tetap**: identitas penjualan (`lms_transaction_id`, `order_id`, nominal, kode produk, periode akses, `receipt_number`), voucher, `company.name` (badan usaha, bukan orang; U-12), `payload_sha256`, dan seluruh kolom lain. `payload_sha256` tetap sebagai bukti byte yang dulu dikirim; sesudah prune ia tidak lagi sama dengan hash `payload_json` tersimpan, dan itu sah karena `pii_purged_at` menjelaskannya dan baris final tidak pernah lagi diperiksa ulang sebelum kirim.
- **Yang tidak disentuh**: `menunggu`, `gagal`, `perlu_ditinjau`, dan entri `review`. Baris yang sudah dibersihkan **final**: tidak dapat dilepas, dikirim ulang, ditutup, atau di-coba-lagi.
- **Aman**: idempoten (yang sudah dibersihkan dilewati), satu transaksi per baris dengan kunci baris dan pemeriksaan ulang syarat, galat database satu baris dilewati (perintah berstatus gagal), JSON yang tidak terbaca **dan payload berbentuk tak terduga** (`buyer` atau `company` bukan objek; tinjauan SEC-2) dilaporkan tiap eksekusi dan dibiarkan **tanpa ditandai** dibersihkan (menandainya menyembunyikan kebocoran retensi). Halaman rincian baris yang sudah dibersihkan tidak menampilkan peringatan hash (tinjauan F4). Tanpa jaringan dan tanpa bergantung pada `FMS_SYNC_ENABLED`. Keluaran hanya hitungan; eksekusi tanpa pekerjaan tidak mencetak apa pun (`-v` atau `--dry-run` untuk melihat ringkasan).
- Penghapusan **data staging mode bayangan** bukan bagian perintah ini (U-13).

## 14. Backfill (L-7, butir d)

`php artisan fms:outbox-backfill [--dry-run] [--apply] [--from=YYYY-MM-DD] [--chunk=1..1000]`: untuk transaksi yang **sudah lunas** pada atau sesudah `FMS_SYNC_START_AT` tetapi belum punya baris `sale` (mis. kode terpasang terlambat).

- **Bawaan hanya melaporkan** (sama dengan `--dry-run`): tidak ada baris ditulis. `--apply` menulis; `--apply` bersama `--dry-run` ditolak (U-10). `--from` hanya dapat memajukan batas, tidak memundurkannya.
- **Idempoten**: dijalankan dua kali, yang kedua membuat nol baris (kunci unik dan penyisipan yang sama dengan observer). Transaksi yang barisnya dibuat observer di sela-sela dilewati.
- **Pembangun payload, aturan alasan, dan penulis yang sama** dengan observer; hanya periode akses yang berbeda, karena akses sudah diberikan. **Cabang 1**, enrollment belum berubah sejak pembelian (pembelian lunas terakhir untuk kursus itu, durasi kursus terisi, `expires_at` terisi dan masuk akal terhadap tanggal bayar): `access_end` = `enrollments.expires_at`, `access_start` = `access_end` − `courses.access_duration_days`; baris `menunggu` (bila tidak ada alasan lain) dengan `catatan_backfill` berisi catatan informasi. **Cabang 2**, selain itu: `access_start` = tanggal bayar dan `access_end` = tanggal bayar + 365 hari, dengan `catatan_backfill` "perlu persetujuan finance"; baris dibuat **`perlu_ditinjau` (`ACCESS_PERIOD_MISSING`)** dan tidak dikirim sebelum admin memakai Lepas dengan persetujuan periode (U-19). Penyuntingan manual `enrollments.expires_at` sesudah pembelian tidak terdeteksi (U-11).
- Alasan lain mengikuti observer: manual `MANUAL_PAYMENT`, tinjauan D3 `NEEDS_REVIEW` atau `DUPLICATE_PAYMENT`, di atas batas `OVER_LIMIT`, kursus tanpa kode `PRODUCT_CODE_MISSING`; data cacat menjadi `perlu_ditinjau`, bukan galat.
- **Keluaran hanya hitungan** (diperiksa, kandidat, yang dibuat per status dan alasan, sumber periode, dilewati, galat); tidak ada id transaksi, `order_id`, nama, email, atau NPWP. Nol permintaan HTTP dan tidak membaca kredensial. Bila saklar pengiriman menyala, perintah mencetak peringatan (jalankan **sebelum** pengiriman dinyalakan).
- Urutan yang dianjurkan: migrasi, `fms:outbox-backfill` (baca laporan), `fms:outbox-backfill --apply`, halaman Outbox FMS (tinjau baris cabang 2 bersama finance), baru nyalakan saklar. Dijalankan sekali dan manual (bukan cron).

## 15. Email ringkasan ke finance (L-7, butir e)

`php artisan fms:notify-review [--dry-run]`, cron tiap jam (bagian 4). Saluran belum dikonfirmasi (0-B), jadi bawaannya paling konservatif.

- **Mati bila `FMS_REVIEW_NOTIFY_EMAIL` kosong atau tidak sah**: tidak ada email dan tidak ada penanda yang ditulis (satu baris "mati" di log cron). Sengaja bukan `FINANCE_EMAIL` (U-14).
- **Tidak ada email di observer atau di dalam transaksi pelunasan**: email hanya dari perintah ini (sinkron, seperti `LoginLinkMail`; bukan job antrean, karena worker produksi hanya memproses 1 job per menit). Pelunasan tidak menunggu SMTP dan tidak bisa gagal karena email. Perintah tidak memakai `Http` dan tidak membaca kredensial FMS, jadi tidak ada permintaan ke FMS.
- **Tidak bergantung pada `FMS_SYNC_ENABLED`**: yang dilaporkan adalah antrean internal, yang terisi walau pengiriman mati (mode bayangan, atau sebelum kredensial dipasang), dan justru saat itu finance perlu tahu baris mana yang menunggu keputusan.
- **"Baru"** = status `perlu_ditinjau` dengan `finance_notified_at` kosong (termasuk entri tinjauan internal). Penanda dikosongkan saat baris ditahan lagi (`hold`) dan oleh tindakan Lepas, Coba lagi, dan Kirim ulang, jadi baris yang ditahan lagi diberi tahu lagi. Baris diklaim dengan `UPDATE` bersyarat (aman tumpang tindih; satu baris masuk satu email); maksimal 5000 baris per eksekusi.
- **Anti-banjir**: paling sering satu email per `FMS_REVIEW_NOTIFY_INTERVAL` menit (bawaan 60), dihitung dari penanda terbaru di tabel; baris yang datang dalam jeda tetap "baru" dan masuk email berikutnya. Jeda dikurangi toleransi 90 detik supaya cron tiap jam yang bergeser beberapa detik tidak melewatkan satu putaran penuh. Karena jeda dibaca dari penanda, tindakan admin yang mengosongkan penanda baris yang baru diberi tahu dapat memperpendek jeda itu; cron per jam tetap membatasinya paling sering satu email per jam.
- **Gagal kirim tidak menjatuhkan apa pun**: klaim dilepas (berdasarkan cap yang sama), baris dicoba lagi pada eksekusi berikutnya, perintah selesai sukses, dan log hanya mencatat kelas galat (pesan transport dapat memuat alamat). Hanya galat ganda (email gagal **dan** penanda tidak dapat dilepas) membuat perintah berstatus gagal dan dicatat jelas.
- **Isi email**: subjek "Outbox FMS: N baris perlu ditinjau"; hitungan per alasan (dengan teks pendek dan kodenya), jumlah per target, jumlah tinjauan internal, tanggal baris tertua (WIB), dan tautan ke halaman Outbox FMS. **Tanpa** kode transaksi, `order_id`, nominal, catatan, nama, email, atau NPWP pembeli.
