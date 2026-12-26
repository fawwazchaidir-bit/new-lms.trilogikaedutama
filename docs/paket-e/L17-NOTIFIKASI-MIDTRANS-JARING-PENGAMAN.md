# L-17: Notifikasi Midtrans yang bukan milik LMS, jaring pengaman rekonsiliasi, dan indikator kesehatan

Tanggal: 26 Des 2026 · Basis: `main` @ `df51886` · Branch: `claude/l17-notifikasi-midtrans` · Pemberi tugas: pemilik · Instruksi: bagian 1 sampai 7 "Instruksi Developer L-17" (U1 sampai U4 **disetujui sesuai default**, jadi dokumen ini hanya mengajukan penyimpangan baru).

**Tanpa migrasi. Tanpa perubahan `public/build`. Tanpa rute baru. Tanpa tes lama yang diubah.** Kode uang D3 tidak disentuh (`CheckoutService::applyGatewayStatus`, `applyOldCodePayment`, `flagDuplicatePayment`, `Transaction::booted`, `fetchMidtransStatus`).

## 1. Ringkasan

| Butir instruksi | Yang dikerjakan | Berkas utama |
|---|---|---|
| 2.1 Webhook mengabaikan notifikasi bukan milik LMS | Setelah tanda tangan diperiksa (urutan tidak berubah), `order_id` yang bukan kode LMS dijawab **200** `{"message":"Ignored: not an LMS order"}` tanpa kueri ke transaksi dan tanpa panggilan ke Midtrans. Log level `info`, satu baris per `order_id` per jam, tanpa data pribadi. Kode LMS yang tidak ada tetap 404; tanda tangan salah tetap 403 untuk semua `order_id`. | `app/Http/Controllers/Api/MidtransWebhookController.php`, `app/Models/Transaction.php` (`LMS_CODE_PATTERN`, `isLmsCode()`) |
| 2.2 Rekonsiliasi terjadwal | `transactions:reconcile --ringkas` mencetak satu baris. Peringatan (`Log::warning`) dan satu email ringkas hanya pada `--ringkas --execute --yes`. Baris cron didokumentasikan di `docs/ops/CRON-CPANEL.md` bagian 14, **belum dipasang**. | `app/Console/Commands/ReconcileTransactions.php`, `app/Services/ReconcileAlert.php`, `app/Mail/ReconcileAlertMail.php`, `config/services.php`, `.env.example` |
| 2.3 Indikator di halaman Pembayaran | Baris "Notifikasi Midtrans terakhir diterima: ..." dan kotak kuning, hanya admin. Penanda disimpan **di berkas**, bukan di cache (D4). | `app/Support/MidtransWebhookHealth.php`, `app/Livewire/Admin/TransactionManager.php`, view Pembayaran |
| 2.4 Dokumentasi | "Pengaturan dashboard Midtrans" (dua alamat Notification URL, Test notification URL, riwayat notifikasi, bila webhook mati, daftar periksa rilis, dua kueri SELECT pra-rilis). | `docs/ops/MIDTRANS-DASHBOARD.md`, `docs/ops/CRON-CPANEL.md` bagian 14, `docs/SOP-RILIS-CPANEL.md` bagian 8 |

Lima hal yang perlu diketahui pemilik (rinciannya di bagian 3):

1. **Pola kode LMS lebih lebar dari instruksi (S1).** Pola sempit di instruksi melewatkan rantai promo `TRX-<10 digit>-<angka>-P<10 digit>` yang dihasilkan produksi Feb sampai Des 2026 dan menggagalkan tiga tes lama. Notifikasi uang untuk kode seperti itu akan **diabaikan**, padahal nyata. Pola yang dipakai salah ke arah aman: kode yang meragukan jatuh ke alur lama (404), tidak pernah diabaikan. **Jalankan dua kueri SELECT di `docs/ops/MIDTRANS-DASHBOARD.md` bagian 7 sebelum merilis.**
2. **Penanda indikator disimpan di berkas, bukan `Cache::forever` (S2).** `optimize:clear` pada setiap rilis menghapus cache (terukur), sehingga kotak kuning palsu akan muncul setelah tiap rilis.
3. **Kegagalan sambungan ke Midtrans dijawab 500, bukan 503** (perilaku lama: `ConnectionException` tidak ditangkap di `fetchMidtransStatus`; 503 hanya bila Midtrans menjawab non-2xx). Tidak diubah (dilarang menyentuh `fetchMidtransStatus`).
4. **Rute callback ada di grup `web`** (`routes/web.php`): bila `SESSION_DRIVER=database`, tiap notifikasi (termasuk milik website utama) membuat satu baris `sessions`. Pra-ada dan tidak diubah (S12, tindak lanjut).
5. **Kode LMS huruf kecil dan `order_id` kosong kini 200 "diabaikan"** (S16). Midtrans mengirim `order_id` persis seperti dibuat (huruf besar).

## 2. Keputusan (D1 sampai D7)

