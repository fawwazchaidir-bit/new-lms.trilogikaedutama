<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Notifications\NewEnrollmentNotification;
use App\Notifications\QueuedResetPassword;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Email tautan reset/atur-password dari API server-to-server diantrekan, bukan dikirim di dalam request:
 * web utama hanya menunggu 15 detik, dan SMTP yang lambat tidak boleh membuat enroll/reset terlihat gagal.
 */
class ApiResetPasswordQueueTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const KEY = 'kunci-uji';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.lms.api_key' => self::KEY]);
    }

    private function postApi(string $uri, array $data)
    {
        return $this->postJson($uri, $data, ['X-API-KEY' => self::KEY]);
    }

    private function queuedResetJobs(): \Illuminate\Support\Collection
    {
        return Queue::pushed(SendQueuedNotifications::class)
            ->filter(fn (SendQueuedNotifications $job) => $job->notification instanceof QueuedResetPassword);
    }

    public function test_notification_is_a_queued_subclass_of_the_standard_reset_password_mail(): void
    {
        $notification = new QueuedResetPassword('token-uji');

        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertInstanceOf(ResetPassword::class, $notification); // isi email sama dengan bawaan Laravel
        $this->assertSame(3, $notification->tries);
    }

    public function test_reset_password_api_queues_the_email_instead_of_sending_it_in_the_request(): void
    {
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
        Mail::assertNothingSent(); // tidak ada pengiriman SMTP di dalam request

        // Token yang diantrekan adalah token yang tersimpan (hash di password_reset_tokens), dan password tidak berubah.
        $this->assertTrue(Password::tokenExists($user, $job->notification->token));
        $this->assertSame($passwordBefore, $user->fresh()->password);
    }

    public function test_a_second_request_within_the_throttle_window_is_429_and_queues_nothing_more(): void
    {
        Queue::fake();
        $user = $this->makeUser('student');

        $this->postApi('/api/v1/reset-password', ['email' => $user->email])->assertOk();
        $this->postApi('/api/v1/reset-password', ['email' => $user->email])
            ->assertStatus(429)
            ->assertJson(['success' => false]);

        $this->assertCount(1, $this->queuedResetJobs());
    }

    public function test_unknown_email_is_still_a_validation_error_and_queues_nothing(): void
    {
        Queue::fake();

        $this->postApi('/api/v1/reset-password', ['email' => 'tidak-ada@example.test'])->assertStatus(422);

        Queue::assertNothingPushed();
    }

    public function test_enrolling_a_new_user_queues_both_the_enrollment_and_the_set_password_emails(): void
    {
        Queue::fake();
        Mail::fake();
        $course = $this->makeCourse();

        $this->postApi('/api/v1/enroll', ['name' => 'Peserta Baru', 'email' => 'baru@example.test', 'course_id' => $course->id])
            ->assertOk()
            ->assertJson(['success' => true, 'is_new_user' => true, 'enrolled' => true]);

        $user = User::where('email', 'baru@example.test')->firstOrFail();
        $this->assertCount(1, $this->queuedResetJobs());
        Queue::assertPushed(SendQueuedNotifications::class, fn ($job) => $job->notification instanceof NewEnrollmentNotification);
        $this->assertTrue($user->enrollments()->where('course_id', $course->id)->exists());
        Mail::assertNothingSent();
    }

    public function test_existing_user_enrollment_does_not_queue_a_reset_link(): void
    {
        Queue::fake();
        $user = $this->makeUser('student');
        $course = $this->makeCourse();

        $this->postApi('/api/v1/enroll', ['name' => $user->name, 'email' => $user->email, 'course_id' => $course->id])
            ->assertOk()
            ->assertJson(['is_new_user' => false]);

        $this->assertCount(0, $this->queuedResetJobs());
    }

    public function test_worker_delivers_a_working_reset_link_end_to_end(): void
    {
        // Antrean database sungguhan + transport email "array": request hanya menaruh job, worker yang mengirim.
        config(['queue.default' => 'database', 'mail.default' => 'array']);
        $user = $this->makeUser('student');

        $this->postApi('/api/v1/reset-password', ['email' => $user->email])->assertOk();

        $transport = fn () => app('mail.manager')->mailer('array')->getSymfonyTransport();
        $this->assertSame(1, DB::table('jobs')->count(), 'Job harus menunggu di antrean.');
        $this->assertCount(0, $transport()->messages(), 'Email tidak boleh terkirim sebelum worker jalan.');

        Artisan::call('queue:work', ['connection' => 'database', '--once' => true]);

        $this->assertSame(0, DB::table('jobs')->count());
        $messages = $transport()->messages();
        $this->assertCount(1, $messages);

        // Email multipart berkode quoted-printable: decode dulu sebelum mencari tautan.
        $body = quoted_printable_decode($messages[0]->toString());
        $this->assertStringContainsString($user->email, $body);
        $this->assertSame(1, preg_match('#/reset-password/([A-Za-z0-9]+)\?email='.preg_quote(urlencode($user->email), '#').'#', $body, $m), 'Tautan reset tidak ada di email.');
        $this->assertTrue(Password::tokenExists($user, $m[1]), 'Token di tautan harus cocok dengan token tersimpan.');
    }

    public function test_smtp_socket_timeout_is_bounded_by_default(): void
    {
        $this->assertSame(10, config('mail.mailers.smtp.timeout'));
    }
}
