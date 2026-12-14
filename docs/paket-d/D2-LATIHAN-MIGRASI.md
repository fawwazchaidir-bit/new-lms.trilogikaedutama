# D2 — Latihan migrasi: cache PDF sertifikat

Migrasi: `database/migrations/2026_12_13_100000_add_pdf_cache_to_certificates_table.php`.

## Isi migrasi (aditif)

| Kolom | Tipe | Null | Fungsi |
|---|---|---|---|
| `certificates.pdf_path` | `varchar(255)` | ya | Path **relatif** di disk privat `local` (`storage/app/private`), mis. `certificate-pdf/<hash>-<sidik>.pdf` |
| `certificates.pdf_generated_at` | `timestamp` | ya | Kapan PDF terakhir dibuat; cache basi bila `updated_at` > nilai ini |

- Hanya `ALTER TABLE ... ADD` dua kolom nullable di akhir tabel. Tidak ada kolom lama yang diubah atau dihapus, tidak ada `DROP`/`TRUNCATE`, tidak ada backfill (baris lama tetap `NULL` sampai unduhan pertama).
- `down()` hanya membuang dua kolom itu. Berkas PDF yang sudah ada di `storage/app/private/certificate-pdf/` tidak disentuh (aman dihapus kapan saja; dibuat ulang otomatis).
- Dua kolom tidak masuk `$fillable` model `Certificate`; penunjuk cache ditulis lewat query builder supaya `updated_at` sertifikat tidak ikut berubah.

## Aman terhadap urutan rilis

SOP rilis memasang kode lebih dulu, menguji, baru menjalankan migrasi. Kode D2 sengaja tahan terhadap jendela itu: bila kolom `pdf_*` belum ada, `UPDATE` penunjuk cache gagal dengan `QueryException`, ditangkap, dicatat sebagai `certificate.pdf.cache_pointer_failed` (`warning`, tanpa data pribadi), dan PDF yang baru dibuat tetap disajikan (HTTP 200). Selama migrasi belum jalan, tiap unduhan membuat PDF ulang seperti sebelum D2 (tidak lebih buruk). Halaman verifikasi tidak menyentuh kolom baru sama sekali.

Diuji di server dev (kolom dibuang lewat `migrate:rollback`, lalu `migrate` lagi):

| Keadaan | Hasil |
|---|---|
| Tanpa migrasi, unduhan 1 dan 2 | 200, 266.302 B, 0,70 dtk dan 0,68 dtk (dibuat ulang tiap kali), 2 baris log `cache_pointer_failed` |
| Tanpa migrasi, `/certificate/validate/{nomor}` | 200 |
| Sesudah `migrate`, unduhan 1 dan 2 | 200; 0,67 dtk (dibuat) lalu 0,012 dtk (dari cache) |

## Cara menjalankan di produksi (oleh pemilik)

1. Backup database seperti biasa (rilis ini aditif, tetapi kebiasaan yang sama tetap dipakai).
2. `php artisan migrate --pretend` dan cocokkan dengan keluaran di bawah: dua `alter table ... add` (ditambah dua baris `select column_name ...` dari pengaman `hasColumn`, tidak mengubah apa pun), tidak ada `drop`.
3. `php artisan migrate --force`.
4. Rollback bila perlu: `php artisan migrate:rollback --step=1` (membuang dua kolom; data sertifikat lain tidak berubah).

## Hasil latihan

Lingkungan: **MariaDB 10.11.14 di sandbox** (produksi memakai MySQL/InnoDB; sintaks `ALTER ... ADD ... NULL` yang dihasilkan sama). Database salinan `lms_mig_d2` dibangun dari **semua migrasi kecuali milik D2** (meniru produksi sebelum PR-4), diisi data fiktif: 12 sertifikat (satu `revoked`), 13 pengguna, 1 kursus. Nomor batch `[2]` di keluaran karena migrasi awal dijalankan sebagai batch 1; di produksi akan menjadi batch berikutnya.

Urutan tahap di bawah dijalankan oleh satu skrip (seed data fiktif lewat factory, perintah `artisan`, `mysql` untuk checksum); keluaran yang relevan dirangkum di sini:

| Tahap | Perintah | Hasil |
|---|---|---|
| 0 | keadaan awal | kolom `certificates`: id, user_id, course_id, certificate_code, uuid, qr_code_path, status, final_score, grade, issued_at, created_at, updated_at; 12 baris; checksum 12 kolom lama `8d7fe903e4cb474adb55f9c5056d76ed` |
| 1 | `migrate --pretend` | dua pernyataan, kolom tidak berubah (jumlah kolom `pdf_*` = 0) |
| 2 | `migrate --force` | DONE (6,34 ms); `pdf_path varchar(255) NULL`, `pdf_generated_at timestamp NULL`; checksum sama; 0 baris terisi |
| 3 | bangun 2 PDF lewat layanan cache | 2 baris terisi `pdf_path` + `pdf_generated_at`; checksum 12 kolom lama **tetap sama** (`updated_at` tidak tersentuh) |
| 4 | `migrate:rollback --step=1 --pretend`, lalu rollback | pretend mencetak `alter table certificates drop pdf_generated_at, drop pdf_path` dan tidak mengubah apa pun (2 kolom masih ada); rollback DONE (4,21 ms); kolom `pdf_*` = 0; checksum sama |
| 5 | `migrate` lagi | DONE (6,70 ms); kolom kembali `NULL` semua; checksum sama |
| 6 | unduh lagi setelah migrate ulang | PDF dibangun ulang otomatis; berkas di disk memakai nama yang sama (2 berkas sebelum, 2 sesudah): tidak menumpuk |
| 7 | `migrate:status` | `2026_12_13_100000_add_pdf_cache_to_certificates_table [2] Ran` |