Semuanya diukur di sandbox (PHP 8.3.6, MariaDB 10.11 = MA, MySQL 8.0.46 = M8); yang tidak bisa diukur ada di bagian 11.

| ID | Keputusan | Alasan dan bukti |
|---|---|---|
| D1 | Pola kode LMS `^(?:TRX\|BDL)-[A-Z0-9][A-Z0-9-]{0,45}\z`, satu konstanta `Transaction::LMS_CODE_PATTERN` dan metode `Transaction::isLmsCode()` di sebelah `generateCode()`. Memakai `\z`, bukan `$` (`$` menerima satu newline di ujung). | Semua bentuk historis tercakup: ULID (sejak 6 Des 2026), `TRX-<time()>-<rand>` (sejak 13 Jan 2026), rantai promo `-P<time()>` (sejak 12 Feb 2026, `git log -S`), bundel `BDL-`, dan kode yang dibuat ulang di `CheckoutService`. Pola sempit instruksi: suite penuh MA **4 gagal** (3 nyata). Pola D1: 0 gagal. 40.000 kode dari `generateCode()` semuanya cocok, panjang maksimum 30. Lihat S1. |
| D2 | Urutan `handle()`: pembantu skalar, tanda tangan (tidak berubah), `isLmsCode`, (bukan LMS) `Cache::add` kunci SHA-256 TTL 3600 lalu `Log::info` lalu 200; (kode LMS) alur lama utuh, lalu `MidtransWebhookHealth::markReceived()` sesudah transaksi ditemukan dan sebelum `try`. | Terukur lewat server uji: bukan-LMS = 0 kueri ke `transactions`/`transaction_codes` dan 0 panggilan HTTP keluar (bagian 5). Dengan `CACHE_STORE=database` tepat 2 kueri, keduanya ke tabel `cache`. Isi log: awalan 12 karakter yang disanitasi, panjang, dan 12 heks SHA-256; `order_id` penuh dan IP tidak dicatat (S11). |
| D3 | `--ringkas` membisukan keluaran bawaan lalu mencetak satu baris persis seperti contoh pemilik. Peringatan dan email hanya pada `--ringkas --execute --yes`. | Keluaran bawaan tanpa opsi baru **identik byte demi byte** dengan sebelum L-17 (`bukti-l17/rekonsiliasi/`, bagian 6). 18 tes reconcile lama tetap lulus tanpa diubah. Lihat S9, S10, S15. |
| D4 | Penanda "notifikasi sah terakhir" = **berkas** `storage/app/private/midtrans/webhook-terakhir.txt` (disk `local`, satu baris ISO-8601 UTC). Ditulis paling banyak sekali per 60 detik, tidak pernah melempar. | Terukur: `cache:clear` dan `optimize:clear` menghapus `Cache::forever` (baris tabel `cache` 6 menjadi 0 pada `CACHE_STORE=database`; hilang juga pada store `file`), sedangkan berkas penanda selamat di kedua store (`bukti-l17/indikator/ukur-optimize-clear-*.txt`). Tahan multi-proses cPanel (`LOCK_EX` adaptor lokal), tanpa migrasi (produksi tanpa SSH), uji dengan `Storage::fake('local')`, rollback = hapus berkas. SOP rilis mengecualikan `storage/app` dari ekstrak, cadangan kode, dan normalisasi izin. Perbandingan lengkap di bawah tabel ini. |
| D5 | Penahan email "satu per kode per hari" memakai `Cache::add` (kunci `sha1(kode\|kategori)` + tanggal WIB, TTL 36 jam). Satu email ringkasan per putaran cron berisi hanya kode yang baru hari itu. | `cache:clear` hanya terjadi saat rilis dan paling banyak menambah **satu** email dan satu baris log untuk kode yang masih `lunas-selisih`/`lunas-ganda` pada hari rilis, tanpa efek ke uang atau akses (diuji). `lunas-cocok-diterapkan` sekali alami karena transaksi tidak pending lagi. Penyimpanan tahan (berkas/tabel) menambah kode dan jalur gagal untuk menghemat hal itu. Lihat S8. |
| D6 | Kunci baru `RECONCILE_NOTIFY_EMAIL` dipetakan ke `config/services.php` (`midtrans.reconcile_notify_email`) dan `.env.example`, **bukan** `config/fms.php`. | `FmsL7cDocsTest::test_tidak_ada_kunci_env_fms_baru_di_konfigurasi_dan_contoh_env` mengunci daftar kunci `config/fms.php` persis, dan tes lama tidak boleh diubah. Lihat S7. |
| D7 | Dokumentasi: `docs/ops/MIDTRANS-DASHBOARD.md` (baru), `docs/ops/CRON-CPANEL.md` bagian 14, satu butir di `docs/SOP-RILIS-CPANEL.md` bagian 8. | Tes dokumen lama yang memindai `CRON-CPANEL.md` (`FmsCronFlockDocsTest`, `FmsFollowUpDocsTest`, `FmsL7cDocsTest`, `TeksMasaAksesPenjagaTest`) diperiksa satu per satu: bagian 14 ada di akhir, tanpa `artisan fms:` dan tanpa alamat email. |

