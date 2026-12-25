# Instruksi Developer L-13 — Peran dan kewenangan: Superadmin, Admin, Instruktur, Peserta

Tanggal: 24 Des 2026 · Basis: `main` @ `b71c335` (produksi `442630f`; paket `b71c335` menunggu deploy) · Pemberi tugas: pemilik (Fawwaz)
Status: **kerangka, keputusan pemilik U1–U8 sudah disetujui 24 Des 2026 (§8)**. Developer menyusun rincian teknis dan test, dan mengajukan penyimpangan baru di `docs/paket-e/USULAN-KEPUTUSAN-L13.md`.

## 0. Ringkasan permintaan pemilik

1. **Instruktur** hanya boleh mengelola isi kursus yang menjadi tanggung jawabnya, dan **tidak bisa menghapus kursus**.
2. Peran baru **Superadmin**, supaya **antar-admin tidak bisa saling menghapus akun**. Hanya Superadmin yang mengelola akun admin.
3. Kewenangan **Admin, Instruktur, dan Peserta** dibatasi dengan jelas, di satu tempat, dan dikunci test.

## 1. Kondisi sekarang (hasil baca kode `main` @ `b71c335`)

**Sistem peran**
- Peran memakai `spatie/laravel-permission` dengan 3 peran: `admin`, `instructor`, `student`.
  - Seeder: `DatabaseSeeder.php:36`, `RoleMigrationSeeder.php`.
  - Tabel permission Spatie ada, tetapi **tidak dipakai**. Semua pemeriksaan berupa `hasRole(...)` yang tersebar di ±40 berkas.
  - Satu-satunya Policy adalah `TransactionPolicy`.
- Rute:
  - `role:admin|instructor` untuk kategori, kursus, kurikulum, kuis, pengumpulan tugas, Pre/Post-Test, dan nilai (`routes/web.php:64-118`).
  - `role:admin` untuk pengguna, enrollment manual, kode alumni, promo, pusat bantuan, transaksi, outbox FMS, dan In-House (`routes/web.php:122-160`).
- Komponen admin-only memakai trait `RequiresAdmin`, yang memeriksa ulang di setiap request Livewire.

**Instruktur sekarang bisa:**
- membuat kursus (otomatis menjadi miliknya, `CourseManager::store`);
- **menghapus kursus miliknya** (`CourseManager::delete`, baris 325-338);
- **menghapus kategori mana pun**: `CategoryManager::delete` (baris 79-81) tanpa pemeriksaan peran dan tanpa `hydrate()`, hanya dijaga middleware rute `admin|instructor`;
- menghapus modul, pelajaran, dan soal di kursus miliknya.

Harga, status tayang, dan kolom admin di `CourseEdit` sudah dibatasi untuk admin.

**Admin sekarang bisa:**
- membuat, mengubah peran, dan **menghapus akun siapa pun, termasuk admin lain**;
- menjadikan siapa saja admin (`UserManager::delete` baris 115-123, `rules()` baris 37: `in:student,instructor,admin`).
- Satu-satunya penjaga: tidak bisa menghapus diri sendiri.

**BAHAYA (wajib ditutup di L-13).** Penghapusan akun dan kursus adalah **hapus permanen dengan efek berantai** (`onDelete('cascade')`):
- **Hapus akun peserta** ikut menghapus `transactions`, `enrollments`, `certificates`, `post_test_attempts`, dan `lesson_progress` miliknya. **Riwayat pembayaran dan sertifikat hilang.**
- **Hapus akun instruktur** ikut menghapus **semua kursus miliknya** (`courses.instructor_id` cascade), lalu berantai ke **semua transaksi dan enrollment** kursus-kursus itu.
- **Hapus kursus** ikut menghapus semua `transactions` dan `enrollments` kursus itu. Ini juga merusak rekonsiliasi FMS (outbox merujuk transaksi).

## 2. Matriks kewenangan yang dituju

Keterangan: ✅ boleh · 🔸 boleh, terbatas pada kursus yang `instructor_id`-nya dirinya · ❌ tidak boleh.

