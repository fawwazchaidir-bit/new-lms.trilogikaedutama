# L-10: latihan migrasi (kolom arsip `post_test_questions.archived_at` dan `archived_by`)

Dilatih di **MySQL 8.0.46** (replika CI GitHub, yang memakai MySQL 8) **dan** MariaDB 10.11.14, masing-masing di database sementara (sudah dihapus), dengan **data sintetis** (tanpa data nyata; surel fiktif `@example.test`). Sintaks yang dipakai (`ALTER TABLE ADD ... NULL`, `ADD CONSTRAINT ... FOREIGN KEY ... ON DELETE SET NULL`, `DROP FOREIGN KEY`, `DROP COLUMN`) standar untuk keduanya. Keluaran di bawah adalah keluaran nyata (hanya dirapikan: baris kosong dibuang, nama DB dipersingkat, dan angka milidetik dibulatkan); keluaran mentah lengkap dan skrip latihan ada di luar repo, mengikuti `docs/paket-fms/L7B-LATIHAN-MIGRASI.md`.

Cakupan dokumen ini hanya **skema**. Perilaku fitur ada di `docs/paket-e/L10-HAPUS-MODUL-DAN-ARSIP-SOAL.md`; hal yang belum diputuskan di `docs/paket-e/USULAN-KEPUTUSAN-L10.md` (K2 urutan rilis, K3 FK, K4 indeks).

## Isi migrasi (aditif)

| Berkas | Isi |
|---|---|
| `2026_12_28_100000_add_archive_columns_to_post_test_questions.php` | Dua kolom baru di `post_test_questions`: `archived_at TIMESTAMP NULL` (sesudah `point`) dan `archived_by BIGINT UNSIGNED NULL` (sesudah `archived_at`), FK `ptq_archived_by_fk` ke `users(id)` `ON DELETE SET NULL` |

`archived_at` NULL berarti aktif: semua soal lama otomatis aktif tanpa `UPDATE`. `archived_by` menyimpan id staf (admin atau instruktur) yang mengarsipkan; bukan data peserta.

Yang **tidak** disentuh: kolom lama, indeks lama, FK lama, data lama, ENUM apa pun. Tidak ada `UPDATE`, `DELETE`, `TRUNCATE`, atau `DROP` pada tabel atau kolom yang sudah ada di `up()`. Migrasi punya `down()`.

Pilihan yang perlu diketahui peninjau:

- **Tanpa indeks baru** (K4): kueri soal aktif selalu memfilter `post_test_id` yang sudah terindeks (`ptq_posttest_order_idx`, `ptq_test_module_idx`), lalu `archived_at IS NULL` pada ratusan baris. Satu-satunya indeks baru adalah indeks otomatis untuk FK `archived_by`.
- **FK `ON DELETE SET NULL`** (K3): mengikuti `graded_by`, `created_by`, dan `course_module_id`. Menghapus akun staf tidak menahan atau menghapus soal; yang hilang hanya identitas pengarsip (diuji `ArsipSoalMigrasiTest::test_fk_pengarsip_menjadi_null_saat_pengguna_dihapus_dan_soal_tetap_arsip`).
- **`up()` bertahap dan idempoten.** DDL MySQL tidak transaksional, jadi migrasi yang terhenti di tengah (mis. kolom pertama sudah, kolom kedua belum) dilengkapi saat dijalankan ulang: kolom pertama hanya bila belum ada, kolom kedua hanya bila belum ada, FK hanya bila belum ada (dideteksi lewat `Schema::getForeignKeys`, bukan ditebak lewat nama). Diuji `ArsipSoalMigrasiTest::test_up_aman_diulang_dan_melengkapi_fk_yang_hilang` (FK hilang, dan kolom pertama saja).
- **`down()` aman diulang**: melepas FK (nama dibaca dari skema), lalu membuang kolom yang ada; tidak menyentuh kolom lain.
- **Kolom tidak di `$fillable`**: `archived_at` dan `archived_by` hanya diisi lewat `update()` kueri oleh `PostTestManager`.
- **Kode terpasang SEBELUM `migrate`** (urutan SOP cPanel): `App\Support\PostTestArchiveSchema::ready()` membuat kode berperilaku seperti sebelum L-10 (relasi tanpa filter arsip, tombol arsip tersembunyi). **Perlindungan "soal arsip tidak diundi" baru aktif sesudah `php artisan migrate`.** Diuji `ArsipSoalMigrasiTest::test_kode_baru_sebelum_migrate_tetap_berjalan` dan `::test_aksi_arsip_sebelum_migrate_ditolak_dengan_pesan_jelas_dan_tanpa_efek` (kolom dibuang sungguhan, lalu skema dipulihkan dengan `migrate:fresh`).
- **Rollback**: `--step=N` membatalkan N migrasi **terbaru apa pun**, jadi jalankan `php artisan migrate:status` lebih dulu dan hitung N dari baris paling bawah. Hanya L-10 (bila ia yang terbaru): `--step=1`. Sesudah rollback soal yang sempat diarsipkan kembali aktif (kolom hilang) dan ikut diundi lagi.

