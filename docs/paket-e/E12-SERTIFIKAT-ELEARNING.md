# E12 — Sertifikat e-learning (Paket E, Gelombang 2)

Spesifikasi: `docs/INSTRUKSI-DEV-KONVERSI-HALAMAN-PROGRAM.md` bagian 8.6. Dokumen ini mencatat apa yang berubah, apa yang SENGAJA tidak berubah, dan langkah rilis.

## Data (aditif)

| Kolom | Arti |
|---|---|
| `courses.is_self_paced` (bawaan `false`) | Kursus e-learning mandiri: Post-Test yang boleh diulang tanpa batas percobaan. Admin menyalakan per kursus. |
| `courses.material_basis` | "Dasar Materi (Based on)" di halaman 2 sertifikat; kosong = baris tidak dicetak. |
| `course_modules.title_en` | Judul modul bahasa Inggris (isian "Judul modul (English)" di kurikulum); kosong = baris keduanya tidak dicetak. |
| `certificates.content_snapshot` (JSON) | Daftar modul (judul, judul EN) dan dasar materi yang DIBEKUKAN saat terbit. `NULL` = sertifikat format lama (semua yang sudah ada). |

## Yang berubah untuk sertifikat BARU

- **Predikat** (`CourseGrade::determineGrade`): Very Good 85–100, Good 70–84, Sufficient 60–69; di bawah 60 "Belum memenuhi" (bukan predikat kelulusan). Nama lama dihapus dari semua tampilan dan kode; satu-satunya sisa adalah pemetaan warna data lama di `CourseGrade` dan catatan validasi di `CertificateSnapshot`. Sertifikat tidak terbit di bawah 60 walau `passing_grade` kursus diatur lebih rendah (`CourseGrade::MIN_CERTIFICATE_SCORE`).
- **Templat 2 halaman** (`livewire/certificate/show-elearning.blade.php`): halaman 1 "For successfully completing the self-paced e-learning course titled …"; halaman 2 "Course Content" (logo, kode, nama, Dasar Materi, tabel modul dengan status Completed, nilai akhir, predikat + skala "85–100", format "Self-paced e-learning" (keputusan pemilik 17 Des 2026: tanpa "(no live sessions)"; `CertificateSnapshot::FORMAT`, sama di PDF halaman 1–2 dan halaman validasi), QR). Daftar modul panjang mengalir ke halaman berikutnya di dalam bingkai.
- **Isi dibekukan saat terbit** (`CertificateSnapshot`): mengedit kurikulum, judul modul, atau Dasar Materi sesudahnya tidak mengubah PDF maupun halaman validasi.
- **Halaman validasi** (`/certificate/validate/{uuid}`) menampilkan format, dasar materi, dan daftar modul dari snapshot. Pencarian lewat nomor tetap hanya data tersamarkan (tanpa daftar modul).
- **Halaman selesai** untuk materi selesai tetapi nilai belum cukup: nilai akhir dan minimum, nilai terbaik Post-Test, unit dan kuis yang skornya rendah, tombol "Ulangi Post-Test" (atau saran menghubungi instruktur bila kesempatan kursus biasa habis) dan "Ulangi Pembelajaran".

## Yang SENGAJA tidak berubah (sertifikat lama)

- `certificates.grade`, `final_score`, kode, UUID, tanggal terbit: tidak ditulis ulang oleh migrasi, kode, maupun perintah apa pun.
- PDF sertifikat lama tetap memakai `show.blade.php` (tidak disentuh). Sidik jari cache PDF sertifikat lama identik dengan sebelumnya (kunci tambahan hanya untuk sertifikat bersnapshot), jadi PDF tersimpan dan ETag-nya tidak berubah. Ada tes yang menguncinya.
- Halaman validasi sertifikat lama: format saja; bila predikat lamanya "Kompeten" ditambah catatan "Sertifikat e-learning mandiri (bukan sertifikat kompetensi BNSP)". Catatan mengikuti **predikat**, bukan ada/tidaknya snapshot, jadi tetap ada setelah `certificates:reissue`.
- **Hitung ulang nilai massal** (`GradingService::recalculateCourseGrades`, tombol admin "Hitung Ulang Semua" dan "Hitung ulang" per peserta) **melewati peserta yang sudah punya sertifikat**: predikat di baris nilai mereka dipakai sertifikat lama. Admin diberi tahu berapa yang dilewati.

## Perintah `certificates:reissue {nomor} [--dry-run] [--force]`

