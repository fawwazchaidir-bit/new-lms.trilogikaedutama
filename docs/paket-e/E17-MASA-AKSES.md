# E17 — Masa akses 12 bulan (Paket E, Gelombang 2)

Spesifikasi: `docs/INSTRUKSI-DEV-KONVERSI-HALAMAN-PROGRAM.md` bagian 8.12. Dokumen ini mencatat apa yang berubah, daftar titik akses yang diaudit, dan langkah rilis.

## Data (semua aditif, nullable, tanpa isi data lewat migrasi)

| Kolom | Arti |
|---|---|
| `enrollments.expires_at` | Batas akses (kolom `datetime`, bukan `timestamp`: tanggal setelah 2038 tetap tersimpan). `NULL` = tanpa batas (semua enrollment lama, dan peserta dari web utama selama `WEB_ENROLL_ACCESS_DAYS` kosong; lihat L-8). |
| `enrollments.expiry_reminded_for` | Nilai `expires_at` yang sudah dikirimi pengingat 30 hari (idempotensi per masa akses). Juga `datetime`. |
| `courses.access_duration_days` | Lama akses sekali beli. `NULL` = tanpa batas. Admin mengisi `365` (Admin → Edit kursus → Masa Akses) **setelah** deploy dan QA. |

## Aturan

- **Satu syarat akses**: `Enrollment::scopeGrantsAccess()` = status `active`/`completed` DAN (`expires_at` NULL atau di masa depan). `scopeEnrolled()` = status saja (daftar "kelas saya", sertifikat). `scopeExpired()` = terdaftar tetapi habis.
- **Pembelian lewat checkout LMS** (kursus, bundle, gratis): `Enrollment::grantByPurchase()`. Baru atau diaktifkan lagi dari `cancelled`: sekarang + durasi. Masih aktif: tanggal habis + durasi. Baris yang baru dibuat (termasuk oleh permintaan lain sepersekian detik sebelumnya, mis. klik ganda pada kursus gratis) tidak diperpanjang lagi, jadi tidak pernah 24 bulan; kunci baris langsung `lockForUpdate`, tidak naik dari kunci bersama. Sudah habis: sekarang + durasi. Akses tanpa batas (`NULL`) tetap tanpa batas, jadi pembelian **tidak pernah memperpendek** akses. Kursus tanpa durasi: tanpa batas. Dipanggil hanya saat transaksi berpindah ke lunas (di bawah kunci baris transaksi), jadi webhook ulang tidak memperpanjang dua kali.
- **Web utama (`POST /api/v1/enroll`)**: `expires_at = NULL`, juga bila sebelumnya terbatas atau sudah habis. **Diubah oleh L-8 (opsional, bawaan tidak berubah):** bila env `WEB_ENROLL_ACCESS_DAYS` diisi (pemilik: 730), enrollment BARU berlaku sekarang + N hari, sedangkan enrollment yang sudah ada tidak diubah sama sekali (tanpa batas tetap tanpa batas, yang berbatas tidak direset dan tidak diperpanjang). Selama env kosong, aturan di atas berlaku persis seperti sebelumnya. Rincian, langkah menyalakan, dan usulan keputusan: `docs/paket-e/L8-AKSES-WEB-2-TAHUN.md` dan `docs/paket-e/USULAN-KEPUTUSAN-L8.md`.
- **Email pendaftaran** (`NewEnrollmentNotification`, L-9): tiga kalimat menurut enrollment dan kursusnya (hari kalender WIB, tanpa jam). `expires_at` terisi dan kursus dapat diperpanjang di LMS: "Akses ke semua materi kursus sampai {tanggal}. Perpanjangan tersedia di LMS menjelang masa akses berakhir."; `expires_at` kosong: "Akses ke semua materi kursus tanpa batas waktu."; terisi pada kursus yang tidak dapat diperpanjang (draf, gratis, tanpa lama akses): "... sampai {tanggal}. Hubungi admin untuk perpanjangan." Kalimat "Akses selamanya" sudah tidak ada. Berlaku untuk semua penerima (peserta web berbatas, pembeli LMS, kursus gratis, pendaftaran manual). Kapan email dikirim tidak berubah: hanya saat enrollment baru atau status berubah, jadi perpanjangan murni tidak mengirimnya lagi. Rincian: `docs/paket-e/L9-PERPANJANGAN-PESERTA-WEB-DAN-TEKS-AKSES.md`.
- **Pendaftaran manual admin**: tanpa batas kecuali admin memilih tanggal (akhir hari WIB). Admin bisa mengubah atau menghapus batas dari tabel (kolom "Akses s.d.").
- **Perpanjangan dalam 30 hari terakhir** (keputusan pemilik): bila `expires_at` terisi dan sisa akses <= `checkout.renewal_window_days` (env `RENEWAL_WINDOW_DAYS`, bawaan 30, sama dengan jendela email pengingat), tombol "Perpanjang Akses" tampil di samping "Lanjutkan Belajar" di halaman program (kartu beli, bar ponsel, penutup, plus banner "Akses kelas Anda berlaku sampai"), di sidebar halaman kelas, dan di dasbor; juga setelah habis. Checkout tidak lagi mengarahkan ke kelas pada kondisi itu (kursus dan bundle), dan perpanjangannya dihitung dari tanggal habis (bukan dari tanggal beli) bila masih berlaku. Akses tanpa batas (`NULL`) tidak pernah menampilkan tombol dan tidak bisa dibeli ulang. Halaman kelas selalu menampilkan "Akses berlaku s.d. {tanggal}" untuk akses berbatas. Kursus yang tidak diterbitkan tetap mengarahkan pemiliknya ke kelas. **L-9 (keputusan pemilik U-7): tombol, checkout perpanjangan, dan tautan email pengingat hanya untuk kursus yang `Course::renewableInLms()` (terbit, `price` > 0, `access_duration_days` > 0).** Pada kursus draf, gratis, atau tanpa lama akses, peserta berbatas yang masuk jendela atau sudah habis tidak melihat tombol: ada teks "Masa akses Anda berakhir {tanggal}. Hubungi admin untuk perpanjangan." dengan tautan WhatsApp admin (tersembunyi bila `ADMIN_WHATSAPP` kosong), checkout lewat URL dialihkan ke kelas dengan pesan yang sama (bukan 404, tanpa transaksi, tanpa akses gratis atau tanpa batas), dan bundel yang akan memperpanjang atau melepas batas kursus seperti itu ditolak.
- **Penjaga aksi Livewire**: `App\Livewire\Hooks\EnforceCourseAccess` menolak (403) aksi kuis, pre-test, dan post-test dari tab lama setelah akses habis. Hook didaftarkan di `AppServiceProvider::register()` lewat `ComponentHookRegistry::register()`: Livewire memasang hook yang SUDAH terdaftar saat boot-nya, sehingga pendaftaran di `boot()` aplikasi terlambat dan tidak pernah tersambung. Tesnya harus lulus saat dijalankan sendirian (`--filter=test_kuis_pre_test_dan_post_test_menolak_aksi_dari_tab_lama_setelah_akses_habis`).
- **Setelah habis**: materi, kuis, pre/post-test, tugas, dan unduhan terkunci dengan pesan "Masa akses kelas berakhir pada {tanggal}"; halaman program menampilkan tombol "Perpanjang Akses" ke checkout kursus yang sama. Nilai, progres, dan sertifikat tidak dihapus. Sertifikat yang sudah terbit tetap bisa diunduh dan divalidasi (tidak bergantung enrollment); halaman "selesai" menampilkan sertifikat yang sudah ada tetapi tidak menerbitkan yang baru. Pelajaran pratinjau tetap terbuka, seperti untuk pengunjung biasa.

