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
| `UserSeeder` | Kata sandi dibuat **hanya untuk akun baru**; akun yang sudah ada tidak diubah kata sandinya. Baris data yang memuat kunci berbau rahasia (`pass`, `secret`, `token`, `hash`, tak peka huruf besar) membatalkan seluruh seeding sebelum ada yang ditulis, supaya kata sandi tidak ditaruh kembali di repo. |
| `LMSContentSeeder` | `instructor@lms.com` memakai kata sandi hasil `SeedPasswords`, bukan bawaan factory. |
| Penayangan | Kata sandi akun baru dicetak **sekali** di konsol di akhir seeding (tabel email, peran, kata sandi). |
| Penjaga produksi | Semua seeder demo menolak berjalan di luar `local`/`testing` (lihat bagian berikutnya). |

## Cara developer seeding sekarang

```
APP_ENV=local di .env lokal, lalu:
php artisan migrate:fresh --seed
```

- Di akhir keluaran muncul tabel **Email | Peran | Kata sandi** untuk 15 akun (14 dari `users.json` + `instructor@lms.com`) dan peringatan bahwa isinya ditampilkan sekali dan tidak disimpan di mana pun. **Simpan sendiri** bila perlu; menjalankan ulang tidak menampilkannya lagi.
- `php artisan db:seed` kedua kali tidak membuat akun baru, tidak mengubah hash yang ada, dan hanya mencetak bahwa akun yang sudah ada tidak diubah kata sandinya. Lupa kata sandi lokal? Jalankan `migrate:fresh --seed` lagi, atau pakai alur "lupa kata sandi".
- **Opsional**, supaya semua akun baru memakai satu kata sandi yang Anda pilih sendiri: isi `SEED_USER_PASSWORD` di `.env` **lokal** (jangan di repo, jangan di `.env.example`). Minimal 12 karakter; yang lebih pendek ditolak sebelum ada yang ditulis (pesan tidak memuat nilainya). Konsol hanya memberi tahu bahwa nilai itu dipakai, tanpa menampilkannya.
- Jangan mengarahkan keluaran `db:seed` ke berkas log atau CI: kata sandi acak hanya dicetak ke layar.
- Pemanggilan lewat kode (`$this->seed()` di tes, atau `->run()` langsung tanpa konsol) tidak mencetak apa pun dan tidak error; kata sandi baru dapat dibaca lewat `SeedPasswords::issued()` selama proses berjalan.

## Penjaga produksi

Dipanggil sebagai **baris pertama `run()`** di setiap seeder demo (`DatabaseSeeder`, `UserSeeder`, `CategorySeeder`, `LMSContentSeeder`, `EnrollmentSeeder`, `SubmissionSeeder`, `LessonProgressSeeder`, `QuizAttemptSeeder`, `CertificateSeeder`) lewat trait `Database\Seeders\Concerns\SeederDemo`. Berlaku untuk `db:seed`, `db:seed --force`, `db:seed --class=...`, `migrate:fresh --seed`, `$this->seed()`, dan `->run()` langsung. Tanpa env, flag, atau konfigurasi untuk melewatinya (fail-closed).

1. **Lingkungan.** `strtolower(trim(APP_ENV))` harus `local` atau `testing`. `production`, `Production`, ` production `, `staging`, `prod`, kosong, atau nilai aneh lain: `RuntimeException` berbahasa Indonesia, tanpa menyentuh database, kode keluar CLI non-nol. Catatan: pertanyaan konfirmasi bawaan Laravel hanya mencegat label yang persis `production` dan dilewati oleh `--force`; penjaga ini menutup celah itu (mis. `Production`).
2. **Sabuk kedua** untuk kasus `APP_ENV` salah label: bila tabel `users` berisi **satu pun** akun yang emailnya bukan akun demo (daftar demo = email di `users.json` + `instructor@lms.com`, tak peka huruf besar), seeding ditolak seluruhnya. Pesannya hanya menyebut jumlah akun non-demo, tidak pernah email atau nama. Tabel kosong atau hanya berisi akun demo lolos, jadi `migrate:fresh --seed` dan menjalankan ulang tetap bekerja. Konsekuensinya: developer yang mendaftarkan akun sendiri di database lokal harus memakai `migrate:fresh --seed`, bukan `db:seed`.

**Pengecualian eksplisit:** `RoleMigrationSeeder` (migrasi peran lama; tidak membuat akun dan tidak memakai kata sandi) tidak diubah dan tetap bisa jalan di produksi. Pengecualian ini ditulis eksplisit di tes.