## Cara latihan dilakukan

Skrip latihan dan seluruh keluaran mentah disimpan di luar repo. Langkah (sama untuk kedua DB):

1. Buat DB sementara; jalankan **semua migrasi kecuali migrasi L-10** (92 dari 93 berkas, lewat `migrate --path=<salinan> --realpath` sehingga repo tidak disentuh).
2. Isi data sintetis: 3 kursus, 9 modul (UK), 36 soal (satu kursus punya satu UK yang soalnya tanpa pemetaan), opsi, 3 percobaan selesai dengan snapshot dan jawaban.
3. Checksum seluruh tabel lain (`CHECKSUM TABLE`, 57 tabel di luar `post_test_questions` dan `migrations`) dan md5 gabungan **8 kolom lama** `post_test_questions` (seluruh baris, urut `id`) sebelum migrasi L-10.
4. `migrate --pretend`, `migrate`, bandingkan checksum, tulis sampel arsip.
5. `migrate:rollback --step=1`, bandingkan checksum.
6. `down()` dijalankan **langsung** dua kali berturut-turut (aman diulang), juga `up()` langsung dua kali, FK dibuang manual lalu `up()` melengkapinya.
7. `migrate` lagi (dengan pencatatan DDL yang benar-benar dijalankan), bandingkan checksum, lalu `migrate` terakhir.
8. Terpisah, pada DB bersih: `migrate:fresh`, `migrate:rollback --step=1`, `migrate` ulang (bagian "Siklus migrate:fresh").

## Hasil latihan: MySQL 8.0.46

### 0 dan 1. Keadaan awal (semua migrasi tanpa L-10) dan data sintetis

```
kolom post_test_questions: 8  kolom arsip: 0
{"kursus":3,"modul":9,"soal":36}
baris post_test_questions: 36  md5_kolom_lama (8 kolom lama): 4018b21f1a9f8d94ba4f5023a68e1751
tabel lain di-checksum: 57  baris migrations: 92
indeks post_test_questions: post_test_questions_course_module_id_foreign, primary, ptq_posttest_order_idx, ptq_test_module_idx
```

### 2. `php artisan migrate --pretend`

```
2026_12_28_100000_add_archive_columns_to_post_test_questions ...............
⇂ select exists (select 1 from information_schema.tables where table_schema = '<db>' and table_name = 'post_test_questions' and table_type in ('BASE TABLE', 'SYSTEM VERSIONED')) as `exists`
```

**Catatan jujur:** `--pretend` tidak menjalankan pemeriksaan `hasTable`/`hasColumn`, sehingga migrasi bersyarat ini tampak tidak melakukan apa-apa. Itu keterbatasan `--pretend` untuk migrasi yang idempoten (sama seperti L-7 dan L-7b), bukan cacat migrasi. DDL yang benar-benar dijalankan dicatat di langkah 7.

### 3. `php artisan migrate --force`

