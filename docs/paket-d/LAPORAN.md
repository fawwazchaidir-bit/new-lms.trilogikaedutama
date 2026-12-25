# Laporan akhir Paket D (D1–D11)

Dibuat 13 Des 2026, diperbarui 14 Des 2026. Basis semua PR: `main` b87a8ee (rilis 10 Des).

**Status merge (14 Des):** [#14](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/14), [#16](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/16), [#17](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/17), [#18](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/18), dan [#19](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/19) sudah di-merge ke `main` oleh pemilik (1.096 tes gabungan lulus menurut pemilik; = 722 + 69 + 115 + 148 + 8 + 34). [#15](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/15) dan [#20](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/20) sudah disinkronkan dengan `main` (merge, bukan rebase) dan menunggu digabung. **Belum ada yang di-deploy; tidak ada yang menyentuh produksi.** D12 sengaja **tidak dikerjakan** (butuh persetujuan pemilik).

## 1. Status per item

| Item | Isi | Status | PR |
|---|---|---|---|
| D1 | Antrean email: `queue:summary`, banner antrean macet, `send-reminders --dry-run`/`--limit`, idempoten | **Selesai** | [#14](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/14) (di-merge) |
| D2 | Sertifikat: nama tersamarkan di pencarian nomor, throttle per IP, cache PDF, QR tanpa imagick | **Sebagian**: perubahan 5 dokumen (job pra-generasi PDF) sengaja tidak dikerjakan (worker hanya 1 job/menit; job PDF berat akan menahan email invoice/sertifikat) | [#16](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/16) (di-merge) |
| D3 | Pembayaran lewat kode transaksi lama (buku kode, webhook, tinjauan `needs_review`, `transactions:reconcile`) | **Selesai** | [#17](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/17) (di-merge) |
| D4 | Dashboard siswa tidak memuat nilai semua siswa dan isi materi | **Selesai** | [#18](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/18) (di-merge) |
| D5 | Email/notifikasi berbahasa Indonesia, locale `id` | **Selesai** | [#15](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/15) (siap digabung) |
| D6 | Header keamanan | **Sebagian**: kode dan tes selesai; uji manual dengan **YouTube dan Midtrans nyata belum dilakukan** (hanya stub di sandbox), harus dilakukan pemilik | [#15](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/15) (siap digabung) |
| D7 | Ukur dan siapkan pemadaman `GET /api/v1/auth` | **Selesai** (pemadaman sendiri = langkah pemilik setelah 7 hari ukur) | [#19](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/19) (di-merge) |
| D8 | CI GitHub Actions | **Sebagian**: berkas workflow valid (PyYAML, actionlint 1.7.7), tetapi **belum pernah berjalan**; run pertama gagal start karena penagihan akun GitHub (lihat bagian 5). PR sengaja merah belum dibuat | [#20](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/20) (siap digabung) |
| D9 | README, SOP rilis cPanel, `build-release.sh`, `deploy-lms.sh`, `backup-lms.sh`, `validasi-env.php` | **Selesai di sandbox**; skrip belum pernah jalan di cPanel sungguhan | [#20](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/20) (siap digabung) |
| D10 | `LOG_STACK=daily`, `LOG_DAILY_DAYS=14` | **Selesai di `.env.example`**; `.env` produksi diubah pemilik | [#20](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/20) (siap digabung) |
| D11 | `midtrans:check`, banner admin, tolak checkout baru bila konfigurasi pasti gagal | **Selesai** | [#20](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/20) (siap digabung) |
| D12 | (butuh persetujuan pemilik) | **Tidak dikerjakan** | — |

Pengelompokan PR mengikuti instruksi: PR-1 = D1, PR-2 = D5+D6, PR-3 = D3, PR-4 = D2, PR-5 = D4, PR-6 = D7, PR-7 = D8–D11.

## 2. Jumlah tes

Semua angka dari `php artisan test` (kecuali #18: `php vendor/bin/phpunit`, lihat catatan) pada shell bersih, dua kali berturut-turut, 0 gagal. Baseline `main` b87a8ee: **722 lulus**.

| PR | Sebelum | Sesudah | Tambahan |
|---|---|---|---|
| #14 D1 | 722 | 791 | +69 |
| #15 D5+D6 | 722 | 852 | +130 |
| #16 D2 | 722 | 837 | +115 |
| #17 D3 | 722 | 870 | +148 |
| #18 D4 | 722 | 730 | +8 |
| #19 D7 | 722 | 756 | +34 |
| #20 D8–D11 | 722 | 793 | +71 |
| **Semua PR digabung** (dicoba di worktree sementara sebelum merge; = `main` 1.096 + 130 + 71) | 722 | **1.297** | +575 (= jumlah tambahan di atas) |
| `main` setelah #14, #16, #17, #18, #19 (verifikasi pemilik) | 722 | 1.096 | +374 |
| Cabang #15 sesudah disinkronkan dengan `main` | 1.096 | 1.226 | +130 |
| Cabang #20 sesudah disinkronkan dengan `main` dan tes D3 disesuaikan | 1.096 | 1.167 | +71 |

Catatan:
- Pohon gabungan hanya lulus setelah tiga penyesuaian (lihat bagian 4); tanpa penyesuaian 2 tes gagal. Ketiganya sudah diterapkan di #15 dan #20. Angka 1.226 dan 1.167 saya jalankan sendiri (shell bersih, satu kali tiap cabang); 1.096 adalah angka pemilik.
- #18: `php artisan test` fatal di worktree sandbox (vendor di-symlink, autoloader Composer terdeklarasi dua kali). Bukan masalah repositori; dijalankan dengan `php vendor/bin/phpunit` (phpunit.xml dan DB sama).
- Uang (D3): tes ditulis dulu pada kode lama, **56 dari 63 gagal**, lalu lulus sesudah perbaikan; tinjauan independen dua putaran; harness balapan MariaDB: 0 pelanggaran dengan kunci, 20/20 melanggar tanpa kunci.
- Sandbox memakai PHP 8.3.6 dan MariaDB 10.11; produksi PHP 8.2 dan MySQL. Hasil tes belum diulang di lingkungan itu (itu tugas CI D8 setelah penagihan GitHub beres).

## 3. Hasil latihan migrasi (aditif saja)

| PR | Migrasi | Latihan di salinan DB (MariaDB 10.11) |
|---|---|---|
| #16 D2 | `…add_pdf_cache_to_certificates_table`: `pdf_path`, `pdf_generated_at` (nullable) | 12 sertifikat fiktif, 62 migrasi `main`: `migrate --pretend` → `migrate` (6,6 ms) → `rollback --step=1` (4,2 ms) → `migrate` (7,2 ms). Checksum MD5 12 kolom lama dan jumlah baris **sama di semua tahap**. Kode gagal-aman bila dipasang sebelum migrasi (PDF tetap disajikan tanpa cache). Berkas: `docs/paket-d/D2-LATIHAN-MIGRASI.md` di #16 |
| #17 D3 | `…create_transaction_codes_table` (tabel baru + isi dari `transactions.code`), `…add_needs_review_to_transactions_table` (`needs_review_at`, `needs_review_note`, nullable). Kolom ENUM `status` **tidak diubah** | 7 transaksi sintetis: `--pretend` hanya `CREATE TABLE`/`ADD CONSTRAINT`/`INSERT IGNORE … SELECT`/dua `ADD COLUMN` nullable; `migrate` → `rollback --step=2` → `migrate`. Hash MD5 seluruh kolom lama `transactions`, `enrollments`, `promo_code_usage`, `promo_codes` identik di semua tahap; backfill 7 baris, diulang tetap 7. Berkas: `docs/paket-d/D3-LATIHAN-MIGRASI.md` di #17 |

**Beda penting untuk deploy D3:** kode D3 tanpa migrasi membuat checkout gagal dan **webhook pembayaran yang sah dijawab 500** (terbukti di sandbox). Pola rilis 10 Des ("pasang kode, uji, baru migrasi") **tidak boleh dipakai**: migrasi harus lebih dulu atau dalam jendela down–up yang sama dengan pemasangan kode. Lengkapnya di #17.

PR lain (#14, #15, #18, #19, #20): tanpa migrasi.

## 4. Urutan merge dan konflik (sudah diselesaikan)

Dicek dengan `git merge-tree` pasangan demi pasangan, lalu dengan menggabung semua cabang di worktree sementara dan menjalankan suite penuh. Setelah #14, #16–#19 masuk `main`, #15 dan #20 disinkronkan dengan **merge `origin/main` ke cabangnya** (tanpa rebase dan tanpa force-push: rebase cabang yang sudah di-push menimpa riwayat PR dan melanggar aturan main Paket D).

| Pasangan | Konflik | Penyelesaian |
|---|---|---|
| #14 ↔ #15 | Satu baris di `app/Notifications/LearningReminderNotification.php` (`message` dari #15, `url` dari #14) | **Selesai** di cabang #15 (merge `d68e989`): pesan "Kemajuan" dari #15 dan `self::urlFor($course)` dari #14 |
| #15 ↔ #19 | `bootstrap/app.php`: dua blok `withMiddleware` yang independen | **Selesai** di cabang #15 (merge `d68e989`): kedua blok dipertahankan |
| #17 ↔ #20 | Bukan konflik teks: D11 menolak transaksi baru bila server key kosong, dan satu tes D3 (`OldTransactionCodeTest::test_no_midtrans_call_at_all_when_the_server_key_is_not_configured`) membuat transaksi dengan server key kosong → 1 tes gagal | **Selesai** di cabang #20 (commit `56b9b4b`): transaksi dibuat dengan konfigurasi valid, server key dikosongkan sesudahnya, promo harus ditolak dengan pesan D11 tanpa panggilan ke Midtrans |
| #15 ↔ #16 | Bukan konflik teks: tes header PDF di #15 membaca `getContent()` yang kosong untuk respons berkas milik #16 | **Selesai** di #15 (commit `bfb5154`, hanya tes) |

Yang tersisa: gabungkan **#15** lalu **#20** (keduanya tidak saling konflik). Setelah keduanya masuk, `main` seharusnya 1.297 tes; jalankan suite sekali lagi di `main` sebelum rilis. Yang menghalangi centang hijau #20 hanya penagihan GitHub (bagian 5 butir 1).

## 5. Hal yang perlu ditangani pemilik

1. **Penagihan GitHub Actions.** Run CI di #20 tidak dimulai (diulang pada commit `56b9b4b`, 14 Des, pesan sama): *"The job was not started because recent account payments have failed or your spending limit needs to be increased."* Periksa Settings → Billing & plans. Setelah beres: "Re-run all jobs" di #20, lalu saya buka PR sengaja merah yang tidak di-merge untuk membuktikan CI menolak (syarat "Selesai bila" D8). Sampai itu, D8 tidak boleh dianggap terbukti.
2. **Uji manual D6 setelah deploy** (YouTube nyata dan popup Midtrans sandbox, langkah di `docs/paket-d/D6-BUKTI-HEADER.md` di #15). Di sandbox hanya stub; header sesudah melewati Apache/LiteSpeed cPanel belum diperiksa. Konfirmasi juga bahwa web utama **tidak membingkai (iframe)** halaman LMS: `X-Frame-Options: SAMEORIGIN` akan memblokirnya.
3. **D11 setelah deploy:** jalankan `php artisan midtrans:check` segera. Bila hasilnya `TIDAK VALID`, checkout baru ditolak sampai `.env` diperbaiki. Nilai `MIDTRANS_IS_PRODUCTION` dan client key produksi belum pernah saya lihat.
4. **D1 sebelum memasang `schedule:run`:** jalankan `notifications:send-reminders --dry-run` untuk tahu jumlah penerima hari pertama. **Angka produksinya tidak saya ketahui.** Pengingat tugas tidak punya syarat tidak-aktif (peserta yang baru mendaftar pun masuk): keputusan pemilik sebelum cron dipasang. Rumus penerima ada di #14.
5. **D7:** pantau `api.auth.get_used` dan log akses cPanel 7 hari (langkah di `docs/paket-d/D7-LANGKAH-PEMILIK.md` di #19), baru set `API_AUTH_ALLOW_GET=false`. POST yang membawa `?password=` di query string tidak tercatat pengukur aplikasi; hanya log akses server yang bisa melihatnya.
6. **D5:** pastikan `.env` produksi `APP_NAME` benar (email memakai `config('app.name')`; di `.env.example` masih `Laravel`). Tanggal sertifikat berubah ke bahasa Indonesia ("12 Desember 2026", termasuk di PDF). Pembeli baru dari API enroll menerima subjek "Atur Kata Sandi Akun Baru — LMS Trilogika" (keputusan teks saya, bisa diubah satu baris).
7. **D2:** pastikan proxy/CDN di depan LMS meneruskan IP asli (throttle 20/menit berkunci IP; di belakang proxy yang tidak dikonfigurasi, semua pengunjung bisa terhitung satu IP). Pastikan `APP_URL` produksi `https://lms.trilogikaedutama.id` (dipakai URL QR sertifikat dan tautan email dari worker).
8. **D10:** ubah `.env` produksi: `LOG_STACK=daily`, `LOG_DAILY_DAYS=14` (berkas `.env.example` saja tidak mengubah produksi).
9. **D9:** jalankan `deploy-lms.sh --cek-saja` dulu pada rilis pertama. Rilis yang mengubah `vendor/` wajib memuat `vendor/autoload.php` bersama `vendor/composer/` (diterapkan otomatis oleh `build-release.sh`).
10. **D3 sesudah deploy:** `php artisan transactions:reconcile` (dry-run dulu) untuk mencocokkan Settlement di dasbor Midtrans dengan transaksi `pending` (33 pending Rp 12.268.000 dan 22 `paid` Rp 0 pada laporan 10 Des perlu ditinjau).

## 6. String Inggris yang diganti (D5)

Ringkasan; tabel lengkap di #15. Sengaja dibiarkan: "Invoice" dan "Bundle" (istilah produk di UI).

- Reset password: "Reset Password Notification / Hello! / You are receiving… / Regards" → "Atur Ulang Kata Sandi — LMS Trilogika / Halo, {nama}! / … / Salam, Tim Trilogika Edutama".
- Footer semua email: "Learning Management System; All rights reserved." → "Sistem Manajemen Pembelajaran; Semua hak dilindungi."
- Invoice: "Bank transfer/Credit card/Qris/N/A" → "Transfer Bank/Kartu Kredit/QRIS/-"; tanggal "12 Dec 2026" → "12 Des 2026".
- Pendaftaran baru: "Lessons/Level/Beginner/N/A" → "Materi/Tingkat/Pemula/-".
- Kursus selesai: "Certificate/Ready/Lessons/Completed/Download Sertifikat" → "Sertifikat/Siap/Materi/Selesai/Unduh Sertifikat".
- Nilai tugas: "Excellent!/Good Job!/Keep Trying!/Feedback dari Instruktur" → "Luar Biasa!/Kerja Bagus!/Terus Berusaha!/Masukan dari Instruktur".
- Pengingat tugas: "Deadline" → "Batas Waktu" (subjek dan isi); tugas masuk: "Submission Baru/Review & Nilai Tugas" → "Tugas Baru Masuk/Tinjau & Nilai Tugas".
- Pengingat belajar: "Progress Anda/Lessons Selesai/Tersisa/9 days ago" → "Kemajuan Anda/Materi Selesai/Tersisa/9 hari yang lalu".
- Pesan validasi, `auth.*`, `passwords.*`, pagination, "Remember me", `diffForHumans()`: kini Indonesia (`lang/id/`, `lang/id.json`, locale dikunci `id` di `config/app.php`, menyimpang dari dokumen yang meminta `APP_LOCALE` di `.env`).
- Dua bug lama ikut diperbaiki karena email gagal dirender di worker: `AssignmentGradedNotification` dan `InstructorNewSubmissionNotification` crash; email sertifikat membaca `certificate_number` (kolom sebenarnya `certificate_code`).

## 7. Hal yang tidak terverifikasi (apa adanya)

- **GitHub Actions**: belum pernah berjalan (penagihan). PHP 8.2, MySQL 8.0, `npm ci`/`npm run build` (job `build-check`) tidak teruji.
- **Produksi**: tidak disentuh. Tidak ada kueri, migrasi, atau perintah artisan di produksi; semua angka produksi pada dokumen ini berasal dari laporan pemilik dan belum saya verifikasi.
- **Midtrans nyata** (Snap, dasbor, webhook, Payment Notification URL) dan **YouTube nyata**: sandbox tanpa internet; semua uji memakai stub.
- **cPanel/Apache/LiteSpeed**: `deploy-lms.sh`, `backup-lms.sh` (hanya diperiksa sintaksnya), `.htaccess`, `ea-php82`, izin berkas multi-pengguna, header di belakang Apache, format Raw Access Logs (perintah `zgrep`/`awk` di #19 hanya diuji pada log tiruan).
- **SMTP nyata** (selain transport `array`), laju worker nyata 1 job/menit (waktu disimulasikan), cache `database` pada beban nyata.
- **PDF sertifikat dengan `imagick`** terpasang (sandbox tidak punya) dan QR hasil cetak kertas/kamera; QR hasil render sandbox hanya diuji dengan zxing.
- **Dampak performa D4 di produksi**: terukur pada data sintetis (DB mengirim ±1.987 KB → ±22 KB, memori puncak 4.447 → 420 KB, 50 siswa × 40 lesson @50 KB; waktu respons di sandbox tidak berubah), bukan pada data produksi.
- **Jumlah penerima pengingat hari pertama (D1)**: tidak diketahui; cara menghitungnya ada di bagian 5 butir 4.
- **Browser**: hanya Chromium headless; Safari/iOS dan Firefox tidak diuji.
- Penyimpangan sadar dari dokumen, semuanya dijelaskan di PR masing-masing: `status` ENUM transaksi tidak diubah (penanda tinjauan di kolom `needs_review_at/note`); locale dikunci di `config/app.php`; `select('lessons.id')` di D4 (saran dokumen error SQL 1052); header/405 D7 di middleware, bukan controller; `deploy-lms.sh` menambah pengaman di luar skrip 10 Des; `--include-old-codes` diganti `--active-only` di D3.
- **Pra-ada, di luar lingkup, tidak diubah**: `QuizAnswerPolicyTest` bergantung pada id auto-increment dan urutan eksekusi; `database/seeders/data/users.json` memuat 14 akun dengan kata sandi teks biasa (diperbaiki di PR terpisah: seeder tanpa kata sandi, `docs/paket-d/SEEDER-TANPA-KATA-SANDI.md`; kata sandi lamanya tetap ada di riwayat git); `QueryException` Laravel menulis email ke `laravel.log` saat DB tidak terjangkau; `catch` luar `syncMidtrans` kode aktif menampilkan pesan galat mentah.

## 8. Yang tidak dikerjakan

- **D12** (butuh persetujuan pemilik).
- D2 perubahan 5 (job pra-generasi PDF), alasan di bagian 1.
- L1 (batas unggah video) dan L5 (SRI skrip CDN admin): hanya dicatat di #20.
- PR sengaja merah untuk D8 (menunggu penagihan GitHub).
