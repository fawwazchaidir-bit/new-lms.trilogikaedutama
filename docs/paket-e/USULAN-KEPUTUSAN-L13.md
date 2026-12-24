# Usulan keputusan L-13 (hal BARU saja)

Keputusan pemilik U1 sampai U8 (instruksi L-13 bagian 7 dan 8) sudah disetujui dan **tidak diulang** di sini. Dokumen ini hanya memuat hal baru yang ditemukan saat mengerjakan **L-13a** dan belum diputuskan. Untuk tiap butir, pelaksana memakai **pilihan bawaan yang paling konservatif**, melanjutkan pekerjaan, dan menuliskannya di sini supaya pemilik bisa membalik keputusan dengan perubahan kecil. Butir untuk L-13b (N11 dan seterusnya) ditambahkan oleh paket itu di bawah; N4 dan N8 dari L-13a **ditutup** oleh L-13b (lihat catatan di barisnya) dan teks aslinya dibiarkan sebagai sejarah.

Dokumen utama: `docs/paket-e/L13A-GATE-KURSUS-KATEGORI-SIDEBAR.md` (L-13a) dan `docs/paket-e/L13B-SUPERADMIN-NONAKTIFKAN-AKUN.md` (L-13b).

| ID | Judul | Bawaan yang diterapkan | Cara membalik |
|---|---|---|---|
| N1 | Definisi "aman" hapus kursus diperluas | **Diperluas** dari tiga tabel instruksi ke sepuluh | hapus nama tabel dari `HapusKursusAman::PENGHALANG_TERHUBUNG` |
| N2 | Pemilik kursus wajib masih berperan instruktur di semua komponen kelola-isi | **Ya** | ubah `Kewenangan::pemilikKursus()` (satu baris) |
| N3 | Konten halaman program tetap khusus admin | **Tetap admin** | ganti Gate `kursus.ubah-halaman-program` dan penjaga empat komponen |
| N4 | Hapus akun mandiri (`DELETE /profile`) menembus penjagaan kursus | **Ditolak** bagi admin, instruktur, dan pemilik kursus. **DITUTUP di L-13b**: digantikan N12 (403 untuk semua peran; Gate `akun.hapus-sendiri` sudah dihapus) | lihat N12 |
| N5 | Pratinjau kelas oleh instruktur untuk kursus orang lain, termasuk draf | **Tidak diubah** | tambah Gate `kursus.pratinjau` dan ganti empat pemeriksaan |
| N6 | Menghapus kategori yang masih dipakai kursus | **Tetap boleh** bagi admin | tambah penghalang di `CategoryManager::delete` |
| N7 | Hapus kursus juga membersihkan `program/{id}/` | **Ya**, usaha terbaik sesudah commit | hapus satu panggilan di `HapusKursusAman::bersihkanBerkas` |
| N8 | Rilis L-13a tanpa L-13b: hapus akun instruktur oleh admin masih menghapus kursusnya | **Jangan rilis sendirian**. **DITUTUP di L-13b**: hapus permanen akun hilang di server (`UserManager::delete` menjadi penolak, N20); branch L-13b memuat seluruh L-13a, jadi merilis L-13b adalah merilis keduanya | tidak perlu lagi (penjaga sementara tidak dibuat) |
| N9 | Beda 403 dan 404 pada rute kursus untuk id yang tidak ada | **Diterima**, hanya di rute (aksi Livewire sudah ditutup) | pengikatan rute khusus yang mengubah 404 menjadi 403 bagi non-admin |
| N10 | Halaman 403 berbahasa Indonesia dengan tautan kembali | **Tidak ditambah** | tambah `resources/views/errors/403.blade.php` |
| N11 | Superadmin = dua peran tersimpan (`admin` + `superadmin`), bukan implisit | `admin` dan `superadmin` selalu terpasang bersama; `Kewenangan::superadmin()` mensyaratkan keduanya (gagal-tutup); hanya `PengelolaAkun` menulis peran | lihat N11 |
| N12 | `DELETE /profile` menjadi penolak 403 untuk semua peran (menggantikan N4) | rute dipertahankan, 403 sebelum validasi kata sandi; bagian profil diganti penjelasan + tautan Pusat Bantuan | hapus rute (405) atau tambah alur "ajukan penutupan akun" |
| N13 | Akun sendiri tidak dikelola lewat UserManager | aksi atas diri sendiri ditolak dengan pesan; nama, email, kata sandi lewat halaman Profil | izinkan ubah data diri di `PengelolaAkun::perbarui` |
| N14 | Superadmin dua langkah; data superadmin lain tidak diubah lewat UserManager | jadikan superadmin hanya atas akun **admin aktif**; perintah artisan menolak akun yang bukan admin (juga dengan `--force`) kecuali ada `--izinkan-bukan-admin`, dan MENAMBAH peran. **Lebih sempit dari bunyi harfiah matriks** (lihat bagian N14) | longgarkan `UserPolicy::grantSuperadmin` dan `bolehMengubahData`; atau hapus penolakan akun bukan admin di perintah |
| N15 | Migrasi peran superadmin bersyarat; `RoleMigrationSeeder` tidak diubah | peran dibuat migrasi hanya bila tabel `roles` sudah berisi; instalasi baru: `DatabaseSeeder`, layanan, atau perintah artisan | migrasi tanpa syarat + ubah dua asersi tes seeding |
| N16 | Kode toleran skema (rilis kode sebelum migrasi) | login tidak pernah 500; fitur nonaktif ditolak dengan pesan sampai migrasi; hapus permanen sudah tertutup | hapus penjaga skema dan wajibkan migrasi dulu di SOP |
| N17 | Jejak audit hanya di log harian + kolom `deactivated_*` | log `user.*` (id saja), retensi `LOG_DAILY_DAYS` = 14 hari | naikkan `LOG_DAILY_DAYS` atau tugas terpisah: tabel audit |
| N18 | Pesan login khusus nonaktif hanya bila kata sandi benar; reset kata sandi tidak diblokir; permintaan Livewire sesi nonaktif dijawab efek redirect | tautan masuk dan API tetap generik | pesan khusus selalu, atau blok reset kata sandi |
| N19 | Notifikasi aplikasi ke instruktur nonaktif ditahan; pengingat konsol, API enroll, dan checkout untuk akun nonaktif tidak diubah | `via()` kosong di dua kelas notifikasi instruktur | saring akun nonaktif di perintah pengingat dan API enroll (menyentuh kode terlarang) |
| N20 | `UserManager::delete` dipertahankan sebagai penolak; `UserController` dan view yatim dihapus; `users:prune-guest` dijaga (bukan dihilangkan) | tab lama mendapat toast, bukan HTTP 500; perintah konsol hanya memangkas akun tamu yang murni peserta, tanpa kursus, dan tidak nonaktif | hapus metode `delete`, atau ubah `PruneGuestUsers` menjadi menonaktifkan |
| N21 | Pilihan instruktur kursus: aktif + instruktur saat ini bila nonaktif | `instructor_id` nonaktif ditolak kecuali tidak berubah | tolak simpan selama instrukturnya nonaktif, atau tambah penanda peran |
| N22 | Pemutusan sesi bergantung pada driver sesi; produksi dianjurkan `SESSION_DRIVER=database` | pada `database` tab lama mendapat dialog kedaluwarsa bawaan Livewire (bahasa Inggris); pada driver lain sesi lama hidup lagi bila akun diaktifkan kembali sebelum permintaan pertamanya; didokumentasikan, tanpa kode tambahan | penangan 419 berbahasa Indonesia di layout, atau penanda versi sesi per akun (tugas terpisah) |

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

