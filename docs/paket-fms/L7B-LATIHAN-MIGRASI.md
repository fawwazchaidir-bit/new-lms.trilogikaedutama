# L-7b — Latihan migrasi (kolom baru `fms_outbox.sidik_kredensial`)

Dilatih di MariaDB 10.11 lokal, database sementara `lms_l7b_latihan` (sudah dihapus), dengan **data sintetis** (tanpa data nyata; surel fiktif `@example.test`). **Belum dilatih di MySQL 8** (hosting produksi): sandbox tidak punya MySQL 8. Sintaks yang dipakai (`ALTER TABLE ADD ... NULL`, `DROP COLUMN`) standar untuk keduanya, tetapi itu bukan bukti. Keluaran di bawah adalah keluaran nyata (hanya dirapikan: baris kosong dibuang dan nama DB dipersingkat); keluaran mentah lengkap dan skrip latihan ada di luar repo.

Cakupan dokumen ini hanya **skema**. Cara kerja penahanan target (L7-1), urutan deploy, dan pembatasannya ada di `docs/paket-fms/L1-L6-OUTBOX-FMS.md` bagian 16. Pendahulunya: `docs/paket-fms/L1-LATIHAN-MIGRASI.md` dan `docs/paket-fms/L7-LATIHAN-MIGRASI.md`.

## Isi migrasi (aditif)

| Berkas | Isi |
|---|---|
| `2026_12_27_100000_add_sidik_kredensial_to_fms_outbox_table.php` | Satu kolom baru di `fms_outbox`: `sidik_kredensial VARCHAR(16) NULL`, tanpa nilai bawaan, tanpa indeks baru |

Kolom itu menyimpan **sidik jari konfigurasi target** (16 karakter heksa dari HMAC-SHA256 berkunci `APP_KEY` atas nama target, URL, Key ID, dan rahasia) pada baris yang gagal karena FMS menolak kredensial (401 `AUTH_FAILED` atau 403). Ia **bukan rahasia** dan tidak dapat dibalik menjadi rahasia. Selama ada baris `gagal` yang sidiknya sama dengan konfigurasi target sekarang, pengirim menahan target itu.

Yang **tidak** disentuh: kolom lama, indeks lama, data lama, ENUM apa pun. Tidak ada `UPDATE`, `DELETE`, `TRUNCATE`, atau `DROP` pada tabel atau kolom yang sudah ada di `up()`. Migrasi aman dijalankan ulang (`up()` menambah hanya bila tabel ada dan kolom belum ada; `down()` membuang hanya bila ada) dan punya `down()`.

Pilihan yang perlu diketahui peninjau:

- **Tanpa indeks baru.** Kueri penahanan memakai awalan `fms_outbox_pick_index (kind, target, status)` yang membatasi pindaian pada baris `gagal` satu target; jumlahnya kecil (satu per kejadian penolakan kredensial).
- **Tanpa nilai bawaan di model** (`$attributes`) dan tanpa penyebutan kolom di jalur pelunasan: kode L-7b bisa terpasang sebelum `php artisan migrate` (urutan deploy cPanel). Pengirim memeriksa kolomnya (`FmsOutboxSchema::hasL7b()`); tanpa kolom ia berperilaku **persis seperti PR #50** (kredensial salah menghanguskan satu baris per eksekusi) dan tidak pernah menyebut kolom itu. Dijaga `FmsAuthHoldTest::test_tanpa_kolom_sidik_pengirim_berperilaku_seperti_pr_50_dan_tidak_menyebut_kolomnya` dan `FmsAuthHoldPageTest`. **Perlindungan baru aktif sesudah `migrate`: jalankan migrate sebelum `FMS_SYNC_ENABLED=true`.**
- **`down()` hanya membuang sidik** (penahanan lepas; perilaku kembali seperti sebelum L-7b). Data lain tidak berubah. Kolom dan tabel L-7 tidak tersentuh.
- **Rollback**: `--step=N` membatalkan N migrasi **terbaru apa pun**, jadi jalankan `php artisan migrate:status` lebih dulu dan hitung N dari baris paling bawah (migrasi lain yang lebih baru, mis. milik L-8, ikut terhitung). Bila tiga migrasi FMS adalah yang terbaru: `--step=3` membatalkan L-7b, riwayat, dan kolom L-7; hanya L-7b (dan hanya bila ia migrasi terbaru): `--step=1`. Lihat `docs/paket-fms/L1-L6-OUTBOX-FMS.md` bagian 8.
- **Tindak lanjut tinjauan (penanda basi kembali ke antrean otomatis, probe opsional, beberapa penanda, batas atas retensi) TIDAK menambah migrasi**: tidak ada kolom atau tabel baru dan tidak ada perubahan pada hasil latihan di bawah.

## Cara latihan dilakukan

Skrip latihan dan seluruh keluaran mentah disimpan di luar repo. Langkah:

