# Seeder tanpa kata sandi di repo

## Masalah

`database/seeders/data/users.json` di `main` memuat 14 akun (1 admin, 3 instruktur, 10 peserta), semuanya `@trilogika.id`, lengkap dengan **kata sandi teks biasa** (bukan hash). Berkas itu masuk riwayat git lewat komit `7b08c79` ("Refactor seeders and add student viewing feature…") dan `a44459c` ("chore: update user cred."). Repo ini privat, tetapi riwayat git menyimpan isinya selamanya dan ikut ke setiap klon.

Akibat langsung di kode lama: `php artisan db:seed` di produksi akan **membuat** admin `superadmin@trilogika.id` dengan kata sandi yang diketahui siapa pun yang pernah membaca repo. `LMSContentSeeder` juga membuat `instructor@lms.com` lewat factory, yang kata sandi bawaannya (`password`) sudah publik.

## Apa yang berubah

| Area | Perubahan |
|---|---|
| `database/seeders/data/users.json` | Kunci `password` dihapus dari semua baris. Sisa: `name`, `email`, `role`. Email, nama, dan peran tidak berubah. |
| `Database\Seeders\Support\SeedPasswords` | Menerbitkan kata sandi saat seeding: acak 20 karakter huruf+angka, **unik per akun** (atau satu nilai dari `SEED_USER_PASSWORD`, lihat bawah). Catatan hanya di memori proses; tidak ditulis ke berkas, log, cache, atau database. |
| `config/seeding.php` | Satu kunci `password` = `env('SEED_USER_PASSWORD')`. Seeder membacanya lewat `config('seeding.password')`, bukan `env()`. |
| `UserSeeder` | Kata sandi dibuat **hanya untuk akun baru**; akun yang sudah ada tidak diubah kata sandinya. Tiap baris data hanya boleh berisi kunci `name`, `email`, `role` (daftar putih): kunci lain apa pun (`password`, `pwd`, `sandi`, `credential`, `token`, kunci bersarang, dst.) membatalkan seluruh seeding sebelum ada yang ditulis, supaya kata sandi tidak ditaruh kembali di repo. Berkas yang bukan daftar akun, atau baris tanpa `name`/`email`, juga ditolak sebelum menulis. |
| `LMSContentSeeder` | `instructor@lms.com` memakai kata sandi hasil `SeedPasswords`, bukan bawaan factory. |
| Penayangan | Kata sandi akun baru dicetak **sekali** di konsol di akhir seeding (tabel email, peran, kata sandi). |
| Penjaga produksi | Semua seeder demo menolak berjalan di luar `local`/`testing` (lihat bagian berikutnya). |

## Cara developer seeding sekarang

```
APP_ENV=local di .env lokal, lalu (HANYA pada database lokal yang kosong atau baru dibuat):
php artisan migrate:fresh --seed
```

- Di akhir keluaran muncul tabel **Email | Peran | Kata sandi** untuk 15 akun (14 dari `users.json` + `instructor@lms.com`) dan peringatan bahwa isinya ditampilkan sekali dan tidak disimpan di mana pun. **Simpan sendiri** bila perlu; menjalankan ulang tidak menampilkannya lagi.
- `php artisan db:seed` kedua kali tidak membuat akun baru, tidak mengubah hash yang ada, dan hanya mencetak bahwa akun yang sudah ada tidak diubah kata sandinya. Lupa kata sandi lokal? Jalankan `migrate:fresh --seed` lagi pada database lokal itu, atau ganti lewat panel admin (menu Users).
- **Opsional**, supaya semua akun baru memakai satu kata sandi yang Anda pilih sendiri: isi `SEED_USER_PASSWORD` di `.env` **lokal** (jangan di repo, jangan di `.env.example`, jangan di `phpunit.xml`; tes memeriksanya). Minimal 12 karakter; yang lebih pendek ditolak sebelum ada yang ditulis (pesan tidak memuat nilainya). Konsol hanya memberi tahu bahwa nilai itu dipakai, tanpa menampilkannya.
- **Mode senyap (`-q`/`--quiet`) ditolak** bila `SEED_USER_PASSWORD` tidak diisi dan akan ada akun baru: tabel tidak akan terlihat dan kata sandi acak tidak dapat dipulihkan, jadi seeding berhenti sebelum akun dibuat. Jalankan tanpa `-q`, atau isi `SEED_USER_PASSWORD`. Untuk skrip/CI, pakai `SEED_USER_PASSWORD`; jangan mengarahkan keluaran `db:seed` ke berkas log atau CI: kata sandi acak hanya dicetak ke layar.
- Pemanggilan lewat kode (`$this->seed()` di tes, atau `->run()` langsung tanpa konsol) tidak mencetak apa pun dan tidak error; kata sandi baru dapat dibaca lewat `SeedPasswords::issued()` selama proses berjalan.
- Bila seeding gagal di tengah jalan, kata sandi akun yang sempat dibuat tetap ditampilkan (sekali) sebelum galatnya muncul.

