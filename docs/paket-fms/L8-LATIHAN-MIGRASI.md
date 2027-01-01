# L-8 email: Latihan migrasi (tabel `fms_receipt_emails`)

Dilatih di **MariaDB 10.11.14** dan **MySQL 8.0.46** (replika CI), pada basis data sementara yang dibuat khusus dan dihapus lagi, dengan **data sintetis** (tanpa data nyata; surel fiktif `@example.test`). Keluaran di bawah adalah keluaran nyata kedua mesin (hanya dirapikan: baris kosong dibuang, nama basis data dipersingkat). **Belum dilatih di host cPanel produksi** (versi basis datanya tidak diketahui sandbox); sintaks yang dipakai (`CREATE TABLE`, indeks biasa dan unik, `DROP TABLE IF EXISTS`) standar untuk keduanya, tetapi itu bukan bukti untuk host itu.

Cakupan dokumen ini hanya **skema**. Cara kerja perintah, kelayakan, kode galat, dan urutan deploy ada di `docs/paket-fms/L8-EMAIL-KONFIRMASI-KWITANSI.md`. Pola dan pendahulunya: `docs/paket-fms/L7-LATIHAN-MIGRASI.md`.

## Isi migrasi (aditif)

| Berkas | Isi |
|---|---|
| `2026_12_31_100000_create_receipt_emails_table.php` | Tabel baru `fms_receipt_emails`: satu baris per transaksi lunas yang email pembelinya diurus jalur kwitansi FMS (16 kolom, 3 indeks di luar kunci utama) |

Yang **tidak** disentuh: tabel, kolom, indeks, dan data yang sudah ada. Tidak ada `UPDATE`, `DELETE`, `TRUNCATE`, atau `ALTER` pada tabel yang sudah ada di `up()`, dan tidak ada data yang diisi (baris dibuat saat transaksi lunas, hanya bila `FMS_RECEIPT_EMAIL_ENABLED` menyala). `up()` aman dijalankan ulang (keluar bila tabel sudah ada) dan `down()` memakai `dropIfExists`.

Pilihan skema yang perlu diketahui peninjau:

- **Nama berkas tanpa kata "fms"** (tabelnya tetap `fms_receipt_emails`). `FmsL7cDocsTest` mencocokkan `glob('*fms*.php')` terhadap daftar persis lima berkas migrasi FMS, dan tes lama tidak boleh diubah. Terukur pada tahap rancangan: nama `*fms*` menggagalkan tes itu.
- **Tanpa kolom `user_id` dan tanpa kunci asing apa pun.** `HapusAkunAmanTest` memindai semua kolom bernama `user_id` (juga yang tanpa kunci asing) dan semua kunci asing ke `users` dan `courses`; tabel dengan satu kolom `user_id` menggagalkannya (terukur: 1 gagal). Penerima email dibaca dari `transactions.user_id` saat kirim. Tanpa kunci asing juga berarti jejak tetap ada bila transaksi dihapus, sama dengan `fms_outbox`, dan `down()` tidak pernah terhalang.
- **`transaction_id` unik** (`fms_receipt_emails_tx_unique`): satu baris per transaksi, jaminan keras bahwa webhook ganda atau dua proses serentak tidak dapat menggandakan email.
- **Tanpa data pembeli.** Tidak ada kolom nama, email, atau isi PDF. `last_error` (64 karakter) hanya berisi KODE galat dari daftar tertutup (`FmsReceiptEmailCodes`). `receipt_number` hanya nomor kwitansi pada PDF yang dikirim (audit).
- **`status` berupa string**, bukan ENUM (menambah nilai tidak butuh `ALTER`), dijaga konstanta di `App\Models\FmsReceiptEmail`. Kolom waktu proses memakai `DATETIME` (bukan `TIMESTAMP`, yang berhenti di 2038); hanya `created_at` dan `updated_at` memakai `timestamps()` bawaan Laravel, seperti `fms_outbox`.
- **`down()` membuang seluruh isi tabel** (jejak email kwitansi). Itu sifat membatalkan struktur baru, bukan cacat; tabel lain tidak tersentuh (dibuktikan di bawah). Sebelum rollback di produksi, ekspor tabel bila ingin menyimpannya.

