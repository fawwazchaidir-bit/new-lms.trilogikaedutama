# Instruksi Developer: CI GitHub Hijau (14 test gagal di MySQL 8)

Tanggal: 22 Des 2026 · Disusun auditor · Basis: `main` @ `d9f0810`
Item kecil (±½ hari). Satu PR dari `main`. **Hanya mengubah test** (dan `tests/TestCase.php`); kode aplikasi tidak diubah.

## 1. Temuan

Billing GitHub Actions sudah aktif lagi. Run ulang PR #50, #51, dan #52 (22 Des 2026) menghasilkan **14 gagal** di PHP 8.2 dan 8.3, dengan daftar yang **persis sama di ketiga PR**. Artinya kegagalan ini sudah ada di `main`, bukan dari PR tersebut. #50 sendiri menambah 524 test yang semuanya lulus di GitHub.

CI lokal auditor (MariaDB) lulus semua, karena ada dua perbedaan lingkungan:

| Kelompok | Test | Penyebab | Jenis |
|---|---|---|---|
| A. Urutan kunci JSON (10 test) | `CourseAdminFlyerCopyHookTest`, `CourseProgramFlyerAdminTest`, `CourseProgramFlyerWriteWindowTest` (4), `GuestCheckoutTest` (2), `InhouseRequestTest`, `ProgramFlyersCommandWriteWindowTest` | GitHub dan **produksi memakai MySQL 8**. Kolom `json` MySQL 8 menyimpan kunci dalam urutan ternormalisasi (menurut panjang lalu abjad), sedangkan MariaDB menyimpan apa adanya. Test memakai `assertSame` pada array asosiatif, yang ikut membandingkan urutan kunci | Hanya test. Kode tidak bergantung pada urutan kunci. **Direproduksi auditor di MySQL 8.0.46** (10 gagal yang sama) |
| B. Memanggil Midtrans sungguhan (4 test) | `EnrollmentAccessExpiryTest` (1), `EnrollmentRenewalWindowTest` (3) | Test membuka checkout tanpa `Http::fake`, sehingga aplikasi memanggil Snap sandbox dengan kunci palsu dari `TestCase` (`SB-Mid-server-uji-bawaan`). Di GitHub kunci itu ditolak, transaksi tidak terbentuk, lalu `firstOrFail` gagal. Di lingkungan auditor, sandbox menjawab 201, sehingga test lulus | Hanya test, dan rapuh: hasilnya bergantung pada jaringan dan pihak luar. Di produksi dengan kunci asli alurnya normal |

## 2. Perbaikan

1. **Kelompok A.** Untuk nilai yang berasal dari kolom JSON, bandingkan isi tanpa urutan kunci, misalnya `assertEquals` (array asosiatif dibandingkan tanpa urutan) atau `ksort` di kedua sisi sebelum `assertSame`.
   - **Jangan** melonggarkan perbandingan nilai: tipe dan isi tetap harus sama.
   - Daftar (list) yang urutannya bermakna, misalnya urutan FAQ, tetap memakai `assertSame` pada daftar itu. Hanya kunci di dalam tiap butir yang boleh diabaikan urutannya.
2. **Kelompok B.**
   - Di `tests/TestCase.php`, pasang `Http::preventStrayRequests()` supaya tidak ada test yang menyentuh jaringan.
   - Untuk test yang membuat transaksi lewat checkout, pakai `Http::fake([...'snap/v1/transactions' => Http::response(['token' => 'tok-uji', 'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/tok-uji'], 201)])`, atau helper yang sudah ada di test checkout lain bila tersedia.
   - Jalankan suite penuh, lalu perbaiki test lain yang ternyata juga memanggil jaringan, dengan pola yang sama.
3. **CI lokal di MySQL 8.** Developer menjalankan suite penuh dengan MySQL 8.0 sebelum membuka PR, misalnya `docker run -d -e MYSQL_ROOT_PASSWORD=root -e MYSQL_DATABASE=lms_test -p 3307:3306 mysql:8.0`, lalu `DB_PORT=3307 DB_USERNAME=root DB_PASSWORD=root php artisan test`. Auditor juga akan memakai MySQL 8 untuk CI berikutnya.

## 3. Selesai bila

- [ ] Workflow `tests` di GitHub hijau di PHP 8.2 dan 8.3 untuk PR ini.
- [ ] Suite penuh lulus di MySQL 8.0 **dan** MariaDB 10.11.
- [ ] Tidak ada test yang memanggil jaringan (`Http::preventStrayRequests()` aktif di `TestCase`).
- [ ] Kode aplikasi tidak berubah. Diff hanya di `tests/`.