| Kewenangan | Superadmin | Admin | Instruktur | Peserta |
|---|---|---|---|---|
| Belajar, membeli, sertifikat, profil sendiri | ✅ | ✅ | ✅ | ✅ |
| Masuk panel admin | ✅ | ✅ | ✅ (menu terbatas) | ❌ |
| Melihat daftar kursus di panel | ✅ semua | ✅ semua | 🔸 | ❌ |
| **Membuat kursus baru** | ✅ | ✅ | ❌ (lihat U2) | ❌ |
| Mengubah info kursus (judul, deskripsi, thumbnail, halaman program) | ✅ | ✅ | 🔸 | ❌ |
| Harga, lama akses, kode produk FMS, status tayang, instruktur kursus | ✅ | ✅ | ❌ (usulan harga tetap seperti sekarang) | ❌ |
| **Menghapus kursus** | ✅ hanya bila aman (§3.4) | ✅ hanya bila aman (§3.4) | ❌ | ❌ |
| Kurikulum: modul, pelajaran, kuis, Pre/Post-Test, arsip soal | ✅ | ✅ | 🔸 | ❌ |
| Menghapus modul, pelajaran, soal | ✅ | ✅ | 🔸 (aturan riwayat yang sudah ada tetap berlaku) | ❌ |
| Menilai tugas, melihat nilai dan daftar peserta kursus | ✅ | ✅ | 🔸 | ❌ |
| Kategori (buat, ubah, hapus) | ✅ | ✅ | ❌ | ❌ |
| Transaksi, ekspor, outbox FMS, promo, enrollment manual, kode alumni, In-House, pusat bantuan | ✅ | ✅ | ❌ | ❌ |
| Pendapatan di dashboard | ✅ | ✅ | ❌ (sudah) | ❌ |
| **Akun peserta dan instruktur**: buat, ubah, nonaktifkan | ✅ | ✅ | ❌ | ❌ |
| Mengubah peran peserta ⇄ instruktur | ✅ | ✅ | ❌ | ❌ |
| **Akun admin**: buat, ubah, nonaktifkan, jadikan/cabut admin | ✅ | ❌ | ❌ | ❌ |
| Akun superadmin: jadikan/cabut superadmin | ✅ (bukan diri sendiri, bukan superadmin terakhir) | ❌ | ❌ | ❌ |
| **Hapus permanen akun** | ❌ di aplikasi (§3.3) | ❌ | ❌ | ❌ |

## 3. Yang harus dibuat

### 3.1 Satu sumber kewenangan (Gate), bukan `hasRole` tersebar

- Buat satu kelas definisi kewenangan, misalnya `app/Providers/AuthServiceProvider.php` atau `app/Support/Kewenangan.php` yang didaftarkan di provider.
  - Isinya Gate bernama sesuai matriks §2, misalnya `kursus.buat`, `kursus.hapus`, `kursus.kelola-isi` (dengan argumen `Course`), `kursus.atur-harga`, `kategori.kelola`, `keuangan.lihat`, `pengguna.kelola`, `admin.kelola`, `superadmin.kelola`.
  - Untuk kursus, sebaiknya dibuat **`CoursePolicy`** (`update`, `delete`, `manageContent`, `setPricing`), dan **`UserPolicy`** untuk pengelolaan akun.
- **Semua tempat yang diubah di L-13** memakai `Gate::authorize(...)`, `$this->authorize(...)`, atau `@can`, bukan `hasRole` baru.
  - `hasRole` lama yang tidak terkait L-13 boleh tetap, asalkan perilakunya sesuai matriks.
  - Catat sisa `hasRole` di dokumen L-13 untuk dirapikan bertahap.
- **Pakai Gate di kode, bukan tabel permission Spatie** (lihat U1). Tidak perlu halaman admin untuk mengatur izin.
- **Tetap periksa di setiap request Livewire.** Pemeriksaan ada di `hydrate()`/`boot` atau di setiap aksi, bukan hanya di `mount()` atau middleware rute.

### 3.2 Peran Superadmin

- Tambahkan peran **`superadmin`** (guard `web`) lewat **migrasi data** yang idempoten (`Role::firstOrCreate`), bukan hanya seeder, supaya ada di produksi.
- **Superadmin selalu juga memegang peran `admin`.** Dengan begitu semua pemeriksaan `hasRole('admin')` yang sudah ada tetap lolos tanpa diubah, dan hanya kewenangan baru (kelola admin) yang memeriksa `superadmin`.
  - Saat menjadikan superadmin, beri kedua peran. Saat mencabut superadmin, peran admin tetap.
- **Superadmin pertama** ditetapkan lewat perintah artisan yang dijalankan ops, **tanpa UI**:
  - `php artisan pengguna:jadikan-superadmin {email}`, dengan konfirmasi interaktif dan `--force` untuk non-interaktif;
  - mencatat log `user.superadmin_granted` (id pelaku = `console`, id target).
