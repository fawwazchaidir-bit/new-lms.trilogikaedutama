<?php

namespace Tests\Feature\Notifications;

use App\Livewire\Admin\SubmissionManager;
use App\Livewire\Classroom\SubmissionForm;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Submission;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\AssignmentGradedNotification;
use App\Notifications\AssignmentReminderNotification;
use App\Notifications\CourseCompletedNotification;
use App\Notifications\InstructorNewSubmissionNotification;
use App\Notifications\LearningReminderNotification;
use App\Notifications\NewEnrollmentNotification;
use App\Notifications\PaymentInvoiceNotification;
use App\Notifications\QueuedResetPassword;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket D (D5): semua email yang dikirim ke peserta berbahasa Indonesia.
 *
 * Email reset password: SATU kelas (QueuedResetPassword) dipakai jalur web (lupa password) dan jalur API
 * server-to-server. Email lain (invoice, pendaftaran, sertifikat, pengingat, nilai tugas) tidak boleh memuat
 * frasa Inggris bawaan Laravel maupun sisa teks Inggris di view.
 */
class EmailBahasaIndonesiaTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const API_KEY = 'kunci-uji';

    /** Frasa Inggris bawaan Laravel (email markdown) yang tidak boleh muncul di email mana pun. */
    private const FRASA_BAWAAN_LARAVEL = [
        'You are receiving',
        'Reset Password Notification',
        'This password reset link will expire',
        "If you're having trouble",
        'If you did not request',
        'Regards',
        'Hello!',
        'Whoops',
        'All rights reserved',
    ];

    /** Sisa teks Inggris yang dulu ada di view email buatan sendiri. */
    private const SISA_TEKS_INGGRIS = [
        'Learning Management System',
        'N/A',
        'Lessons',
        'Completed',
        'Excellent',
        'Good Job',
        'Keep Trying',
        'Download',
        'Ready',
        'Submission',
        'Review &',
        'Progress Anda',
        'Feedback',
        'Deadline',
        'Beginner',
        'Intermediate',
        'Advanced',
        'Level:',
        'Certificate',
        'submit',
        'Free',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.lms.api_key' => self::API_KEY, 'services.api_reset_mail.mode' => 'after_response']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Pesan email yang ditangkap transport "array" (didecode dari quoted-printable). */
    private function emailTerkirim(): array
    {
        $transport = app('mail.manager')->mailer('array')->getSymfonyTransport();

        return array_map(fn ($sent) => $sent->getOriginalMessage(), $transport->messages()->all());
    }

    /**
     * Teks yang terlihat pembaca email: tanpa <head>/<style>, tag, dan atribut (URL seperti /certificate/... atau
     * nama kelas CSS bukan teks yang dibaca peserta, tetapi membuat pemeriksaan frasa tak sensitif huruf berisik).
     */
    private function teksTerlihat(string $html): string
    {
        $tanpaHead = preg_replace('#<head>.*?</head>#s', '', $html);

        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($tanpaHead), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    private function badanEmail($message): string
    {
        return quoted_printable_decode($message->toString());
    }

    // ------------------------------------------------------------------ reset password: isi email

    public function test_reset_email_is_fully_indonesian_with_exact_subject_and_body(): void
    {
        $user = User::factory()->create(['name' => 'Budi Santoso']);
        $notification = new QueuedResetPassword('token-uji');

        $mail = $notification->toMail($user);
        $html = (string) $mail->render();
        $expire = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        $this->assertSame('Atur Ulang Kata Sandi — LMS Trilogika', $mail->subject);
        $this->assertSame('Atur Ulang Kata Sandi', $mail->actionText);
        $this->assertStringContainsString('Halo, Budi Santoso!', $html);
        $this->assertStringContainsString('mengatur ulang kata sandi', $html);
        $this->assertStringContainsString('Atur Ulang Kata Sandi', $html);
        $this->assertStringContainsString("{$expire} menit", $html);
        $this->assertStringContainsString('abaikan', $html);
        $this->assertStringContainsString('Salam, Tim Trilogika Edutama', $html);

        foreach (self::FRASA_BAWAAN_LARAVEL as $frasa) {
            $this->assertStringNotContainsString($frasa, $html, "Frasa Inggris \"{$frasa}\" masih muncul di email reset.");
        }
    }

    /** @return array<string, array{0: string}> */
    public static function namaBerbahaya(): array
    {
        return [
            'tautan dan gambar markdown' => ['[Klaim hadiah Anda di sini](http://evil.test/klaim) ![x](http://evil.test/pixel.png)'],
            'html dan penekanan markdown' => ['<script>alert(1)</script> *x* **y** _z_ [a](http://evil.test)'],
            'tautan telanjang' => ['Budi http://evil.test/langsung <http://evil.test/auto>'],
            'baris baru memutus judul' => ["Budi\n\n[Klik](http://evil.test/baris-baru)\n\n![p](http://evil.test/p.png)"],
        ];
    }

    #[DataProvider('namaBerbahaya')]
    public function test_reset_email_shows_a_hostile_user_name_as_plain_text(string $name): void
    {
        // Nama bebas diisi siapa pun di /register dan di API enroll. Penyerang yang mendaftarkan email korban lalu
        // memicu "lupa password" tidak boleh membuat email resmi LMS memuat tautan, gambar, atau gaya buatannya.
        $user = User::factory()->create(['name' => $name]);

        $html = (string) (new QueuedResetPassword('token-uji'))->toMail($user)->render();

        $this->assertDoesNotMatchRegularExpression('/href="[^"]*evil\.test/i', $html, 'Nama pengguna menjadi tautan di email.');
        $this->assertStringNotContainsString('<img', $html, 'Nama pengguna menjadi gambar (pelacak) di email.');
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('<em>', $html);
        $this->assertStringNotContainsString('<strong>y</strong>', $html);
        // Spasi/baris baru dipadatkan (satu baris di sapaan), isinya tampil apa adanya sebagai teks.
        $this->assertStringContainsString(e(trim((string) preg_replace('/\\s+/u', ' ', $name))), $html, 'Nama harus tampil sebagai teks.');
    }

    public function test_hostile_user_name_stays_plain_text_in_the_email_actually_sent_by_the_web_flow(): void
    {
        config(['mail.default' => 'array']);
        $user = User::factory()->create(['name' => '[Klaim hadiah](http://evil.test/klaim) ![x](http://evil.test/pixel.png)']);

        $this->post('/forgot-password', ['email' => $user->email])->assertSessionHasNoErrors();

        $body = $this->badanEmail($this->emailTerkirim()[0]);
        $this->assertDoesNotMatchRegularExpression('/href=3D"[^"]*evil\.test|href="[^"]*evil\.test/i', $body);
        $this->assertStringNotContainsString('<img', $body);
    }

    public function test_reset_email_for_a_brand_new_account_does_not_claim_a_reset_was_requested(): void
    {
        // Pembeli baru dari web utama menerima email ini sebagai SATU-SATUNYA cara mengatur kata sandi: tidak boleh
        // berkata "permintaan atur ulang... abaikan saja... kata sandi tidak berubah", yang membuat mereka mengabaikannya.
        $user = User::factory()->create(['name' => 'Rina Wulandari']);
        $mail = (new QueuedResetPassword('token-uji', newAccount: true))->toMail($user);
        $html = (string) $mail->render();

        $this->assertSame('Atur Kata Sandi Akun Baru — LMS Trilogika', $mail->subject);
        $this->assertStringContainsString('Halo, Rina Wulandari!', $html);
        $this->assertStringContainsString('Akun Anda di LMS Trilogika sudah dibuat', $html);
        $this->assertStringContainsString('Atur Kata Sandi', $html);
        $this->assertStringContainsString(config('auth.passwords.users.expire').' menit', $html);
        $this->assertStringContainsString('reset-password/token-uji?email=', $html);
        $this->assertStringContainsString('Salam, Tim Trilogika Edutama', $html);
        foreach (['permintaan', 'abaikan', 'tidak akan berubah', 'Atur Ulang'] as $frasa) {
            $this->assertStringNotContainsString($frasa, $html, "Teks akun baru masih memuat \"{$frasa}\".");
        }
    }

    public function test_new_account_flag_survives_queue_serialization_and_old_payloads_keep_reset_wording(): void
    {
        $baru = unserialize(serialize(new QueuedResetPassword('token-uji', newAccount: true)));
        $this->assertTrue($baru->newAccount);

        // Job lama di tabel jobs (diantrekan sebelum properti ada) tidak memuat newAccount; Laravel juga tidak
        // menyerialisasi nilai bawaan, jadi payload lama dan payload "false" sama: harus dirender sebagai reset biasa.
        $payload = serialize(new QueuedResetPassword('token-uji'));
        $this->assertStringNotContainsString('newAccount', $payload);

        $lama = unserialize($payload);
        $this->assertFalse($lama->newAccount);
        $this->assertSame('Atur Ulang Kata Sandi — LMS Trilogika', $lama->toMail(User::factory()->create())->subject);
    }

    public function test_api_enroll_of_a_new_user_sends_the_new_account_variant_but_the_reset_endpoint_does_not(): void
    {
        config(['mail.default' => 'array']);
        $course = $this->makeCourse();
        $header = ['X-API-KEY' => self::API_KEY];

        $this->postJson('/api/v1/enroll', ['name' => 'Pembeli Baru', 'email' => 'baru@contoh.test', 'course_id' => $course->id], $header)->assertOk();
        $this->postJson('/api/v1/reset-password', ['email' => User::factory()->create()->email], $header)->assertOk();

        $subjek = array_map(fn ($m) => $m->getSubject(), $this->emailTerkirim());
        $this->assertContains('Atur Kata Sandi Akun Baru — LMS Trilogika', $subjek, 'Pembeli baru harus menerima teks akun baru.');
        $this->assertContains('Atur Ulang Kata Sandi — LMS Trilogika', $subjek, 'Permintaan reset biasa tetap memakai teks reset.');
        $this->assertCount(1, array_keys($subjek, 'Atur Kata Sandi Akun Baru — LMS Trilogika'));
        $this->assertCount(1, array_keys($subjek, 'Atur Ulang Kata Sandi — LMS Trilogika'));
    }

    public function test_reset_email_validity_follows_the_configured_expiry(): void
    {
        config(['auth.passwords.users.expire' => 15]);
        $user = User::factory()->create();

        $html = (string) (new QueuedResetPassword('token-uji'))->toMail($user)->render();

        $this->assertStringContainsString('15 menit', $html);
        $this->assertStringNotContainsString('60 menit', $html);
    }

    public function test_reset_email_button_and_fallback_link_point_to_the_password_reset_route(): void
    {
        $user = User::factory()->create(['email' => 'peserta@contoh.test']);
        $mail = (new QueuedResetPassword('token-uji'))->toMail($user);
        $html = (string) $mail->render();

        $expected = route('password.reset', ['token' => 'token-uji', 'email' => 'peserta@contoh.test']);

        $this->assertSame($expected, $mail->actionUrl);
        // Tombol (href) dan tautan cadangan (teks) sama-sama ada di email.
        $this->assertGreaterThanOrEqual(2, substr_count($html, 'reset-password/token-uji?email=peserta%40contoh.test'));
        $this->assertStringContainsString('Jika tombol', $html);
        $this->assertStringContainsString('tidak berfungsi', $html);
    }

    public function test_reset_link_host_comes_from_app_url_when_sent_from_the_queue_worker(): void
    {
        // Worker (artisan CLI) tidak punya request: host tautan harus dari config('app.url'), bukan localhost.
        $script = <<<'PHP'
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$user = new App\Models\User(['name' => 'Budi', 'email' => 'budi@contoh.test']);
echo (new App\Notifications\QueuedResetPassword('token-uji'))->toMail($user)->actionUrl;
PHP;
        $process = new Process([PHP_BINARY, '-r', $script], base_path(), ['APP_URL' => 'https://lms.contoh.test']);
        $process->mustRun();

        $this->assertSame('https://lms.contoh.test/reset-password/token-uji?email=budi%40contoh.test', trim($process->getOutput()));
    }

    // ------------------------------------------------------------------ reset password: perilaku kelas

    public function test_notification_is_still_queueable_and_keeps_its_retry_settings(): void
    {
        $notification = new QueuedResetPassword('token-uji');

        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertSame(3, $notification->tries);
        $this->assertSame(30, $notification->backoff);
    }

    public function test_should_send_rejects_an_expired_token(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);
        $notification = new QueuedResetPassword($token);

        $this->assertTrue($notification->shouldSend($user, 'mail'), 'Token baru harus dikirim.');

        $this->travel((int) config('auth.passwords.users.expire') + 1)->minutes();

        $this->assertFalse($notification->shouldSend($user, 'mail'), 'Token kedaluwarsa tidak boleh dikirim sebagai tautan mati.');
    }

    public function test_should_send_rejects_a_token_replaced_by_a_newer_request(): void
    {
        $user = User::factory()->create();
        $old = Password::createToken($user);
        $new = Password::createToken($user);

        $this->assertFalse((new QueuedResetPassword($old))->shouldSend($user, 'mail'));
        $this->assertTrue((new QueuedResetPassword($new))->shouldSend($user, 'mail'));
    }

    // ------------------------------------------------------------------ dua jalur, satu kelas

    public function test_web_forgot_password_and_api_reset_use_the_same_notification_class(): void
    {
        Notification::fake();
        $webUser = $this->makeUser('student');
        $apiUser = $this->makeUser('student');

        $this->post('/forgot-password', ['email' => $webUser->email])->assertSessionHasNoErrors();
        $this->postJson('/api/v1/reset-password', ['email' => $apiUser->email], ['X-API-KEY' => self::API_KEY])
            ->assertOk()
            ->assertJson(['success' => true]);

        Notification::assertSentToTimes($webUser, QueuedResetPassword::class, 1);
        Notification::assertSentToTimes($apiUser, QueuedResetPassword::class, 1);
        // Tidak ada lagi email reset bawaan Laravel (berbahasa Inggris) dari jalur mana pun.
        Notification::assertNotSentTo($webUser, \Illuminate\Auth\Notifications\ResetPassword::class);
        Notification::assertNotSentTo($apiUser, \Illuminate\Auth\Notifications\ResetPassword::class);
    }

    public function test_web_forgot_password_sends_the_indonesian_email_immediately_without_the_queue(): void
    {
        // Lupa password di web dikirim langsung (seperti sebelumnya): tidak menunggu worker cron per menit.
        config(['mail.default' => 'array', 'queue.default' => 'database']);
        Queue::fake();
        $user = User::factory()->create(['name' => 'Siti Aminah']);

        $this->post('/forgot-password', ['email' => $user->email])->assertSessionHasNoErrors();

        Queue::assertNothingPushed();
        $messages = $this->emailTerkirim();
        $this->assertCount(1, $messages);
        $this->assertSame('Atur Ulang Kata Sandi — LMS Trilogika', $messages[0]->getSubject());
        $this->assertSame($user->email, $messages[0]->getTo()[0]->getAddress());

        $body = $this->badanEmail($messages[0]);
        $this->assertStringContainsString('Halo, Siti Aminah!', $body);
        $this->assertStringContainsString('Salam, Tim Trilogika Edutama', $body);
        $this->assertStringContainsString('/reset-password/', $body);
        foreach (self::FRASA_BAWAAN_LARAVEL as $frasa) {
            $this->assertStringNotContainsString($frasa, $body);
        }
    }

    public function test_link_in_the_web_email_opens_the_reset_screen_and_resets_the_password(): void
    {
        config(['mail.default' => 'array']);
        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        preg_match('#reset-password/([A-Za-z0-9]+)\?email=#', $this->badanEmail($this->emailTerkirim()[0]), $m);
        $this->assertNotEmpty($m[1] ?? null, 'Tautan reset tidak ditemukan di email.');

        $this->get('/reset-password/'.$m[1].'?email='.urlencode($user->email))->assertOk();
        $this->post('/reset-password', [
            'token' => $m[1],
            'email' => $user->email,
            'password' => 'Sandi-Baru-123',
            'password_confirmation' => 'Sandi-Baru-123',
        ])->assertSessionHasNoErrors()->assertRedirect(route('login'));
    }

    public function test_api_path_delivers_the_same_indonesian_email_over_the_mail_transport(): void
    {
        config(['mail.default' => 'array']);
        $user = $this->makeUser('student');

        $this->postJson('/api/v1/reset-password', ['email' => $user->email], ['X-API-KEY' => self::API_KEY])->assertOk();

        $messages = $this->emailTerkirim();
        $this->assertCount(1, $messages);
        $this->assertSame('Atur Ulang Kata Sandi — LMS Trilogika', $messages[0]->getSubject());
        $this->assertStringContainsString('Salam, Tim Trilogika Edutama', $this->badanEmail($messages[0]));
    }

    // ------------------------------------------------------------------ email lain: tidak ada teks Inggris

    /** @return array<string, array{0: string}> */
    public static function mailNotifications(): array
    {
        return [
            'invoice' => ['invoice'],
            'pendaftaran' => ['enrollment'],
            'sertifikat' => ['completed'],
            'nilai tugas' => ['graded'],
            'pengingat tugas' => ['assignment_reminder'],
            'pengingat belajar' => ['learning_reminder'],
            'tugas masuk (instruktur)' => ['instructor_submission'],
        ];
    }

    private function buildMail(string $kind): MailMessage
    {
        Carbon::setTestNow(Carbon::parse('2026-12-12 09:05:00'));

        $instructor = $this->makeUser('instructor');
        $student = $this->makeUser('student');
        $student->update(['name' => 'Rina Wulandari']);
        $course = $this->makeCourse($instructor, ['title' => 'Dasar K3 Konstruksi', 'slug' => 'dasar-k3']);
        $module = CourseModule::factory()->create(['course_id' => $course->id]);
        $lessons = Lesson::factory()->count(3)->create(['module_id' => $module->id]);
        $enrollment = $this->enroll($student, $course);

        return match ($kind) {
            'invoice' => (new PaymentInvoiceNotification(Transaction::create([
                'user_id' => $student->id, 'course_id' => $course->id, 'code' => 'TRX-UJI0001',
                'original_amount' => 200000, 'amount' => 150000, 'discount_amount' => 50000,
                'status' => 'paid', 'payment_type' => 'bank_transfer',
            ])))->toMail($student),
            'enrollment' => (new NewEnrollmentNotification($enrollment))->toMail($student),
            'completed' => (new CourseCompletedNotification($course, Certificate::create([
                'user_id' => $student->id, 'course_id' => $course->id, 'certificate_code' => 'LMS-2026-00042',
                'uuid' => (string) \Illuminate\Support\Str::uuid(), 'status' => 'published',
                'final_score' => 90, 'grade' => 'A', 'issued_at' => now(),
            ])))->toMail($student),
            'graded' => (new AssignmentGradedNotification($this->submissionFor($student, $course, 80, 'graded')))->toMail($student),
            'assignment_reminder' => (new AssignmentReminderNotification($course, now()->addDays(2), false))->toMail($student),
            'learning_reminder' => (new LearningReminderNotification($enrollment, 1, 3))->toMail($student),
            'instructor_submission' => (new InstructorNewSubmissionNotification($this->submissionFor($student, $course)))->toMail($instructor),
        };
    }

    /**
     * Submission NYATA seperti yang disimpan SubmissionForm/SubmissionManager (kolom score, bukan "grade"; tidak ada
     * relasi lesson; hanya course_id): diambil ulang dari database tanpa relasi atau atribut rekaan, supaya email
     * dirender dari bentuk data yang benar-benar dikirim worker. Dulu tes memakai setRelation('lesson'),
     * setAttribute('grade') dan route palsu, sehingga email yang gagal terkirim di produksi tampak hijau.
     */
    private function submissionFor(User $student, Course $course, ?float $score = null, string $status = 'pending'): Submission
    {
        $submission = Submission::create([
            'user_id' => $student->id, 'course_id' => $course->id, 'file_path' => 'x.pdf', 'file_name' => 'x.pdf',
            'file_type' => 'application/pdf', 'file_size' => 4, 'notes' => 'Laporan akhir sudah saya lampirkan.',
            'status' => $status, 'score' => $score, 'feedback' => $score !== null ? 'Sudah baik, lengkapi lampiran.' : null,
            'graded_at' => $score !== null ? now() : null,
        ]);

        return Submission::findOrFail($submission->id);
    }

    /** Tak sensitif huruf ("Deadline" dan "deadline" sama-sama salah) dan hanya pada teks yang terlihat pembaca. */
    private function assertTidakAdaTeksInggris(string $html, string $konteks): void
    {
        $teks = $this->teksTerlihat($html);
        foreach (array_merge(self::FRASA_BAWAAN_LARAVEL, self::SISA_TEKS_INGGRIS) as $frasa) {
            $this->assertStringNotContainsStringIgnoringCase($frasa, $teks, "Teks Inggris \"{$frasa}\" masih muncul di email {$konteks}.");
        }
    }

    #[DataProvider('mailNotifications')]
    public function test_other_emails_have_no_english_leftovers(string $kind): void
    {
        $html = (string) $this->buildMail($kind)->render();

        $this->assertStringContainsString('<html lang="id"', $html);
        $this->assertTidakAdaTeksInggris($html, $kind);
        // Tanggal memakai nama bulan Indonesia (Des), bukan Dec.
        $this->assertDoesNotMatchRegularExpression('/\b\d{1,2} (Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec) 20\d\d/', $html);
    }

    public function test_invoice_email_is_indonesian_with_localized_date_and_payment_method(): void
    {
        $html = (string) $this->buildMail('invoice')->render();

        $this->assertStringContainsString('Sistem Manajemen Pembelajaran', $html);
        $this->assertStringContainsString('Semua hak dilindungi.', $html);
        // Waktu uji 09:05 UTC (zona aplikasi) = 16:05 WIB; label WIB tidak boleh dipasang pada jam UTC.
        $this->assertStringContainsString('12 Des 2026, 16:05 WIB', $html);
        $this->assertStringNotContainsString('09:05', $html);
        $this->assertStringContainsString('Transfer Bank', $html);
        $this->assertStringNotContainsString('Bank transfer', $html);
        $this->assertStringContainsString('Rp 150.000', $html);
    }

    /** @return array<string, array{0: ?float, 1: string, 2: string, 3: string}> */
    public static function nilaiTugas(): array
    {
        return [
            'sangat baik' => [90.0, 'graded', 'Luar Biasa!', '90'],
            'cukup' => [65.0, 'graded', 'Kerja Bagus!', '65'],
            'rendah' => [40.0, 'graded', 'Terus Berusaha!', '40'],
            'desimal' => [87.5, 'graded', 'Luar Biasa!', '87,5'],
            'revisi tanpa nilai' => [null, 'revision', 'Perlu Revisi', 'Perlu Revisi'],
            'revisi dengan nilai' => [55.0, 'revision', 'Perlu Revisi', '55'],
        ];
    }

    #[DataProvider('nilaiTugas')]
    public function test_graded_email_renders_with_a_real_submission_in_every_grade_tier(?float $score, string $status, string $penanda, string $tampilan): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-12 09:05:00'));
        $student = $this->makeUser('student');
        $course = $this->makeCourse($this->makeUser('instructor'), ['title' => 'Dasar K3 Konstruksi', 'slug' => 'dasar-k3']);
        $submission = $this->submissionFor($student, $course, $score, $status);

        $mail = (new AssignmentGradedNotification($submission))->toMail($student);
        $html = (string) $mail->render();

        $this->assertStringContainsString($status === 'revision' ? 'Tugas Perlu Direvisi: Dasar K3 Konstruksi' : 'Nilai Tugas: Dasar K3 Konstruksi', $mail->subject);
        $this->assertStringContainsString('Dasar K3 Konstruksi', $html);
        $this->assertStringContainsString($penanda, $html);
        $this->assertStringContainsString($tampilan, $html);
        $this->assertStringContainsString(route('classroom.show', 'dasar-k3'), $html);
        $this->assertStringContainsString('Dikumpulkan: 12 Des 2026', $html);
        $this->assertTidakAdaTeksInggris($html, "nilai tugas ({$penanda})");
    }

    public function test_graded_notification_database_payload_works_with_a_real_submission(): void
    {
        $student = $this->makeUser('student');
        $course = $this->makeCourse($this->makeUser('instructor'), ['title' => 'Dasar K3 Konstruksi', 'slug' => 'dasar-k3']);

        $graded = (new AssignmentGradedNotification($this->submissionFor($student, $course, 85, 'graded')))->toArray($student);
        $revisi = (new AssignmentGradedNotification($this->submissionFor($this->makeUser('student'), $course, null, 'revision')))->toArray($student);

        $this->assertSame('Tugas Dinilai', $graded['title']);
        $this->assertSame('Tugas akhir Dasar K3 Konstruksi telah dinilai: 85', $graded['message']);
        $this->assertSame(route('classroom.show', 'dasar-k3'), $graded['url']);
        $this->assertSame('Tugas akhir Dasar K3 Konstruksi perlu direvisi', $revisi['message']);
    }

    public function test_instructor_submission_email_renders_with_a_real_submission_and_links_to_the_course_submissions(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-12 09:05:00'));
        $instructor = $this->makeUser('instructor');
        $student = $this->makeUser('student');
        $student->update(['name' => 'Rina Wulandari']);
        $course = $this->makeCourse($instructor, ['title' => 'Dasar K3 Konstruksi', 'slug' => 'dasar-k3']);
        $notification = new InstructorNewSubmissionNotification($this->submissionFor($student, $course));

        $mail = $notification->toMail($instructor);
        $html = (string) $mail->render();
        $array = $notification->toArray($instructor);

        $this->assertSame('📝 Tugas Baru Masuk - Dasar K3 Konstruksi', $mail->subject);
        $this->assertStringContainsString('Rina Wulandari', $html);
        $this->assertStringContainsString('Dasar K3 Konstruksi', $html);
        $this->assertStringContainsString('Laporan akhir sudah saya lampirkan.', $html);
        $this->assertStringContainsString(route('admin.courses.submissions', $course), $html);
        $this->assertSame(route('admin.courses.submissions', $course, false), $array['url']);
        $this->assertSame('Rina Wulandari mengumpulkan tugas di kursus Dasar K3 Konstruksi', $array['message']);
    }

    public function test_submitting_and_grading_an_assignment_really_sends_both_emails(): void
    {
        // Jalur nyata: komponen Livewire -> notify() -> antrean (sync di tes) -> pengiriman email. Kedua email dulu
        // gagal dirender di worker ("Attempt to read property title on null"), sedangkan try/catch di komponen hanya
        // menangkap kegagalan saat diantrekan, jadi tidak ada yang tahu sampai worker cron menjalankannya.
        Storage::fake('local');
        $instructor = $this->makeUser('instructor');
        $student = $this->makeUser('student');
        $course = $this->makeCourse($instructor, ['title' => 'Dasar K3 Konstruksi', 'slug' => 'dasar-k3']);
        $this->enroll($student, $course);
        Log::spy();

        Livewire::actingAs($student)
            ->test(SubmissionForm::class, ['course' => $course])
            ->set('file', UploadedFile::fake()->createWithContent('tugas.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n"))
            ->set('notes', 'Laporan akhir sudah saya lampirkan.')
            ->call('submit')
            ->assertHasNoErrors();

        $submission = Submission::firstOrFail();
        Livewire::actingAs($instructor)
            ->test(SubmissionManager::class, ['course' => $course])
            ->call('openGradingModal', $submission->id)
            ->set('gradingScore', 82)
            ->set('gradingFeedback', 'Sudah baik.')
            ->call('saveGrading')
            ->assertHasNoErrors();

        $pesan = $this->emailTerkirim();
        $subjek = array_map(fn ($m) => $m->getSubject(), $pesan);
        $this->assertContains('📝 Tugas Baru Masuk - Dasar K3 Konstruksi', $subjek);
        $this->assertContains('Nilai Tugas: Dasar K3 Konstruksi', $subjek);
        Log::shouldNotHaveReceived('error');
        $this->assertSame(1, $student->notifications()->count(), 'Notifikasi database nilai tugas harus tersimpan.');
        $this->assertSame(1, $instructor->notifications()->count());

        $graded = collect($pesan)->first(fn ($m) => str_starts_with($m->getSubject(), 'Nilai Tugas'));
        $this->assertStringContainsString('82', $this->badanEmail($graded));
        $this->assertStringContainsString('Luar Biasa!', $this->badanEmail($graded));
    }

    /** @return array<string, array{0: ?string, 1: string}> */
    public static function metodeBayar(): array
    {
        return [
            'transfer bank' => ['bank_transfer', 'Transfer Bank'],
            'mandiri bill' => ['echannel', 'Mandiri Bill Payment'],
            'kartu kredit' => ['credit_card', 'Kartu Kredit'],
            'gopay' => ['gopay', 'GoPay'],
            'shopeepay' => ['shopeepay', 'ShopeePay'],
            'qris' => ['qris', 'QRIS'],
            'gerai retail' => ['cstore', 'Gerai Retail'],
            'akulaku' => ['akulaku', 'Akulaku'],
            'kredivo' => ['kredivo', 'Kredivo'],
            'bca klikpay' => ['bca_klikpay', 'BCA KlikPay'],
            'klikbca' => ['bca_klikbca', 'KlikBCA'],
            'bri epay' => ['bri_epay', 'e-Pay BRI'],
            'cimb clicks' => ['cimb_clicks', 'CIMB Clicks'],
            'danamon online' => ['danamon_online', 'Danamon Online Banking'],
            'uob ezpay' => ['uob_ezpay', 'UOB EZ Pay'],
            'manual' => ['manual', 'Manual'],
            'gratis' => ['free', 'Gratis'],
            'tanpa metode' => [null, '-'],
            // Tipe yang tidak dikenal tidak boleh bocor sebagai kode Inggris ("Foo bar").
            'tipe baru dari Midtrans' => ['metode_baru_midtrans', 'Pembayaran Online'],
        ];
    }

    #[DataProvider('metodeBayar')]
    public function test_invoice_shows_the_payment_method_in_indonesian_for_every_midtrans_type(?string $type, string $label): void
    {
        $student = $this->makeUser('student');
        $course = $this->makeCourse($this->makeUser('instructor'));
        $transaction = Transaction::create([
            'user_id' => $student->id, 'course_id' => $course->id, 'code' => 'TRX-UJI0003',
            'original_amount' => 200000, 'amount' => $type === 'free' ? 0 : 200000, 'discount_amount' => 0,
            'status' => 'paid', 'payment_type' => $type,
        ]);

        $html = (string) (new PaymentInvoiceNotification($transaction))->toMail($student)->render();

        $this->assertMatchesRegularExpression('/Metode Pembayaran\s*<\/td>\s*<td[^>]*>\s*'.preg_quote($label, '/').'\s*</', $html);
        $this->assertStringNotContainsString('Bca klikpay', $html);
        $this->assertStringNotContainsString('Metode baru midtrans', $html);
    }

    /** @return array<string, array{0: int, 1: string}> */
    public static function sisaHariPengingat(): array
    {
        return [
            'besok' => [1, 'Batas Waktu Besok!'],
            'dua hari' => [2, 'Batas Waktu Dekat'],
            'tiga hari' => [3, 'Batas Waktu Dekat'],
            'seminggu' => [7, 'Pengingat Tugas'],
        ];
    }

    #[DataProvider('sisaHariPengingat')]
    public function test_assignment_reminder_branches_are_indonesian_for_every_days_left(int $hari, string $badge): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-12 09:05:00'));
        $student = $this->makeUser('student');
        $course = $this->makeCourse($this->makeUser('instructor'), ['title' => 'Dasar K3 Konstruksi', 'slug' => 'dasar-k3']);

        $html = (string) (new AssignmentReminderNotification($course, now()->addDays($hari), false))->toMail($student)->render();

        $this->assertStringContainsString($badge, $this->teksTerlihat($html));
        $this->assertTidakAdaTeksInggris($html, "pengingat tugas ({$hari} hari)");
        $this->assertStringContainsString($hari <= 1 ? 'berakhir besok' : 'segera berakhir', $this->teksTerlihat($html));
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function levelKursus(): array
    {
        return [
            'pemula' => ['beginner', 'Pemula'],
            'menengah' => ['intermediate', 'Menengah'],
            'mahir' => ['advanced', 'Mahir'],
            'huruf besar' => ['Advanced', 'Mahir'],
        ];
    }

    #[DataProvider('levelKursus')]
    public function test_enrollment_email_translates_every_course_level(string $level, string $label): void
    {
        $student = $this->makeUser('student');
        $course = $this->makeCourse($this->makeUser('instructor'), ['title' => 'Dasar K3 Konstruksi', 'slug' => 'dasar-k3']);
        $enrollment = $this->enroll($student, $course);
        // Tabel courses belum punya kolom level (view memetakannya bila atributnya ada; kini selalu "Pemula"): atribut
        // dipasang di model, tanpa disimpan, hanya untuk memeriksa pemetaan teksnya.
        $course->setAttribute('level', $level);
        $enrollment->setRelation('course', $course);

        $html = (string) (new NewEnrollmentNotification($enrollment))->toMail($student)->render();

        $this->assertStringContainsString($label, $this->teksTerlihat($html));
        $this->assertTidakAdaTeksInggris($html, "pendaftaran ({$level})");
    }

    public function test_email_times_labelled_wib_are_converted_from_the_app_timezone(): void
    {
        // Zona aplikasi UTC (APP_TIMEZONE=UTC): 20:30 UTC tanggal 12 = 03:30 WIB tanggal 13. Jam dan tanggal di email
        // harus dikonversi, bukan hanya diberi label WIB (selisih 7 jam, sertifikat bisa mundur sehari).
        Carbon::setTestNow(Carbon::parse('2026-12-12 20:30:00', 'UTC'));
        $instructor = $this->makeUser('instructor');
        $student = $this->makeUser('student');
        $course = $this->makeCourse($instructor, ['title' => 'Dasar K3 Konstruksi', 'slug' => 'dasar-k3']);

        $invoice = (string) (new PaymentInvoiceNotification(Transaction::create([
            'user_id' => $student->id, 'course_id' => $course->id, 'code' => 'TRX-UJI0002',
            'original_amount' => 200000, 'amount' => 200000, 'discount_amount' => 0, 'status' => 'paid', 'payment_type' => 'qris',
        ])))->toMail($student)->render();
        $sertifikat = (string) (new CourseCompletedNotification($course, Certificate::create([
            'user_id' => $student->id, 'course_id' => $course->id, 'certificate_code' => 'LMS-2026-00043',
            'uuid' => (string) \Illuminate\Support\Str::uuid(), 'status' => 'published', 'final_score' => 90, 'grade' => 'A', 'issued_at' => now(),
        ])))->toMail($student)->render();
        $pengingat = new AssignmentReminderNotification($course, now(), false);
        $submission = $this->submissionFor($student, $course, 80, 'graded');
        $nilai = (string) (new AssignmentGradedNotification($submission))->toMail($student)->render();
        $masuk = (string) (new InstructorNewSubmissionNotification($submission))->toMail($instructor)->render();

        $this->assertStringContainsString('13 Des 2026, 03:30 WIB', $invoice);
        $this->assertStringContainsString('13 Des 2026', $sertifikat);
        $this->assertStringNotContainsString('12 Des 2026', $sertifikat);
        $this->assertStringContainsString('13 Des 2026, 03:30 WIB', (string) $pengingat->toMail($student)->render());
        $this->assertStringContainsString('Batas waktu: 13 Des 2026', $pengingat->toArray($student)['message']);
        $this->assertStringContainsString('Dikumpulkan: 13 Des 2026, 03:30 WIB', $nilai);
        $this->assertStringContainsString('Dinilai pada: 13 Des 2026, 03:30 WIB', $nilai);
        $this->assertStringContainsString('Dikumpulkan: 13 Des 2026, 03:30 WIB', $masuk);
    }

    public function test_certificate_email_shows_the_certificate_code_and_indonesian_labels(): void
    {
        $html = (string) $this->buildMail('completed')->render();

        // Dulu view membaca atribut yang tidak ada (certificate_number): baris "Nomor Sertifikat" kosong.
        $this->assertStringContainsString('LMS-2026-00042', $html);
        $this->assertStringContainsString('Unduh Sertifikat', $html);
        $this->assertStringContainsString('12 Des 2026', $html);
        $this->assertStringContainsString('Materi', $html);
        $this->assertStringContainsString('Selesai', $html);
    }

    public function test_learning_reminder_uses_indonesian_relative_time(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-12 09:05:00'));
        $student = User::factory()->create();
        $course = $this->makeCourse();
        $enrollment = $this->enroll($student, $course);
        $enrollment->forceFill(['updated_at' => now()->subDays(9)])->saveQuietly();

        $html = (string) (new LearningReminderNotification($enrollment->fresh(), 1, 3))->toMail($student)->render();

        $this->assertStringContainsString('yang lalu', $html);
        $this->assertStringNotContainsString(' ago', $html);
    }

    public function test_database_notification_texts_are_indonesian(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-12 09:05:00'));
        $student = $this->makeUser('student');
        $course = $this->makeCourse(null, ['title' => 'Dasar K3', 'slug' => 'dasar-k3']);
        $enrollment = $this->enroll($student, $course);

        $learning = (new LearningReminderNotification($enrollment, 1, 4))->toArray($student);
        $assignment = (new AssignmentReminderNotification($course, Carbon::parse('2026-12-20'), false))->toArray($student);

        $this->assertSame('Dasar K3 — Kemajuan: 25%', $learning['message']);
        $this->assertSame('Dasar K3 — Belum mengumpulkan tugas akhir — Batas waktu: 20 Des 2026', $assignment['message']);
    }
}
