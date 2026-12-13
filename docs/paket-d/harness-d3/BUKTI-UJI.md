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

## 5. Putaran perbaikan setelah tinjauan independen

Peninjau independen melaporkan 11 temuan uang dan 11 celah tes (mutan yang selamat). Tiap temuan direproduksi dulu, tesnya ditulis dan dijalankan pada kode **sebelum** perbaikan (merah), lalu perbaikan diterapkan (hijau).

### 5.1 Merah sebelum perbaikan (kode pada `4236e43`)

```
FAILED  old code payment that exceeds the promo quota keeps access but is flagged
        pelampauan kuota harus terlihat oleh pemilik      Failed asserting that null is not null.
FAILED  old code payment locks the promo row before writing the promo to the transaction
        kunci baris promo harus diambil sebelum transactions.promo_code_id ditulis   Failed asserting that 7 is less than 5.
FAILED  first code of a fractional priced course is paid through the old token without review
        Unable to find JSON {"result":"paid"} within {"message":"OK","result":"needs_review"}
FAILED  fractional price still flags a payment that differs from what snap charged
FAILED  previous code missing from the book is recorded when a promo replaces or removes it
FAILED  old codes are checked by default and an old code payment is found and applied        (hanya kode aktif ditanyakan)
FAILED  active only skips old codes and says how many were not checked                       (opsi belum ada)
FAILED  the output always warns that codes replaced before the migration cannot be checked   (tanpa catatan)
FAILED  two settled codes of one transaction are reported as double and not applied          (bawaan menerapkan kode aktif)
FAILED  fractional price is compared with what snap was asked to charge                      (lunas-selisih)
FAILED  search finds a transaction by a code it used before the promo changed it
```

Satu tes kontrol lulus pada kode lama dan harus tetap lulus: `old code payment that just fills the promo quota is not flagged` (tepat mencapai batas bukan pelampauan).

### 5.2 Hijau sesudah

Suite penuh: **826 lulus, 0 gagal** (4314 assertions; sebelum putaran ini 794), dari shell bersih (`DB_DATABASE=lms_test_d3 php artisan test`).

### 5.3 Harness balapan MariaDB (`concurrency3.php`: 4 webhook kode lama berpromo sama, serentak)

| Kode | Hasil |
|---|---|
| Sebelum perbaikan (peninjau, `driver2.php`) | 13 respons 5xx dalam 6 putaran (deadlock kunci S lalu X pada baris promo), pulih setelah diulang satu per satu |
| Mutan: kunci promo dibuang dari `applyOldCodePayment` | 14 respons 5xx dalam 8 putaran, 8/8 putaran melanggar |
| Kode sebenarnya | **0** respons 5xx dalam 20 putaran, 0 pelanggaran (4 pembayaran, 4 akses, 4 pemakaian promo, `used_count` = 4 di tiap putaran) |

### 5.4 Uji mutasi pada tes yang diperkuat (31 mutan, semuanya tertangkap)

Mutan A06, A09, A18, A20, W02, A21, A21b, A26, A30b, A31d, A42, A43, A04, A04b, R11, R13, R14, E01, E02, G04, G05, G06 adalah mutan yang **selamat** dari seluruh suite sebelum putaran ini (audit F-01 sampai F-11); kini semuanya gagal di tepat tes yang ditulis untuknya. Sembilan mutan tambahan untuk perbaikan baru juga tertangkap:

| Mutan | Tes gagal |
|---|---|
| X-F1 kuota promo terlampaui tidak ditandai | 1 |
| X-F1b ditandai juga saat tepat mencapai batas | 1 |
| X-F3 baris promo tidak dikunci sebelum `promo_code_id` ditulis | 1 |
| X-F5 nominal yang diharapkan = `amount` mentah (bukan yang ditagih Snap) | 2 |
| X-F5r reconcile: nominal LMS = `amount` mentah | 1 |
| X-F4w kode yang digantikan tidak dicatat | 1 |
| X-adm pencarian admin tidak mencari kode lama | 1 |
| X-rec reconcile: kode lama tidak diperiksa secara bawaan | 2 |
| X-recnote reconcile: tanpa catatan keterbatasan | 2 |