- **Penjaga:**
  - superadmin tidak bisa mencabut peran superadmin miliknya sendiri;
  - superadmin terakhir tidak bisa dicabut atau dinonaktifkan;
  - semua perubahan peran admin/superadmin dicatat di log (id pelaku, id target, peran lama → baru).

### 3.3 Akun: nonaktifkan, bukan hapus

- **Tombol "Hapus" di `UserManager` diganti "Nonaktifkan" / "Aktifkan kembali".**
  - Migrasi aditif: `users.deactivated_at` (nullable timestamp) dan `users.deactivated_by` (nullable FK ke users, `nullOnDelete`).
- **Akun nonaktif:**
  - tidak bisa login, baik kata sandi, magic link, maupun API token;
  - sesi aktifnya diputus (pola `revokeAccessAfterEmailChange` sudah ada di `UserManager`);
  - tidak muncul di pilihan instruktur kursus.
  - **Data tetap utuh:** transaksi, enrollment, sertifikat, nilai, dan kursus miliknya tidak tersentuh, dan sertifikat tetap bisa diverifikasi.
- **Siapa menonaktifkan siapa:**
  - Admin hanya untuk akun peserta dan instruktur;
  - Superadmin untuk semua akun kecuali dirinya sendiri dan superadmin terakhir;
  - tidak ada yang bisa menonaktifkan dirinya sendiri.
- **Hapus permanen dihilangkan dari aplikasi.** `UserManager::delete` dihapus atau dinonaktifkan di server, bukan hanya disembunyikan di tampilan. Penghapusan data pribadi atas permintaan pengguna (bila suatu saat diperlukan) menjadi prosedur terpisah (U5).
- **Validasi peran di `UserManager`:**
  - Admin hanya bisa memilih `student` atau `instructor`;
  - Superadmin bisa memilih `student`, `instructor`, `admin`, dan menjadikan/cabut superadmin;
  - Admin tidak bisa membuka, mengubah, atau menonaktifkan akun admin/superadmin. Tombolnya tidak tampil, dan **server menolak (403)** bila dipaksa.
