# D3 — Latihan migrasi (transaction_codes + tanda tinjauan)

Dilatih di MariaDB 10.11 lokal, database `lms_br_d3`, dengan **data sintetis** (tanpa data nyata; nama/surel peserta fiktif `@example.test`). Skrip pendukung: `docs/paket-d/harness-d3/`. Belum dilatih di MySQL 8 sungguhan (hosting produksi); sintaks yang dipakai (`CREATE TABLE`, `ALTER TABLE ADD`, `INSERT IGNORE ... SELECT`) standar untuk keduanya.

## URUTAN PEMASANGAN (penting): migrasi lebih dulu atau dalam jendela yang sama, JANGAN sesudah situs naik

Kode D3 memakai tabel `transaction_codes` pada **setiap pembuatan transaksi** (event model) dan saat **pembayaran kode aktif lunas**, dan kolom `needs_review_at` pada panel admin Pembayaran. Selama migrasi belum jalan, yang **terbukti terjadi** (kode D3 terpasang, migrasi dirollback, MariaDB sandbox):

```
tabel transaction_codes ada? TIDAK
checkout: GAGAL Illuminate\Database\QueryException SQLSTATE[42S02]: Base table or view not found: 1146 Table '...transaction_codes' doesn't exist
transaksi pembeli tersimpan: 0
webhook kode aktif (lunas): HTTP 500 Internal error
status transaksi sesudah webhook: pending ; enrollment=0
```

Artinya: **checkout baru gagal**, **webhook pembayaran yang sah dijawab 500** (transaksi tetap `pending`, tanpa akses; Midtrans mengulang webhook sehingga pulih setelah migrasi, tetapi jangan mengandalkannya), dan halaman admin Pembayaran gagal. Migrasi bersifat aditif dan **kode lama mengabaikan** tabel/kolom baru, jadi menjalankan migrasi lebih dulu tidak berisiko.

Pada rilis 10 Des migrasi dijalankan ±20 menit **sesudah** situs naik (`up`). Pola itu **tidak boleh** dipakai untuk D3. Dua cara yang aman (pilih satu):

| Cara | Urutan |
|---|---|
| **A. Satu jendela pemeliharaan (disarankan)** | `php artisan down` → ekstrak paket kode → `php artisan migrate --force` → `php artisan optimize:clear` → `php artisan up`. Migrasi berdurasi puluhan milidetik; jendelanya sama dengan jendela deploy yang sudah ada. |
| **B. Migrasi lebih dulu** | Salin dua berkas migrasi (`2026_12_13_100000_...`, `2026_12_13_100100_...`) ke `database/migrations/` di server selagi kode lama masih berjalan, `php artisan migrate --force`, baru pasang kode. |

**Rollback dibalik:** kembalikan **kode** lama dulu (atau di dalam jendela `down` yang sama), **baru** `php artisan migrate:rollback --step=2`. Menjalankan `migrate:rollback` sementara kode D3 masih terpasang menimbulkan keadaan galat di atas. Catatan untuk SOP rilis (D9): urutan "pasang kode tanpa migrasi, uji, baru migrasi" **tidak berlaku untuk D3**; PR ini adalah pengecualiannya.

## Isi migrasi (aditif)

| Berkas | Isi |
|---|---|
| `2026_12_13_100000_create_transaction_codes_table.php` | Tabel baru `transaction_codes` + isi ulang (backfill) dari `transactions.code` |
| `2026_12_13_100100_add_needs_review_to_transactions_table.php` | Dua kolom **nullable** baru di `transactions`: `needs_review_at` (timestamp), `needs_review_note` (text) |

Yang **tidak** disentuh: kolom lama, ENUM `transactions.status` (sengaja tidak ditambah nilai `needs_review`; lihat `D3-NEEDS-REVIEW.md`), indeks lama, data lama. Tidak ada `DROP`, `TRUNCATE`, `UPDATE`, atau `DELETE` pada tabel yang sudah ada.

`transaction_codes`: `id`, `transaction_id` (FK ke `transactions.id`, **ON DELETE CASCADE**), `code` (varchar 255, **unik**, sama dengan `transactions.code`), `amount` decimal(10,2) (nominal transaksi **saat kode itu terbit**; jenis/presisi sama dengan `transactions.amount`), `discount_amount` decimal(12,2), `promo_code_id` (nullable, FK `ON DELETE SET NULL`), `settled_at` (nullable), `settled_outcome` (nullable; `applied`/`duplicate`/`mismatch`), `created_at`.