**Seeder baru wajib dijaga.** Tes `tests/Feature/Seeding/PenjagaSeedProduksiTest.php` menemukan seeder secara otomatis dari `database/seeders` dan gagal bila ada yang tidak menolak di produksi atau tidak memanggil `$this->pastikanSeedAman();` di baris pertama `run()`. Satu-satunya cara lolos dari tes itu adalah menambah `use SeederDemo;` dan baris tersebut (atau, bila memang tidak membuat akun/kata sandi, menambah pengecualian eksplisit di tes dan meminta tinjauan).

## Daftar pemeriksaan untuk pemilik

Bagian ini dijalankan **pemilik**, bukan developer.

**(a) Anggap kata sandi lama sudah bocor.** Menghapus berkas atau kuncinya **tidak menghapus riwayat git**: kata sandi lama tetap ada di komit `7b08c79` dan `a44459c`, dan di setiap klon dan fork yang pernah ada. Satu-satunya perbaikan yang sungguh-sungguh adalah memperlakukan keduanya sebagai bocor: pastikan **tidak ada akun di lingkungan mana pun** (produksi, staging, lokal yang dipakai bersama, layanan lain yang memakai kata sandi yang sama) yang masih memakainya. Ini mencakup kata sandi yang dipakai ulang di luar LMS.

**(b) Periksa produksi (baca-saja).** Jalankan di phpMyAdmin/cPanel:

```sql
SELECT id, name, email, created_at
FROM users
WHERE email LIKE '%@trilogika.id' OR email = 'instructor@lms.com';
```

Bila ada baris, itu akun demo di produksi. Ganti kata sandinya lewat alur "lupa kata sandi" atau panel admin, atau hapus akun demo yang tidak dipakai setelah memastikan ia tidak memegang data nyata (kursus, pendaftaran, sertifikat). **Jangan menjalankan `db:seed` untuk itu.** Bila tidak ada baris, tidak ada yang perlu dilakukan untuk poin ini.

**(c) `APP_ENV` produksi harus `production`.** Periksa `.env` di server: `APP_ENV=production` dan `APP_DEBUG=false`. Penjaga di atas tetap menolak label salah, tetapi `production` yang benar juga yang mengaktifkan pertanyaan konfirmasi bawaan Laravel dan berbagai pengaman lain.

**(d) Membersihkan riwayat adalah keputusan pemilik yang terpisah, bukan bagian PR ini.** Cara umumnya `git filter-repo` lalu force-push. Itu menimpa riwayat, membatalkan semua PR dan branch yang masih terbuka, dan **tidak** menghapus salinan di klon, fork, atau cache hosting git. Karena itu poin (a), bukan pembersihan riwayat, yang menutup risikonya.

**(e) Skrip harness uji tidak diubah di PR ini.** `docs/paket-c/harness-video-youtube/seed.php`, `docs/paket-c/harness-viewer-pdf/seed.php`, dan `docs/pr7-r2/harness-kuis-offline/seed.php` memuat kata sandi uji literal untuk akun `@example.test` di database sandbox lokal. Itu bukan akun produksi dan bukan nilai dari `users.json`; dicatat sebagai sisa.

## Bug lama yang ditemukan (belum diperbaiki di PR ini)

`EnrollmentSeeder`, `SubmissionSeeder`, `QuizAttemptSeeder`, dan `CertificateSeeder` mencari peserta dengan email `@lms.com` (mis. `student1@lms.com`), padahal `users.json` memakai `@trilogika.id`. Akibatnya baris data mereka tidak menemukan pengguna: `EnrollmentSeeder` mencetak peringatan "User not found", tiga lainnya melewatinya tanpa suara, dan `LessonProgressSeeder` yang bergantung pada pendaftaran juga tidak membuat apa-apa. Dicatat untuk perbaikan terpisah.

## Tes

`tests/Feature/Seeding/` (67 tes): data bebas kunci rahasia dan literal kata sandi; penjaga di semua seeder dan semua label lingkungan; sabuk akun non-demo; jalur bahagia (kata sandi tercetak lolos `Hash::check`, unik, tidak bocor ke `storage/logs`); idempoten; `SEED_USER_PASSWORD`; baris data berkunci rahasia; kata sandi bawaan factory tidak lagi dipakai. Semua nilai kata sandi di tes dibuat acak saat tes berjalan; tidak ada kata sandi sebagai fixture.
