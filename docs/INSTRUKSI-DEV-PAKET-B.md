# Instruksi Developer — Paket B (Integritas Pendapatan & Akses)

- **Sumber:** audit pengembangan 6 Desember 2026 (temuan H1, H3, H4, H5, M10 dari `docs/AUDIT-KEAMANAN-PERFORMA-LMS.md`, diverifikasi ulang terhadap kode saat ini)
- **Estimasi total:** ±3 hari kerja (B1 3 jam, B2 3 jam, B3 4 jam, **B4 1,5–2 hari**, B5 3–4 jam)
- **Prasyarat:** Paket A (`docs/INSTRUKSI-DEV-PAKET-A.md`) sudah selesai dan ter-merge, khususnya **A3** (kunci API di `services.lms.api_key`, dipakai tes B5) dan **A4** (worker antrean berjalan; B4 mengirim email lewat antrean).
- **Branch:** buat dari `main` setelah Paket A ter-merge (`git checkout main && git pull && git checkout -b paket-b-integritas-pendapatan`). Jangan commit langsung ke `main`.

Paket B menutup celah di jalur uang dan akses: siapa yang boleh mengubah transaksi, siapa yang boleh melihat pembayaran, dan apa yang terjadi saat pembeli membayar.

## Hasil verifikasi ulang yang mengubah rencana (baca dulu)

Saat menyiapkan instruksi ini, kode dibaca ulang dan ada lima koreksi terhadap dokumen audit lama. Semuanya sudah tercermin di langkah di bawah.

1. **Ada dua jalur "lunas" yang tidak sama (inti B4).** `CheckoutService::handlePaymentSuccess` (dipanggil saat pembeli kembali dari Midtrans lewat `CheckoutController::success`) mencatat pemakaian promo, meng-enroll (termasuk bundle), dan mengirim invoice, notifikasi admin, serta notifikasi instruktur. Sedangkan `MidtransWebhookController::markAsPaid` hanya mengubah status dan membuat satu enrollment berdasarkan `course_id`. Webhook biasanya tiba lebih dulu atau bersamaan; begitu webhook menandai lunas, `success()` melihat `status === 'paid'` dan langsung keluar. **Akibatnya pada kasus webhook-lebih-dulu: invoice tidak terkirim, pemakaian promo tidak tercatat, dan transaksi bundle gagal** (`course_id` bernilai null; kolom `enrollments.course_id` wajib terisi sehingga query error 500).
2. **`PromoCode::incrementUsage()` sudah atomik** (`$this->increment()` = `UPDATE … SET used_count = used_count + 1`). Klaim "tidak atomik" di audit lama keliru. Masalah yang nyata: jalur webhook tidak memanggilnya sama sekali, dan jalur admin manual (`TransactionManager::enrollUser`) memanggilnya tanpa membuat baris `promo_code_usage`.
3. **H5 (enrollment `cancelled`) saat ini laten, bukan sedang dieksploitasi.** Tidak ada kode aplikasi yang pernah mengisi `status = 'cancelled'` pada enrollment (`ManualEnrollment::removeEnrollment` menghapus baris). Celahnya baru aktif bila status itu diisi lewat phpMyAdmin atau fitur refund/pembatalan di masa depan. Tetap dikerjakan, tapi prioritasnya setelah item uang, dan ada risiko turunan yang lebih nyata: pembeli yang enrollment-nya `cancelled` lalu membayar lagi akan **tidak dapat akses** karena `firstOrCreate` menemukan baris lama.
4. **M10 lebih luas dari yang dicatat.** Selain reset password, `EnrollmentApiController::store` membuat user baru dengan password acak yang **tidak pernah dikirim** (pesan responsnya berbohong: "Kredensial dikirim via email"; `NewEnrollmentNotification` tidak memuat password). Pembeli baru dari website utama praktis tidak bisa login kecuali kebetulan memakai "Lupa password".
5. **Dua ejaan "lunas":** webhook menulis `paid`, tetapi `TransactionManager::syncMidtrans` menulis `success`, dan sebagian kode hanya memeriksa `=== 'paid'`. Baris lama di database bisa berstatus keduanya.

## Urutan dan dependensi

Kerjakan **berurutan B1 → B5**; B3 menyediakan fondasi yang dipakai B4 dan B5.

| # | Pekerjaan | Temuan | Perlu migrasi? | Bergantung pada |
|---|---|---|---|---|
| B1 | Batasi instruktur pada transaksi, promo, dan bank soal | H1 | tidak | — |
| B2 | Kepemilikan transaksi + kode transaksi tak bisa ditebak | H3 | tidak | — |
| B3 | Satu pintu enrollment + filter status + kunci unik | H5 | **ya** | — |
| B4 | Satu jalur "lunas" yang idempoten (webhook = redirect = admin) | H4 | tidak | B3 |
| B5 | API enroll/reset password: kirim tautan atur-password | M10 | tidak | B3, A3 |

## Aturan main

