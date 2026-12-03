# Audit Keamanan & Performa — LMS Trilogika Edutama

- **Tanggal audit:** 3 Desember 2026
- **Commit yang diaudit:** `8713c89` (branch `claude/brave-fermi-b9gfdv`)
- **Stack:** Laravel 11.47, Livewire 3.7.3, Midtrans PHP 2.6.2, spipu/html2pdf 5.3.3 (TCPDF), simple-qrcode 4.2, Spatie Permission 6
- **Target deploy:** Shared hosting cPanel (CloudLinux alt-php 8.2, terdeteksi dari `public/error_log`), tanpa SSH

> **Catatan penting tentang Livewire 3.** Hampir semua halaman siswa (player, kuis, post-test, pembayaran) dibangun dengan Livewire. Di Livewire 3, **setiap properti `public` tanpa atribut `#[Locked]` bisa diubah langsung dari console browser** (`$wire.set('namaProperti', nilai)` atau `Livewire.first().set(...)`). Checksum snapshot tidak mencegah ini. Banyak temuan Critical/High di bawah berakar dari pola ini, jadi aturan tim ke depan: **status, skor, flag akses, dan hitungan percobaan wajib `#[Locked]` dan selalu dihitung ulang dari database sebelum aksi penting.**

---

## Ringkasan Temuan

| ID | Tingkat | Temuan | Lokasi utama |
|---|---|---|---|
| C1 | **Critical** | Upload tugas akhir tanpa whitelist ekstensi → RCE (upload `.php`) & Stored XSS ke admin | `app/Livewire/Classroom/SubmissionForm.php:22,60` |
| C2 | **Critical** | Post-Test/Pre-Test bisa dinilai ulang berkali-kali & batas waktu tidak dicek server | `app/Livewire/Classroom/PostTestPlayer.php:16-23,220-297` |
| C3 | **Critical** | Kuis lesson: batas percobaan & tampilan kunci jawaban bisa dibypass dari browser; timer hanya di client | `app/Livewire/Classroom/QuizPlayer.php:16-31,144-326` |
| C4 | **Critical*** | `.htaccess` root rusak (typo) → situs 500 atau `.env`/`.git`/`storage` terekspos jika docroot = folder proyek | `.htaccess:1-4`, `htaccess` |
| H1 | High | Role instruktur terlalu kuat: ubah status transaksi jadi lunas, buat promo 100%, kelola kursus instruktur lain (IDOR) | `routes/web.php:51-112`, `app/Livewire/Admin/*` |
| H2 | High | Stored XSS via konten lesson teks & artikel Help Center (`{!! !!}`), iframe video menerima URL non-YouTube | `resources/views/livewire/classroom/show.blade.php:565,855`, `help-center/index.blade.php:77` |
| H3 | High | IDOR halaman pembayaran & success: transaksi orang lain bisa dibuka, kode transaksi mudah ditebak | `app/Livewire/Payment/Show.php:184`, `CheckoutController.php:154`, `CheckoutService.php:87` |
| H4 | High | Webhook Midtrans tidak idempoten: status lunas bisa mundur, nominal tidak dicocokkan, kuota promo jebol, bundle & refund tidak ditangani | `app/Http/Controllers/Api/MidtransWebhookController.php:47-99` |
| H5 | High | Enrollment berstatus `cancelled` tetap bisa akses materi, PDF, dan file tugas | `Classroom/Show.php:53`, `LessonDocumentController.php:21`, `LessonTaskDownloadController.php:74` |
| H6 | High | Enumerasi sertifikat via nomor berurutan + PDF dibuat ulang tiap request (DoS) + QR PNG butuh `imagick` | `Certificate/Validate.php:47-50`, `CertificatePdfController.php`, `CertificateService.php:271` |
| H7 | High | API login admin via **GET** (password di URL), enumerasi email admin, tanpa rate limit | `app/Http/Controllers/Api/AuthController.php:12-34`, `routes/api.php:18` |
| H8 | High | Semua email (invoice, sertifikat, enrollment) masuk antrean `database` tapi tidak ada worker → tidak pernah terkirim | `app/Notifications/*`, `routes/console.php` |
| M1 | Medium | "Mark Complete" bisa dipanggil tanpa menonton video / tanpa upload tugas; flag akses Livewire tidak dikunci | `Classroom/Show.php:20-33,413-470` |
| M2 | Medium | Route debug `/test-notification` masih aktif (spam email + `sleep(6)` per request) | `routes/web.php:163-222` |
| M3 | Medium | `public/error_log` ter-commit & bisa diunduh publik (bocor username cPanel & path server) | `public/error_log` |
| M4 | Medium | Apply/remove promo mengganti `order_id` → pembayaran via token lama tidak dikenali (bayar tapi tidak dapat akses) | `CheckoutService.php:238-264,306` |
| M5 | Medium | URL video bocor lewat API kursus; video MP4 upload ada di disk publik tanpa auth; embed belum di-hardening | `Api/CourseApiController.php:33`, `CourseCurriculum.php:400` |
| M6 | Medium | N+1 query di player kelas (query di dalam loop Blade, query lesson duplikat tiap interaksi) | `classroom/show.blade.php:111,125,391,404,468`, `Classroom/Show.php:174,505,527,583` |
| M7 | Medium | Dashboard siswa eager-load **semua nilai semua siswa** per kursus + konten lesson penuh | `app/Livewire/User/Dashboard.php:23,32` |
| M8 | Medium | Ketergantungan `storage:link` (thumbnail, avatar, video) tanpa solusi cPanel | `config/filesystems.php`, banyak view `Storage::url()` |
| M9 | Medium | `ApiKeyMiddleware` pakai `env()` (mati saat config di-cache) & perbandingan tidak timing-safe | `app/Http/Middleware/ApiKeyMiddleware.php:19-21` |
| M10 | Medium | API reset password membuat password acak tapi tidak pernah dikirim → user terkunci | `Api/EnrollmentApiController.php:113-152` |
| L1 | Low | Upload video 50MB pasti gagal (limit temp Livewire default 12MB + limit PHP cPanel) | `CourseCurriculum.php:368` |
| L2 | Low | `Access-Control-Allow-Origin: *` pada PDF materi berbayar | `LessonDocumentController.php:38-50` |
| L3 | Low | Webhook mengembalikan pesan exception ke pemanggil & tanpa throttle | `MidtransWebhookController.php:79-82` |
| L4 | Low | Log `single` tumbuh tanpa batas (kuota disk/inode cPanel); checklist `.env` produksi | `config/logging.php`, `.env.example` |
| L5 | Low | Script CDN admin (Trix, SortableJS) tanpa SRI; indikasi domain pernah jalan di PHP lama | `layouts/admin.blade.php:15-19`, `public/error_log` |

\* C4 bersifat kondisional: Critical jika document root subdomain mengarah ke folder proyek (bukan `public/`). Wajib diverifikasi hari ini (cara cek ada di bagian C4).

**Yang sudah benar (tidak perlu diubah):** verifikasi `signature_key` SHA512 dengan `hash_equals` sudah ada; SDK Midtrans `Notification` sudah me-*refetch* status ke API Midtrans; `gross_amount` Snap diambil dari DB (bukan input form); Server Key tidak muncul di Blade/JS; route webhook sudah dikecualikan dari CSRF; file dokumen & tugas lesson disimpan di disk privat dengan cek enrollment; URL sertifikat memakai UUID; template sertifikat sudah memakai `public_path()` (bukan URL HTTP); semua form POST punya `@csrf`; aset Vite sudah ter-compile di `public/build`; login web sudah di-throttle (Breeze).

---

## Tips cPanel tanpa SSH (dipakai di banyak perbaikan)

1. **Menjalankan perintah artisan sekali jalan** → cPanel » *Cron Jobs* » buat job *Once Per Minute* dengan perintah di bawah, tunggu 1–2 menit, cek hasilnya di file log, **lalu hapus cron-nya**:
   ```bash
   cd /home/trij1168/public_html/lms.trilogikaedutama.id && /opt/alt/php82/usr/bin/php artisan migrate --force >> storage/logs/cron-once.log 2>&1
   ```
   Pola yang sama untuk `optimize:clear`, `config:cache`, `storage:link`, atau command custom.
2. **Composer**: jalankan `composer require ...` / `composer install --no-dev --optimize-autoloader` di laptop, lalu upload folder `vendor/` + `composer.lock` (zip → upload via File Manager → Extract).
3. **SQL manual** (alternatif migrasi): cPanel » phpMyAdmin » tab *SQL*.
4. Path PHP CLI CloudLinux terdeteksi dari error log: `/opt/alt/php82/usr/bin/php`.

---

# CRITICAL

## C1 — Upload Tugas Akhir Tanpa Whitelist → Remote Code Execution & Stored XSS

**Lokasi**
- `app/Livewire/Classroom/SubmissionForm.php:21-24` → rule hanya `'file' => 'required|file|max:10240'`
- `app/Livewire/Classroom/SubmissionForm.php:60` → `$this->file->store('submissions/' . $this->course->id, 'public')`
- `resources/views/livewire/admin/submission-manager.blade.php:108,221` dan `resources/views/livewire/classroom/submission-form.blade.php:71` → file dibuka via `Storage::url()` (`target="_blank"`, origin yang sama)

**Risiko**
- `store()` memberi nama file acak tapi **ekstensinya ditebak dari MIME**. File berisi `<?php ... ?>` terdeteksi `text/x-php` → tersimpan sebagai `xxxx.php` di `storage/app/public/submissions/{id}/`. Begitu folder itu bisa diakses lewat `/storage/...` (symlink atau disalin ke `public_html`), Apache/LiteSpeed **mengeksekusinya** → pengambilalihan server penuh: `.env` (password DB, `MIDTRANS_SERVER_KEY`, kredensial SMTP), seluruh data siswa, dan semua sertifikat.
- File `.html`/`.svg` berisi JavaScript akan berjalan di sesi admin/instruktur saat mereka klik "lihat file" → session hijack akun admin.
- Siswa mana pun yang sudah enroll (termasuk kursus gratis) bisa melakukan ini.