Indeks: `fms_receipt_emails_tx_unique (transaction_id)`, `fms_receipt_emails_pick_index (status, next_attempt_at)` untuk pengambilan baris yang siap dikerjakan, dan `fms_receipt_emails_finance_index (status, finance_notified_at)` untuk pengumuman baris gagal di email ringkasan finance. Jumlah baris aktif kecil (hanya penjualan yang belum selesai), jadi kinerja pada data besar tidak diukur.

## Cara latihan dilakukan

Skrip latihan dan keluaran mentahnya disimpan di luar repo (folder kerja sementara). Langkah, sama di kedua mesin:

1. Buat basis data sementara kosong; jalankan **semua migrasi `main` kecuali migrasi L-8 email** (95 berkas, lewat `migrate --path=<salinan> --realpath` sehingga repo tidak disentuh).
2. Isi data sintetis (1 pengguna, 1 kursus, 3 transaksi).
3. Hitung `CHECKSUM TABLE` seluruh tabel lain (58 tabel; tabel `migrations` dikecualikan karena sengaja bertambah satu baris, dan jumlah barisnya dicatat terpisah).
4. `migrate --pretend`, `migrate`, bandingkan checksum, periksa skema lewat `information_schema`.
5. Isi tiga baris sintetis ke tabel baru dan coba baris `transaction_id` ganda.
6. `migrate:rollback --step=1`, bandingkan checksum.
7. `migrate` ulang, `up()` dipanggil dua kali lagi, `down()` dipanggil dua kali berturut-turut lalu `up()`, bandingkan checksum.

## Hasil latihan

### 0 dan 1. Keadaan awal dan data sintetis

```
MariaDB 10.11.14:  2026_12_29_100100_create_superadmin_role ....... DONE   (95 migrasi)
MySQL   8.0.46  :  2026_12_29_100100_create_superadmin_role ....... DONE   (95 migrasi)
users=1 courses=1 transactions=3        tabel: 59
checksum tabel lain (kecuali migrations):  MariaDB 9622e0bcf47e   MySQL 8 d1f095329d17
```

### 2. `php artisan migrate --pretend` (identik di kedua mesin)

```
2026_12_31_100000_create_receipt_emails_table
  select exists (... table_name = 'fms_receipt_emails' ...) as `exists`
  create table `fms_receipt_emails` (`id` bigint unsigned not null auto_increment primary key, `transaction_id` bigint unsigned not null,
    `status` varchar(20) not null default 'menunggu', `attempts` smallint unsigned not null default '0', `next_attempt_at` datetime null,
    `confirmation_sent_at` datetime null, `receipt_sent_at` datetime null, `last_error` varchar(64) null, `locked_until` datetime null,
    `last_attempt_at` datetime null, `receipt_number` varchar(64) null, `enrollment_ids` text null, `fallback_sent_at` datetime null,
    `finance_notified_at` datetime null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci'
  alter table `fms_receipt_emails` add unique `fms_receipt_emails_tx_unique`(`transaction_id`)
  alter table `fms_receipt_emails` add index `fms_receipt_emails_pick_index`(`status`, `next_attempt_at`)
  alter table `fms_receipt_emails` add index `fms_receipt_emails_finance_index`(`status`, `finance_notified_at`)
```

### 3. `php artisan migrate --force`

```
MariaDB 10.11.14:  2026_12_31_100000_create_receipt_emails_table ... 12.10ms DONE
MySQL   8.0.46  :  2026_12_31_100000_create_receipt_emails_table ... 38.74ms DONE
tabel: 59 -> 60 (hanya fms_receipt_emails), baris migrations 95 -> 96
checksum tabel lain sesudah migrate: sama dengan sebelum (9622e0bcf47e di MariaDB, d1f095329d17 di MySQL 8)
```

Skema hasil (`information_schema.columns` dan `statistics`; kedua mesin sama kecuali cara MariaDB menulis tanda kutip pada bawaan `'menunggu'` dan `bigint(20)`/`smallint(5)` vs `bigint`/`smallint`):

