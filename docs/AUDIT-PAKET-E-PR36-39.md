# Audit PR #36–#39 — Paket E Gelombang 2 (E13, E8) + perbaikan modal kelulusan

**Tanggal:** 17 Des 2026
**Basis:** `main` @ `e2bf630`. Spesifikasi: `docs/INSTRUKSI-DEV-KONVERSI-HALAMAN-PROGRAM.md` revisi 4, bagian 8.7 (E13) dan 8.2 (E8).

## 1. Ringkasan

| PR | Isi | CI lokal (+ main) | Putusan |
|---|---|---|---|
| [#38](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/38) | Perbaikan error `$recommendedCourses` di modal kelulusan kelas | (termasuk di #39) | Ikut #39 |
| [#39](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/39) | #38 + nomor dan tautan sertifikat di modal kelulusan | 2.047 lulus | **Siap merge sekarang.** Bug ini **ada di produksi** |
| [#37](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/37) | E8 form permintaan In-House (bawaan mati) | 2.088 lulus | **Boleh merge** setelah gabung `main` + build ulang. 1 MAJOR wajib diperbaiki **sebelum form dinyalakan** |
| [#36](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/36) | E13 halaman jembatan, kode alumni, "Kabari saya", API web utama | 2.066 lulus | **Merge setelah perbaikan** (1 keputusan pemilik + 1 bug admin) |
| Gabungan #36 + #37 + #39 + main (build ulang) | — | **2.119 lulus, 0 gagal** | — |

**Yang sudah baik:**
- Tidak ada test lama yang diubah.
- Migrasi aditif (tabel baru).
- Logika uang D3 tidak disentuh.
- Semua keluaran di-escape.
- Halaman admin hanya untuk admin.
- API kode alumni memakai `api.key` (perbandingan aman), batas laju, dan respons tanpa data pribadi. Penukaran kode atomik (satu pemenang) dan idempoten.
- Kode alumni dibuat dengan pengacak kriptografis.

**Konflik:**
- #36 dan #37 masing-masing bentrok dengan `main` di `public/build/manifest.json` (build ulang).
- #36 dan #37 juga bentrok satu sama lain di `config/program_pages.php`. Pertahankan keduanya: `alumni_code_valid_days` (E13) dan `inhouse_form` (E8), dengan satu `sales_email`.

### Bug produksi yang ditutup #38/#39

Di produksi saat ini (`412bcce`), saat peserta menyelesaikan kelas dari halaman kelas:
- modal "selamat" melempar error karena `$recommendedCourses` tidak tersedia di komponen;
- nomor sertifikat tampil "N/A", dan tombol "Lihat Sertifikat" tidak pernah muncul.

#39 memperbaiki keduanya dengan test baru. #38 sudah termasuk di #39, sehingga ikut tertutup saat #39 di-merge.

## 2. Temuan #36 (E13)

**E13-1 MAJOR (butuh keputusan pemilik) — Kode alumni tersembunyi, tetapi masa berlakunya sudah berjalan.**
- Halaman selesai baru menampilkan kode alumni bila `PROGRAM_ALUMNI_CODES_REDEEMABLE=true`. Padahal kode dibuat saat sertifikat terbit dan berlaku 90 hari sejak itu.
- Selama saklar mati (menunggu web utama siap), alumni tidak pernah melihat kodenya, dan saat saklar dinyalakan kodenya bisa sudah kedaluwarsa.
- Spesifikasi 8.7 butir 3 justru menyediakan jalur sementara: kode tampil dengan catatan "sebutkan kode ini ke admin saat mendaftar", dan ditukar lewat halaman admin "Cek kode alumni" (sudah dibangun di PR ini).
- **Rekomendasi:** lihat bagian 4.

**E13-2 MINOR (wajib, murah) — Tombol "Tandai dipakai" di admin bisa menukar kode yang berbeda dari yang ditampilkan.**
- Penukaran memakai isian yang masih bisa diedit, bukan kode hasil pemeriksaan.
- **Perbaikan:** tukar `result['code']` yang terkunci, dan hanya bila statusnya `valid`.

**E13 disarankan (sebaiknya di PR yang sama):**
- **Pembuatan kode alumni berjalan di dalam transaksi DB sertifikat.** Pindahkan ke `DB::afterCommit(...)`, supaya kegagalan langka (deadlock) tidak mengganggu penerbitan sertifikat.
- **Jejak audit penukaran:** catat id kode dan referensi pesanan di log, dan tambah kolom aditif `redeemed_by` (admin/API).
- **Batas API 60/menit** dipakai bersama `validate` dan `redeem` dari satu IP server web utama. Konfirmasi volume dengan tim web utama, atau naikkan.
- **Dua blok ajakan BNSP bisa tampil bersamaan** (blok lama `bnsp_certification_link` dan blok baru). Sembunyikan yang lama bila `related_certification_url` terisi.

## 3. Temuan #37 (E8)

**E8-1 MAJOR (wajib sebelum `PROGRAM_INHOUSE_FORM=true`) — Spam form bisa menunda email transaksi pembeli.**
- Setiap permintaan mengantrekan satu email ke sales di antrean `default`. Antrean itu sama dengan invoice, pendaftaran, sertifikat, dan atur kata sandi, dan worker produksi hanya memproses 1 job per menit.
- Batas sekarang 5/menit per IP. Skrip yang mengganti email/instansi tiap kali bisa memasukkan sekitar 300 email per jam per IP.
- Token waktu minimal (`_started`) bisa dipakai ulang tanpa batas umur.
- **Perbaikan:**
  - kirim di antrean sendiri `->onQueue('sales')`, dan pemilik mengubah crontab menjadi `--queue=default,sales` (sama dengan rencana antrean `finance`);
  - atau beri batas global email sales per jam (sisanya tersimpan dan bisa dikirim ulang dari admin);
  - tambah batas per IP per jam;
  - beri umur maksimal token `_started` (mis. 2 jam). Ini juga berlaku untuk form tamu E1.

**E8 MINOR:**
- Lead dari server (CAPI) belum dikirim. Developer menundanya sampai E13 masuk.
- Ekspor CSV gagal bila pencarian lebih dari 100 karakter.
- Kolom telepon di CSV tampil dengan apostrof (`'+62…`).

## 4. Keputusan pemilik

| # | Pertanyaan | Rekomendasi auditor |
|---|---|---|
| 1 | **Kode alumni selama web utama belum siap** (E13-1) | **Tampilkan kode di halaman selesai sejak sekarang**, dengan catatan "sebutkan kode ini ke admin saat mendaftar program BNSP". Admin web utama mengecek dan menandai pemakaiannya lewat halaman admin LMS "Cek kode alumni". Saklar `PROGRAM_ALUMNI_CODES_REDEEMABLE` tetap hanya mengatur **janji** di halaman program ("Lulus e-learning? Dapatkan potongan…"), dan dinyalakan setelah tim admin/web utama siap melayani. Kode tidak hangus sebelum dilihat, dan iklan tidak berjanji sebelum prosesnya siap |
| 2 | **Siapa yang menangani kode alumni di web utama** sebelum integrasi API? | Tunjuk satu admin. Ia butuh akun admin LMS untuk membuka "Cek kode alumni" |
| 3 | **`SALES_EMAIL`** (penerima "Kabari saya" dan permintaan In-House) | Isi alamat tim sales sebelum E13 dirilis, mis. `sales@trilogikaedutama.id` |


### 4.1 Keputusan pemilik (18 Des 2026)

- **E13-2: ikut saran auditor.** Penukaran di admin memakai kode hasil pemeriksaan yang terkunci, hanya untuk status `valid`, dengan test.
- **E8-1: ikut saran auditor.** Wajib di #37 sebelum `PROGRAM_INHOUSE_FORM=true`:
  - email sales lewat antrean sendiri `->onQueue('sales')`, dan pemilik mengubah crontab menjadi `--queue=default,sales` saat rilis;
  - tambahan batas per IP per jam (mis. 10/jam);
  - umur maksimal token `_started` 2 jam (juga untuk form tamu E1);
  - test untuk ketiganya.
- **E13-1: DISETUJUI pemilik (18 Des 2026)** sesuai usulan bagian 4.2. Wajib diterapkan di #36 sebelum merge.

### 4.2 Usulan auditor untuk E13-1

1. **Kode tampil di halaman selesai sejak sertifikat terbit**, tidak bergantung saklar. Teksnya: "Kode potongan alumni {x}% untuk program Pelatihan & Sertifikasi BNSP. Berlaku s.d. {tanggal}. Sebutkan kode ini ke admin saat mendaftar." Tombolnya ke halaman program BNSP di web utama (UTM sudah ada).
2. **Kode ikut dikirim di email "Kursus selesai"** (`CourseCompletedNotification`, sudah terkirim saat sertifikat terbit), lengkap dengan masa berlaku dan tombol ke program BNSP. Ini pengungkit terbesarnya: alumni jarang membuka lagi halaman selesai, tetapi email sertifikat pasti dibuka. Bila kursus tidak punya potongan alumni, bagian ini tidak tampil.
3. **Penukaran manual oleh admin web utama** lewat halaman admin LMS "Cek kode alumni" (sudah ada di #36), sampai integrasi API di checkout web utama siap.
4. **Saklar `PROGRAM_ALUMNI_CODES_REDEEMABLE` tetap hanya mengatur janji di halaman program** ("Lulus e-learning? Dapatkan potongan…"). Nyalakan setelah admin penanganan kode ditunjuk dan dilatih. Kata "dapat potongan" di iklan baru boleh dipakai sesudah itu.
5. **Masa berlaku tetap 90 hari sejak sertifikat terbit** (config `ALUMNI_CODE_VALID_DAYS`). Tidak perlu menunda hitungan, karena kode langsung terlihat di halaman dan di email.
6. **Test:**
   - kode tampil di halaman selesai dan di email saat saklar mati;
   - halaman program tidak menampilkan janji saat saklar mati;
   - kursus tanpa potongan tidak menampilkan apa pun.

## 5. Urutan merge yang disarankan

1. **#39 sekarang.** Perbaikan bug produksi, sudah sejalan dengan `main`, dan bersih.
2. **#37:** developer menggabungkan `main` + build ulang, lalu merge. Form tetap mati sampai E8-1 diperbaiki.
3. **#36:** developer menerapkan keputusan 4.1, memperbaiki E13-2 (+ saran), menggabungkan `main` (pertahankan kedua blok `config/program_pages.php` bila #37 sudah masuk), dan build ulang. Auditor menjalankan CI lalu merge.

## 6. Audit ulang #36 dan #37 (19 Des 2026)

Basis: `main` @ `25182fb` (sudah memuat #40–#42).

| PR | Head | CI lokal (PR + main terbaru) | Putusan |
|---|---|---|---|
| #37 E8 | `f16dc40` | 2.140 lulus | **Layak merge**. Gabung otomatis dengan main tanpa konflik |
| #36 E13 | `27d885f` | 2.113 lulus | **Layak merge**. Konflik dengan #37 (lihat di bawah) |
| Gabungan main + #37 + #36 (konflik diselesaikan, build ulang) | — | **2.186 lulus, 0 gagal** | — |

**#36 E13: semua yang wajib selesai.**
- **E13-1 (keputusan pemilik):**
  - kode tampil di halaman selesai tanpa menunggu saklar, dengan teks sesuai usulan 4.2;
  - kode ikut di email "Kursus selesai" (kode, persen, berlaku s.d., tombol ke program BNSP);
  - kursus tanpa potongan tidak menampilkan apa pun;
  - saklar hanya mengatur janji di halaman program.
- **E13-2:** "Tandai dipakai" menukar kode hasil pemeriksaan yang terkunci, hanya bila statusnya `valid`. Bila isian diubah setelah pemeriksaan, isian itu diabaikan.
- **Saran 1 — pembuatan kode:** kode sekarang dibuat lewat `DB::afterCommit`. Email selesai memakai `ShouldQueueAfterCommit`, sehingga kode sudah ada saat email disusun.
- **Saran 2 — jejak audit:** ada kolom aditif `alumni_codes.redeemed_by` (`api` / `admin:{id}`), plus log `alumni_code.redeem` tanpa kode dan tanpa data pribadi.
- 21 test baru. Satu test milik PR ini dibalik sesuai keputusan pemilik. Test lama dari main tidak diubah.
- **Belum dikerjakan (saran, tidak memblokir):**
  - Blok lama "Tingkatkan Kompetensi Anda! Anda memenuhi syarat untuk mengikuti Sertifikasi Kompetensi BNSP … Diakui Nasional" masih bisa tampil bersama blok jembatan baru bila kursus mengisi `bnsp_certification_link`. Kalimat "memenuhi syarat" juga klaim yang tidak diverifikasi. Saran untuk PR kecil berikutnya: sembunyikan blok lama bila `certificationUrl` ada, atau hapus. Sementara itu, admin cukup mengosongkan `bnsp_certification_link` di kursus e-learning.
  - Batas API kode alumni tetap 60/menit (bersama untuk `validate` dan `redeem`). Cukup sampai integrasi web utama aktif.

**#37 E8: semua yang wajib selesai.**
- **E8-1:**
  - email sales lewat antrean `sales`;
  - batas 10/jam per IP di samping 5/menit;
  - umur maksimal penanda `_started` 2 jam. `FormGuard` kini satu implementasi yang juga dipakai checkout tamu E1. Penanda kedaluwarsa mengembalikan pembeli ke form dengan isian utuh dan pesan ramah, sedangkan bot tetap ditolak diam-diam.
- **MINOR:** ekspor CSV tidak gagal untuk pencarian panjang, dan kolom telepon CSV tanpa apostrof.
- 26 test baru. `docs/ops/CRON-CPANEL.md` diperbarui.

**Konflik #36 ↔ #37** (masing-masing bersih terhadap `main`):
- `config/program_pages.php`: pertahankan `inhouse_form` (E8) dan `alumni_code_valid_days` (E13), dengan satu `sales_email` memakai komentar E8/E13.
- `public/build/manifest.json`: build ulang.

Auditor sudah menyelesaikannya secara lokal, dan hasilnya adalah baris "Gabungan" di tabel atas. Urutan merge: **#37 dulu** (langsung bisa). Setelah itu developer menggabungkan `main` ke #36 dengan resolusi yang sama dan build ulang, auditor mengecek tree, lalu merge.

**Wajib di checklist rilis:**
- crontab worker diubah menjadi `--queue=default,sales`. Tanpa ini, email permintaan In-House ke sales tidak pernah terkirim. "Kabari saya" tetap di antrean `default`;
- `SALES_EMAIL` diisi;
- migrasi `redeemed_by`;
- `PROGRAM_INHOUSE_FORM` dan `PROGRAM_ALUMNI_CODES_REDEEMABLE` tetap mati sampai pemilik memutuskan.

### 6.1 Merge (19 Des 2026)

- **#37** di-merge (`b2104b9`). Tree sama dengan yang diuji (2.140 lulus).
- **#36** head `0e000d2`: developer menggabungkan main yang sudah memuat #37 dan membangun ulang `public/build`.
  - Kodenya identik dengan gabungan auditor.
  - Bedanya hanya urutan blok config, `.env.example` yang tidak lagi punya dua baris `SALES_EMAIL` (lebih rapi dari versi auditor), dan CSS yang memuat semua class versi auditor plus beberapa class lain.
  - CI penuh 2.186 lulus. Di-merge (`b108d0d`), dan tree `main` sama dengan head yang diuji.
- Tidak ada PR terbuka. Sisa Paket E: E14/E15 (menunggu keputusan finance) dan PR kecil blok BNSP lama (saran bagian 6).