Mengapa CASCADE, bukan RESTRICT: transaksi dihapus oleh admin (hapus transaksi pending) dan oleh penghapusan pengguna (`transactions.user_id` juga CASCADE). RESTRICT membuat kedua alur itu gagal dengan galat FK. Buku kode tanpa transaksi induknya tidak berguna (tidak ada yang bisa dilunasi), dan webhook untuk kode semacam itu tetap menjawab 404 seperti sekarang.

Kolom `discount_amount` dan `promo_code_id` di luar permintaan awal (id, transaction_id, code, amount, created_at): dibutuhkan supaya pembayaran lewat kode lama dicatat dengan potongan/promo yang berlaku untuk kode itu (bukan yang kebetulan aktif sekarang). `settled_at`/`settled_outcome` membedakan webhook yang diulang dari pembayaran ganda.

## Hasil latihan

### 0. Keadaan awal (sebelum migrasi D3)

```
== 0. keadaan awal (sebelum migrasi D3) ==
transactions: 7 baris, md5=e68b1d8a1198e03c5d27c40198de6a68
enrollments=1 promo_code_usage=1 promo_codes.used_count=HEMAT10:1,GRATIS:0
(tabel transaction_codes: tidak ada)
id user_id course_id bundle_id promo_code_id code amount original_amount discount_amount status snap_token payment_type raw_response created_at updated_at 
status	enum('pending','paid','failed','cancelled','expired','success')	YES		pending
```

7 transaksi sintetis: 1 biasa, 1 dengan promo terpasang (135.000, potongan 15.000), 1 yang promonya pernah dilepas, 1 gratis (promo 100%, tanpa token), 1 lunas Rp 0 (dengan baris `promo_code_usage` dan `enrollments`), 1 expired, 1 bundle.

### 1. `php artisan migrate --pretend` (ditinjau sebelum dijalankan)

```
$ php artisan migrate --pretend

   INFO  Running migrations.  

  2026_12_13_100000_create_transaction_codes_table ...........................  
  ⇂ create table `transaction_codes` (`id` bigint unsigned not null auto_increment primary key, `transaction_id` bigint unsigned not null, `code` varchar(255) not null, `amount` decimal(10, 2) not null, `discount_amount` decimal(12, 2) not null default '0', `promo_code_id` bigint unsigned null, `settled_at` timestamp null, `settled_outcome` varchar(20) null, `created_at` timestamp not null default CURRENT_TIMESTAMP) default character set utf8mb4 collate 'utf8mb4_unicode_ci'  
  ⇂ alter table `transaction_codes` add constraint `transaction_codes_transaction_id_foreign` foreign key (`transaction_id`) references `transactions` (`id`) on delete cascade  
  ⇂ alter table `transaction_codes` add constraint `transaction_codes_promo_code_id_foreign` foreign key (`promo_code_id`) references `promo_codes` (`id`) on delete set null  
  ⇂ alter table `transaction_codes` add unique `transaction_codes_code_unique`(`code`)  
  ⇂ insert ignore into `transaction_codes` (`transaction_id`, `code`, `amount`, `discount_amount`, `promo_code_id`, `created_at`) select `id`, `code`, `amount`, COALESCE(discount_amount, 0), `promo_code_id`, COALESCE(updated_at, created_at, CURRENT_TIMESTAMP) from `transactions`  
  2026_12_13_100100_add_needs_review_to_transactions_table ...................  
  ⇂ alter table `transactions` add `needs_review_at` timestamp null after `raw_response`  
  ⇂ alter table `transactions` add `needs_review_note` text null after `needs_review_at`
```

Hanya `CREATE TABLE`, `ADD CONSTRAINT`, `ADD UNIQUE`, `INSERT IGNORE ... SELECT` (pengisian buku kode), dan dua `ALTER TABLE ... ADD` kolom nullable. (Baris `select ... information_schema` hasil `--pretend` dibuang dari kutipan ini.)

### 2. `php artisan migrate --force` lalu isi buku kode diperiksa

```

$ php artisan migrate --force

   INFO  Running migrations.  

  2026_12_13_100000_create_transaction_codes_table .............. 14.44ms DONE
  2026_12_13_100100_add_needs_review_to_transactions_table ....... 6.22ms DONE


$ php artisan migrate:status | tail -4
  2026_12_08_120000_create_legacy_password_resets_table .............. [1] Ran  
  2026_12_13_100000_create_transaction_codes_table ................... [2] Ran  
  2026_12_13_100100_add_needs_review_to_transactions_table ........... [2] Ran
```

