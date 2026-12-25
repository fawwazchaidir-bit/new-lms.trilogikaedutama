# L-13a: kewenangan satu sumber (Gate/Policy), kursus, kategori, dan sidebar per peran

Instruksi: `docs/INSTRUKSI-DEV-L13-PERAN-DAN-KEWENANGAN.md` (di cabang kerangka L-13; keputusan pemilik U1 sampai U8 sudah disetujui dan tidak diulang di sini). Instruksi bagian 4 mengizinkan pekerjaan dipecah. Paket ini **hanya L-13a**: Gate/Policy, kursus, kategori, sidebar/menu, serta uji matriks untuk baris yang tidak menyangkut akun. **L-13b** (peran superadmin, perintah artisan, nonaktifkan akun, `UserManager`/`UserController`/`UserPolicy`, instruktur nonaktif, login akun nonaktif) dikerjakan sesudahnya di atas branch ini. Tanpa migrasi, tanpa perubahan kode uang D3, `Enrollment.php`, maupun FMS.

> **Rilis: jangan merilis L-13a sendirian.** Instruksi mewajibkan L-13a dan L-13b sama-sama menutup "BAHAYA" instruksi bagian 1 sebelum dirilis. L-13a menutup jalur hapus **kursus** lewat panel (`CourseManager::delete`) dan jalur hapus akun mandiri bagi staf (usulan N4). **Tiga jalur hapus permanen berantai masih terbuka sampai L-13b** (terukur di MariaDB dan MySQL 8; FK cascade sengaja tidak diubah, U6):
>
> 1. **Admin menghapus akun INSTRUKTUR** (`UserManager::delete`, tidak diubah): semua kursus milik instruktur itu ikut terhapus (`courses.instructor_id` cascade) beserta transaksi, enrollment, sertifikat, dan nilainya, tanpa melewati `HapusKursusAman`. Diukur: kursus dengan 1 enrollment dan 1 transaksi `paid` hilang seluruhnya, transaksi tersisa 0. Inilah persis "BAHAYA" butir 2 instruksi bagian 1 dan tidak tertutup oleh L-13a.
> 2. **Admin menghapus akun PESERTA** (`UserManager::delete`): transaksi, enrollment, dan sertifikatnya ikut terhapus.
> 3. **Peserta menghapus akunnya sendiri** (`DELETE /profile`): sama.
>
> Klaim "instruktur dan admin tidak bisa menghapus kursus" baru utuh sesudah L-13b. Bila pemilik tetap ingin rilis bertahap, lihat usulan N8 (penjaga sementara di `UserManager::delete`).

> **Status (diperbarui oleh L-13b): ketiga jalur di atas SUDAH DITUTUP di branch L-13b.** `UserManager::delete` menjadi penolak tanpa efek (usulan N20), `DELETE /profile` menjawab 403 untuk semua peran (N12), dan `Admin\UserController` beserta view yatimnya dihapus; hapus akun diganti Nonaktifkan (U4). Branch L-13b dibuat dari ujung branch L-13a dan memuat seluruh isinya, jadi **merilis L-13b adalah merilis L-13a dan L-13b bersama**; penjaga sementara usulan N8 tidak perlu dibuat (N8 ditutup). Tiga butir di atas dan usulan N8 dipertahankan sebagai sejarah L-13a. Lihat `docs/paket-e/L13B-SUPERADMIN-NONAKTIFKAN-AKUN.md`.

## 1. Ringkasan

1. **Satu sumber kewenangan.** `App\Support\Kewenangan` (nama Gate, helper peran, pendaftaran) dan `App\Policies\CoursePolicy` (logika per kursus). Didaftarkan satu baris di `AppServiceProvider::boot()`. `hasRole` hanya dipanggil di satu fungsi (`Kewenangan::punyaPeran`).
2. **Tiga penjaga komponen Livewire**, semuanya berjalan di **setiap permintaan** (muat awal dan `/livewire/update`): `RequiresAdmin`, `MewajibkanGate`, `MengotorisasiKursus`. Satu tes struktur mewajibkan setiap komponen `App\Livewire\Admin` memakai salah satunya.
3. **Kursus:** instruktur tidak bisa membuat maupun menghapus kursus (403 di server, tombol disembunyikan). Admin menghapus hanya bila aman (`HapusKursusAman`, transaksi DB, pesan resmi). Kepemilikan kursus diperiksa di semua komponen kelola-isi di setiap permintaan.
4. **Kategori:** admin saja, dari rute sampai komponen (`CategoryManager` sebelumnya tanpa pemeriksaan apa pun).
5. **Sidebar:** instruktur hanya melihat Dashboard, Kursus Saya, dan Pengaturan Profil; menu admin-only tidak dirender dan rutenya 403.
6. **Peserta:** tidak berubah, 403 di semua rute `/admin/*` dan semua komponen admin, termasuk lewat `/livewire/update` langsung.
7. **Tes:** 407 tes baru (`tests/Feature/Kewenangan`: 383 awal + 24 dari tinjauan, bagian 17), tiga berkas tes lama diubah minimal (bagian 10).

## 2. Masalah terukur sebelum perubahan (`main` b71c335)

Diukur di salinan `main` dengan probe sekali pakai (bukan bagian repo), di MariaDB 10.11 dan MySQL 8.0.46:

| Temuan | Hasil terukur |
|---|---|
| Instruktur menghapus kursus miliknya lewat `CourseManager::delete` | HTTP 200, kursus hilang. Terhapus berantai 16 jenis baris: kursus, modul, pelajaran, soal, opsi, Post/Pre-Test, percobaan, progres, enrollment, transaksi, kode transaksi, sertifikat, nilai, dan pivot promo |
| Kode promo yang dibatasi satu kursus, kursusnya dihapus | Promo menjadi berlaku untuk **semua kursus** (`courses()->exists()` salah), diskon melebar tanpa disengaja |
| Instruktur membuat kursus / menghapus dan membuat kategori | Berhasil (juga di Chromium: tombolnya ada dan bekerja) |
| `CategoryManager` tanpa `hydrate()` / pemeriksaan | Peserta memegang snapshot menghapus kategori lewat `/livewire/update` NYATA: HTTP 200, baris hilang |
| `CourseGradeViewer` hanya memeriksa di `mount()` | Instruktur lain pemegang snapshot memanggil `recalculateAll` (200) |
| `Dashboard` tanpa pemeriksaan | Peserta pemegang snapshot mendapat tampilan admin termasuk pendapatan |
| Mantan instruktur (peran dicabut, `instructor_id` tetap) | 7 dari 9 komponen kursus meloloskannya |
| `DELETE /profile` (hapus akun mandiri) | Instruktur yang menghapus akunnya membuat semua kursus miliknya ikut hilang (cascade `courses.instructor_id`) |
| Sidebar instruktur | Dashboard, Courses, **Categories**; tanpa tautan profil |

## 3. Matriks yang diterapkan

Ya = boleh. Pemilik = instruktur yang masih berperan instruktur dan tercatat sebagai `instructor_id` (usulan N2). **Kolom Superadmin dilengkapi di L-13b:** superadmin selalu juga memegang peran `admin` (instruksi 3.2), sehingga seluruh tes L-13a memakai aktor `admin` untuk kolom itu.