1. Buat DB sementara; jalankan **semua migrasi kecuali migrasi L-7b** (91 dari 92 berkas, lewat `migrate --path=<salinan> --realpath` sehingga repo tidak disentuh).
2. Isi data sintetis: 8 baris `fms_outbox` (tiap status dan jenis, termasuk dua baris `gagal` 401 dan 403).
3. Checksum seluruh tabel lain (`CHECKSUM TABLE`, 57 tabel di luar `fms_outbox` dan `migrations`) dan md5 gabungan **33 kolom lama** `fms_outbox` sebelum migrasi L-7b.
4. `migrate --pretend`, `migrate`, bandingkan checksum, tulis sampel data L-7b.
5. `migrate:rollback --step=1`, bandingkan checksum.
6. `down()` dijalankan **langsung** dua kali berturut-turut (aman diulang), juga `up()` langsung dua kali.
7. `migrate` lagi (dengan pencatatan DDL yang benar-benar dijalankan), bandingkan checksum, lalu `migrate` terakhir.

## Hasil latihan

### 0 dan 1. Keadaan awal (semua migrasi tanpa L-7b) dan data sintetis

```
2026_12_25_110000_create_fms_outbox_table ..................... 22.79ms DONE
2026_12_26_100000_add_l7_columns_to_fms_outbox_table .......... 62.31ms DONE
2026_12_26_110000_create_fms_tindakan_admin_table .............. 7.66ms DONE
-- tabel fms_outbox kolom: 33  kolom sidik_kredensial ada: 0
id  transaction_id  target    kind    status          alasan_kode        last_http_status  last_reason
1   1               staging   sale    menunggu        NULL               NULL              NULL
2   1               produksi  sale    terkirim        NULL               201               NULL
3   2               staging   sale    gagal           NULL               401               AUTH_FAILED
4   2               produksi  sale    perlu_ditinjau  OVER_LIMIT         NULL              NULL
5   3               staging   sale    gagal           NULL               403               FORBIDDEN_IP
6   3               produksi  sale    ditutup         NULL               NULL              NULL
7   4               staging   sale    perlu_ditinjau  PERIOD_CLOSED      422               PERIOD_CLOSED
8   4               *         review  perlu_ditinjau  DUPLICATE_PAYMENT  NULL              NULL

baris  md5_kolom_lama (33 kolom lama fms_outbox, tiap NULL ditulis '~')
8      a8ca43997d6a6717afd4e17bd3400175
tabel lain di-checksum: 57 tabel
indeks fms_outbox: fms_outbox_notifikasi_index, fms_outbox_order_id_index, fms_outbox_pick_index, fms_outbox_retensi_index, fms_outbox_tx_target_dedupe_unique, PRIMARY
```

### 2. `php artisan migrate --pretend`

```
2026_12_27_100000_add_sidik_kredensial_to_fms_outbox_table .................
⇂ select exists (select 1 from information_schema.tables where table_schema = '<db>' and table_name = 'fms_outbox' and table_type in ('BASE TABLE', 'SYSTEM VERSIONED')) as `exists`
```

**Catatan jujur:** `--pretend` tidak menjalankan pemeriksaan `hasTable`/`hasColumn`, sehingga migrasi bersyarat ini tampak tidak melakukan apa-apa (ia keluar di awal karena `hasTable('fms_outbox')` dianggap salah dalam mode pretend). Itu keterbatasan `--pretend` untuk migrasi yang idempoten (sama seperti migrasi L-7), bukan cacat migrasi. DDL yang benar-benar dijalankan dicatat di langkah 7.

### 3. `php artisan migrate --force`

```
2026_12_27_100000_add_sidik_kredensial_to_fms_outbox_table .... 9.69ms DONE
```

Perbandingan terhadap keadaan sebelum migrasi L-7b:

```
md5_kolom_lama sesudah: 8  a8ca43997d6a6717afd4e17bd3400175   (sama persis dengan sebelum)
tabel lain (57, di luar fms_outbox dan migrations): IDENTIK
tabel migrations: 92 baris (sebelumnya 91; satu baris baru = migrasi L-7b)
indeks fms_outbox: tidak berubah
kolom fms_outbox: 34 (33 lama + 1 baru)
COLUMN_NAME       COLUMN_TYPE  IS_NULLABLE  COLUMN_DEFAULT
sidik_kredensial  varchar(16)  YES          NULL
sidik_kredensial pada 8 baris lama: 8 NULL dari 8
```

**Catatan jujur tentang pengukuran:** pada percobaan pertama skrip menandai "tabel lain berbeda" setelah `migrate` karena tabel `migrations` ikut dibandingkan (ia memang bertambah satu baris untuk migrasi L-7b dan berkurang lagi sesudah rollback). Skrip diperbaiki (tabel `migrations` dibandingkan terpisah lewat jumlah barisnya) dan seluruh latihan **diulang dari awal**; yang dilaporkan di atas dan di bawah adalah hasil pengulangan itu.

