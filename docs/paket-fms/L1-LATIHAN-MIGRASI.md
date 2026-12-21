# L-1 — Latihan migrasi (courses.fms_product_code + fms_outbox)

Dilatih di MariaDB 10.11 lokal, database `lms_br_fms`, dengan **data sintetis** (tanpa data nyata; surel fiktif `@example.test`). Belum dilatih di MySQL 8 sungguhan (hosting produksi); sintaks yang dipakai (`CREATE TABLE`, `ALTER TABLE ADD`, indeks) standar untuk keduanya. Keluaran di bawah adalah keluaran nyata (hanya dirapikan: baris kosong dibuang).

Cakupan dokumen ini hanya **skema**. Urutan deploy dan cara kerja integrasi secara keseluruhan ada di `docs/paket-fms/L1-L6-OUTBOX-FMS.md` (ditulis pada langkah berikutnya di PR yang sama).

## Isi migrasi (aditif)

| Berkas | Isi |
|---|---|
| `2026_12_25_100000_add_fms_product_code_to_courses_table.php` | Satu kolom **nullable** baru di `courses`: `fms_product_code` varchar(64) (L-3) |
| `2026_12_25_110000_create_fms_outbox_table.php` | Tabel baru `fms_outbox` (L-1): antrean keluar penjualan ke FMS |

Yang **tidak** disentuh: kolom lama, indeks lama, data lama, ENUM apa pun. Tidak ada `DROP`, `TRUNCATE`, `UPDATE`, atau `DELETE` pada tabel yang sudah ada. Keduanya aman dijalankan ulang (`up()` memeriksa keberadaan kolom/tabel) dan punya `down()`.

Pilihan skema `fms_outbox` yang perlu diketahui peninjau:

- **`transaction_id` tanpa foreign key.** Outbox adalah jejak uang yang dikirim ke pembukuan. `ON DELETE CASCADE` akan menghapusnya diam-diam saat pengguna atau transaksinya dihapus (`transactions.user_id` sendiri cascade), dan `RESTRICT` akan menggagalkan penghapusan pengguna/transaksi yang berjalan hari ini. Baris outbox berdiri sendiri (order_id, nominal, dan payload beku ada di dalamnya). Akibat yang disengaja: baris dapat menunjuk transaksi yang sudah tidak ada. Akibat lain yang perlu diketahui pemilik: payload beku memuat nama dan email pembeli, jadi baris tetap menyimpannya walau akun pembeli dihapus (lihat batas v1 di dokumen ringkasan).
- **`payload_json` bertipe LONGTEXT, bukan JSON.** Tipe JSON MySQL menata ulang kunci dan spasi, padahal yang dikirim dan ditandatangani ke FMS adalah byte persis yang dibekukan (`payload_sha256` membuktikannya). Dijaga tes `FmsOutboxModelTest::test_payload_beku_tersimpan_byte_demi_byte_tanpa_ditata_ulang`.
- **`status` dan `alasan_kode` string, bukan ENUM**, supaya menambah nilai tidak butuh `ALTER`; nilainya dijaga konstanta di `App\Models\FmsOutbox`.
- **Kolom waktu `DATETIME`** (bukan `TIMESTAMP` yang berhenti di 2038), seperti kolom masa akses E17.
- **Unik** `(transaction_id, target, dedupe_key)`: satu baris penjualan per transaksi dan target; entri tinjauan memakai target konstan `*` dan `dedupe_key` sendiri.

## Hasil latihan

### 0. Keadaan awal (migrasi `main` sampai `2026_12_24_100000`, data sintetis)

2 pengguna, 2 kursus, 2 transaksi (1 lunas, 1 pending), 1 enrollment, 2 baris `transaction_codes`.

```
courses                            baris=2    checksum=3652954945
enrollments                        baris=1    checksum=4019513787
transactions                       baris=2    checksum=463899452
transaction_codes                  baris=2    checksum=2968778767
users                              baris=2    checksum=1135366129
(tabel fms_outbox: tidak ada; kolom courses.fms_product_code: tidak ada)
md5 kolom lama courses = db8f025b7d71920fb6710a716431052a
```