### Database lokal lama yang sudah pernah di-seed

Akun yang sudah ada **sengaja tidak diubah**. Akibatnya database lokal atau bersama yang di-seed dengan kode lama tetap memakai kata sandi lama yang bocor (dan `instructor@lms.com` tetap memakai kata sandi bawaan factory yang publik); menjalankan `db:seed` lagi hanya mencetak "tidak diubah". Per lingkungan:

- **Lokal (data boleh hilang):** bangun ulang dengan `php artisan migrate:fresh --seed`. Pastikan `.env` menunjuk ke database lokal Anda sendiri, bukan database server: `migrate:fresh` menghapus semua tabel.
- **Staging atau database bersama yang datanya harus dipertahankan:** jangan `migrate:fresh`. Ganti kata sandi tiap akun demo lewat panel admin (menu Users, bisa mengisi kata sandi baru), atau hapus akun demo yang tidak dipakai. Jangan mengandalkan "lupa kata sandi" untuk email demo: kotak surat `@trilogika.id`/`@lms.com` demo belum tentu ada.

## Penjaga produksi

Dipanggil sebagai **baris pertama `run()`** di setiap seeder demo (`DatabaseSeeder`, `UserSeeder`, `CategorySeeder`, `LMSContentSeeder`, `EnrollmentSeeder`, `SubmissionSeeder`, `LessonProgressSeeder`, `QuizAttemptSeeder`, `CertificateSeeder`) lewat trait `Database\Seeders\Concerns\SeederDemo`. Berlaku untuk `db:seed`, `db:seed --force`, `db:seed --class=...`, `migrate:fresh --seed`, `$this->seed()`, dan `->run()` langsung. Tidak ada variabel lingkungan, flag, atau kunci konfigurasi yang membuka penjaga ini (fail-closed); sumber penjaga diuji agar tidak membaca `env()`, `getenv()`, superglobal, atau konfigurasi selain `config('app.env')`.

1. **Lingkungan, dua sumber.** `strtolower(trim(...))` dari `app()->environment()` **dan** dari `config('app.env')` harus sama-sama `local` atau `testing`; bila salah satunya bukan, seeding ditolak. Dua sumber dipakai karena opsi bawaan artisan `--env=local` hanya menimpa `app()->environment()` pada proses itu, sedangkan `config('app.env')` tetap nilai `APP_ENV` yang sebenarnya: tanpa pemeriksaan kedua, `APP_ENV=production php artisan db:seed --env=local --force` lolos (terbukti saat peninjauan, lalu ditutup). `production`, `Production`, ` production `, `staging`, `prod`, kosong, atau nilai aneh lain: `RuntimeException` berbahasa Indonesia (memuat langkah perbaikan untuk developer lokal), tanpa menyentuh database, kode keluar CLI non-nol. Catatan: pertanyaan konfirmasi bawaan Laravel hanya mencegat label yang persis `production` dan dilewati oleh `--force`; penjaga ini menutup celah itu (mis. `Production`).
2. **Sabuk kedua** untuk kasus `APP_ENV` salah label: bila tabel `users` berisi **satu pun** akun yang emailnya bukan akun demo (daftar demo = email di `users.json` + `instructor@lms.com`, tak peka huruf besar), seeding ditolak seluruhnya. Pesannya hanya menyebut jumlah akun non-demo, tidak pernah email atau nama, dan **memerintahkan berhenti**: jangan menjalankan `migrate:fresh` atau `db:wipe` pada database itu (keduanya menghapus semua tabel, dan seeding baru lolos setelah tabel kosong). Tabel kosong atau hanya berisi akun demo lolos, jadi `migrate:fresh --seed` dan menjalankan ulang tetap bekerja pada database lokal. Konsekuensinya: developer yang mendaftarkan akun sendiri di database lokal harus memakai `migrate:fresh --seed` pada database lokal itu, bukan `db:seed`. Bila `users.json` tidak terbaca, penjaga menolak (bukan meloloskan).