```
== 1. sesudah migrate: data lama utuh? ==
transactions: 7 baris, md5=e68b1d8a1198e03c5d27c40198de6a68
enrollments=1 promo_code_usage=1 promo_codes.used_count=HEMAT10:1,GRATIS:0

== isi buku kode (backfill) vs transactions ==
trx	ada_di_buku_kode	kode_sama	nominal_kode	nominal_trx	potongan_kode	potongan_trx	promo_sama	settled_at
1	1	1	150000.00	150000.00	0.00	0.00	1	NULL
2	1	1	135000.00	135000.00	15000.00	15000.00	1	NULL
3	1	1	150000.00	150000.00	0.00	0.00	1	NULL
4	1	1	0.00	0.00	150000.00	150000.00	1	NULL
5	1	1	0.00	0.00	0.00	0.00	1	NULL
6	1	1	150000.00	150000.00	0.00	0.00	1	NULL
7	1	1	250000.00	250000.00	0.00	0.00	1	NULL
baris_buku_kode	kode_unik
7	7
needs_review_tidak_null
0
```

Data lama **utuh**: jumlah baris dan `md5` seluruh isi `transactions` (semua kolom lama) sama dengan keadaan awal (`e68b1d8a…`), begitu juga `enrollments`, `promo_code_usage`, dan `used_count` promo. Tiap transaksi punya tepat satu baris buku kode yang kodenya sama dengan `transactions.code`, nominal/potongan/promo sama, 7 kode unik, tidak ada yang bertanda tinjauan.

### 3. Aman diulang

```

== 2. migrate ulang (tidak ada yang tertunda; aman diulang) ==

   INFO  Nothing to migrate.  

-- jalankan backfill() lagi langsung (dua kali) lalu hitung:
baris buku kode: 7
```

`migrate` ulang: tidak ada yang tertunda. Memanggil `backfill()` dua kali lagi langsung (meniru migrasi terhenti di tengah lalu diulang): tetap 7 baris (tidak ada duplikat, baris yang sudah ada tidak ditimpa).

### 4. `php artisan migrate:rollback --step=2`

```

== 3. rollback --step=2 ==

   INFO  Rolling back migrations.  

  2026_12_13_100100_add_needs_review_to_transactions_table ....... 4.52ms DONE
  2026_12_13_100000_create_transaction_codes_table ............... 3.07ms DONE


tabel transaction_codes ada?
0
kolom transactions:
id user_id course_id bundle_id promo_code_id code amount original_amount discount_amount status snap_token payment_type raw_response created_at updated_at 
transactions: 7 baris, md5=e68b1d8a1198e03c5d27c40198de6a68
enrollments=1 promo_code_usage=1 promo_codes.used_count=HEMAT10:1,GRATIS:0
```

Tabel `transaction_codes` hilang, kolom `transactions` kembali persis seperti awal, dan `md5` data lama **sama dengan keadaan awal**. Catatan: rollback membuang isi buku kode (termasuk catatan `settled_*` dan kode-kode lama yang terbit SESUDAH rilis); kode lama yang hilang itu tidak bisa dipulihkan dari mana pun. Rollback hanya dipakai bila ada masalah serius; bila dipakai setelah ada pembayaran lewat kode lama, catat dulu isi tabelnya (`SELECT * FROM transaction_codes`).

### 5. `php artisan migrate` lagi sesudah rollback

```
== 4. migrate lagi sesudah rollback ==

   INFO  Running migrations.  

  2026_12_13_100000_create_transaction_codes_table .............. 10.65ms DONE
  2026_12_13_100100_add_needs_review_to_transactions_table ....... 4.84ms DONE

7
e68b1d8a1198e03c5d27c40198de6a68
```

## Bukti perilaku di MariaDB sungguhan (bukan RefreshDatabase)

Midtrans dipalsukan; semuanya lewat layanan dan kernel HTTP sungguhan (`harness-d3/postrelease.php`):

