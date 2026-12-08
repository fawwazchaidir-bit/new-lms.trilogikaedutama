<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Notifications\NewEnrollmentNotification;
use App\Notifications\QueuedResetPassword;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Email tautan reset/atur-password dari API server-to-server tidak boleh dikirim SEBELUM respons terkirim:
 * web utama hanya menunggu 15 detik, dan SMTP yang lambat tidak boleh membuat enroll/reset terlihat gagal.
 *
 * Dua mode (config services.api_reset_mail.mode):
 *  - after_response (bawaan): dikirim setelah respons, tanpa worker (aman di cPanel tanpa daemon).
 *  - queue: diantrekan, hanya bila queue:work berjalan.
 */
class ApiResetPasswordQueueTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const KEY = 'kunci-uji';

    protected function setUp(): void
    {
        parent::setUp();

        // Tes tidak boleh bergantung pada .env/OS (mis. API_RESET_MAIL_MODE=queue yang dipakai produksi): pin ke bawaan.
        config([
            'services.lms.api_key' => self::KEY,
            'services.api_reset_mail.mode' => 'after_response',
        ]);
    }

    private function postApi(string $uri, array $data)
    {
        return $this->postJson($uri, $data, ['X-API-KEY' => self::KEY]);
    }

    /** Tahan callback defer() agar bisa diperiksa SEBELUM dijalankan (tes HTTP biasanya langsung menjalankannya saat terminate). */
    private function holdDeferred(): object
    {
        $held = new class extends DeferredCallbackCollection
        {
            public array $held = [];

            public function offsetSet(mixed $offset, mixed $value): void
            {
                $this->held[] = $value;
            }
        };
        $this->swap(DeferredCallbackCollection::class, $held);

        return $held;
    }

    private function queueMode(): void
    {
        config(['services.api_reset_mail.mode' => 'queue']);
    }

    private function queuedResetJobs(): \Illuminate\Support\Collection
    {
        return Queue::pushed(SendQueuedNotifications::class)
            ->filter(fn (SendQueuedNotifications $job) => $job->notification instanceof QueuedResetPassword);
    }

    /** Pesan email yang ditangkap transport "array", didecode dari quoted-printable. */
    private function arrayMailBodies(): array
    {
        $transport = app('mail.manager')->mailer('array')->getSymfonyTransport();

        return array_map(fn ($m) => quoted_printable_decode($m->toString()), $transport->messages()->all());
    }

    public function test_notification_is_a_queueable_subclass_of_the_standard_reset_password_mail(): void
    {
        $notification = new QueuedResetPassword('token-uji');

        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertInstanceOf(ResetPassword::class, $notification); // isi email sama dengan bawaan Laravel
        $this->assertSame(3, $notification->tries);
    }

    public function test_default_mode_in_config_is_after_response_so_no_worker_is_needed(): void
    {
        // Muat config/services.php di proses terpisah dengan variabel dihapus: menguji bawaan KODE, bukan .env.
        $script = 'require getcwd()."/vendor/autoload.php"; echo json_encode((require getcwd()."/config/services.php")["api_reset_mail"]);';
        $load = function (array $env) use ($script) {
            $process = new Process([PHP_BINARY, '-r', $script], base_path(), $env + ['API_RESET_MAIL_MODE' => false]);
            $process->mustRun();

            return json_decode($process->getOutput(), true);
        };

        $this->assertSame(['mode' => 'after_response'], $load([]));
        $this->assertSame(['mode' => 'queue'], $load(['API_RESET_MAIL_MODE' => 'queue']));
    }

    // ------------------------------------------------------------------ mode bawaan: setelah respons

    public function test_default_mode_defers_the_email_until_after_the_response_and_queues_nothing(): void
    {
        Queue::fake();
        Notification::fake();
        $deferred = $this->holdDeferred();
        $user = $this->makeUser('student');

        $this->postApi('/api/v1/reset-password', ['email' => $user->email])
            ->assertOk()
            ->assertJson(['success' => true]);

        // Dijadwalkan "setelah respons", belum dikirim di dalam request, dan tidak ada job di antrean.
        $this->assertCount(1, $deferred->held);
        $this->assertTrue($deferred->held[0]->always, 'Email tetap dikirim walau respons berakhir >= 400.');
        Notification::assertNothingSent();
        Queue::assertNothingPushed();

        // Setelah respons terkirim, callback jalan: email dikirim langsung (notifyNow), bukan diantrekan.
        ($deferred->held[0])();
        Notification::assertSentToTimes($user, QueuedResetPassword::class, 1);
        Queue::assertNothingPushed();
    }

    public function test_default_mode_sends_the_email_once_the_response_is_done(): void
    {
        Notification::fake();
        Queue::fake();
        $user = $this->makeUser('student');
        $passwordBefore = $user->password;

        $this->postApi('/api/v1/reset-password', ['email' => $user->email])->assertOk();

        // Tes HTTP menjalankan fase terminate setelah respons: email sudah dikirim langsung (notifyNow), bukan diantrekan.
        Notification::assertSentToTimes($user, QueuedResetPassword::class, 1);
        Queue::assertNothingPushed();
        $this->assertSame($passwordBefore, $user->fresh()->password);
    }

    public function test_default_mode_delivers_a_working_link_with_database_queue_and_no_worker(): void
    {
        // Antrean database sungguhan TANPA worker: email tetap sampai karena tidak lewat antrean.
        config(['queue.default' => 'database', 'mail.default' => 'array']);
        $user = $this->makeUser('student');

        $this->postApi('/api/v1/reset-password', ['email' => $user->email])->assertOk();

        $this->assertSame(0, DB::table('jobs')->count());
        $bodies = $this->arrayMailBodies();
        $this->assertCount(1, $bodies);
        $this->assertStringContainsString($user->email, $bodies[0]);
        $this->assertSame(1, preg_match('#/reset-password/([A-Za-z0-9]+)\?email='.preg_quote(urlencode($user->email), '#').'#', $bodies[0], $m), 'Tautan reset tidak ada di email.');
        $this->assertTrue(Password::tokenExists($user, $m[1]), 'Token di tautan harus cocok dengan token tersimpan.');
    }

    public function test_default_mode_smtp_failure_is_logged_and_does_not_break_the_api_response(): void
    {
        // SMTP ke port tertutup: gagal cepat. Respons API sudah terkirim, jadi tetap 200; kegagalan masuk log.
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => '127.0.0.1',
            'mail.mailers.smtp.port' => 1,
            'mail.mailers.smtp.timeout' => 1,
        ]);
        Log::spy();
        $user = $this->makeUser('student');

        $this->postApi('/api/v1/reset-password', ['email' => $user->email])
            ->assertOk()
            ->assertJson(['success' => true]);

        Log::shouldHaveReceived('error')->withArgs(fn ($message) => str_contains($message, 'email tautan gagal dikirim'))->once();
    }

    public function test_enrolling_a_new_user_sends_the_enrollment_and_set_password_emails(): void
    {
        Queue::fake();
        Notification::fake();
        $course = $this->makeCourse();

        $this->postApi('/api/v1/enroll', ['name' => 'Peserta Baru', 'email' => 'baru@example.test', 'course_id' => $course->id])
            ->assertOk()
            ->assertJson(['success' => true, 'is_new_user' => true, 'enrolled' => true]);

        $user = User::where('email', 'baru@example.test')->firstOrFail();
        Notification::assertSentToTimes($user, QueuedResetPassword::class, 1);
        $this->assertTrue($user->enrollments()->where('course_id', $course->id)->exists());
    }

    public function test_existing_user_enrollment_sends_no_reset_link_of_any_kind(): void
    {
        Notification::fake();
        Queue::fake();
        $user = $this->makeUser('student');
        $course = $this->makeCourse();

        $this->postApi('/api/v1/enroll', ['name' => $user->name, 'email' => $user->email, 'course_id' => $course->id])
            ->assertOk()
            ->assertJson(['is_new_user' => false]);

        // NotificationFake mencocokkan kelas persis, jadi kedua kelas diperiksa.
        Notification::assertNotSentTo($user, QueuedResetPassword::class);
        Notification::assertNotSentTo($user, ResetPassword::class);
    }

    // ------------------------------------------------------------------ throttle & validasi (semua mode)

    public function test_a_second_request_within_the_throttle_window_is_429_and_sends_nothing_more(): void
    {
        Notification::fake();
        $user = $this->makeUser('student');

        $this->postApi('/api/v1/reset-password', ['email' => $user->email])->assertOk();
        $this->postApi('/api/v1/reset-password', ['email' => $user->email])
            ->assertStatus(429)
            ->assertJson(['success' => false]);

        Notification::assertSentToTimes($user, QueuedResetPassword::class, 1);
    }

    public function test_unknown_email_is_still_a_validation_error_and_sends_nothing(): void
    {
        Notification::fake();
        Queue::fake();
        $deferred = $this->holdDeferred();

        $this->postApi('/api/v1/reset-password', ['email' => 'tidak-ada@example.test'])->assertStatus(422);

        Notification::assertNothingSent();
        Queue::assertNothingPushed();
        $this->assertCount(0, $deferred->held);
    }

    // ------------------------------------------------------------------ mode queue (hanya bila worker berjalan)

    public function test_queue_mode_queues_the_email_instead_of_sending_it_in_the_request(): void
    {
        $this->queueMode();
        Queue::fake();
        Mail::fake();
        $user = $this->makeUser('student');
        $passwordBefore = $user->password;

        $this->postApi('/api/v1/reset-password', ['email' => $user->email])
            ->assertOk()
            ->assertJson(['success' => true]);

        $jobs = $this->queuedResetJobs();
        $this->assertCount(1, $jobs);
        $job = $jobs->first();
        $this->assertTrue($job->notifiables->contains($user));
        $this->assertSame(['mail'], $job->channels);
        Mail::assertNothingSent();

        $this->assertTrue(Password::tokenExists($user, $job->notification->token));
        $this->assertSame($passwordBefore, $user->fresh()->password);
    }

    public function test_queue_mode_enrolling_a_new_user_queues_both_the_enrollment_and_the_set_password_emails(): void
    {
        $this->queueMode();
        Queue::fake();
        Mail::fake();
        $course = $this->makeCourse();

        $this->postApi('/api/v1/enroll', ['name' => 'Peserta Baru', 'email' => 'baru@example.test', 'course_id' => $course->id])
            ->assertOk()
            ->assertJson(['success' => true, 'is_new_user' => true, 'enrolled' => true]);

        $this->assertCount(1, $this->queuedResetJobs());
        Queue::assertPushed(SendQueuedNotifications::class, fn ($job) => $job->notification instanceof NewEnrollmentNotification);
        Mail::assertNothingSent();
    }

    public function test_queue_mode_worker_delivers_a_working_reset_link_end_to_end(): void
    {
        $this->queueMode();
        config(['queue.default' => 'database', 'mail.default' => 'array']);
        $user = $this->makeUser('student');

        $this->postApi('/api/v1/reset-password', ['email' => $user->email])->assertOk();

        $this->assertSame(1, DB::table('jobs')->count(), 'Job harus menunggu di antrean.');
        $this->assertCount(0, $this->arrayMailBodies(), 'Email tidak boleh terkirim sebelum worker jalan.');

        Artisan::call('queue:work', ['connection' => 'database', '--once' => true]);

        $this->assertSame(0, DB::table('jobs')->count());
        $bodies = $this->arrayMailBodies();
        $this->assertCount(1, $bodies);
        $this->assertSame(1, preg_match('#/reset-password/([A-Za-z0-9]+)\?email='.preg_quote(urlencode($user->email), '#').'#', $bodies[0], $m), 'Tautan reset tidak ada di email.');
        $this->assertTrue(Password::tokenExists($user, $m[1]), 'Token di tautan harus cocok dengan token tersimpan.');
    }

    public function test_a_stale_queued_link_is_not_sent_after_a_newer_reset_replaced_its_token(): void
    {
        $user = $this->makeUser('student');
        $old = Password::createToken($user);
        $oldNotification = new QueuedResetPassword($old);

        $this->assertTrue($oldNotification->shouldSend($user, 'mail'));

        // Permintaan reset berikutnya menimpa token lama: email lama (yang masih menunggu di antrean) tidak dikirim.
        $new = Password::createToken($user);
        $this->assertFalse($oldNotification->shouldSend($user, 'mail'));
        $this->assertTrue((new QueuedResetPassword($new))->shouldSend($user, 'mail'));
    }

    public function test_queue_mode_worker_skips_a_job_whose_token_was_replaced_while_it_waited(): void
    {
        $this->queueMode();
        config(['queue.default' => 'database', 'mail.default' => 'array']);
        $user = $this->makeUser('student');

        $this->postApi('/api/v1/reset-password', ['email' => $user->email])->assertOk();
        Password::createToken($user); // permintaan lain menimpa token sebelum worker jalan

        Artisan::call('queue:work', ['connection' => 'database', '--once' => true]);

        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertCount(0, $this->arrayMailBodies(), 'Tautan mati tidak boleh dikirim.');
    }

    // ------------------------------------------------------------------ timeout SMTP

    /** Muat config/mail.php di proses PHP terpisah supaya .env pengembang/CI tidak ikut. */
    private function smtpTimeout(array $env): int
    {
        $script = 'require getcwd()."/vendor/autoload.php"; echo json_encode((require getcwd()."/config/mail.php")["mailers"]["smtp"]["timeout"]);';
        $process = new Process([PHP_BINARY, '-r', $script], base_path(), $env + ['MAIL_TIMEOUT' => false]);
        $process->mustRun();

        return json_decode($process->getOutput(), true);
    }

    public static function mailTimeoutCases(): array
    {
        return [
            'tidak diisi: 10 detik' => [null, 10],
            'diisi 5' => ['5', 5],
            'diisi 30' => ['30', 30],
            'kosong: bawaan' => ['', 10],
            '0: bawaan, bukan nol' => ['0', 10],
            '"null": bawaan' => ['null', 10],
            'negatif: minimal 1' => ['-5', 1],
        ];
    }

    #[DataProvider('mailTimeoutCases')]
    public function test_smtp_socket_timeout_is_always_a_positive_bounded_value(?string $env, int $expected): void
    {
        $this->assertSame($expected, $this->smtpTimeout($env === null ? [] : ['MAIL_TIMEOUT' => $env]));
    }
}