| Baris matriks (instruksi bagian 2) | Admin | Pemilik | Instruktur lain | Peserta | Gate |
|---|---|---|---|---|---|
| Belajar, membeli, sertifikat, profil sendiri | ya | ya | ya | ya | (tidak berubah, diuji regresi) |
| Masuk panel admin | ya | ya (menu terbatas) | ya (menu terbatas) | tidak | `panel.masuk` |
| Daftar kursus di panel | semua | miliknya | miliknya (daftar kosong bila tak punya) | tidak | `kursus.lihat-daftar`, `kursus.lihat-semua` |
| **Membuat kursus** | ya | tidak | tidak | tidak | `kursus.buat` |
| Ubah info kursus | ya | ya | tidak | tidak | `kursus.ubah-info` |
| Usul harga (selama draf) | ya | ya | tidak | tidak | `kursus.usul-harga` |
| Harga final, lama akses, kode FMS, status tayang, instruktur kursus, batas percobaan BNSP | ya | tidak | tidak | tidak | `kursus.atur-harga` |
| **Hapus kursus** | ya, hanya bila aman | tidak | tidak | tidak | `kursus.hapus` + `HapusKursusAman` |
| Kurikulum, kuis, Pre/Post-Test, arsip soal, hapus modul/pelajaran/soal | ya | ya | tidak | tidak | `kursus.kelola-isi` |
| Nilai tugas, nilai, daftar peserta | ya | ya | tidak | tidak | `kursus.nilai-peserta` |
| Kategori | ya | tidak | tidak | tidak | `kategori.kelola` |
| Transaksi, ekspor, outbox FMS | ya | tidak | tidak | tidak | `keuangan.lihat` |
| Promo, enrollment manual, kode alumni, In-House, pusat bantuan | ya | tidak | tidak | tidak | `promo.kelola`, `enrollment.kelola`, `kode-alumni.lihat`, `inhouse.kelola`, `pusat-bantuan.kelola` |
| Pendapatan di dasbor | ya | tidak | tidak | tidak | `keuangan.lihat` |
| Konten halaman program (FAQ, testimoni, profil fasilitator, flyer) | ya | tidak | tidak | tidak | `kursus.ubah-halaman-program` (usulan N3) |
| Menu pengguna (rute dan logika akun: L-13b) | ya | tidak | tidak | tidak | `pengguna.kelola` |
| Hapus akun mandiri | tidak (403) | tidak (403) | tidak (403) | ya sampai L-13b **[L-13b: tidak (403) untuk semua peran; Gate `akun.hapus-sendiri` dihapus, usulan N12]** | `akun.hapus-sendiri` (usulan N4) **[dihapus di L-13b]** |

Baris akun (buat/ubah/nonaktifkan akun peserta, instruktur, admin, superadmin; hapus permanen) adalah L-13b **[diterapkan di L-13b; lihat L13B-SUPERADMIN-NONAKTIFKAN-AKUN.md bagian 3, dan kolom Superadmin dibuktikan lewat tujuh kelas tes L-13a yang dijalankan ulang dengan aktor admin = superadmin]**.

## 4. Nama Gate dan Policy

Konvensi: Bahasa Indonesia, huruf kecil, `{objek}.{kata-kerja}` dengan tanda hubung bila perlu. Semua pemeriksaan di rute (`can:`), komponen (`Gate::authorize`), controller, dan tampilan (`@can`) memakai nama ini. Gate yang berargumen kursus didelegasikan ke `CoursePolicy` (satu logika, dua pintu: `Gate::allows('kursus.hapus', $kursus)` dan `$user->can('delete', $kursus)` memberi jawaban yang sama, dikunci tes).

| Gate | Pemegang | Keterangan |
|---|---|---|
| `panel.masuk`, `kursus.lihat-daftar` | admin, instruktur | tanpa model |
| `kursus.lihat-semua`, `kursus.buat`, `kategori.kelola`, `keuangan.lihat`, `promo.kelola`, `enrollment.kelola`, `kode-alumni.lihat`, `inhouse.kelola`, `pusat-bantuan.kelola`, `pengguna.kelola`, `kursus.ubah-halaman-program` | admin | tanpa model, satu baris per Gate di `Kewenangan::GATE_KHUSUS_ADMIN` (`kursus.buat` di `CoursePolicy::GATE`) |
| `akun.hapus-sendiri` | bukan staf panel dan bukan pemilik kursus | usulan N4; **DIHAPUS di L-13b** (DELETE /profile 403 untuk semua peran, usulan N12). Gate akun L-13b: `akun.*`, `admin.kelola`, `superadmin.kelola` |
| `kursus.ubah-info` (`update`), `kursus.kelola-isi` (`manageContent`), `kursus.nilai-peserta` (`grade`) | admin, pemilik | berargumen `Course` |
| `kursus.usul-harga` (`proposePrice`) | admin; pemilik selama kursus belum terbit | berargumen `Course` |
| `kursus.atur-harga` (`setPricing`), `kursus.hapus` (`delete`) | admin | argumen `Course` opsional |

Catatan nama: `kursus.atur-harga` mencakup seluruh keputusan komersial admin (harga final, status tayang, instruktur kursus, lama akses, kode FMS, blok sertifikasi, e-learning mandiri, dan batas percobaan Post-Test BNSP). Nama mengikuti contoh instruksi 3.1; alternatif yang lebih tepat adalah `kursus.atur-komersial` (ganti nama = satu baris di `CoursePolicy::GATE` dan pemakainya).

**Larangan:** jangan membuat Permission Spatie bernama sama dengan Gate. `spatie/laravel-permission` memasang `Gate::before` yang mencari Permission bernama sama dan akan **mengalahkan** Gate kita (dibuktikan di `PenjagaStrukturKewenanganTest`). Tabel permission tetap kosong (U1).

## 5. Rute

| Rute | Penjaga rute | Catatan |
|---|---|---|
| `admin.dashboard`, grup `admin/*` bersama | `can:panel.masuk` | menggantikan `role:admin\|instructor` |
| `admin.courses.curriculum`, `.pre-test`, `.post-test` | `can:kursus.kelola-isi,course` | |
| `admin.courses.edit` | `can:kursus.ubah-info,course` | `CourseController::edit` memeriksa lagi |
| `admin.courses.submissions`, `.grades` | `can:kursus.nilai-peserta,course` | |
| `admin.lessons.questions` | (`panel.masuk`) | dijaga komponen `QuestionManager` lewat kursus pelajaran |
| `admin.categories.index` | grup `role:admin` + `can:kategori.kelola` | **dipindah** dari grup admin\|instruktur |
| `users`, `enrollments`, `alumni-codes`, `promo-codes`, `help.*`, `transactions` (+ekspor), `fms-outbox*`, `inhouse-requests` (+ekspor) | grup `role:admin` | tidak berubah |

**Beda 403 dan 404 pada rute (diterima, usulan N9):** pengikatan model rute (`{course}`) berjalan sebelum `can:`, sehingga instruktur yang membuka `/admin/courses/{id}/edit` (atau kurikulum, Pre/Post-Test, nilai, tugas) mendapat 404 untuk id yang tidak ada dan 403 untuk kursus orang lain yang ada. Di aksi Livewire beda itu **sudah ditutup** (bagian 6). Di rute dibiarkan: dampaknya hanya keberadaan id (bukan isi), kursus terbit memang publik, dan menutupnya butuh pengikatan rute khusus untuk semua rute kursus admin.

