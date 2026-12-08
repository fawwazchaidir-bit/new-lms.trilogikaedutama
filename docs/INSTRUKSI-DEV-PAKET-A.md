# Instruksi Developer — Paket A (Perbaikan "Hari Ini")

- **Sumber:** audit pengembangan 6 Desember 2026 (lanjutan `docs/AUDIT-KEAMANAN-PERFORMA-LMS.md`)
- **Estimasi total:** ±1,5–2 jam (A1–A3 ±1 jam kode, A4 ±30 menit di server)
- **Branch kerja:** `claude/lucid-pasteur-wjmdav` (atau branch fitur dari `main`; jangan commit langsung ke `main`)
- **Target deploy:** cPanel CloudLinux, PHP 8.2 (`/opt/alt/php82/usr/bin/php`), tanpa SSH

Paket A berisi 4 pekerjaan kecil dengan risiko regresi rendah. Kerjakan **berurutan A1 → A4**, satu commit per item, supaya mudah di-revert satu per satu.

## Aturan main

1. Satu item = satu commit. Format pesan: `Paket A1: hapus route /test-notification dan public/error_log`.
2. Jangan menjalankan `php artisan migrate`, `migrate:fresh`, atau mengubah data di database produksi pada paket ini. Tidak ada migrasi di Paket A.
3. Jangan commit `.env`, dan jangan menempel isi `.env`, API key, atau password ke chat, tiket, maupun log commit. Laporkan hanya nilai non-rahasia (mis. `APP_DEBUG=false`).
4. Jangan mengubah `APP_TIMEZONE` di produksi (lihat peringatan di A4).
5. Setelah deploy kode, **wajib** bersihkan cache (lihat bagian "Deploy"), kalau tidak perubahan route/config tidak berlaku.

## Persiapan lingkungan lokal

Tes proyek ini **wajib MySQL** (lihat `phpunit.xml`; migrasi memakai `ALTER … MODIFY COLUMN ENUM` sehingga sqlite tidak bisa). Setup sekali:

```bash
composer install
mysql -uroot -e "CREATE DATABASE lms_test; CREATE USER 'lms'@'127.0.0.1' IDENTIFIED BY 'lms'; GRANT ALL ON lms_test.* TO 'lms'@'127.0.0.1';"
php artisan test
```

Pastikan `php artisan test` hijau **sebelum** mulai mengubah apa pun. Catat hasil awalnya; kalau sudah ada yang merah sebelum Anda menyentuh kode, laporkan terpisah dan jangan dianggap hasil kerja Anda.

---

## A1 — Hapus route debug `/test-notification` dan `public/error_log`

**Masalah.** `routes/web.php` baris 166–226 berisi route debug yang masih aktif untuk user mana pun yang login: memanggil `sleep(3)` dua kali (satu request menahan worker PHP ±6 detik) dan mengirim email sungguhan ke user tersebut. Sementara `public/error_log` (249 baris, ter-commit) bisa diunduh publik dan membocorkan path server `/home/trij1168/public_html/lms.trilogikaedutama.id`. Sudah saya periksa: file itu **tidak berisi password/token/key**, jadi tidak perlu rotasi kredensial.

**Langkah.**

1. Di `routes/web.php`, hapus blok dari baris `// ===== TEMPORARY: Test Notification Route (HAPUS setelah testing) =====` (baris 166) sampai `// ===== END TEMPORARY =====` (baris 226). Sisakan `require __DIR__ . '/auth.php';` di akhir file. Tidak ada kode atau tes lain yang merujuk route ini (sudah di-grep).
2. Hapus file dari repo dan cegah muncul lagi:

   ```bash
   git rm public/error_log
   printf '\n# Log error PHP yang dibuat cPanel di folder mana pun\nerror_log\n' >> .gitignore
   ```