### 1. `php artisan migrate --pretend` (ditinjau sebelum dijalankan)

```
   INFO  Running migrations.
  2026_12_25_100000_add_fms_product_code_to_courses_table ....................
  ⇂ select column_name as `name`, data_type as `type_name`, column_type as `type`, collation_name as `collation`, is_nullable as `nullable`, column_default as `default`, column_comment as `comment`, generation_expression as `expression`, extra as `extra` from information_schema.columns where table_schema = 'lms_br_fms' and table_name = 'courses' order by ordinal_position asc
  ⇂ alter table `courses` add `fms_product_code` varchar(64) null
  2026_12_25_110000_create_fms_outbox_table ..................................
  ⇂ select exists (select 1 from information_schema.tables where table_schema = 'lms_br_fms' and table_name = 'fms_outbox' and table_type in ('BASE TABLE', 'SYSTEM VERSIONED')) as `exists`
  ⇂ create table `fms_outbox` (`id` bigint unsigned not null auto_increment primary key, `transaction_id` bigint unsigned not null, `target` varchar(20) not null, `kind` varchar(10) not null default 'sale', `dedupe_key` varchar(100) not null default 'sale', `status` varchar(20) not null default 'menunggu', `alasan_kode` varchar(40) null, `alasan_catatan` text null, `order_id` varchar(100) not null, `midtrans_transaction_id` varchar(100) null, `gross_amount` bigint unsigned not null default '0', `payload_json` longtext null, `payload_sha256` char(64) null, `attempts` int unsigned not null default '0', `next_attempt_at` datetime null, `last_attempt_at` datetime null, `locked_until` datetime null, `last_http_status` smallint unsigned null, `last_reason` varchar(100) null, `last_error` varchar(255) null, `receipt_number` varchar(64) null, `sent_at` datetime null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci'
  ⇂ alter table `fms_outbox` add unique `fms_outbox_tx_target_dedupe_unique`(`transaction_id`, `target`, `dedupe_key`)
  ⇂ alter table `fms_outbox` add index `fms_outbox_pick_index`(`kind`, `target`, `status`, `next_attempt_at`)
  ⇂ alter table `fms_outbox` add index `fms_outbox_order_id_index`(`order_id`)
```

### 2. `php artisan migrate --force`

```
   INFO  Running migrations.
  2026_12_25_100000_add_fms_product_code_to_courses_table ........ 5.07ms DONE
  2026_12_25_110000_create_fms_outbox_table ...................... 9.54ms DONE
```

Perbandingan checksum seluruh tabel terhadap keadaan awal (`diff` hanya menampilkan yang berbeda):

```
16a17
> fms_outbox                         baris=0    checksum=0
29c30
< migrations                         baris=87   checksum=1921523127
---
> migrations                         baris=89   checksum=442071995
```

Hanya dua perbedaan: tabel baru `fms_outbox` (kosong) dan tabel `migrations` (dua baris baru). Tabel `courses`, `transactions`, `transaction_codes`, `enrollments`, `users`, dan semua tabel lain **tidak berubah**. md5 kolom lama `courses` setelah migrasi: `db8f025b7d71920fb6710a716431052a` (sama dengan keadaan awal). Kolom baru berisi NULL untuk semua kursus yang ada.

### 3. Uji tulis lalu `php artisan migrate:rollback --step=2`

Tiga baris outbox sintetis (dua baris penjualan untuk staging dan produksi, satu entri tinjauan `DUPLICATE_PAYMENT`) dan satu kode produk diisi, lalu duplikat ditolak oleh indeks unik:

```
id	transaction_id	target	kind	dedupe_key	status	alasan_kode	gross_amount
1	1	staging	sale	sale	menunggu	NULL	299000
2	1	produksi	sale	sale	menunggu	NULL	299000
3	1	*	review	dup:TRX-UJI-0009	perlu_ditinjau	DUPLICATE_PAYMENT	299000
id	fms_product_code
1	EL-UJI-L1
2	NULL
--------------
insert into fms_outbox (transaction_id,target,order_id,gross_amount,created_at,updated_at) values (1,'staging','TRX-UJI-0001',299000,now(),now())
--------------

ERROR 1062 (23000) at line 1: Duplicate entry '1-staging-sale' for key 'fms_outbox_tx_target_dedupe_unique'
```

Rollback:

```
   INFO  Rolling back migrations.
  2026_12_25_110000_create_fms_outbox_table ...................... 3.68ms DONE
  2026_12_25_100000_add_fms_product_code_to_courses_table ........ 4.57ms DONE
```

Sesudah rollback: tabel `fms_outbox` ada? `0`; kolom `courses.fms_product_code` ada? `0` (keluaran `0` dan `0` di bawah).

```
0
0
```

Perbandingan checksum semua tabel dengan keadaan awal: **tidak ada perbedaan** (keluaran `diff` kosong), termasuk tabel `migrations` (kembali 87 baris). md5 kolom lama `courses` kembali `db8f025b7d71920fb6710a716431052a`. Catatan: rollback membuang data tabel baru dan kode produk yang sudah diisi; itu sifat `down()` pada struktur baru, bukan kehilangan data lama.

### 4. Migrasi ulang

```
   INFO  Running migrations.
  2026_12_25_100000_add_fms_product_code_to_courses_table ........ 4.92ms DONE
  2026_12_25_110000_create_fms_outbox_table ...................... 8.02ms DONE
```

Perbandingan dengan keadaan awal (hanya `fms_outbox` kosong dan `migrations` yang berbeda):

```
16a17
> fms_outbox                         baris=0    checksum=0
29c30
< migrations                         baris=87   checksum=1921523127
---
> migrations                         baris=89   checksum=1039828826
```

Data tabel lain tetap utuh (checksum sama sebelum dan sesudah seluruh rangkaian):

```
courses                            baris=2    checksum=3652954945
enrollments                        baris=1    checksum=4019513787
transactions                       baris=2    checksum=463899452
transaction_codes                  baris=2    checksum=2968778767
users                              baris=2    checksum=1135366129
```

`php artisan migrate --force` sekali lagi menjawab `Nothing to migrate.` Dicoba juga lewat model Eloquent pada database yang sama (`Course::update(['fms_product_code' => ...])` dan `FmsOutbox::create(...)`): `kode=EL-UJI-L1 outbox_status=menunggu kind=sale dedupe=sale`; data uji dibersihkan sesudahnya.

## Rollback aman

Untuk membatalkan: `php artisan migrate:rollback --step=2` (membuang `fms_outbox` lalu kolom `fms_product_code`). Kode L-3 (admin kursus) tidak gagal bila kolom belum ada: isian kode produk hanya disimpan bila kolomnya ada, jadi admin tetap bisa menyimpan kursus apa pun (dijaga tes `CourseFmsProductCodeTest::test_admin_tetap_bisa_menyimpan_kursus_bila_kode_terpasang_sebelum_migrasi_kolom_kode_produk`). Urutan yang disarankan tetap: **migrasi lebih dulu**, baru kode.

## Yang dijaga tes otomatis

`tests/Feature/FmsOutboxMigrationTest.php`: `down()` kedua migrasi dijalankan sungguhan (tanpa baris data karena DDL meng-commit transaksi tes MySQL; skema dipulihkan di `finally`), `up()` aman diulang, dan kolom baru nullable. `tests/Feature/CourseFmsProductCodeTest.php`: admin tetap bisa menyimpan kursus ketika kolom belum ada (baris sementara dihapus lagi di `finally`). `tests/Feature/FmsOutboxModelTest.php`: kolom, unik per (transaksi, target, dedupe_key), byte payload, tidak ada foreign key, baris selamat dari penghapusan pengguna, konstanta status dan alasan.