**Perbaikan**

1) `app/Livewire/Classroom/SubmissionForm.php`
```php
use App\Models\Enrollment;
use Illuminate\Support\Str;

protected $rules = [
    'file'  => 'required|file|max:10240|mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,zip,rar,jpg,jpeg,png',
    'notes' => 'nullable|string|max:2000',
];

public function submit()
{
    $this->validate();
    $userId = auth()->id();

    abort_unless(
        Enrollment::where('user_id', $userId)
            ->where('course_id', $this->course->id)
            ->whereIn('status', ['active', 'completed'])
            ->exists(),
        403
    );

    // Ekstensi dari MIME (bukan nama file), lalu cocokkan whitelist sekali lagi
    $ext = strtolower((string) $this->file->extension());
    $allowed = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'zip', 'rar', 'jpg', 'jpeg', 'png'];
    abort_unless(in_array($ext, $allowed, true), 422, 'Tipe file tidak diizinkan.');

    $isLate = $this->course->isSubmissionExpiredForUser($userId);
    $originalName = $this->file->getClientOriginalName();

    // Disk 'local' = storage/app/private → TIDAK bisa diakses via URL
    $path = $this->file->storeAs('submissions/' . $this->course->id, Str::uuid() . '.' . $ext, 'local');

    if ($this->submission && $this->submission->file_path) {
        Storage::disk('local')->delete($this->submission->file_path);
        Storage::disk('public')->delete($this->submission->file_path); // file lama sebelum perbaikan
    }

    // ... sisa kode updateOrCreate & notifikasi tetap sama
}
```

2) Controller unduhan dengan cek kepemilikan — `app/Http/Controllers/SubmissionDownloadController.php`
```php
<?php

namespace App\Http\Controllers;

use App\Models\Submission;
use Illuminate\Support\Facades\Storage;

class SubmissionDownloadController extends Controller
{
    public function __invoke(Submission $submission)
    {
        $user = auth()->user();
        $course = $submission->course;

        $allowed = $user->id === $submission->user_id
            || $user->hasRole('admin')
            || ($user->hasRole('instructor') && $course && $course->instructor_id === $user->id);

        abort_unless($allowed, 403);

        foreach (['local', 'public'] as $disk) {
            if ($submission->file_path && Storage::disk($disk)->exists($submission->file_path)) {
                // Selalu attachment + nosniff: browser tidak akan merender HTML/SVG
                return Storage::disk($disk)->download($submission->file_path, $submission->file_name, [
                    'Content-Type' => 'application/octet-stream',
                    'X-Content-Type-Options' => 'nosniff',
                ]);
            }
        }

        abort(404);
    }
}
```
`routes/web.php` (di dalam grup `auth`):
```php
Route::get('/submissions/{submission}/download', \App\Http\Controllers\SubmissionDownloadController::class)
    ->name('submission.download');
```
Ganti di Blade (`submission-manager.blade.php:108,221` dan `submission-form.blade.php:71`):
```blade
<a href="{{ route('submission.download', $submission) }}">Unduh</a>
```

3) **Lapisan pengaman di folder upload publik.** Buat file `.htaccess` di `storage/app/public/` **dan** di `public/storage/` (jika folder/symlink itu ada):
```apache
Options -Indexes -ExecCGI
RemoveHandler .php .phtml .php3 .php4 .php5 .php7 .php8 .phar
RemoveType .php .phtml .php3 .php4 .php5 .php7 .php8 .phar
<FilesMatch "(?i)\.(php\d?|phtml|phar|pht|shtml|html?|svg|js|cgi|pl|py|sh)$">
    Require all denied
</FilesMatch>
```

4) **Tindakan segera via File Manager:** buka `storage/app/public/submissions/` (dan `public/storage/submissions/` bila ada), cari file berekstensi `.php`, `.phtml`, `.phar`, `.html`, `.svg`. Jika ada, anggap server sudah disusupi: hapus file, ganti password DB, ganti `APP_KEY`, rotasi Server Key Midtrans dan password SMTP.

---

## C2 — Post-Test/Pre-Test Bisa Dinilai Ulang & Batas Waktu Tidak Dicek Server

**Lokasi**
- `app/Livewire/Classroom/PostTestPlayer.php:16-23` → `$questions`, `$currentAttempt`, `$submitted`, `$score`, `$passed`, `$remainingSeconds` semuanya `public` tanpa `#[Locked]`
- `PostTestPlayer.php:220-234` (`submitPostTest`) dan `:242-297` (`processSubmission`) → tidak mengecek `completed_at` maupun `isExpired()`
- `app/Livewire/Classroom/PreTestPlayer.php` → pola identik

**Risiko**
Dari console browser:
```js
$wire.set('submitted', false); $wire.submitPostTest();
```
`processSubmission()` akan **menimpa skor attempt yang sudah selesai**. Karena skor langsung ditampilkan, siswa bisa mengganti satu jawaban per percobaan dan melihat skornya naik/turun → seluruh kunci jawaban ketahuan dan lulus 100% tanpa memakai jatah retry. Batas waktu juga hanya ditegakkan lewat `wire:poll` yang bisa dimatikan siswa. Untuk program bersertifikat BNSP, ini merusak kredibilitas sertifikat secara langsung.

**Perbaikan** — `app/Livewire/Classroom/PostTestPlayer.php` (terapkan pola yang sama ke `PreTestPlayer.php`)
```php
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;

#[Locked] public $questions = [];
#[Locked] public $currentAttempt = null;
#[Locked] public $submitted = false;
#[Locked] public $score = 0;
#[Locked] public $passed = false;
#[Locked] public $remainingSeconds = null;
#[Locked] public $preTestScore = null;
public $answers = []; // satu-satunya yang boleh berubah, dan selalu disaring di server

/** Attempt milik user yang masih terbuka, diambil ulang dari DB. */
protected function openAttempt(bool $lock = false): ?PostTestAttempt
{
    if (!$this->currentAttempt) {
        return null;
    }

    $query = PostTestAttempt::whereKey($this->currentAttempt->id)
        ->where('user_id', Auth::id())
        ->whereNull('completed_at');

    return $lock ? $query->lockForUpdate()->first() : $query->first();
}

/** Buang jawaban untuk soal/opsi yang bukan milik attempt ini. */
protected function sanitizedAnswers(): array
{
    $clean = [];
    foreach (collect($this->questions) as $question) {
        $optionId = $this->answers[$question->id] ?? null;
        $clean[$question->id] = ($optionId !== null && $question->options->contains('id', (int) $optionId))
            ? (int) $optionId
            : null;
    }
    return $clean;
}

public function selectOption($questionId, $optionId)
{
    $attempt = $this->openAttempt();
    if ($this->submitted || !$attempt || $attempt->isExpired()) {
        return;
    }
    $this->answers[(int) $questionId] = (int) $optionId;
    $this->answers = $this->sanitizedAnswers();
}

public function saveAnswers()
{
    $attempt = $this->openAttempt();
    if ($this->submitted || !$attempt || $attempt->isExpired()) {
        return;
    }
    foreach ($this->sanitizedAnswers() as $questionId => $optionId) {
        if ($optionId !== null) {
            PostTestAnswer::updateOrCreate(
                ['attempt_id' => $attempt->id, 'question_id' => $questionId],
                ['selected_option_id' => $optionId, 'is_correct' => $this->isCorrectOption($questionId, $optionId)]
            );
        }
    }
}

public function submitPostTest()
{
    $attempt = $this->openAttempt();
    if (!$attempt) {
        $this->submitted = true; // sudah dinilai → tidak boleh dinilai ulang
        return;
    }

    if ($attempt->isExpired()) {
        // Waktu habis: nilai HANYA jawaban yang sudah tersimpan sebelum deadline
        $this->answers = PostTestAnswer::where('attempt_id', $attempt->id)
            ->pluck('selected_option_id', 'question_id')->toArray();
        return $this->processSubmission();
    }

    $this->saveAnswers();
    $unanswered = collect($this->sanitizedAnswers())->filter(fn ($v) => is_null($v))->count();
    if ($unanswered > 0) {
        session()->flash('error', "Masih ada {$unanswered} soal yang belum dijawab.");
        return;
    }

    return $this->processSubmission();
}

protected function processSubmission()
{
    $graded = DB::transaction(function () {
        // Kunci baris: double-click / request paralel tidak bisa menilai dua kali
        $attempt = $this->openAttempt(lock: true);
        if (!$attempt) {
            return false;
        }

        $answers = $this->sanitizedAnswers();
        $totalPoints = 0;
        $earnedPoints = 0;

        foreach ($this->questions as $question) {
            $totalPoints += $question->point;
            $selected = $answers[$question->id] ?? null;
            $correctId = optional($question->options->firstWhere('is_correct', true))->id;
            $isCorrect = $selected !== null && $selected === $correctId;
            if ($isCorrect) {
                $earnedPoints += $question->point;
            }
            PostTestAnswer::updateOrCreate(
                ['attempt_id' => $attempt->id, 'question_id' => $question->id],
                ['selected_option_id' => $selected, 'is_correct' => $isCorrect]
            );
        }

        $this->score = $totalPoints > 0 ? round(($earnedPoints / $totalPoints) * 100, 2) : 0;
        $this->passed = $this->score >= $this->postTest->passing_score;
        $attempt->update(['score' => $this->score, 'passed' => $this->passed, 'completed_at' => now()]);
        $this->currentAttempt = $attempt;

        return true;
    });

    if (!$graded) {
        $this->submitted = true;
        return;
    }

    $this->submitted = true;
    // ... lanjutkan blok gradingService / poin / redirect yang sudah ada (baris 278-296)
}
```
Bonus performa: penilaian sekarang memakai opsi yang sudah dimuat (`$question->options`), bukan `PostTestQuestion::find()` per soal (N+1 di `isCorrectOption`).