Yang **tidak** ditutup tes (jujur): timeout panggilan status (`->timeout(10)` pada pembatalan, `->timeout(15)` pada sinkron admin) tidak bisa dibaca dari `Http::fake`, jadi mutan yang membuang timeout tetap lolos (A21c, A51 pada laporan peninjau); itu hanya melemahkan batas waktu, bukan kebenaran uang.

### 5.5 Sinkron admin saat kode aktif 404 (temuan auditor jalur D3)

`syncMidtrans` meng-expire transaksi pending begitu kode aktif 404 tanpa memeriksa kode lama (token lama bisa sudah dibayar, webhook hilang). Merah sebelum perbaikan (`NeedsReviewAdminTest` pada `b13b1d1`): **17 gagal, 22 lulus**, mis. `dibayar lewat kode lama, BUKAN expired: -'paid' +'expired'` dan `status tidak berubah bila kode lama tak bisa dipastikan: -'pending' +'expired'` (HTTP 500/503/429/401/403, timeout, jawaban tak terbaca); hijau sesudah: **39 lulus, 0 gagal**; 18 mutan (lewati kode lama, expire sebelum memeriksa, tanpa `refresh()`, penjaga "tidak pasti" dihapus, 5xx dianggap 404, `settled_at` diabaikan, panggilan ganda di jalur sukses, dan lainnya) semuanya tertangkap, masing-masing oleh 1 sampai 16 tes.

#### Putaran 2 (temuan verifikator independen atas `b54d2f2`)

Dua mutan lolos dari 39 tes putaran pertama, dan dua perilaku kode memang keliru. Tes ditulis lebih dulu dan dijalankan pada kode `b54d2f2`.

**Tes lemah yang diperkuat (hijau pada kode asli, merah pada mutan):**

- **M19**: alasan kegagalan kode lama diisi `$e->getMessage()` (teks jaringan atau SQL tampil ke admin). Kini ada tes yang melempar `ConnectionException` berisi teks unik (`cURL error 28 RAHASIA-UNIK-1 ... api.sandbox.midtrans.com/v2/<order>/status`) dan galat penerapan berisi teks unik lain (`SQLSTATE ... SQL RAHASIA-UNIK-2`, lewat `CheckoutService` pengganti di container), masing-masing pada jalur kode aktif 404 dan kode aktif dijawab; pesan admin (dibaca dari HTML dan dari teks flash) tidak boleh memuat teks itu. Log boleh memuat galat lengkap, tetapi harus mencatat kegagalannya dan tidak boleh memuat kunci server maupun `Authorization`. Tes timeout dan tes HTTP gagal juga memeriksa bahwa teks galat dan isi jawaban gagal tidak tampil.
- **M20**: syarat "belum lunas, kini lunas" pada cabang pertama `handleMidtransNotFound` dibuang, sehingga pembayaran ganda lewat kode lama pada transaksi yang sudah lunas tampil sebagai pesan SUKSES. Tes pembayaran ganda kini memeriksa jenis flash (hanya `warning`, tanpa `success`/`info`), teks `PERLU TINJAUAN`, dan tidak adanya `pembayaran masuk lewat kode lama` serta `paid → paid`. (Flash dibaca dari HTML karena Livewire mengosongkan flash sesi begitu komponen selesai dirender.)

**Kode yang diperbaiki (merah dulu pada `b54d2f2`: 13 gagal, 44 lulus; hijau sesudah: 57 lulus, 0 gagal dalam berkas ini):**

