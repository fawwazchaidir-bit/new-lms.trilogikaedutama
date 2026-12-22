# Audit PR #50 (L-7 outbox FMS), #51 (kontrak final), #52 (konfirmasi untuk web utama)

Tanggal: 22 Des 2026 · Basis: `main` @ `d9f0810`

| PR | Head | CI lokal | Putusan |
|---|---|---|---|
| #50 L-7 sisa kontrak outbox FMS | `0128fb4` | **3.514 lulus**, `public/build` sinkron | **Layak merge** (flag kirim tetap mati). L7-1 wajib sebelum `FMS_SYNC_ENABLED=true`, L7-2 butuh keputusan pemilik sebelum cron prune dipasang |
| #51 kontrak LMS-FMS v1 FINAL (dokumen) | `67f8564` | — | **Perbaiki K51-1 dan K51-2 dulu**, lalu merge setelah pemilik mengonfirmasi bagian 4 |
| #52 konfirmasi LMS untuk web utama (dokumen) | `b4320bd` | — | **Layak merge** |

Tidak ada test dari `main` yang diubah atau dihapus di #50. Kode uang D3 (`CheckoutService`, `Transaction`, `TransactionCode`) tidak tersentuh, dan diff ketiganya kosong.

## 1. #50 — L-7

Yang terbukti benar:
- **Backfill (FMS-2b SELESAI):**
  - bawaannya hanya laporan, menulis hanya dengan `--apply`;
  - memakai builder dan aturan cakupan yang sama dengan observer, tanpa jaringan, hanya mengantrekan;
  - idempoten lewat kunci unik, sehingga tidak bisa dobel dengan observer;
  - baris dengan periode cadangan (`paid_at` s.d. +365 hari) selalu `perlu_ditinjau` dan baru bisa dilepas dengan centang persetujuan finance yang direkam.
- **Kirim ulang `:r<n>`:**
  - hanya dari `perlu_ditinjau` akibat 422;
  - `percobaan_manual` naik di dalam kunci baris, dan kuncinya dari satu sumber;
  - kwitansi ganda dijaga dua lapis: 422 berarti FMS tidak membuat kwitansi, dan keunikan `lms_transaction_id` di FMS.
- **Tindakan admin** (lepas, tutup, coba lagi):
  - satu tabel transisi, baris dikunci dan dibaca ulang;
  - hanya admin, dicek di setiap permintaan dan di setiap tindakan;
  - catatan 5–500 karakter wajib, dan jejak tindakan disimpan di `fms_tindakan_admin` (data pribadi di catatan disamarkan);
  - `wire:confirm` dan anti klik ganda;
  - tidak ada tindakan untuk `menunggu`, `terkirim`, dan `ditutup`.
- **Prune K-U2:**
  - hanya baris `terkirim`/`ditutup` yang lebih tua dari N hari, dikunci, dan idempoten;
  - baris yang sudah di-prune tidak bisa dikirim lagi.
- **Email ringkasan:** hanya angka dan kode alasan, dikirim dari cron `fms:notify-review` (bukan antrean, bukan `schedule:run`), dan mati bila `FMS_REVIEW_NOTIFY_EMAIL` kosong.
- **Lain-lain:**
  - tidak ada entri baru di `routes/console.php`;
  - baris cron ada di `docs/ops/CRON-CPANEL.md`;
  - migrasi aditif (`percobaan_manual` default 0, kolom lain nullable, tabel baru);
  - keluaran perintah dan log tanpa data pembeli, dan tidak ada `{!! !!}`;
  - reason dari FMS disaring jadi token.

**L7-1 MAYOR (wajib sebelum `FMS_SYNC_ENABLED=true`) — FMS-1 belum diperbaiki.**
- 401 `AUTH_FAILED`/403 masih menjadikan baris `gagal` dan hanya menahan target pada eksekusi itu (`FmsOutboxSender.php:26-28`).
- Pemulihannya kini ada, yaitu tombol "Coba lagi", tetapi hanya per baris dengan catatan wajib. Contoh: kredensial rusak 8 jam semalam berarti sekitar 480 baris `gagal` dan 480 kali klik.
- **Perbaikan, pilih salah satu:**
  - (a) 401/403 menahan target sampai konfigurasi berubah, sehingga baris tetap `menunggu`;
  - (b) tindakan massal atau perintah `fms:requeue --status=gagal --target=… --reason=AUTH_FAILED [--dry-run]` dengan satu catatan untuk semua baris.