Middleware `can:` ikut diterapkan ulang Livewire di `/livewire/update` (daftar middleware persisten bawaan memuat `Authorize`), `role:` tidak. Karena itu lapis komponen tetap wajib dan tidak boleh dicopot (diukur: masing-masing lapis cukup menahan replay snapshot, tetapi tergantung versi Livewire 3.7.3).

## 6. Komponen Livewire dan pemeriksaannya

Semua di setiap permintaan (`boot` / `hydrate`), bukan hanya `mount()` atau middleware rute. `#[Locked]` pada properti penentu (kursus, `categoryId`, `courseId`).

| Komponen | Penjaga | Gate |
|---|---|---|
| `CourseManager` | `MewajibkanGate` + per aksi | `kursus.lihat-daftar`; `create`/`store(baru)`: `kursus.buat`; `store(ubah)`/`edit`: `kursus.ubah-info`; `toggleStatus`: `kursus.atur-harga`; `delete`: `kursus.hapus`; `viewStudents`: `kursus.nilai-peserta`. Aksi berid (`edit`, `delete`, `toggleStatus`, `viewStudents`) mencari kursus lewat `kursusDariId()` (id hanya kunci pencarian; larik atau teks yang bukan id dianggap tidak ada); **id tak ada = 403 bagi instruktur (sama dengan kursus orang lain, tidak ada oracle id) dan toast "Kursus tidak ditemukan" bagi admin (bukan 404)** |
| `CourseEdit` | `MengotorisasiKursus` | `kursus.ubah-info`; kolom admin `kursus.atur-harga`; harga `kursus.usul-harga` |
| `CourseCurriculum`, `PreTestManager`, `PostTestManager`, `QuestionManager` | `MengotorisasiKursus` | `kursus.kelola-isi` (batas percobaan Post-Test: `kursus.atur-harga`); `QuestionManager` lewat kursus pelajaran |
| `SubmissionManager`, `LessonSubmissionManager`, `CourseGradeViewer` | `MengotorisasiKursus` | `kursus.nilai-peserta` (`CourseGradeViewer` sebelumnya hanya `mount`) |
| `CategoryManager` | `MewajibkanGate` | `kategori.kelola`; `categoryId` terkunci; id tak ada = 404 |
| `Dashboard` | `MewajibkanGate` | `panel.masuk`; cakupan `kursus.lihat-semua`; pendapatan `keuangan.lihat` |
| 16 komponen admin-only: `UserManager`, `ManualEnrollment`, `AlumniCodeChecker`, `PromoCodeManager`, `TransactionManager`, `FmsOutbox`, `FmsOutboxDetail`, `InhouseRequestManager`, `BundleManager`, `CourseProgramContent`, `CourseFaqManager`, `CourseTestimonialManager`, `CourseInstructorProfile`, `HelpCenter\CategoryManager`, `HelpCenter\ArticleManager`, `NotificationSettings` | `RequiresAdmin` | peran admin lewat `Kewenangan::admin()` (`NotificationSettings` tidak dirutekan; penjaga ditambah supaya tidak ada komponen admin tanpa penjaga) |

Pola `MengotorisasiKursus`: `mount()` memanggil `otorisasiKursus()` sesudah kursus ditetapkan; hook `hydrateMengotorisasiKursus()` dipanggil Livewire di setiap permintaan lanjutan sesudah properti dimuat ulang dari database (`instructor_id` segar). `QuestionManager` menimpa `kursusDiotorisasi()`. Delapan salinan `hydrate()`/`mount()` buatan tangan yang berbeda-beda diganti satu aturan.

`CourseEdit::$course` **tidak** diberi `#[Locked]`: tes lama `AdminThumbnailTamperCourseEditTest` mengunci pesan Livewire "Can't set model properties directly" untuk penulisan atribut model dari klien. Penulisan itu sudah ditolak Livewire dan id model tidak bisa dialihkan; tes lama tidak diubah.

## 7. Hapus kursus aman (`App\Support\HapusKursusAman`)

Urutan: transaksi DB, baris kursus dikunci (`FOR UPDATE`), penghalang dihitung, lalu hapus. Pembeli yang transaksinya sedang berjalan memegang kunci bersama pada baris kursus lewat FK, sehingga hitungan dibaca sesudah ia selesai; pembeli yang tiba sesudah kunci ini gagal di FK, bukan menghilangkan datanya diam-diam. Berkas dihapus **sesudah** commit, dari jalur yang dibentuk server (kolom `thumbnail` dari baris DB, dan `program/{id}/` dari id bilangan bulat; usulan N7).

Penolakan memberi pesan lewat toast galat (`x-admin.toast` yang sudah ada), tanpa angka, nama, atau id, dan tanpa efek samping pada data:

| Penghalang | Pesan |
|---|---|
| `transactions` (status apa pun), `enrollments` (status apa pun), `certificates` (instruksi 3.4) | "Kursus ini sudah punya peserta atau transaksi, sehingga tidak dapat dihapus. Ubah status menjadi Draft untuk menyembunyikannya." |
| `course_grades`, `submissions`, `lesson_task_submissions`, `alumni_codes`, `lead_requests`, `course_promo_code`, `bundle_course` (usulan N1) | "Kursus ini masih terhubung dengan data lain (kode promo, bundel, nilai, tugas, kode alumni, atau permintaan kabari-saya), sehingga tidak dapat dihapus. Ubah status menjadi Draft untuk menyembunyikannya." |

Tabel dengan FK ke `courses` (15, identik di MariaDB dan MySQL 8) dan perlakuannya:

| Perlakuan | Tabel |
|---|---|
| Penghalang | `transactions`, `enrollments`, `certificates`, `course_grades`, `submissions`, `alumni_codes`, `lead_requests`, `course_promo_code`, `bundle_course` (+ `lesson_task_submissions` lewat pelajaran) |
| Isi kursus, ikut terhapus | `course_modules` (berantai ke pelajaran, soal, opsi, progres), `post_tests` (berantai ke soal, opsi, kuota, percobaan), `course_faqs`, `course_testimonials`, `course_slug_redirects` |
| Tidak ikut terhapus (FK `SET NULL`) | `inhouse_requests` |

Percobaan Post-Test, percobaan kuis, dan progres atas nama **staf** (pratinjau) sengaja bukan penghalang: kursus yang pernah dicoba admin tidak akan pernah bisa dihapus bila itu penghalang. Peserta sungguhan selalu punya enrollment atau transaksi.

`HapusKursusAmanTest::test_setiap_tabel_dengan_fk_ke_courses_terklasifikasi` memindai `information_schema`: tabel baru yang ber-FK ke `courses` memutus tes sampai diklasifikasi (`PENGHALANG_PESERTA`, `PENGHALANG_TERHUBUNG`, `ISI_KURSUS`, `DIABAIKAN`).