1. Hanya `expire`, `cancel`, `deny`, `failure`, `pending` yang berarti "kode lama tidak dibayar". Status lain yang tidak berujung `paid`/`needs_review`/`duplicate_payment` (refund, partial_refund, chargeback, partial_chargeback, authorize, capture dengan fraud challenge atau deny, status tak dikenal) kini TIDAK PASTI: transaksi tidak di-expire dan muncul peringatan generik (tanpa isi jawaban Midtrans) "tidak bisa memastikan ... coba lagi atau periksa dasbor Midtrans". Sebelumnya semuanya dianggap tidak dibayar lalu transaksi di-expire padahal refund/chargeback berarti uang pernah masuk. Merah pada `b54d2f2`: `status kode lama 'refund' tidak boleh membuat transaksi expired: -'pending' +'expired'` (juga partial_refund, chargeback, partial_chargeback, authorize, capture+challenge, capture+deny, `zzz_acak`), jalur kode aktif dijawab (`-'warning' +'info'`), dan jawaban `transaction_status` bukan teks (kini ditolak eksplisit). Kontrol expire/cancel/deny/failure/pending tetap berujung expired.
2. Expire memakai UPDATE bersyarat atomik (`UPDATE ... WHERE id = ? AND status = 'pending' AND needs_review_at IS NULL`) dan memeriksa jumlah baris. Bila 0 baris, tidak ada klaim expired: model dibaca ulang dan muncul pesan netral "status berubah saat disinkronkan, muat ulang". Merah pada `b54d2f2`: bentuk SQL (`syarat status ada di WHERE: 'id = ?' tidak cocok`) dan dua tes balapan (`lunas dari webhook tidak boleh ditimpa expired: -'paid' +'expired'`; `bertanda tinjauan: tidak boleh di-expire: -'pending' +'expired'`). Balapan disimulasikan dengan menyuntikkan perubahan lewat event `retrieved` milik `refresh()` (model di memori masih `pending`, barisnya sudah lain); itu satu-satunya sela yang bisa dijangkau tes. Balapan nyata antarproses MariaDB tidak diuji di sini.

**Bukti mutasi.** Pada kode `b54d2f2`, mutan M19, M19b (`'HTTP ' . $response->body()`), dan M20 membuat tes yang ditulis untuknya gagal (di luar 13 tes yang memang merah pada kode itu). Pada kode sesudah perbaikan, 22 mutan semuanya tertangkap (dipulihkan tiap kali):

| Mutan | Tes gagal |
|---|---|
| N1 daftar "tak dibayar" diperlebar dengan semua status pasca-bayar/authorize/capture | 8 |
| N1b, N1c, N1d diperlebar dengan refund / authorize / capture | 1, 1, 2 |
| N1e semua status dianggap tak dibayar (cabang tidak pasti dimatikan) | 9 |
| N2 expire tanpa syarat `status = pending` | 2 |
| N3 expire tanpa syarat `needs_review_at IS NULL` | 2 |
| N4 jumlah baris diabaikan | 2 |
| N5 (= M19) alasan generik diganti `getMessage()` | 5 |
| N5b alasan memuat status dari jawaban Midtrans | 9 |
| N5c (= M19b) alasan HTTP memuat isi jawaban | 5 |
| N6 `uncertain` untuk status tak dikenal dihapus | 9 |
| N7 kembali ke `save()` tanpa syarat | 3 |
| N8, N8b `failure` / `pending` dianggap tidak pasti | 1, 2 |
| N9 0 baris tetap jatuh ke pesan "diubah menjadi expired" | 2 |
| N10 pesan 0 baris memakai jenis `warning` | 2 |
| N11 log memuat kunci server | 4 |
| N12 `refresh()` dibuang | 4 |
| N13 saran "periksa dasbor Midtrans" hilang | 8 |
| N14 pemeriksaan `transaction_status` bukan teks dibuang | 1 |
| M20 syarat "belum lunas" cabang pertama dibuang | 1 |