```
2026_12_28_100000_add_archive_columns_to_post_test_questions . 116ms DONE
md5_kolom_lama sesudah: 36  4018b21f1a9f8d94ba4f5023a68e1751   (sama persis dengan sebelum)
tabel lain (57): IDENTIK
baris migrations: 93 (sebelumnya 92)
indeks: post_test_questions_course_module_id_foreign, primary, ptq_archived_by_fk, ptq_posttest_order_idx, ptq_test_module_idx
kolom: 10
  archived_at  timestamp        nullable=YES default=NULL
  archived_by  bigint unsigned  nullable=YES default=NULL
FK: ptq_archived_by_fk -> users ON DELETE SET NULL
archived_at/archived_by NULL pada 36 dari 36 baris lama
```

### 4. Tulis sampel data L-10

```
id=1 archived_at=2027-01-13 03:00:00 archived_by=1
id=2 archived_at=2027-01-13 03:00:00 archived_by=1
id=7 archived_at=2027-01-13 03:00:00 archived_by=1
```

### 5. `php artisan migrate:rollback --step=1`

```
2026_12_28_100000_add_archive_columns_to_post_test_questions .. 82ms DONE
kolom: 8  kolom arsip: 0  FK arsip: 0
md5_kolom_lama: 36  4018b21f1a9f8d94ba4f5023a68e1751   (IDENTIK dengan sebelum L-10)
kolom lama dan urutannya sama: ya
indeks: post_test_questions_course_module_id_foreign, primary, ptq_posttest_order_idx, ptq_test_module_idx
tabel lain: IDENTIK   migrasi L-10 tercatat: 0   baris migrations: 92
```

Sampel data langkah 4 hilang (sifat `down()`); ke-36 baris lama utuh.

### 6. `down()` dan `up()` dijalankan langsung dua kali

```
down() ke-1: OK; kolom arsip=[] fk=0 baris=36
down() ke-2: OK; kolom arsip=[] fk=0 baris=36
up() langsung ke-1: OK; kolom arsip=[archived_at,archived_by] fk=1 baris=36
up() langsung ke-2: OK; kolom arsip=[archived_at,archived_by] fk=1 baris=36
FK dibuang manual: kolom arsip=[archived_at,archived_by] fk=0 baris=36
up() melengkapi FK yang hilang: kolom arsip=[archived_at,archived_by] fk=1 baris=36  -> ptq_archived_by_fk -> users ON DELETE SET NULL
down() terakhir: kolom arsip=[] fk=0 baris=36
md5_kolom_lama: 36  4018b21f1a9f8d94ba4f5023a68e1751   (IDENTIK)
```

### 7. `migrate` maju lagi (DDL yang benar-benar dijalankan)

```
2026_12_28_100000_add_archive_columns_to_post_test_questions .. 53ms DONE
DDL: alter table `post_test_questions` add `archived_at` timestamp null after `point`
DDL: alter table `post_test_questions` add `archived_by` bigint unsigned null after `archived_at`
DDL: alter table `post_test_questions` add constraint `ptq_archived_by_fk` foreign key (`archived_by`) references `users` (`id`) on delete set null
md5_kolom_lama: 36  4018b21f1a9f8d94ba4f5023a68e1751   (IDENTIK dengan sebelum L-10)
tabel lain: IDENTIK   kolom arsip terisi: 0
```

### 8. `migrate` terakhir

```
INFO  Nothing to migrate.
L-10 tercatat: 1  total migrasi: 93
```

## Hasil latihan: MariaDB 10.11.14

Langkah dan hasil sama. Hanya yang berbeda yang dicatat:

```
md5_kolom_lama (8 kolom lama, 36 baris): bec865df4d02871b6a02d579073999e7   (sama sebelum, sesudah migrate, sesudah rollback, dan sesudah down/up langsung)
tabel lain (57): IDENTIK pada setiap pembandingan
migrate: 280ms DONE; rollback --step=1: 166ms DONE; migrate lagi: 204ms DONE; migrate terakhir: Nothing to migrate
kolom: archived_at timestamp nullable=YES default='NULL' (MariaDB melaporkan teks 'NULL'; MySQL 8 melaporkan NULL)
       archived_by bigint(20) unsigned nullable=YES default='NULL'
FK: ptq_archived_by_fk -> users ON DELETE SET NULL
```