`Admin\CourseController`: enam metode mati (`index`, `create`, `store`, `show`, `update`, `destroy`; tanpa rute, `store`/`update` memakai `$request->all()`) **dihapus**, hanya `edit` yang tersisa dan memakai Gate. Dua view yatim (`resources/views/admin/courses/index.blade.php`, `create.blade.php`) merujuk rute yang tidak ada dan dibiarkan (tidak pernah dirender).

## 8. Kategori

`CategoryManager` memakai `MewajibkanGate` (`kategori.kelola`) sehingga `create`, `store`, `edit`, `delete`, dan `render` ditolak 403 bagi instruktur, peserta, tamu, dan pemegang snapshot. Instruksi 3.5 menyebut `use RequiresAdmin`; hasilnya identik (peran admin), tetapi `MewajibkanGate` memakai nama Gate yang sama dengan rute dan sidebar. Menghapus kategori yang masih dipakai kursus tidak ditolak (usulan N6): kursus tetap ada dengan `category_id` NULL. **[Usang, DITUTUP di L-13b: pemilik memutuskan N6; kategori yang masih dipakai kursus berstatus apa pun kini DITOLAK dengan toast "Kategori ini masih dipakai {n} kursus. Pindahkan kursusnya ke kategori lain dulu." lewat `App\Support\HapusKategoriAman`; lihat `docs/paket-e/L13B-SUPERADMIN-NONAKTIFKAN-AKUN.md` bagian 19. Teks di atas dibiarkan sebagai sejarah L-13a.]** Instruktur tetap bisa **memilih** kategori di form kursus (daftar kategori dibaca di komponen kursus, bukan lewat `CategoryManager`).

## 9. Sidebar, dasbor, dan daftar kursus

| Item sidebar | Gate | Admin | Instruktur |
|---|---|---|---|
| Dashboard | (rute `panel.masuk`) | ya | ya |
| Courses / **Kursus Saya** | `kursus.lihat-daftar` (label menurut `kursus.lihat-semua`) | ya | ya |
| Categories | `kategori.kelola` | ya | tidak |
| Promo Codes | `promo.kelola` | ya | tidak |
| Pembayaran, Outbox FMS | `keuangan.lihat` | ya | tidak |
| Permintaan In-House | `inhouse.kelola` | ya | tidak |
| Enrollment | `enrollment.kelola` | ya | tidak |
| Kode Alumni | `kode-alumni.lihat` | ya | tidak |
| Users | `pengguna.kelola` | ya | tidak |
| Settings > Help Center | `pusat-bantuan.kelola` | ya | tidak |
| **Pengaturan Profil** (baru, `data-nav-profil`) | semua peran panel | ya | ya |

Penanda `data-nav-fms-outbox` dan `data-nav-inhouse` (dikunci tes lama) dipertahankan dan hanya muncul bagi admin. Dasbor: "Tambah Kursus Baru" (`kursus.buat`), "Kelola Kategori" (`kategori.kelola`), "Kelola Pengguna" (`pengguna.kelola`), kartu "Total Pemasukan" (`keuangan.lihat`); instruktur mendapat "Kelola Kursus Saya". Daftar kursus: tombol Tambah (`kursus.buat`), Hapus (`kursus.hapus`), dan tombol status (`kursus.atur-harga`) hanya bagi admin; instruktur tanpa kursus melihat "Belum ada kursus yang ditugaskan kepada Anda. Hubungi admin." Tampilan hanya mengikuti Gate; **pemeriksaan server tetap yang menentukan**.

Perbaikan tinjauan (bagian 17) pada tampilan: halaman profil staf dan pemilik kursus tidak lagi memuat tombol/modal "Hapus Akun" melainkan catatan "Akun ini tidak dapat dihapus sendiri. Hubungi admin bila akun perlu ditutup." (`@can('akun.hapus-sendiri')`, Gate yang sama dengan server); tautan "Pengaturan lengkap" di daftar kursus dan modal tidak menjanjikan masa akses, e-learning, sertifikasi, dan konten program kepada instruktur; konfirmasi hapus kursus dan kategori berbahasa Indonesia. Diperiksa lewat tes tampilan (HTML nyata) dan **Chromium (1366x768, MariaDB sementara, aset CDN luar dipalsukan, 0 galat dan 0 peringatan konsol)**:

| Pemeriksaan | Hasil |
|---|---|
| Profil instruktur dan admin | 0 "Hapus Akun Saya", 0 "Hapus Akun Permanen", 1 catatan "Akun ini tidak dapat dihapus sendiri. Hubungi admin bila akun perlu ditutup." (tampil rapi di kolom kanan) |
| Profil peserta | 1 tombol "Hapus Akun Saya", modal "Hapus Akun Permanen" terbuka (Alpine utuh) |
| Daftar kursus instruktur | tooltip gir "Pengaturan lengkap (deskripsi, thumbnail, usulan harga, dan tugas)", 0 tombol Tambah, 0 Hapus; catatan modal Edit "Deskripsi lengkap, thumbnail, usulan harga, dan tugas ..." |
| Daftar kursus admin | tooltip gir lama (masa akses, e-learning, sertifikasi, konten program) dan catatan modal lama tetap |
| Admin menghapus kursus kosong | flash "Kursus berhasil dihapus." |
| Tab kedua menghapus kursus yang sama (daftar usang) | toast galat "Kursus tidak ditemukan. Mungkin sudah dihapus; muat ulang halaman." tanpa modal galat Livewire |

Tangkapan layar di luar repo. Server uji memakai router PHP sendiri (`php -S` tanpa router menjawab 404 untuk `/livewire/livewire.min.js`).

**Kelas Tailwind baru: tidak ada.** Markup memakai kelas item sidebar, aksi cepat, dan toast yang sudah ada; diperiksa satu per satu terhadap `public/build/assets/*.css`. `public/build` tidak perlu dibangun ulang.

### Verifikasi Chromium (1366x768 dan 390x844, DB MariaDB sementara, data contoh)

| Pemeriksaan | Hasil |
|---|---|
| Sidebar instruktur | Dashboard, Kursus Saya, Pengaturan Profil (3 tautan, 0 tombol); item profil tersorot di halaman profil |
| Sidebar admin | 13 tautan (12 lama + Pengaturan Profil), grup Settings dan Help Center utuh |
| Dasbor instruktur | tanpa "Total Pemasukan"; Aksi Cepat hanya "Kelola Kursus Saya" |
| Dasbor admin | "Total Pemasukan", Tambah Kursus Baru, Kelola Kategori, Kelola Pengguna |
| Daftar kursus instruktur | 0 tombol Tambah, 0 Hapus, 0 tombol status; hanya kursus miliknya |
| Daftar kursus admin | 1 Tambah, 3 Hapus, 3 tombol status (semua kursus) |
| Rute instruktur | kategori, users, transaksi, promo, enrollment, outbox FMS, In-House: 403; kursus orang lain (kurikulum, ubah): 403; kursus sendiri (kurikulum, ubah, nilai): 200 |
| Admin menghapus kursus berpeserta | toast galat dengan pesan resmi persis, kursus tetap ada |
| Admin menghapus kursus kosong | berhasil (flash "Course Deleted Successfully." saat itu; kini "Kursus berhasil dihapus."), baris hilang |
| Layar 390 px | sidebar instruktur yang dibuka lewat tombol menu: 3 tautan |
| Konsol | 0 galat dan 0 peringatan di semua halaman yang dibuka sah. Satu pesan "Failed to load resource: 403" muncul hanya karena skrip uji sengaja membuka `/admin/categories` sebagai instruktur |