1. Satu item = satu commit (atau lebih), pesan berawalan `Paket B1:` dst. Jangan menggabungkan item.
2. Jangan menjalankan migrasi di produksi tanpa **backup database** (phpMyAdmin » Export » SQL). Hanya B3 yang membawa migrasi.
3. Jangan menempel `.env`, kunci Midtrans, atau API key ke chat, tiket, atau commit.
4. Setiap item wajib disertai tes. Sebelum paket ini **tidak ada satu pun tes** untuk pembayaran, webhook, atau checkout; tes baru adalah bagian dari pekerjaan, bukan tambahan.
5. Jalankan `php artisan test` sebelum mulai dan setelah tiap item. Setup MySQL lokal sama seperti Paket A (bagian "Persiapan lingkungan lokal").
6. Tes memakai trait `Tests\Feature\Security\BuildsLmsFixtures` (`makeUser`, `makeCourse`, `enroll($user, $course, $status)`, `makeQuizLesson`). Taruh tes baru di `tests/Feature/Security/` dan ikuti pola `SubmissionUploadSecurityTest`.

---

## B1 — Batasi role instruktur (H1)

**Masalah.**
- `routes/web.php:111` (`promo-codes`) dan `:114` (`transactions`) berada di grup `role:admin|instructor`. `TransactionManager::updateStatus` menerima status apa pun lalu langsung meng-enroll user, sehingga instruktur bisa "meluluskan" transaksi siapa pun dan memberi akses gratis. `PromoCodeManager` memungkinkan instruktur membuat promo.
- Sidebar **sudah** menyembunyikan menu ini dari non-admin (`resources/views/components/admin/sidebar.blade.php:86-148`, dibungkus `@role('admin')`), jadi memindahkan route ke grup admin tidak mengubah apa pun yang dilihat pengguna yang sah.
- `QuestionManager` (`routes/web.php:88`) tidak mengecek kepemilikan di `mount()`, dan method-nya memuat soal lewat ID mentah: `editQuestion` (`Question::with('options')->find($questionId)`), `saveQuestion` (`Question::find($this->editingQuestionId)`), `deleteQuestion` (`Question::find($questionId)?->delete()`). Instruktur mana pun bisa membuka, mengubah, atau menghapus soal milik kursus instruktur lain dengan mengirim ID soal.
- `SubmissionManager` (`routes/web.php:91`) sudah membatasi query ke `course_id`, tetapi `mount()` tidak mengecek kepemilikan, sehingga instruktur lain bisa melihat dan menilai tugas akhir kursus yang bukan miliknya.
- Rute `/admin/...` dilindungi middleware `role:` **hanya saat halaman dimuat**; request lanjutan Livewire (`/livewire/update`) tidak menjalankan ulang middleware itu. Karena itu pengecekan harus juga ada di dalam komponen.

**Langkah.**

1. Di `routes/web.php`, pindahkan dua baris ini dari grup `admin|instructor` ke grup admin-only (blok `Route::prefix('admin')->name('admin.')->middleware(['role:admin'])` yang memuat `users` dan `enrollments`):
   - `Route::get('promo-codes', \App\Livewire\Admin\PromoCodeManager::class)->name('promo-codes.index');`
   - `Route::get('transactions', \App\Livewire\Admin\TransactionManager::class)->name('transactions.index');`

2. Buat trait `app/Livewire/Admin/Concerns/RequiresAdmin.php`. Hook `boot…` pada trait Livewire 3 berjalan di **setiap** request (muat awal dan update), sehingga satu baris per komponen sudah cukup:

   ```php
   <?php

   namespace App\Livewire\Admin\Concerns;

   trait RequiresAdmin
   {
       public function bootRequiresAdmin(): void
       {
           abort_unless(auth()->user()?->hasRole('admin'), 403);
       }
   }
   ```

   Pasang `use RequiresAdmin;` di: `TransactionManager`, `PromoCodeManager`, `UserManager`, `ManualEnrollment`, `BundleManager`.

3. Di `QuestionManager`, tambahkan pengecekan kepemilikan dan batasi semua query soal ke lesson ini:

   ```php
   public function mount(Lesson $lesson)
   {
       $this->lesson = $lesson;
       $this->authorizeLesson();
       $this->loadQuestions();
   }

   // Dipanggil juga di setiap request lanjutan, bukan hanya saat halaman dimuat.
   public function hydrate(): void
   {
       $this->authorizeLesson();
   }

   private function authorizeLesson(): void
   {
       $user = auth()->user();
       $course = $this->lesson->module->course;

       abort_unless(
           $user && ($user->hasRole('admin') || $course->instructor_id === $user->id),
           403
       );
   }
   ```

   Lalu ganti tiga akses ID mentah:
   - `editQuestion`: `$this->lesson->questions()->with('options')->findOrFail($questionId)`
   - `saveQuestion`: `$this->lesson->questions()->findOrFail($this->editingQuestionId)`
   - `deleteQuestion`: `$this->lesson->questions()->whereKey($questionId)->first()?->delete()`

   Tambahkan juga atribut `#[Locked]` (`use Livewire\Attributes\Locked;`) pada `public Lesson $lesson` dan `public $editingQuestionId`.

4. Di `SubmissionManager`, pola yang sama: `authorizeCourse()` yang membandingkan `$this->course->instructor_id` dengan `auth()->id()` (admin lolos), dipanggil dari `mount()` dan `hydrate()`; beri `#[Locked]` pada `public Course $course`.

5. `LessonSubmissionManager` **tidak perlu diubah**: ia hanya di-embed di `admin/courses/edit.blade.php`, yang dilayani `Admin\CourseController::edit` dan sudah mengecek kepemilikan.

