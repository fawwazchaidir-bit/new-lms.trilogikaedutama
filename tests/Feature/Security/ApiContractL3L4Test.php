<?php

namespace Tests\Feature\Security;

use App\Models\Enrollment;
use App\Models\User;
use App\Notifications\NewEnrollmentNotification;
use App\Notifications\QueuedResetPassword;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\TestCase;

/**
 * Kontrak API server-to-server untuk website utama (L-3 enroll/reset-password, L-4 daftar kursus):
 * is_new_user selalu ada, tidak pernah ada password/credentials, idempoten, galat berbahasa Indonesia,
 * respons tidak menunggu SMTP, 429 dengan retry_after, dan GET /courses selalu memuat id + title.
 */
class ApiContractL3L4Test extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const KEY = 'kunci-kontrak';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.lms.api_key' => self::KEY,
            'services.api_reset_mail.mode' => 'after_response',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function postApi(string $uri, array $data, ?string $key = self::KEY)
    {
        return $this->postJson($uri, $data, $key === null ? [] : ['X-API-KEY' => $key]);
    }

    private function getApi(string $uri)
    {
        return $this->getJson($uri, ['X-API-KEY' => self::KEY]);
    }

    /** Semua kunci (rekursif) sebuah array hasil json_decode. */
    private function allKeys(mixed $data): array
    {
        $keys = [];
        if (is_array($data)) {
            foreach ($data as $key => $value) {
                $keys[] = is_string($key) ? strtolower($key) : $key;
                $keys = array_merge($keys, $this->allKeys($value));
            }
        }

        return $keys;
    }

    private function assertNoSecrets($response, ?User $user = null): void
    {
        $body = $response->getContent();
        $keys = $this->allKeys(json_decode($body, true));

        foreach (['password', 'credentials', 'new_password', 'temp_password', 'temporary_password', 'token', 'secret'] as $forbidden) {
            $this->assertNotContains($forbidden, $keys, "Respons tidak boleh memuat kunci '{$forbidden}'.");
        }

        if ($user) {
            $this->assertStringNotContainsString($user->fresh()->password, $body, 'Hash password tidak boleh ada di respons.');
        }
    }

    // ------------------------------------------------------------------ L-3: is_new_user

    public function test_enroll_new_user_returns_is_new_user_true_as_a_boolean_in_data_and_top_level(): void
    {
        Notification::fake();
        $course = $this->makeCourse();

        $response = $this->postApi('/api/v1/enroll', ['name' => 'Peserta Baru', 'email' => 'baru@example.test', 'course_id' => $course->id])
            ->assertOk();

        $json = $response->json();
        $this->assertTrue($json['success']);
        $this->assertSame(true, $json['data']['is_new_user']);      // $result['data']['is_new_user'] di web utama
        $this->assertSame(true, $json['is_new_user']);              // kompatibel dengan klien lama
        $this->assertSame(true, $json['data']['enrolled']);
        $this->assertSame('baru@example.test', $json['data']['user']['email']);
        $this->assertSame(['id', 'name', 'email'], array_keys($json['data']['user']));
        $this->assertNoSecrets($response, User::where('email', 'baru@example.test')->first());
    }

    public function test_enroll_existing_user_returns_is_new_user_false_as_a_boolean(): void
    {
        Notification::fake();
        $user = $this->makeUser('student');
        $course = $this->makeCourse();

        $response = $this->postApi('/api/v1/enroll', ['name' => $user->name, 'email' => $user->email, 'course_id' => $course->id])
            ->assertOk();

        $this->assertSame(false, $response->json('data.is_new_user'));
        $this->assertSame(false, $response->json('is_new_user'));
        $this->assertNoSecrets($response, $user);
    }

    // ------------------------------------------------------------------ L-3: tidak pernah ada password/credentials

    public function test_no_response_ever_contains_a_password_or_credentials(): void
    {
        Notification::fake();
        $course = $this->makeCourse();
        $existing = $this->makeUser('student');

        $responses = [
            $this->postApi('/api/v1/enroll', ['name' => 'A', 'email' => 'a@example.test', 'course_id' => $course->id]),            // user baru
            $this->postApi('/api/v1/enroll', ['name' => 'A', 'email' => 'a@example.test', 'course_id' => $course->id]),            // panggilan ulang
            $this->postApi('/api/v1/enroll', ['name' => $existing->name, 'email' => $existing->email, 'course_id' => $course->id]), // user lama
            $this->postApi('/api/v1/reset-password', ['email' => $existing->email]),                                                // reset 200
            $this->postApi('/api/v1/reset-password', ['email' => $existing->email]),                                                // reset 429
            $this->postApi('/api/v1/reset-password', ['email' => 'tidak-ada@example.test']),                                        // 422
            $this->postApi('/api/v1/enroll', ['email' => 'x'], self::KEY),                                                          // 422 validasi
            $this->postApi('/api/v1/enroll', ['name' => 'A', 'email' => 'a@example.test', 'course_id' => 1], null),                 // 401
        ];

        $this->assertSame([200, 200, 200, 200, 429, 422, 422, 401], array_map(fn ($r) => $r->getStatusCode(), $responses));

        foreach ($responses as $response) {
            $this->assertNoSecrets($response);
        }
    }

    public function test_the_notifications_never_carry_a_generated_password_only_a_reset_token(): void
    {
        Notification::fake();
        $course = $this->makeCourse();

        $this->postApi('/api/v1/enroll', ['name' => 'Peserta', 'email' => 'peserta@example.test', 'course_id' => $course->id])->assertOk();

        $user = User::where('email', 'peserta@example.test')->firstOrFail();
        Notification::assertSentTo($user, QueuedResetPassword::class);
        $this->assertGreaterThanOrEqual(60, strlen($user->password), 'password tersimpan sebagai hash, bukan teks');
        $this->assertStringStartsWith('$2y$', $user->password);
    }

    // ------------------------------------------------------------------ L-3: idempoten

    public function test_the_same_email_and_course_is_idempotent_one_enrollment_one_email_of_each_kind(): void
    {
        Notification::fake();
        $course = $this->makeCourse();
        $payload = ['name' => 'Peserta', 'email' => 'peserta@example.test', 'course_id' => $course->id];

        $first = $this->postApi('/api/v1/enroll', $payload)->assertOk();
        $second = $this->postApi('/api/v1/enroll', $payload)->assertOk();
        $third = $this->postApi('/api/v1/enroll', $payload)->assertOk();

        $user = User::where('email', 'peserta@example.test')->firstOrFail();
        $this->assertSame(1, User::where('email', 'peserta@example.test')->count());
        $this->assertSame(1, Enrollment::where('user_id', $user->id)->where('course_id', $course->id)->count());
        Notification::assertSentToTimes($user, NewEnrollmentNotification::class, 1);
        Notification::assertSentToTimes($user, QueuedResetPassword::class, 1);

        $this->assertTrue($first->json('data.is_new_user'));
        $this->assertFalse($second->json('data.is_new_user'));
        $this->assertFalse($third->json('data.is_new_user'));
        $this->assertSame($first->json('data.user.id'), $second->json('data.user.id'));
    }

    public function test_a_concurrent_reactivation_of_a_cancelled_enrollment_mails_only_once(): void
    {
        Notification::fake();
        $user = $this->makeUser('student');
        $course = $this->makeCourse();
        $enrollment = $this->enroll($user, $course, 'cancelled');

        // Simulasi balapan: tepat setelah request ini membaca baris 'cancelled', request lain sudah mengaktifkannya.
        $raced = false;
        Enrollment::retrieved(function ($model) use (&$raced, $enrollment) {
            if (! $raced && $model->id === $enrollment->id) {
                $raced = true;
                DB::table('enrollments')->where('id', $enrollment->id)->update(['status' => 'active']);
            }
        });

        $this->postApi('/api/v1/enroll', ['name' => $user->name, 'email' => $user->email, 'course_id' => $course->id])->assertOk();

        $this->assertTrue($raced);
        $this->assertSame('active', $enrollment->fresh()->status);
        Notification::assertNotSentTo($user, NewEnrollmentNotification::class); // pemenang balapan yang mengirim, bukan request ini
    }

    public function test_reactivating_a_cancelled_enrollment_normally_mails_once(): void
    {
        Notification::fake();
        $user = $this->makeUser('student');
        $course = $this->makeCourse();
        $enrollment = $this->enroll($user, $course, 'cancelled');

        $this->postApi('/api/v1/enroll', ['name' => $user->name, 'email' => $user->email, 'course_id' => $course->id])->assertOk();
        $this->postApi('/api/v1/enroll', ['name' => $user->name, 'email' => $user->email, 'course_id' => $course->id])->assertOk();

        $this->assertSame('active', $enrollment->fresh()->status);
        Notification::assertSentToTimes($user, NewEnrollmentNotification::class, 1);
    }

    public function test_email_case_differences_do_not_create_a_second_user(): void
    {
        Notification::fake();
        $course = $this->makeCourse();

        $this->postApi('/api/v1/enroll', ['name' => 'P', 'email' => 'Peserta@Example.test', 'course_id' => $course->id])->assertOk();
        $second = $this->postApi('/api/v1/enroll', ['name' => 'P', 'email' => 'peserta@example.test', 'course_id' => $course->id])->assertOk();

        $this->assertSame(1, User::count() - User::whereHas('roles', fn ($q) => $q->where('name', 'instructor'))->count());
        $this->assertFalse($second->json('data.is_new_user'));
    }

    // ------------------------------------------------------------------ L-3: pesan galat berbahasa Indonesia

    public static function invalidEnrollRequests(): array
    {
        return [
            'tanpa nama' => [['email' => 'a@example.test', 'course_id' => 'COURSE'], 'Nama wajib diisi.'],
            'tanpa email' => [['name' => 'A', 'course_id' => 'COURSE'], 'Email wajib diisi.'],
            'email salah format' => [['name' => 'A', 'email' => 'bukan-email', 'course_id' => 'COURSE'], 'Format Email tidak valid.'],
            'tanpa kursus' => [['name' => 'A', 'email' => 'a@example.test'], 'Kursus wajib diisi.'],
            'kursus tidak ada' => [['name' => 'A', 'email' => 'a@example.test', 'course_id' => 999999], 'Kursus tidak ditemukan di LMS.'],
            'nama terlalu panjang' => [['name' => str_repeat('a', 300), 'email' => 'a@example.test', 'course_id' => 'COURSE'], 'Nama maksimal 255 karakter.'],
        ];
    }

    #[DataProvider('invalidEnrollRequests')]
    public function test_enroll_validation_errors_are_indonesian_with_a_stable_shape(array $payload, string $expected): void
    {
        $course = $this->makeCourse();
        $payload = array_map(fn ($v) => $v === 'COURSE' ? $course->id : $v, $payload);

        $response = $this->postApi('/api/v1/enroll', $payload)->assertStatus(422);

        $this->assertFalse($response->json('success'));
        $this->assertSame($expected, $response->json('message'));
        $this->assertIsArray($response->json('errors'));
        $this->assertDoesNotMatchRegularExpression('/\b(The|field|required|invalid|selected)\b/', $response->getContent());
    }

    public function test_reset_password_unknown_email_and_bad_format_are_indonesian(): void
    {
        $this->postApi('/api/v1/reset-password', ['email' => 'tidak-ada@example.test'])
            ->assertStatus(422)->assertJson(['success' => false, 'message' => 'Email tidak terdaftar di LMS.']);
        $this->postApi('/api/v1/reset-password', ['email' => 'bukan-email'])
            ->assertStatus(422)->assertJson(['success' => false, 'message' => 'Format Email tidak valid.']);
        $this->postApi('/api/v1/reset-password', [])
            ->assertStatus(422)->assertJson(['success' => false, 'message' => 'Email wajib diisi.']);
    }

    public function test_missing_or_wrong_api_key_is_401_in_indonesian_for_every_endpoint(): void
    {
        foreach ([['post', '/api/v1/enroll'], ['post', '/api/v1/reset-password'], ['get', '/api/v1/courses'], ['get', '/api/v1/courses/1']] as [$method, $uri]) {
            foreach ([[], ['X-API-KEY' => 'salah']] as $headers) {
                $response = $this->json($method, $uri, [], $headers)->assertStatus(401);
                $this->assertFalse($response->json('success'));
                $this->assertSame('Tidak diizinkan. API key tidak valid atau tidak ada.', $response->json('message'));
            }
        }
    }

    public function test_course_not_found_is_indonesian(): void
    {
        $this->getApi('/api/v1/courses/999999')
            ->assertStatus(404)
            ->assertJson(['success' => false, 'message' => 'Kursus tidak ditemukan.']);
    }

    public function test_a_database_failure_is_500_in_indonesian_and_the_log_carries_no_sql_bindings(): void
    {
        Notification::fake();
        Log::spy();
        $course = $this->makeCourse();
        User::creating(function () {
            throw new QueryException('mysql', 'insert into `users` (`email`, `password`) values (?, ?)', ['rahasia@example.test', '$2y$12$hashyangtidakbolehbocor'], new \PDOException('SQLSTATE[HY000]: gangguan basis data'));
        });

        $response = $this->postApi('/api/v1/enroll', ['name' => 'Peserta', 'email' => 'rahasia@example.test', 'course_id' => $course->id])->assertStatus(500);

        $this->assertSame('Pendaftaran ke LMS gagal diproses. Silakan coba lagi.', $response->json('message'));
        $this->assertNoSecrets($response);
        Log::shouldHaveReceived('error')->withArgs(function ($message, $context = []) {
            $logged = $message.json_encode($context);

            return str_contains($logged, 'gangguan basis data')
                && ! str_contains($logged, 'hashyangtidakbolehbocor')
                && ! str_contains($logged, 'rahasia@example.test');
        })->once();
    }

    // ------------------------------------------------------------------ L-3: respons tidak menunggu email (< 5 detik)

    /** Transport SMTP palsu yang butuh 6 detik per email, lebih lama dari batas 5 detik. */
    private function useSlowMailer(): void
    {
        Mail::extend('lambat', fn () => new class extends AbstractTransport {
            protected function doSend(SentMessage $message): void
            {
                sleep(6);
            }

            public function __toString(): string
            {
                return 'lambat://';
            }
        });
        config(['mail.default' => 'lambat', 'mail.mailers.lambat' => ['transport' => 'lambat']]);
    }

    public function test_enroll_responds_in_under_five_seconds_even_when_every_email_takes_six(): void
    {
        $this->useSlowMailer();
        $deferred = $this->holdDeferred(); // callback "setelah respons" ditahan: yang diukur hanya respons itu sendiri
        $course = $this->makeCourse();

        $started = microtime(true);
        $this->postApi('/api/v1/enroll', ['name' => 'Peserta', 'email' => 'peserta@example.test', 'course_id' => $course->id])->assertOk();
        $elapsed = microtime(true) - $started;

        $this->assertLessThan(5.0, $elapsed, 'Respons tidak boleh menunggu SMTP.');
        // Email pendaftaran + tautan atur-password, dua-duanya dijadwalkan setelah respons dan tetap dikirim (always).
        $this->assertCount(2, $deferred->held);
        foreach ($deferred->held as $callback) {
            $this->assertTrue($callback->always);
        }
    }

    public function test_reset_password_responds_in_under_five_seconds_even_when_smtp_takes_six(): void
    {
        $this->useSlowMailer();
        $deferred = $this->holdDeferred();
        $user = $this->makeUser('student');

        $started = microtime(true);
        $this->postApi('/api/v1/reset-password', ['email' => $user->email])->assertOk();

        $this->assertLessThan(5.0, microtime(true) - $started);
        $this->assertCount(1, $deferred->held);
    }

    public function test_queue_mode_also_responds_fast_and_sends_nothing_inside_the_request(): void
    {
        config(['services.api_reset_mail.mode' => 'queue']);
        $this->useSlowMailer();
        Queue::fake();
        $course = $this->makeCourse();

        $started = microtime(true);
        $this->postApi('/api/v1/enroll', ['name' => 'Peserta', 'email' => 'peserta@example.test', 'course_id' => $course->id])->assertOk();

        $this->assertLessThan(5.0, microtime(true) - $started);

        // NewEnrollmentNotification dipecah per kanal (mail + database), QueuedResetPassword hanya mail.
        $jobs = Queue::pushed(SendQueuedNotifications::class)->map(fn ($job) => $job->notification::class.':'.implode(',', $job->channels))->sort()->values()->all();
        $this->assertSame([
            NewEnrollmentNotification::class.':database',
            NewEnrollmentNotification::class.':mail',
            QueuedResetPassword::class.':mail',
        ], $jobs);
    }

    public function test_emails_are_actually_delivered_after_the_response(): void
    {
        Notification::fake();
        $course = $this->makeCourse();

        $this->postApi('/api/v1/enroll', ['name' => 'Peserta', 'email' => 'peserta@example.test', 'course_id' => $course->id])->assertOk();

        $user = User::where('email', 'peserta@example.test')->firstOrFail();
        Notification::assertSentToTimes($user, NewEnrollmentNotification::class, 1);
        Notification::assertSentToTimes($user, QueuedResetPassword::class, 1);
    }

    // ------------------------------------------------------------------ L-3: reset-password 429 + retry_after

    public function test_reset_password_200_has_no_credentials_and_429_has_retry_after(): void
    {
        Notification::fake();
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 10, 0, 0));
        $user = $this->makeUser('student');

        $first = $this->postApi('/api/v1/reset-password', ['email' => $user->email])->assertOk();
        $this->assertSame(['success', 'message'], array_keys($first->json()));
        $this->assertTrue($first->json('success'));

        Carbon::setTestNow(now()->addSeconds(20));
        $second = $this->postApi('/api/v1/reset-password', ['email' => $user->email])->assertStatus(429);

        $this->assertFalse($second->json('success'));
        $this->assertSame(40, $second->json('retry_after'), 'throttle 60 dtk dikurangi 20 dtk yang sudah lewat');
        $this->assertSame('40', $second->headers->get('Retry-After'));
        $this->assertStringContainsString('40 detik', $second->json('message'));

        // Setelah retry_after lewat, permintaan berikutnya diterima lagi.
        Carbon::setTestNow(now()->addSeconds(41));
        $this->postApi('/api/v1/reset-password', ['email' => $user->email])->assertOk();
        Notification::assertSentToTimes($user, QueuedResetPassword::class, 2);
    }

    public function test_retry_after_is_between_one_and_the_throttle_window(): void
    {
        Notification::fake();
        $user = $this->makeUser('student');

        $this->postApi('/api/v1/reset-password', ['email' => $user->email])->assertOk();
        $retry = $this->postApi('/api/v1/reset-password', ['email' => $user->email])->assertStatus(429)->json('retry_after');

        $this->assertIsInt($retry);
        $this->assertGreaterThanOrEqual(1, $retry);
        $this->assertLessThanOrEqual(60, $retry);
    }

    // ------------------------------------------------------------------ L-4: GET /courses

    public function test_courses_list_always_has_id_and_title_in_every_item(): void
    {
        $withCategory = $this->makeCourse(null, ['title' => 'Kursus A', 'price' => '150000.00']);
        $noCategory = $this->makeCourse(null, ['title' => 'Kursus B', 'description' => null, 'thumbnail' => null, 'category_id' => null]);
        $this->makeCourse(null, ['title' => 'Draf Tidak Tampil', 'status' => 'draft']);

        $response = $this->getApi('/api/v1/courses')->assertOk();

        $items = $response->json('data');
        $this->assertTrue($response->json('success'));
        $this->assertCount(2, $items);
        foreach ($items as $item) {
            $this->assertArrayHasKey('id', $item);
            $this->assertArrayHasKey('title', $item);
            $this->assertIsInt($item['id']);
            $this->assertIsString($item['title']);
            $this->assertNotSame('', $item['title']);
        }
        $this->assertEqualsCanonicalizing([$withCategory->id, $noCategory->id], array_column($items, 'id'));
        $this->assertEqualsCanonicalizing(['Kursus A', 'Kursus B'], array_column($items, 'title'));
    }

    public function test_courses_list_is_an_empty_list_not_an_error_when_nothing_is_published(): void
    {
        $this->makeCourse(null, ['status' => 'draft']);

        $this->getApi('/api/v1/courses')->assertOk()->assertExactJson(['success' => true, 'data' => []]);
    }

    public function test_course_detail_keeps_id_and_title(): void
    {
        $course = $this->makeCourse(null, ['title' => 'Kursus Detail']);

        $this->getApi('/api/v1/courses/'.$course->id)->assertOk()
            ->assertJsonPath('data.id', $course->id)
            ->assertJsonPath('data.title', 'Kursus Detail');
    }
}
