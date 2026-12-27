# Pengaturan dashboard Midtrans

Dokumen operasional untuk **pemilik** dan ops (L-17, 26 Des 2026). Tidak memuat kredensial: jangan menempelkan Server Key, Client Key, atau isi `.env` ke chat, tiket, atau komit. Perintah dijalankan lewat cPanel → Terminal (tidak ada SSH) dengan PHP 8.2 akun: `/usr/local/bin/ea-php82`; ganti `<APP>` dengan folder aplikasi LMS di server.

Latar singkat: kolom **Payment notification URL** di dashboard Midtrans Production pernah **kosong**, sehingga webhook LMS tidak pernah dipanggil dan pembayaran baru lunas hanya setelah admin menekan **Sync Midtrans**. Akun Midtrans juga dipakai bersama website utama (`trilogikaedutama.id`), jadi setiap notifikasi sampai ke **kedua** sistem.

Yang sudah dipasang kode (L-17), supaya pengaturan di bawah berguna:

- LMS menjawab **200 "diabaikan"** untuk notifikasi yang bukan miliknya (pesanan website utama, **Test notification URL**), jadi Midtrans tidak mengulangnya terus.
- **Jaring pengaman per jam**: `transactions:reconcile --ringkas` (bagian 4 di bawah dan `docs/ops/CRON-CPANEL.md` bagian 14).
- **Indikator** di Admin → Pembayaran: "Notifikasi Midtrans terakhir diterima: ..." dan kotak kuning bila webhook tampak mati (bagian 5).

## 1. Payment notification URL

**Letak** (menurut catatan pemilik): dashboard Midtrans Production → **Settings → Payment → Notification URL**. Nama menu dan letak kolomnya **belum diverifikasi oleh developer** (tidak ada akses ke dashboard); bila antarmuka Midtrans berubah, cari kolom dengan nama "Payment Notification URL".

**Isi**, dua alamat dalam **satu baris**, dipisah koma, tanpa spasi:

```
https://trilogikaedutama.id/api/payments/midtrans/notification,https://lms.trilogikaedutama.id/api/midtrans/callback
```

| Hal | Penjelasan |
|---|---|
| Mengapa dua alamat | Akun dipakai bersama website utama dan LMS. LMS **tidak** memakai penimpaan (override) alamat notifikasi per transaksi, jadi satu-satunya sumber alamat adalah kolom ini. Kolom kosong = webhook LMS tidak pernah dipanggil. |
| Alamat LMS | `https://lms.trilogikaedutama.id/api/midtrans/callback` (rute `midtrans.callback`). `php artisan midtrans:check` mencetak alamat ini dari `APP_URL`; perintah itu **tidak bisa memeriksa isi dashboard**, jadi cocokkan dengan mata. |
| Akibat dua alamat | Tiap notifikasi sampai ke website utama **dan** LMS. LMS mengabaikan yang bukan miliknya (200 `{"message":"Ignored: not an LMS order"}`); sebaliknya, developer website utama disarankan menjawab 200 "diabaikan" untuk kode berawalan `TRX-` atau `BDL-` (milik LMS) supaya Midtrans tidak mengirim ulang ke sana. |
| Kode yang dianggap milik LMS | `order_id` berawalan `TRX-` atau `BDL-` dengan huruf besar dan angka (ULID, format lama `TRX-<10 digit>-<angka>`, dan rantai promo `-P<10 digit>`). Pola ada di satu tempat: `Transaction::LMS_CODE_PATTERN`. |
| Mode | Server Key production dan sandbox berbeda. Notification URL production hanya untuk akun production; jangan mengisi alamat produksi di pengaturan sandbox (dan sebaliknya). |
| Server Key | Notifikasi bertanda tangan dengan Server Key akun. LMS memeriksanya **sebelum** apa pun; bila `MIDTRANS_SERVER_KEY` di `.env` LMS tidak sama dengan akun yang mengirim, **semua** notifikasi dijawab 403. Diasumsikan website utama memakai akun (dan kunci) yang sama; **belum diverifikasi**. |

## 2. Test notification URL