3. Di server (File Manager cPanel): hapus `public/error_log` secara manual (`git rm` hanya mengubah repo, bukan server). cPanel membuat file `error_log` baru di folder tempat PHP error terjadi, jadi cari juga di folder lain (`public_html/lms.../error_log`, `app/`, dst.) dan hapus semuanya.

**Verifikasi (setelah deploy + bersihkan cache).**

```bash
curl -s -o /dev/null -w "%{http_code}\n" https://<domain-lms>/test-notification   # harus 404 (bukan 302 ke login)
curl -s -o /dev/null -w "%{http_code}\n" https://<domain-lms>/error_log           # harus 404
php artisan route:list --path=test-notification                                    # lokal: harus kosong
```

**Selesai bila:** kedua curl menghasilkan 404, `git status` bersih, `error_log` ada di `.gitignore`.

---

## A2 — Perbaiki `Api/AuthController` (error 500 + kebocoran email admin)

**Masalah** (`app/Http/Controllers/Api/AuthController.php`):

- Baris 21 memanggil `$user->hasRole('admin')` **sebelum** mengecek `!$user`. Email yang tidak terdaftar menghasilkan error 500, bukan 401.
- Dua pesan berbeda ("Invalid credentials admin" vs "Invalid credentials") memberi tahu penyerang bahwa sebuah email ada **dan** berstatus admin.
- Login lewat **GET** (`routes/api.php:18`): password ikut tertulis di URL, sehingga masuk access log cPanel dan history browser.
- Tidak ada rate limit.

**Langkah.**

1. Ganti isi method `login` menjadi satu alur dengan satu pesan kegagalan generik. Hash dummy di bawah sengaja valid (bcrypt cost 12) agar waktu respons email terdaftar dan tidak terdaftar tetap setara:

   ```php
   public function login(Request $request)
   {
       $credentials = $request->validate([
           'email' => 'required|email',
           'password' => 'required|string',
       ]);

       $user = User::where('email', $credentials['email'])->first();

       // Selalu jalankan Hash::check (hash dummy bila user tidak ada) agar waktu respons seragam.
       $dummyHash = '$2y$12$j0ZUS1GSKbBf11TgxIEMoe167t.DTJtJpbmsKC.gRlCPneJ1MC6/a';
       $passwordOk = Hash::check($credentials['password'], $user?->password ?? $dummyHash);

       // Satu pesan generik untuk SEMUA kegagalan: email tak terdaftar, password salah, bukan admin.
       if (!$user || !$passwordOk || !$user->hasRole('admin')) {
           return response()->json([
               'status' => 'error',
               'message' => 'Invalid credentials',
           ], 401);
       }

       $token = $user->createToken('api_token')->plainTextToken;

       return response()->json([
           'status' => 'success',
           'message' => 'Login successfully',
           'token' => $token,
       ], 200);
   }
   ```

2. Di `routes/api.php`, tambahkan route **POST** dan pasang throttle di keduanya. **Jangan hapus GET dulu** — kemungkinan website utama masih memakainya (lihat catatan di bawah):

   ```php
   Route::get('/auth', [AuthController::class, 'login'])->middleware('throttle:5,1');   // DEPRECATED: password di URL
   Route::post('/auth', [AuthController::class, 'login'])->middleware('throttle:5,1');
   ```

3. Tulis tes `tests/Feature/Security/ApiAuthLoginTest.php` (pakai trait `BuildsLmsFixtures`, contoh pola ada di `SubmissionUploadSecurityTest`). Kasus minimal:
   - email tidak terdaftar → **401** (bukan 500);
   - password benar tapi bukan admin → 401 dengan pesan **identik** dengan password salah;
   - admin + password benar → 200 dan ada `token`;
   - percobaan ke-6 dalam semenit → **429**.

   Catatan: `makeUser('admin')` memakai `User::factory()`, jadi cek password default di `database/factories/UserFactory.php` (umumnya `password`) saat menulis tes.

**Catatan koordinasi (wajib dilakukan, bukan opsional).**

