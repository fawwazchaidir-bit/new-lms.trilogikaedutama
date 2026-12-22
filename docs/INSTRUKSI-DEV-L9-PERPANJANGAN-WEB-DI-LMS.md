# Instruksi Developer: L-9 — Peserta Web Utama Memperpanjang di LMS, dan Teks Masa Akses yang Jujur

Tanggal: 22 Des 2026 · Disusun auditor · Basis: `main` setelah PR #53 (L-8) di-merge
Item kecil (±1 hari). Satu PR dari `main`. Aturan kerja seperti Paket E:
- test lama tidak diubah;
- suite penuh hijau di **MySQL 8** (lihat `docs/INSTRUKSI-DEV-CI-GITHUB-HIJAU.md`);
- bila view berubah, bangun ulang `public/build`.

## 1. Keputusan pemilik (22 Des 2026)

**U-7 diputuskan:** peserta yang didaftarkan web utama dan masa aksesnya hampir habis atau sudah habis **memperpanjang di LMS saja**, lewat tombol "Perpanjang Akses" dan checkout LMS, dengan **harga LMS** dan **aturan masa akses LMS** (+`courses.access_duration_days`, saat ini 365 hari, dihitung dari tanggal habis bila akses masih berlaku, atau dari tanggal bayar bila sudah habis; E17).
- Web utama **tidak menjual perpanjangan**.
- Perpanjangan ini adalah penjualan checkout LMS, jadi masuk outbox FMS lewat `lms-sales` seperti penjualan LMS lain (kontrak §1 butir 8, K-U1).

Bawaan kode #53 sudah memperlakukan peserta web sama dengan pembeli LMS (tombol, jendela 30 hari, checkout). Instruksi ini menutup celah yang tersisa dan melunasi **U-6**, prasyarat keras sebelum `WEB_ENROLL_ACCESS_DAYS=730` diisi.

## 2. Celah yang ditemukan auditor (dicek di kode `main`)

1. **Tombol perpanjangan untuk kursus yang tidak bisa dibeli di LMS.**
   - Peserta web bisa terdaftar di kursus yang di LMS berstatus draf, atau dijual hanya di web.
   - `CheckoutController::show` lalu menjalankan `abort_unless($course->status === 'published', 404)`, sehingga tombol "Perpanjang Akses" di halaman kelas dan di email pengingat berujung **404**.
2. **Kursus tanpa durasi (U-11).**
   - Bila `access_duration_days` kosong atau 0, `Enrollment::extendedExpiry` mengembalikan `null`. Peserta web berbatas 730 hari yang "memperpanjang" malah mendapat akses **tanpa batas** dengan harga LMS.
   - Outbox FMS menandai penjualan itu `ACCESS_PERIOD_MISSING`.
3. **Kursus gratis (`price` ≤ 0).** Checkout langsung memanggil `handleFreeEnrollment`. Pastikan perilakunya untuk peserta berbatas jelas dan diuji (lihat butir 3.2).
4. **Teks "Akses selamanya ke semua materi kursus"** di `resources/views/emails/new-enrollment.blade.php` (U-6) tidak benar untuk pembeli LMS 365 hari dan untuk peserta web berbatas.

## 3. Perilaku yang diminta

1. **Satu syarat "dapat diperpanjang di LMS"** (mis. `Course::renewableInLms()`): kursus `published`, `price` > 0, **dan** `access_duration_days` > 0. Dipakai oleh semua tempat yang menampilkan atau memproses perpanjangan:
   - tombol "Perpanjang Akses" di halaman program, bar ponsel, halaman kelas, dan dasbor;
   - tautan di email pengingat `ExpiringAccessReminderNotification`;
   - `CheckoutController::show` untuk pengguna yang punya enrollment berbatas.
2. **Bila syarat tidak terpenuhi:**
   - tidak ada tombol beli atau perpanjangan;
   - gantinya teks "Masa akses Anda berakhir {tanggal}. Hubungi admin untuk perpanjangan." dengan tautan WhatsApp admin (`ProgramContent::whatsappUrl`, tersembunyi bila `ADMIN_WHATSAPP` kosong);
   - checkout langsung lewat URL mengarah kembali ke halaman kelas dengan pesan yang sama, tidak 404 dan tidak memberi akses gratis;
   - email pengingat tetap terkirim dengan teks dan tautan admin, bukan tombol checkout.