### 4. Tulis sampel data L-7b

Nilai ditulis langsung (SQL biasa) pada dua baris `gagal` untuk memastikan kolom dapat dipakai:

```
id  status  last_http_status  sidik_kredensial
3   gagal   401               0123456789abcdef
5   gagal   403               0123456789abcdef
```

### 5. `php artisan migrate:rollback --step=1`

```
2026_12_27_100000_add_sidik_kredensial_to_fms_outbox_table .... 11.06ms DONE
kolom fms_outbox: 33  sidik_kredensial ada: 0
md5_kolom_lama: 8  a8ca43997d6a6717afd4e17bd3400175   (IDENTIK dengan sebelum L-7b)
daftar kolom dan urutannya sama dengan sebelum L-7b
tabel lain: IDENTIK
migrasi L-7b tercatat: 0   migrasi L-7 tercatat: 2
```

Sampel data langkah 4 hilang (sifat `down()`); kedelapan baris lama utuh; migrasi L-7 tidak tersentuh.

### 6. `down()` dan `up()` dijalankan langsung dua kali

Bukan lewat `migrate:rollback`, tetapi memanggil berkas migrasi, dua putaran berturut-turut:

```
down() ke-1: OK; kolom fms_outbox=33; sidik ada=tidak; baris=8
down() ke-2: OK; kolom fms_outbox=33; sidik ada=tidak; baris=8
up() langsung ke-1: OK; kolom fms_outbox=34; sidik ada=ya
up() langsung ke-2: OK; kolom fms_outbox=34; sidik ada=ya
down() terakhir: sidik ada=tidak
md5_kolom_lama: 8  a8ca43997d6a6717afd4e17bd3400175   (IDENTIK)
```

Aman diulang di kedua arah: tidak ada galat dan tidak ada perubahan pada kolom lama.

### 7. `migrate` maju lagi (dengan pencatatan DDL yang benar-benar dijalankan)

```
DDL: alter table `fms_outbox` add `sidik_kredensial` varchar(16) null
2026_12_27_100000_add_sidik_kredensial_to_fms_outbox_table ..... 8.36ms DONE
md5_kolom_lama: 8  a8ca43997d6a6717afd4e17bd3400175   (IDENTIK dengan sebelum L-7b)
tabel lain: IDENTIK
kolom fms_outbox: 34   sidik_kredensial terisi: 0
```

Satu `ALTER` tunggal dan ringan (menambah kolom nullable). Pada data sintetis 8 baris ia memakan milidetik (angka di atas). Lamanya pada tabel produksi dan perilaku penguncian tabel selama `ALTER` **tidak diukur**; `fms_outbox` baru terisi sejak 1 Jan 2027 sehingga tabelnya kecil, tetapi jalankan `migrate` di luar jam ramai checkout. Di MySQL 8 **belum dilatih**.

### 8. `migrate` terakhir

```
INFO  Nothing to migrate.

2026_12_25_110000_create_fms_outbox_table .......................... [1] Ran
2026_12_26_100000_add_l7_columns_to_fms_outbox_table ............... [1] Ran
2026_12_26_110000_create_fms_tindakan_admin_table .................. [1] Ran
2026_12_27_100000_add_sidik_kredensial_to_fms_outbox_table ......... [2] Ran
```

DB sementara dihapus (`DROP DATABASE lms_l7b_latihan`; pemeriksaan sesudahnya: 0 database bernama itu).

## Yang dibuktikan dan yang belum

| Hal | Status |
|---|---|
| Migrasi maju tidak mengubah satu byte pun 33 kolom lama `fms_outbox` dan 57 tabel lain | Terbukti (md5 dan `CHECKSUM TABLE`, MariaDB 10.11) |
| Rollback satu langkah membuang hanya kolom baru, dan baris lama utuh | Terbukti (MariaDB 10.11) |
| `down()` dan `up()` aman diulang | Terbukti (latihan ini dan `FmsAuthHoldSchemaTest`) |
| Kode L-7b terpasang SEBELUM `migrate`: checkout, pelunasan, pengirim, dan halaman admin tetap jalan (pengirim berperilaku seperti PR #50) | Terbukti oleh tes (`FmsAuthHoldTest`, `FmsAuthHoldPageTest`: kolom dibuang sungguhan lalu skema dipulihkan) |
| Perlindungan penahanan target aktif tanpa `migrate` | **Tidak**: jalankan migrate sebelum `FMS_SYNC_ENABLED=true` |
| MySQL 8 sungguhan (hosting produksi) | **Belum dilatih** |
| Waktu `ALTER` pada tabel produksi yang sebenarnya | **Tidak diukur** (data sintetis 8 baris) |
| Cadangan DB sebelum `migrate` di produksi | Tanggung jawab operator; tidak dilatih di sini |