**L7-2 MAYOR (keputusan pemilik sebelum cron `fms:outbox-prune` dipasang) — cakupan nama di K-U2 sudah diputuskan sendiri oleh developer.**
- Kontrak §8 butir 9b meminta usulan dan konfirmasi dulu. Kode saat ini mengosongkan `buyer.name`, `buyer.email`, dan `company.npwp`, tetapi **menyimpan `company.name`** (`FmsOutboxPruner::PII_PATHS`), dan test sudah mengunci pilihan itu.
- Untuk usaha perorangan, nama usaha sering berupa nama orang.
- Keputusan ada di bagian 4. Perubahannya satu konstanta + test.

MINOR #50 (boleh menyusul):
- `FMS_RETENTION_DAYS`/`--days` boleh serendah 1 hari, padahal data pribadi yang sudah dikosongkan tidak bisa dikembalikan. Tolak nilai < 60 tanpa `--force`.
- Baris `gagal` yang terus gagal tidak pernah di-prune, sehingga data pembeli tersimpan selamanya. Usulan: tindakan "Tutup" dari `gagal`.
- `payload_sha256` asli tetap disimpan setelah prune. Orang dengan akses DB bisa mencocokkan tebakan nama dan email. Risiko kecil; dicatat.
- Nama pembeli di catatan admin tidak disamarkan dan tidak di-prune.
- `--apply` backfill saat flag kirim menyala hanya memberi peringatan.
- Belum ada `flock -n` di baris cron baru.
- `phpunit.xml` mengunci `APP_TIMEZONE=UTC` untuk test. Aman karena bawaan aplikasi dan `.env.example` juga UTC. Pastikan `.env` produksi tidak memakai zona lain tanpa diuji.
- Email ringkasan memakai kunci baru `FMS_REVIEW_NOTIFY_EMAIL`, bukan `FINANCE_EMAIL`. Harus diisi agar finance menerima email.

## 2. #51 — kontrak FINAL

A1–A5 dan C1–C5 tetap ada dan tidak dilemahkan (kunci `lms-tx:<id>`, D3 tidak disunting, pembagian bundle, nominal dari Midtrans, Rp 5 juta hanya ditandai, refund di luar lingkup, syarat mode bayangan).