**Batas penjaga (jujur).**

- Penjaga hanya menjaga langkah **seeding**. `php artisan migrate:fresh`, `migrate:refresh`, dan `db:wipe` tetap menghapus data bila dijalankan di database mana pun, termasuk di produksi: pada `migrate:fresh --seed` tabel sudah terhapus sebelum seeder menolak (kode keluar non-nol, tetapi data sudah hilang). Perintah itu tidak boleh dijalankan di produksi. Mengunci perintah destruktif di produksi (`DB::prohibitDestructiveCommands(...)` di `AppServiceProvider`) adalah keputusan pemilik di luar PR ini.
- Penjaga bukan kontrol akses. Orang yang dapat mengubah `.env` di server dapat mengubah `APP_ENV`; pada kasus itu hanya sabuk kedua yang menahan, dan ia **tidak** menahan bila `users` masih kosong atau hanya berisi akun demo. Karena itu poin (c) dan (b) di bawah tetap penting.

**Pengecualian eksplisit:** `RoleMigrationSeeder` (migrasi peran lama; tidak membuat akun dan tidak memakai kata sandi) tidak diubah dan tetap bisa jalan di produksi. Pengecualian ini ditulis eksplisit di tes.

**Seeder baru wajib dijaga.** Tes `tests/Feature/Seeding/PenjagaSeedProduksiTest.php` menemukan seeder secara otomatis dari **seluruh** `database/seeders` (folder mana pun, termasuk `Support/` dan `Concerns/`; yang disaring hanya kelas yang bukan turunan `Seeder`) dan gagal bila ada yang tidak menolak di produksi atau tidak memanggil `$this->pastikanSeedAman();` di baris pertama `run()`. Satu-satunya cara lolos dari tes itu adalah menambah `use SeederDemo;` dan baris tersebut (atau, bila memang tidak membuat akun/kata sandi, menambah pengecualian eksplisit di tes dan meminta tinjauan).

## Daftar pemeriksaan untuk pemilik

Bagian ini dijalankan **pemilik**, bukan developer.

**(a) Anggap kata sandi lama sudah bocor.** Menghapus berkas atau kuncinya **tidak menghapus riwayat git**: kata sandi lama tetap ada di komit `7b08c79` dan `a44459c`, dan di setiap klon dan fork yang pernah ada. Satu-satunya perbaikan yang sungguh-sungguh adalah memperlakukan keduanya sebagai bocor: pastikan **tidak ada akun di lingkungan mana pun** (produksi, staging, lokal yang dipakai bersama, layanan lain yang memakai kata sandi yang sama) yang masih memakainya. Ini mencakup kata sandi yang dipakai ulang di luar LMS.

**(b) Periksa produksi (baca-saja).** Jalankan di phpMyAdmin/cPanel. Kueri memakai **daftar email persis** akun demo (14 dari `users.json` + `instructor@lms.com`), bukan pola domain, karena domain `@trilogika.id` juga dipakai akun nyata:

```sql
SELECT id, name, email, created_at
FROM users
WHERE LOWER(email) IN (
  'superadmin@trilogika.id', 'instructor@trilogika.id', 'alice@trilogika.id', 'bob@trilogika.id',
  'charlie@trilogika.id', 'david@trilogika.id', 'eve@trilogika.id', 'mike@trilogika.id',
  'sarah@trilogika.id', 'student1@trilogika.id', 'student2@trilogika.id', 'student3@trilogika.id',
  'student4@trilogika.id', 'student5@trilogika.id', 'instructor@lms.com'
);
```