Tombol di dashboard yang mengirim satu notifikasi contoh ke alamat di kolom Notification URL. Pesanan contohnya berkode `payment_notif_test_...`, **bukan** kode LMS.

| Hal | Penjelasan |
|---|---|
| Sebelum L-17 | Alamat LMS **selalu gagal**: kode `payment_notif_test_...` tidak dikenal sehingga dijawab 404. |
| Sesudah L-17 | Alamat LMS harus **hijau (HTTP 200)**. LMS menjawab 200 `{"message":"Ignored: not an LMS order"}` tanpa menyentuh transaksi dan tanpa menghubungi Midtrans. |
| Tidak mengubah indikator | Notifikasi contoh (dan notifikasi website utama) **tidak** memperbarui "Notifikasi Midtrans terakhir diterima" di Admin → Pembayaran: indikator hanya menghitung notifikasi untuk transaksi LMS. Hijau di sini membuktikan alamat terjangkau; indikator baru berubah pada pembayaran LMS yang sungguhan. |
| Bila 403 | Tanda tangan tidak cocok: periksa `MIDTRANS_SERVER_KEY` dan mode (`MIDTRANS_IS_PRODUCTION`) dengan `/usr/local/bin/ea-php82 <APP>/artisan midtrans:check` (tidak menampilkan nilai kunci). Perbaiki `.env` lewat SOP aman `.env` (`docs/SOP-RILIS-CPANEL.md` bagian 7: salin dulu, validasi sintaks, baru timpa), lalu `config:clear` bila konfigurasi di-cache. |
| Bila 404 | Berarti kode LMS (berawalan `TRX-` atau `BDL-`) yang tidak ada di LMS, atau LMS belum menjalankan kode L-17. Pastikan kode L-17 sudah terpasang dan `optimize:clear` sudah dijalankan. |
| Bila tidak terjangkau (timeout, 5xx, halaman pemeliharaan) | LMS mati, `php artisan down` belum diangkat (`php artisan up`), atau alamat salah ketik. Midtrans akan mengulang untuk notifikasi sungguhan; jangan membiarkan mode pemeliharaan menyala berjam-jam. |
| Hasil per alamat | Apakah dashboard menampilkan hasil untuk **tiap** alamat bila ada dua alamat dipisah koma, dan apakah satu alamat yang gagal mempengaruhi pengiriman ke alamat lain, **belum diverifikasi** (tidak ada akses dashboard). |

## 3. Membaca *View notification history*

Dashboard Midtrans menyimpan riwayat pengiriman notifikasi per transaksi (menurut catatan pemilik, tombol **View notification history**; letaknya dan kolomnya **belum diverifikasi**). Yang dicari: **alamat tujuan**, **kode HTTP jawaban**, dan isi jawabannya. Karena ada dua alamat, baca baris untuk alamat LMS (`lms.trilogikaedutama.id/api/midtrans/callback`), bukan baris website utama.

| Jawaban LMS | Artinya | Tindakan |
|---|---|---|
| **200** `{"message":"OK","result":"paid"}` | Diterima dan dilunasi (akses dibuka). `result` lain (`already_paid`, `pending`, `expired`, `cancelled`, `failed`, ...) = diterima dan dicatat sesuai status Midtrans. | Tidak ada. |
| **200** `{"message":"Ignored: not an LMS order"}` | Bukan pesanan LMS (website utama, atau notifikasi contoh). Wajar. | Tidak ada. |
| **403** `Invalid signature` | Tanda tangan tidak cocok dengan `MIDTRANS_SERVER_KEY` LMS: kunci atau mode salah, atau pengirim bukan Midtrans. Berlaku untuk **semua** kode. | `midtrans:check`; samakan dengan akun yang mengirim. Log LMS: `Midtrans webhook: signature mismatch` (memuat order_id dan IP). |
| **404** `Transaction not found` | Kodenya berbentuk kode LMS tetapi tidak ada di `transactions` maupun `transaction_codes`. | Cari kodenya di Admin → Pembayaran (pencarian juga mencari **kode lama**). Bila itu pesanan website utama yang kebetulan berawalan `TRX-` atau `BDL-` huruf besar, wajar tetapi akan terus diulang Midtrans: beri tahu developer website utama. |
| **503** `Status check failed` | LMS tidak mendapat status dari API Midtrans (Midtrans menjawab bukan 2xx). Midtrans diharapkan mengulang. | Bila berulang: `midtrans:check` (kunci, mode); lalu **Sync Midtrans** untuk transaksinya. |
| **500** `Internal error` | Galat di LMS (pesan tidak dikirim keluar). **Sambungan LMS ke API Midtrans yang gagal juga berakhir 500**, bukan 503. | Baca `<APP>/storage/logs/laravel-*.log`, baris `Midtrans webhook error` (memuat order_id dan pesan galat). Sync per transaksi bila mendesak. |
| Tidak ada jawaban, timeout, atau halaman HTML | LMS tidak terjangkau (mati, pemeliharaan, alamat salah). | Periksa situs, `php artisan up`, alamat di Notification URL. |

