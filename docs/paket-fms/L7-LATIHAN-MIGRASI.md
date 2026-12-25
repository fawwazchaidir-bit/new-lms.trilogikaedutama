# L-7 — Latihan migrasi (kolom baru fms_outbox + tabel riwayat tindakan admin)

Dilatih di MariaDB 10.11 lokal, database sementara `lms_l7_latihan` (sudah dihapus), dengan **data sintetis** (tanpa data nyata; surel fiktif `@example.test`). **Belum dilatih di MySQL 8** (hosting produksi): sandbox tidak punya MySQL 8. Sintaks yang dipakai (`ALTER TABLE ADD ... NULL/DEFAULT`, `CREATE TABLE`, indeks biasa, `DROP INDEX`, `DROP COLUMN`) standar untuk keduanya, tetapi itu bukan bukti. Keluaran di bawah adalah keluaran nyata (hanya dirapikan: baris kosong dibuang dan nama DB dipersingkat); keluaran mentah lengkap ada di luar repo.

Cakupan dokumen ini hanya **skema**. Cara kerja tindakan admin, kunci Idempotency, backfill, retensi, dan urutan deploy ada di `docs/paket-fms/L1-L6-OUTBOX-FMS.md`. Pendahulunya: `docs/paket-fms/L1-LATIHAN-MIGRASI.md`.

## Isi migrasi (aditif)

| Berkas | Isi |
|---|---|
| `2026_12_26_100000_add_l7_columns_to_fms_outbox_table.php` | 9 kolom baru di `fms_outbox` (semua nullable, kecuali `percobaan_manual` yang bernilai bawaan 0) dan 2 indeks baru |
| `2026_12_26_110000_create_fms_tindakan_admin_table.php` | Tabel baru `fms_tindakan_admin`: riwayat tindakan admin (hanya tambah, tanpa data pembeli, tanpa kunci asing) |

Kolom baru: `percobaan_manual` (n pada kunci `lms-tx:<id>:r<n>`), `dilepas_at`, `alasan_disetujui`, `ditutup_at`, `ditandai_setelah_kirim_at`, `ditandai_setelah_kirim_catatan`, `catatan_backfill`, `pii_purged_at`, `finance_notified_at`. Indeks baru: `fms_outbox_retensi_index (status, pii_purged_at)` dan `fms_outbox_notifikasi_index (status, finance_notified_at)`.

Yang **tidak** disentuh: kolom lama, indeks lama, data lama, ENUM apa pun. Tidak ada `UPDATE`, `DELETE`, `TRUNCATE`, atau `DROP` pada tabel atau kolom yang sudah ada di `up()`. Kedua migrasi aman dijalankan ulang (`up()` menambah hanya yang belum ada; `down()` membuang hanya yang ada) dan punya `down()`.

Pilihan skema yang perlu diketahui peninjau:

- **Tidak ada foreign key dari `fms_tindakan_admin` ke `fms_outbox` maupun `users`.** `down()` migrasi L-1 menjatuhkan `fms_outbox` dan akan gagal bila ada kunci asing yang menunjuknya (tes lama `FmsOutboxMigrationTest` melakukannya). Admin yang kelak dihapus tidak boleh menghapus jejak tindakannya; tampilan menyebut "(admin dihapus)".
- **Kolom L-7 tanpa nilai bawaan di model** (`$attributes`): kode L-7 bisa terpasang sebelum `php artisan migrate` dijalankan (urutan deploy cPanel), dan INSERT baris outbox oleh jalur pelunasan tidak boleh menyebut kolom yang belum ada. Nilai bawaan `percobaan_manual` (0) ada di database. Dijaga tes `FmsL7LegacySchemaHotPathTest`.
- **`down()` membuang data L-7 pada kolom-kolom itu** (mis. waktu Lepas, tanda setelah kirim, penanda retensi, dan seluruh isi tabel riwayat). Itu sifat membatalkan struktur baru, bukan cacat; sesudah `down()` baris outbox lama tetap utuh (dibuktikan di bawah). Sebelum rollback di produksi, ekspor tabel riwayat bila ingin menyimpannya.
- **Kolom waktu `DATETIME`** (bukan `TIMESTAMP` yang berhenti di 2038), seperti migrasi `fms_outbox`.

## Cara latihan dilakukan

Skrip latihan dan seluruh keluaran mentah disimpan di luar repo (folder kerja sementara). Langkah:

1. Buat DB sementara; jalankan **semua migrasi `main` kecuali dua migrasi L-7** (89 dari 91 berkas, lewat `migrate --path=<salinan> --realpath` sehingga repo tidak disentuh).
2. Isi data sintetis (4 pengguna, 1 kursus, 3 transaksi, 6 baris `fms_outbox`: tiap status dan jenis).
3. Checksum seluruh tabel lain (`CHECKSUM TABLE`, 56 tabel) dan md5 gabungan **kolom lama** `fms_outbox` sebelum migrasi L-7.
4. `migrate --pretend`, `migrate`, bandingkan checksum, tulis sampel data L-7.
5. `migrate:rollback --step=2`, bandingkan checksum.
6. `down()` kedua migrasi dijalankan **langsung** dua kali berturut-turut (aman diulang).
7. `migrate` lagi, bandingkan checksum, lalu `migrate` terakhir.