(Nilai md5 berbeda antar-DB karena data sintetis dibangkitkan terpisah di tiap DB; yang dibandingkan adalah sebelum dan sesudah pada DB yang sama.)

Catatan pengukuran: percobaan pertama MariaDB melaporkan "tabel lain: BERBEDA" setelah rollback karena skrip latihan sendiri mengubah satu nama pengguna di langkah 4 (kekeliruan skrip, bukan migrasi). Baris itu dihapus dan seluruh latihan **diulang dari awal** pada DB baru; yang dilaporkan di atas adalah hasil pengulangan itu, dan kedua DB memakai skrip yang sama.

## Siklus `migrate:fresh`, rollback satu langkah, migrate ulang

Dijalankan di MySQL 8.0.46 dan MariaDB 10.11.14 pada DB bersih:

```
php artisan migrate:fresh --force          -> seluruh 93 migrasi DONE (L-10: 257ms di MySQL 8, 216ms di MariaDB)
php artisan migrate:rollback --step=1      -> L-10 DONE (147ms, 173ms); kolom post_test_questions kembali ke 8 kolom lama:
                                              id,post_test_id,course_module_id,question_text,order,point,created_at,updated_at
php artisan migrate                        -> L-10 DONE (169ms, 259ms)
php artisan migrate:status                 -> 2026_12_28_100000_add_archive_columns_to_post_test_questions [2] Ran
php artisan migrate                        -> Nothing to migrate
```

Suite tes (`php artisan test`) memakai `migrate:fresh` yang sama di kedua DB; `ArsipSoalMigrasiTest` menjalankan `down()`, `up()`, dan `migrate:fresh` di dalam tes.

## Yang dibuktikan dan yang belum

| Hal | Status |
|---|---|
| Migrasi maju tidak mengubah satu byte pun 8 kolom lama `post_test_questions` dan 57 tabel lain | Terbukti (md5 dan `CHECKSUM TABLE`; MySQL 8.0.46 dan MariaDB 10.11.14) |
| Rollback satu langkah membuang hanya kolom dan FK baru; baris lama utuh | Terbukti (kedua DB) |
| `down()` dan `up()` aman diulang; `up()` melengkapi FK yang hilang | Terbukti (latihan ini dan `ArsipSoalMigrasiTest`, kedua DB) |
| `migrate:fresh`, `rollback --step=1`, dan migrate ulang di MySQL 8 | Terbukti (bagian di atas) |
| Kode L-10 terpasang SEBELUM `migrate`: pemutar, halaman kelas, kurikulum, dan halaman admin tetap jalan | Terbukti oleh tes (kolom dibuang sungguhan lalu skema dipulihkan) |
| Perlindungan "soal arsip tidak diundi" aktif tanpa `migrate` | **Tidak**: jalankan migrate sebelum mengumumkan fitur ke admin |
| Mundur KODE ke versi sebelum L-10 sementara kolom arsip sudah ada | **Berbahaya, tidak dilatih**: kode lama tidak menyaring `archived_at`, jadi semua soal arsip diundi lagi tanpa pemberitahuan. SOP dan `deploy-lms.sh` tidak pernah mundurkan basis data. Mundurkan juga migrasinya (`migrate:rollback --step=1`, soal arsip kembali aktif) atau tetap di kode L-10 (lihat dokumen L-10 bagian 5) |
| MySQL 8 sungguhan (hosting produksi) | **Belum dilatih**; yang dipakai replika CI MySQL 8.0.46 |
| Waktu `ALTER` pada tabel produksi yang sebenarnya | **Tidak diukur** (36 baris sintetis: puluhan sampai ratusan milidetik per langkah, termasuk FK); jalankan di luar jam ujian |
| Cadangan DB sebelum `migrate` di produksi | Tanggung jawab operator (SOP langkah 6); tidak dilatih di sini |