**Perbandingan penyimpanan indikator (D4).**

| Opsi | Tahan `cache:clear` | Multi-proses cPanel | Tanpa migrasi | Uji | Rollback | Keputusan |
|---|---|---|---|---|---|---|
| `Cache::forever` (contoh instruksi) | **tidak (terukur)** | ya | ya | mudah | n/a | ditolak: kotak kuning palsu tiap rilis |
| `Cache::store('file')` | hanya bila store bawaan bukan `file` (`CACHE_STORE` produksi tidak diketahui) | ya | ya | sedang | n/a | ditolak: bergantung `.env` produksi |
| baris di `notification_settings` | ya | ya | ya | sedang | n/a | ditolak: tabel itu berisi pengaturan pengingat yang dibaca UI Livewire; mencampur concern |
| tabel kecil aditif | ya | ya | **tidak** | mudah | `down()` | ditolak: butuh `migrate` di produksi tanpa SSH; instruksi hanya mengizinkannya bila terbukti perlu, dan berkas terbukti cukup |
| **berkas di `storage/app/private`** | **ya (terukur)** | ya (`LOCK_EX`) | **ya** | mudah | hapus berkas | **dipilih** |
| turunan dari data yang ada | ya | ya | ya | mudah | n/a | ditolak: tidak bisa membedakan webhook dari Sync, redirect, atau pelunasan admin |

Catatan penerapan D4: isi yang tidak terbaca (kosong, rusak, berkas dihapus) dibaca sebagai "belum pernah" (**gagal-aman**: kotak kuning muncul, bukan diam). Penulisan gagal (izin, disk penuh) tidak menggagalkan webhook: satu `Log::warning('midtrans.penanda_webhook_gagal')` paling banyak sekali per jam, berisi kelas galat saja (pesan galat bisa memuat jalur server). Peluang pembaca membaca berkas persis di antara pengosongan dan penulisan oleh proses lain sangat kecil (mikrodetik, paling banyak sekali per menit) dan akibatnya satu tampilan kotak kuning yang hilang pada muat ulang berikutnya; diterima.

## 3. Usulan baru (S1 sampai S18)

Pilihan bawaan = yang paling konservatif. Tidak ada usulan yang menyimpang dari U1 sampai U4.