- Repo ini tidak memanggil `/api/v1/auth` sendiri; konsumennya ada di luar (kemungkinan website utama, terkait `php artisan integration:generate-token`). **Sebelum GET dimatikan**, cek access log cPanel: seberapa sering `/api/v1/auth` dipanggil dan dari mana. Kalau ternyata dipakai, minta tim website utama pindah ke POST, baru hapus route GET di paket berikutnya.
- Karena password admin yang dipakai endpoint ini sudah pernah tertulis di URL, **ganti password akun admin integrasi tersebut** setelah konsumennya pindah ke POST.
- Semua klien diharapkan menangani 401 dengan pesan baru "Invalid credentials" (sebelumnya ada varian "Invalid credentials admin").

**Selesai bila:** keempat kasus tes di atas hijau dan `php artisan test` tetap hijau.

---

## A3 — `ApiKeyMiddleware`: jangan pakai `env()`, bandingkan dengan aman

**Masalah** (`app/Http/Middleware/ApiKeyMiddleware.php:19-21`):

```php
$validKey = config('app.api_key', env('LMS_API_KEY'));
if (!$apiKey || $apiKey !== $validKey) { ... }
```

- `config('app.api_key')` **tidak pernah didefinisikan** di `config/app.php`, jadi kode selalu jatuh ke `env('LMS_API_KEY')`. Begitu `php artisan config:cache` dijalankan (langkah standar optimasi produksi), `env()` di luar folder `config/` mengembalikan `null`, sehingga **semua** panggilan `enroll`, `reset-password`, dan `courses` dari website utama ditolak 401. Akibatnya pembeli sudah bayar tetapi tidak ter-enroll, dan gejalanya diam-diam.
- Perbandingan `!==` tidak timing-safe.
- Tidak ada fail-closed yang eksplisit bila kunci server kosong.

**Langkah.**

1. Di `config/services.php`, tambahkan blok baru (jangan pakai `trilogika.api_key`: itu kunci **outbound** LMS → website utama, sedangkan `LMS_API_KEY` adalah kunci **inbound** website utama → LMS; jangan dicampur):

   ```php
   /*
   |--------------------------------------------------------------------------
   | Kunci API inbound (website utama -> LMS)
   |--------------------------------------------------------------------------
   | Dikirim lewat header X-API-KEY. Berbeda dengan trilogika.api_key (outbound).
   */
   'lms' => [
       'api_key' => env('LMS_API_KEY'),
   ],
   ```

2. Ganti isi `handle()` pada middleware:

   ```php
   public function handle(Request $request, Closure $next): Response
   {
       $provided = (string) $request->header('X-API-KEY', '');
       $expected = (string) config('services.lms.api_key', '');

       if ($expected === '') {
           // Fail closed: kunci server belum dikonfigurasi -> tolak semua, dan beri jejak di log.
           \Log::error('LMS_API_KEY belum dikonfigurasi; semua request API ber-API-key ditolak.');
       }

       if ($expected === '' || $provided === '' || !hash_equals($expected, $provided)) {
           return response()->json([
               'success' => false,
               'message' => 'Unauthorized. Invalid or missing API Key',
           ], 401);
       }

       return $next($request);
   }
   ```

3. Di `.env.example`, beri komentar di atas `LMS_API_KEY=` : `# Kunci inbound dari website utama (header X-API-KEY). WAJIB diisi di produksi, minimal 32 karakter acak.`
4. Tes `tests/Feature/Security/ApiKeyMiddlewareTest.php`. Atur kunci lewat `config(['services.lms.api_key' => 'rahasia-test'])`:
   - tanpa header → 401;
   - header salah → 401;
   - kunci server **kosong** + header kosong atau sembarang → 401 (fail closed);
   - header benar → **bukan 401** (assert `assertNotSame(401, $response->status())` pada `POST /api/v1/enroll` dengan body kosong; hasil sebenarnya 422 dari validasi, dan itu tidak penting untuk tes ini).

