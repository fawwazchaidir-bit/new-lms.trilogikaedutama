# Audit PR #46, #47 (E20 flyer), #48 (L-1..L-6 integrasi FMS)

Tanggal: 21 Des 2026 · Basis: `main` @ `4817885` (sudah live di produksi)

| PR | Head | CI lokal | Putusan |
|---|---|---|---|
| #46 tautan "Pengaturan lengkap" di daftar kursus | `fdf540a` | 2.225 lulus | **Layak merge** |
| #47 E20 flyer | `3592791` | 2.345 lulus | **Layak merge setelah E20-1** (perbaikan dokumen) |
| #48 L-1..L-6 integrasi FMS | `098f92d` | 2.616 lulus | **Layak merge**. FMS-1 wajib sebelum `FMS_SYNC_ENABLED=true`, FMS-2 wajib sebelum 1 Jan |
| Gabungan main + #46 + #47 + #48 | — | **2.746 lulus, 0 gagal**, tanpa konflik | `public/build` gabungan sinkron dengan build ulang |

Catatan CI: run pertama #47 mencatat 15 gagal karena reviewer menjalankan test flyer bersamaan di folder yang sama (`Storage` berbagi folder). Saat dijalankan ulang sendirian, 2.345 lulus. Tidak ada test lama yang diubah di ketiga PR (`--diff-filter=M` kosong di `tests/`).

## #46

Dua tautan ke `admin.courses.edit` (daftar kursus dan popup Edit), memakai inline style sehingga tanpa CSS baru. Instruktur hanya melihat tautan kursusnya sendiri, dan halaman milik orang lain tetap 403 (ada test).

## #47 — E20 flyer

Sesuai `docs/INSTRUKSI-DEV-E20-FLYER-HALAMAN-PROGRAM.md`:
- **Sumber flyer:** unggahan admin, lalu `thumbnail`, lalu tidak ada elemen.
- **Jalur thumbnail aman:** tolak `://`, `..`, dan jalur absolut, serta tidak pernah mengambil URL jarak jauh (tanpa SSRF).
- **Salinan WebP:** GD 800 px dengan orientasi EXIF, dan hanya dipakai bila lebih kecil dari asli.
- **Pemakaian memori dibatasi:** gambar terlalu besar dilewati, tidak di-decode.
- **Keamanan berkas:** penghapusan hanya di bawah `program/{id}/flyer/`; thumbnail bersama tidak pernah dihapus.
- **Markup:** satu `<img>` dengan `width`/`height`, tanpa lazy; desktop di atas kartu beli, ponsel sesudah tombol beli; klik membuka berkas asli.
- **Admin:** alt dipindai `NoForbiddenClaims`.
- **Lain-lain:** tanpa migrasi (memakai `page_content`).

**E20-1 MAYOR (wajib sebelum merge, dokumen saja) — dokumen menyuruh menyalakan `schedule:run`.**
- PR menambah `Schedule::command('program:flyers')->dailyAt('03:30')`, dan dokumen `docs/paket-e/E20-FLYER-HALAMAN-PROGRAM.md` meminta pemilik memastikan cron `schedule:run` aktif.
- Produksi sengaja **tidak** memasang `schedule:run` (`docs/ops/CRON-CPANEL.md` §1). Menyalakannya akan ikut menjalankan `notifications:send-reminders` untuk pertama kali. Itu keputusan terpisah, bukan bagian E20.
- **Perbaikan:**
  - hapus langkah itu;
  - tulis bahwa `php artisan program:flyers` dijalankan **manual** setelah deploy dan setiap kali thumbnail kursus diganti;
  - atau (lebih baik) buat ulang salinan otomatis saat thumbnail disimpan di CourseManager.
- Tanpa perbaikan ini, thumbnail yang diganti membuat halaman memakai berkas asli 1,1 MB sampai perintah dijalankan. Halaman tidak rusak, hanya lebih lambat.