| ID | Usulan | Bawaan | Cara membalik |
|---|---|---|---|
| S1 | Pola kode LMS lebih lebar dari instruksi: `^(?:TRX\|BDL)-[A-Z0-9][A-Z0-9-]{0,45}\z` (maksimum 50 karakter, batas `order_id` Midtrans) | ya | Ganti satu konstanta `LMS_CODE_PATTERN` dengan pola sempit. Tiga tes lama harus diubah dan salah satunya (`TRX-TANPA-BUKU-*`) menuntut LUNAS, bukan 404-lock, jadi butuh pengecualian pemilik (bagian 4). |
| S2 | Penanda indikator berupa berkas, bukan `Cache::forever` dan bukan tabel | ya | Tabel aditif satu baris + migrasi + tes migrasi; hanya isi `markReceived()` dan `lastReceivedAt()` yang berubah. |
| S3 | `order_id`, `status_code`, `gross_amount`, `signature_key` berbentuk larik dianggap kosong: 403, bukan 500 "Array to string conversion" | ya | Kembali ke `(string)` pada pembantu skalar. |
| S4 | Kotak kuning: "belum pernah" tanpa syarat lain; "lebih dari 7 hari" hanya bila ada lunas berbayar sesudahnya (nominal di atas Rp 0, bukan lunas manual) | ya | Untuk "belum pernah" tambahkan syarat ada lunas berbayar: satu kondisi di `MidtransWebhookHealth::snapshot()`. |
| S5 | Satuan waktu: menit bila kurang dari 120 menit, jam bila kurang dari 48 jam, selain itu hari ("4320 menit lalu" tidak terbaca) | ya | Satu `match` di `MidtransWebhookHealth::teks()`. |
| S6 | Kategori tambahan `lunas-perlu-tinjauan` (lunas dan cocok, tetapi saat diterapkan cron menghasilkan `needs_review`, `duplicate_payment`, atau `underpaid`) ikut peringatan dan email | ya | Hapus satu blok di `findings()`. |
| S7 | Penerima email: `RECONCILE_NOTIFY_EMAIL` (sah) lebih dulu, lalu `FMS_REVIEW_NOTIFY_EMAIL` (sah), lalu tanpa email; kunci di `config/services.php` | ya | Balik urutan di `ReconcileAlert::recipient()`. |
| S8 | Penahan email dan log per kode+kategori per hari WIB memakai cache; satu email ringkasan per putaran | ya | Pindahkan penahan ke berkas penanda harian (pola sama dengan D4). |
| S9 | Token tambahan pada baris `--ringkas` hanya bila perlu: `lunas-cocok-sudah-lunas`, `lunas-perlu-tinjauan`, `lunas-cocok-belum-diterapkan`, `lainnya`, `terpotong=ya`, `dihentikan=rate-limit\|galat-beruntun`, `mode=dry-run`. Jumlah semua kategori = `diperiksa` | ya | Tetapkan semua token (ubah `summaryLine`). |
| S10 | Peringatan dan email hanya pada `--ringkas --execute --yes`; dry-run dan `--execute --yes` manual tanpa `--ringkas` tidak mengirim apa pun | ya | Opsi `--beri-tahu` terpisah. |
| S11 | Isi log "diabaikan" tanpa `order_id` penuh (milik website utama bisa memuat data): awalan 12 karakter disanitasi + panjang + sidik SHA-256 12 heks | ya | Perlebar awalan. |
| S12 | Rute callback dipindah ke grup tanpa sesi (menghindari satu baris `sessions` per notifikasi bila `SESSION_DRIVER=database`) | **tidak dikerjakan** (`routes/` harus 0 byte) | Tindak lanjut terpisah. |
| S13 | Indikator hanya menghitung notifikasi untuk transaksi LMS: "diabaikan" (website utama, Test notification URL) dan 404 tidak mengubah penanda | ya | Tambah penanda kedua "notifikasi sah terakhir (apa pun)". |
| S14 | Peringatan memakai kode transaksi AKTIF, satu temuan per transaksi per kategori (`lunas-ganda` = dua baris kode untuk satu transaksi) | ya | Pakai `order_id` per baris. |
| S15 | Keluaran `--ringkas` dibisukan dengan menimpa `line()`, `newLine()`, `table()` pada perintah, bukan `setVerbosity(QUIET)` (penyimpangan dari rancangan D3): galat validasi tetap tercetak dan tidak ada keadaan keluaran yang tertinggal antar pemanggilan | ya | Ganti ke `setVerbosity`. |
| S16 | Kode LMS **huruf kecil** dan `order_id` **kosong** dengan tanda tangan sah kini 200 "diabaikan" (sebelumnya huruf kecil ditemukan lewat kolasi `utf8mb4_unicode_ci` dan `order_id` kosong 404) | ya | Pola tanpa batasan huruf besar. |
| S17 | Notifikasi yang berakhir **503** (cek status ke Midtrans gagal) tetap dicatat di penanda: Midtrans memang menjangkau LMS dengan tanda tangan sah | ya | Pindahkan `markReceived()` ke sesudah `fetchMidtransStatus()` berhasil (di dalam `try`). |
| S18 | Teks kotak kuning memakai URL **literal** `https://lms.trilogikaedutama.id/api/midtrans/callback` (bukan `route()`/`APP_URL`): "teks persis" sama di semua lingkungan, termasuk lokal dan staging | ya | Bangun dari `route('midtrans.callback')`. |

## 4. Tes lama yang diubah

**Tidak ada.** `git diff --name-status df51886...HEAD -- tests` hanya berisi `A` (tes baru). Berkat S1, tiga tes lama yang akan gagal dengan pola sempit instruksi lulus **tanpa diubah**. Daftar tes lama yang diperiksa satu per satu:

| Tes lama | Mengunci | Dengan pola sempit instruksi | Dengan S1 (dipakai) |
|---|---|---|---|
| `PaymentFlowTest::test_unknown_order_returns_404` (`TRX-TIDAK-ADA`) | 404 untuk kode tidak ada | gagal (200): boleh diubah (404-lock kode bukan-LMS) | lulus tanpa diubah |
| `OldTransactionCodeTest::test_old_code_with_a_wrong_signature_is_rejected_and_unknown_codes_stay_404` (`TRX-TIDAK-PERNAH-ADA`) | 403 tanda tangan salah dan 404 kode tidak ada | gagal pada baris 404 (200): boleh diubah | lulus tanpa diubah |
| `OldTransactionCodeTest::test_previous_code_missing_from_the_book_is_recorded_when_a_promo_replaces_or_removes_it` (`TRX-TANPA-BUKU-1/2`) | **LUNAS** lewat webhook (bukan 404-lock) | gagal (200 diabaikan): **dilarang diubah** | lulus tanpa diubah |
| `OldTransactionCodeTest::test_webhook_for_the_code_of_a_deleted_transaction_is_404` | 404 untuk kode LMS (ULID) yang tidak ada | lulus | lulus (**tidak boleh berubah**, tetap dikunci) |
| `FmsL7cDocsTest` (kunci env FMS, tanpa email nyata di `CRON-CPANEL.md`) | daftar kunci `config/fms.php` persis | n/a | lulus: kunci baru di `config/services.php` (D6) |
| `FmsCronFlockDocsTest`, `FmsFollowUpDocsTest`, `TeksMasaAksesPenjagaTest` | isi `CRON-CPANEL.md` | n/a | lulus: bagian 14 di akhir, tanpa `artisan fms:` |
| `ReconcileTransactionsTest` (18 tes) | keluaran bawaan perintah | n/a | lulus tanpa diubah |
| `PenjagaStrukturKewenanganTest`, tes admin Pembayaran (`InstructorAuthorizationTest`, `RevenueStatsTest`, `PeranBerubahDiTengahSesiTest`, `PesertaTanpaAksesAdminTest`) | kewenangan L-13 | n/a | lulus: tanpa `hasRole`, tanpa Gate atau komponen baru |