## Hasil latihan

### 0 dan 1. Keadaan awal (migrasi `main` tanpa L-7) dan data sintetis

```
2026_12_24_100000_add_redeemed_by_to_alumni_codes .............. 4.80ms DONE
2026_12_25_100000_add_fms_product_code_to_courses_table ........ 4.52ms DONE
2026_12_25_110000_create_fms_outbox_table ..................... 11.22ms DONE
-- tabel fms_outbox kolom: 24  tabel fms_tindakan_admin ada: 0
users=4 courses=1 transactions=3 fms_outbox=6
id  transaction_id  target    kind    status          alasan_kode        attempts  receipt_number
1   1              staging   sale    menunggu        NULL               0         NULL
2   1              produksi  sale    terkirim        NULL               1         LMS-2027-000001
3   2              staging   sale    gagal           NULL               1         NULL
4   2              produksi  sale    perlu_ditinjau  OVER_LIMIT         0         NULL
5   3              staging   sale    perlu_ditinjau  PERIOD_CLOSED      1         NULL
6   3              *         review  perlu_ditinjau  DUPLICATE_PAYMENT  0         NULL

baris  md5_kolom_lama (24 kolom lama fms_outbox, tiap NULL ditulis '~')
6      df205b29839fc6d8f2ad7936fd0aa4d6
(56 tabel lain: checksum dicatat; contoh: alumni_codes 0, bundles 0, cache 1416113080, ...)
```

### 2. `php artisan migrate --pretend`

```
2026_12_26_100000_add_l7_columns_to_fms_outbox_table .......................
⇂ select exists (select 1 from information_schema.tables where table_schema = '...' and table_name = 'fms_outbox' and table_type in ('BASE TABLE', 'SYSTEM VERSIONED')) as `exists`
2026_12_26_110000_create_fms_tindakan_admin_table ..........................
⇂ select exists (select 1 from information_schema.tables where ... table_name = 'fms_tindakan_admin' ...) as `exists`
⇂ create table `fms_tindakan_admin` (... 15 kolom ...) default character set utf8mb4 collate 'utf8mb4_unicode_ci'
⇂ alter table `fms_tindakan_admin` add index `fms_tindakan_outbox_index`(`outbox_id`, `id`)
```

**Catatan jujur:** `--pretend` tidak menjalankan pemeriksaan `hasTable`/`hasColumn`/`hasIndex`, sehingga migrasi bersyarat pertama (`add_l7_columns`) tampak tidak melakukan apa-apa (ia keluar di awal karena `hasTable('fms_outbox')` dianggap salah dalam mode pretend). Itu keterbatasan `--pretend` untuk migrasi yang idempoten, bukan cacat migrasi. DDL yang benar-benar dijalankan dicatat di langkah 7 (`DB::listen`).

### 3. `php artisan migrate --force`

```
2026_12_26_100000_add_l7_columns_to_fms_outbox_table .......... 42.84ms DONE
2026_12_26_110000_create_fms_tindakan_admin_table .............. 6.64ms DONE
kolom_fms_outbox: 33 (24 lama + 9 baru)
```

Perbandingan terhadap keadaan sebelum migrasi L-7:

```
baris  md5_kolom_lama
6      df205b29839fc6d8f2ad7936fd0aa4d6          (sama persis dengan sebelum migrasi)
tabel lain (56 tabel, CHECKSUM TABLE): IDENTIK
fms_outbox kolom lama: IDENTIK
```

Kolom baru pada keenam baris lama: `percobaan_manual = 0`, semua kolom baru lain `NULL`.

### 4. Tulis sampel data L-7

Satu baris riwayat dan nilai pada kolom baru ditulis langsung (SQL biasa) untuk memastikan kolom dan tabelnya dapat dipakai:

```
baris_riwayat: 1
id  percobaan_manual  dilepas_at           alasan_disetujui  ditandai_setelah_kirim_at
2   0                 NULL                 NULL              2027-01-13 05:30:00
4   1                 2027-01-13 03:00:00  OVER_LIMIT        NULL
```

### 5. `php artisan migrate:rollback --step=2`

```
2026_12_26_110000_create_fms_tindakan_admin_table .............. 3.96ms DONE
2026_12_26_100000_add_l7_columns_to_fms_outbox_table .......... 43.66ms DONE
kolom_fms_outbox: 24      tabel_riwayat_ada: 0
indeks fms_outbox: fms_outbox_order_id_index, fms_outbox_pick_index, fms_outbox_tx_target_dedupe_unique, PRIMARY
```

```
baris  md5_kolom_lama
6      df205b29839fc6d8f2ad7936fd0aa4d6
tabel lain: IDENTIK
fms_outbox kolom lama: IDENTIK
```