## Daftar titik akses yang diaudit

| Titik akses | Berkas | Cara menjaga |
|---|---|---|
| Halaman kelas (pelajaran, pre-test, post-test, tugas akhir) | `Livewire/Classroom/Show.php` (`mount`) | `Enrollment::...->grantsAccess()`; yang habis diarahkan ke halaman program dengan pesan tanggal |
| Aksi di tab kelas yang masih terbuka (selesai, kirim tugas, progres) | `Show::hydrate()` | akses dibaca ulang tiap permintaan Livewire; hilang = 403 |
| Pencatatan progres | `Show::toggleComplete` | `grantsAccess()` (sudah ada) |
| Kuis pelajaran | `Livewire/Classroom/QuizPlayer.php` | hook `Livewire/Hooks/EnforceCourseAccess` (tiap permintaan) |
| Pre-test | `Livewire/Classroom/PreTestPlayer.php` | hook yang sama |
| Post-test | `Livewire/Classroom/PostTestPlayer.php` | hook yang sama |
| Tugas akhir | `Livewire/Classroom/SubmissionForm.php` (`submit`) | sebelumnya `whereIn('status', ['active','completed'])`, kini `grantsAccess()` |
| Dokumen PDF pelajaran | `Http/Controllers/LessonDocumentController.php` | `grantsAccess()` (sudah ada, kini ikut masa akses) |
| Unduhan berkas tugas pelajaran | `Http/Controllers/LessonTaskDownloadController.php` | `grantsAccess()` (sama) |
| Halaman program (tombol Lanjutkan/Beli/Perpanjang) | `Http/Controllers/CourseController.php` | `grantsAccess()`; yang habis melihat "Perpanjang Akses" |
| Checkout kursus dan bundle ("sudah terdaftar") | `Http/Controllers/CheckoutController.php` (2 tempat) | `grantsAccess()`: yang habis tidak ditolak, bisa beli ulang |
| Halaman selesai / sertifikat | `Livewire/Course/Completion.php` | `enrolled()` untuk melihat sertifikat yang ada; `hasAccess()` untuk menerbitkan |
| Dasbor siswa | `Livewire/User/Dashboard.php` | `enrolled()`: kelas habis tetap tampil dengan "Perpanjang akses" |
| Admin: pendaftaran manual | `Livewire/Admin/ManualEnrollment.php` | tanggal opsional, ubah batas, kolom "Akses s.d." |
| Email pendaftaran | `Notifications/NewEnrollmentNotification.php`, `resources/views/emails/new-enrollment.blade.php` | `accessLine()`: tiga kalimat resmi: tanggal habis + perpanjangan di LMS, tanggal habis + hubungi admin (kursus tidak dapat diperpanjang), atau tanpa batas waktu (L-9) |
| Syarat "dapat diperpanjang di LMS" | `Models/Course.php` (`renewableInLms()`), `Support/AccessRenewal.php`, `CheckoutController` (`show`, `showBundle`), `CourseController`, `Classroom/Show`, `Course/Completion`, dasbor, komponen program, email pengingat | satu syarat: terbit, `price` > 0, `access_duration_days` > 0; selain itu teks + tautan admin, bukan tombol (L-9) |
| API web utama | `Http/Controllers/Api/EnrollmentApiController.php` | `expires_at = NULL`; dengan `WEB_ENROLL_ACCESS_DAYS` terisi: baris baru sekarang + N hari, baris yang ada tidak diubah (L-8, `grantAccess()`) |
| Pengingat belajar dan tugas akhir (D1) | `Console/Commands/SendReminderNotifications.php` | `grantsAccess()`: peserta yang habis tidak diingatkan |
| Sertifikat (PDF, validasi) | `CertificatePdfController`, `Livewire/Certificate/Validate` | tidak bergantung enrollment (tidak diubah) |
| Unduh tugas akhir milik sendiri | `SubmissionDownloadController` | tidak bergantung masa akses (berkas milik peserta; tidak diubah) |

