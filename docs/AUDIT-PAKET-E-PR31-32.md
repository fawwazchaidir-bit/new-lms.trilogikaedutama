# Audit PR #31 (E5) dan #32 (E7) — Paket E Gelombang 2

**Tanggal:** 17 Des 2026
**Basis:** `main` @ `0a3a272` (Gelombang 1 sudah masuk). Spesifikasi: `docs/INSTRUKSI-DEV-KONVERSI-HALAMAN-PROGRAM.md` revisi 4, bagian 6 (E5), 8.1 (E7), dan 2.3.

**Cara audit:** CI lokal (MariaDB, PHP 8.3) untuk tiap PR dan gabungannya, plus tinjauan kode baris per baris.

## 1. Ringkasan

| PR | Item | CI lokal | Putusan |
|---|---|---|---|
| [#31](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/31) | E5 konten halaman program dari admin | 1.777 lulus | **Merge setelah 1 perbaikan** (E5-1) |
| [#32](https://github.com/fawwazchaidir-bit/new-lms.trilogikaedutama/pull/32) | E7 Bukti Pembayaran, data perusahaan, email finance, CSV | 1.777 lulus | **Merge setelah 3 perbaikan kecil** (E7-1 s.d. E7-3) |
| #31 + #32 digabung (build ulang) | — | **1.812 lulus, 0 gagal** | — |

**Yang sudah baik:**
- Logika uang D3 tidak berubah. E7 hanya menambah satu panggilan email finance setelah commit, sekali per transaksi lunas, dan idempoten.
- Tidak ada test D3/D11 yang disentuh.
- Migrasi semuanya aditif.
- Keamanan sudah dicek dan aman:
  - semua keluaran baru di-escape;
  - upload foto hanya jpg/png/webp ≤ 1 MB, dengan nama file acak;
  - jalur file dari browser tidak dipercaya;
  - hanya admin yang bisa mengubah konten;
  - PDF bukti pembayaran hanya untuk pemilik atau admin;
  - CSV hanya admin, dan formula injection dinetralkan.
- **Test lama yang diubah hanya di #32, dan keduanya memang dituntut spesifikasi E7:**
  - subjek email "Invoice Pembayaran" → "Bukti Pembayaran";
  - bagian "Dibayar oleh perusahaan" sekarang tampil di layar 1.

  Pemeriksaan lain di test itu tidak dilemahkan.

**Konflik antar PR:** hanya `public/build/manifest.json`. PR yang di-merge **kedua** wajib menggabungkan `main` lalu build ulang (`composer install`, `php artisan view:clear`, `npm ci`, `npm run build`) dan commit `public/build`.

## 2. Temuan

### #31 E5

**E5-1 MAJOR — FAQ bawaan program BNSP tidak bisa disimpan dari admin.**
- Jawaban FAQ bawaan yang Anda setujui ("…Sertifikat Kompetensi BNSP diperoleh lewat program Pelatihan & Sertifikasi di web utama…") mengandung frasa yang ditolak aturan baru `NoForbiddenClaims`. Terbukti di kode: `CourseFaqManager.php:48` dan `config/program_pages.php:94`.
- Akibatnya, pada kursus yang punya tautan program BNSP (termasuk `professional-trainer`), admin yang memuat FAQ bawaan lalu menyimpan akan selalu gagal. Ini juga menolak jawaban jujur lain yang menyebut program BNSP terpisah.
- **Perbaikan:** samakan dengan pemindai config, yang sudah mengecualikan jawaban `only_with_certification`:
  - tambah kolom aditif `course_faqs.only_with_certification` (sekaligus menjaga FAQ itu hanya tampil bila kursus punya tautan BNSP, E5-3);
  - lewati aturan klaim BNSP untuk baris itu;
  - tambah test: muat FAQ bawaan pada kursus dengan tautan BNSP → simpan → tidak ada galat.

**E5-2 MINOR — Klaim bersyarat (7.3) bisa diketik bebas oleh admin.**
- Field teks baru menampilkan apa pun yang diketik admin tanpa lewat `ProgramClaims`, misalnya "Yang Anda Dapatkan", subjudul, kartu materi, catatan harga, dan testimoni. Contoh: admin bisa menulis "Sertifikat 2 halaman", "Bonus template", atau "Kode potongan alumni" walaupun fiturnya belum ada.
- Ini perlu keputusan pemilik (bagian 3): perluas aturan pemeriksa, atau terima sebagai tanggung jawab konten.

**E5 MINOR lain (boleh menyusul):**
- **File gambar langsung terhapus saat admin menekan "Hapus kartu"/"Hapus" testimoni,** sebelum Simpan. Kalau admin batal, gambarnya hilang. Pindahkan penghapusan ke saat Simpan.
- **Tambahan 4 query per kunjungan halaman program** (FAQ, testimoni, instruktur, profil). Tambahkan eager loading.
- **Profil fasilitator berlaku untuk semua kursus instruktur itu,** bukan per kursus. Beri keterangan di form admin.
- **Bagian baru "Yang Anda Dapatkan" dan "Fasilitator"** tidak ada di artboard Desain D. Itu penyimpangan desain kecil, dan bagiannya tersembunyi bila kosong.
- **3 poin manfaat di kartu beli tidak bisa diedit admin,** karena tetap dikunci di `ProgramClaims`. Ini sengaja, demi aturan klaim. Dapat diterima.

### #32 E7

**E7-1 MINOR — Layar berhasil menjanjikan invoice yang tidak akan dikirim.**
- Kalimat "Invoice resmi dikirim tim finance maks. 1×24 jam kerja" tampil setiap kali data perusahaan diisi. Padahal email finance tidak terkirim bila:
  - transaksi Rp 0 (promo 100%);
  - transaksi bertanda tinjauan;
  - `FINANCE_EMAIL` kosong di produksi.
- **Perbaikan:** tampilkan hanya bila nominal > 0 dan tidak ditinjau. Sembunyikan bagian "Dibayar oleh perusahaan" bila `FINANCE_EMAIL` kosong.

**E7-2 MINOR — Setelah admin menyelesaikan tinjauan, email finance tidak pernah terkirim otomatis.**
- **Perbaikan:** kirim dari `resolveReview` (mailer-nya sudah idempoten), atau dokumentasikan perintah `finance:send-pending` di `docs/ops/CRON-CPANEL.md`.

**E7-3 MINOR — Penanda "sudah dikirim ke finance" dipasang sebelum email benar-benar terkirim.**
- Bila job antrean gagal, CSV tetap menulis "terkirim", dan `finance:send-pending` melewatinya.
- **Perbaikan:** kosongkan lagi penanda di `failed()`/catch, atau ubah label menjadi "Diantrekan ke finance".

**E7 MINOR lain (boleh menyusul):**
- **Filter tanggal CSV (batas hari WIB) berbeda dengan filter tabel admin.** Jumlah baris bisa tidak cocok. Samakan, dan pakai `config('app.timezone')`, bukan `->utc()` yang ditulis tetap.
- **Tombol Bayar bisa macet berputar** bila penyimpanan data perusahaan gagal di jaringan.
- **Baris diskon tidak tampil di PDF** bila data promo sudah dihapus.
- **CSV memakai tanggal dibuat, bukan tanggal lunas.** Ini sesuai spesifikasi, tetapi finance mungkin butuh tanggal lunas.
- **Kotak "Butuh invoice resmi?" di layar berhasil** hanya tampil bila `ADMIN_WHATSAPP` terisi. Ini sengaja, agar tidak ada kontak palsu.

## 3. Keputusan pemilik

| # | Pertanyaan | Rekomendasi auditor |
|---|---|---|
| 1 | Klaim bersyarat di teks admin | **Diputuskan 17 Des: diblokir otomatis** (bagian 3.1) |
| 2 | `FINANCE_EMAIL` produksi | **Diputuskan 17 Des: `FINANCE_EMAIL=finance@trilogikaedutama.id`.** Diisi di `.env` produksi saat rilis E7 (lewat `.env.baru` + `validasi-env.php`). Sebelum rilis, kirim satu email uji dan pastikan kotak masuk finance menerimanya (bukan spam) |

### 3.1 Keputusan pemilik (17 Des 2026): klaim bersyarat di teks admin **diblokir otomatis**

Bagian dari PR #31 (E5), wajib sebelum merge:

1. **Perluas aturan `NoForbiddenClaims`** dengan pola bersyarat. Kondisinya dibaca dari sumber yang sama dengan `ProgramClaims`, sehingga aturannya tetap satu tempat:

   | Pola (tidak peka huruf besar/kecil) | Diblokir bila |
   |---|---|
   | `2 halaman`, `dua halaman` (terkait sertifikat) | Sertifikat 2 halaman (E12) belum aktif |
   | `bonus` | Kursus itu belum punya pelajaran `is_bonus` yang **terbit** |
   | `kode (potongan\|diskon\|alumni)`, `potongan alumni` | `program_pages.alumni_codes_redeemable` masih `false` |

2. **Berlaku untuk semua teks bebas yang diisi admin di E5:**
   - judul/headline, subjudul;
   - "Yang Anda Dapatkan", kartu materi (judul dan teks);
   - persona, teks "Isi Kelas", judul penutup, catatan harga;
   - FAQ (pertanyaan dan jawaban);
   - testimoni (nama, jabatan, kutipan);
   - profil fasilitator (gelar dan ringkasan).
3. **Pesan galat menyebut alasannya**, mis. "Klaim 'bonus' baru boleh ditulis setelah pelajaran bonus terbit di kursus ini."
4. **Pengecualian yang sudah ada tetap berlaku:** baris `certification_lines` dan jawaban FAQ `only_with_certification` (E5-1).
5. **Pemindai config** (`ElearningClaimsScanTest::configTexts`) ikut memeriksa pola bersyarat ini pada isi `config/program_pages.php`, dengan kondisi bawaan (semua fitur belum aktif).
6. **Test wajib:**
   - tiap pola ditolak saat syaratnya belum terpenuhi, dan diterima saat terpenuhi;
   - berlaku untuk FAQ dan testimoni;
   - pengecualian FAQ BNSP tetap bisa disimpan.

## 4. Urutan merge yang disarankan

1. Developer memperbaiki E5-1 dan menerapkan keputusan 3.1 di #31, serta E7-1 s.d. E7-3 di #32, dengan test untuk tiap perbaikan.
2. Merge #31.
3. #32 menggabungkan `main` + build ulang `public/build`, lalu auditor menjalankan CI lokal dan merge.
4. Rilis Gelombang 1 tidak perlu menunggu kedua PR ini. Keduanya bagian Gelombang 2.