**Tes** (`tests/Feature/Security/InstructorAuthorizationTest.php`):

- Instruktur `GET route('admin.transactions.index')` dan `route('admin.promo-codes.index')` → **403**; admin → sukses.
- `Livewire::actingAs($instructor)->test(TransactionManager::class)` → `assertForbidden()` (menguji hook trait, bukan hanya route).
- Instruktur A dengan lesson milik A: `Livewire::actingAs($a)->test(QuestionManager::class, ['lesson' => $lessonA])->call('deleteQuestion', $questionMilikB->id)` → soal B **masih ada** (`assertDatabaseHas`).
- Instruktur A membuka `QuestionManager` / `SubmissionManager` untuk lesson/kursus B → 403.
- Regresi: instruktur A pada lesson/kursus miliknya tetap bisa edit dan hapus; admin bisa mengakses semuanya.

**Selesai bila:** semua tes di atas hijau dan menu sidebar tidak berubah untuk admin maupun instruktur.

---

## B2 — Kepemilikan transaksi dan kode transaksi (H3)

**Masalah.**
- `Livewire\Payment\Show::mount` dan `CheckoutController::success` menerima `{transaction:code}` tanpa mengecek `user_id`. Siapa pun yang login bisa membuka halaman pembayaran (nama, email, nominal) dan memicu cek status untuk transaksi orang lain.
- Kode transaksi dibuat dengan `'TRX-' . time() . '-' . rand(100, 999)` (`CheckoutService.php:87`, `:136` untuk `BDL-`, `:306`), yaitu detik Unix ditambah 900 kemungkinan, sehingga mudah ditebak. Selain itu, promo menambahkan `'-P' . time()` ke kode yang ada (`CheckoutService.php` pada `applyPromoCode`), jadi kode memanjang tiap kali promo diterapkan, sedangkan **`order_id` Midtrans maksimal 50 karakter**.
- `validatePromo` dan `removePromo` di `CheckoutController` sudah benar (memfilter `user_id`); jangan diubah.

**Langkah.**

1. Buat `app/Policies/TransactionPolicy.php`. Laravel 11 menemukannya otomatis karena namanya mengikuti konvensi (`App\Policies\TransactionPolicy` untuk `App\Models\Transaction`). Mengembalikan 404 (bukan 403) agar penyerang tidak bisa memastikan sebuah kode ada:

   ```php
   <?php

   namespace App\Policies;

   use App\Models\Transaction;
   use App\Models\User;
   use Illuminate\Auth\Access\Response;

   class TransactionPolicy
   {
       public function view(User $user, Transaction $transaction): Response
       {
           return ($transaction->user_id === $user->id || $user->hasRole('admin'))
               ? Response::allow()
               : Response::denyAsNotFound();
       }
   }
   ```

2. `Livewire\Payment\Show`: panggil `Gate::authorize('view', $transaction);` di awal `mount()` **dan** di `hydrate()`, tambahkan `#[Locked]` pada `public Transaction $transaction`, dan di `regenerateToken()` tolak bila `$this->transaction->status !== 'pending'`.
3. `CheckoutController::success`: baris pertama `Gate::authorize('view', $transaction);` (impor `Illuminate\Support\Facades\Gate`; kelas `Controller` bawaan Laravel 11 tidak punya helper `authorize`).
4. Tambahkan di `app/Models/Transaction.php`:

   ```php
   /** order_id Midtrans maks. 50 karakter. ULID = 26 karakter, 80 bit acak, terurut waktu. */
   public static function generateCode(string $prefix = 'TRX'): string
   {
       return $prefix . '-' . strtoupper((string) \Illuminate\Support\Str::ulid());
   }
   ```

5. Ganti semua pembuatan kode di `CheckoutService`: `:87` → `Transaction::generateCode('TRX')`, `:136` → `Transaction::generateCode('BDL')`, `:306` (`removePromoCode`) → `Transaction::generateCode('TRX')`, dan di `applyPromoCode` (`:238`) ganti `$transaction->code . '-P' . time()` dengan `Transaction::generateCode($transaction->bundle_id ? 'BDL' : 'TRX')` agar kode tidak lagi memanjang. Tidak ada kode lain yang mem-parse format kode (sudah di-grep); pencarian admin memakai `LIKE`, jadi tetap jalan. Kode lama di database tidak diubah.

> **Di luar B2 (jangan dikerjakan di sini):** akar masalah M4, yaitu `order_id` berganti saat promo dipasang sehingga pembayaran lewat token lama tidak dikenali webhook, ditangani di Paket C. Perubahan `generateCode` di atas hanya mencegah kode melewati batas 50 karakter.

**Tes** (`tests/Feature/Security/TransactionOwnershipTest.php`): pemilik `GET route('payment.show', $code)` → sukses; user lain → **404**; admin → sukses; user lain memanggil `route('checkout.success', $code)` → 404; `Transaction::generateCode('TRX')` cocok `/^TRX-[0-9A-Z]{26}$/`, panjang ≤ 50, dan dua pemanggilan berbeda.

**Selesai bila:** tes hijau dan satu pembayaran sandbox end-to-end masih berjalan dari checkout sampai halaman sukses.

---

## B3 — Satu pintu enrollment, filter status, kunci unik (H5)