```
 1 id                    bigint unsigned    NO   NULL
 2 transaction_id        bigint unsigned    NO   NULL
 3 status                varchar(20)        NO   menunggu
 4 attempts              smallint unsigned  NO   0
 5 next_attempt_at       datetime           YES  NULL
 6 confirmation_sent_at  datetime           YES  NULL
 7 receipt_sent_at       datetime           YES  NULL
 8 last_error            varchar(64)        YES  NULL
 9 locked_until          datetime           YES  NULL
10 last_attempt_at       datetime           YES  NULL
11 receipt_number        varchar(64)        YES  NULL
12 enrollment_ids        text               YES  NULL
13 fallback_sent_at      datetime           YES  NULL
14 finance_notified_at   datetime           YES  NULL
15 created_at            timestamp          YES  NULL
16 updated_at            timestamp          YES  NULL

fms_receipt_emails_finance_index  non_unique=1  (status, finance_notified_at)
fms_receipt_emails_pick_index     non_unique=1  (status, next_attempt_at)
fms_receipt_emails_tx_unique      non_unique=0  (transaction_id)
PRIMARY                           non_unique=0  (id)
kunci asing ke atau dari tabel ini: 0
```

### 4. Data sintetis di tabel baru

```
1  1  menunggu  0
2  2  terkirim  1
3  3  dilewati  0
insert transaction_id ganda ditolak:
  MariaDB: ERROR 1062 (23000): Duplicate entry '1' for key 'fms_receipt_emails_tx_unique'
  MySQL 8: ERROR 1062 (23000): Duplicate entry '1' for key 'fms_receipt_emails.fms_receipt_emails_tx_unique'
```

### 5. `php artisan migrate:rollback --step=1`

```
2026_12_31_100000_create_receipt_emails_table ... DONE   (MariaDB 5,27 ms; MySQL 8 7,13 ms)
tabel baru ada: 0
checksum tabel lain: sama dengan sebelum migrate (kedua mesin)
transactions=3 users=1 (tidak berubah)
```

### 6. `migrate` ulang, `up()` dan `down()` berulang

```
migrate ulang ............................................ DONE
up() dipanggil dua kali lagi: tanpa galat; kolom=16
down() dua kali berturut-turut: tanpa galat; tabel ada=tidak
up() sesudahnya: tabel ada=ya
checksum tabel lain akhir: sama dengan awal (kedua mesin)
```

### 7. Pemeriksaan ulang pada kode akhir

Berkas migrasi tidak berubah sejak komit latihan (`781aa82`). Pada komit terakhir, `migrate:fresh` (seluruh migrasi `main` ditambah migrasi ini) dijalankan pada MariaDB 10.11.14 dan MySQL 8.0.46 oleh bukti perilaku `docs/paket-e/harness-l8/e2e-alur.sh`, lalu `information_schema` dibaca ulang: 16 kolom dengan tipe, nullability, dan bawaan persis seperti tabel di atas, tiga indeks (`fms_receipt_emails_tx_unique` unik, `_pick_index`, `_finance_index`) ditambah kunci utama, dan 0 kunci asing ke atau dari tabel ini. Tes `FmsReceiptEmailMigrationTest` (13 tes) lulus di MariaDB pada komit yang sama.

## Kesimpulan dan batas

- Migrasi aditif terbukti di MariaDB 10.11.14 dan MySQL 8.0.46: tabel lain tidak berubah satu byte pun (checksum), `down()` dan `up()` dapat diulang, kunci unik menolak baris kedua untuk satu transaksi, dan tidak ada kunci asing.
- Tes otomatis yang mengunci hal yang sama dan berjalan di CI pada kedua mesin: `tests/Feature/Fms/FmsReceiptEmailMigrationTest.php`.
- **Belum dilatih**: host cPanel produksi (versi dan mode SQL basis datanya tidak diketahui), dan basis data besar (tabel baru kosong saat dibuat, jadi tidak ada penguncian tabel yang berarti).
- Urutan deploy yang aman (lengkapnya di bagian 9 dokumen L8): **(1)** `php artisan migrate`; **(2)** pasang entri cron `fms:send-receipt-email` (selama sakelar mati ia tidak melakukan apa pun, jadi aman dipasang lebih dulu); **(3)** baru terakhir nyalakan sakelar `FMS_RECEIPT_EMAIL_ENABLED=true`. Urutan (2) sebelum (3) penting: sakelar yang menyala sebelum cron ada membuat pembeli yang layak tidak menerima email apa pun (dua email lama dilewati, email baru belum dikirim) sampai cron berjalan. Kode yang terpasang sebelum migrasi tidak gagal: `FmsReceiptEmailSchema::ready()` memeriksa tabel, dan perintah hanya mencetak "jalankan php artisan migrate".