Jadwal pengulangan Midtrans untuk jawaban selain 200 (berapa kali, selang berapa lama) **belum diverifikasi**; jangan mengandalkannya. Karena itu ada jaring pengaman per jam (bagian 4).

**Membaca dari sisi LMS** (`<APP>/storage/logs/`, `LOG_STACK=daily` menghasilkan `laravel-YYYY-MM-DD.log`): notifikasi yang diabaikan dicatat satu baris per jam per `order_id` (level `info`): `Midtrans webhook: bukan pesanan LMS, diabaikan`, berisi `awalan`, `panjang`, dan `ref` (12 heks pertama SHA-256 dari `order_id`). `awalan` hanya terisi bila `order_id` berawalan yang dikenal bukan data pribadi (`payment_notif_test_` atau `ORD-`); selain itu `-`: **tidak ada satu karakter pun dari `order_id` website utama yang dicatat** (bisa memuat nama atau nomor). `order_id` penuh juga **sengaja tidak dicatat**. Untuk mencocokkan dengan dashboard: `printf %s 'ORDER_ID_DARI_DASHBOARD' | sha256sum | cut -c1-12`. Baris level `info` hanya tertulis bila `LOG_LEVEL` produksi `info` atau lebih rendah (nilainya **belum diverifikasi**).

**Satu kekecualian, level WARNING**: `order_id` yang **berawalan `trx-` atau `bdl-` (huruf besar atau kecil) tetapi bukan bentuk kode LMS** (huruf kecil, atau lebih dari 50 karakter) tetap dijawab 200 "diabaikan" supaya Midtrans berhenti mengulang, tetapi dicatat `Midtrans webhook: order_id mirip kode LMS tetapi bentuknya tidak dikenal, diabaikan` (`awalan` `TRX-`/`BDL-`, `panjang`, `ref`), satu baris per jam per `order_id`, dan tertulis walau `LOG_LEVEL=warning`. Midtrans mengirim `order_id` persis seperti dibuat (kode LMS selalu huruf besar), jadi baris ini **tidak wajar**: cocokkan `ref` ke dashboard; bila itu pembayaran LMS sungguhan, kirim ke developer (pola kode perlu dilebarkan) dan lunasi lewat **Sync Midtrans**.

## 4. Bila webhook mati

**Tanda-tandanya**: kotak kuning "LMS belum menerima notifikasi Midtrans..." di Admin → Pembayaran; pembeli sudah membayar tetapi transaksinya masih `pending`; baris log cron `~/lms-reconcile.log` dengan `lunas-cocok-diterapkan` lebih dari 0; email peringatan rekonsiliasi.

Urutan tindakan:

1. **Selamatkan pembeli dulu**: buka Admin → Pembayaran, cari transaksinya, tekan **Sync Midtrans** (ikon di baris transaksi). Ini menanyakan status ke Midtrans dan melunasi lewat jalur idempoten yang sama dengan webhook (tidak melunasi dua kali bila webhook menyusul). Pakai Sync, bukan mengubah status manual: Sync membawa jenis pembayaran dan nominal asli dari Midtrans.
2. **Banyak transaksi sekaligus**: jalankan rekonsiliasi. Pertama **tanpa menulis** (dry-run, bawaan): `/usr/local/bin/ea-php82 <APP>/artisan transactions:reconcile --days=60`. Baca tabelnya (hanya kode transaksi dan nominal, tanpa data pembeli). Bila baris `lunas-cocok` sudah benar, terapkan: `/usr/local/bin/ea-php82 <APP>/artisan transactions:reconcile --days=60 --execute --yes`. Baris `lunas-selisih` dan `lunas-ganda` **tidak** diterapkan otomatis: putuskan manual (jangan dipaksa).
3. **Cari penyebabnya** di dashboard: isi Notification URL (bagian 1), **Test notification URL** (bagian 2), dan *View notification history* untuk transaksi yang bermasalah (bagian 3).
4. **Cari penyebabnya** di LMS: `midtrans:check`; mode dan kunci di `.env`; LMS tidak sedang `down`; log `Midtrans webhook` di `storage/logs`.
5. **Jaring pengaman per jam** (`docs/ops/CRON-CPANEL.md` bagian 14) melunasi transaksi 3 hari terakhir yang terlewat; ia tidak menggantikan webhook dan tidak memeriksa yang lebih tua dari 3 hari.

## 5. Indikator di Admin → Pembayaran

Hanya admin dan superadmin (kewenangan `keuangan.lihat`, L-13); instruktur dan peserta tidak bisa membuka halaman ini.

- Baris kecil di bawah judul: `Notifikasi Midtrans terakhir diterima: 26 Des 2026 10:23 WIB (5 menit lalu)`. Yang dihitung hanya notifikasi yang **sah untuk transaksi LMS**: tanda tangan benar **dan** transaksinya ditemukan (juga lewat kode lama). Tidak dihitung: tanda tangan salah, notifikasi yang diabaikan (website utama, Test notification URL), dan kode LMS yang tidak ada. Satuan: menit (kurang dari 2 jam), jam (kurang dari 2 hari), selain itu hari.
- **Kotak kuning** muncul bila (a) **belum pernah** ada notifikasi, atau (b) penanda terakhir **lebih dari 7 hari** dan ada transaksi lunas berbayar (nominal di atas Rp 0, bukan lunas manual oleh admin) sesudahnya. Lunas gratis (promo 100%) dan lunas manual tidak menghasilkan notifikasi Midtrans sehingga tidak dihitung; **sepi pembeli bukan tanda webhook mati**.
- **Hari rilis**: sebelum pembayaran pertama sesudah L-17, kotak kuning "belum pernah" **normal**. Ia hilang setelah notifikasi LMS yang sah pertama (pembayaran pertama dengan webhook yang benar).
- **Tempat penyimpanan**: berkas `<APP>/storage/app/private/midtrans/webhook-terakhir.txt` (satu baris waktu UTC). Sengaja **bukan cache**: `optimize:clear` pada setiap rilis menghapus cache dan akan memunculkan kotak kuning palsu. Berkas ini tidak ikut terhapus oleh `optimize:clear`. Menghapus berkas itu hanya mengembalikan indikator ke "belum pernah" (aman). Pencatatan paling banyak sekali per menit, dan **kegagalan menulis tidak pernah menggagalkan webhook** (hanya satu baris `midtrans.penanda_webhook_gagal` per jam di log; bila ini muncul, periksa izin tulis `storage/app/private`).
- **Izin tulis salah meniru webhook mati**: bila `storage/app/private/midtrans` tidak bisa ditulis, notifikasi tetap dijawab 200 dan transaksi tetap lunas, tetapi penanda tidak pernah tersimpan sehingga kotak kuning "belum pernah" **menetap** dan teksnya menuntun ke dashboard Midtrans. Bedakan: kotak kuning yang tidak hilang sesudah pembayaran pertama **dan** ada baris `midtrans.penanda_webhook_gagal` di log berarti izin tulis (bukan dashboard); periksa izin `storage/app/private` (belum diverifikasi di cPanel).
- **Zona waktu**: penanda disimpan dalam UTC dan dikonversi ke zona aplikasi (`APP_TIMEZONE`) sebelum dibandingkan dengan `paid_at`/`updated_at` transaksi (kolom itu ditulis dalam jam dinding zona aplikasi), sehingga syarat "ada lunas sesudah penanda" benar pada `UTC` maupun `Asia/Jakarta`. Nilai `APP_TIMEZONE` produksi belum diketahui; tampilan waktu di halaman selalu WIB.