**Masalah.**
- Empat titik akses materi hanya memanggil `->exists()` tanpa filter status sehingga enrollment `cancelled` tetap punya akses. Pola yang benar sudah ada di `SubmissionForm.php:69` (`->whereIn('status', ['active', 'completed'])`).
- Enrollment dibuat di tujuh tempat dengan pola berbeda-beda (`create`, `firstOrCreate`), tanpa kunci unik `(user_id, course_id)` di database sehingga balapan dua request bisa membuat duplikat.
- `firstOrCreate` menemukan baris `cancelled` lama lalu tidak mengaktifkannya kembali: pembeli membayar, tetapi tetap tanpa akses.

**Langkah.**

1. Di `app/Models/Enrollment.php` tambahkan (impor `Illuminate\Database\Eloquent\Builder` dan `Illuminate\Database\UniqueConstraintViolationException`):

   ```php
   public const ACCESS_STATUSES = ['active', 'completed'];

   public function scopeGrantsAccess(Builder $query): Builder
   {
       return $query->whereIn('status', self::ACCESS_STATUSES);
   }

   /**
    * Satu-satunya pintu untuk memberi akses ke kursus. Aman dipanggil berulang atau bersamaan.
    * Mengaktifkan kembali enrollment 'cancelled'; tidak pernah menurunkan 'completed'.
    * Pemanggil mengirim notifikasi hanya bila $e->wasRecentlyCreated || $e->wasChanged('status').
    */
   public static function grant(int $userId, int $courseId): self
   {
       try {
           $enrollment = static::firstOrCreate(
               ['user_id' => $userId, 'course_id' => $courseId],
               ['status' => 'active', 'enrolled_at' => now()]
           );
       } catch (UniqueConstraintViolationException) {
           $enrollment = static::where('user_id', $userId)->where('course_id', $courseId)->firstOrFail();
       }

       if ($enrollment->status === 'cancelled') {
           $enrollment->update(['status' => 'active']);
       }

       return $enrollment;
   }
   ```

2. Tambahkan `->grantsAccess()` pada titik akses siswa berikut (nomor baris per audit ini; cari ulang bila sudah bergeser):

   | File | Baris | Catatan |
   |---|---|---|
   | `Livewire/Classroom/Show.php` | 54 (`mount`) dan 430 (`toggleComplete`) | |
   | `Http/Controllers/LessonDocumentController.php` | 21 | |
   | `Http/Controllers/LessonTaskDownloadController.php` | 18 | |
   | `Livewire/Course/Completion.php` | 30 | **jangan** ubah `:68` (daftar rekomendasi harus tetap mengecualikan semua kursus yang pernah diikuti) |
   | `Livewire/User/Dashboard.php` | 23 dan 32 | `Enrollment::with(...)->where('user_id', ...)->grantsAccess()` |
   | `Http/Controllers/CheckoutController.php` | 25 (`show`) dan 75 (`showBundle`) | agar user `cancelled` bisa membeli ulang, bukan terlempar ke kelas lalu ditolak |

3. Ganti semua pembuatan enrollment dengan `Enrollment::grant(...)`:
   - `CheckoutService.php:34` (`handleFreeEnrollment`, sekarang `Enrollment::create`)
   - `CheckoutService.php:449` dan `:461` (`enrollFromTransaction`)
   - `TransactionManager.php:114` dan `:122` (akan dihapus di B4; cukup pastikan tidak ada yang tertinggal)
   - `EnrollmentApiController.php:56-66` (`store`; hapus juga `'progress' => 0` karena kolom itu tidak ada)
   - `ManualEnrollment.php` method `enroll()` (`:171` pengecekan, `:181` `create`): bila baris sudah ada **dan** `cancelled`, aktifkan kembali dan tampilkan pesan "diaktifkan kembali"; bila `active`/`completed`, tetap tolak seperti sekarang.

4. Migrasi `database/migrations/2026_12_07_100000_add_integrity_unique_keys.php`. Sengaja **gagal dengan pesan jelas bila ada duplikat** alih-alih menghapus data secara diam-diam:

   ```php
   <?php

   use Illuminate\Database\Migrations\Migration;
   use Illuminate\Database\Schema\Blueprint;
   use Illuminate\Support\Facades\DB;
   use Illuminate\Support\Facades\Schema;

   return new class extends Migration
   {
       public function up(): void
       {
           $dupEnrollments = DB::table('enrollments')->select('user_id', 'course_id')
               ->groupBy('user_id', 'course_id')->havingRaw('COUNT(*) > 1')->get()->count();
           $dupUsage = DB::table('promo_code_usage')->select('transaction_id')
               ->groupBy('transaction_id')->havingRaw('COUNT(*) > 1')->get()->count();

           if ($dupEnrollments > 0 || $dupUsage > 0) {
               throw new RuntimeException(
                   "Duplikat ditemukan (enrollments: {$dupEnrollments} grup, promo_code_usage: {$dupUsage} grup). "
                   . 'Tinjau dan rapikan manual, lalu jalankan ulang migrasi.'
               );
           }

           Schema::table('enrollments', fn (Blueprint $t) => $t->unique(['user_id', 'course_id'], 'enr_user_course_uniq'));
           Schema::table('promo_code_usage', fn (Blueprint $t) => $t->unique('transaction_id', 'pcu_transaction_uniq'));
       }

       public function down(): void
       {
           // Kunci asing user_id / transaction_id kini bertumpu pada indeks unik di atas (MySQL membuang
           // indeks implisitnya). Pulihkan indeks biasa dengan nama aslinya dulu, baru lepas yang unik.
           Schema::table('enrollments', fn (Blueprint $t) => $t->index('user_id', 'enrollments_user_id_foreign'));
           Schema::table('enrollments', fn (Blueprint $t) => $t->dropUnique('enr_user_course_uniq'));

           Schema::table('promo_code_usage', fn (Blueprint $t) => $t->index('transaction_id', 'promo_code_usage_transaction_id_foreign'));
           Schema::table('promo_code_usage', fn (Blueprint $t) => $t->dropUnique('pcu_transaction_uniq'));
       }
   };
   ```

   Perhatikan nama tabel: **`promo_code_usage` (tunggal)**, sesuai `PromoCodeUsage::$table`.