Tes baru mengunci 404 untuk kode LMS yang tidak ada (ULID, format lama, rantai promo) dan 403 untuk tanda tangan salah, juga untuk kode bukan LMS dan untuk payload berbentuk larik.

## 5. Matriks HTTP sebelum dan sesudah

Server uji `php -S` pada salinan kode di luar repo, DB sementara, fixture 11 transaksi, panggilan Midtrans keluar **dipalsukan** (mode `fake`) atau ditutup (mode `real` = Midtrans tidak terjangkau; tidak pernah menjangkau Midtrans sungguhan). Kueri dihitung per kasus pada tabel `transactions`/`transaction_codes` (tx) dan seluruhnya (total). Berkas mentah: `bukti-l17/matriks-webhook-sebelum.txt`, `matriks-webhook-sesudah.txt` (`CACHE_STORE=file`), `matriks-webhook-sesudah-cache-database.txt`.

| Kasus (semua `order_id` dikirim sesuai pola Midtrans) | Sebelum | Sesudah |
|---|---|---|
| Tanda tangan benar + `payment_notif_test_...` / `ORD-...` / UUID (a, b1, b2) | 404, 2 kueri tx, 1 WARNING | **200 "Ignored"**, **0 kueri tx**, 0 panggilan HTTP, 1 INFO |
| Tanda tangan **salah** + bukan-LMS / ULID yang ada (c1 sampai c3) | 403, 0 kueri | 403, 0 kueri (tidak berubah) |
| Tanda tangan benar + ULID LMS yang **tidak ada** (d) | 404, 2 kueri, WARNING | 404, 2 kueri, WARNING (tidak berubah) |
| Tanda tangan benar + ULID TRX/BDL, format lama, kode lama di `transaction_codes` (e1, e2, f, g), Midtrans palsu | 200 `paid` | 200 `paid`, jumlah kueri sama (10/45, 10/54, 10/45, 13/48) |
| Idem, Midtrans tidak terjangkau | 500 | 500 (tidak berubah; lihat ringkasan butir 3) |
| `order_id` kosong, tanda tangan benar (i) | 404 | 200 "Ignored" (S16) |
| ULID LMS **huruf kecil**, tanda tangan benar (j) | ditemukan lewat kolasi (500 atau 503) | 200 "Ignored" (S16) |
| ULID + spasi di ujung (k) | 403 | 403 |
| 20x `order_id` bukan-LMS yang sama (h1, h2) | 404, 40 kueri tx, 20 WARNING | 200, **0 kueri tx**, **0 baris log tambahan** (penahan 1 jam) |
| 20x ULID tidak ada yang sama (h3) | 40 kueri tx, 20 WARNING | sama (memang tidak ditahan: perlu diperhatikan) |
| `CACHE_STORE=database`, bukan-LMS (a, b1, b2, i, j) | n/a | 0 kueri tx, **2 kueri total, keduanya ke tabel `cache`** |

Penanda indikator tidak menambah kueri database (berkas): jumlah kueri sesudah sama dengan sebelum pada kasus yang diproses.

## 6. Rekonsiliasi: keluaran

`bukti-l17/rekonsiliasi/` (fixture 11 transaksi dengan satu `lunas-cocok`, satu `lunas-selisih`, satu `lunas-ganda`, satu expire):

| Berkas | Perintah | Hasil |
|---|---|---|
| `rekon-b-exec.txt` | `--execute --yes --days=3 --limit=100 --ringkas` | `2026-12-26 17:24 WIB reconcile: diperiksa=12 lunas-cocok-diterapkan=1 lunas-selisih=1 lunas-ganda=2 pending=1 ditutup=1 tidak-ditemukan=6 galat=0`; 1 transaksi menjadi lunas, 1 enrollment |
| `rekon-c-exec2.txt` | putaran kedua | tidak ada perubahan data, tidak ada email lagi |
| `rekon-a-dry.txt` | tanpa `--execute` | `... lunas-cocok-belum-diterapkan=1 mode=dry-run`; DB tidak berubah |
| `rekon-d-lengkap.txt` vs `rekon-sebelum-dry-bawaan.txt` | bawaan (tanpa `--ringkas`) | **keluaran identik byte demi byte** dengan sebelum L-17 |
| `rekon-e-tanpa-yes.txt` | `--execute` tanpa `--yes` | ditolak, kode keluar 1, DB tidak berubah |
| `rekon-f-real.txt` | Midtrans tidak terjangkau | `galat=5 dihentikan=galat-beruntun`, kode keluar 1 |
| `rekon-h-limit.txt` | `--limit=3` | `terpotong=ya` |

