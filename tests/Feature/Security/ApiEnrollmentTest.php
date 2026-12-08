<?php

namespace Tests\Feature\Security;

use App\Models\Enrollment;
use App\Models\User;
use App\Notifications\NewEnrollmentNotification;
use App\Notifications\QueuedResetPassword;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/**
 * Paket B5 (M10): API enroll/reset password mengirim tautan atur-password, bukan mengganti
 * password diam-diam, dan tidak membocorkan pesan exception.
 */
class ApiEnrollmentTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const KEY = 'kunci-uji';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.lms.api_key' => self::KEY]);
        Notification::fake();
    }

    private function postApi(string $uri, array $data, bool $withKey = true)
    {
        return $this->postJson($uri, $data, $withKey ? ['X-API-KEY' => self::KEY] : []);
    }

    // ------------------------------------------------------------------ reset-password

    public function test_reset_password_sends_link_and_does_not_change_password(): void
    {
        $user = $this->makeUser('student');
        $before = $user->password;

        $this->postApi('/api/v1/reset-password', ['email' => $user->email])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertSame($before, $user->fresh()->password);
        Notification::assertSentTo($user, QueuedResetPassword::class, function (QueuedResetPassword $n) use ($user) {
            // Tautan mengarah ke halaman reset aplikasi dan memuat email penerima.
            $url = $n->toMail($user)->actionUrl;

            return str_contains($url, '/reset-password/') && str_contains($url, urlencode($user->email));
        });
    }

    public function test_reset_password_never_touches_admin_password(): void
    {
        $admin = $this->makeUser('admin');
        $admin->update(['password' => Hash::make('password-admin-asli')]);
        $before = $admin->fresh()->password;

        $this->postApi('/api/v1/reset-password', ['email' => $admin->email])->assertOk();

        $this->assertSame($before, $admin->fresh()->password);
        $this->assertTrue(Hash::check('password-admin-asli', $admin->fresh()->password));
    }

    public function test_reset_password_requires_api_key(): void
    {
        $user = $this->makeUser('student');

        $this->postApi('/api/v1/reset-password', ['email' => $user->email], false)->assertStatus(401);
        Notification::assertNothingSent();
    }

    public function test_reset_password_unknown_email_is_422(): void
    {
        $this->postApi('/api/v1/reset-password', ['email' => 'tidak-ada@example.test'])->assertStatus(422);
        Notification::assertNothingSent();
    }

    public function test_reset_password_is_throttled_on_repeat(): void
    {
        $user = $this->makeUser('student');

        $this->postApi('/api/v1/reset-password', ['email' => $user->email])->assertOk();
        $this->postApi('/api/v1/reset-password', ['email' => $user->email])
            ->assertStatus(429)
            ->assertJson(['success' => false]);

        Notification::assertSentToTimes($user, QueuedResetPassword::class, 1);
    }

    public function test_reset_password_failure_returns_generic_500(): void
    {
        $user = $this->makeUser('student');
        Log::spy();
        Password::shouldReceive('sendResetLink')->andThrow(new \RuntimeException('rahasia-mail-xyz'));

        $response = $this->postApi('/api/v1/reset-password', ['email' => $user->email]);

        $response->assertStatus(500)->assertJson(['success' => false, 'message' => 'Gagal membuat tautan atur password. Silakan coba lagi.']);
        $this->assertStringNotContainsString('rahasia-mail-xyz', $response->getContent());
        Log::shouldHaveReceived('error')->once();
    }

    // ------------------------------------------------------------------ enroll

    public function test_enroll_new_email_creates_user_enrollment_and_sends_set_password_link(): void
    {
        $course = $this->makeCourse();
        $this->seedRoles();

        $response = $this->postApi('/api/v1/enroll', [
            'name' => 'Pembeli Baru', 'email' => 'baru@example.test', 'course_id' => $course->id,
        ]);

        $response->assertOk()->assertJson(['success' => true, 'is_new_user' => true, 'enrolled' => true]);
        $this->assertStringNotContainsStringIgnoringCase('kredensial', $response->json('message'));
        $this->assertStringContainsString('tautan atur password akan dikirim lewat email', $response->json('message'));

        $user = User::where('email', 'baru@example.test')->firstOrFail();
        $this->assertTrue($user->hasRole('student'));
        $this->assertSame('active', Enrollment::where('user_id', $user->id)->where('course_id', $course->id)->value('status'));

        Notification::assertSentTo($user, QueuedResetPassword::class);
        Notification::assertSentToTimes($user, NewEnrollmentNotification::class, 1);
    }

    public function test_enroll_response_never_contains_a_password(): void
    {
        $course = $this->makeCourse();
        $this->seedRoles();

        $content = $this->postApi('/api/v1/enroll', [
            'name' => 'Pembeli Baru', 'email' => 'baru@example.test', 'course_id' => $course->id,
        ])->getContent();

        $this->assertStringNotContainsStringIgnoringCase('password":', $content);
        $this->assertStringNotContainsStringIgnoringCase('kredensial', $content);
    }

    public function test_enroll_existing_email_does_not_send_reset_link(): void
    {
        $course = $this->makeCourse();
        $user = $this->makeUser('student');

        $this->postApi('/api/v1/enroll', [
            'name' => $user->name, 'email' => $user->email, 'course_id' => $course->id,
        ])->assertOk()->assertJson(['is_new_user' => false]);

        // NotificationFake mencocokkan kelas persis: periksa kelas turunan DAN bawaan Laravel.
        Notification::assertNotSentTo($user, QueuedResetPassword::class);
        Notification::assertNotSentTo($user, ResetPassword::class);
        $this->assertTrue(Enrollment::where('user_id', $user->id)->where('course_id', $course->id)->exists());
    }

    public function test_enroll_twice_keeps_single_enrollment_and_notifies_once(): void
    {
        $course = $this->makeCourse();
        $this->seedRoles();
        $payload = ['name' => 'Pembeli Baru', 'email' => 'baru@example.test', 'course_id' => $course->id];

        $this->postApi('/api/v1/enroll', $payload)->assertOk();
        $this->postApi('/api/v1/enroll', $payload)->assertOk()->assertJson(['is_new_user' => false]);

        $user = User::where('email', 'baru@example.test')->firstOrFail();
        $this->assertSame(1, Enrollment::where('user_id', $user->id)->count());
        Notification::assertSentToTimes($user, NewEnrollmentNotification::class, 1);
        Notification::assertSentToTimes($user, QueuedResetPassword::class, 1);
    }

    public function test_enroll_reactivates_cancelled_enrollment(): void
    {
        $course = $this->makeCourse();
        $user = $this->makeUser('student');
        $this->enroll($user, $course, 'cancelled');

        $this->postApi('/api/v1/enroll', ['name' => $user->name, 'email' => $user->email, 'course_id' => $course->id])->assertOk();

        $this->assertSame('active', Enrollment::where('user_id', $user->id)->value('status'));
        $this->assertSame(1, Enrollment::where('user_id', $user->id)->count());
        Notification::assertSentToTimes($user, NewEnrollmentNotification::class, 1);
    }

    public function test_enroll_requires_api_key(): void
    {
        $course = $this->makeCourse();

        $this->postApi('/api/v1/enroll', ['name' => 'X', 'email' => 'x@example.test', 'course_id' => $course->id], false)
            ->assertStatus(401);

        $this->assertDatabaseMissing('users', ['email' => 'x@example.test']);
    }

    public function test_mail_failure_does_not_fail_enrollment(): void
    {
        $course = $this->makeCourse();
        $this->seedRoles();
        Log::spy();
        Password::shouldReceive('sendResetLink')->andThrow(new \RuntimeException('smtp-down'));

        $this->postApi('/api/v1/enroll', [
            'name' => 'Pembeli Baru', 'email' => 'baru@example.test', 'course_id' => $course->id,
        ])->assertOk()->assertJson(['success' => true]);

        $user = User::where('email', 'baru@example.test')->firstOrFail();
        $this->assertTrue(Enrollment::where('user_id', $user->id)->where('course_id', $course->id)->exists());
        Log::shouldHaveReceived('error')->withArgs(fn ($msg) => str_contains($msg, 'tautan atur-password'))->once();
    }

    public function test_enroll_internal_error_returns_generic_500_and_rolls_back(): void
    {
        $course = $this->makeCourse();
        $this->seedRoles();
        User::creating(fn () => throw new \RuntimeException('rahasia-db-xyz'));

        $response = $this->postApi('/api/v1/enroll', [
            'name' => 'Pembeli Baru', 'email' => 'baru@example.test', 'course_id' => $course->id,
        ]);

        $response->assertStatus(500)->assertJson(['success' => false, 'message' => 'Pendaftaran ke LMS gagal diproses. Silakan coba lagi.']);
        $this->assertStringNotContainsString('rahasia-db-xyz', $response->getContent());
        $this->assertDatabaseMissing('users', ['email' => 'baru@example.test']);
        Notification::assertNothingSent();
    }

    /**
     * Keterbatasan: tes memakai satu koneksi, jadi TIDAK bisa mereproduksi masalah snapshot
     * REPEATABLE READ yang menjadi alasan pembacaan terkunci (sharedLock) di controller; itu diuji dengan
     * dua koneksi nyata di EnrollmentSnapshotRaceTest. Yang diuji di sini adalah jalur
     * tangkap-lalu-pakai-user-yang-sudah-ada.
     */
    public function test_enroll_survives_concurrent_creation_of_same_email(): void
    {
        $course = $this->makeCourse();
        $this->seedRoles();
        $fired = false;

        // Tiru "request lain": tepat sebelum INSERT milik request ini, baris dengan email yang sama muncul.
        User::creating(function () use (&$fired) {
            if ($fired) {
                return;
            }
            $fired = true;

            DB::table('users')->insert([
                'name' => 'Dibuat Request Lain',
                'email' => 'balapan@example.test',
                'password' => Hash::make('acak'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $response = $this->postApi('/api/v1/enroll', [
            'name' => 'Pembeli Balapan', 'email' => 'balapan@example.test', 'course_id' => $course->id,
        ]);

        $response->assertOk()->assertJson(['success' => true, 'enrolled' => true, 'is_new_user' => false]);
        $this->assertTrue($fired, 'listener penyisip harus berjalan');
        $this->assertSame(1, User::where('email', 'balapan@example.test')->count());

        $user = User::where('email', 'balapan@example.test')->firstOrFail();
        $this->assertTrue(Enrollment::where('user_id', $user->id)->where('course_id', $course->id)->exists());
        Notification::assertNotSentTo($user, QueuedResetPassword::class); // tautan dikirim oleh pemenang, bukan yang kalah
        Notification::assertNotSentTo($user, ResetPassword::class);
        Notification::assertSentToTimes($user, NewEnrollmentNotification::class, 1);
    }
}