5. **Sebelum migrasi dijalankan di produksi**, jalankan dua query baca-saja ini di phpMyAdmin dan laporkan hasilnya ke pemilik bila tidak kosong (jangan dihapus tanpa persetujuan):

   ```sql
   SELECT user_id, course_id, COUNT(*) c FROM enrollments GROUP BY user_id, course_id HAVING c > 1;
   SELECT transaction_id, COUNT(*) c FROM promo_code_usage GROUP BY transaction_id HAVING c > 1;
   ```

**Tes** (`tests/Feature/Security/EnrollmentAccessTest.php`; fixture `enroll($user, $course, 'cancelled')` sudah mendukung parameter status):

- Enrollment `cancelled`: `Livewire::test(Classroom\Show::class)` menghasilkan `isEnrolled === false`; `route('lesson.document')` dan `route('lesson.task.download')` → 403; kursus tidak muncul di dashboard siswa. Status `active` dan `completed` tetap lolos di semua titik itu.
- `Enrollment::grant` dua kali → satu baris; pada `cancelled` → menjadi `active`; pada `completed` → tetap `completed`.
- Menyisipkan baris `(user_id, course_id)` kedua langsung ke database → melempar `UniqueConstraintViolationException`.

**Selesai bila:** tes hijau dan migrasi sukses di database lokal bersih maupun yang sudah berisi data contoh.

---

## B4 — Satu jalur "lunas" yang idempoten (H4) — pekerjaan terbesar

**Masalah:** lihat koreksi 1 dan 5 di atas. Tambahan pada `MidtransWebhookController::handle`:
- Setiap `cancel`/`deny`/`expire`/`pending` yang datang terlambat menimpa status `paid` (`:65-74`); tidak ada lock sehingga dua pengiriman bersamaan bisa menjalankan efek samping dua kali.
- `gross_amount` tidak pernah dibandingkan dengan `transactions.amount`.
- `raw_response` menyimpan `$request->all()` (payload mentah dari luar), bukan respons terverifikasi.
- `catch` mengembalikan `$e->getMessage()` ke pemanggil (`:80-81`).
- `cancel`/`deny`/`expire` semuanya ditulis `failed`, sementara `syncMidtrans` memetakan `cancelled`/`expired`.

**Rancangan (ikuti persis agar perilaku konsisten).**

*Aturan transisi status:*

| Status lokal saat ini | Status gateway | Hasil |
|---|---|---|
| `paid` atau `success` | apa pun | **tidak berubah**, tidak ada efek samping; `refund`/`chargeback` hanya di-`Log::warning` untuk ditinjau manual |
| `pending` / `failed` / `cancelled` / `expired` | `settlement`, atau `capture` dengan `fraud_status=accept` | `paid` (pembayaran terlambat setelah kedaluwarsa tetap uang nyata) |
| apa pun selain lunas | `pending`, `authorize` | `pending` |
| apa pun selain lunas | `deny`, `failure` | `failed` |
| apa pun selain lunas | `cancel` | `cancelled` |
| apa pun selain lunas | `expire` | `expired` |
| apa pun selain lunas | `capture` dengan `fraud_status≠accept` | `pending` (tinjau manual) |

*Aturan nominal:* nominal dibandingkan sebagai bilangan bulat rupiah. Bayar **kurang** dari `amount` → jangan buka akses, `Log::critical` (sertakan kode transaksi dan kedua nominal), status tetap, balas 200 supaya Midtrans berhenti mengulang. Bayar **lebih atau sama** → lunas (kasus token lama sebelum promo dipasang).

**Langkah.**

1. `app/Models/Transaction.php`:

   ```php
   public const PAID_STATUSES = ['paid', 'success']; // data lama memakai 'success'; tulisan baru selalu 'paid'

   public function isPaid(): bool
   {
       return in_array($this->status, self::PAID_STATUSES, true);
   }

   /** null = jangan ubah status (mis. refund/chargeback). */
   public static function statusFromGateway(string $status, string $fraud = 'accept'): ?string
   {
       return match ($status) {
           'settlement' => 'paid',
           'capture' => $fraud === 'accept' ? 'paid' : 'pending',
           'pending', 'authorize' => 'pending',
           'deny', 'failure' => 'failed',
           'cancel' => 'cancelled',
           'expire' => 'expired',
           default => null,
       };
   }
   ```