```
--- 1. checkout lalu pasang/lepas/pasang promo (4 kode) ---
kode 1: TRX-01M9QFJ57MNF9NEZT5ZS78PKY8  nominal=150000.00 potongan=0.00 promo=- 
kode 2: TRX-01M9QFJ57YD0G93F4MMVF9AA5E  nominal=135000.00 potongan=15000.00 promo=1 
kode 3: TRX-01M9QFJ58BDYNH99WK60RNFS9R  nominal=150000.00 potongan=0.00 promo=- 
kode 4: TRX-01M9QFJ58FQ07N0VAEGJGYMN3T  nominal=135000.00 potongan=15000.00 promo=1 (AKTIF)

--- 2. webhook untuk kode PERTAMA (token lama, nominal lama 150000) diulang 3x, sekaligus webhook kode aktif ---
webhook kode lama #1 => {"message":"OK","result":"paid"}
webhook kode lama #2 => {"message":"OK","result":"already_paid"}
webhook kode lama #3 => {"message":"OK","result":"already_paid"}
webhook kode aktif   => {"message":"OK","result":"duplicate_payment"}

transaksi: status=paid amount=150000.00 promo_code_id=NULL needs_review_at=2026-12-13 10:35:47
catatan tinjauan: [2026-12-13 10:35] Pembayaran ganda: transaksi sudah lunas lewat kode TRX-01M9QFJ57MNF9NEZT5ZS78PKY8, tetapi kode TRX-01M9QFJ58FQ07N0VAEGJGYMN3T juga lunas di Midtrans Rp 135.000. Uang masuk dua kali; tidak ada akses/promo/email ganda. Putuskan pengembalian dana lewat dasbor Midtrans.
enrollment user/kursus: 1 | notifikasi invoice (database): 1 | used_count HEMAT10: 1 | promo_code_usage trx: 0

--- 3. nominal tidak cocok: kode lama dibayar Rp 100.000 ---
webhook => {"message":"OK","result":"needs_review"}
status=pending needs_review_at=TERISI enrollment=0
catatan: [2026-12-13 10:35] Kode lama TRX-01M9QFJ5ACCERDW3P1J2CC5SAD lunas di Midtrans Rp 100.000, tetapi nominal saat kode itu terbit Rp 150.000. Akses TIDAK diberikan; periksa dasbor Midtrans lalu putuskan.

--- 4. order lama dibatalkan (pending di Midtrans) ---
dibatalkan: ["TRX-01M9QFJ5ASCG3R8N36B96AF6DP"] (harus berisi TRX-01M9QFJ5ASCG3R8N36B96AF6DP)
```

Pembacaan: (1) setiap pasang/lepas promo menambah satu baris buku kode dengan nominalnya sendiri; (2) webhook kode **pertama** (token lama, nominal lama) melunasi sekali dan diulang tanpa efek tambahan; webhook kode aktif yang menyusul dikenali sebagai **pembayaran ganda** (uang masuk dua kali): tidak ada akses/invoice/promo ganda, dan ditandai tinjauan; (3) nominal Rp 100.000 pada kode yang diterbitkan Rp 150.000: tanpa akses, ditandai tinjauan, status tetap `pending`; (4) order lama yang berstatus `pending` di Midtrans dibatalkan setelah promo terpasang.

### Balapan webhook (proses PHP paralel, `harness-d3/concurrency.php`)

```
Putaran: 20 | pelanggaran invarian: 0 | respons 5xx: 0 | waktu respons terlama: 77 ms
Ragam hasil (urut abjad per putaran):
  10 x  lama+baru => duplicate_payment,paid
  7 x  lama+lama+baru => duplicate_payment,duplicate_payment,paid
  3 x  lama+lama+baru => already_paid,duplicate_payment,paid
```

Webhook kode lama dan kode baru (dan webhook kode lama yang dikirim dua kali) dilepas bersamaan dari proses terpisah. Invarian: tepat satu pelunasan, satu enrollment, satu invoice, pemakaian promo paling banyak satu, satu kode berstatus `applied`, sisanya `duplicate` (ditandai tinjauan), tanpa galat 5xx. Pemenang balapan bervariasi antar putaran (kode lama atau baru), jadi interleaving benar-benar terjadi.

Pembuktian bahwa harness ini sah: dengan `lockForUpdate` **dihapus** dari `CheckoutService::applyGatewayStatus`, 20 dari 20 putaran melanggar invarian (dua invoice dan dua kode berstatus `applied`: kerugian ganda). Lihat `harness-d3/BUKTI-UJI.md` (hasil mutan di harness dan 26 mutan pada tes PHPUnit).

### Balapan webhook vs pembeli menekan "Terapkan promo" (`harness-d3/concurrency2.php`)

```
Putaran: 40 | pelanggaran: 0 | 5xx: 0
  28 x  paid | promo_ditolak: Transaksi ini tidak lagi menunggu pembayaran. | kode_akhir=C1
  12 x  paid | promo_ok | kode_akhir=C2
```

Dua urutan tiba muncul: webhook lebih dulu (promo ditolak karena transaksi sudah lunas; kode tetap yang lama) atau promo lebih dulu (webhook kode lama tetap melunasi dengan nominal kode itu). 0 pelanggaran.

