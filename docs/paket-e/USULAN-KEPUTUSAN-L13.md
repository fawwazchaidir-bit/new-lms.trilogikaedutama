# Usulan keputusan L-13 (hal BARU saja)

Keputusan pemilik U1 sampai U8 (instruksi L-13 bagian 7 dan 8) sudah disetujui dan **tidak diulang** di sini. Dokumen ini hanya memuat hal baru yang ditemukan saat mengerjakan **L-13a** dan belum diputuskan. Untuk tiap butir, pelaksana memakai **pilihan bawaan yang paling konservatif**, melanjutkan pekerjaan, dan menuliskannya di sini supaya pemilik bisa membalik keputusan dengan perubahan kecil. Butir untuk L-13b ditambahkan pada paket itu.

Dokumen utama: `docs/paket-e/L13A-GATE-KURSUS-KATEGORI-SIDEBAR.md`.

| ID | Judul | Bawaan yang diterapkan | Cara membalik |
|---|---|---|---|
| N1 | Definisi "aman" hapus kursus diperluas | **Diperluas** dari tiga tabel instruksi ke sepuluh | hapus nama tabel dari `HapusKursusAman::PENGHALANG_TERHUBUNG` |
| N2 | Pemilik kursus wajib masih berperan instruktur di semua komponen kelola-isi | **Ya** | ubah `Kewenangan::pemilikKursus()` (satu baris) |
| N3 | Konten halaman program tetap khusus admin | **Tetap admin** | ganti Gate `kursus.ubah-halaman-program` dan penjaga empat komponen |
| N4 | Hapus akun mandiri (`DELETE /profile`) menembus penjagaan kursus | **Ditolak** bagi admin, instruktur, dan pemilik kursus | hapus pemeriksaan di `ProfileController::destroy` dan Gate `akun.hapus-sendiri` |
| N5 | Pratinjau kelas oleh instruktur untuk kursus orang lain, termasuk draf | **Tidak diubah** | tambah Gate `kursus.pratinjau` dan ganti empat pemeriksaan |
| N6 | Menghapus kategori yang masih dipakai kursus | **Tetap boleh** bagi admin | tambah penghalang di `CategoryManager::delete` |
| N7 | Hapus kursus juga membersihkan `program/{id}/` | **Ya**, usaha terbaik sesudah commit | hapus satu panggilan di `HapusKursusAman::bersihkanBerkas` |
| N8 | Rilis L-13a tanpa L-13b: hapus akun instruktur oleh admin masih menghapus kursusnya | **Jangan rilis sendirian** | tambah penjaga sementara di `UserManager::delete` (lihat N8) |
| N9 | Beda 403 dan 404 pada rute kursus untuk id yang tidak ada | **Diterima**, hanya di rute (aksi Livewire sudah ditutup) | pengikatan rute khusus yang mengubah 404 menjadi 403 bagi non-admin |
| N10 | Halaman 403 berbahasa Indonesia dengan tautan kembali | **Tidak ditambah** | tambah `resources/views/errors/403.blade.php` |

## N1. "Aman" untuk hapus kursus lebih dari tiga tabel

**Instruksi 3.4** mewajibkan penolakan bila ada transaksi (status apa pun), enrollment, atau sertifikat. Tiga tabel itu **tidak cukup** (terukur lewat `information_schema` dan probe di MariaDB dan MySQL 8; ada 15 FK ke `courses`):

- `course_promo_code`: kode promo yang dibatasi satu kursus menjadi berlaku untuk **semua kursus** bila kursusnya terhapus (`courses()->exists()` salah). Diskon melebar tanpa disengaja.
- `bundle_course`: bundel kehilangan anggota diam-diam.
- `course_grades`, `submissions`, `lesson_task_submissions`, `alumni_codes`, `lead_requests`: data peserta/penjualan yang bisa ada **tanpa** enrollment, karena `ManualEnrollment::removeEnrollment` menghapus enrollment tanpa data turunannya.