## 6. Daftar periksa rilis L-17

Urutan mengikuti instruksi L-17 bagian 5, ditambah pemeriksaan SELECT di bagian 7 (lakukan **sebelum** memasang kode).

- [ ] **Pra-rilis**: jalankan dua kueri SELECT di bagian 7 (phpMyAdmin, tab SQL). Baris `9 TIDAK COCOK` harus 0 dan kueri B harus kosong. Bila tidak: **jangan merilis**, kirim hasilnya (kode transaksi bukan data pribadi) ke developer.
- [ ] **Pra-rilis**: di dashboard Midtrans (Transactions), lihat contoh ID pesanan website utama. Bila ada yang berawalan `TRX-` atau `BDL-` dengan huruf besar, beri tahu developer sebelum merilis (LMS akan menjawab 404 untuk yang tidak ada di LMS, seperti sekarang).
- [ ] Pasang kode (SOP rilis, `docs/SOP-RILIS-CPANEL.md`), `optimize:clear` seperti biasa. **Tanpa migrasi.**
- [ ] Dashboard Midtrans Production → Settings → Payment → **Notification URL** berisi **kedua alamat** (bagian 1). Klik **Test notification URL**: alamat LMS harus berhasil (200).
- [ ] Jalankan rekonsiliasi **sekali tanpa `--execute`** (`/usr/local/bin/ea-php82 <APP>/artisan transactions:reconcile --days=3 --limit=100 --ringkas`): keluarannya satu baris berakhiran `mode=dry-run`, bukan galat. Lalu pasang baris cron (`docs/ops/CRON-CPANEL.md` bagian 14, **belum dipasang oleh kode**) dan baris rotasi log.
- [ ] Isi `RECONCILE_NOTIFY_EMAIL` di `.env` bila ingin email peringatan (atau pastikan `FMS_REVIEW_NOTIFY_EMAIL` terisi; kosong keduanya = tanpa email, peringatan log tetap tertulis).
- [ ] **Setelah pembayaran pertama**: Admin → Pembayaran menampilkan "Notifikasi Midtrans terakhir diterima: ... menit lalu", kotak kuning hilang, dan transaksinya lunas **tanpa** tombol Sync. Bila kotak kuning **tidak** hilang dan log memuat `midtrans.penanda_webhook_gagal`, periksa izin tulis `storage/app/private` (bukan dashboard Midtrans).
- [ ] **`CACHE_STORE` produksi** `database` atau `file` (bukan `array`/`null`): penahan peringatan rekonsiliasi satu-per-hari memakainya (`docs/ops/CRON-CPANEL.md` bagian 14).

## 7. Pemeriksaan SEBELUM rilis (hanya SELECT)

Dua kueri di bawah **hanya membaca** (tidak mengubah data). Jalankan di phpMyAdmin → pilih database LMS → tab **SQL**. Tujuannya satu: memastikan **semua kode transaksi yang ada** dikenali sebagai milik LMS oleh pola webhook baru. Kode yang tidak cocok akan diabaikan (200) oleh webhook, jadi pembayarannya tidak akan dilunasi otomatis. Kueri diuji identik di MariaDB 10.11 dan MySQL 8.0; `COLLATE utf8mb4_bin` membuat huruf kecil terdeteksi (kolomnya tidak membedakan huruf besar dan kecil).

**Kueri A: hitung per bentuk kode**