Contoh persis pemilik (`diperiksa=5 ... tidak-ditemukan=4 galat=0`) dikunci di tes dengan waktu dibekukan.

## 7. Indikator di halaman Pembayaran: bukti

`bukti-l17/indikator/` (tangkapan layar 1440x900, akun uji `.test`, Midtrans dipalsukan; langkah demi langkah di `skenario.json`, versi `CACHE_STORE=file` di `skenario-cache-file.json`):

| Langkah | Hasil |
|---|---|
| 1. Belum ada notifikasi | "Notifikasi Midtrans terakhir diterima: belum pernah" + kotak kuning dengan teks persis instruksi (`1-belum-pernah-1440x900.png`) |
| 2. Test notification URL, pesanan website utama, tanda tangan salah, ULID yang tidak ada | 200, 200, 403, 404: penanda tetap kosong, tetap "belum pernah" |
| 3. Notifikasi sah untuk transaksi LMS | 200 `paid`; "26 Des 2026 18:04 WIB (0 menit lalu)", kotak kuning hilang (`2-sesudah-notifikasi-sah-1440x900.png`) |
| 4. `optimize:clear` (langkah rilis) | `Cache::forever` HILANG, **penanda berkas ADA**, halaman tetap menampilkan baris yang sama (`ukur-optimize-clear-cache-*.txt`); tabel `cache` 6 baris menjadi 0 |
| 5. Penanda 10 hari lalu + transaksi lunas berbayar sesudahnya | "(10 hari lalu)" + kotak kuning (`4-lebih-dari-7-hari-1440x900.png`) |
| 6. Penanda 3 hari lalu | tanpa kotak kuning |
| 7. Berkas penanda dihapus | kembali "belum pernah" + kotak kuning (aman) |
| 8. Instruktur dan peserta membuka `/admin/transactions` | 403, tanpa teks indikator |

Kelas Tailwind kotak kuning dan baris kecil semuanya sudah ada di CSS hasil build (diverifikasi satu per satu dengan `grep` pada `public/build/assets/app-*.css`). Build percobaan di salinan HEAD menghasilkan `public/build` **identik** dengan yang di-commit (`bukti-l17/build-percobaan.txt`): **tanpa perubahan build**, jadi PR ini tidak ikut berebut berkas build dengan PR lain.

## 8. Membalik (rollback)

Tanpa migrasi, jadi tidak ada langkah database. Pilih yang paling kecil:

| Yang dibalik | Cara |
|---|---|
| Seluruh L-17 | Rollback kode lewat SOP (`docs/SOP-RILIS-CPANEL.md` bagian 9). Akibatnya Test notification URL dan notifikasi website utama kembali dijawab 404. Hapus baris cron rekonsiliasi dan baris rotasinya dari crontab. |
| Hanya cron | Hapus baris cron bagian 14. Kode tetap aman (perintah tidak berjalan sendiri). |
| Email peringatan | Kosongkan `RECONCILE_NOTIFY_EMAIL` dan `FMS_REVIEW_NOTIFY_EMAIL` (`config:clear` bila di-cache): peringatan log tetap tertulis. |
| Indikator | Hapus `storage/app/private/midtrans/webhook-terakhir.txt` (kembali "belum pernah"). Menghapus tampilan = balikkan komit indikator. |
| Pola kode LMS | Ganti satu konstanta (S1); butuh tiga tes lama diubah dengan izin pemilik. |
| Penyimpanan penanda | S2: ganti isi dua metode ke tabel aditif. |

## 9. Langkah rilis

Rincian dan daftar periksa: `docs/ops/MIDTRANS-DASHBOARD.md` bagian 6. Urutan (instruksi bagian 5, ditambah pemeriksaan pra-rilis):

1. **Pra-rilis**: jalankan dua kueri SELECT (bagian 10). Baris `9 TIDAK COCOK` harus 0 dan kueri B kosong. Lihat juga ID pesanan website utama di dashboard Midtrans: yang berawalan `TRX-`/`BDL-` huruf besar akan tetap dijawab 404 seperti sekarang; beri tahu developer website utama.
2. Pasang kode (SOP rilis, `optimize:clear` seperti biasa). Tanpa migrasi.
3. Dashboard Midtrans Production → Settings → Payment → **Notification URL** berisi kedua alamat dipisah koma; klik **Test notification URL**: alamat LMS harus berhasil (200).
4. Jalankan rekonsiliasi sekali tanpa `--execute` (`transactions:reconcile --days=3 --limit=100 --ringkas`): satu baris berakhiran `mode=dry-run`. Pasang baris cron (`docs/ops/CRON-CPANEL.md` bagian 14) dan baris rotasi log. `flock` dan jalur `ea-php82` belum diverifikasi di cPanel: periksa `command -v flock` dulu.
5. Isi `RECONCILE_NOTIFY_EMAIL` (atau pastikan `FMS_REVIEW_NOTIFY_EMAIL`) bila ingin email peringatan.
6. Setelah pembayaran pertama: halaman Pembayaran menampilkan "Notifikasi Midtrans terakhir diterima: ... menit lalu", kotak kuning hilang, dan transaksinya lunas tanpa tombol Sync. **Sebelum** pembayaran pertama, kotak kuning "belum pernah" wajar.