Dua indeks baru ikut hilang; indeks lama (`PRIMARY`, unik transaksi-target-dedupe, `pick`, `order_id`) tetap. Sampel data L-7 dari langkah 4 hilang (sifat `down()`); keenam baris lama utuh.

### 6. `down()` dijalankan langsung dua kali

Bukan lewat `migrate:rollback` (yang akan membuka migrasi L-1 di bawahnya), tetapi memanggil `down()` kedua berkas, dua putaran berturut-turut:

```
down() ke-1: OK; kolom fms_outbox=24; tabel riwayat ada=tidak; baris fms_outbox=6
down() ke-2: OK; kolom fms_outbox=24; tabel riwayat ada=tidak; baris fms_outbox=6
md5 kolom lama: df205b29839fc6d8f2ad7936fd0aa4d6 (tidak berubah)
migrasi L-7 yang tercatat di tabel migrations: 0
```

Aman diulang: tidak ada galat dan tidak ada perubahan.

### 7. `migrate` maju lagi (dengan pencatatan DDL yang benar-benar dijalankan)

```
DDL: alter table `fms_outbox` add `percobaan_manual` int unsigned not null default '0'
DDL: alter table `fms_outbox` add `dilepas_at` datetime null
DDL: alter table `fms_outbox` add `alasan_disetujui` varchar(255) null
DDL: alter table `fms_outbox` add `ditutup_at` datetime null
DDL: alter table `fms_outbox` add `ditandai_setelah_kirim_at` datetime null
DDL: alter table `fms_outbox` add `ditandai_setelah_kirim_catatan` text null
DDL: alter table `fms_outbox` add `catatan_backfill` text null
DDL: alter table `fms_outbox` add `pii_purged_at` datetime null
DDL: alter table `fms_outbox` add `finance_notified_at` datetime null
DDL: alter table `fms_outbox` add index `fms_outbox_retensi_index`(`status`, `pii_purged_at`)
DDL: alter table `fms_outbox` add index `fms_outbox_notifikasi_index`(`status`, `finance_notified_at`)
DDL: create table `fms_tindakan_admin` (... 15 kolom ...)
DDL: alter table `fms_tindakan_admin` add index `fms_tindakan_outbox_index`(`outbox_id`, `id`)
2026_12_26_100000_add_l7_columns_to_fms_outbox_table .......... 54.28ms DONE
2026_12_26_110000_create_fms_tindakan_admin_table ............. 26.01ms DONE
```

Sesudah up ulang:

```
baris  md5_kolom_lama: 6  df205b29839fc6d8f2ad7936fd0aa4d6   (IDENTIK dengan sebelum migrasi L-7)
tabel lain (56 tabel): IDENTIK
kolom_fms_outbox: 33   baris_riwayat: 0   maks_percobaan_manual: 0
```

Satu `ALTER` per kolom (bukan satu `ALTER` besar) disengaja: bila migrasi terhenti di tengah, kolom yang sudah ada tidak diulang dan sisanya dilanjutkan pada `migrate` berikutnya. Pada data sintetis 6 baris tiap `ALTER` memakan puluhan milidetik (angka di atas). Lamanya pada tabel produksi dan perilaku penguncian tabel selama `ALTER` **tidak diukur**; `fms_outbox` baru terisi sejak 1 Jan 2027 sehingga tabelnya kecil, tetapi jalankan `migrate` di luar jam ramai checkout. Di MySQL 8 **belum dilatih**.

### 8. `migrate` terakhir

```
INFO  Nothing to migrate.

2026_12_25_110000_create_fms_outbox_table .......................... [1] Ran
2026_12_26_100000_add_l7_columns_to_fms_outbox_table ............... [2] Ran
2026_12_26_110000_create_fms_tindakan_admin_table .................. [2] Ran
```

DB sementara dihapus (`DROP DATABASE lms_l7_latihan`; pemeriksaan sesudahnya: 0 database bernama itu).

## Yang dibuktikan dan yang belum

| Hal | Status |
|---|---|
| Migrasi maju tidak mengubah satu byte pun kolom lama `fms_outbox` dan 56 tabel lain | Terbukti (md5 dan `CHECKSUM TABLE`, MariaDB 10.11) |
| Rollback satu langkah membuang hanya struktur L-7, dan baris lama utuh | Terbukti (MariaDB 10.11) |
| `down()` aman diulang; `up()` aman dijalankan dua kali | Terbukti (latihan ini dan `FmsL7MigrationTest`) |
| Kode L-7 terpasang SEBELUM `migrate`: pelunasan, penahanan, pengirim, dan tanda D3 tetap jalan | Terbukti oleh tes `FmsL7LegacySchemaHotPathTest` (skema lama dibuat sungguhan) |
| MySQL 8 sungguhan (hosting produksi) | **Belum dilatih** |
| Waktu `ALTER` pada tabel produksi yang sebenarnya | **Tidak diukur** (data sintetis 6 baris) |
| Cadangan DB sebelum `migrate` di produksi | Tanggung jawab operator; tidak dilatih di sini |