Membangun ulang PDF sertifikat LAMA dengan templat baru tanpa mengubah kode, UUID, tanggal terbit, nilai akhir, dan predikat (diperiksa; bila berubah perintah gagal dan mencatat log kritis). **Hanya atas permintaan pemilik; selalu `--dry-run` dulu.** Tanpa `--force` perintah meminta konfirmasi (jawaban bawaan "tidak"; di terminal non-interaktif tidak ada yang berubah). Catatan: isi halaman 2 diambil dari kurikulum SAAT perintah dijalankan, bukan saat sertifikat terbit (sertifikat lama tidak punya snapshot). Sertifikat yang sudah berformat baru tidak disentuh.

## Nilai akhir dihitung ulang untuk peserta yang belum bersertifikat (audit E12-1)

Nilai akhir dulu hanya dihitung saat Post-Test dikumpulkan, sehingga peserta yang lulus Post-Test tetapi nilai akhirnya di bawah 60 karena rata-rata kuis rendah tidak pernah mendapat sertifikat walau kuisnya sudah diperbaiki (sampai admin menekan "Hitung ulang"). Kini `CertificateService::refreshGradeBeforeIssue()` menghitung ulang nilai (`GradingService::updateCourseGrade`) sebelum kelayakan diperiksa, dipanggil dari `issueCertificateIfCompleted()` (halaman selesai) dan `Show::checkCourseCompletion()` (halaman kelas). Dilewati bila peserta **sudah punya sertifikat** (baris nilai dan predikat sertifikat tidak disentuh) atau materinya **belum selesai** (tidak membuat baris nilai kosong).

## Tampilan nilai

`CourseGrade::formatScore()` mencetak sampai 2 desimal tanpa nol berlebih ("84.99", "85", "69.5") di PDF halaman 2, halaman selesai, dan halaman belum lulus. Sebelumnya 84,99 tercetak "85,0" di samping predikat "Good" (sama untuk 69,99 dan 59,96).

## Penyaring admin

Penampil nilai kursus punya opsi "Predikat lama (sebelum E12)" (`CourseGrade::legacyGrades()`; nama predikat lama tetap hanya di model `CourseGrade`).

## Post-Test tanpa batas (keputusan pemilik 16 Des 2026)

- `PostTest::maxAttempts(): ?int` → `null` (tanpa batas) untuk Post-Test yang boleh diulang pada kursus `is_self_paced`. Pre-Test dan Post-Test tanpa opsi ulang tetap 1 kali di semua kursus; kursus yang bukan e-learning mandiri tetap memakai `max_attempts` (bawaan 2, standar asesmen BNSP).
- Penjaga di server ikut: `canUserRetry`, `remainingAttempts` (`null` = tanpa batas), `ProtectsTestAttempt::isDuplicateAttempt`, `retryDrawsDiffer`. Percobaan kedua selagi satu masih berjalan tetap ditolak (sudah ada).
- Tampilan: pemain Post-Test ("percobaan ke-N", tanpa "sisa kesempatan"), pengaturan Post-Test admin ("Tanpa batas" untuk kursus mandiri).
- Nilai memakai skor terbaik; sertifikat terbit sekali (tidak berubah bila mengulang sesudahnya).

## Langkah rilis

1. Migrasi lebih dulu (aditif; tidak mengubah perilaku sampai admin mengisi data).
2. Admin: nyalakan "E-learning mandiri" untuk kursus yang dimaksud (mulai dari `professional-trainer`), isi "Dasar Materi", dan isi "Judul modul (English)" per modul. Tanpa itu sertifikat baru tetap terbit (baris Dasar Materi dan judul EN hanya tidak dicetak).
3. Templat 2 halaman berlaku untuk SEMUA sertifikat yang terbit sesudah rilis, termasuk kursus yang tidak ditandai e-learning mandiri; kalimat "self-paced e-learning" ikut tercetak (keputusan pemilik: memang untuk semua sertifikat baru; penanda "e-learning mandiri" hanya mengatur batas percobaan Post-Test). Tandai kursus dengan benar sebelum rilis bila ada kursus yang bukan e-learning mandiri.
4. Sesudah rilis, klaim "(2 halaman)" di halaman program boleh dinyalakan lewat `PROGRAM_CERTIFICATE_TWO_PAGES=true` (satu keputusan rilis akhir, bersama `MIDTRANS_CARRY_METHOD` dan kode alumni).