2. `CheckoutService`: ekstrak blok `Http::withBasicAuth(...)->get(.../status)` di `handlePaymentSuccess` menjadi `public function fetchMidtransStatus(string $orderId): ?array` (kembalikan `null` bila respons tidak sukses). Memakai HTTP client Laravel (bukan SDK cURL) membuatnya bisa di-fake di tes dengan `Http::fake()`.

3. `CheckoutService`: tambahkan `applyGatewayStatus`, **satu-satunya** tempat status transaksi berubah akibat gateway atau aksi admin. Kerangka (lengkapi detail sesuai tabel aturan di atas):

   ```php
   public function applyGatewayStatus(Transaction $transaction, array $gateway): string
   {
       [$outcome, $firstTimePaid] = DB::transaction(function () use ($transaction, $gateway) {
           $tx = Transaction::whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();

           $new = Transaction::statusFromGateway(
               (string) ($gateway['transaction_status'] ?? ''),
               (string) ($gateway['fraud_status'] ?? 'accept')
           );

           if ($tx->isPaid()) {                      // sudah lunas: tidak turun, tidak ada efek ulang
               if ($new === null) {
                   Log::warning('Midtrans: status pasca-lunas perlu ditinjau manual', [...]);
               }
               return ['already_paid', false];
           }
           if ($new === null) {
               return ['ignored', false];
           }
           if ($new !== 'paid') {
               $tx->update(['status' => $new, 'payment_type' => $gateway['payment_type'] ?? $tx->payment_type, 'raw_response' => $gateway]);
               return [$new, false];
           }

           $paidAmount = (int) round((float) ($gateway['gross_amount'] ?? 0));
           if ($paidAmount < (int) $tx->amount) {
               Log::critical('Midtrans: nominal kurang dari tagihan', [...]);
               $tx->update(['raw_response' => $gateway]);
               return ['underpaid', false];
           }

           $tx->update(['status' => 'paid', 'payment_type' => $gateway['payment_type'] ?? $tx->payment_type, 'raw_response' => $gateway]);
           $this->recordPromoUsage($tx);      // dengan lock baris promo
           $this->enrollFromTransaction($tx);  // hanya DB (Enrollment::grant), tanpa notifikasi
           return ['paid', true];
       });

       if ($firstTimePaid) {
           $this->sendPaymentNotifications($transaction->refresh()); // di LUAR transaksi DB
           $this->notifyEnrollment($transaction);                    // hasil pecahan enrollFromTransaction
       }

       return $outcome;
   }
   ```

   Hal yang wajib:
   - **Notifikasi dikirim setelah commit**, bukan di dalam `DB::transaction` (notifikasi masuk antrean; worker bisa membacanya sebelum commit selesai). Karena itu pecah `enrollFromTransaction` menjadi dua: bagian DB (di dalam) dan `notifyEnrollment` (di luar; kirim hanya untuk enrollment yang `wasRecentlyCreated || wasChanged('status')`, termasuk notifikasi instruktur untuk transaksi kursus tunggal seperti sekarang).
   - `recordPromoUsage`: `PromoCode::lockForUpdate()->find(...)`, lalu `PromoCodeUsage::firstOrCreate(['transaction_id' => $tx->id], [...])`; panggil `incrementUsage()` **hanya bila** `wasRecentlyCreated`. Kunci unik dari B3 menjadi jaring pengaman.
   - Bundle: `enrollFromTransaction` sudah menangani `bundle_id`; pastikan `Enrollment::grant` dipakai untuk setiap kursus bundle.

4. Refaktor `handlePaymentSuccess` agar memakai jalur yang sama:
   - sudah lunas → `true`;
   - `amount <= 0` → `applyGatewayStatus($transaction, ['transaction_status' => 'settlement', 'gross_amount' => 0, 'payment_type' => 'free', 'status_message' => 'Free transaction via promo'])`;
   - selain itu → `fetchMidtransStatus($transaction->code)` (`null` → `false`) lalu `applyGatewayStatus`; hasil `paid` atau `already_paid` → `true`.

5. Tulis ulang `MidtransWebhookController::handle` (hapus konstruktor, `markAsPaid`, dan pemakaian SDK `Notification`):

   ```php
   public function handle(Request $request, CheckoutService $checkout)
   {
       $payload = $request->all();
       $orderId = (string) ($payload['order_id'] ?? '');
       $serverKey = (string) config('services.midtrans.server_key');

       // 1. Tanda tangan pada payload: bukti pengirim adalah Midtrans
       $expected = hash('sha512', $orderId . ($payload['status_code'] ?? '') . ($payload['gross_amount'] ?? '') . $serverKey);
       if ($serverKey === '' || !hash_equals($expected, (string) ($payload['signature_key'] ?? ''))) {
           Log::warning('Midtrans webhook: signature mismatch', ['order_id' => $orderId, 'ip' => $request->ip()]);
           return response()->json(['message' => 'Invalid signature'], 403);
       }

       $transaction = Transaction::where('code', $orderId)->first();
       if (!$transaction) {
           Log::warning('Midtrans webhook: transaksi tidak ditemukan', ['order_id' => $orderId]);
           return response()->json(['message' => 'Transaction not found'], 404);
       }

       try {
           // 2. Status otoritatif diambil dari API Midtrans, bukan dari body request
           $gateway = $checkout->fetchMidtransStatus($orderId);
           if ($gateway === null) {
               return response()->json(['message' => 'Status check failed'], 503); // Midtrans akan mengulang
           }

           return response()->json(['message' => 'OK', 'result' => $checkout->applyGatewayStatus($transaction, $gateway)]);
       } catch (\Throwable $e) {
           Log::error('Midtrans webhook error', ['order_id' => $orderId, 'error' => $e->getMessage()]);
           return response()->json(['message' => 'Internal error'], 500); // tanpa pesan exception
       }
   }
   ```

   Catatan: tombol "Test notification" di dashboard Midtrans akan tetap menghasilkan 404 karena `order_id`-nya tidak ada; itu perilaku lama.