---

## C3 — Kuis Lesson: Batas Percobaan, Kunci Jawaban, dan Timer Bisa Dibypass

**Lokasi**
- `app/Livewire/Classroom/QuizPlayer.php:16-31` → semua state publik tanpa `#[Locked]`
- `QuizPlayer.php:144-149, 310-315` → `startQuiz()`/`retryQuiz()` percaya pada properti `$canRetry`
- `QuizPlayer.php:212-277` → `submitQuiz()` tidak mengecek batas waktu, tidak mengecek attempt sudah selesai
- `resources/views/livewire/classroom/quiz-player.blade.php:171-188` → jawaban benar dirender bila `$showAnswers` true
- `quiz-player.blade.php:4` → `@entangle('quizStarted')`

**Risiko**
- `$wire.set('canRetry', true); $wire.retryQuiz()` → percobaan tanpa batas meski kebijakan "maksimal N kali".
- `$wire.set('showAnswers', true)` setelah gagal → kunci jawaban tampil, lalu retry dengan jawaban benar.
- `$wire.set('submitted', false)` → attempt yang sama di-submit ulang.
- Timer hanya di Alpine.js; menutup event `timeExpired` = waktu tak terbatas.

**Perbaikan** — `app/Livewire/Classroom/QuizPlayer.php`
```php
use Livewire\Attributes\Locked;

#[Locked] public $questions = [];
#[Locked] public $submitted = false;
#[Locked] public $score = 0;
#[Locked] public $passed = false;
#[Locked] public $lastAttempt = null;
#[Locked] public $currentAttempt = null;
#[Locked] public $canRetry = true;
#[Locked] public $remainingAttempts = null;
#[Locked] public $noMoreAttempts = false;
#[Locked] public $timeLimit = null;
#[Locked] public $remainingTime = null;
#[Locked] public $quizStarted = false;
#[Locked] public $showAnswers = true;
public $answers = [];

protected const GRACE_SECONDS = 15; // toleransi latensi jaringan

protected function openAttempt(): ?QuizAttempt
{
    return $this->currentAttempt
        ? QuizAttempt::whereKey($this->currentAttempt->id)
            ->where('user_id', Auth::id())
            ->whereNull('completed_at')
            ->first()
        : null;
}

protected function isTimeUp(QuizAttempt $attempt): bool
{
    return $this->lesson->quiz_time_limit
        && now()->greaterThan(
            $attempt->started_at->copy()->addMinutes($this->lesson->quiz_time_limit)->addSeconds(self::GRACE_SECONDS)
        );
}

public function startQuiz()
{
    // Selalu hitung ulang dari DB, jangan pakai $this->canRetry
    if (!$this->lesson->userCanRetry(Auth::id())) {
        session()->flash('error', 'Anda telah mencapai batas maksimal percobaan.');
        return;
    }
    if ($this->openAttempt()) {
        return; // masih ada attempt berjalan
    }
    // ... sisa kode startQuiz yang sudah ada
}

public function retryQuiz()
{
    if (!$this->lesson->userCanRetry(Auth::id())) {
        session()->flash('error', 'Anda telah mencapai batas maksimal percobaan.');
        return;
    }
    // ... sisa kode retryQuiz yang sudah ada
}

public function selectOption($questionId, $optionId)
{
    $attempt = $this->openAttempt();
    if (!$attempt || $this->isTimeUp($attempt)) {
        return;
    }
    $question = collect($this->questions)->firstWhere('id', (int) $questionId);
    if (!$question || !$question->options->contains('id', (int) $optionId)) {
        return; // soal/opsi bukan milik kuis ini
    }
    $this->answers[$question->id] = (int) $optionId;
    QuizAnswer::updateOrCreate(
        ['attempt_id' => $attempt->id, 'question_id' => $question->id],
        ['selected_option_id' => (int) $optionId, 'is_correct' => false]
    );
}

public function submitQuiz($forceSubmit = false)
{
    $attempt = $this->openAttempt();
    if (!$attempt) {
        return; // tidak ada attempt terbuka → tolak submit ulang
    }
    $this->currentAttempt = $attempt;

    // Sumber kebenaran = jawaban yang tersimpan di DB lewat selectOption()
    $this->answers = QuizAnswer::where('attempt_id', $attempt->id)
        ->pluck('selected_option_id', 'question_id')->toArray();

    $timeUp = $this->isTimeUp($attempt);
    if (!$forceSubmit && !$timeUp) {
        foreach ($this->questions as $question) {
            if (empty($this->answers[$question->id])) {
                session()->flash('error', 'Mohon jawab semua pertanyaan sebelum submit.');
                return;
            }
        }
    }

    // ... lanjutkan perhitungan skor yang sudah ada (baris 229-307)
}
```
Di `quiz-player.blade.php:4` ganti `quizStarted: @entangle('quizStarted'),` menjadi `quizStarted: @js($quizStarted),` (properti yang dikunci tidak boleh ditulis dari client).

---

## C4 — `.htaccess` Root Rusak & File Sensitif Berpotensi Terekspos

**Lokasi**
- `.htaccess:1-4` (dan duplikat `htaccess` tanpa titik):
  ```apache
  <IfModule mod_rewrite,c>      ← seharusnya mod_rewrite.c (titik, bukan koma)
  ...
  </IdModule>                   ← seharusnya </IfModule>
  ```
- Dari `public/error_log`, aplikasi berada di `/home/trij1168/public_html/lms.trilogikaedutama.id/`.

**Risiko**
- Jika document root subdomain = folder proyek, file ini menyebabkan **error 500** (tag penutup salah) atau, di server yang lebih toleran, rewrite tidak pernah aktif sehingga `https://lms.trilogikaedutama.id/.env`, `/.git/config`, `/storage/logs/laravel.log`, `/composer.lock` **bisa diunduh siapa pun**. `.env` berisi Server Key Midtrans, password DB, dan `APP_KEY` (dengan `APP_KEY` penyerang bisa memalsukan cookie/session).
- Cara cek 30 detik: buka `https://lms.trilogikaedutama.id/.env` dan `https://lms.trilogikaedutama.id/.git/config` di browser. Harus 403/404.

**Perbaikan (pilih A, B sebagai cadangan)**

**A. (Direkomendasikan) Arahkan document root ke `public/`.** cPanel » *Domains* » `lms.trilogikaedutama.id` » *Manage* » ubah Document Root menjadi `public_html/lms.trilogikaedutama.id/public`. Lebih aman lagi: pindahkan proyek ke luar `public_html` (mis. `/home/trij1168/lms-app`) dan set docroot ke `/home/trij1168/lms-app/public`.

Jika folder `public` harus dipindah ke `public_html` (aplikasi di luar `public_html`), ubah `public_html/index.php` (bukan `AppServiceProvider`):
```php
<?php

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$base = '/home/trij1168/lms-app'; // folder proyek di LUAR public_html

if (file_exists($maintenance = $base . '/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $base . '/vendor/autoload.php';

/** @var \Illuminate\Foundation\Application $app */
$app = require_once $base . '/bootstrap/app.php';
$app->usePublicPath(__DIR__);   // public_path() → public_html (penting untuk Vite manifest, sertifikat, upload)
$app->handleRequest(Request::capture());
```

**B. Jika docroot tetap folder proyek**, ganti seluruh isi `.htaccess` root (hapus file `htaccess` tanpa titik):
```apache
# Fail-closed: kalau mod_rewrite tidak ada, tolak semua (jangan sampai .env terbaca)
<IfModule !mod_rewrite.c>
    Require all denied
</IfModule>

<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteRule ^(.*)$ public/$1 [L]
</IfModule>

<FilesMatch "^\.">
    Require all denied
</FilesMatch>
```

Tambahkan juga di `public/.htaccess` (di luar blok `IfModule`):
```apache
<FilesMatch "^(error_log|\.user\.ini|php\.ini|\.env.*)$">
    Require all denied
</FilesMatch>
```

---

# HIGH

## H1 — Role Instruktur Terlalu Kuat & IDOR Antar Kursus

**Lokasi**
- `routes/web.php:51-112` → `transactions`, `promo-codes`, `categories`, `help-center` berada di grup `role:admin|instructor`
- `app/Livewire/Admin/TransactionManager.php:75-103` → `updateStatus()` bisa set `paid` → auto-enroll; `:208-220` `deleteTransaction()` hanya memblokir status `success`, transaksi `paid` bisa dihapus
- `mount(Course $course)` tanpa cek kepemilikan: `PostTestManager.php:45`, `PreTestManager.php:38`, `CourseGradeViewer.php:28`, `SubmissionManager.php:26`, `LessonSubmissionManager.php:35`, `CourseEdit.php:55`, `QuestionManager.php:40`
- `SubmissionManager.php:43,70,97` dan `LessonSubmissionManager.php:68,97,117` → `::find($id)` tanpa filter `course_id`
- Middleware `role:` Spatie **tidak** termasuk *persistent middleware* Livewire, jadi hanya dicek saat page load pertama, tidak pada setiap aksi Livewire.

**Risiko**
Instruktur mana pun (termasuk mitra/freelancer) bisa: menandai transaksi siapa pun sebagai lunas (akses kursus gratis), membuat kode promo 100%, menghapus catatan transaksi lunas, serta mengubah soal post-test, nilai, dan tugas di kursus instruktur lain. Ini risiko pendapatan dan integritas penilaian sekaligus.