**K51-1 MAYOR (perbaiki sebelum merge) — teks A1-b melemah.**
- §3 "Siklus" dan L-1f hanya menyebut `ditandai_setelah_kirim_at` + catatan untuk pembayaran ganda yang datang setelah kwitansi terkirim.
- A1-b mewajibkan **entri tinjauan terpisah** (`perlu_ditinjau`, `DUPLICATE_PAYMENT`, kode yang dibayar, nominal) beserta test-nya.
- **Kode di `main` (#48) sudah melakukan A1-b dengan benar** (`FmsDuplicatePaymentReviewTest`). Yang perlu diperbaiki hanya teks kontrak, supaya FMS dan auditor membaca aturan yang sama dengan kode. Kembalikan juga test L-6 "baris `perlu_ditinjau` tidak terkirim" yang hilang.

**K51-2 MAYOR (perbaiki sebelum merge) — catatan §10 menyesatkan.**
- §10 menyebut "hanya penanda usulan yang dihapus; isi teknis lain tidak berubah".
- Padahal dibanding `main`, PR ini **pertama kali** memasukkan banyak isi baru (`:r<n>`, 200/409, `ditutup`, `BUNDLE_SPLIT_INVALID`, `FMS_SYNC_START_AT`, seri `KW-LMS`, prune, dst.). Tulis apa adanya dan rujuk daftar bagian 4.

MINOR #51:
- L-1f masih menyebut "usulan bawaan", padahal §8 butir 6 menyatakan sudah disetujui.
- §7 mode bayangan "1–2 minggu, tidak dipendekkan", tetapi di tabel hanya 27 Jan–3 Feb (1 minggu).
- §3 menyebut `gagal` = 400/401/403, padahal 401 `TIMESTAMP_SKEW`/`NONCE_REPLAYED` di-retry.

## 3. #52 — konfirmasi untuk web utama

- **11 klaim "TERBUKTI DARI KODE" dicek ke `main`, semuanya akurat:** rute, checkout (draf 404, jendela perpanjangan 30 hari, kursus gratis), akses web utama tanpa batas, robots/noindex, promo, atribusi, tracking, pelunasan manual, observer FMS.
- **Kueri SQL untuk pemilik:** semuanya `SELECT` dan tidak membaca tabel users/transactions/enrollments.
- **Isi dokumen:** tanpa rahasia; status kesiapan tetap "BELUM DINYATAKAN", jadi tidak menyatakan siap atas nama pemilik.
- **MINOR:**
  - URL GitHub memuat nama akun pribadi pemilik (sudah ada di `main` sebelumnya);
  - kueri 2 belum punya versi cadangan untuk database tanpa kolom baru;
  - penamaan "L-2…L-6" di §5 bertabrakan dengan tugas kontrak FMS.

## 4. Untuk dikonfirmasi pemilik

**Keputusan:**
1. **K-U2, cakupan nama: DIPUTUSKAN PEMILIK 22 Des 2026: `company.name` IKUT dikosongkan** setelah 90 hari, bersama `buyer.name`, `buyer.email`, dan `company.npwp`. Developer mengubah `FmsOutboxPruner::PII_PATHS` + test-nya (L7-2), dan penyusun kontrak mencatatnya di §5 retensi dan menutup §8 butir 9b. Kwitansi resmi tetap tersimpan lengkap di FMS. Outbox LMS hanya salinan pengiriman, dan nama usaha perorangan adalah data pribadi.

**Komitmen baru di #51** yang belum pernah ada di `main`. Isinya teknis dan sejalan dengan kode #48/#50, dan **saran auditor: setujui**:
1. Kirim ulang manual dengan kunci `lms-tx:<id>:r<n>`; FMS menjawab 200/409.
2. Status `ditutup`; tindakan lepas/tutup/coba lagi; email ringkasan tinjauan.
3. `BUNDLE_SPLIT_INVALID`; rincian per item bundle bisa bergeser Rp 1–2, totalnya tetap.
4. `ACCESS_PERIOD_MISSING`; baris `terkirim` tidak ditarik kembali.
5. Pelunasan manual → `MANUAL_PAYMENT` (`perlu_ditinjau`).
6. Seri kwitansi `KW-LMS-YYYY-NNNNNN`.
7. Pengirim lewat cron `fms:send-outbox`, konfigurasi per target, `FMS_SYNC_START_AT`, perintah backfill.
8. `programEnd` = `access_end` − 1 hari; maksimal 366 hari.
9. Prasyarat: kode produk di semua kursus yang dijual; #48 terpasang sebelum 1 Jan.
10. Cakupan L-7.
11. Prune K-U2: baris yang sudah di-prune tidak pernah dikirim ulang.

**Masih menunggu pihak lain:**
- masa simpan dokumen keuangan (konsultan pajak, §8 butir 9a);
- tutup buku Januari ≥ 20 Feb (Finance, butir 10);
- tanggal antar-paket dan aturan mundur go-live web ke 1 Mar (butir 11);
- butir 6–8 dikonfirmasi finance/developer FMS.

## 5. Urutan yang disarankan

1. Merge **#52** sekarang.
2. **#51:** penyusun memperbaiki K51-1 dan K51-2, memasukkan keputusan pemilik bagian 4, lalu auditor mengecek ulang dan merge. Kontrak final juga harus identik di `docs/` FMS.
3. **#50:** merge sekarang dengan flag kirim mati (aman karena tidak ada yang terkirim). L7-1 dan perubahan konstanta L7-2 di PR lanjutan sebelum mode bayangan.
4. Paket rilis LMS berikutnya (#46–#50) **harus live sebelum 1 Jan 2027**.

## 6. CI GitHub (22 Des 2026)

Billing Actions aktif kembali. Job yang gagal di ketiga PR dijalankan ulang:

| PR | PHP 8.2 | PHP 8.3 | Bundel Vite |
|---|---|---|---|
| #50 | 3.500 lulus, 14 gagal | 3.500 lulus, 14 gagal | sinkron |
| #51 | 2.976 lulus, 14 gagal | 2.976 lulus, 14 gagal | sinkron |
| #52 | 2.976 lulus, 14 gagal | 2.976 lulus, 14 gagal | sinkron |

- Ke-14 kegagalan **identik di ketiga PR dan sudah ada di `main`**. #50 tidak menambah kegagalan, dan 524 test barunya lulus di MySQL 8.
- Penyebabnya ada di test, bukan di aplikasi: 10 test bergantung pada urutan kunci JSON (MySQL 8 di GitHub dan produksi, MariaDB di CI lokal), dan 4 test memanggil Midtrans sandbox sungguhan.
- Auditor mereproduksi kelompok JSON di MySQL 8.0.46.
- Perbaikan: `docs/INSTRUKSI-DEV-CI-GITHUB-HIJAU.md`.
- Putusan merge #50 dan #52 tidak berubah.

## 7. Audit ulang #51 (22 Des 2026)

Head baru `945f770` (dua commit koreksi), satu berkas dokumen. **Putusan: layak merge.**

- **K51-1 SELESAI.**
  - Aturan A1-b dikembalikan (§3 "Uang yang masuk sesudah baris `terkirim`", L-1 a dan f): entri tinjauan terpisah berjenis `review`, target `*`, `dedupe_key` `dup:<kode>`, `perlu_ditinjau`/`DUPLICATE_PAYMENT`, kode yang dibayar, dan nominal; tidak pernah dikirim; baris `terkirim` tidak berubah. Rumusan ini sesuai kode #48 (`FmsDuplicatePaymentReviewTest`).
  - Test L-6 "baris `perlu_ditinjau` (termasuk entri tinjauan) tidak terkirim" dikembalikan.
- **K51-2 SELESAI:** §10 dan kepala berkas kini menyatakan bahwa PR ini pertama kali memasukkan aturan baru, beserta daftar 11 komitmen dan rujukan ke audit ini.
- **K-U2 `company.name`:** keputusan pemilik 22 Des (ikut dikosongkan, empat bidang) tercatat di §5 butir 1 dan 6, dan §8 butir 9b ditutup.
- **MINOR SELESAI:**
  - "usulan bawaan" di L-1f diganti rujukan persetujuan;
  - durasi mode bayangan diselaraskan (27 Jan–3 Feb = minggu pertama dari 1–2 minggu, tidak dipendekkan);
  - definisi `gagal` kini mengecualikan 401 `TIMESTAMP_SKEW`/`NONCE_REPLAYED`, sesuai `FmsClient::interpret`.
- **Rencana PR lanjutan dicatat sebagai rencana, bukan klaim kode:** L7-1 (kredensial salah), L7-2 (`company.name` di `PII_PATHS`), dan MINOR (umur retensi ≥ 60, Tutup dari `gagal`, `flock`).
- **Satu hal untuk dicatat:** §10 menyebut ke-11 komitmen disetujui pemilik 22 Des, berdasarkan pesan audit yang diteruskan pemilik ke developer. Bila pemilik ingin menolak salah satunya, ubah lewat §10.
- **Syarat kunci kontrak:** berkas ini harus **identik (hash sama)** dengan salinan di `docs/` repo FMS. Developer FMS menyalin versi `945f770` setelah merge.

## 8. Merge (22 Des 2026)

- Di-merge: #52 (`c090f96`), #51 (`c060067`), dan #50 (`3efd491`).
- `main` hanya berbeda dari head #50 yang diuji (3.514 lulus) di dua berkas dokumen.
- SHA-256 kontrak di `main` diawali `07e5f756d15831d9`. Salinan di `docs/` FMS harus sama persis.