6. `TransactionManager`:
   - `syncMidtrans`: ganti pemetaan `match` dan `save()` dengan `applyGatewayStatus($transaction, json_decode(json_encode($status), true))`; pertahankan penanganan 404 Midtrans yang sudah ada.
   - `updateStatus`: bila status baru `paid`/`success`, panggil `applyGatewayStatus($transaction, ['transaction_status' => 'settlement', 'gross_amount' => $transaction->amount, 'payment_type' => 'manual', 'status_message' => "Manual oleh admin #{$admin->id}: {$this->statusNote}"])`; status lain tetap seperti sekarang. Hapus method `enrollUser()`.
   - Pastikan tidak ada lagi kode yang menulis `'success'` sebagai status baru.

**Tes** (`tests/Feature/Security/PaymentFlowTest.php`). Persiapan: `config(['services.midtrans.server_key' => 'SB-Mid-server-test', 'services.midtrans.is_production' => false])`, `Http::fake([...midtrans.com...])`, `Notification::fake()`; transaksi dibuat langsung dengan `Transaction::create([...])` (belum ada factory); tanda tangan dihitung di tes dengan `hash('sha512', $orderId . $statusCode . $gross . $key)`. Kasus minimal:

1. Tanda tangan salah → 403, status tidak berubah.
2. `settlement` → `paid`, enrollment terbentuk, `PaymentInvoiceNotification` terkirim ke pembeli, `AdminPaymentReceivedNotification` ke admin; dengan promo → baris `promo_code_usage` terbentuk dan `used_count` naik tepat 1.
3. **Webhook lalu `success()`** → notifikasi dan pemakaian promo tidak ganda (`assertSentToTimes(..., 1)`, `used_count` +1 saja).
4. **`success()` lalu webhook** → sama seperti nomor 3.
5. `expire`/`cancel`/`pending`/`deny` yang datang **setelah** lunas → status tetap `paid`, enrollment tetap ada.
6. `settlement` setelah status `expired` → menjadi `paid`.
7. `gross_amount` kurang dari `amount` → tidak lunas, tidak ada enrollment, `Log::critical` tercatat, respons 200.
8. Transaksi **bundle** (`course_id` null) → semua kursus bundle ter-enroll, tidak ada error 500.
9. Enrollment `cancelled` + pembayaran → enrollment aktif kembali dan notifikasi terkirim.
10. API status Midtrans gagal (`Http::response('', 500)`) → webhook 503 dan transaksi tidak berubah.
11. Exception di dalam proses → respons 500 yang **tidak** memuat pesan exception.
12. Memanggil `applyGatewayStatus` dua kali berturut-turut → pemanggilan kedua mengembalikan `already_paid` dan efek samping tetap sekali.

**Verifikasi di sandbox Midtrans** (bukan hanya tes otomatis): bayar satu transaksi dengan promo, **tutup tab browser sebelum redirect**, lalu pastikan status `paid`, baris `promo_code_usage` ada, `used_count` naik 1, dan email invoice masuk (bergantung pada worker dari A4).

**Data historis (laporkan, jangan perbaiki otomatis).** Transaksi lama yang lunas lewat webhook-lebih-dulu tidak punya catatan promo. Jalankan dua query baca-saja ini dan kirim hasilnya ke pemilik; keputusan backfill ada di pemilik:

```sql
SELECT t.id, t.code, t.promo_code_id, t.discount_amount
FROM transactions t LEFT JOIN promo_code_usage u ON u.transaction_id = t.id
WHERE t.status IN ('paid','success') AND t.promo_code_id IS NOT NULL AND u.id IS NULL;

SELECT p.id, p.code, p.used_count,
       (SELECT COUNT(*) FROM transactions t WHERE t.promo_code_id = p.id AND t.status IN ('paid','success')) AS lunas
FROM promo_codes p;
```

**Selesai bila:** 12 kasus tes hijau, uji sandbox di atas lulus, `grep -rn "markAsPaid" app` tidak menemukan apa pun, dan `grep -rn "'status' => 'success'" app` hanya menemukan `Api/AuthController.php` (itu respons login API, bukan status transaksi).

---

## B5 — API enroll dan reset password: kirim tautan, bukan password (M10)

**Masalah** (`app/Http/Controllers/Api/EnrollmentApiController.php`): lihat koreksi 4. Selain itu `resetPassword` mengganti password akun mana pun (termasuk admin) bagi pemegang API key, dan blok `catch` mengembalikan `$e->getMessage()`.

**Langkah.**