**Di server.**

- Pastikan `.env` produksi punya `LMS_API_KEY=` berisi nilai yang **sama** dengan yang dipakai website utama. Jangan ditulis di chat.
- Cek apakah `bootstrap/cache/config.php` ada. Kalau ada, config sedang di-cache, dan **selama ini** `env('LMS_API_KEY')` kemungkinan null → cek log/riwayat enroll dari website utama apakah ada yang gagal 401. Laporkan temuannya.
- Setelah deploy: jalankan `php artisan config:clear` (atau `optimize:clear`) lewat cron sekali jalan, lalu uji satu panggilan enroll sungguhan dari website utama pakai akun uji.

**Selesai bila:** tes hijau, dan satu enroll uji dari website utama berhasil dengan config **ter-cache** (`config:cache`), bukan hanya saat cache kosong.

---

## A4 — Verifikasi server produksi (bukan perubahan kode)

Ini checklist **baca-dan-laporkan**. Jangan mengubah apa pun selain item bertanda **[PASANG]**.

### 1. Isi `.env` produksi (laporkan nilainya, kecuali yang rahasia)

| Kunci | Nilai yang diharapkan | Alasan |
|---|---|---|
| `APP_ENV` | `production` | |
| `APP_DEBUG` | `false` | `true` menampilkan stack trace, path, dan env ke pengunjung |
| `APP_URL` | `https://<domain-lms>` | dipakai link di email dan Midtrans |
| `MAIL_MAILER` | **bukan** `log` / `array` | default `.env.example` adalah `log`: email hanya ditulis ke file log, tidak pernah terkirim |
| `QUEUE_CONNECTION` | `database` (selaras dengan worker di langkah 3) | |
| `LMS_API_KEY` | terisi (jangan laporkan nilainya) | lihat A3 |
| `MIDTRANS_IS_PRODUCTION` | `true` bila sudah live, dan key-nya key produksi | |
| `APP_TIMEZONE` | **laporkan saja nilainya** | lihat peringatan di bawah |

> **Peringatan zona waktu — jangan ubah di produksi.** Default repo `APP_TIMEZONE=UTC`. Kalau produksi memang UTC dan sudah ada data, mengubahnya ke `Asia/Jakarta` akan menggeser semua timestamp lama sebesar +7 jam (Eloquent menyimpan datetime tanpa informasi zona), termasuk batas waktu ujian dan masa berlaku. Jadi **hanya laporkan nilainya**. Dampak yang perlu dipastikan: reminder harian yang diatur "08:00" di panel admin berjalan jam 08:00 UTC = 15:00 WIB. Perbaikan aman bila memang UTC: di `routes/console.php`, tambahkan `->timezone('Asia/Jakarta')` pada pemanggilan `Schedule::command('notifications:send-reminders')->dailyAt($sendTime)`, tanpa menyentuh `APP_TIMEZONE`. Kerjakan perubahan itu hanya setelah nilai produksi dikonfirmasi.

### 2. Cek endpoint sensitif tidak bisa diunduh

```bash
for p in .env .git/config storage/logs/laravel.log error_log composer.json; do
  printf "%-24s" "/$p"; curl -s -o /dev/null -w "%{http_code}\n" "https://<domain-lms>/$p"
done
```

Semua harus **403 atau 404**. Satu saja yang 200 → hentikan semua dan laporkan ke pemilik saat itu juga (document root kemungkinan mengarah ke folder proyek, bukan `public/`; lihat C4 di dokumen audit lama).

### 3. Cek antrean dan scheduler (penyebab email invoice/sertifikat tidak terkirim)

Sembilan notifikasi (`PaymentInvoiceNotification`, `NewEnrollmentNotification`, `CourseCompletedNotification`, dst.) mengimplementasi `ShouldQueue`. Dengan `QUEUE_CONNECTION=database`, email baru terkirim bila ada worker yang menjalankan antrean.