---

# Usulan baru dari L-13b (N11 sampai N21)

Pelaksana L-13b menerapkan **pilihan bawaan paling konservatif** di bawah ini dan melanjutkan. Keputusan pemilik U1 sampai U8 tidak diulang. Dokumen utama: `docs/paket-e/L13B-SUPERADMIN-NONAKTIFKAN-AKUN.md`.

## N11. Superadmin = dua peran tersimpan (`admin` + `superadmin`), bukan implisit

Catatan penyerahan L-13a (butir 1a) menyarankan `superadmin` memenuhi pemeriksaan `admin` secara **implisit** di `Kewenangan::punyaPeran()`. Terukur: lebih dari 30 pemeriksaan admin berdiri sendiri (`role:admin` Spatie di rute, `hasRole('admin')`, `User::role('admin')`), termasuk yang **tidak boleh disentuh** paket ini: `CheckoutService` (`User::role('admin')`, daftar admin penerima notifikasi pembayaran), `FmsOutboxActions`, `FmsOutboxDetail`, dan `TransactionPolicy`. Pendekatan implisit hanya mencakup yang lewat `Kewenangan`, sehingga superadmin lolos Gate tetapi 403 di rute `role:admin` dan tidak menerima notifikasi admin. Instruksi 3.2 sendiri meminta pemasangan ganda ("Saat menjadikan superadmin, beri kedua peran"). **Bawaan:** dua peran tersimpan; jaminan "superadmin selalu juga admin" dipegang SATU penulis peran (`PengelolaAkun`, dijaga tes struktur dengan daftar putih penulis peran); `Kewenangan::superadmin()` mensyaratkan keduanya (data menyimpang tidak membuat siapa pun menjadi superadmin; perintah artisan memperbaikinya). **Cara membalik:** tambahkan `superadmin` ke `punyaPeran('admin')` (satu fungsi) **dan** ubah setiap pemakai langsung (rute `role:admin`, `hasRole`, `User::role('admin')`), termasuk berkas uang/FMS yang dilarang.