```sql
SELECT sumber, bentuk, COUNT(*) AS jumlah
FROM (
  SELECT 'transactions' AS sumber,
    CASE
      WHEN code COLLATE utf8mb4_bin REGEXP '^(TRX|BDL)-[0-9A-Z]{26}$' THEN '1 ULID'
      WHEN code COLLATE utf8mb4_bin REGEXP '^(TRX|BDL)-[0-9]{10}-[0-9]{1,4}$' THEN '2 format lama'
      WHEN code COLLATE utf8mb4_bin REGEXP '^(TRX|BDL)-[0-9]{10}-[0-9]{1,4}(-P[0-9]{10}){1,2}$' THEN '3 format lama + rantai promo'
      WHEN code COLLATE utf8mb4_bin REGEXP '^(TRX|BDL)-[A-Z0-9][A-Z0-9-]{0,45}$' THEN '4 cocok pola LMS tetapi bentuk tak dikenal (periksa)'
      ELSE '9 TIDAK COCOK pola LMS (webhook akan mengabaikannya)'
    END AS bentuk
  FROM transactions
  UNION ALL
  SELECT 'transaction_codes',
    CASE
      WHEN code COLLATE utf8mb4_bin REGEXP '^(TRX|BDL)-[0-9A-Z]{26}$' THEN '1 ULID'
      WHEN code COLLATE utf8mb4_bin REGEXP '^(TRX|BDL)-[0-9]{10}-[0-9]{1,4}$' THEN '2 format lama'
      WHEN code COLLATE utf8mb4_bin REGEXP '^(TRX|BDL)-[0-9]{10}-[0-9]{1,4}(-P[0-9]{10}){1,2}$' THEN '3 format lama + rantai promo'
      WHEN code COLLATE utf8mb4_bin REGEXP '^(TRX|BDL)-[A-Z0-9][A-Z0-9-]{0,45}$' THEN '4 cocok pola LMS tetapi bentuk tak dikenal (periksa)'
      ELSE '9 TIDAK COCOK pola LMS (webhook akan mengabaikannya)'
    END
  FROM transaction_codes
) x
GROUP BY sumber, bentuk
ORDER BY sumber, bentuk;
```

**Kueri B: daftar kode yang tidak cocok (paling banyak 20)**

```sql
SELECT 'transactions' AS sumber, id, code, status, created_at
FROM transactions
WHERE NOT (code COLLATE utf8mb4_bin REGEXP '^(TRX|BDL)-[A-Z0-9][A-Z0-9-]{0,45}$')
UNION ALL
SELECT 'transaction_codes', id, code, NULL, created_at
FROM transaction_codes
WHERE NOT (code COLLATE utf8mb4_bin REGEXP '^(TRX|BDL)-[A-Z0-9][A-Z0-9-]{0,45}$')
ORDER BY 1, 2
LIMIT 20;
```

**Cara membaca**: yang diharapkan hanya baris bentuk `1`, `2`, dan `3` (boleh juga `4`). **Baris `9` harus tidak ada dan kueri B harus kosong.** Bila ada: **jangan merilis**; kirim hasilnya ke developer untuk melebarkan pola. Bentuk `3` ada hanya bila promo pernah dipasang pada kode format lama (Feb sampai Des 2026); ada atau tidaknya di data produksi **belum diketahui**, kueri ini yang menjawabnya.

## 8. Yang belum diverifikasi

Developer tidak punya akses ke dashboard Midtrans, cPanel, maupun produksi. Yang **belum diverifikasi**: nama dan letak menu di dashboard Midtrans (Notification URL, Test notification URL, View notification history); perilaku daftar dua alamat dipisah koma (apakah satu alamat gagal mempengaruhi yang lain, hasil Test notification URL per alamat); jadwal dan jumlah pengulangan notifikasi oleh Midtrans; apakah website utama memakai Server Key yang sama; format `order_id` website utama; `flock` dan jalur `ea-php82` di cPanel; izin tulis `storage/app/private`; nilai `CACHE_STORE`, `SESSION_DRIVER`, `MAIL_MAILER`, dan `LOG_LEVEL` produksi; pengiriman email SMTP sungguhan; PHP 8.2 produksi (sandbox 8.3).