## 10. Pemeriksaan SELECT sebelum rilis

Dua kueri hanya-baca untuk phpMyAdmin ada di `docs/ops/MIDTRANS-DASHBOARD.md` bagian 7. Keduanya **dijalankan di tes** (`DokumenMidtransTest`) pada MariaDB dan MySQL 8 terhadap kode berbagai bentuk (ULID, format lama, rantai promo, `TRX-TANPA-BUKU-1`, `ORD-...`, huruf kecil, terlalu panjang, UUID), dan hasilnya dicocokkan dengan `Transaction::isLmsCode()`: dokumen dan kode tidak bisa menyimpang tanpa tes gagal. Tujuannya satu: memastikan semua kode transaksi yang ada di produksi dikenali sebagai milik LMS. Ada atau tidaknya bentuk rantai promo di data produksi **belum diketahui**; kueri itu yang menjawabnya.

## 11. Tidak dapat diverifikasi (unverified)

Tidak ada akses ke dashboard Midtrans, cPanel, maupun produksi.

- **Midtrans sungguhan**: perilaku **Test notification URL**, isi dan letak **View notification history**, jadwal dan jumlah pengulangan notifikasi untuk jawaban selain 200, perlakuan dua alamat dipisah koma (apakah satu alamat yang gagal memengaruhi yang lain; hasil per alamat), apakah website utama memakai Server Key yang sama (bila berbeda, notifikasinya tetap 403 dengan `Log::warning` yang memuat `order_id`: perilaku lama), dan format `order_id` website utama (hanya contoh `ORD-...`/UUID dari instruksi).
- **cPanel**: cron sungguhan, `/usr/bin/flock`, `/usr/local/bin/ea-php82`, izin tulis `storage/app/private`. Baris cron hanya diuji sebagai teks (opsinya dicocokkan dengan definisi perintah); perintahnya dijalankan di CLI sandbox.
- **PHP 8.2 produksi**: sandbox memakai 8.3.6. Kode memakai fitur PHP 8.0 ke atas, tetapi tidak dijalankan di 8.2.
- **Nilai produksi**: `CACHE_STORE`, `SESSION_DRIVER`, `MAIL_MAILER`, `LOG_LEVEL` (baris log level `info` hanya tertulis bila `LOG_LEVEL` mengizinkan).
- **Email SMTP sungguhan**: email diuji dengan `Mail::fake` dan mailer `log`; isinya diperiksa tanpa nama atau email pembeli.
- **Data produksi**: bentuk kode transaksi yang ada (jawabannya kueri bagian 10).

Catatan jujur tambahan: peringatan `lunas-cocok-diterapkan` tidak bisa dicoba ulang bila emailnya gagal (transaksinya sudah lunas, tidak muncul lagi); yang tersisa hanya baris log `midtrans.reconcile.perlu_perhatian`. Dua tes lama `MidtransCheckoutGuardTest` memanggil `api.sandbox.midtrans.com` tanpa `Http::fake` (pra-ada, di luar L-17, tidak diubah).

## 12. Kriteria dan bukti

| Kriteria (instruksi) | Bukti |
|---|---|
| 2.1: bukan-LMS + tanda tangan benar = 200 "Ignored", tanpa kueri transaksi dan tanpa HTTP | `WebhookBukanLmsTest` (`DB::enableQueryLog()` kosong, `Http::assertNothingSent`); matriks bagian 5 |
| 2.1: tanda tangan salah = 403 untuk semua `order_id` (juga bukan-LMS, `payment_notif_test_`, larik) | `WebhookBukanLmsTest`; matriks c1 sampai c3 |
| 2.1: kode LMS tidak ada = 404 + warning; format lama, rantai promo, dan kode lama di `transaction_codes` diproses | `WebhookBukanLmsTest`; matriks d, f, g |
| 2.1: log `info`, tanpa data pribadi, satu baris per `order_id` per jam | `WebhookBukanLmsTest` (`Log::spy`, maju 61 menit, `order_id` penuh tidak ada di log) |
| 2.2: `--ringkas` satu baris tanpa PII; bawaan tidak berubah | `ReconcileRingkasTest`; bagian 6 (keluaran bawaan identik byte demi byte) |
| 2.2: `--execute --yes --ringkas` menerapkan, mencatat warning, satu email; jalan kedua tidak mengirim ulang; tanpa `--execute` tidak ada perubahan | `ReconcilePeringatanTest`; bagian 6 |
| 2.2: baris cron di `CRON-CPANEL.md`, belum dipasang, tanpa `schedule:run` | `DokumenCronRekonsiliasiTest` |
| 2.3: notifikasi sah memperbarui waktu terakhir; tahan `cache:clear` | `WebhookPenandaTest` (termasuk `Artisan::call('cache:clear')` dengan store database); bagian 7 |
| 2.3: baris waktu, kotak kuning (belum pernah; lebih dari 7 hari + lunas), hanya admin | `IndikatorWebhookPembayaranTest`; bagian 7 |
| 2.3: kegagalan menyimpan tidak menggagalkan webhook | `WebhookPenandaTest` (jalur berupa direktori, disk melempar exception, cache penahan mati) |
| 2.4: dokumentasi dashboard Midtrans | `DokumenMidtransTest`; `docs/ops/MIDTRANS-DASHBOARD.md` |
| 3: tanpa migrasi, kode uang D3 tidak berubah, tes lama tidak berubah | `git diff --stat df51886...HEAD` (bagian 13); `git diff --name-status df51886...HEAD -- tests` hanya `A` |
| 4.4: seluruh suite lulus di MySQL 8 | bagian 13 |