## N12. `DELETE /profile` menjadi penolak 403 untuk semua peran (menggantikan N4)

Keputusan U4 dan U5: tidak seorang pun menghapus permanen akun di aplikasi; penghapusan data pribadi adalah prosedur terpisah oleh superadmin/ops. **Bawaan paling konservatif, tanpa alur baru:** rute `DELETE /profile` dipertahankan (halaman profil yang dibuka sebelum rilis mendapat 403 yang jelas, bukan 405) dan menjawab 403 untuk semua peran, **sebelum** validasi kata sandi dan tanpa efek samping; bagian "Zona Bahaya/Hapus Akun" di halaman profil diganti satu kartu penjelasan (penanda `data-profil-akun-staf` dan kalimat L-13a dipertahankan) dengan tautan ke Pusat Bantuan; Gate `akun.hapus-sendiri` dihapus. **Cara membalik:** hapus rute (jawaban 405), atau tambah alur "ajukan penutupan akun" (keputusan terpisah, U5).

## N13. Akun sendiri tidak dikelola lewat UserManager

Terukur sebelum L-13b: admin bisa menurunkan perannya sendiri dan menghapus dirinya (penjaga lama `$id === auth()->id()` membandingkan teks dengan int, jadi id berupa teks lolos). Instruksi 3.3: tidak ada yang menonaktifkan atau mencabut dirinya. **Bawaan:** baris sendiri di daftar berlabel "Anda" tanpa tombol; semua aksi atas diri sendiri ditolak (403 sejak kebijakan bagi admin, pesan Indonesia dari layanan bagi superadmin: "Akun Anda sendiri tidak dapat dinonaktifkan", "Anda tidak dapat mencabut peran superadmin Anda sendiri"); nama, email, dan kata sandi sendiri lewat halaman Profil. Aturan diri sendiri dan superadmin terakhir dihitung di `PengelolaAkun`, bukan di `UserPolicy` (aturan keras 4: pesan jelas, tanpa efek samping). **Cara membalik:** izinkan ubah nama/email/kata sandi diri di `PengelolaAkun::perbarui`.

## N14. Superadmin dua langkah; data superadmin lain tidak diubah lewat UserManager