Bukti tangkapan layar disimpan di luar repo (tanpa gambar baru di repo): `ui-sesudah-dasbor-instruktur.png`, `ui-sesudah-kursus-instruktur.png`, `ui-sesudah-admin-hapus-ditolak.png`, dan lainnya di folder probe pelaksana.

## 10. Tes lama yang diubah (diminta aturan 2, didaftar satu per satu)

Satu-satunya perilaku lama yang dikunci tes dan sengaja diubah adalah **instruktur membuat kursus** (U2). Tidak ada tes lama yang mengunci "instruktur menghapus kursus" atau "instruktur mengelola kategori" (tidak ada pemanggilan `delete` ke `CourseManager`/`CategoryManager` di `tests/`). `git diff --name-status origin/main...HEAD -- tests` = tiga `M` di bawah, selebihnya `A`. Semua perubahan minimal dan **tidak melemah**: aktor diganti admin (yang berwenang membuat kursus) atau asersi diganti yang setara atau lebih ketat.

| Tes lama | Alasan | Perubahan |
|---|---|---|
| `AdminUploadGuardsTest::test_kursus_baru_instruktur_dipaksa_draf_dan_milik_sendiri` | mengunci instruktur membuat kursus (draf, milik sendiri) | diganti **lebih ketat**, nama baru `test_instruktur_tidak_bisa_membuat_kursus_baru`: `create()` dan `store()` oleh instruktur 403, jumlah kursus tetap, tidak ada berkas baru di disk (varian admin dicakup `AdminThumbnailTamperTest::test_admin_membuat_kursus_dengan_thumbnail`) |
| `AdminUploadGuardsTest::test_course_manager_create_sesudah_edit_membuat_baris_baru_bukan_menimpa` | aktor instruktur memanggil `create` | aktor admin + `set('instructor_id', $a->id)`; asersi (kursus lama tidak tertimpa, jumlah 2) tidak berubah |
| `AdminUploadGuardsTest::test_course_manager_edit_mengisi_pratinjau_dan_id_kanonik_lalu_dikosongkan` | alur edit lalu `create` hanya mungkin bagi admin | aktor admin; semua asersi tidak berubah |
| `AdminThumbnailTamperTest::test_membuat_kursus_baru_dengan_existing_thumbnail_yang_dimanipulasi_tidak_menghapus_apa_pun` (2 dataset: terkunci dan `UnlockedCourseManager`) | instruktur membuat kursus | aktor admin + `instructor_id` instruktur A; manipulasi `existingThumbnail` dan semua asersi berkas/kepemilikan tidak berubah |
| `AdminThumbnailTamperTest::test_pembuatan_gagal_membuang_unggahan_baru` | instruktur membuat kursus | aktor admin + `instructor_id`; asersi `QueryException` slug kembar, dua berkas, dua baris tidak berubah |
| `AdminStaleSnapshotTest::test_course_manager_siswa_tanpa_peran_dengan_snapshot_instruktur_tidak_bisa_membuat_kursus` | tidak ada lagi snapshot "buat kursus" milik instruktur | snapshot dibuat admin; nama baru `..._snapshot_admin_...`; makna tetap: pengguna tanpa peran pemegang snapshot tidak bisa membuat kursus (403, tanpa baris, tanpa berkas) |

Total: 3 berkas, 6 tes (7 kasus). Dua tes yang dicurigai tetapi lulus tanpa diubah: `ProfileTest::test_user_can_delete_their_account` (pengguna tanpa peran, N4 tidak menyentuhnya) dan `AdminSidebarAlpineTest` (substring grup Settings kini memuat item profil; pola tetap cocok).

Catatan menulis tes bagi pengganti: setelah satu panggilan Livewire ditolak (403), komponen uji tidak bisa dirangkai lagi (`Undefined array key "data"`); siapkan isian sebelum pengguna diganti, atau muat komponen baru per aksi (`statusOf()` di `TampersWithLivewireState`). Pendengar `deleted` bawaan `Course` mengembalikan hasil `Cache::forget()`: bila kunci cache tidak ada hasilnya `false` dan pendengar sesudahnya tidak dijalankan.

## 11. Tes baru (`tests/Feature/Kewenangan`, 407 tes, semua berkas baru)

| Berkas | Isi |
|---|---|
| `BangunDataKewenangan` | pembantu: lima aktor, kursus kaya, hitungan baris semua tabel, ambil snapshot, `kirimLivewire` (POST `/livewire/update` nyata) |
| `MatriksKewenanganTest` | matriks berdata: 21 rute x 5 aktor, 17 aksi Livewire x 4 aktor (diizinkan atau 403 tanpa efek samping), kolom admin `CourseEdit` (dipalsukan instruktur diabaikan), batas percobaan hanya admin |
| `CoursePolicyTest` | 7 kemampuan x 6 pelaku (termasuk mantan instruktur) x draf/terbit; Gate Indonesia = metode policy |
| `HapusKursusAmanTest` | kosong berhasil (baris, thumbnail, `program/{id}/`, cache), 17 penghalang ditolak dengan data utuh, pesan resmi, rollback, kunci baris, penjaga `information_schema` |
| `KategoriAdminSajaTest` | rute, komponen, aksi pemegang snapshot, replay `/livewire/update` nyata, `categoryId` terkunci, 404, kursus tetap ada saat kategori dihapus **[L-13b, N6: metode terakhir ini sengaja diubah; kini kategori yang dipakai MENOLAK hapus dan kursus tetap berkategori; lihat dokumen L13B bagian 19.5]** |
| `SidebarPerPeranTest` | HTML sidebar nyata per peran, setiap tautan 200 dan setiap rute admin di luar sidebar instruktur 403, dasbor dan daftar kursus per peran |
| `PesertaTanpaAksesAdminTest` | `Route::getRoutes()` dan `app/Livewire/Admin` ditemukan dinamis; peserta 403, tamu dialihkan; replay snapshot admin oleh peserta 403 |
| `PeranBerubahDiTengahSesiTest` | 9 komponen kursus: kepemilikan dipindah, peran instruktur dicabut (N2), peran admin dicabut |
| `PenjagaStrukturKewenanganTest` | setiap komponen punya penjaga, setiap rute `admin.*` punya `can:`/`role:`, setiap Gate terdaftar dan punya baris matriks, tanpa Permission bernama sama, tanpa `hasRole` baru di berkas yang dipindah |
| `HapusAkunMandiriStafTest` | N4: staf dan pemilik kursus 403 sebelum validasi kata sandi; peserta dan pengguna tanpa peran tidak berubah; halaman profil staf tanpa tombol hapus akun, peserta tetap memilikinya |
| `PerbaikanTinjauanKewenanganTest` | id tak ada pada `edit`/`delete`/`toggleStatus`/`viewStudents`: 403 bagi non-admin (juga id sampah), toast bagi admin; hapus dua kali; teks "Pengaturan lengkap" per peran; konfirmasi hapus berbahasa Indonesia |
| `PenguatanMutasiKewenanganTest` | 10 tes penutup mutan yang selamat (bagian 17) |