Keluaran `--pretend` (tahap 1). Pada keluaran sebenarnya, sebelum dua `alter` ini juga tercetak dua baris `select column_name ...` (pengecekan `Schema::hasColumn` di `up()`; hanya membaca skema). Ringkasan dua `alter`-nya:

```
2026_12_13_100000_add_pdf_cache_to_certificates_table
⇂ alter table `certificates` add `pdf_path` varchar(255) null
⇂ alter table `certificates` add `pdf_generated_at` timestamp null
```

Keluaran `--pretend` rollback (tahap 4):

```
⇂ alter table `certificates` drop `pdf_generated_at`, drop `pdf_path`
```

Data tetap utuh: checksum (`MD5` dari gabungan 12 kolom lama seluruh baris, urut `id`), jumlah baris `certificates`, `users`, dan `courses` identik pada tahap 0, 1, 2, 3, 4 (`cmp` pada lima berkas hasil: semua sama).

`down()` sengaja tanpa pengecekan `Schema::hasColumn`: pada `--pretend` pengecekan itu selalu salah (kueri tidak dijalankan), sehingga SQL `drop` tidak akan tercetak dan pretend rollback tidak berguna. Konsekuensinya rollback pada tabel yang sudah tidak memiliki kolom itu akan galat; itu keadaan yang memang tidak seharusnya terjadi.

## Catatan operasional cache PDF

- Lokasi: `storage/app/private/certificate-pdf/` (tidak terjangkau web; di luar `public/`). Izin direktori dibuat oleh Laravel (`0700`), pemiliknya pengguna cPanel yang menjalankan PHP.
- Satu berkas per sertifikat: saat isi berubah (nama pengguna, judul kursus, tanggal, predikat, URL QR, templat, locale aplikasi), PDF baru ditulis lalu berkas lama dihapus. Ukuran ±266 kB per PDF (terukur di sandbox; gambar latar dan logo ikut tertanam). Perkiraan terburuk bila **semua** sertifikat pernah diunduh: ±130 MB per 500 sertifikat. Cache dibuat malas (hanya yang pernah diunduh).
- Mengganti `APP_LOCALE` (mis. `en` menjadi `id` pada D5) membuat semua cache basi: nama bulan pada tanggal terbit mengikuti locale (October/Oktober), jadi PDF dibuat ulang pada unduhan berikutnya, tidak ada sertifikat yang tertinggal dengan bahasa lama.
- Cache hanya optimasi: bila folder itu tidak bisa ditulis (kuota cPanel penuh, izin salah, disk penuh), PDF yang baru dirender tetap disajikan (tanpa disimpan) dan `storage/logs/laravel.log` memuat peringatan `certificate.pdf.store_failed`. Unduhan tidak gagal 500 karenanya; periksa kuota/izin `storage/app/private/certificate-pdf/`.
- Menghapus isi folder itu aman: PDF dibuat ulang pada unduhan berikutnya (kolom `pdf_path` yang menunjuk berkas hilang dianggap kosong).
- Berkas sertifikat yang barisnya terhapus tidak otomatis dibersihkan (penghapusan lewat FK `ON DELETE CASCADE` tidak memicu event model); hapus manual bila perlu.
- Mengganti `public/img/bg-sertif.png`, `trilogika.png`, `lalpk-akre.png`, `qr-3logika.png`, `ttd.png`, atau `resources/views/livewire/certificate/show.blade.php` otomatis membuat semua cache basi (hash berkas ikut sidik jari). Perubahan pustaka Html2Pdf: naikkan `CertificatePdfCache::TEMPLATE_VERSION`.
- QR di PDF memakai **`APP_URL`** (bukan host permintaan, supaya host/skema satu permintaan tidak menentukan QR yang tersimpan). `APP_URL` produksi harus `https://lms.trilogikaedutama.id`. Pengaman: bila `APP_URL` masih bawaan (`http://localhost`) atau kosong, dipakai root permintaan (perilaku sebelum D2) agar `localhost` tidak tercetak di sertifikat. Bila `APP_URL` diperbaiki kemudian, PDF dibuat ulang otomatis pada unduhan berikutnya (URL QR ikut sidik jari).