Matriks instruksi 2 hanya memberi superadmin "jadikan/cabut" pada akun superadmin; mengganti kata sandi atau email superadmin lain adalah jalur pengambilalihan. **Bawaan:** menjadikan superadmin hanya atas akun **admin aktif** lewat tombol terpisah dengan konfirmasi (bukan dropdown peran; peserta/instruktur dijadikan admin dulu); nama, email, kata sandi, dan peran superadmin lain tidak diubah lewat UserManager (hanya dinonaktifkan atau dicabut); peran `superadmin` tidak pernah bisa dipilih di formulir. Perintah artisan (saluran tepercaya ops) **menambah** peran `admin` dan `superadmin` tanpa melepas peran lain. Semula perintah itu menerima akun aktif apa pun dengan peringatan; **tinjauan menemukan itu kurang konservatif** (dengan `--force`, salah ketik email yang kebetulan milik peserta langsung menjadi superadmin, kombinasi peran yang tidak pernah dibuat panel). **Bawaan sekarang:** akun yang bukan admin (peserta, instruktur, tanpa peran) **ditolak**, juga dengan `--force`, sebelum konfirmasi; ops yang memang yakin menambahkan `--izinkan-bukan-admin` (peringatan dan konfirmasi tetap). Akun yang sudah `superadmin` tanpa `admin` (data menyimpang) boleh diperbaiki tanpa opsi. Catatan untuk pemilik: dua hal ini **lebih sempit dari bunyi harfiah matriks instruksi** (baris "Akun superadmin: jadikan/cabut superadmin" tidak membatasi target): (1) lewat panel, peserta/instruktur harus dijadikan admin lebih dulu, baru superadmin; (2) data nama, email, dan kata sandi superadmin lain tidak diubah lewat panel (jalur pengambilalihan). Keduanya disengaja dan dapat dibalik. **Cara membalik:** longgarkan `UserPolicy::grantSuperadmin` (tingkat target) dan `bolehMengubahData`; hapus penolakan akun bukan admin di `JadikanSuperadmin` bila ops lebih suka perintah yang menerima akun apa pun.

## N15. Migrasi peran superadmin bersyarat; `RoleMigrationSeeder` tidak diubah

Instruksi 3.2 meminta peran `superadmin` lewat migrasi data idempoten (`firstOrCreate`) supaya ada di produksi, dan permintaan paket ini juga menyebut seeder peran ikut mengenalnya. Terukur: migrasi **tanpa syarat** membuat `Role::count()` = 1 pada basis data tes dan mematahkan tes lama `PenjagaSeedProduksiTest::test_role_migration_seeder_dikecualikan_eksplisit_dan_tetap_jalan_di_produksi` (mengunci nol peran sebelum seeder dan tepat tiga peran sesudahnya). Aturan 2 melarang mengubah tes lama selain yang mengunci perilaku yang sengaja diubah. **Bawaan:** migrasi membuat peran **hanya bila tabel `roles` sudah berisi** (instalasi yang berjalan seperti produksi); instalasi baru memperoleh peran dari `DatabaseSeeder` (ditambah `superadmin`, tanpa akun), atau dari `PengelolaAkun` dan perintah artisan yang memakai `findOrCreate`. `RoleMigrationSeeder` dan `users.json` tidak diubah. **Cara membalik:** migrasi tanpa syarat, tambahkan `superadmin` ke `RoleMigrationSeeder`, dan ubah dua asersi tes itu (nol peran, daftar peran).

## N16. Kode toleran skema (rilis kode-sebelum-migrasi)

`SOP-RILIS-CPANEL` memasang kode (langkah 4) sebelum migrasi (langkah 6), sedangkan instruksi 6 menyebut migrasi dulu. **Bawaan:** keduanya aman. Kode yang terpasang sebelum migrasi: login tetap berjalan (penolakan akun nonaktif membaca atribut model, tanpa SQL ke kolom baru), fitur nonaktifkan/aktifkan/penyaring status ditolak atau disembunyikan dengan pesan "migrasi basis data belum dijalankan" (`AkunNonaktif::skemaSiap()`, pola `PostTestArchiveSchema`), dan hapus permanen **sudah tertutup sejak kode terpasang**. Urutan resmi instruksi 6 (migrasi dulu) tetap yang dianjurkan. **Cara membalik:** hapus penjaga skema dan wajibkan migrasi lebih dulu di SOP.

## N17. Jejak audit hanya di log harian dan kolom `deactivated_*`