**Perbaikan**

1) `routes/web.php` — pindahkan rute finansial ke grup admin:
```php
Route::prefix('admin')->name('admin.')->middleware(['role:admin'])->group(function () {
    Route::get('users', \App\Livewire\Admin\UserManager::class)->name('users.index');
    Route::get('enrollments', \App\Livewire\Admin\ManualEnrollment::class)->name('enrollments.index');
    Route::get('promo-codes', \App\Livewire\Admin\PromoCodeManager::class)->name('promo-codes.index');
    Route::get('transactions', \App\Livewire\Admin\TransactionManager::class)->name('transactions.index');
    Route::get('categories', \App\Livewire\Admin\CategoryManager::class)->name('categories.index');
    // ...
});
```

2) `app/Providers/AppServiceProvider.php` — terapkan ulang middleware role pada setiap request Livewire:
```php
use Livewire\Livewire;

public function boot(): void
{
    Livewire::addPersistentMiddleware([
        \Spatie\Permission\Middleware\RoleMiddleware::class,
        \Spatie\Permission\Middleware\PermissionMiddleware::class,
        \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
    ]);
}
```

3) Trait otorisasi kursus — `app/Livewire/Concerns/AuthorizesCourse.php`
```php
<?php

namespace App\Livewire\Concerns;

use App\Models\Course;

trait AuthorizesCourse
{
    protected function authorizeCourse(Course $course): void
    {
        $user = auth()->user();
        abort_unless($user && ($user->hasRole('admin') || $course->instructor_id === $user->id), 403);
    }

    // Dipanggil Livewire di SETIAP request lanjutan (setelah properti di-hydrate)
    public function hydrateAuthorizesCourse(): void
    {
        if (isset($this->course) && $this->course instanceof Course) {
            $this->authorizeCourse($this->course);
        }
    }
}
```
Pakai di setiap komponen admin berbasis kursus:
```php
use App\Livewire\Concerns\AuthorizesCourse;

class SubmissionManager extends Component
{
    use AuthorizesCourse;

    public function mount(Course $course)
    {
        $this->authorizeCourse($course);
        $this->course = $course;
    }

    public function openGradingModal($submissionId)
    {
        // Selalu scope ke kursus yang sedang dikelola
        $submission = Submission::where('course_id', $this->course->id)->findOrFail($submissionId);
        // ...
    }
}
```
Untuk `QuestionManager` (berbasis lesson): `$this->authorizeCourse($lesson->module->course);` di `mount()`.

4) `TransactionManager.php` — guard per aksi & larang hapus transaksi lunas:
```php
protected function ensureAdmin(): void
{
    abort_unless(auth()->user()?->hasRole('admin'), 403);
}

public function updateStatus()  { $this->ensureAdmin(); /* ...kode lama... */ }
public function syncMidtrans($id) { $this->ensureAdmin(); /* ...kode lama... */ }

public function deleteTransaction($id)
{
    $this->ensureAdmin();
    $transaction = Transaction::find($id);
    if (!$transaction) return;

    if (in_array($transaction->status, ['paid', 'success'], true)) {
        session()->flash('error', 'Transaksi yang sudah lunas tidak dapat dihapus.');
        return;
    }
    // ...
}
```
Catatan: aplikasi memakai dua istilah lunas (`paid` di checkout/webhook, `success` di admin). Standarkan ke satu nilai (`paid`) agar laporan pendapatan konsisten.

---

## H2 — Stored XSS pada Konten Lesson, Artikel Help Center, dan iframe Video

**Lokasi**
- `resources/views/livewire/classroom/show.blade.php:855` → `{!! $activeLesson->content !!}` (konten HTML dari editor Trix instruktur, disimpan apa adanya di `CourseCurriculum.php:391`)
- `resources/views/livewire/help-center/index.blade.php:77` → `{!! $article->content !!}` (halaman publik)
- `resources/views/livewire/classroom/show.blade.php:565` → jika URL bukan YouTube, `$embedUrl = $activeLesson->content` → URL apa pun masuk ke `<iframe src>`
- `CourseCurriculum.php:365` → validasi video hanya `required|url`

**Risiko**
Instruktur (atau akun instruktur yang diretas) menyisipkan `<img src=x onerror=...>` → script berjalan di browser siswa dan admin yang membuka lesson → pencurian sesi admin = eskalasi dari instruktur ke admin penuh. iframe ke domain bebas bisa dipakai untuk halaman phishing "bayar ulang".

**Perbaikan**

1) Pasang HTML sanitizer (di laptop, lalu upload `vendor/` + `composer.lock`):
```bash
composer require mews/purifier
```
2) Sanitasi saat render (aman untuk data lama yang sudah tersimpan):
```blade
{{-- classroom/show.blade.php:855 --}}
{!! clean($activeLesson->content) !!}

{{-- help-center/index.blade.php:77 --}}
{!! clean($article->content) !!}
```
dan saat simpan di `CourseCurriculum::saveLesson()` (tipe `text`) serta `HelpCenter/ArticleManager`:
```php
$content = $this->lessonType === 'text' ? clean($this->lessonContent) : $content;
```
3) Validasi URL video hanya YouTube — `CourseCurriculum.php:365`:
```php
$rules['lessonContent'] = [
    'required', 'url',
    'regex:/^https:\/\/(www\.|m\.)?(youtube\.com|youtube-nocookie\.com|youtu\.be)\//i',
];
```
4) Embed yang di-hardening — ganti blok `classroom/show.blade.php:560-569`:
```blade
@php
    preg_match(
        '/(?:youtube(?:-nocookie)?\.com\/(?:watch\?(?:.*&)?v=|embed\/|shorts\/|live\/|v\/)|youtu\.be\/)([A-Za-z0-9_-]{11})/i',
        (string) $activeLesson->content,
        $m
    );
    $videoId = $m[1] ?? null;
@endphp

@if($videoId)
    <iframe id="youtube-player"
        src="https://www.youtube-nocookie.com/embed/{{ $videoId }}?enablejsapi=1&rel=0&modestbranding=1&origin={{ urlencode(config('app.url')) }}"
        class="w-full h-full" frameborder="0"
        allow="autoplay; encrypted-media; picture-in-picture; fullscreen"
        referrerpolicy="strict-origin-when-cross-origin"
        sandbox="allow-scripts allow-same-origin allow-presentation"
        allowfullscreen></iframe>
@else
    <div class="flex items-center justify-center h-full text-white text-sm">
        Video tidak dapat dimuat. Silakan hubungi instruktur.
    </div>
@endif
```
`sandbox` tanpa `allow-popups` mencegah player membuka tab YouTube (mengurangi penyebaran link), tapi tetap kompatibel dengan YouTube IFrame API untuk deteksi "video selesai".

> **Batasan yang perlu diketahui manajemen:** ID video YouTube Unlisted **pasti** terlihat oleh siswa yang sudah enroll (browser harus memuatnya). Kode di atas memastikan ID hanya dirender untuk siswa yang berhak, tapi siswa tersebut tetap bisa membagikannya. Untuk konten premium bernilai tinggi, pertimbangkan Vimeo (domain-level privacy) atau Bunny Stream (signed URL berbatas waktu).

---

## H3 — IDOR Halaman Pembayaran & Kode Transaksi Mudah Ditebak

**Lokasi**
- `app/Livewire/Payment/Show.php:184-189` → `mount()` tidak memeriksa `user_id`
- `app/Livewire/Payment/Show.php:197-227` → `regenerateToken()` tanpa cek pemilik & status
- `app/Http/Controllers/CheckoutController.php:154-168` → `success()` tanpa cek pemilik
- `app/Services/CheckoutService.php:87,136,306` → kode `TRX-{unix_time}-{rand(100,999)}`

**Risiko**
User login mana pun bisa membuka `/payment/TRX-...` milik orang lain: melihat kursus yang dibeli, nominal, kode promo, dan Snap token (halaman bayar orang lain). Dengan format `waktu + 3 digit`, hanya ada 900 kemungkinan per detik → mudah dienumerasi.

**Perbaikan**
```php
// app/Livewire/Payment/Show.php
use Livewire\Attributes\Locked;

#[Locked] public Transaction $transaction;
#[Locked] public $expiryTime;

public function mount(Transaction $transaction)
{
    abort_unless($transaction->user_id === auth()->id(), 404);
    $this->transaction = $transaction;
    $this->expiryTime = $transaction->created_at->addHours(24);
}

public function regenerateToken()
{
    abort_unless($this->transaction->user_id === auth()->id(), 404);
    if ($this->transaction->fresh()->status !== 'pending') {
        return;
    }
    // ... kode lama
}
```
```php
// app/Http/Controllers/CheckoutController.php
public function success(Request $request, Transaction $transaction)
{
    abort_unless($transaction->user_id === auth()->id(), 404);
    // ... kode lama
}
```
```php
// app/Services/CheckoutService.php — ganti semua pembuatan kode
use Illuminate\Support\Str;

private function newOrderCode(string $prefix = 'TRX'): string
{
    return $prefix . '-' . now()->format('ymd') . '-' . Str::upper(Str::random(10));
}
// pemakaian: 'code' => $this->newOrderCode('TRX'), atau $this->newOrderCode('BDL')
```

---

## H4 — Webhook Midtrans Tidak Idempoten, Nominal Tidak Dicocokkan, Kuota Promo Jebol

**Lokasi**
- `app/Http/Controllers/Api/MidtransWebhookController.php:52-75` → status ditimpa apa pun nilai sebelumnya
- `MidtransWebhookController.php:85-99` → `markAsPaid()` hanya membuat enrollment `course_id`, tidak mencatat promo, tidak kirim invoice
- `app/Services/CheckoutService.php:347-438` → `handlePaymentSuccess()` berjalan paralel tanpa lock
- `app/Models/PromoCode.php:97-111` → kuota = `used_count + transaksi pending`