Uji mutasi pelaksana (penjaga dimatikan sementara, tes harus gagal): hook hydrate `MengotorisasiKursus` dimatikan memutus 38 tes; `MewajibkanGate` dimatikan memutus 7 tes; `certificates` dikeluarkan dari penghalang memutus 3 tes; `kursus.hapus` diberikan ke instruktur memutus 2 tes. Semua dikembalikan.

## 12. Sisa `hasRole` / `@role` / `role:` (tidak diubah, perilakunya sesuai matriks)

Aturan penutup: tidak ada pemeriksaan peran baru di berkas yang diubah L-13a (dijaga tes). Sisanya, dirapikan bertahap:

| Tempat | Pemeriksaan | Disposisi |
|---|---|---|
| `routes/web.php` grup `role:admin` | users, enrollments, alumni, promo, help, transaksi, outbox FMS, In-House | sisa; superadmin memegang `admin` sehingga tetap lolos |
| `Livewire/Classroom/Show.php:89,164`, `Hooks/EnforceCourseAccess.php:37`, `LessonDocumentController.php:17`, `LessonTaskDownloadController.php:17` | admin atau instruktur mana pun = pratinjau kelas semua kursus | sisa, usulan N5 (bukan "mengelola"; mengubahnya mengubah pratinjau staf). **[DITUTUP di L-13b: keempat tempat ini kini memakai Gate `kursus.lihat-kelas` lewat `App\Support\AksesKelas`; instruktur lain pada kursus draf mendapat 403; lihat dokumen L13B bagian 19]** |
| `SubmissionDownloadController.php:16-17` | peserta pemilik, admin, atau instruktur pemilik | sisa, sesuai matriks **[DITUTUP di L-13b: PR #66, N26: kini Gate `kursus.nilai-peserta`; lihat dokumen L13B bagian 15 dan 19]** |
| `TransactionExportController.php:28`, `InhouseRequestExportController.php:25` | `abort_unless(admin)` (selain rute) | sisa, sesuai matriks |
| `Admin/FmsOutboxDetail.php:164`, `Services/Fms/FmsOutboxActions.php:63` | admin | sisa (kode FMS tidak disunting) |
| `Policies/TransactionPolicy.php:17` | pemilik atau admin | sisa (dekat kode uang) |
| `Livewire/HelpCenter/Index.php` (4 tempat) | admin melihat konten tidak aktif | sisa |
| `components/admin/queue-alert.blade.php:7`, `midtrans-config-alert.blade.php:7` | banner khusus admin | sisa |
| `components/frontend/navbar`, `mobile-menu`, `layouts/classroom` (2), `layouts/program`, `profile/edit`, `AuthenticatedSessionController:32`, `livewire/classroom/show.blade.php:260` | tautan "ke panel" dan kunci Post-Test untuk staf | sisa **[DITUTUP di L-13b: `profile/edit` lebih dulu (Gate `panel.masuk`); lalu di PR #66 (N26 dan N5) navbar, menu seluler, `layouts/classroom`, `layouts/program`, dan `AuthenticatedSessionController` (Gate `panel.masuk` atau `Kewenangan::stafPanel`) serta kunci Post-Test di `show.blade.php` (`$isPreviewMode`); lihat dokumen L13B bagian 15 dan 19]** |
| `MagicLinkService.php:27`, `Api/AuthController.php:38` | tautan masuk tidak untuk staf; API hanya admin | **L-13b** (login akun nonaktif) **[selesai di L-13b: `Kewenangan::tingkatAkun/admin`]** |
| `Admin/UserManager.php`, `views/admin/users/*`, `livewire/admin/user-manager.blade.php`, `Admin/UserController.php` (mati) | akun | **L-13b** **[selesai: UserManager dan tampilannya memakai Gate; `UserController` dan view yatim dihapus]** |
| `sidebar.blade.php` (blok Notifikasi dalam komentar Blade) | `@role('admin')` di dalam `{{-- --}}` | komentar mati ("belum diminta atasan") |

## 13. Catatan penyerahan untuk L-13b

> **Status pelaksanaan L-13b** (rincian di `L13B-SUPERADMIN-NONAKTIFKAN-AKUN.md`): butir 1 sampai 12 diterapkan. Penyimpangan yang disengaja dan dicatat sebagai usulan: butir 1(a) **superadmin tidak implisit** melainkan dua peran tersimpan (N11, karena lebih dari 30 pemeriksaan `admin` berdiri sendiri, sebagian di berkas uang/FMS yang dilarang); butir 2/3 aturan "bukan diri sendiri" dan "bukan superadmin terakhir" dihitung di layanan `PengelolaAkun` dengan pesan Indonesia, bukan di `UserPolicy` (N13); butir 4 `UserManager` memakai `MewajibkanGate('pengguna.kelola')` (bukan `RequiresAdmin`) supaya rute, menu, dan komponen memakai satu nama Gate; butir 5 `DELETE /profile` menjadi 403 untuk semua peran (N12); butir 11 rute pengguna sudah `can:pengguna.kelola`.

1. **Peran.** Tambah `Kewenangan::PERAN_SUPERADMIN = 'superadmin'`. Ubah **satu** fungsi, `Kewenangan::punyaPeran()`: (a) `superadmin` memenuhi pemeriksaan `admin` (jangan bergantung pada pemasangan ganda), (b) kembalikan false bila akun nonaktif (`deactivated_at`) sebagai pertahanan berlapis untuk sesi yang sudah hidup. Seluruh kode L-13a (Gate, policy, trait, sidebar, tes) ikut tanpa diubah.
2. **Gate baru** lewat metode terpisah `daftarkanAkun()` yang dipanggil dari `Kewenangan::daftarkan()`: `admin.kelola` (superadmin), `superadmin.kelola` (superadmin; bukan diri sendiri dan bukan superadmin terakhir dihitung di `UserPolicy`, bukan di Gate). `pengguna.kelola` sudah ada untuk menu dan rute; tidak diubah.
3. **`UserPolicy`** (`viewAny`, `view`, `update`, `changeRole`, `deactivate`, `reactivate`): tingkat target dihitung satu fungsi (`superadmin > admin > staf > peserta`); admin hanya menyentuh peserta dan instruktur; tidak ada yang menonaktifkan dirinya atau superadmin terakhir. Daftarkan dengan `Gate::policy(User::class, UserPolicy::class)` di `Kewenangan::daftarkan()`.
4. **`UserManager`** tetap `RequiresAdmin` di tingkat kelas; tiap aksi `Gate::authorize(<kemampuan>, $target)` dengan target dari DB (`#[Locked] userId`); validasi `in:` peran dibentuk dari `Kewenangan` menurut aktor; `delete()` diganti Nonaktifkan/Aktifkan; hapus `UserController` mati.
5. **Hapus permanen lain:** `ProfileController::destroy` (N4 menutup bagi staf di L-13a; L-13b menggantinya dengan Nonaktifkan bagi semua, U4). Hapus Gate `akun.hapus-sendiri` atau ubah artinya. Tes lama `ProfileTest::test_user_can_delete_their_account` mengunci hapus permanen bagi pengguna tanpa peran: ubah di L-13b sebagai perubahan yang disengaja dan sebut di PR. `HapusAkunMandiriStafTest` perlu disesuaikan.
6. **Instruktur nonaktif (3.7):** `CourseManager::render` daftar instruktur memakai `whereNull('deactivated_at')` untuk pilihan, tetapi baris kursus tetap menampilkan penanda "instruktur nonaktif"; `store` mewajibkan `instructor_id` aktif. `CoursePolicy` tidak berubah.
7. **Login:** `LoginRequest`, `MagicLinkService`, `Api\AuthController`, sesi hidup (pola `revokeAccessAfterEmailChange` di `UserManager`).
8. **Tes:** penyedia data `MatriksKewenanganTest::barisRute()`/`barisAksi()` dan `BangunDataKewenangan::AKTOR` menyiapkan tempat aktor `superadmin` (isi sama dengan admin untuk baris non-akun) dan baris akun; `SidebarPerPeranTest` menambah aktor superadmin; `PenjagaStrukturKewenanganTest` sudah memeriksa Gate baru lewat `daftarGate()`.
9. **Rilis:** urutan instruksi bagian 6 (migrasi, kode, `pengguna:jadikan-superadmin`, `permission:cache-reset`). L-13a tidak punya migrasi.
10. **Larangan:** jangan membuat Permission Spatie bernama sama dengan Gate; jangan mengubah FK cascade (U6).
11. **Rute admin-saja masih `role:admin`** (users, enrollments, alumni, promo, help, transaksi, outbox FMS, In-House) sementara menu/dasbor memakai Gate. Saat L-13b mengubah Gate `pengguna.kelola` (atau Gate admin-saja lain), ganti `role:admin` pada rute terkait menjadi `can:<gate>`; tes `PenjagaStrukturKewenanganTest` sudah mewajibkan tiap rute `admin.*` punya `can:` atau `role:`.
12. **Hapus akun oleh admin (`UserManager::delete`)** masih menghapus berantai, termasuk kursus milik instruktur (bagian Rilis). Penggantinya (Nonaktifkan, U4) adalah penutup bahaya yang tersisa dan wajib terpasang sebelum rilis.

## 14. Langkah rilis dan rollback (cPanel tanpa SSH)

> **[Berlaku untuk L-13a berdiri sendiri. L-13b menambah DUA migrasi dan perintah artisan; langkah rilis gabungan L-13a + L-13b ada di `L13B-SUPERADMIN-NONAKTIFKAN-AKUN.md` bagian 14 dan itulah yang dipakai.]**

- **Tanpa migrasi, tanpa data peran.** Deploy kode, lalu kosongkan cache tampilan (`storage/framework/views`, prosedur `SOP-RILIS-CPANEL.md`) karena Blade sidebar, dasbor, dan kursus berubah. `public/build` tidak perlu dibangun ulang (tanpa kelas Tailwind baru).
- Cache izin Spatie tidak berubah (tidak ada peran atau izin baru); `php artisan permission:cache-reset` tidak diperlukan oleh L-13a.
- **Beri tahu instruktur:** tombol Tambah/Hapus Kursus dan menu Categories hilang; admin yang membuat kursus dan menunjuk instruktur.
- **Beri tahu admin:** menghapus kursus kini ditolak bila kursus sudah punya peserta, transaksi, sertifikat, atau keterkaitan lain; gunakan status Draft untuk menyembunyikan.
- **Rollback:** deploy ulang commit sebelumnya. Tidak ada data yang berubah oleh kode ini (kursus yang dibuat admin tetap ada; tidak ada skema baru).
- **Sesudah deploy (pemeriksaan):** masuk sebagai instruktur uji (menu 3 item, `/admin/categories` 403), sebagai admin (menu lengkap, hapus kursus berpeserta ditolak dengan toast).

## 15. Hasil verifikasi

Basis: `main` b71c335, 4763 tes, 0 gagal di MariaDB 10.11 dan MySQL 8.0.46. Hasil sah: 0 gagal di kedua DB; lulus = 4763 + tes baru.

| DB | Lulus | Gagal | Durasi | Catatan |
|---|---|---|---|---|
| MariaDB 10.11 | **5170** | **0** | 488 dtk | suite penuh (`php artisan test`), `env -i`, DB dan storage sendiri, sesudah perbaikan tinjauan |
| MySQL 8.0.46 (port 3307) | **5170** | **0** | 621 dtk | suite penuh, `env -i`, DB dan storage sendiri, sesudah perbaikan tinjauan |

5170 = 4763 (baseline) + 407 tes baru (383 awal + 24 dari tinjauan: `PerbaikanTinjauanKewenanganTest` 12, `HapusAkunMandiriStafTest` +2, `PenguatanMutasiKewenanganTest` 10); tiga tes lama yang diubah (bagian 10) tidak mengubah jumlah. Tes baru tidak membandingkan JSON, jadi urutan kunci JSON MySQL 8 tidak berpengaruh. Waktu tidak dibekukan dan tidak ada HTTP luar di tes baru.

Riwayat: suite penuh pertama (sebelum perbaikan tinjauan) 5146 lulus di kedua DB. Sesudah perbaikan, suite penuh pertama gagal 2 tes di kedua DB dan diperbaiki: (1) `AdminUploadGuardsTest::test_course_manager_edit_mengisi_pratinjau_dan_id_kanonik_lalu_dikosongkan` (tes lama, tidak diubah) mengirim id `"{id},id,status,draft"` dan mengandalkan pencarian id bawaan, sehingga pencarian id yang terlalu ketat (hanya bilangan bulat) ditinggalkan dan `kursusDariId()` mencari seperti semula (`Course::find`, larik dianggap tidak ada); (2) `HapusKursusAmanTest` (tes baru L-13a) mengunci 404 bagi admin pada id tak ada, kini toast. Selama pengembangan: tes terarah dan tes lama terkait (`tests/Feature/Kewenangan`, `tests/Feature/Security`, `CourseFullSettingsLinkTest`, `ProfileTest`) dijalankan di kedua DB (1322 lulus di masing-masing), ditambah bukti mutan (tiga penjaga dirusak sementara di MariaDB, tes baru gagal, penjaga dikembalikan: berkas dibersihkan walau ditolak, id tak ada tanpa 403 bagi instruktur, dasbor instruktur tanpa cakupan).

## 16. Belum terverifikasi (jujur)

- **Balapan hapus kursus vs pembelian bersamaan** hanya dirancang (kunci baris + FK) dan diuji lewat pernyataan `FOR UPDATE` dan rollback; perilaku di bawah beban konkuren sungguhan tidak diukur.
- **Bundel produksi Tailwind:** diperiksa terhadap `public/build/assets/*.css` di repo, bukan terhadap bundel yang sedang berjalan di produksi.
- **Replay snapshot dan `can:` persisten** bergantung pada Livewire 3.7.3; versi lain dapat berbeda (lapis komponen tetap menjaga).
- **Kolom Superadmin:** belum ada peran superadmin di L-13a; bila L-13b menyimpang dari "superadmin selalu memegang admin", tes L-13a tidak akan menangkapnya. **[L-13b: ditutup. Tujuh kelas tes L-13a dijalankan ulang tanpa disalin dengan aktor `admin` = superadmin (dua peran tersimpan), 350 tes, lulus di MariaDB dan MySQL 8.]**
- **Peran dicabut di tengah sesi pada HTTP nyata:** diuji pada komponen Livewire uji dan replay snapshot, bukan pada dua sesi peramban sungguhan.
- **Hapus akun berantai tetap terbuka sampai L-13b** (bagian Rilis dan usulan N8): `UserManager::delete` (instruktur dan peserta) dan `DELETE /profile` peserta masih menghapus kursus, transaksi, enrollment, dan sertifikat lewat cascade. Diukur, tidak diperbaiki di paket ini. **[L-13b: ditutup; hapus permanen akun tidak ada lagi di aplikasi.]**
- **Beda 403/404 pada rute kursus** (usulan N9) tidak ditutup; hanya aksi Livewire yang ditutup.
- **Pembacaan lintas instruktur** (kelas draf, unduhan dokumen dan tugas pelajaran kursus orang lain, usulan N5) tidak diubah; terukur HTTP 200. **[DITUTUP di L-13b: sekarang 403 bagi instruktur lain pada kursus draf; lihat dokumen L13B bagian 19.]**
- **Tampilan profil dan daftar kursus** diperiksa di Chromium 1366x768 saja (tidak di 390 px dan tidak dalam mode gelap).

## 17. Perbaikan atas temuan tinjauan dan audit mutasi

Tinjauan tiga lensa (matriks, bypass, tampilan) dan audit mutasi (45 mutan pada penjaga produksi: 37 terbunuh, 8 selamat; empat mutan lain hanya terbunuh tes lama) dijalankan atas HEAD d2fa0a2. Setiap temuan direproduksi ulang sebelum diperbaiki. Perbaikan kode didahului tes yang gagal, lalu lulus di MariaDB dan MySQL 8 (tes baru: `PerbaikanTinjauanKewenanganTest`, `HapusAkunMandiriStafTest`, `PenguatanMutasiKewenanganTest`).

**Diperbaiki**

| Temuan | Perbaikan |
|---|---|
| Bagian "Hapus Akun Permanen" di profil tetap tampil bagi admin, instruktur, dan pemilik kursus padahal `DELETE /profile` 403 | `profile/edit.blade.php`: bagian itu dibungkus `@can('akun.hapus-sendiri')` (Gate yang sama dengan server); staf melihat catatan "Akun ini tidak dapat dihapus sendiri. Hubungi admin bila akun perlu ditutup." Pemeriksaan server tidak berubah |
| Hapus atau ganti status kursus yang sudah tidak ada: 404 (modal galat Livewire pada klik ganda) | `CourseManager::kursusDariId()`: admin mendapat toast "Kursus tidak ditemukan. Mungkin sudah dihapus; muat ulang halaman." tanpa efek samping |
| Oracle keberadaan kursus pada `edit` (403 vs 404) dan `viewStudents` (403 vs 200 diam-diam) | `kursusDariId()` dipakai oleh keempat aksi berid: id tak ada (termasuk id sampah: larik, teks, 0, negatif) = 403 bagi non-admin, sama dengan kursus orang lain. Rute dibiarkan (N9) |
| Teks "Pengaturan lengkap (masa akses, e-learning, sertifikasi, konten program)" menjanjikan isian khusus admin kepada instruktur | tooltip dan catatan modal bergantung Gate `kursus.atur-harga`; instruktur membaca "deskripsi, thumbnail, usulan harga, dan tugas". Tautannya tetap ada (tes lama `CourseFullSettingsLinkTest` mengunci tautan bagi pemilik) |
| Pesan campuran Inggris dan Indonesia pada alur hapus | konfirmasi "Hapus kursus ini secara permanen?", flash "Kursus berhasil dihapus.", dan konfirmasi kategori "Hapus kategori ini?" |
| Docblock `Kewenangan` menyatakan semua rute memakai `can:` | diperbaiki jujur: rute admin-saja masih `role:admin`; catatan penyerahan butir 11 |
| Nama tes menyesatkan (`test_gate_before_spatie_tidak_mengalahkan_...` padahal menegaskan Permission MENGALAHKAN Gate) | diganti `test_permission_spatie_bernama_sama_mengalahkan_gate_makanya_dilarang` |
| Dokumen menyiratkan jalur hapus kursus sudah tertutup; mengandung kata nama cabang | bagian Rilis ditulis ulang (tiga jalur hapus permanen masih terbuka sampai L-13b), usulan N8, bagian 16; nama cabang diganti "cabang kerangka L-13" |

**Mutan yang selamat, kini terbunuh tes baru** (`PenguatanMutasiKewenanganTest`; label M.. dari audit, tidak ada di repo): M18 (hapus ditolak tidak boleh membersihkan berkas `program/{id}/` dan thumbnail), M22 (`toggleStatus` oleh non-admin selalu 403, id ada atau tidak), M23 (`store` kursus baru oleh instruktur 403 **sebelum** validasi, jadi judul kembar tidak bocor lewat galat validasi), M34 dan M35 (`#[Locked] $course` pada `CourseCurriculum` dan `LessonSubmissionManager`), M39 (dasbor instruktur hanya memuat kursus dan peserta miliknya), M44 (pilihan Instruktur di modal hanya untuk admin), serta empat mutan yang tadinya hanya terbunuh tes lama: M08 (tamu `null` di setiap Gate dan helper peran), M25 dan M26 (`CourseManager::store` oleh pemilik tidak mengubah status, harga kursus terbit, atau instruktur), M43 (`CourseEdit` tidak merender kolom admin bagi instruktur). M31 (rute kategori memuat `can:kategori.kelola`) setara secara perilaku karena komponen tetap menjaga; lapis rute tetap dikunci tes struktur.

**Tidak diperbaiki di L-13a (alasan)**

| Temuan | Alasan |
|---|---|
| Instruktur lain membuka kelas draf dan mengunduh dokumen/tugas pelajaran kursus orang lain | pra-ada, usulan N5 (kini ditegaskan terukur); menyentuh jalur belajar dan tes pratinjau staf, butuh keputusan pemilik. **[DITUTUP di L-13b: pemilik memutuskan, dikerjakan di PR #66; lihat dokumen L13B bagian 19]** |
| Hapus akun (instruktur/peserta) berantai lewat `UserManager` dan `DELETE /profile` peserta | L-13b; usulan N8; bagian Rilis |
| Beda 403/404 pada rute kursus | usulan N9, diterima |
| Halaman 403 polos berbahasa Inggris tanpa tautan | usulan N10; berlaku global |
| `selectedCourseStudents` (properti publik `CourseManager`) dirender ulang bagi pemegang snapshot yang sudah kehilangan hak | pra-ada; prasyaratnya snapshot bocor dari pemegang sah (instruktur lain tidak bisa memperolehnya sendiri: `viewStudents` miliknya 403) |
| Modal Edit Kursus mengizinkan instruktur mengetik harga kursus terbit (server mengabaikannya, tetapi flash tetap "Updated") | pra-ada di modal; server benar |
| Kartu "Kategori Teratas" di dasbor instruktur memakai hitungan global | pra-ada, hanya angka agregat |
| Tabel daftar kursus meluap 44 sampai 78 px pada layar 1366 px | pra-ada, urusan tata letak |
| Label sidebar admin berbahasa Inggris (Courses, Categories, ...) | pra-ada |