Instruksi membatasi migrasi pada dua kolom dan data peran, tanpa tabel audit. **Bawaan:** peristiwa `user.created`, `user.role_changed`, `user.superadmin_granted`, `user.superadmin_revoked`, `user.deactivated`, `user.reactivated` (dan `admin.user_email_changed` yang lama) ditulis ke log dengan konteks **id saja** (pelaku, target, peran lama, peran baru; tidak pernah email, nama, atau token). Retensi log harian bawaan `LOG_DAILY_DAYS` = 14 hari, jadi perubahan peran lebih dari 14 hari lalu tidak lagi terlacak selain kolom `deactivated_at/by`. **Cara membalik:** naikkan `LOG_DAILY_DAYS` di `.env` produksi, atau tugas terpisah: tabel audit.

## N18. Pesan login nonaktif hanya bila kata sandi benar; reset kata sandi tidak diblokir; sesi nonaktif di Livewire dijawab efek redirect

- Pesan khusus "Akun Anda dinonaktifkan" hanya bila kata sandi **benar** (selalu tepat satu pemeriksaan kata sandi supaya waktu respons seragam); selain itu pesan umum yang sama dengan kata sandi salah. Tautan masuk dan API tetap satu respons generik. Alasan: yang tidak punya kata sandi tidak boleh tahu status akun.
- Reset kata sandi dan verifikasi email **tidak diblokir** (tidak memberi sesi; login tetap tertolak sampai akun diaktifkan).
- Permintaan Livewire dari sesi yang baru dinonaktifkan dijawab jawaban Livewire berisi efek `redirect` ke halaman masuk (bukan 302): terukur di Chromium, 302 diikuti `fetch` sehingga pesan sekali-baca habis terbaca dan `livewire.js` membaca halaman masuk sebagai JSON (galat konsol). Permintaan web biasa dialihkan, klien JSON lain dan unggahan mendapat 401.
**Cara membalik:** pesan khusus selalu (membocorkan status akun), atau blok reset kata sandi.

## N19. Notifikasi aplikasi ke instruktur nonaktif ditahan; pengingat konsol, API enroll, dan checkout untuk akun nonaktif tidak diubah

`InstructorNewEnrollmentNotification` dan `InstructorNewSubmissionNotification` mengembalikan `via()` kosong bagi akun nonaktif (kursusnya tetap tayang dan peserta tetap mengumpulkan tugas; pemberitahuan ke akun yang tak bisa masuk tidak berguna, dan yang berkirim email tidak boleh terus bocor). `CheckoutService`, `GuestAccountService`, API enroll web utama, dan perintah pengingat massal (`RemindExpiringEnrollments`, `SendReminderNotifications`, `RemindAbandonedCheckouts`) **tidak disentuh** (kode uang/FMS dilarang, perintah massal di luar cakupan): pembelian atas email akun nonaktif membuat enrollment yang tak bisa dibuka sampai diaktifkan, dan akun peserta nonaktif masih bisa menerima email pengingat. Notifikasi pembayaran ke admin (`CheckoutService` memakai `User::role('admin')`) tetap tersimpan di basis data untuk admin nonaktif (hanya kanal `database`, tak terlihat sampai diaktifkan). **Cara membalik:** saring akun nonaktif di perintah pengingat dan API enroll (menyentuh kode yang dilarang/FMS: keputusan terpisah).

## N20. `UserManager::delete` dipertahankan sebagai penolak; `UserController` dan view yatim dihapus; `users:prune-guest` dijaga