**Risiko (skenario nyata)**
1. **Status mundur:** notifikasi `expire`/`pending` yang datang terlambat setelah `settlement` mengubah transaksi lunas menjadi `failed`/`pending` → laporan pendapatan salah, siswa terlihat belum bayar.
2. **Kuota promo jebol:** pada alur normal, webhook datang lebih dulu → status `paid` → `success()` langsung return tanpa mencatat `PromoCodeUsage`/`incrementUsage()`. Transaksi juga keluar dari hitungan "pending" → **kuota promo terbuka lagi tanpa batas**.
3. **Invoice tidak terkirim** jika webhook yang memproses lebih dulu.
4. **Bundle:** webhook memanggil `firstOrCreate` dengan `course_id = null` → pembeli bundle tidak mendapat kursus.
5. **Refund/chargeback** tidak mencabut akses.
6. **Nominal** `gross_amount` notifikasi tidak dicocokkan dengan `amount` di DB.
7. Callback client + webhook bersamaan → promo tercatat dua kali, email dobel.

**Perbaikan**

1) Satu pintu pelunasan yang idempoten — `app/Services/CheckoutService.php`:
```php
/**
 * Satu-satunya tempat transaksi dinyatakan lunas.
 * Aman dipanggil berkali-kali (webhook, halaman success, sinkron admin).
 */
public function markAsPaid(int $transactionId, array $gatewayData = []): bool
{
    $paidNow = DB::transaction(function () use ($transactionId, $gatewayData) {
        $trx = Transaction::lockForUpdate()->find($transactionId);

        if (!$trx || in_array($trx->status, ['paid', 'success'], true)) {
            return null; // sudah diproses sebelumnya → idempoten
        }

        $trx->update([
            'status'       => 'paid',
            'payment_type' => $gatewayData['payment_type'] ?? $trx->payment_type,
            'raw_response' => $gatewayData ?: $trx->raw_response,
        ]);

        if ($trx->promo_code_id && ($promo = PromoCode::lockForUpdate()->find($trx->promo_code_id))) {
            $usage = PromoCodeUsage::firstOrCreate(
                ['transaction_id' => $trx->id],
                [
                    'user_id'         => $trx->user_id,
                    'promo_code_id'   => $promo->id,
                    'discount_amount' => $trx->discount_amount,
                    'used_at'         => now(),
                ]
            );
            if ($usage->wasRecentlyCreated) {
                $promo->incrementUsage();
            }
        }

        $this->enrollFromTransaction($trx); // sudah menangani bundle & kursus tunggal
        return $trx;
    });

    if ($paidNow) {
        $this->sendPaymentNotifications($paidNow); // di luar transaksi DB
    }

    return true;
}
```
Di `enrollFromTransaction()` ganti `firstOrCreate` menjadi `updateOrCreate([...], ['status' => 'active'])` agar enrollment yang pernah `cancelled` aktif kembali saat membayar ulang.

Di `handlePaymentSuccess()` ganti blok `DB::transaction(...)` (baris 407-433) menjadi:
```php
if ((int) round((float) ($data['gross_amount'] ?? 0)) !== (int) $transaction->amount) {
    Log::critical('Midtrans amount mismatch (status API)', ['code' => $transaction->code, 'data' => $data]);
    return false;
}
return $this->markAsPaid($transaction->id, $data);
```
Gunakan `markAsPaid()` juga di jalur transaksi gratis (`amount <= 0`) dan di `TransactionManager::syncMidtrans()`.

2) Webhook — ganti isi `MidtransWebhookController::handle()`:
```php
use App\Services\CheckoutService;
use Illuminate\Support\Facades\DB;

public function handle(Request $request, CheckoutService $checkout)
{
    try {
        $notification = new Notification(); // SDK me-refetch status ke API Midtrans
    } catch (\Throwable $e) {
        Log::warning('Midtrans notification invalid', ['ip' => $request->ip(), 'error' => $e->getMessage()]);
        return response()->json(['message' => 'Invalid notification'], 400);
    }

    $expected = hash('sha512',
        $notification->order_id . $notification->status_code . $notification->gross_amount
        . config('services.midtrans.server_key')
    );
    if (!hash_equals($expected, (string) ($notification->signature_key ?? ''))) {
        Log::warning('Midtrans signature mismatch', ['order_id' => $notification->order_id, 'ip' => $request->ip()]);
        return response()->json(['message' => 'Invalid signature'], 403);
    }

    $transaction = Transaction::where('code', $notification->order_id)->first();
    if (!$transaction) {
        return response()->json(['message' => 'Transaction not found'], 404);
    }

    if ((int) round((float) $notification->gross_amount) !== (int) $transaction->amount) {
        Log::critical('Midtrans amount mismatch', [
            'order_id' => $notification->order_id,
            'paid'     => $notification->gross_amount,
            'expected' => $transaction->amount,
        ]);
        return response()->json(['message' => 'Amount mismatch'], 422);
    }

    $status  = $notification->transaction_status;
    $fraud   = $notification->fraud_status ?? 'accept';
    $payload = json_decode(json_encode($notification->getResponse()), true) ?? [];

    if (($status === 'capture' && $fraud === 'accept') || $status === 'settlement') {
        $checkout->markAsPaid($transaction->id, $payload);
        return response()->json(['message' => 'OK']);
    }

    DB::transaction(function () use ($transaction, $status) {
        $trx = Transaction::lockForUpdate()->find($transaction->id);
        $isPaid = in_array($trx->status, ['paid', 'success'], true);

        if ($isPaid && in_array($status, ['refund', 'partial_refund', 'chargeback', 'partial_chargeback'], true)) {
            $trx->update(['status' => 'refunded']);
            $courseIds = $trx->bundle_id
                ? $trx->bundle?->courses()->pluck('courses.id')->all() ?? []
                : [$trx->course_id];
            \App\Models\Enrollment::where('user_id', $trx->user_id)
                ->whereIn('course_id', $courseIds)
                ->update(['status' => 'cancelled']);
            return;
        }

        // Status final (lunas) TIDAK boleh mundur ke pending/failed
        if (!$isPaid && in_array($status, ['cancel', 'deny', 'expire', 'failure'], true)) {
            $trx->update(['status' => 'failed']);
        }
    });

    return response()->json(['message' => 'OK']);
}
```
Jika kolom `status` bertipe ENUM, tambahkan nilai `refunded` via phpMyAdmin (sesuaikan daftar dengan skema yang ada):
```sql
ALTER TABLE transactions MODIFY status ENUM('pending','paid','success','failed','expired','cancelled','refunded') NOT NULL DEFAULT 'pending';
```

3) Throttle route webhook — `routes/web.php:156`:
```php
Route::post('/api/midtrans/callback', [App\Http\Controllers\Api\MidtransWebhookController::class, 'handle'])
    ->middleware('throttle:120,1')
    ->name('midtrans.callback');
```

---

## H5 — Enrollment `cancelled` Tetap Bisa Mengakses Materi

**Lokasi**
- Migrasi enrollments: `status ENUM('active','completed','cancelled')`
- Cek akses hanya `->exists()` tanpa status: `app/Livewire/Classroom/Show.php:53,428`, `app/Http/Controllers/LessonDocumentController.php:21-23`, `app/Http/Controllers/LessonTaskDownloadController.php:74-76`, `CheckoutController.php:25-27`

**Risiko** Siswa yang dibatalkan admin (refund, pelanggaran, salah enroll) tetap bisa belajar, mengunduh modul PDF, dan menyelesaikan kursus hingga mendapat sertifikat.

**Perbaikan**
```php
// app/Models/Enrollment.php
public function scopeWithAccess($query)
{
    return $query->whereIn('status', ['active', 'completed']);
}
```
```php
// app/Models/User.php
public function hasCourseAccess(int $courseId): bool
{
    return \App\Models\Enrollment::where('user_id', $this->id)
        ->where('course_id', $courseId)
        ->withAccess()
        ->exists();
}
```
Ganti di keempat lokasi, contoh `LessonDocumentController`:
```php
if (!$user->hasRole(['admin', 'instructor']) && !$lesson->is_preview) {
    abort_unless($user->hasCourseAccess($lesson->module->course_id), 403, 'Anda tidak memiliki akses ke dokumen ini.');
}
```
Di `Classroom/Show.php:53` dan `:428`:
```php
$this->isEnrolled = auth()->user()->hasCourseAccess($this->course->id);
```

---

## H6 — Enumerasi Sertifikat, PDF Dibuat Ulang Tiap Request, QR PNG Butuh `imagick`

**Lokasi**
- `app/Livewire/Certificate/Validate.php:47-50` → pencarian publik `orWhere('certificate_code', $query)`
- `app/Services/CertificateService.php:271-291` → kode berurutan `LMS-2026-00001, 00002, ...`
- `resources/views/livewire/certificate/validate.blade.php:71` → hasil pencarian menampilkan link PDF ber-UUID
- `app/Http/Controllers/CertificatePdfController.php:19-33` → render html2pdf **setiap request**, `memory_limit 256M`, `max_execution_time 300`, rute publik tanpa throttle
- `resources/views/livewire/certificate/show.blade.php:169` → `QrCode::format('png')` (simple-qrcode 4.x butuh ekstensi **imagick** untuk PNG)

**Risiko**
- Bot cukup mencoba `LMS-2026-00001` s.d. `LMS-2026-99999` di halaman validasi → mendapat nama, kursus, nilai, **dan UUID** semua alumni → semua PDF sertifikat bisa diunduh (kebocoran data pribadi).
- Setiap unduhan menjalankan TCPDF hingga 300 detik dan 256MB. Beberapa request paralel cukup untuk menghabiskan kuota proses/memori akun shared hosting (resource limit CloudLinux/LVE) → situs down.
- Di hosting tanpa `imagick` (umum di shared hosting), pembuatan PDF langsung error 500.