## 13. Hasil uji dan diff

Diff 0 byte terhadap `df51886`: `routes/`, `database/`, `composer.*`, `phpunit.xml`, `.github`, `public/build`, `CheckoutService.php`, `Enrollment.php`, FMS (`app/Services/Fms`, `config/fms.php`), `Kewenangan`, `Transaction::booted`. Perubahan konfigurasi: satu kunci kecil `RECONCILE_NOTIFY_EMAIL` (`config/services.php` dan `.env.example`, kosong).

**Uji mutasi** (salinan kode di luar repo, satu perubahan kecil per mutan, tes terkait dijalankan di MariaDB): 19 mutan untuk bagian indikator, semuanya **dibunuh** (membuang `markReceived()`; mencatat sebelum tanda tangan, untuk bukan-LMS, atau pada 404; membuang batas 60 detik; penanda masa depan tidak ditimpa; `Cache::forever` sebagai ganti berkas; `markReceived()` melempar; kotak kuning tanpa syarat lunas atau ambang 6 hari; lunas gratis, manual, atau sebelum penanda ikut dihitung; satuan waktu bergeser; zona UTC; teks diubah; baris waktu dihapus; indikator selalu `null`). Pelaksana webhook dan rekonsiliasi menjalankan uji mutasi sendiri (20 mutan, semuanya dibunuh).

**Hasil suite penuh** (`php artisan test`, komit `4530d34`, PHP 8.3.6):

| Database | Lulus | Gagal | Asersi | Waktu |
|---|---|---|---|---|
| MariaDB 10.11 | **6756** | **0** | 74.401 | 1194,7 detik |
| MySQL 8.0.46 | **6756** | **0** | 74.401 | 1476,8 detik |

6756 = 6561 tes lama (tidak ada yang diubah) + 195 tes baru: 133 dari webhook dan rekonsiliasi (`TransactionLmsCodeTest`, `WebhookBukanLmsTest`, `DokumenCronRekonsiliasiTest`, `ReconcileRingkasTest`, `ReconcilePeringatanTest`) dan 62 dari penanda, indikator, dan dokumen (`WebhookPenandaTest` 17, `IndikatorWebhookPembayaranTest` 30, `DokumenMidtransTest` 15).

Putaran penuh pertama (komit `fa2824d`) menemukan **satu** kegagalan di MariaDB dan MySQL 8 (6755 lulus): `LocaleIndonesiaTest::test_pagination_navigation_is_indonesian`. Penyebabnya keadaan statis di proses uji, bukan kode produksi: `TransactionManager` memakai `WithPagination`, Livewire menimpa `Paginator::defaultView` dan tidak mengembalikannya bila komponen ditolak (403), sehingga tes lain di proses yang sama melihat `livewire::tailwind` (aria-label Inggris). Tes indikator yang baru (kasus instruktur dan peserta 403) memicunya: dalam urutan berkas ia berjalan sebelum `Notifications/` tanpa tes pemulih di antaranya (diuji berpasangan: tes indikator lalu `LocaleIndonesiaTest` gagal, sesudah perbaikan lulus; penelusuran lebih jauh tidak dilakukan). Diperbaiki di komit `4530d34` dengan memulihkan tampilan bawaan di `tearDown` (pola yang dipakai tes lama). Kebocoran serupa sudah ada pada tes lama (`PeranBerubahDiTengahSesiTest` lalu `LocaleIndonesiaTest` di proses yang sama gagal) dan hanya tertutup oleh urutan berkas; itu di luar cakupan L-17 dan tidak diubah.

Komit sesudah `4530d34` hanya mengubah dokumen ini; `DokumenMidtransTest`, `DokumenCronRekonsiliasiTest`, dan tes dokumen FMS dijalankan ulang sesudahnya (lulus di kedua database).