1. `resetPassword`: **jangan lagi mengubah password**. Ganti seluruh isi `try` dengan:

   ```php
   $status = \Illuminate\Support\Facades\Password::sendResetLink(['email' => $request->email]);

   if ($status === \Illuminate\Support\Facades\Password::RESET_THROTTLED) {
       return response()->json(['success' => false, 'message' => 'Terlalu sering. Coba lagi sebentar lagi.'], 429);
   }

   return response()->json([
       'success' => $status === \Illuminate\Support\Facades\Password::RESET_LINK_SENT,
       'message' => $status === \Illuminate\Support\Facades\Password::RESET_LINK_SENT
           ? 'Tautan reset password dikirim ke email pengguna.'
           : 'Gagal mengirim tautan reset password.',
   ]);
   ```

   Hapus impor `Hash`/`Str` bila tidak terpakai lagi di method ini.

2. `store`: setelah `DB::commit()` dan hanya bila `$isNewUser`, kirim tautan atur-password, dibungkus `try/catch` agar kegagalan email **tidak** menggagalkan enrollment:

   ```php
   if ($isNewUser) {
       try {
           \Illuminate\Support\Facades\Password::sendResetLink(['email' => $user->email]);
       } catch (\Throwable $e) {
           \Illuminate\Support\Facades\Log::error('Gagal kirim tautan atur-password (API enroll): ' . $e->getMessage());
       }
   }
   ```

   Ubah teks respons dari "Kredensial dikirim via email" menjadi "Tautan atur password dikirim via email". Hapus variabel `$password` yang tidak terpakai. Enrollment dibuat dengan `Enrollment::grant()` (B3), notifikasi hanya bila `wasRecentlyCreated || wasChanged('status')`.

3. Kedua `catch (\Exception $e)` yang mengembalikan `$e->getMessage()`: ganti dengan `Log::error(...)` dan pesan generik ("Enrollment failed" / "Reset password failed"), kode 500.

4. *Keterbatasan yang disengaja:* email bawaan Laravel berbahasa Inggris ("Reset Password Notification") dan tautannya kedaluwarsa dalam 60 menit (`config/auth.php`). Untuk pembeli baru, ini terasa kurang meyakinkan; membuat notifikasi khusus berbahasa Indonesia ("Selamat datang, atur password Anda") dengan masa berlaku lebih panjang dicatat sebagai pekerjaan lanjutan, bukan bagian B5.

**Tes** (`tests/Feature/Security/ApiEnrollmentTest.php`; atur kunci dengan `config(['services.lms.api_key' => 'k'])` dan kirim header `X-API-KEY`; `Notification::fake()`):

- `POST /api/v1/reset-password` untuk user yang ada → hash password di database **tidak berubah** dan `ResetPassword` terkirim ke user itu; tanpa header kunci → 401; email tak terdaftar → 422.
- `POST /api/v1/enroll` dengan email baru → user dan enrollment terbentuk, `ResetPassword` terkirim, pesan respons tidak lagi menyebut "kredensial"; email yang sudah ada → tidak ada `ResetPassword`; permintaan yang sama dua kali → tetap satu enrollment.
- Paksa error (mis. `course_id` tidak valid yang lolos validasi lewat mock, atau stub yang melempar exception) → respons 500 tidak memuat pesan exception.

**Selesai bila:** tes hijau dan satu enroll uji dari website utama menghasilkan email tautan atur-password yang bisa dipakai login.

---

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

## Di luar Paket B (jangan dikerjakan di sini)

- **M4:** `order_id` berganti saat promo dipasang atau dilepas, sehingga pembayaran lewat token lama tidak dikenali webhook. Butuh tabel riwayat order_id. Paket C.
- **Kuota promo:** pengecekan batas pakai terjadi saat promo dipasang, sedangkan hitungan naik saat dibayar, sehingga beberapa pembeli bisa melewati batas. Butuh mekanisme reservasi. Paket C.
- **Refund/chargeback otomatis:** B4 hanya mencatat peringatan dan tidak mencabut akses.
- **Pemindahan route webhook ke `routes/api.php`** (agar tidak membuat baris sesi per panggilan) dan throttle webhook: tunda; throttle berisiko menolak ulang-kirim sah dari Midtrans.

## Laporan balik ke pemilik (template)

```
Paket B — status
B1: [selesai/belum]  tes instruktur: 403 di transactions/promo-codes? [ya/tidak]
B2: [selesai/belum]  tes 404 untuk user lain? [ya/tidak]  contoh kode baru: TRX-________
B3: [selesai/belum]  duplikat enrollments: ___ grup, duplikat promo_code_usage: ___ grup
                     migrasi dijalankan di produksi? [ya/tidak, tanggal/jam]  backup disimpan? [ya/tidak]
B4: [selesai/belum]  12 kasus tes hijau? [ya/tidak]
                     uji sandbox "tutup tab sebelum redirect": status=___ promo_code_usage=___ used_count naik=___ invoice diterima=___
                     transaksi lunas berpromo tanpa catatan pemakaian (query historis): ___ baris
                     promo dengan used_count < jumlah lunas: ___ kode
B5: [selesai/belum]  email tautan atur-password diterima pembeli uji? [ya/tidak]
Hasil `php artisan test`: ___ lulus / ___ gagal (sebelum paket: ___ gagal)
Hal yang menyimpang dari instruksi ini dan alasannya: ___
```