**Perbaikan**

1) Kode sertifikat tidak berurutan — `CertificateService::generateCertificateCode()`:
```php
protected function generateCertificateCode(): string
{
    do {
        // Contoh: LMS-2026-7KQ2-M9XD (ambigu O/0/I/1 dibuang)
        $rand = substr(str_shuffle(str_repeat('ABCDEFGHJKLMNPQRSTUVWXYZ23456789', 8)), 0, 8);
        $code = 'LMS-' . date('Y') . '-' . substr($rand, 0, 4) . '-' . substr($rand, 4, 4);
    } while (Certificate::where('certificate_code', $code)->exists());

    return $code;
}
```
(Jika nomor urut dibutuhkan untuk register BNSP, simpan di kolom terpisah dan jangan dijadikan kunci pencarian publik.)

2) Rate limit pencarian — `Certificate/Validate.php`:
```php
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;

#[Locked] public ?Certificate $certificate = null;
#[Locked] public bool $isValid = false;

public function search()
{
    $key = 'cert-search:' . request()->ip();
    if (RateLimiter::tooManyAttempts($key, 10)) {
        $this->searchError = 'Terlalu banyak percobaan. Coba lagi dalam 1 menit.';
        return;
    }
    RateLimiter::hit($key, 60);
    // ... kode lama
}
```

3) PDF dibuat sekali lalu di-cache di disk privat — `CertificatePdfController.php`:
```php
<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Spipu\Html2Pdf\Html2Pdf;

class CertificatePdfController extends Controller
{
    public function download(Certificate $certificate)
    {
        abort_if($certificate->status !== 'published', 404);

        $disk = Storage::disk('local');
        $path = "certificates/{$certificate->uuid}.pdf";

        if (!$disk->exists($path)) {
            // Lock: 10 request bersamaan tetap hanya 1 proses render
            Cache::lock("cert-pdf:{$certificate->id}", 120)->block(60, function () use ($certificate, $disk, $path) {
                if ($disk->exists($path)) {
                    return;
                }
                @set_time_limit(120);
                $html = view('livewire.certificate.show', [
                    'certificate' => $certificate,
                    'isValid' => true,
                    'isPdf' => true,
                ])->render();

                $pdf = new Html2Pdf('L', 'A4', 'en');
                $pdf->pdf->SetDisplayMode('fullpage');
                $pdf->writeHTML($html);
                $disk->put($path, $pdf->output('', 'S'));
            });
        }

        return response()->file($disk->path($path), [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="certificate-' . $certificate->certificate_code . '.pdf"',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
```
Satu file per sertifikat (±100–300 KB), tidak ada file temporer yang menumpuk. Jika nama siswa/sertifikat diedit, hapus cache-nya:
```php
// app/Models/Certificate.php
protected static function booted(): void
{
    static::updated(fn ($c) => \Illuminate\Support\Facades\Storage::disk('local')->delete("certificates/{$c->uuid}.pdf"));
}
```

4) QR tanpa imagick — `certificate/show.blade.php:168-170`, pakai tag QR bawaan html2pdf:
```blade
@if(isset($isPdf) && $isPdf)
    <qrcode value="{{ route('certificate.validate', $certificate->uuid) }}" ec="M"
            style="width: 25mm; background-color: #ffffff; color: #1e293b; border: none;"></qrcode>
@else
    {!! QrCode::size(80)->color(30, 41, 59)->generate(route('certificate.validate', $certificate->uuid)) !!}
@endif
```

5) Throttle rute — `routes/web.php:160-161`:
```php
Route::get('/certificate/{certificate:uuid}/pdf', [CertificatePdfController::class, 'download'])
    ->middleware('throttle:20,1')->name('certificate.pdf');
Route::get('/certificate/{certificate:uuid}', [CertificatePdfController::class, 'download'])
    ->middleware('throttle:20,1')->name('certificate.show');
```

---

## H7 — API Login Admin via GET, Enumerasi Email Admin, Tanpa Rate Limit

**Lokasi**
- `routes/api.php:18` → `Route::get('/auth', ...)`
- `app/Http/Controllers/Api/AuthController.php:21` → `$user->hasRole()` dipanggil **sebelum** cek `$user` null
- Tidak ada satu pun rute aktif yang memakai `auth:sanctum` (semuanya dikomentari di `routes/api.php:42-63`)

**Risiko**
- Password admin dikirim di query string → tercatat di *Raw Access Logs* cPanel, log proxy, dan riwayat browser.
- Respons berbeda: email tak terdaftar → 500, bukan admin → "Invalid credentials admin", admin + password salah → "Invalid credentials" → penyerang tahu email mana yang admin, lalu brute-force tanpa batas.
- Token Sanctum yang terbit tidak pernah kedaluwarsa.

**Perbaikan** — karena endpoint ini tidak dipakai rute apa pun, **paling aman nonaktifkan**:
```php
// routes/api.php
// Route::get('/auth', [AuthController::class, 'login']); // dinonaktifkan: tidak ada rute sanctum aktif
```
Jika memang dibutuhkan integrasi:
```php
// routes/api.php
Route::post('/auth', [AuthController::class, 'login'])->middleware('throttle:5,1');
```
```php
// app/Http/Controllers/Api/AuthController.php
public function login(Request $request)
{
    $request->validate(['email' => 'required|email', 'password' => 'required|string']);

    $user = User::where('email', $request->email)->first();

    if (!$user || !Hash::check($request->password, $user->password) || !$user->hasRole('admin')) {
        return response()->json(['status' => 'error', 'message' => 'Invalid credentials'], 401);
    }

    $user->tokens()->where('name', 'api_token')->delete();
    $token = $user->createToken('api_token', ['*'], now()->addHours(12))->plainTextToken;

    return response()->json(['status' => 'success', 'token' => $token]);
}
```

---

## H8 — Email Invoice/Sertifikat Tidak Pernah Terkirim (Antrean Tanpa Worker)

**Lokasi**
- Semua class di `app/Notifications/*` `implements ShouldQueue`
- `.env.example:41` → `QUEUE_CONNECTION=database`
- `routes/console.php` → hanya menjadwalkan `notifications:send-reminders`, tidak ada `queue:work`
- `config/queue.php:43` → `'after_commit' => false`, sementara `CourseCompletedNotification` dikirim di dalam `DB::transaction` (`CertificateService.php:257`)

**Risiko** Tanpa daemon `queue:work` (tidak ada Supervisor di cPanel), job menumpuk di tabel `jobs` dan email invoice, enrollment, sertifikat, serta reminder **tidak pernah terkirim**. Ini merusak pengalaman pelanggan setelah membayar.

**Perbaikan**

1) `routes/console.php` — tambahkan:
```php
// Worker antrean kompatibel shared hosting: jalan maks ~50 detik tiap menit lalu berhenti
Schedule::command('queue:work database --stop-when-empty --tries=3 --backoff=30 --max-time=50')
    ->everyMinute()
    ->withoutOverlapping(5);

// Bersihkan data kedaluwarsa (hemat disk)
Schedule::command('queue:prune-failed --hours=168')->daily();
Schedule::command('model:prune')->daily(); // jika ada model Prunable
```

2) `config/queue.php:43` → job baru dikirim setelah transaksi DB commit:
```php
'after_commit' => true,
```

3) Cron cPanel (satu-satunya cron permanen yang diperlukan):
```bash
* * * * * cd /home/trij1168/public_html/lms.trilogikaedutama.id && /opt/alt/php82/usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

4) Pastikan tabel `jobs`, `failed_jobs`, `cache`, `cache_locks` sudah ada (migrasi default Laravel 11). Hindari `QUEUE_CONNECTION=sync`: pengiriman SMTP akan memperlambat request dan bisa membuat webhook Midtrans timeout.

---

# MEDIUM

## M1 — Penyelesaian Lesson Bisa Dibypass & Flag Akses Tidak Dikunci

**Lokasi**
- `app/Livewire/Classroom/Show.php:20-33` → `$isEnrolled`, `$isPreviewMode`, `$hasCompletedPreTest`, `$progress`, `$certificateData` publik tanpa `#[Locked]`
- `Show.php:413-470` → `toggleComplete()` tidak cek tipe `task`, tidak cek durasi tonton
- `classroom/show.blade.php:1118-1160` → syarat "tonton sampai habis" hanya di Alpine.js

**Risiko** `$wire.toggleComplete()` dari console menandai video selesai tanpa ditonton, dan lesson tugas selesai tanpa upload → progres 100% palsu → sertifikat (selama post-test lulus).

**Perbaikan** — `app/Livewire/Classroom/Show.php`
```php
use Livewire\Attributes\Locked;

#[Locked] public Course $course;
#[Locked] public ?Lesson $activeLesson = null;
#[Locked] public $progress = [];
#[Locked] public bool $isEnrolled = false;
#[Locked] public bool $isPreviewMode = false;
#[Locked] public bool $hasCompletedPreTest = false;
#[Locked] public ?array $certificateData = null;
#[Locked] public ?PostTest $postTest = null;
#[Locked] public ?PostTest $preTest = null;

// Di akhir mount(): catat kapan lesson pertama kali dibuka (server-side)
if ($this->activeLesson) {
    $key = "lesson_open.{$this->activeLesson->id}";
    if (!session()->has($key)) {
        session()->put($key, now()->timestamp);
    }
}

public function toggleComplete()
{
    // ... cek awal yang sudah ada (preview mode, enrollment, quiz) ...

    if ($this->activeLesson->type === 'task') {
        $hasSubmission = LessonTaskSubmission::where('user_id', $userId)
            ->where('lesson_id', $lessonId)->exists();
        if (!$hasSubmission) {
            session()->flash('error', 'Unggah tugas terlebih dahulu.');
            return;
        }
    }

    if ($this->activeLesson->type === 'video' && (int) $this->activeLesson->duration > 0
        && !isset($this->progress[$lessonId])) {
        $openedAt = (int) session("lesson_open.{$lessonId}", now()->timestamp);
        $minSeconds = (int) floor($this->activeLesson->duration * 0.8); // minimal 80% durasi
        if (now()->timestamp - $openedAt < $minSeconds) {
            session()->flash('error', 'Selesaikan menonton video terlebih dahulu.');
            return;
        }
    }

    // ... sisa kode lama
}
```
Catatan: pastikan kolom `duration` lesson video diisi instruktur (dalam detik) agar validasi berlaku.

