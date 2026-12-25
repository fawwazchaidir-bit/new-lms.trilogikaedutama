# Audit PR #66 — L-13b: Superadmin, nonaktifkan akun menggantikan hapus akun, UserPolicy, instruktur nonaktif

Tanggal: 25 Des 2026 · Head: `795199f` · Basis `7cc1558` (tree identik dengan `main` @ `3b9b455`), digabung bersih dengan `main` untuk uji · Spesifikasi: instruksi L-13 (branch `claude/kerangka-l13-peran-kewenangan`, termasuk §3.3 hapus akun mandiri dan §9)

| Uji | Hasil |
|---|---|
| CI lokal **MySQL 8**, gabungan `main` + #66 | **6.082 lulus, 0 gagal** (durasi **22 menit**) |
| CI GitHub PHP 8.2/8.3 | **dibatalkan** di menit 20: batas `timeout-minutes: 20` (`.github/workflows`, dari #58) terlampaui. Bundel Vite: hijau |
| Migrasi | 2, aditif: kolom nonaktif di `users`, peran `superadmin` (idempoten) |
| Test lama diubah | 2 (`HapusAkunMandiriStafTest`, `ProfileTest`): perilaku sengaja diubah (hapus akun mandiri 403 untuk semua peran); asersi lebih ketat |
| CSS | tidak ada kelas yang hilang (21 aturan berlebih dari view lama yang dihapus) |

**Putusan: kode layak, PR BELUM siap merge.** Ada dua hal yang wajib ditambahkan ke PR ini (§2).

## 1. Yang terbukti benar

- **Superadmin:**
  - selalu juga admin, dan `Kewenangan::superadmin()` mensyaratkan kedua peran (gagal tertutup);
  - perintah `pengguna:jadikan-superadmin` memakai konfirmasi, `--force`, dan log `user.superadmin_granted`, serta menolak non-admin;
  - tidak bisa mencabut diri sendiri atau superadmin aktif terakhir, dan aman terhadap balapan (kunci baris);
  - seeder hanya membuat peran, tanpa akun.
- **Akun nonaktif ditolak di semua pintu:**
  - login kata sandi, magic link, dan login API;
  - token Sanctum dicabut, dan token remember-me diputar;
  - middleware `TolakAkunNonaktif` di grup `web`, sehingga mencakup `/livewire/update` dan unggahan;
  - checkout tamu dengan email akun nonaktif tidak pernah membuat sesi login, dan reset kata sandi tidak memberi sesi.
- **UserManager / UserPolicy / PengelolaAkun:**
  - target diambil ulang dan diotorisasi ulang di komponen dan di dalam transaksi DB;
  - daftar peran yang boleh dipilih dihitung dari peran pelaku, lalu dicek lagi di layanan;
  - admin hanya sampai tingkat instruktur, dan tidak ada yang bisa menindak dirinya sendiri;
  - log hanya memuat id.
- **Hapus permanen dihilangkan:**
  - `UserManager::delete` hanya menampilkan penolakan;
  - `DELETE /profile` mengembalikan 403 untuk **semua** peran, sebelum cek kata sandi;
  - `UserController` lama dan view-nya dihapus.
  - Satu-satunya sisa adalah perintah ops `PruneGuestUsers`, yang kini dipersempit ke akun tamu peserta murni yang tidak pernah dipakai (N20).
- **Instruktur nonaktif:**
  - kursusnya tetap tayang dan bisa diakses peserta;
  - ditandai di daftar kursus admin;
  - tidak muncul di pilihan instruktur;
  - notifikasi ke instruktur nonaktif dihentikan.
- **Tidak ada aturan "sembunyikan dari publik"** (sesuai U4 final), dan ini dikunci test.
- **Kode uang D3 dan `Enrollment.php` tidak tersentuh.**

## 2. Wajib sebelum merge

1. **N5 dan N6 (instruksi L-13 §9) belum dikerjakan.** Bagian §9 ditambahkan setelah developer mulai, jadi ini kekurangan cakupan, bukan bug.
   - **N5:** instruktur B masih bisa membuka kelas **draf** milik instruktur A dan mengunduh dokumen serta berkas tugasnya. Lokasinya:
     - `app/Livewire/Classroom/Show.php:89,164`
     - `app/Livewire/Hooks/EnforceCourseAccess.php:37`
     - `app/Http/Controllers/LessonDocumentController.php:17`
     - `app/Http/Controllers/LessonTaskDownloadController.php:17`
   - **N6:** `CategoryManager::delete` masih menghapus kategori yang dipakai kursus.
2. **CI GitHub harus hijau.** Suite sekarang ±22 menit, jadi naikkan `timeout-minutes` job test menjadi **40** di `.github/workflows/*.yml` baris 31. Tanpa itu, CI `main` juga akan selalu dibatalkan setelah merge.

Keduanya ditambahkan **ke PR #66 yang sama**, supaya L-13a dan L-13b dirilis dalam satu paket. Setelah itu auditor akan mengaudit ulang (hanya bagian yang berubah, plus CI penuh).

## 3. MINOR / catatan rilis

- **N22:** di server dengan `SESSION_DRIVER` selain `database`, sesi lama bisa hidup lagi bila akun diaktifkan kembali sebelum pemiliknya membuat request. **Cek `SESSION_DRIVER` produksi saat rilis** (bawaan proyek `database`).
- Admin masih **melihat baris** akun admin/superadmin (beserta email) di daftar pengguna, tetapi tanpa tombol, dan membuka akunnya ditolak 403. Bisa disembunyikan nanti bila diinginkan.
- **N19:** akun nonaktif masih menerima email pengingat. Pembelian dengan email akun nonaktif membuat enrollment yang tidak bisa dibuka (perlu admin mengaktifkan kembali).
- **N17:** jejak audit hanya ada di log harian (disimpan 14 hari).

## 4. Keputusan pemilik (`docs/paket-e/USULAN-KEPUTUSAN-L13.md`, N11–N22)

| ID | Isi | Saran auditor |
|---|---|---|
| N14 | Peserta/instruktur harus dijadikan admin dulu sebelum superadmin; panel tidak mengubah data superadmin lain; perintah menolak non-admin | Setujui |
| N18 | Pesan "Akun Anda dinonaktifkan" hanya muncul bila kata sandi benar (selain itu pesan umum); reset kata sandi tidak diblokir, tetapi login tetap ditolak | Setujui |
| N19 | Email pengingat dan enroll dari web utama tidak menyaring akun nonaktif | Setujui untuk sekarang |
| N20 | Perintah `PruneGuestUsers` tetap boleh menghapus akun tamu peserta yang tidak pernah dipakai (tanpa transaksi lunas, tanpa kursus) | Setujui: akun kosong, tanpa riwayat |
| N22 | Perilaku sesi bergantung pada driver sesi | Setujui; cek di rilis |
| N17 | Jejak audit di log 14 hari | Setujui untuk sekarang |
| N11–N13, N15, N16, N21 | Pilihan konservatif | Setujui |

## 5. Audit ulang (25 Des 2026), head `4fd0d8b`

Developer menambahkan N5, N6, dan batas waktu CI ke PR yang sama (8 commit sesudah `795199f`).

| Uji | Hasil |
|---|---|
| CI lokal **MySQL 8**, gabungan `main` + #66 | **6.273 lulus, 0 gagal** (24 menit) |
| CI GitHub PHP 8.2/8.3, bundel Vite | **hijau** (job test ±15–22 menit, batas kini 40) |
| Test lama diubah (tambahan) | `KategoriAdminSajaTest` (perilaku N6 sengaja dibalik, asersi lebih ketat), `FmsL7cDocsTest` (batas CI 20 → 40). Sah. |

**Yang terbukti:**
- **N5:**
  - `App\Support\AksesKelas` (STAF / PESERTA / DITOLAK) + Gate `kursus.lihat-kelas`: admin semua kursus; instruktur kursus miliknya atau yang `published` (perbandingan ketat, gagal-tutup).
  - Dipakai di `Classroom\Show`, `EnforceCourseAccess` (kuis, Pre/Post-Test, tugas akhir), unduhan dokumen, dan unduhan berkas tugas.
  - Instruktur lain pada kursus draf mendapat 403 sebelum berkas dibaca.
  - Staf yang punya enrollment tetap belajar sebagai peserta (N24).
  - Sisa `hasRole(['admin','instructor'])` di navbar, layout, alihan login, dan unduhan pengumpulan diganti Gate, dan dikunci test struktur.
- **N6:** `HapusKategoriAman`, di dalam transaksi DB dengan `lockForUpdate`, menolak bila kategori dipakai kursus, dengan pesan persis dari pemilik. Id dari klien divalidasi ketat (temuan F1: id berakhiran newline).
- **CI:** `timeout-minutes` job test 20 → 40.

**Putusan akhir: LAYAK MERGE.** L-13a + L-13b siap dirilis bersama.

**Butir baru N23–N31** (saran auditor: setujui semua sebagai bawaan "tidak diubah / diterima"). Dua celah lama dicatat untuk tugas keamanan terpisah setelah rilis:
- **N25:** snapshot Livewire tidak terikat pengguna. Peserta yang memegang HTML halaman peserta lain di kursus yang sama bisa mengunduh berkas tugas orang itu. Butuh snapshot korban, jadi tidak bisa dari jarak jauh.
- **N30:** video unggahan (`lesson_videos`) dilayani langsung dari `public/storage` tanpa login, dengan nama berkas acak 40 karakter. Belum diverifikasi di produksi.

## 6. Keputusan pemilik dan merge (25 Des 2026)

- Pemilik **menyetujui N11–N31** sesuai saran auditor. N25 dan N30 menjadi tugas keamanan terpisah setelah rilis.
- #66 di-merge (`c7a1515`). Tree `main` identik dengan gabungan yang diuji (MySQL 8: 6.273 lulus).
- L-13a + L-13b siap dirilis bersama. Langkah rilis tambahan: `php artisan pengguna:jadikan-superadmin <email pemilik>`, `php artisan permission:cache-reset`, dan cek `SESSION_DRIVER` produksi.
