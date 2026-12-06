# Instruksi Developer — Tindak Lanjut Paket B

- **Konteks:** hasil review laporan Paket B dan "Penyimpangan dari instruksi". Semua penyimpangan diterima; dokumen ini hanya memuat **tindak lanjut** yang masih harus dikerjakan sebelum PR #2 di-merge dan migrasi dijalankan di produksi.
- **Estimasi total:** ±2,5 jam kerja + 1 pengecekan data produksi (read-only).
- **Cara membaca dokumen ini dari sesi lain:**

  ```bash
  git fetch origin claude/lucid-pasteur-wjmdav
  git show origin/claude/lucid-pasteur-wjmdav:docs/INSTRUKSI-DEV-PAKET-B-LANJUTAN.md
  ```

## Ringkasan pekerjaan (urut dari yang tercepat)

| # | Pekerjaan | Dikerjakan di | Est. | Mengubah kode? |
|---|---|---|---|---|
| T1 | Perbaiki judul dan deskripsi PR #2 | GitHub (PR #2) | 10 mnt | tidak |
| T2 | Koreksi `docs/INSTRUKSI-DEV-PAKET-B.md` (3 titik) | branch `claude/lucid-pasteur-wjmdav` (PR #3) | 15 mnt | tidak (dokumen) |
| T3a | Laporan status transaksi produksi (angka dasar pendapatan) | phpMyAdmin produksi, **baca-saja** | 15 mnt | tidak |
| T3b | Tes untuk perhitungan pendapatan | branch `claude/gallant-ritchie-60jv3e` (PR #2) | 30 mnt | ya (tes) |
| T4 | Hardening B5: balapan pembuatan user baru | branch PR #2 | 45 mnt | ya |
| T5 | Latihan migrasi di salinan database produksi | **lokal**, bukan server | 45 mnt | tidak |

**Urutan kerja yang disarankan:** T1 dulu (agar reviewer tidak tertipu deskripsi lama), lalu T2, T3a, T3b, T4, dan terakhir T5. Setelah T3b dan T4 menambah commit, **perbarui tabel commit di deskripsi PR #2** (satu baris per commit baru).

## Aturan main

1. Jangan `force-push` ke branch mana pun. Jangan commit langsung ke `main`.
2. Jangan men-deploy atau menjalankan migrasi di produksi. Itu menunggu persetujuan pemilik setelah seluruh dokumen ini selesai.
3. T3a hanya boleh **SELECT**. Jangan mengubah data (status transaksi lama jangan "dirapikan" dulu).
4. Dump database produksi berisi data pribadi siswa (nama, email, telepon, alamat). Simpan hanya di laptop yang terenkripsi, jangan masuk repo, chat, tiket, atau penyimpanan cloud publik, dan hapus setelah T5 selesai.
5. Jangan menempel `.env`, kunci Midtrans, atau kredensial database ke chat, tiket, atau commit.
6. Satu pekerjaan kode = satu commit, pesan berawalan `Tindak lanjut B:`. Jalankan `php artisan test` sebelum dan sesudah; semua harus hijau (basis saat ini: 330 lulus).

---

## T1 — Perbaiki judul dan deskripsi PR #2 (10 menit)

**Masalah.** PR #2 masih berjudul "Paket A1–A3" dan deskripsinya menulis "Tidak ada migrasi dan tidak ada perubahan dependency", padahal branch memuat 9 commit (A1–A3 + B1–B5 + satu lanjutan B3) dan **satu migrasi**. Reviewer yang hanya membaca deskripsi akan keliru menilai risikonya.

**Langkah.**

1. Ubah judul menjadi: `Paket A + B: perbaikan keamanan dan integritas pendapatan (A1–A3, B1–B5)`.
2. Ganti seluruh deskripsi dengan templat berikut. Sesuaikan hanya angka yang berubah (jumlah tes) dan baris commit baru dari T3b/T4:

   ```markdown
   ## Ringkasan

   Paket A (A1–A3) dan Paket B (B1–B5) dari `docs/INSTRUKSI-DEV-PAKET-A.md` dan
   `docs/INSTRUKSI-DEV-PAKET-B.md` (ada di PR #3). Satu commit per item agar bisa di-revert terpisah.
   **PR ini membawa 1 migrasi database (B3).** Migrasi TIDAK otomatis berjalan saat merge;
   jangan dijalankan sebelum backup dan pengecekan duplikat (lihat "Urutan setelah merge").

   | Item | Commit | Isi |
   |---|---|---|
   | A1 | 282f895 | Hapus route `/test-notification` dan `public/error_log` |
   | A2 | badddaa | `Api/AuthController`: 401 (bukan 500), pesan generik, route POST, throttle |
   | A3 | 468f12b | `ApiKeyMiddleware`: `config()`, `hash_equals`, fail-closed |
   | B1 | a6ab857 | Batasi instruktur: transaksi, promo, bank soal kuis, tugas akhir |
   | B2 | 72604ce | Kepemilikan transaksi (policy, 404) + kode transaksi ULID |
   | B3 | 106d264 | `Enrollment::grant()`, filter `grantsAccess`, **migrasi kunci unik** |
   | B3 lanjutan | 08f0971 | Halaman kursus dan picker enrollment manual ikut filter akses |
   | B4 | 3543bf1 | Satu jalur "lunas" idempoten (webhook = redirect = admin) |
   | B5 | 3015241 | API enroll/reset password mengirim tautan atur-password |
   | (tambahkan baris untuk commit T3b dan T4) | | |

   ## Perubahan di luar instruksi (sudah ditinjau dan diterima)

   - Migrasi B3: `down()` memulihkan indeks foreign key dulu (versi dokumen gagal saat rollback).
   - B4: pendapatan dashboard menghitung `paid` dan `success`; transaksi lunas (kedua ejaan)
     tidak bisa dihapus; opsi modal ubah status admin menjadi "Lunas".
   - B5: notifikasi enrollment dikirim setelah commit.
   - Branch ditumpuk di atas Paket A (bukan dari `main` setelah A merge).

   ## Pengujian

   `php artisan test` (MySQL): 233 → 249 (setelah A) → 330 (setelah B) lulus, 0 gagal.
   Belum diuji: sandbox Midtrans "tutup tab sebelum redirect", SMTP asli, dan data produksi
   (butuh akses produksi dan kredensial pemilik).

   ## Cara merge

   **Gunakan "Create a merge commit". JANGAN squash.** Rencana `git revert` per item bergantung
   pada commit yang terpisah.

   ## Urutan setelah merge (jangan dibalik)

   1. Deploy kode (tanpa `migrate`), lalu `optimize:clear` lewat cron sekali jalan.
   2. Cek server (A4): `.env`, cron `schedule:run` + `queue:work`, endpoint sensitif.
   3. Verifikasi B1/B2/B5 di produksi.
   4. Backup database, jalankan query duplikat, lalu `migrate` lewat cron sekali jalan.
   5. Uji sandbox pembayaran "tutup tab sebelum redirect" + tes email SMTP asli.
   6. Pantau 3 pembayaran nyata pertama.
   ```

3. Repo mengizinkan merge commit, squash, **dan** rebase sekaligus, jadi tidak ada yang mencegah salah klik. Ingatkan reviewer/pemilik pada langkah merge; opsi "Squash and merge" tidak boleh dipakai.

**Selesai bila:** judul dan deskripsi sesuai, tidak ada kalimat "tidak ada migrasi" yang tersisa.

---

## T2 — Koreksi `docs/INSTRUKSI-DEV-PAKET-B.md` (15 menit)

Dokumen itu ada di branch `claude/lucid-pasteur-wjmdav` (PR #3), **bukan** di branch kode Anda. Kerjakan di checkout terpisah agar tidak tercampur:

```bash
git fetch origin claude/lucid-pasteur-wjmdav
git worktree add ../lms-docs claude/lucid-pasteur-wjmdav
cd ../lms-docs
```

Tiga koreksi, cari berdasarkan teksnya (nomor baris bisa bergeser):

1. **`down()` migrasi (bagian B3, langkah 4).** Ganti isi `down()` pada contoh kode dengan versi yang sudah teruji. Salin persis dari `database/migrations/2026_12_07_100000_add_integrity_unique_keys.php` di branch kode Anda, **termasuk komentar penjelasnya** (indeks FK dipulihkan dulu sebelum `dropUnique`). Versi lama (`dropUnique` langsung) gagal di MySQL.
2. **Kriteria grep di akhir bagian B4** ("Selesai bila: 12 kasus tes hijau, … `grep -rn "markAsPaid\|'status' => 'success'" app` tidak menemukan sisa"). Ganti menjadi: `grep -rn "markAsPaid" app` tidak menemukan apa pun, dan `grep -rn "'status' => 'success'" app` hanya menemukan `Api/AuthController.php` (itu respons login API, bukan status transaksi).
3. **Bagian "Deploy (dua tahap)".** Karena seluruh kode ter-merge sekaligus, pembagian Tahap 1/Tahap 2 pada **kode** tidak berlaku lagi; yang bertahap hanya langkah migrasi. Ganti seluruh bagian itu dengan:

   ```markdown
   ## Urutan setelah merge (satu kali merge, migrasi menyusul)

   1. Deploy kode **tanpa** `migrate`, lalu `optimize:clear` lewat cron sekali jalan. Kode B3/B4 tetap
      berjalan sebelum migrasi karena `Enrollment::grant()` menangani konflik unik bila ada.
   2. Cek server (A4) dan verifikasi: instruktur uji mendapat 403 di `/admin/transactions` dan
      `/admin/promo-codes`; satu pembayaran sandbox sampai halaman sukses; satu enroll API uji
      menghasilkan email tautan atur-password.
   3. Latihan migrasi di salinan database (lihat instruksi T5) dan jalankan dua query duplikat
      dari B3 langkah 5. Bila ada duplikat, **berhenti dan laporkan**.
   4. **Backup database**, lalu `migrate` lewat cron sekali jalan (hapus cron-nya setelah 1–2 menit),
      cek `storage/logs/cron-once.log`, lalu `optimize:clear`.
   5. Uji sandbox "tutup tab sebelum redirect" (B4). Bila produksi tidak punya sandbox terpisah,
      jadwalkan satu pembayaran nyata nominal terkecil bersama pemilik.
   6. Pantau tiga pembayaran nyata pertama: status, baris `promo_code_usage`, email invoice.
   7. Rollback: `git revert` commit yang bermasalah; migrasi bisa dibatalkan dengan
      `migrate:rollback --step=1` (setelah latihan T5 membuktikannya aman).
   ```

Commit dengan pesan `docs: koreksi down() migrasi, kriteria grep, dan urutan deploy Paket B`, lalu `git push origin claude/lucid-pasteur-wjmdav` (ini otomatis masuk PR #3). Setelah itu `cd .. && git worktree remove lms-docs`.

**Selesai bila:** tiga koreksi masuk, dan `grep -n "dropUnique" docs/INSTRUKSI-DEV-PAKET-B.md` hanya menemukan `down()` versi baru.

---

## T3a — Laporan status transaksi produksi (15 menit, baca-saja)

**Kenapa.** Dashboard admin dulu menghitung pendapatan hanya dari status `paid`. Sekarang menghitung `paid` **dan** `success`. Bila produksi punya baris `success` (hasil tombol sinkronisasi admin sebelum perubahan ini), angka pendapatan di dashboard akan **naik setelah deploy tanpa ada penjualan baru**. Pemilik perlu angka dasar sebelum itu terjadi supaya perbandingan antar periode tidak menyesatkan.

**Langkah.** Di phpMyAdmin produksi, tab SQL, jalankan dua query ini (hanya `SELECT`):

```sql
SELECT status, COUNT(*) AS jumlah, SUM(amount) AS total FROM transactions GROUP BY status;

SELECT DATE_FORMAT(created_at, '%Y-%m') AS bulan, COUNT(*) AS jumlah, SUM(amount) AS total
FROM transactions WHERE status = 'success' GROUP BY bulan ORDER BY bulan;
```

Kirim ke pemilik dalam format ini (tanpa menempel data pelanggan):

```
Status transaksi produksi (tanggal pengambilan: ____)
| status    | jumlah | total (Rp) |
|-----------|--------|------------|
| paid      |        |            |
| success   |        |            |
| pending   |        |            |
| ...       |        |            |
Pendapatan dashboard SEBELUM perubahan (= total paid):      Rp ____
Pendapatan dashboard SESUDAH perubahan (= paid + success):  Rp ____
Selisih (= total success):                                   Rp ____
Sebaran baris `success` per bulan: ____
```

Pemilik akan mencocokkan angka ini dengan laporan transaksi/settlement Midtrans untuk periode yang sama. **Jangan mengubah status lama** (mis. `UPDATE ... SET status='paid'`); penyeragaman ejaan adalah pekerjaan terpisah di Paket C, lewat backup.

**Selesai bila:** tabel di atas terkirim ke pemilik.

---

## T3b — Tes untuk perhitungan pendapatan (30 menit)

Perubahan `Transaction::PAID_STATUSES` pada `Admin\Dashboard` (`'revenue' => ...`) dan `TransactionManager::getStatsProperty` belum punya tes. Tulis `tests/Feature/Security/RevenueStatsTest.php` (pola dan helper pembuat transaksi ikuti `PaymentFlowTest`; belum ada `TransactionFactory`, jadi pakai `Transaction::create([...])`).

Data uji: satu transaksi per status dengan nominal berbeda, `paid` = 100.000, `success` (ejaan lama) = 50.000, `pending` = 70.000, `failed` = 30.000, `cancelled` = 20.000, `expired` = 10.000.

Kasus:

1. Admin: `Livewire::actingAs($admin)->test(\App\Livewire\Admin\Dashboard::class)->assertViewHas('stats', fn ($s) => (int) $s['revenue'] === 150000)`.
2. `TransactionManager` untuk admin: halaman menampilkan `Rp 150.000` pada kartu pendapatan (`assertSee('Rp 150.000')`).
3. Instruktur: `stats['revenue']` bernilai `null` (pendapatan disembunyikan), sehingga perubahan ini tidak membocorkan omzet ke instruktur.
4. Kasus tanpa transaksi lunas: pendapatan 0, tidak error.

**Selesai bila:** keempat tes hijau; sesudah itu tes ini ikut dihitung di jumlah total (≥ 334 lulus).

---

## T4 — Hardening B5: balapan pembuatan user baru (45 menit)

**Masalah.** `EnrollmentApiController::store` mengecek `User::where('email', …)->first()` lalu `User::create(...)`. Bila website utama memanggil enroll dua kali hampir bersamaan untuk email baru yang sama (retry, atau klik ganda di sisi pembeli), kedua request melihat "user belum ada"; salah satunya gagal pada kunci unik `users.email` dan **mengembalikan 500**. Di jalur ini 500 berarti "pembeli sudah bayar tetapi dinyatakan gagal enroll". `Enrollment::grant()` sudah aman terhadap balapan, tetapi pembuatan user belum.

**Langkah.** Di `app/Http/Controllers/Api/EnrollmentApiController.php`, tambahkan impor `Illuminate\Database\UniqueConstraintViolationException`, lalu ubah blok pembuatan user menjadi:

```php
$user = User::where('email', $request->email)->first();

if (!$user) {
    $isNewUser = true;

    try {
        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make(Str::random(40)),
        ]);
    } catch (UniqueConstraintViolationException) {
        // Request lain membuat user yang sama sepersekian detik lebih dulu.
        // lockForUpdate() WAJIB: SELECT biasa di dalam transaksi membaca snapshot lama
        // (REPEATABLE READ) dan tidak akan melihat baris yang baru di-commit request lain.
        $user = User::where('email', $request->email)->lockForUpdate()->firstOrFail();
        $isNewUser = false;
    }

    if ($isNewUser) {
        $user->assignRole(Role::firstOrCreate(['name' => 'student']));
    }
}
```

Perilaku yang diharapkan: kedua request sukses (200); hanya satu user terbentuk; request pemenang mengirim tautan atur-password dan memberi role `student`; request yang kalah menandai `is_new_user = false` dan **tidak** mengirim tautan kedua.

**Tes** (tambahkan ke `tests/Feature/Security/ApiEnrollmentTest.php`): `test_enroll_survives_concurrent_creation_of_same_email`. Tiru "request lain" dengan listener model yang menyisipkan baris user dengan email yang sama lewat `DB::table('users')->insert([...])` tepat sebelum `User::create` milik request ini dijalankan (gunakan `User::creating(...)` dengan flag agar hanya aktif sekali, dan pastikan listener tidak mengganggu tes lain). Assert: respons 200, `User::where('email', …)->count() === 1`, `is_new_user === false`, `ResetPassword` **tidak** terkirim, dan enrollment terbentuk untuk user itu.

**Keterbatasan yang harus dicatat di commit:** tes memakai satu koneksi, sehingga **tidak bisa** mereproduksi masalah snapshot REPEATABLE READ yang menjadi alasan `lockForUpdate()`. Perlindungan itu berasal dari penalaran dan dari dokumentasi MySQL, bukan dari tes. Bila ada waktu, verifikasi manual dengan dua sesi `mysql` terpisah: sesi A `BEGIN; SELECT * FROM users WHERE email='x';` (membuka snapshot), sesi B `INSERT` email yang sama lalu commit, kemudian di sesi A bandingkan `SELECT` biasa (tidak melihat baris) dengan `SELECT ... FOR UPDATE` (melihat baris).

**Selesai bila:** tes baru hijau dan seluruh `ApiEnrollmentTest` yang lama tetap hijau.

---

## T5 — Latihan migrasi di salinan database produksi (45 menit, lokal)

**Kenapa.** `down()` migrasi memulihkan indeks bernama `enrollments_user_id_foreign` dan `promo_code_usage_transaction_id_foreign` (nama bawaan Laravel). Database produksi bisa memiliki nama berbeda bila tabelnya pernah diimpor atau diubah manual; di database tes nama itu pasti cocok, di produksi belum terbukti. Latihan ini juga menjawab dua pertanyaan yang harus diketahui sebelum hari-H: apakah ada duplikat, dan berapa lama migrasi berjalan.

**PERINGATAN KERAS.** Seluruh latihan ini dijalankan di **database lokal hasil impor backup**. Jangan pernah mengarahkan perintah `migrate` ke database server produksi dalam latihan ini. Periksa `DB_HOST` sebelum setiap perintah.

**Langkah.**

1. Ekspor backup produksi lewat phpMyAdmin (Export » SQL) dan simpan di laptop (lihat aturan nomor 4).
2. Impor ke database lokal terpisah, dan jalankan aplikasi **hanya** dengan variabel lingkungan inline (variabel proses mengalahkan `.env`, jadi `.env` tidak perlu diubah):

   ```bash
   mysql -uroot -e "CREATE DATABASE lms_rehearsal CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   mysql -uroot lms_rehearsal < backup-produksi.sql

   export DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=lms_rehearsal DB_USERNAME=root DB_PASSWORD=<password lokal>
   php artisan migrate:status
   ```

   Pastikan `bootstrap/cache/config.php` **tidak ada** di checkout lokal: config yang ter-cache mengabaikan variabel lingkungan sehingga perintah bisa menyasar database lain dari yang Anda kira (hapus dengan `php artisan config:clear`). Verifikasi sasarannya dengan `php artisan tinker --execute="echo config('database.connections.mysql.database');"` sebelum melanjutkan; hasilnya harus `lms_rehearsal`.

   `migrate:status` harus menampilkan semua migrasi lama `Ran` dan hanya `2026_12_07_100000_add_integrity_unique_keys` yang `Pending`. Bila ada migrasi lain yang `Pending`, **berhenti dan laporkan** (produksi tertinggal dari repo).
3. Bandingkan nama indeks dengan yang diasumsikan `down()`:

   ```sql
   SHOW INDEX FROM enrollments;
   SHOW INDEX FROM promo_code_usage;
   ```

   Harus ada `enrollments_user_id_foreign` dan `promo_code_usage_transaction_id_foreign`. Catat bila namanya berbeda.
4. Jalankan dan catat hasilnya. **Jangan memakai `--pretend`**: pada mode itu query pengecek duplikat di `up()` tidak benar-benar dijalankan sehingga hasilnya menyesatkan.

   ```bash
   time php artisan migrate --force                  # catat: lolos, atau gagal karena duplikat (salin pesannya)
   php artisan migrate:rollback --step=1 --force     # harus bersih tanpa error
   php artisan migrate --force                       # harus lolos lagi
   ```

   Bila `up()` gagal karena duplikat, salin pesan error dan hasil dua query duplikat dari B3 langkah 5 ke laporan; **jangan menghapus duplikat** tanpa persetujuan pemilik.
5. Selesai: `DROP DATABASE lms_rehearsal;`, hapus file dump, dan `unset DB_DATABASE DB_HOST DB_USERNAME DB_PASSWORD DB_PORT DB_CONNECTION`.

**Selesai bila:** laporan di bawah terisi, dump sudah dihapus, dan tidak ada perintah yang pernah menyentuh database produksi.

---

## Laporan balik ke pemilik (template)

```
Tindak lanjut Paket B — status
T1: [selesai/belum]  judul + deskripsi PR #2 diperbarui? [ya/tidak]  metode merge yang akan dipakai: merge commit
T2: [selesai/belum]  3 koreksi masuk ke PR #3? [ya/tidak]
T3a: [selesai/belum] tabel status transaksi terkirim? [ya/tidak]
     pendapatan dashboard sebelum: Rp ___  sesudah: Rp ___  selisih (success): Rp ___
T3b: [selesai/belum] RevenueStatsTest hijau? [ya/tidak]  commit: ___
T4: [selesai/belum]  tes balapan hijau? [ya/tidak]  commit: ___  verifikasi 2-sesi MySQL: [dilakukan/dilewati]
T5: [selesai/belum]  migrate:status bersih? [ya/tidak]  nama indeks sesuai? [ya/tidak, jika tidak: ___]
     duplikat enrollments: ___ grup  duplikat promo_code_usage: ___ grup
     waktu migrate: ___ detik  rollback bersih? [ya/tidak]  migrate ulang lolos? [ya/tidak]
     dump sudah dihapus? [ya/tidak]
Hasil `php artisan test`: ___ lulus / ___ gagal (sebelum tindak lanjut: 330 lulus / 0 gagal)
Hal yang menyimpang dari instruksi ini dan alasannya: ___
```