---

## M2 — Route Debug `/test-notification` Masih Aktif

**Lokasi** `routes/web.php:163-222`

**Risiko** User login mana pun bisa memicu 3 email sekaligus per request (menghabiskan kuota SMTP / memicu blacklist domain email), dan `sleep(3)` dua kali menahan proses PHP 6 detik per request (beberapa request paralel = situs lambat/down di limit LVE).

**Perbaikan** Hapus seluruh blok baris 163–222. Untuk uji email gunakan command yang sudah ada (`app/Console/Commands/SendTestEmail.php`) via cron sekali jalan.

---

## M3 — `public/error_log` Ter-commit & Bisa Diunduh Publik

**Lokasi** `public/error_log` (249 baris, ikut di commit `f3d64d6` dan `5da6988`)

**Risiko** Membocorkan username cPanel (`trij1168`), struktur folder server, versi PHP, dan stack trace. PHP di cPanel menulis `error_log` di folder skrip, sehingga file ini juga akan muncul lagi di server dan bisa diakses di `https://lms.trilogikaedutama.id/error_log`.

**Perbaikan**
- Hapus dari repo dan cegah ter-commit lagi:
  ```bash
  git rm --cached public/error_log
  ```
  Tambahkan baris `error_log` ke `.gitignore`.
- Blokir akses via `public/.htaccess` (snippet `FilesMatch` di bagian C4).
- Hapus file `htaccess` (tanpa titik) yang duplikat di root.

---

## M4 — Apply/Remove Promo Mengganti `order_id` → Pembayaran Lama Tidak Dikenali

**Lokasi** `app/Services/CheckoutService.php:238-264` (`code . '-P' . time()`), `:306` (kode baru `TRX-...`)

**Risiko** Siswa yang sudah membuka Snap/VA dengan kode lama lalu menerapkan promo, kemudian membayar VA lama → webhook mencari `code` lama → 404 → **sudah bayar tapi tidak mendapat akses**. VA lama juga tetap bisa dibayar dengan harga lama.

**Perbaikan**
1) Tabel alias order (jalankan via phpMyAdmin):
```sql
CREATE TABLE transaction_orders (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    transaction_id BIGINT UNSIGNED NOT NULL,
    order_id VARCHAR(100) NOT NULL UNIQUE,
    amount DECIMAL(15,2) NOT NULL,
    created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
    INDEX (transaction_id)
);
```
2) Setiap kali Snap token dibuat (`generateSnapToken`, `applyPromoCode`, `removePromoCode`, `regenerateToken`), simpan aliasnya, lalu coba batalkan order lama:
```php
DB::table('transaction_orders')->insertOrIgnore([
    'transaction_id' => $transaction->id,
    'order_id' => $orderId,
    'amount' => $grossAmount,
    'created_at' => now(), 'updated_at' => now(),
]);

try {
    \Midtrans\Transaction::cancel($oldCode); // hanya berhasil jika order lama sudah tercipta di Midtrans
} catch (\Throwable $e) {
    // 404 = order lama belum pernah dibayar/dibuat → abaikan
}
```
3) Di webhook, cari transaksi lewat alias dan cocokkan nominal dengan nominal **order tersebut**:
```php
$order = DB::table('transaction_orders')->where('order_id', $notification->order_id)->first();
$transaction = $order
    ? Transaction::find($order->transaction_id)
    : Transaction::where('code', $notification->order_id)->first();
$expectedAmount = $order ? (int) $order->amount : (int) $transaction?->amount;
```

---

## M5 — Kebocoran URL Video & Video Upload Tanpa Proteksi

**Lokasi**
- `app/Http/Controllers/Api/CourseApiController.php:33-46` → `modules.lessons` dikirim lengkap termasuk kolom `content` (URL YouTube, HTML materi) ke website utama
- `app/Livewire/Admin/CourseCurriculum.php:400` → video upload disimpan di disk `public`
- `classroom/show.blade.php:572` → `<source src="{{ Storage::url(...) }}">`

**Risiko** Jika website utama menampilkan/meng-cache respons API ini (mis. untuk halaman silabus), seluruh URL video berbayar terekspos publik. Video MP4 upload bisa diunduh siapa pun yang mendapat URL-nya, tanpa login.

**Perbaikan**
```php
// app/Http/Controllers/Api/CourseApiController.php::show()
$course = Course::with([
    'category',
    'modules:id,course_id,title,order',
    'modules.lessons:id,module_id,title,slug,type,duration,is_preview,order', // tanpa 'content'
])->where('status', 'published')->find($id);
```
Untuk video upload, simpan di disk `local` dan stream lewat route yang mengecek akses (Range request didukung otomatis oleh `response()->file()`):
```php
// CourseCurriculum.php:400
$content = $this->lessonFile->store('lesson_videos', 'local');

// routes/web.php (grup auth)
Route::get('/lesson-video/{lesson}', function (\App\Models\Lesson $lesson) {
    $user = auth()->user();
    abort_unless(
        $user->hasRole(['admin', 'instructor']) || $lesson->is_preview
            || $user->hasCourseAccess($lesson->module->course_id),
        403
    );
    abort_unless(\Storage::disk('local')->exists($lesson->content), 404);
    return response()->file(\Storage::disk('local')->path($lesson->content), [
        'Content-Type' => 'video/mp4',
        'Content-Disposition' => 'inline',
    ]);
})->name('lesson.video');
```
```blade
<video controls controlsList="nodownload" class="w-full h-full object-contain">
    <source src="{{ route('lesson.video', $activeLesson) }}" type="video/mp4">
</video>
```
(Rekomendasi bisnis: video besar sebaiknya tetap di YouTube/Vimeo, bukan di disk shared hosting — kuota disk & bandwidth cPanel terbatas.)

---

## M6 — N+1 Query di Player Kelas

**Lokasi**
- `classroom/show.blade.php:111` → `$course->modules()->orderBy('order')->get()` di dalam Blade
- `classroom/show.blade.php:125` → `$module->lessons()->orderBy('order')->get()` **per modul**
- `classroom/show.blade.php:391,404,468` → query `Certificate`/`CourseGrade` langsung di view
- `Classroom/Show.php:174,583` (query semua lesson 2x), `:505,527` (`previousLesson`/`nextLesson` masing-masing query semua lesson lagi), `$this->course->lessons` (memuat kolom `content` penuh untuk semua lesson)

**Risiko** Setiap klik di player (mark complete, submit tugas, dll.) me-render ulang komponen → 6 + jumlah modul query, ditambah memuat seluruh HTML konten semua lesson. Kursus 15 modul ≈ 20+ query per klik. Di shared hosting dengan MySQL bersama, ini yang membuat player terasa lambat.

**Perbaikan** — `app/Livewire/Classroom/Show.php`
```php
use Livewire\Attributes\Computed;

#[Computed]
public function orderedLessons()
{
    // 1 query, tanpa kolom 'content' yang berat, urutan sudah benar
    return Lesson::query()
        ->select('lessons.id', 'lessons.module_id', 'lessons.title', 'lessons.slug',
                 'lessons.type', 'lessons.duration', 'lessons.is_preview', 'lessons.order')
        ->join('course_modules', 'course_modules.id', '=', 'lessons.module_id')
        ->where('course_modules.course_id', $this->course->id)
        ->orderBy('course_modules.order')
        ->orderBy('lessons.order')
        ->get();
}

#[Computed]
public function modulesWithLessons()
{
    $byModule = $this->orderedLessons->groupBy('module_id');

    return $this->course->modules()->orderBy('order')->get(['id', 'course_id', 'title', 'order'])
        ->each(fn ($module) => $module->setRelation('lessons', $byModule->get($module->id, collect())));
}

#[Computed]
public function userCertificate()
{
    return \App\Models\Certificate::where('user_id', auth()->id())
        ->where('course_id', $this->course->id)->first();
}

public function getPreviousLessonProperty()
{
    $all = $this->orderedLessons;
    $i = $all->search(fn ($l) => $l->id === $this->activeLesson?->id);
    return ($i === false || $i === 0) ? null : $all[$i - 1];
}

public function getNextLessonProperty()
{
    $all = $this->orderedLessons;
    $i = $all->search(fn ($l) => $l->id === $this->activeLesson?->id);
    return ($i === false || $i === $all->count() - 1) ? null : $all[$i + 1];
}

#[Layout('layouts.classroom')]
public function render()
{
    return view('livewire.classroom.show', [
        'previousLesson' => $this->previousLesson,
        'nextLesson'     => $this->nextLesson,
        'allLessons'     => $this->orderedLessons,
    ]);
}
```
Di `mount()` ganti semua `Lesson::whereHas('module'...)->get()->sortBy(...)` dengan `$this->orderedLessons`, dan semua `$this->course->lessons->pluck('id')` dengan `$this->orderedLessons->pluck('id')`.