Tes `tidak_ada_pemeriksaan_akses_mentah_di_luar_model_enrollment` memindai `app/` agar pola lama `whereIn('status', ['active','completed'])` tidak muncul lagi di luar model.

## Pengingat 30 hari

`php artisan enrollments:remind-expiring [--dry-run] [--limit=N] [--days=N]` (`--days` bawaan = `RENEWAL_WINDOW_DAYS`, 30). Tombol di email mengarah ke checkout perpanjangan; sisa hari dihitung menurut kalender WIB. Pola D1: batas per eksekusi, jeda antar email, dilewati bila job pengingat sebelumnya belum habis, idempoten per enrollment per masa akses. **Tidak dijadwalkan di kode**; dijalankan manual sampai pemilik memasang `schedule:run` atau cron tersendiri (`docs/ops/CRON-CPANEL.md` bagian 11 memuat baris cron yang disarankan, belum dipasang). Peserta web berbatas (L-8, `WEB_ENROLL_ACCESS_DAYS=730`) ikut diingatkan seperti pembeli LMS; yang tanpa batas tidak (dibuktikan ujung ke ujung di L-9).

## Langkah rilis

1. Migrasi lebih dulu (aditif; tidak mengubah perilaku apa pun selama `access_duration_days` kosong).
2. **Segera setelah deploy**, isi `access_duration_days = 365` untuk kursus e-learning (Admin → Edit kursus). Selama kolom ini kosong, halaman program dan ringkasan checkout menyebut "Akses tanpa batas waktu" (benar untuk keadaan itu), bukan "12 bulan". Hanya pembelian SETELAH diisi yang mendapat batas; enrollment yang sudah ada tetap tanpa batas.
3. Bila perlu, ubah `RENEWAL_WINDOW_DAYS` di `.env` produksi (bawaan 30; tidak ada rahasia di nilai ini).
4. QA: beli satu kursus di sandbox, cek `Akses berlaku s.d.` di layar sukses dan dasbor; ubah `expires_at` ke kemarin lewat admin dan pastikan kelas terkunci, sertifikat tetap bisa dibuka, dan "Perpanjang Akses" membuka checkout.