Jalankan di phpMyAdmin (tab SQL), baca-saja:

```sql
SELECT COUNT(*) AS antre, FROM_UNIXTIME(MIN(created_at)) AS tertua FROM jobs;
SELECT COUNT(*) AS gagal FROM failed_jobs;
```

- `antre` besar dan `tertua` berhari-hari lalu → **tidak ada worker**. Email tidak pernah terkirim.
- `gagal` > 0 → laporkan 3 baris terakhir (`SELECT id, queue, failed_at, LEFT(exception, 200) FROM failed_jobs ORDER BY id DESC LIMIT 3;`).

**[PASANG]** bila belum ada, di cPanel » Cron Jobs tambahkan dua entri *Once Per Minute* (verifikasi dulu path akun dan versi PHP di cPanel; nilai di bawah berasal dari dokumen audit lama):

```bash
* * * * * cd /home/trij1168/public_html/lms.trilogikaedutama.id && /opt/alt/php82/usr/bin/php artisan schedule:run >> /dev/null 2>&1
* * * * * cd /home/trij1168/public_html/lms.trilogikaedutama.id && /opt/alt/php82/usr/bin/php artisan queue:work --stop-when-empty --max-time=50 --tries=3 >> storage/logs/queue-cron.log 2>&1
```

Entri pertama menjalankan reminder harian; entri kedua menguras antrean setiap menit lalu berhenti (cocok untuk shared hosting). Setelah terbukti jalan, ganti tujuan log entri kedua menjadi `/dev/null` agar `queue-cron.log` tidak membengkak.

**Uji end-to-end.** Login sebagai admin → *Admin » Enrollments* → daftarkan satu akun uji milik Anda ke satu kursus (aksi ini memicu `NewEnrollmentNotification`, `ManualEnrollment.php:191`). Dalam ±2 menit: email harus masuk ke akun uji, `jobs` harus kembali ke 0, dan `failed_jobs` harus tetap kosong. Hapus enrollment uji setelahnya.

---

## Deploy (setelah A1–A3 lolos tes lokal)

1. Merge ke branch deploy, upload perubahan (Git di cPanel atau zip → File Manager). Tidak ada `composer require` dan tidak ada migrasi di paket ini, jadi `vendor/` tidak perlu diubah.
2. Bersihkan cache lewat cron sekali jalan (hapus cron-nya setelah 1–2 menit):

   ```bash
   cd /home/trij1168/public_html/lms.trilogikaedutama.id && /opt/alt/php82/usr/bin/php artisan optimize:clear >> storage/logs/cron-once.log 2>&1
   ```

3. Jalankan seluruh verifikasi di A1, A3, dan A4 pada URL produksi.
4. Rollback bila ada masalah: `git revert` commit item yang bermasalah (itulah gunanya satu commit per item), upload ulang, jalankan `optimize:clear` lagi.

## Laporan balik ke pemilik (template)

```
Paket A — status
A1: [selesai/belum]  curl /test-notification = ___ , /error_log = ___
A2: [selesai/belum]  GET /api/v1/auth masih dipanggil? [ya/tidak, dari mana, berapa kali/hari]
A3: [selesai/belum]  bootstrap/cache/config.php ada? [ya/tidak]  enroll uji dari website utama: [berhasil/gagal]
A4: APP_DEBUG=___  APP_TIMEZONE=___  MAIL_MAILER=___  QUEUE_CONNECTION=___
    jobs antre=___ (tertua ___)  failed_jobs=___  cron schedule:run [ada/dipasang]  cron queue:work [ada/dipasang]
    endpoint sensitif (.env, .git/config, laravel.log): semua 403/404? [ya/tidak]
    email uji enrollment diterima? [ya/tidak]
Hasil `php artisan test`: ___ lulus / ___ gagal (sebelum: ___ gagal)
```