Blade:
```blade
@foreach($this->modulesWithLessons as $module)
    ...
    @foreach($module->lessons as $lesson)
```
dan ganti query `Certificate::where(...)` di baris 391 & 468 dengan `$this->userCertificate`.

Estimasi: dari ±20 query per interaksi menjadi ±4.

---

## M7 — Dashboard Siswa Memuat Nilai Semua Siswa

**Lokasi** `app/Livewire/User/Dashboard.php:23,32` → `with(['course.category', 'course.lessons', 'course.postTest', 'course.grades'])`

**Risiko** `course.grades` memuat **seluruh** baris nilai semua siswa di setiap kursus yang diikuti, dan `course.lessons` memuat konten HTML semua lesson. Dengan ribuan alumni, satu kali buka dashboard bisa memakan puluhan MB memori → `Allowed memory size exhausted` di shared hosting.

**Perbaikan**
```php
$eager = [
    'course:id,title,slug,thumbnail,category_id,instructor_id',
    'course.category:id,name',
    'course.lessons' => fn ($q) => $q->select('lessons.id', 'lessons.duration'),
    'course.postTest:id,course_id,is_active',
    'course.grades' => fn ($q) => $q->where('user_id', $user->id),
];

$enrolledCourses = Enrollment::with($eager)
    ->where('user_id', $user->id)
    ->whereDoesntHave('course.certificates', fn ($q) => $q->where('user_id', $user->id))
    ->latest()->get();

$completedCourses = Enrollment::with($eager)
    ->where('user_id', $user->id)
    ->whereHas('course.certificates', fn ($q) => $q->where('user_id', $user->id))
    ->latest()->get();
```
(Sesuaikan daftar kolom `course:` dengan kolom yang dipakai di `user/dashboard.blade.php`.)

Halaman katalog (`CourseController::index`) dan homepage sudah aman: `with('category')` + paginate, homepage di-cache 30 menit.

---

## M8 — Penyajian File Publik Tanpa `storage:link`

**Lokasi** Thumbnail kursus, avatar, gambar artikel, gambar promo memakai `Storage::url()` (disk `public` → `storage/app/public`) di puluhan view.

**Risiko** Tanpa symlink `public/storage`, semua gambar 404. Menyalin manual ke `public_html` rawan lupa dan membuat file ganda.

**Perbaikan (pilih satu)**

**A. Simpan langsung di folder publik (paling sederhana, tanpa symlink)** — `config/filesystems.php`:
```php
'public' => [
    'driver' => 'local',
    'root' => public_path('storage'),      // file fisik langsung di public/storage
    'url' => env('APP_URL') . '/storage',
    'visibility' => 'public',
    'throw' => false,
],
```
Lalu via File Manager pindahkan isi `storage/app/public/*` ke `public/storage/`. Jika memakai skema `public_html` terpisah (C4-A), `public_path()` otomatis mengarah ke `public_html` berkat `$app->usePublicPath(__DIR__)`. Wajib pasang `.htaccess` anti-eksekusi skrip dari C1 di `public/storage/`. Disk ini **hanya** untuk gambar ter-validasi `image` (thumbnail, avatar); file siswa tetap di disk `local` (C1).

**B. Buat symlink lewat Cron (tanpa SSH)** — cron sekali jalan:
```bash
ln -sfn /home/trij1168/public_html/lms.trilogikaedutama.id/storage/app/public /home/trij1168/public_html/lms.trilogikaedutama.id/public/storage
```
Berfungsi bila hosting mengizinkan `SymLinksIfOwnerMatch` (umumnya diizinkan di cPanel). Cek dengan membuka URL thumbnail setelah cron berjalan.

---

## M9 — `ApiKeyMiddleware` Rapuh

**Lokasi** `app/Http/Middleware/ApiKeyMiddleware.php:19-21`

**Risiko** `config('app.api_key')` tidak pernah didefinisikan, jadi selalu jatuh ke `env('LMS_API_KEY')`. Saat config di-cache (`php artisan config:cache` atau `optimize`), `env()` mengembalikan `null` → integrasi dengan website utama mati total. Perbandingan `!==` juga tidak timing-safe.

**Perbaikan**
```php
// config/services.php
'lms' => [
    'api_key' => env('LMS_API_KEY'),
],
```
```php
// app/Http/Middleware/ApiKeyMiddleware.php
public function handle(Request $request, Closure $next): Response
{
    $apiKey = (string) $request->header('X-API-KEY', '');
    $validKey = (string) config('services.lms.api_key', '');

    if ($validKey === '' || $apiKey === '' || !hash_equals($validKey, $apiKey)) {
        return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
    }

    return $next($request);
}
```
Tambahkan juga `->middleware('throttle:60,1')` pada grup `api.key` di `routes/api.php`.

---

## M10 — API Reset Password & Pendaftaran Tidak Mengirim Kredensial

**Lokasi** `app/Http/Controllers/Api/EnrollmentApiController.php:42-48` (password user baru), `:130-135` (reset password)

**Risiko** Password acak dibuat dan di-hash, tapi tidak pernah dikirim ke siswa (respons mengklaim "dikirim via email"). Siswa yang mendaftar lewat website utama tidak bisa login, dan siswa yang di-reset **terkunci**. Ini memicu tiket CS dan menurunkan konversi pembeli menjadi siswa aktif.

**Perbaikan** Kirim tautan reset password bawaan Laravel (siswa membuat password sendiri):
```php
use Illuminate\Support\Facades\Password;

// resetPassword()
$status = Password::sendResetLink(['email' => $request->email]);

return response()->json([
    'success' => $status === Password::RESET_LINK_SENT,
    'message' => __($status),
]);
```
Untuk user baru di `store()`, setelah `DB::commit()`:
```php
if ($isNewUser) {
    Password::sendResetLink(['email' => $user->email]);
}
```

---

# LOW

## L1 — Upload Video 50MB Pasti Gagal
**Lokasi** `CourseCurriculum.php:368` (`max:51200`) vs. batas temporary upload Livewire default 12MB (tidak ada `config/livewire.php`).
**Perbaikan** Publish config Livewire (`php artisan livewire:publish --config` di laptop, upload `config/livewire.php`) lalu set:
```php
'temporary_file_upload' => [
    'rules' => ['required', 'file', 'max:51200'],
    'max_upload_time' => 10,
    // ...
],
```
dan di cPanel » *MultiPHP INI Editor*: `upload_max_filesize = 64M`, `post_max_size = 64M`, `max_execution_time = 120`. (Atau ikuti rekomendasi M5: video di YouTube/Vimeo.)

## L2 — CORS Terbuka pada PDF Materi Berbayar
**Lokasi** `LessonDocumentController.php:38-40, 48-50`
**Perbaikan** Hapus header `Access-Control-Allow-*` (pdf.js memuat dari origin yang sama), ganti dengan:
```php
'Content-Type' => 'application/pdf',
'Content-Disposition' => 'inline',
'X-Content-Type-Options' => 'nosniff',
'Cache-Control' => 'private, no-store',
```

## L3 — Webhook Membocorkan Pesan Exception
**Lokasi** `MidtransWebhookController.php:79-82`
**Perbaikan** Sudah tercakup di versi H4. Jangan kembalikan `$e->getMessage()` ke pemanggil; cukup log dan balas `{"message":"Error"}` status 500 (Midtrans akan retry otomatis).

## L4 — Log Tanpa Rotasi & Checklist `.env` Produksi
**Lokasi** `config/logging.php` (default `LOG_STACK=single`), `.env.example`
**Perbaikan** Set `.env` produksi:
```dotenv
APP_ENV=production
APP_DEBUG=false
LOG_STACK=daily
LOG_DAILY_DAYS=14
LOG_LEVEL=warning
SESSION_SECURE_COOKIE=true
MIDTRANS_IS_PRODUCTION=true
```
`laravel.log` single-file bisa tumbuh ratusan MB dan menghabiskan kuota disk cPanel. Hapus juga file `.env.backup` lama bila ada di server.

## L5 — Script CDN Tanpa SRI & Versi PHP
**Lokasi** `resources/views/layouts/admin.blade.php:15-19` (Trix dari unpkg, SortableJS dari jsDelivr).
**Perbaikan** Tambahkan atribut `integrity="sha384-..." crossorigin="anonymous"` atau bundel lewat Vite di laptop (`npm i trix sortablejs`, import di `resources/js/app.js`, `npm run build`, upload `public/build`).
Selain itu, `public/error_log` berisi `Parse error: syntax error, unexpected '->'` pada `index.php` — tanda subdomain pernah dijalankan PHP versi lama. Kunci versi di cPanel » *MultiPHP Manager* ke PHP 8.2/8.3 untuk subdomain ini.

---

## Urutan Eksekusi yang Disarankan

| Prioritas | Item | Estimasi | Catatan |
|---|---|---|---|
| Hari ini | Cek `/.env` & `/.git/config` (C4), cek file `.php/.html` di folder submissions (C1), hapus `/test-notification` (M2), hapus `public/error_log` (M3) | 1 jam | Tanpa deploy kode besar |
| Minggu 1 | C1, C2, C3, H1, H3, H4, H5 | 3–4 hari dev | Fokus integritas sertifikat & pendapatan |
| Minggu 2 | H2 (purifier), H6, H7, H8 + cron `schedule:run` | 2–3 hari dev | Butuh upload `vendor/` baru |
| Minggu 3 | M4–M10, L1–L5 | 2–3 hari dev | Performa & kerapian |

Setelah perbaikan C2/C3/H1, disarankan audit ulang data: cari attempt post-test dengan `updated_at` jauh setelah `completed_at`, transaksi `paid` tanpa `raw_response` Midtrans, dan `promo_codes.used_count` yang lebih kecil dari jumlah transaksi lunas yang memakainya.