**Bawaan:** tabel-tabel itu menjadi penghalang dengan pesan kedua ("Kursus ini masih terhubung dengan data lain ..."). **Sengaja bukan penghalang:** `post_test_attempts`, `quiz_attempts`, `lesson_progress`: pratinjau staf membuat baris itu atas nama staf, sehingga kursus yang pernah dicoba admin tidak akan pernah bisa dihapus. Peserta sungguhan selalu punya enrollment atau transaksi yang sudah dihitung. Tes `information_schema` memaksa tabel baru ber-FK ke `courses` diklasifikasi.

## N2. Mantan instruktur kehilangan akses kelola di semua komponen

Aturan L11-U7 (pemilik harus **masih berperan instruktur**) sudah ada di `PreTestManager`. Terukur: 7 dari 9 komponen kursus meloloskan pengguna yang perannya dicabut tetapi masih tercatat `instructor_id`. **Bawaan:** aturan diperluas ke semua komponen lewat `CoursePolicy`. Akibatnya akun yang diturunkan menjadi peserta langsung kehilangan akses kelola kursusnya; admin perlu memindahkan kepemilikan. Tidak ada peringatan UI (ruang L-13b: penanda "instruktur nonaktif atau bukan instruktur" di daftar kursus).

## N3. Konten halaman program tetap khusus admin

Matriks instruksi menandai "halaman program" sebagai terbatas pada kursus sendiri untuk instruktur. Tetapi tes lama E5/E11 (`CourseProgramContentAdminTest`, `CourseProgramFlyerAdminTest`) mengunci instruktur 403 dan komponen tidak tampil bagi instruktur, dan isinya klaim penjualan dan harga (bukan materi kelas). Aturan 2 melarang mengubah tes itu tanpa alasan perilaku yang sengaja diubah. **Bawaan:** tetap admin saja (Gate `kursus.ubah-halaman-program`, komponen `RequiresAdmin`). Bila pemilik ingin instruktur mengelolanya, itu perubahan tes lama yang disengaja dan keputusan terpisah.

## N4. Hapus akun mandiri menembus larangan "instruktur tidak bisa menghapus kursus"

`DELETE /profile` menghapus akun pemakai sendiri secara permanen dan tidak disebut instruksi 3.3. Terukur: instruktur yang menghapus akunnya membuat semua kursus miliknya ikut terhapus (cascade `courses.instructor_id`), sehingga klaim "instruktur tidak bisa menghapus kursus" tidak benar tanpa penjagaan ini. **Bawaan di L-13a:** 403 (Gate `akun.hapus-sendiri`) bagi akun berperan admin atau instruktur dan bagi pemilik kursus, **sebelum** validasi kata sandi dan tanpa efek samping. Peserta tidak berubah (instruksi 3.6) sampai L-13b mengganti hapus permanen dengan Nonaktifkan (U4). **Catatan:** hapus akun mandiri peserta masih menghapus transaksi, enrollment, dan sertifikatnya sampai L-13b; jangan merilis L-13a sendirian sebagai penutup bahaya akun.

## N5. Pratinjau kelas lintas kursus oleh instruktur

`Classroom\Show`, `LessonDocumentController`, `LessonTaskDownloadController`, dan `EnforceCourseAccess` meloloskan admin atau instruktur **mana pun** untuk semua kursus, termasuk draf instruktur lain. Itu pratinjau, bukan "mengelola" isi kursus (yang dibatasi matriks), dan mengubahnya mengubah perilaku pratinjau staf serta menyentuh jalur belajar di luar lingkup L-13a. **Bawaan:** tidak diubah, dicatat sebagai sisa `hasRole`. **Keputusan pemilik bila ingin dibatasi:** Gate `kursus.pratinjau` (admin, pemilik).

**Ditegaskan sesudah tinjauan (terukur, HTTP 200):** celah ini lebih dari pratinjau layar. Instruktur LAIN dapat membuka kelas kursus DRAF milik instruktur lain dan mengunduh dokumen pelajaran (`/lesson-document/{lesson}`) dan berkas tugas (`/lesson-task-download/{lesson}`) kursus itu dari disk privat. Matriks memberi instruktur hak atas kurikulum dan isi hanya untuk kursus **miliknya**, jadi ini celah baca lintas instruktur atas isi komersial. Yang sudah tertutup: jawaban peserta (`/submissions/{id}/download`) 403 bagi instruktur lain, dan semua sisi **mengelola** (kurikulum, ubah, nilai, soal) 403. Perbaikan menyentuh jalur belajar (`Classroom\Show`, `EnforceCourseAccess`, dua controller unduhan) dan tes pratinjau staf, di luar lingkup L-13a; **disarankan diputuskan pemilik sebelum rilis** dan dikerjakan di L-13b atau paket tersendiri.