**Suite penuh sesudah putaran ini** (shell bersih, `DB_DATABASE=lms_test_d3 php artisan test`, dua kali berturut-turut): **869 lulus, 0 gagal** (4647 assertions); sebelum putaran ini 851, jadi 18 tes baru (`NeedsReviewAdminTest` 39 menjadi 57).

#### Putaran 3 (celah tes yang lolos mutasi verifikator atas `1db0d6d`)

Verifikator putaran 2 menyatakan kode produksi benar tetapi 7 dari 28 mutannya lolos (celah tes, bukan celah kode). Empat yang bernilai ditutup:

| Mutan | Penjaga baru |
|---|---|
| V10 URL Midtrans di alasan HTTP pada pesan admin | penjaga render umum: tiap render komponen admin di tes ini tidak boleh memuat kunci server, base64 Authorization, `api.sandbox.midtrans.com`, `api.midtrans.com`, atau kata `Authorization` (5 tes gagal pada mutan) |
| V12 kunci server di flash jalur sukses | penjaga render umum yang sama (1 gagal) |
| V14 `refresh()` cabang 0-baris dibuang | tes balapan kini memeriksa teks `sekarang: paid` / `sekarang: pending` di layar dan `Local status:` di log (1 gagal) |
| V23 kunci server di konteks log jalur 404 | penjaga log umum di `tearDown`: tidak ada tes yang boleh menulis kunci server atau base64 Authorization ke log (13 gagal) |

Ditambah satu perubahan kode kecil dari nit verifikator: UPDATE expire kini juga terikat ke kode aktif yang dibaca (`where code = ...`), supaya transaksi yang kodenya berganti di sela sinkron (pembeli memasang promo lagi) tidak ikut di-expire. Tesnya: kasus balapan ketiga ("pembeli memasang promo lagi") dan bentuk SQL (`code = ?`); mutan V29 (syarat dibuang) menggagalkan 2 tes. `tearDown` penjaga log memakai `try/finally` agar rollback transaksi tes tetap jalan bila asersi gagal (tanpa itu tes berikutnya menggantung menunggu kunci). Anotasi `@dataProvider` diganti atribut `#[DataProvider]` (PHPUnit 12 menghapus anotasi).

Yang sengaja tidak ditindaklanjuti (minor, dicatat): V18 (`\Throwable` dipersempit jadi `\Exception`), V19 (log cabang tak-pasti dihapus), V28 (timeout 15 dtk, tidak terjangkau `Http::fake`); serta S4 (kode AKTIF dijawab HTTP 200 berisi `status_code` 401 tanpa `transaction_status` dilaporkan "sudah sinkron"), perilaku lama di `main`.

**Batasan yang jujur:**

- `syncOldCodes` bertanya berurutan dengan timeout 15 detik per kode lama, sehingga transaksi dengan banyak kode lama yang semuanya macet bisa melewati batas waktu eksekusi PHP hosting; amannya, tidak ada expire bila prosesnya terpotong (expire hanya terjadi sesudah semua kode lama dijawab).
- Pesan galat mentah pada `catch` luar `syncMidtrans` untuk kode AKTIF (`'Gagal sinkronisasi Midtrans: ' . $e->getMessage()`) sudah ada sebelum perubahan ini dan di luar diff D3; sengaja tidak diubah di sini.
- Transaksi yang kode lamanya berstatus refund/chargeback tidak di-expire oleh sinkron selama kode AKTIFnya tidak dikenal Midtrans (404) atau masih pending (peringatan muncul tiap kali); admin memutuskan lewat Ubah Status atau dasbor Midtrans. Bila kode aktifnya sendiri dijawab expire/cancel/deny, status kode aktif itulah yang diterapkan lebih dulu (sama dengan webhook), sehingga transaksi menjadi expired walau kode lamanya tidak pasti; catatan "tidak bisa memastikan" hanya muncul di dalam pesan sukses, dan pelunasan lewat kode lama sesudahnya tetap bisa mengubahnya menjadi paid (diperiksa verifikator: expired menjadi paid pada sinkron berikutnya).
