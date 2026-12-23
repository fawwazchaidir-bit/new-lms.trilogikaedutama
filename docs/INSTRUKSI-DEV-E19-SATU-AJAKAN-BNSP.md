# Instruksi Developer: E19 — Satu Ajakan BNSP di Halaman Selesai, Tanpa Klaim yang Tidak Diverifikasi

Tanggal: 19 Des 2026 · Disusun auditor · Basis: `main` @ `b108d0d`
Asal: saran audit `docs/AUDIT-PAKET-E-PR36-39.md` bagian 6. Item kecil (±½ hari). Ikut rilis gabungan Paket E.

Aturan kerja seperti Paket E:
- satu PR dari `main`;
- test lama tidak diubah;
- `php artisan test` penuh harus hijau;
- `public/build` dibangun ulang bila view berubah (`composer install`, `php artisan view:clear`, `npm ci`, `npm run build`).

## 1. Masalah

Halaman selesai kursus (`resources/views/livewire/course/completion.blade.php`) punya **dua** ajakan BNSP:

| Blok | Sumber tautan | Isi |
|---|---|---|
| **Baru (E13)**, `data-bridge` | `courses.related_certification_url` lewat `ProgramClaims::certificationUrl()` (UTM) | "Langkah berikutnya: program sertifikasi BNSP", kode alumni, tombol "Lihat Program Sertifikasi BNSP", "Kabari saya" |
| **Lama**, kartu kuning | `courses.bnsp_certification_link` (isian di bagian "Tugas Akhir" admin), syarat di `Completion::checkBnspEligibility()` | "Tingkatkan Kompetensi Anda! **Anda memenuhi syarat untuk mengikuti Sertifikasi Kompetensi BNSP**", lencana "Diakui Nasional", "Meningkatkan Daya Saing", "Berlaku di Seluruh Indonesia", tombol "Daftar Sertifikasi BNSP" |

Bila kedua kolom terisi, peserta melihat dua ajakan sekaligus.

Blok lama juga menyatakan peserta "memenuhi syarat" sertifikasi. LMS tidak memverifikasinya: persyaratan uji kompetensi ditetapkan LSP, bukan oleh kelulusan e-learning. Ini bertentangan dengan pemisahan E-Learning ↔ Sertifikasi BNSP (E11/E13). Selain itu tautannya tidak memakai UTM, jadi klik dari LMS tidak terukur di web utama.

## 2. Perilaku yang diminta

1. **Hanya satu ajakan BNSP: blok jembatan E13.** Hapus markup kartu kuning lama beserta properti `showBnspRecommendation` dan `bnspLink`.
2. **Tautan untuk blok jembatan** (di `Completion::loadBridge()`):
   - Bila `related_certification_url` terisi: pakai itu, seperti sekarang.
   - Bila kosong tetapi `bnsp_certification_link` terisi: pakai tautan lama ini sebagai **cadangan**, dengan syarat kelayakan yang sama seperti sekarang:
     - kursus tanpa tugas akhir: langsung tampil;
     - kursus dengan tugas akhir: hanya bila tugas akhir peserta sudah `approved`.
   - UTM ditambahkan dengan aturan yang sama (`utm_source=lms`, `utm_medium=completion`, `utm_campaign={slug}`). Pecah pembuat UTM di `ProgramClaims::certificationUrl()` menjadi helper yang menerima URL apa pun, misalnya `ProgramClaims::withUtm(string $url, Course $course, string $medium)`. Jangan menyalin logikanya.
   - Tautan cadangan **tidak** divalidasi `MainSiteUrl` (bisa domain LSP). Tetap hanya `http/https`; validasi admin `url` yang ada sudah cukup.
3. **Teks saat memakai tautan cadangan.** Kalimat blok jembatan menyebut "dijual terpisah **di web utama**". Untuk tautan cadangan, pakai: "Kelas ini memberi sertifikat penyelesaian e-learning. Program sertifikasi BNSP diselenggarakan terpisah, lengkap dengan uji kompetensinya. Persyaratan dan jadwalnya ada di halaman pendaftaran." Teks untuk `related_certification_url` tidak berubah.
4. **"Kabari saya"** tetap hanya untuk `related_certification_url` (perilaku sekarang: `canNotify`, `notifyMe` 404 tanpa kolom itu). Dengan tautan cadangan, yang tampil hanya tombol "Lihat Program Sertifikasi BNSP".
5. **Kode alumni** tidak berubah. Kode tetap tampil di blok jembatan bila ada, dengan atau tanpa tautan.
6. **Admin, isian "Link Sertifikasi BNSP"** di bagian Tugas Akhir (`course-edit.blade.php`):
   - kolom dan datanya dipertahankan, tidak ada migrasi;
   - ganti teks bantuannya menjadi: "Opsional, cara lama. Dipakai hanya bila kolom 'Tautan program BNSP di web utama' kosong. Tombol tampil setelah peserta lulus (dan tugas akhirnya disetujui, bila tugas akhir aktif)."
   - Sesuaikan juga teks bantuan isian yang sama di `course-manager.blade.php` (sekitar baris 521).

## 3. Di luar lingkup

- Menghapus kolom `bnsp_certification_link` atau memindahkan datanya.
- Mengubah alur tugas akhir, kode alumni, "Kabari saya", atau halaman program.
- Pemindai klaim (`ElearningClaimsScanTest`) tidak perlu diubah.

## 4. Selesai bila

- [ ] Kursus dengan **kedua** kolom terisi: tepat satu `data-bridge`, tautannya `related_certification_url` + UTM. Tidak ada teks "memenuhi syarat", "Diakui Nasional", "Berlaku di Seluruh Indonesia", atau "Tingkatkan Kompetensi".
- [ ] Kursus hanya dengan `bnsp_certification_link`, tanpa tugas akhir: blok jembatan tampil dengan tautan lama + UTM dan teks cadangan, tanpa tombol "Kabari saya".
- [ ] Kursus hanya dengan `bnsp_certification_link` dan tugas akhir aktif: tidak tampil sebelum tugas akhir `approved`, dan tampil sesudahnya.
- [ ] Kursus tanpa kedua kolom: tidak ada blok jembatan, kecuali ada kode alumni (perilaku E13).
- [ ] Tautan lama yang sudah punya query/fragmen tetap utuh, dengan UTM digabung seperti `certificationUrl()`.
- [ ] `grep -rn "memenuhi syarat untuk mengikuti Sertifikasi" resources/` kosong.
- [ ] Test E13 (`AlumniBridgeTest`, `AlumniBridgeAuditFixesTest`) dan test lain tetap hijau **tanpa diubah**. Test baru mencakup semua butir di atas.
- [ ] `public/build` dibangun ulang dan di-commit.

## 5. Rilis

- Tidak ada migrasi dan tidak ada `.env` baru.
- Setelah rilis, admin mengecek kursus yang mengisi "Link Sertifikasi BNSP". Bila tautannya ke program BNSP di web utama, pindahkan ke kolom "Tautan program BNSP di web utama", supaya "Kabari saya" juga aktif.