MINOR (boleh menyusul):
- formulir admin yang basi bisa menimpa teks alt flyer yang baru;
- `program:flyers` bisa menimpa simpanan admin di jendela waktu yang sangat sempit;
- batas tinggi flyer desktop berupa perkiraan piksel.
- **Kecepatan ponsel perlu diukur di produksi:** di ponsel lebar 412 px, flyer ikut terlihat di layar pertama dan menjadi LCP (sandbox: 0,8 → 2,0 detik). Ukur Lighthouse mobile setelah deploy; target E6 LCP < 2,5 detik.

## #48 — L-1..L-6 integrasi FMS

Diperiksa terhadap kontrak `docs/KONTRAK-INTEGRASI-LMS-FMS-v1.md` dan catatan A1-b. Yang terbukti benar:
- **Kode uang D3 tidak disunting.** `applyGatewayStatus`, `applyOldCodePayment`, `flagDuplicatePayment`, `transaction_codes`, `markNeedsReview`, dan `Transaction::booted()` utuh. Observer didaftarkan di service provider.
- **Tagihan Midtrans tidak berubah.** `gross_amount` Snap tetap `(int) amount`. Pembagian `item_details` bundle dipindah ke `BundleSplitter` dengan hasil sama, dikunci test karakterisasi.
- **Baris outbox:** dibuat di transaksi DB yang sama saat transisi ke lunas; unik per transaksi/target; webhook berulang tidak membuat baris kedua.
- **Kunci dan isi:** `Idempotency-Key` `lms-tx:<id>`; `order_id` dan `gross_amount` dari `raw_response`.
- **Periode akses:** memakai `Enrollment::extendedExpiry`, dan test membandingkannya dengan `expires_at` yang benar-benar disimpan (4 kasus).
- **`perlu_ditinjau` dengan alasan lengkap:** `NEEDS_REVIEW`, `DUPLICATE_PAYMENT`, `MANUAL_PAYMENT`, `OVER_LIMIT`, `PRODUCT_CODE_MISSING`. **A1-b** jalan lewat jalur nyata `flagDuplicatePayment`, dengan entri tinjauan terpisah yang tidak dikirim (ada test).
- **Pengirim:** tanda tangan HMAC sama persis dengan verifikator FMS (vektor emas FMS diuji). Isi dibekukan dan diperiksa sha256-nya sebelum kirim. Retry 1 mnt → 5 mnt → 30 mnt → 2 jam → 6 jam → harian. 422 menjadi `perlu_ditinjau`, dan 200/201 tanpa nomor kwitansi tidak dianggap terkirim.
- **Konkurensi:** baris diklaim dengan `FOR UPDATE` + `locked_until`.
- **Cara kirim:** lewat cron terpisah `fms:send-outbox`, tidak lewat antrean 1 job/menit dan tidak lewat `schedule:run`. Checkout tidak pernah memanggil jaringan.
- **Keamanan dan data pribadi:** log hanya berisi id, target, kode HTTP, dan reason yang disaring (tanpa data pembeli atau rahasia). Halaman admin hanya untuk admin dan hanya baca.
- **L-3..L-5:** kode produk `EL-…` hanya bisa diubah admin; teks "12 bulan" hanya tampil bila `access_duration_days = 365`; pesanan di atas Rp 5 juta ditandai, tidak ditolak.

**FMS-1 MAYOR (wajib sebelum `FMS_SYNC_ENABLED=true`) — kredensial salah menghanguskan satu penjualan per menit.**
- 401 (selain `TIMESTAMP_SKEW`/`NONCE_REPLAYED`) dan 403 menjadikan baris `gagal` dan hanya menghentikan sisa baris **pada eksekusi itu**. Eksekusi berikutnya mengambil baris lain.
- Contoh: rahasia FMS diganti, atau IP cPanel belum di-whitelist FMS. Setelah N menit, N penjualan menjadi `gagal`, dan tidak ada cara memulihkannya selain tinker. Developer sendiri mencatat hal ini di `docs/paket-fms/L1-L6-OUTBOX-FMS.md` §9.
- **Perbaikan:**
  - (a) pada 401/403, baris tetap `menunggu` dengan jeda panjang (6 jam/harian) dan target ditahan sampai konfigurasi berubah, **atau**
  - (b) sediakan perintah `fms:requeue --status=gagal --target=… [--dry-run]` yang terdokumentasi.
  - Yang disarankan: (a) + (b).