- **Hapus akun mandiri dari halaman profil (`ProfileController::destroy`, `DELETE /profile`) juga ditutup untuk SEMUA peran, termasuk peserta** (temuan audit #65; masih bagian dari keputusan U4 "akun tidak pernah dihapus permanen").
  - Peserta saat ini masih bisa menghapus akunnya sendiri, dan itu ikut menghapus transaksi, enrollment, sertifikat, dan nilainya.
  - Ganti blok "Danger Zone" dengan teks "Untuk menutup akun, hubungi admin."
  - Server menolak `DELETE /profile` untuk semua peran (403 atau rute dihapus).
  - Test: peserta memanggil `DELETE /profile` dengan kata sandi benar, dan baris `users`, `transactions`, serta `certificates` tetap ada.
- `app/Http/Controllers/Admin/UserController.php` (kode lama, tidak punya rute) **dihapus**, atau diberi komentar bahwa ia mati, supaya tidak dipakai ulang tanpa penjaga.

### 3.4 Kursus: instruktur tidak bisa menghapus; admin hanya bila aman

- **Instruktur:** `CourseManager::delete` ditolak di server (403), dan tombol Hapus tidak tampil.
- **Instruktur tidak bisa membuat kursus baru (U2):** tombol "Buat kursus" tidak tampil, dan `create()`/`store()` tanpa kursus yang sedang diedit ditolak di server. Admin membuat kursus lalu menetapkan instrukturnya.
- **Admin/Superadmin** hanya boleh menghapus kursus yang **belum pernah punya** transaksi (status apa pun) **dan** enrollment **dan** sertifikat.
  - Selain itu ditolak dengan pesan: "Kursus ini sudah punya peserta atau transaksi, sehingga tidak dapat dihapus. Ubah status menjadi Draft untuk menyembunyikannya."
  - Pemeriksaan di server tepat sebelum hapus, di dalam transaksi DB.
- **Kode lama `Admin\CourseController::destroy`** (tidak punya rute) diberi penjaga yang sama, atau dihapus.

### 3.5 Kategori dan menu instruktur

- `CategoryManager`: semua aksi **khusus admin** (`use RequiresAdmin;`). Pindahkan rutenya ke grup `role:admin`.
- **Sidebar instruktur** hanya menampilkan: Dashboard, Kursus saya (beserta kurikulum, Pre/Post-Test, tugas, nilai), dan Pengaturan profil.
  - Menu admin-only tidak tampil untuk instruktur, dan rutenya tetap 403.

### 3.6 Peserta

- Tidak ada perubahan perilaku. Pastikan lewat test bahwa peserta mendapat **403** di setiap rute `/admin/*` dan setiap komponen Livewire admin, termasuk lewat panggilan `/livewire/update` langsung.

### 3.7 Akun instruktur yang dinonaktifkan

- Kursus miliknya **tetap tayang**, dan peserta tetap belajar.
- Admin melihat penanda "instruktur nonaktif" di daftar kursus, dan bisa memindahkan kursus ke instruktur lain lewat kolom instruktur yang sudah ada.

## 4. Batasan

- **Tidak menyentuh kode uang D3** (`CheckoutService::applyGatewayStatus`, `applyOldCodePayment`, `flagDuplicatePayment`, `Transaction::booted`, dan lain-lain), `Enrollment.php`, maupun pengiriman FMS.
- Migrasi hanya **aditif**: kolom `deactivated_*`, plus data peran `superadmin`. **Jangan mengubah FK cascade yang ada** di rilis ini (U6).
- **Jangan mengubah test lama**, kecuali test yang memang mengunci perilaku yang sengaja diubah: hapus akun menjadi nonaktifkan, instruktur menghapus/membuat kursus, instruktur mengelola kategori. Sebutkan satu per satu di PR beserta alasannya.
- Bila pekerjaan terlalu besar untuk satu PR, pecah menjadi:
  - **L-13a:** Gate/Policy, kursus, kategori, sidebar;
  - **L-13b:** superadmin dan nonaktifkan akun.
  - Keduanya harus menutup "BAHAYA" §1 sebelum dirilis.

## 5. Test minimum

1. **Matriks §2 sebagai test berdata** (*data provider*): setiap baris × setiap peran.
   - Rute halaman: 200/403.
   - Aksi Livewire penting lewat `Livewire::test()->call(...)`: diizinkan atau 403.
   - Untuk instruktur, uji kursus miliknya **dan** kursus orang lain.
2. **Kursus:**
   - instruktur menghapus kursus miliknya: 403, kursus tetap ada;
   - admin menghapus kursus yang punya 1 transaksi `expired` atau 1 enrollment: ditolak, data utuh;
   - admin menghapus kursus kosong: berhasil.
3. **Kategori:** instruktur memanggil `CategoryManager::delete` lewat Livewire: 403.
4. **Akun:**
   - admin mencoba menonaktifkan/mengubah admin lain: 403;
   - admin memberi peran `admin` lewat payload palsu: ditolak validasi;
   - superadmin menonaktifkan admin: berhasil;
   - akun nonaktif tidak bisa login (kata sandi, magic link, API);
   - transaksi, enrollment, dan sertifikat akun itu tetap ada.
5. **Superadmin:**
   - perintah artisan menjadikan superadmin, dengan peran admin ikut terpasang;
   - superadmin terakhir tidak bisa dicabut atau dinonaktifkan;
   - superadmin tidak bisa mencabut dirinya sendiri.
6. **Tidak ada hapus permanen:** memanggil aksi hapus akun lama lewat Livewire tidak menghapus baris `users`.
7. **Instruktur nonaktif:** kursusnya tetap tayang, dan peserta tetap bisa membuka kelas.
8. Seluruh suite lulus di MySQL 8, dan GitHub CI hijau.

## 6. Langkah rilis (untuk checklist)

- **Sebelum deploy:** tentukan email superadmin pertama, yaitu akun pemilik.
- **Urutan:** migrasi (kolom nonaktif + peran superadmin) → kode → `php artisan pengguna:jadikan-superadmin <email pemilik>` → `php artisan permission:cache-reset`.
- **Sesudah deploy:**
  - cek daftar akun admin yang ada; admin yang tidak lagi aktif dinonaktifkan oleh superadmin;
  - cek instruktur yang ada; kursus yang dulu mereka buat tetap milik mereka.

## 7. Untuk dikonfirmasi pemilik (default = saran auditor)

| ID | Isi | Default |
|---|---|---|
| **U1** | Kewenangan ditulis di kode (Gate/Policy), bukan diatur lewat tabel permission di halaman admin | **Ya**: lebih aman dan teruji; mengubah kewenangan = PR kecil |
| **U2** | Instruktur **tidak bisa membuat kursus baru**; admin yang membuat dan menetapkan instruktur | **Ya**: katalog, harga, dan kode FMS tetap di tangan admin |
| **U3** | Instruktur tetap boleh menghapus modul, pelajaran, dan soal di kursus miliknya (aturan riwayat/arsip yang ada tetap berlaku) | **Ya** |
| **U4** | Akun tidak pernah dihapus permanen dari aplikasi; diganti **Nonaktifkan** | **Ya**: hapus permanen sekarang ikut menghapus transaksi dan sertifikat |
| **U5** | Permintaan penghapusan data pribadi (bila ada) ditangani lewat prosedur terpisah oleh superadmin/ops | Ya, di luar L-13 |
| **U6** | FK cascade lama (transaksi, enrollment ikut terhapus) tidak diubah di L-13; cukup ditutup jalurnya di aplikasi | Ya; perubahan skema FK menjadi tugas terpisah bila perlu |
| **U7** | Admin boleh mengubah peserta ⇄ instruktur; hanya superadmin yang bisa menjadikan atau mencabut admin | **Ya** |
| **U8** | Superadmin pertama = akun pemilik, ditetapkan ops lewat perintah artisan | **Ya** |

## 8. Keputusan pemilik (24 Des 2026)

Pemilik **menyetujui U1–U8** sesuai default di §7:
- **U4:** akun tidak pernah dihapus permanen, diganti **Nonaktifkan akun** sesuai §3.3. Akun nonaktif tidak bisa login, sesinya diputus, dan tidak muncul di pilihan instruktur. Semua data (transaksi, enrollment, sertifikat, nilai, kursus) tetap utuh. Bisa diaktifkan kembali.
  - Pemilik sempat menimbang istilah "arsipkan" (termasuk menyembunyikan profil dari publik), lalu **kembali ke "Nonaktifkan"**. **Jangan** menambah aturan sembunyi-dari-publik di L-13.
- **U8:** superadmin pertama = **akun pemilik (Fawwaz)**. Emailnya diberikan pemilik langsung ke ops saat deploy, tidak ditulis di repo.

Developer **tidak perlu** menulis `USULAN-KEPUTUSAN-L13.md` untuk butir-butir ini. File itu hanya untuk penyimpangan baru.

## 9. Tambahan untuk L-13b (keputusan pemilik atas audit #65 L-13a, 24 Des 2026)

L-13a (#65) sudah di-merge ke `main` @ `3b9b455`. **L-13a tidak boleh dirilis sebelum L-13b masuk** (N8). L-13b wajib memuat semua butir berikut:

1. **§3.2 Superadmin** dan **§3.3 Nonaktifkan akun**, termasuk menutup hapus permanen di `UserManager` **dan** hapus akun mandiri dari halaman profil untuk semua peran (`DELETE /profile`).
2. **N5: instruktur hanya melihat kelas kursus miliknya, atau kursus yang sudah tayang.**
   - Saat ini `EnforceCourseAccess`, `Classroom\Show`, `LessonDocumentController`, `LessonTaskDownloadController`, dan tempat lain yang memakai `hasRole(['admin','instructor'])` meloloskan **semua** instruktur ke kelas **draf** milik instruktur lain, termasuk mengunduh dokumen dan berkas tugasnya.
   - Ganti dengan Gate/Policy dari L-13a:
     - admin: semua kursus;
     - instruktur: kursus miliknya (status apa pun) atau kursus `published`;
     - peserta: aturan enrollment yang sudah ada.
   - Test: instruktur B membuka kelas draf dan mengunduh dokumen kursus draf milik instruktur A, hasilnya 403.
3. **N6: kategori yang masih dipakai kursus tidak bisa dihapus.**
   - `CategoryManager::delete` ditolak bila ada kursus (status apa pun) dengan kategori itu, dengan pesan: "Kategori ini masih dipakai {n} kursus. Pindahkan kursusnya ke kategori lain dulu."
   - Test: hapus kategori yang dipakai ditolak dan kursus tetap berkategori; hapus kategori kosong berhasil.

Keputusan N1–N4, N7, N9, dan N10 disetujui sesuai saran auditor (`docs/AUDIT-PR65.md` di branch `claude/brave-fermi-b9gfdv`).