Instruksi 3.3 membolehkan `UserManager::delete` dihapus atau dinonaktifkan di server. Terukur: metode Livewire yang dihapus menjawab HTTP 500 (`MethodNotFoundException`) pada tab lama yang masih memanggilnya. **Bawaan:** `delete()` tetap ada hanya sebagai penolak (toast "Akun tidak dapat dihapus. Gunakan Nonaktifkan...", tidak menyentuh baris apa pun, dikunci tes). `Admin\UserController` (kode mati, tanpa rute), tiga view `admin/users/*`, dan partial `delete-user-form` dihapus. Satu-satunya hapus permanen akun yang tersisa adalah perintah konsol `users:prune-guest` (akun tamu yang tak pernah dipakai; dry-run bawaan, butuh `--force` dan konfirmasi), dijaga tes pemindai (`app/` dan `routes/`) dengan daftar putih satu berkas. **Koreksi sesudah tinjauan (temuan E-1, terbukti):** teks awal butir ini menyebut perintah itu "tidak diubah", padahal akun tamu yang kemudian dijadikan instruktur oleh admin (perubahan peran tidak menyentuh `users.updated_at`, jadi lolos filter "tidak pernah diubah") ikut terpangkas, dan FK cascade menghapus kursus, enrollment, serta transaksinya: persis jalur yang ditutup U4 dan U6. **Bawaan sekarang:** kandidat hanya akun yang murni peserta (tanpa peran atau hanya `student`), tanpa kursus (`courses.instructor_id`), dan belum dinonaktifkan; semua syarat dievaluasi ULANG saat menghapus (sesudah konfirmasi), jadi akun yang dijadikan staf di antara laporan dan konfirmasi dilewati. Perintah tetap tidak dijadwalkan dan tidak menyentuh kode uang. **Cara membalik:** hapus metode `delete` (tab lama mendapat HTTP 500), atau ubah `PruneGuestUsers` menjadi menonaktifkan (bukan menghapus).

## N21. Pilihan instruktur kursus: aktif + instruktur saat ini bila nonaktif

Instruksi 3.7 menghendaki admin bisa memindahkan kursus lewat kolom instruktur yang sudah ada, dan form tidak rusak. **Bawaan:** pilihan = admin/instruktur **aktif**, ditambah instruktur kursus yang sedang diedit bila ia nonaktif (dilabeli "- nonaktif"); validasi `instructor_id` menolak akun nonaktif sebagai instruktur **baru** tetapi menerima nilai yang tidak berubah (kursus milik instruktur nonaktif tetap bisa disunting tanpa dipaksa pindah); penanda "Instruktur nonaktif" di daftar kursus bagi yang berhak `kursus.atur-harga`; tanpa penanda "bukan instruktur lagi" untuk mantan instruktur yang diturunkan perannya (catatan N2 L-13a). **Cara membalik:** tolak simpan selama instrukturnya nonaktif, atau tambah penanda peran.

## N22. Pemutusan sesi bergantung pada driver sesi

Dua perilaku terukur (temuan tinjauan E-2 dan R1, direproduksi lagi di tahap perbaikan dengan `php -S`: driver `file` dan `database`, MariaDB sementara):

- **Driver `database` (bawaan proyek):** `PengelolaAkun::putusAkses` menghapus baris `sessions` akun itu. Permintaan berikutnya dari tab lama adalah tamu: halaman biasa dialihkan ke halaman masuk tanpa pesan khusus, dan permintaan Livewire dijawab 419 (terukur) sehingga Livewire menampilkan dialog bawaannya yang berbahasa Inggris ("This page has expired. Would you like to refresh the page?"; teks ada di `livewire.js`). Akses tetap terputus. Aktifkan kembali **tidak** menghidupkan sesi lama (barisnya sudah hilang).
- **Driver lain (`file`, `redis`, `cookie`):** tidak ada baris yang dihapus; `TolakAkunNonaktif` memutus sesi pada permintaan **pertama** sesudah dinonaktifkan (pesan Indonesia tampil). Bila akun diaktifkan kembali sebelum pemiliknya membuat satu permintaan pun, sesi lama hidup lagi (terukur: HTTP 200 pada `/profile`); cookie ingat-saya tetap mati karena `remember_token` diputar.

**Bawaan:** diterima dan didokumentasikan; tanpa kode tambahan. Rilis memeriksa `SESSION_DRIVER` produksi (bagian 14 dokumen L13B). Alasan tidak membalik ke "jangan hapus baris `sessions`" agar pesan Indonesia tampil: itu mengorbankan jaminan bahwa aktifkan kembali tidak menghidupkan sesi lama pada driver `database`. **Cara membalik:** penangan 419 berbahasa Indonesia di semua layout (menuntaskan dialog Inggris, juga bagi sesi yang kedaluwarsa biasa), atau penanda versi sesi per akun (menutup jendela aktifkan-kembali pada driver non-database); keduanya tugas terpisah.