**FMS-2 MAYOR (keputusan jadwal) — penjualan yang terjadi sebelum #48 terpasang tidak tercatat, dan belum ada backfill.**
- Outbox mencatat penjualan lunas sejak `FMS_SYNC_START_AT` (bawaan 1 Jan 2027 00.00 WIB) **walaupun flag kirim mati**. Tapi itu hanya terjadi bila kode #48 sudah terpasang saat penjualan terjadi.
- Kontrak §1 butir 6 mewajibkan transaksi yang terlewat di-backfill, sementara PR ini belum menyediakan alat backfill (§9 dokumennya).
- **Pilihan:**
  - (a) **merge dan deploy #48 sebelum 31 Des** (flag mati, cron `fms:send-outbox` belum dipasang), sehingga semua penjualan Januari tercatat otomatis, **atau**
  - (b) developer menambah `fms:backfill --from=… --to=… [--dry-run]` yang membuat baris untuk transaksi lunas yang belum punya baris, memakai builder yang sama, sebelum go-live akhir Januari.
- **Saran auditor:** (a), dan (b) tetap dibuat sebagai jaring pengaman untuk jeda deploy berikutnya.

**FMS-3 (risiko desain yang diterima, untuk ops).**
- Galat database di observer sengaja membatalkan seluruh pelunasan, supaya baris outbox dan status lunas commit atau batal bersama (kontrak L-1). Galat sementara seperti deadlock aman, karena Midtrans mengulang webhook.
- Yang berbahaya adalah galat yang **selalu** terjadi, misalnya tabel `fms_outbox` rusak setelah migrasi setengah jalan. Akibatnya semua pelunasan gagal: pembeli membayar tetapi tidak mendapat akses sampai diperbaiki.
- **Mitigasi:**
  - jalankan migrasi sebelum kode (sama seperti rilis sebelumnya);
  - pantau log `Midtrans webhook error` yang memuat `fms_outbox: operasi database gagal`;
  - setelah perbaikan, jalankan `transactions:reconcile`.

MINOR #48 (boleh menyusul):
- **Rincian per item bundle bisa berbeda dari `item_details`:** pada harga berpecahan dengan ≥ 3 kursus, rincian per item payload FMS berbeda dari `item_details` Midtrans. Jumlahnya tetap sama. Komentar kode menyebut "identik", jadi perbaiki komentar atau samakan dasar pembagiannya.
- **Urutan item bundle diambil saat lunas**, bukan saat checkout. Jumlah tetap benar.
- **Entri tinjauan ganda yang tidak perlu:** baris `perlu_ditinjau` dengan `attempts > 0` dianggap sudah terkirim, sehingga bisa membuat entri tinjauan tambahan.
- **Eksekusi cron bisa tumpang tindih:** aman untuk data, tetapi memakan slot proses cPanel. Pasang `flock -n` di baris cron.
- **Jam server yang terus melenceng (`TIMESTAMP_SKEW`)** membuat baris tetap `menunggu` tanpa peringatan "terlambat". Tambahkan peringatan khusus.

## Urutan yang disarankan

1. Merge **#46** dan **#48** sekarang.
2. **#47** setelah E20-1 diperbaiki.
3. **Rilis kecil sebelum 31 Des** berisi #46 + #48 (+ #47 bila sudah siap):
   - migrasi lebih dulu (`courses.fms_product_code`, `fms_outbox`);
   - flag FMS tetap mati, cron `fms:send-outbox` **belum** dipasang;
   - admin mengisi kode produk `EL-…` di kursus yang dijual (setelah finance membuat master produk F-4);
   - kursus tanpa kode tetap bisa dibeli, transaksinya masuk `perlu_ditinjau`.
4. FMS-1 (+ backfill FMS-2b) di PR lanjutan, sebelum mode bayangan (6–20 Jan).

## Merge (21 Des 2026)

- #46 (`45e0a9c`) dan #48 (`b7f65b4`) di-merge. Tree `main` sama dengan gabungan keduanya, dan CI lokal penuh di `main` lulus 2.621 test.
- #47 menunggu E20-1.
- FMS-1 dan FMS-2b dikerjakan di PR lanjutan.