Baris yang muncul adalah akun yang **cocok persis dengan daftar demo**; itu belum tentu akun yang tidak dipakai (bisa saja ada yang memakainya sungguhan, mis. `superadmin@trilogika.id`). Untuk tiap baris: ganti kata sandinya lewat panel admin (menu Users) atau hapus bila tidak dipakai, setelah memastikan ia tidak memegang data nyata (kursus, pendaftaran, sertifikat). **Jangan menjalankan `db:seed` untuk itu.** Bila tidak ada baris, tidak ada yang perlu dilakukan untuk poin ini.

Yang **bukan** akun demo dan jangan diubah atau dihapus berdasarkan kueri ini: `integration@trilogika.id` (akun bot "System Integration Bot" yang dibuat `php artisan integration:generate-token` dan memegang token API untuk Web Utama, tabel `personal_access_tokens`) serta akun staf nyata mana pun di domain `@trilogika.id`. Sebelum menghapus akun demo apa pun, periksa juga bahwa ia tidak memegang token di `personal_access_tokens`.

**(c) `APP_ENV` produksi harus `production`.** Periksa `.env` di server: `APP_ENV=production` dan `APP_DEBUG=false`. Penjaga di atas tetap menolak label salah, tetapi `production` yang benar juga yang mengaktifkan pertanyaan konfirmasi bawaan Laravel dan berbagai pengaman lain.

**(d) Membersihkan riwayat adalah keputusan pemilik yang terpisah, bukan bagian PR ini.** Cara umumnya `git filter-repo` lalu force-push. Itu menimpa riwayat, membatalkan semua PR dan branch yang masih terbuka, dan **tidak** menghapus salinan di klon, fork, atau cache hosting git. Karena itu poin (a), bukan pembersihan riwayat, yang menutup risikonya.

**(e) Pembuat akun lain dengan kata sandi yang dikenal tidak diubah di PR ini.** Dicatat sebagai sisa; perbaikannya untuk PR terpisah:

- `docs/paket-c/harness-video-youtube/seed.php` dan `docs/paket-c/harness-viewer-pdf/seed.php` membuat akun `@example.test` dengan kata sandi uji literal dan **tidak punya penjaga `APP_ENV`** (tidak menolak di luar lokal/uji): jangan dijalankan di produksi atau database yang bukan sandbox. `docs/pr7-r2/harness-kuis-offline/seed.php` memuat kata sandi uji literal juga, tetapi menolak di luar `local`/`testing` dan menolak database yang bukan sandbox.
- `database/factories/UserFactory.php` memakai kata sandi bawaan `password`. Factory dapat dipanggil lewat `php artisan tinker` di lingkungan mana pun, termasuk produksi: jangan membuat user dengan factory di sana.

Semuanya bukan akun produksi dan bukan nilai dari `users.json`.

## Bug lama yang ditemukan (belum diperbaiki di PR ini)

`EnrollmentSeeder`, `SubmissionSeeder`, `QuizAttemptSeeder`, dan `CertificateSeeder` mencari peserta dengan email `@lms.com` (mis. `student1@lms.com`), padahal `users.json` memakai `@trilogika.id`. Akibatnya baris data mereka tidak menemukan pengguna: `EnrollmentSeeder` mencetak peringatan "User not found", tiga lainnya melewatinya tanpa suara, dan `LessonProgressSeeder` yang bergantung pada pendaftaran juga tidak membuat apa-apa. Dicatat untuk perbaikan terpisah.

## Tes

`tests/Feature/Seeding/`: data bebas kunci rahasia dan literal kata sandi (termasuk `config/seeding.php`, `.env.example`, `phpunit.xml`; nilai bawaan `config/seeding.php` dievaluasi tanpa env dan harus `null`); penjaga di semua seeder dan semua label lingkungan, termasuk kasus `app()->environment()` berbeda dari `config('app.env')`; sabuk akun non-demo dan pesannya; penemuan seeder tanpa melewati folder mana pun; jalur bahagia (kata sandi tercetak lolos `Hash::check`, unik, tidak bocor ke `storage/logs`, `error_log`, atau cache); idempoten; `SEED_USER_PASSWORD`; mode senyap; tayangan kata sandi tetap muncul bila seeding gagal di tengah; baris data berkunci rahasia atau berbentuk salah; kata sandi bawaan factory tidak lagi dipakai; pembangkit kata sandi bukan PRNG berbenih. Semua nilai kata sandi di tes dibuat acak saat tes berjalan; tidak ada kata sandi sebagai fixture.