## N6. Kategori yang masih dipakai kursus tetap boleh dihapus admin

Di luar permintaan instruksi. Data tidak hilang (terukur): FK `courses.category_id` `SET NULL`, kursus tetap ada, dan tampilan memakai `category->name ?? '-'`. **Bawaan:** tidak ditambah penjagaan; perilakunya didokumentasikan dan dikunci tes (`KategoriAdminSajaTest`). Pemilik dapat memutuskan penjagaan terpisah (tolak hapus bila dipakai).

## N7. Pembersihan berkas `program/{id}/` saat kursus dihapus

Kode lama hanya menghapus thumbnail, dan sebelum baris terhapus (bila hapus gagal, berkas sudah hilang), dan meninggalkan flyer WebP serta gambar konten di `program/{id}/`. **Bawaan:** sesudah commit, usaha terbaik: thumbnail (jalur dari baris DB) dan `program/{id}/` (jalur dibentuk dari id bilangan bulat, bukan input klien); galat pembersihan dicatat di log dan tidak menggagalkan hapus. Risiko rendah karena id kursus tidak dipakai ulang.

## N8. Rilis bertahap: hapus akun instruktur oleh admin masih menghapus kursus beserta transaksinya

L-13a tidak menyentuh `UserManager` (milik L-13b). Terukur di salinan HEAD (MariaDB dan MySQL 8): admin memanggil `UserManager::delete` atas instruktur yang punya kursus dengan 1 enrollment dan 1 transaksi `paid`; kursus hilang dan transaksi tersisa 0 (cascade `courses.instructor_id`), tanpa melewati `HapusKursusAman`. Itu persis "BAHAYA" butir 2 instruksi bagian 1. **Bawaan:** tidak ada perubahan kode; dokumen rilis menyatakan terang-terangan **jangan merilis L-13a sendirian**. **Bila pemilik tetap menghendaki rilis bertahap:** tambahkan penjaga sementara di `UserManager::delete` yang menolak akun yang memiliki kursus, transaksi, enrollment, atau sertifikat (pesan resmi, tanpa efek samping), dibuang saat L-13b mengganti hapus dengan Nonaktifkan. Hapus akun mandiri peserta (`DELETE /profile`) dan hapus akun peserta oleh admin tetap permanen berantai sampai L-13b.

## N9. Beda 403 dan 404 pada rute kursus

Pengikatan model rute (`{course}`) berjalan sebelum middleware `can:`: instruktur mendapat 404 untuk id kursus yang tidak ada dan 403 untuk kursus orang lain yang ada, pada rute edit, kurikulum, Pre/Post-Test, nilai, dan tugas. Id kursus berurutan dan kursus terbit memang publik; yang terbuka hanya keberadaan id kursus draf (bukan isinya). **Bawaan:** diterima untuk rute; aksi Livewire (`edit`, `delete`, `toggleStatus`, `viewStudents`) sudah ditutup (id tak ada = 403 bagi non-admin). **Cara menutup:** pengikatan rute khusus untuk grup kursus admin yang mengubah 404 menjadi 403 bagi pengguna yang tidak berwenang atas semua kursus.

## N10. Halaman 403 polos

Rute dan aksi yang ditolak memakai halaman 403 bawaan framework (berbahasa Inggris, tanpa tautan kembali). Instruktur yang menyimpan penanda `/admin/categories` kini mendarat di sana. **Bawaan:** tidak ditambah, karena `resources/views/errors/403.blade.php` berlaku untuk **semua** respons 403 aplikasi (bukan hanya panel) dan akan menimpa pesan khusus yang sudah ada. Perlu keputusan tampilan tersendiri.