3. **Teks masa akses yang jujur (U-6).** Ganti kalimat "Akses selamanya ke semua materi kursus" di email pendaftaran:
   - `expires_at` terisi: "Akses ke semua materi kursus sampai {tanggal, WIB}. Perpanjangan tersedia di LMS menjelang masa akses berakhir."
   - `expires_at` kosong: "Akses ke semua materi kursus tanpa batas waktu."
   - Periksa juga teks serupa di email lain (`invoice`, pembayaran berhasil) dan di halaman berhasil bayar; samakan dengan aturan yang sama.
   - Pastikan pemindai klaim (`ElearningClaimsScanTest`) dan test bahasa email tetap hijau. **Tambahkan** test baru, jangan mengubah yang lama.
4. **Dokumen:**
   - perbarui `docs/paket-e/USULAN-KEPUTUSAN-L8.md` (U-6 selesai, U-7 diputuskan: perpanjang di LMS);
   - perbarui `docs/paket-e/L8-AKSES-WEB-2-TAHUN.md` (prasyarat 730 kini terpenuhi);
   - perbarui `docs/KONFIRMASI-LMS-UNTUK-WEB-UTAMA.md` dengan butir untuk web: "perpanjangan peserta web dilakukan di LMS; web tidak menjual perpanjangan; arahkan pertanyaan perpanjangan ke halaman kursus LMS".

## 4. Di luar lingkup

- Pembelian ulang setelah akses habis lewat `/enroll` (U-2). Untuk sekarang berlaku SOP admin (Manual Enrollment → "Akses s.d."); perbaikan sistem dibuat sebelum 2028.
- Harga khusus perpanjangan, atau harga berbeda untuk peserta web.
- Menjadwalkan cron pengingat `enrollments:remind-expiring` (tugas ops, bagian 6).

## 5. Selesai bila

- [ ] Peserta web berbatas di kursus yang memenuhi syarat: dalam 30 hari terakhir dan setelah habis melihat "Perpanjang Akses"; checkout harga LMS; setelah bayar `expires_at` = tanggal habis lama + `access_duration_days` (masih berlaku) atau tanggal bayar + `access_duration_days` (sudah habis); penjualan masuk outbox FMS sebagai `lms-sales` biasa.
- [ ] Kursus draf, kursus gratis, dan kursus tanpa durasi: tidak ada tombol perpanjangan, ada teks + tautan admin, checkout lewat URL tidak 404 dan **tidak pernah** memberi akses tanpa batas.
- [ ] Email pengingat untuk kursus yang tidak memenuhi syarat berisi tautan admin, bukan checkout.
- [ ] Kalimat "Akses selamanya" tidak ada lagi di `resources/` (`grep -rn "selamanya" resources/views` hanya menyisakan konteks yang benar, bila ada). Email pendaftaran menampilkan tanggal bila berbatas.
- [ ] Pembeli LMS biasa dan peserta tanpa batas tidak berubah perilakunya (test lama hijau tanpa diubah).
- [ ] Suite penuh hijau di MySQL 8 dan MariaDB.

## 6. Catatan ops untuk pemilik (bukan bagian PR)

- Setelah PR ini di-merge dan dirilis, prasyarat keras U-6 terpenuhi, jadi `WEB_ENROLL_ACCESS_DAYS=730` boleh diisi di `.env` produksi.
- Pastikan semua kursus yang dijual punya `access_duration_days` = 365 (juga prasyarat kontrak FMS L-4).
- **Cron pengingat masa akses** (`enrollments:remind-expiring`, `docs/ops/CRON-CPANEL.md` §11) perlu dipasang sebelum gelombang pertama masa akses habis. Pembeli LMS sejak Jan 2027 mulai habis sekitar Des 2027, jadi pasang paling lambat **Nov 2027** dan jalankan `--dry-run` dulu.