Temuan penting: dengan kunci baris di `applyPromoCode`/`removePromoCode` **dihapus** (keadaan kode SEBELUM D3: kedua metode itu tidak mengunci transaksi), 9 dari 60 putaran berakhir dengan transaksi yang sudah lunas Rp 150.000 tetapi **nominalnya tertimpa 135.000 dan promo terpasang** (pemakaian promo tidak tercatat). Jadi balapan ini sudah ada di kode lama; D3 menutupnya dengan mengunci baris transaksi (urutan kunci sama dengan `applyGatewayStatus`: transaksi dulu, baru promo) dan menolak pasang/lepas promo bila status bukan `pending`.

### Webhook kode lama berpromo sama, serentak (`harness-d3/concurrency3.php`)

Temuan peninjau: empat pembeli berbeda memasang lalu melepas promo yang **sama** (kode lama membawa promo), lalu empat webhook settlement untuk kode-kode lama itu dikirim bersamaan dari proses PHP terpisah. `applyOldCodePayment` menulis `transactions.promo_code_id` (InnoDB mengambil kunci **S** pada baris promo untuk cek FK) lalu `recordPromoUsage` meminta kunci **X** pada baris yang sama: proses-proses itu saling menunggu dan korban deadlock dijawab **500** (transaksi dibatalkan utuh, tidak ada data rusak; Midtrans mengulang). Perbaikan: baris promo dikunci **sebelum** `promo_code_id` ditulis (urutan transaksi lalu promo, sama dengan `applyPromoCode`).

```
MUTAN (kunci promo dibuang, = keadaan sebelum perbaikan):
Putaran: 8 | pembeli serentak per putaran: 4 | respons 5xx: 14 | putaran melanggar: 8
KODE SEBENARNYA:
Putaran: 20 | pembeli serentak per putaran: 4 | respons 5xx: 0 | putaran melanggar: 0
  20 x  paid,paid,paid,paid
```

Selain harness, tes PHPUnit `test_old_code_payment_locks_the_promo_row_before_writing_the_promo_to_the_transaction` memeriksa urutan kueri secara deterministik (FOR UPDATE pada `promo_codes` harus mendahului `UPDATE transactions SET promo_code_id`).

### Kuota promo dan harga pecahan

- **Kuota promo (`max_uses`)** dihitung dari pemakaian tercatat + transaksi pending yang membawa promo. Pembeli yang melepas promo membebaskan slotnya padahal token berdiskonnya masih hidup; bila pembeli lain mengambil slot terakhir lalu token berdiskon itu dibayar, `used_count` melampaui `max_uses`. Pembayaran sah **tidak ditolak** (akses diberikan, pemakaian tercatat), tetapi transaksi diberi tanda "Perlu tinjauan" dan log `warning` memuat kode transaksi dan kode promo (tanpa data pribadi). Sebelumnya: `max_uses=1, used_count=2, needs_review kosong`.
- **Harga pecahan** (mis. 99999,50): Snap menagih `(int) amount` = 99999, tetapi buku kode menyimpan 99999,50. Pembayaran sah lewat token awal dulu dianggap "nominal beda". Pembandingan kini memakai nominal yang **ditagih Snap** (rupiah bulat), dan catatan tinjauan menampilkan sen bila ada.
- **Kode yang digantikan** kini dijamin tercatat di buku (dengan nominal/potongan/promo saat itu) setiap kali `transactions.code` berganti, walau kode itu sebelumnya tidak punya baris buku (mis. transaksi dibuat di antara migrasi dan pemasangan kode, atau lewat penulisan tanpa event model).

## Langkah untuk pemilik (saat PR D3 dipasang)

1. Backup database baru (phpMyAdmin Export), simpan di luar `public_html`.
2. Ikuti **Urutan pemasangan** di atas (cara A atau B): migrasi **tidak** boleh menyusul sesudah situs naik dengan kode D3.
3. `php artisan migrate --pretend`: bandingkan dengan SQL di atas (hanya `CREATE TABLE`, `ADD CONSTRAINT/UNIQUE`, `INSERT IGNORE ... SELECT`, dua `ALTER TABLE ... ADD`). Lalu `php artisan migrate --force`.
4. Periksa (hanya `SELECT`): `SELECT COUNT(*) FROM transactions;` harus sama dengan `SELECT COUNT(*) FROM transaction_codes;` (satu kode aktif per transaksi saat ini), dan `SELECT COUNT(*) FROM transactions WHERE needs_review_at IS NOT NULL;` harus 0.
5. Uji ringan: buka panel admin Pembayaran (harus tampil), lalu buat satu transaksi uji sebagai peserta.
6. `php artisan transactions:reconcile` (dry-run; kode lama yang tercatat ikut diperiksa), baca tabelnya dan bagian **Catatan** di akhir keluarannya; lihat `D3-NEEDS-REVIEW.md`.
