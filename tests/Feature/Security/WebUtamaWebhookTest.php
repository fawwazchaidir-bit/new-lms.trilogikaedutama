<?php

namespace Tests\Feature\Security;

use App\Models\Course;
use App\Observers\CourseObserver;
use App\Services\WebUtamaWebhook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Webhook kursus LMS -> web utama memakai HMAC-SHA256 dengan X-LMS-Timestamp (kontrak
 * docs/LMS-WEBHOOK-HMAC.md di repo web utama). Secret mentah dan secret bawaan tidak boleh ada lagi.
 */
class WebUtamaWebhookTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const URL = 'https://web.example.test/api/webhooks/lms/course-update';
    private const SECRET = 'rahasia-uji-0123456789abcdef';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.web_utama.webhook_url' => self::URL,
            'services.web_utama.webhook_secret' => self::SECRET,
        ]);

        // Tanpa jeda retry: tes tidak boleh tidur.
        $this->app->bind(WebUtamaWebhook::class, fn () => new WebUtamaWebhook([0, 0]));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * Salinan logika verifikasi di web utama (LmsWebhookController::hasValidSignature, tanpa cache anti-replay).
     * Bila kontrak di sana berubah, tes ini harus ikut diubah.
     */
    private function webUtamaAccepts(Request $request, string $secret = self::SECRET, int $tolerance = 300): bool
    {
        $timestamp = (string) ($request->header('X-LMS-Timestamp')[0] ?? '');
        $signature = (string) ($request->header('X-LMS-Signature')[0] ?? '');

        if ($secret === '' || $signature === '' || ! ctype_digit($timestamp)) {
            return false;
        }

        if (abs(time() - (int) $timestamp) > $tolerance) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $timestamp.'.'.$request->body(), $secret), strtolower($signature));
    }

    private function course(array $attributes = []): Course
    {
        return $this->makeCourse(null, $attributes)->load('category');
    }

    // ------------------------------------------------------------------ penandatanganan

    public function test_request_is_signed_exactly_as_web_utama_verifies_it(): void
    {
        Http::fake(['*' => Http::response(['message' => 'ok'], 200)]);
        $course = $this->course(['title' => 'Pemasaran “Digital” — Level 1 ✓ / Dasar']);

        $result = app(WebUtamaWebhook::class)->send('course.created', WebUtamaWebhook::coursePayload($course));

        $this->assertTrue($result->ok);
        $this->assertSame(1, $result->attempts);

        Http::assertSent(function (Request $request) use ($course) {
            $signature = $request->header('X-LMS-Signature')[0];
            $timestamp = $request->header('X-LMS-Timestamp')[0];
            $body = json_decode($request->body(), true);

            return $request->url() === self::URL
                && $request->method() === 'POST'
                && $this->webUtamaAccepts($request)
                // Bukan secret mentah (skema lama), melainkan hex HMAC-SHA256 (64 karakter).
                && $signature !== self::SECRET
                && preg_match('/^[0-9a-f]{64}$/', $signature) === 1
                && ctype_digit($timestamp)
                && str_contains($request->header('Content-Type')[0], 'application/json')
                && $body['event'] === 'course.created'
                && $body['course']['id'] === $course->id
                && $body['course']['title'] === $course->title
                && array_keys($body['course']) === ['id', 'title', 'slug', 'description', 'price', 'thumbnail', 'status', 'category_name'];
        });
    }

    public function test_signature_is_computed_over_the_raw_body_that_is_actually_sent(): void
    {
        Http::fake(['*' => Http::response([], 200)]);

        app(WebUtamaWebhook::class)->send('course.updated', ['id' => 7, 'title' => 'Kursus “Ä” 日本語 / x', 'price' => 150000, 'status' => 'published']);

        Http::assertSent(function (Request $request) {
            // Unicode dan "/" tidak boleh di-encode ulang setelah ditandatangani.
            return str_contains($request->body(), 'Kursus “Ä” 日本語 / x') && $this->webUtamaAccepts($request);
        });
    }

    public function test_wrong_secret_or_tampered_body_would_be_rejected_by_web_utama(): void
    {
        Http::fake(['*' => Http::response([], 200)]);

        app(WebUtamaWebhook::class)->send('course.updated', ['id' => 1, 'title' => 'A', 'status' => 'published']);

        Http::assertSent(function (Request $request) {
            $this->assertFalse($this->webUtamaAccepts($request, 'secret-lain'));
            $tampered = new Request(new \GuzzleHttp\Psr7\Request('POST', self::URL, [
                'X-LMS-Timestamp' => $request->header('X-LMS-Timestamp'),
                'X-LMS-Signature' => $request->header('X-LMS-Signature'),
            ], str_replace('"A"', '"B"', $request->body())));
            $this->assertFalse($this->webUtamaAccepts($tampered));

            return true;
        });
    }

    // ------------------------------------------------------------------ retry

    public function test_every_retry_is_signed_again_with_a_fresh_timestamp(): void
    {
        $calls = 0;
        Carbon::setTestNow(Carbon::createFromTimestamp(time()));

        Http::fake(function (Request $request) use (&$calls) {
            $calls++;
            // Waktu berjalan 20 dtk di antara percobaan, seperti retry yang tertunda.
            Carbon::setTestNow(now()->addSeconds(20));

            return $calls < 3 ? Http::response('busy', 503) : Http::response(['message' => 'ok'], 200);
        });

        $result = app(WebUtamaWebhook::class)->send('course.updated', ['id' => 1, 'title' => 'A', 'status' => 'published']);

        $this->assertTrue($result->ok);
        $this->assertSame(3, $result->attempts);

        $timestamps = [];
        $signatures = [];
        Http::assertSentCount(3);
        Http::assertSent(function (Request $request) use (&$timestamps, &$signatures) {
            $timestamps[] = (int) $request->header('X-LMS-Timestamp')[0];
            $signatures[] = $request->header('X-LMS-Signature')[0];

            return true;
        });

        $this->assertSame($timestamps, array_values(array_unique($timestamps)), 'Timestamp harus baru di tiap percobaan.');
        $this->assertSame($timestamps, [$timestamps[0], $timestamps[0] + 20, $timestamps[0] + 40]);
        $this->assertCount(3, array_unique($signatures), 'Signature harus berbeda di tiap percobaan.');
    }

    public function test_gives_up_after_the_last_attempt_with_a_clear_failure(): void
    {
        Http::fake(['*' => Http::response('down', 503)]);

        $result = app(WebUtamaWebhook::class)->send('course.updated', ['id' => 1, 'title' => 'A', 'status' => 'published']);

        $this->assertFalse($result->ok);
        $this->assertSame(503, $result->status);
        $this->assertSame(3, $result->attempts);
        Http::assertSentCount(3);
    }

    public function test_connection_failures_are_retried_and_reported_without_throwing(): void
    {
        Http::fake(function () {
            throw new ConnectionException('cURL error 28: timed out');
        });

        $result = app(WebUtamaWebhook::class)->send('course.updated', ['id' => 1, 'title' => 'A', 'status' => 'published']);

        $this->assertFalse($result->ok);
        $this->assertNull($result->status);
        $this->assertSame(3, $result->attempts);
        $this->assertStringContainsString('Tidak dapat tersambung', $result->message);
    }

    public function test_401_and_422_are_not_retried(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Unauthorized'], 401)]);
        $r401 = app(WebUtamaWebhook::class)->send('course.updated', ['id' => 1, 'title' => 'A', 'status' => 'published']);
        $this->assertFalse($r401->ok);
        $this->assertSame(1, $r401->attempts);
        $this->assertStringContainsString('WEB_UTAMA_WEBHOOK_SECRET', $r401->message);
        Http::assertSentCount(1);

        Http::fake(['*' => Http::response(['error' => 'x'], 422)]);
        $r422 = app(WebUtamaWebhook::class)->send('course.updated', ['id' => 1, 'title' => 'A', 'status' => 'published']);
        $this->assertFalse($r422->ok);
        $this->assertSame(1, $r422->attempts);
    }

    public function test_program_deleted_response_is_success_and_marked_ignored(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Program deleted, event ignored'], 200)]);

        $result = app(WebUtamaWebhook::class)->send('course.updated', ['id' => 1, 'title' => 'A', 'status' => 'published']);

        $this->assertTrue($result->ok);
        $this->assertTrue($result->ignored);
        Http::assertSentCount(1);
    }

    // ------------------------------------------------------------------ konfigurasi

    public function test_nothing_is_sent_without_a_secret_and_there_is_no_default_secret(): void
    {
        Http::fake();

        foreach ([null, ''] as $secret) {
            config(['services.web_utama.webhook_secret' => $secret]);

            $result = app(WebUtamaWebhook::class)->send('course.updated', ['id' => 1, 'title' => 'A', 'status' => 'published']);

            $this->assertFalse($result->ok);
            $this->assertSame(0, $result->attempts);
            $this->assertStringContainsString('WEB_UTAMA_WEBHOOK_SECRET', $result->message);
        }

        Http::assertNothingSent();
    }

    public function test_nothing_is_sent_without_a_url(): void
    {
        Http::fake();
        config(['services.web_utama.webhook_url' => '']);

        $result = app(WebUtamaWebhook::class)->send('course.updated', ['id' => 1, 'title' => 'A', 'status' => 'published']);

        $this->assertFalse($result->ok);
        $this->assertStringContainsString('WEB_UTAMA_WEBHOOK_URL', $result->message);
        Http::assertNothingSent();
    }

    public function test_invalid_utf8_in_course_data_fails_cleanly_instead_of_sending_garbage(): void
    {
        Http::fake();

        $result = app(WebUtamaWebhook::class)->send('course.updated', ['id' => 1, 'title' => "rusak \xB1\x31", 'status' => 'published']);

        $this->assertFalse($result->ok);
        $this->assertStringContainsString('JSON', $result->message);
        Http::assertNothingSent();
    }

    public function test_env_file_names_resolve_in_config_with_legacy_names_as_fallback(): void
    {
        // Proses PHP terpisah: .env milik pengembang tidak ikut terbaca.
        $load = function (array $env): array {
            $script = 'require getcwd()."/vendor/autoload.php"; echo json_encode((require getcwd()."/config/services.php")["web_utama"]);';
            $process = new \Symfony\Component\Process\Process([PHP_BINARY, '-r', $script], base_path(), $env + [
                // false = hapus dari environment turunan (Process menggabungkan environment induk, yang sudah memuat .env).
                'WEB_UTAMA_WEBHOOK_URL' => false, 'WEB_UTAMA_WEBHOOK_SECRET' => false,
                'MAIN_WEB_WEBHOOK_URL' => false, 'LMS_WEBHOOK_SECRET' => false,
            ]);
            $process->mustRun();

            return json_decode($process->getOutput(), true);
        };

        $this->assertSame(['webhook_url' => null, 'webhook_secret' => null], $load([]));

        // Nama lama tetap terbaca, jadi .env produksi yang sudah ada tidak perlu diubah.
        $this->assertSame(
            ['webhook_url' => 'https://lama.test/x', 'webhook_secret' => 'secret-lama'],
            $load(['MAIN_WEB_WEBHOOK_URL' => 'https://lama.test/x', 'LMS_WEBHOOK_SECRET' => 'secret-lama'])
        );

        // Nama baru menang bila keduanya ada; nama baru yang kosong jatuh ke nama lama.
        $this->assertSame(
            ['webhook_url' => 'https://baru.test/x', 'webhook_secret' => 'secret-baru'],
            $load([
                'WEB_UTAMA_WEBHOOK_URL' => 'https://baru.test/x', 'WEB_UTAMA_WEBHOOK_SECRET' => 'secret-baru',
                'MAIN_WEB_WEBHOOK_URL' => 'https://lama.test/x', 'LMS_WEBHOOK_SECRET' => 'secret-lama',
            ])
        );
        $this->assertSame(
            ['webhook_url' => 'https://lama.test/x', 'webhook_secret' => 'secret-lama'],
            $load(['WEB_UTAMA_WEBHOOK_URL' => '', 'WEB_UTAMA_WEBHOOK_SECRET' => '', 'MAIN_WEB_WEBHOOK_URL' => 'https://lama.test/x', 'LMS_WEBHOOK_SECRET' => 'secret-lama'])
        );
    }

    // ------------------------------------------------------------------ perintah sinkron & observer

    public function test_sync_command_sends_every_course_signed_and_succeeds(): void
    {
        Http::fake(['*' => Http::response(['message' => 'ok'], 200)]);
        $a = $this->course(['title' => 'Kursus A']);
        $b = $this->course(['title' => 'Kursus B']);

        $exit = Artisan::call('courses:sync-to-main');
        $output = Artisan::output();

        $this->assertSame(0, $exit, $output);
        $this->assertStringContainsString('Sync selesai: 2 diterima, 0 diabaikan, 0 gagal.', $output);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r) => $this->webUtamaAccepts($r) && json_decode($r->body(), true)['event'] === 'course.created');
        Http::assertSent(fn (Request $r) => json_decode($r->body(), true)['course']['id'] === $a->id);
        Http::assertSent(fn (Request $r) => json_decode($r->body(), true)['course']['id'] === $b->id);
    }

    public function test_sync_command_reports_ignored_and_failed_courses_and_exits_non_zero_on_failure(): void
    {
        Http::fake([
            '*' => Http::sequence()
                ->push(['message' => 'Program deleted, event ignored'], 200)
                ->push(['message' => 'Unauthorized'], 401),
        ]);
        $this->course(['title' => 'Kursus Dihapus di Web']);
        $this->course(['title' => 'Kursus Ditolak']);

        $exit = Artisan::call('courses:sync-to-main');
        $output = Artisan::output();

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('○ Kursus Dihapus di Web', $output);
        $this->assertStringContainsString('sudah dihapus di web utama', $output);
        $this->assertStringContainsString('✗ Kursus Ditolak: HTTP 401', $output);
        $this->assertStringContainsString('Sync selesai: 0 diterima, 1 diabaikan, 1 gagal.', $output);
    }

    public function test_sync_command_refuses_to_run_without_configuration(): void
    {
        Http::fake();
        config(['services.web_utama.webhook_secret' => null]);
        $this->course();

        $exit = Artisan::call('courses:sync-to-main');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('WEB_UTAMA_WEBHOOK_SECRET belum diisi', Artisan::output());
        Http::assertNothingSent();
    }

    public function test_course_observer_uses_the_signed_sender_when_registered(): void
    {
        Http::fake(['*' => Http::response(['message' => 'ok'], 200)]);
        $course = $this->course();

        (new CourseObserver())->updated($course);
        (new CourseObserver())->deleted($course);

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r) => $this->webUtamaAccepts($r) && json_decode($r->body(), true)['event'] === 'course.updated');
        Http::assertSent(fn (Request $r) => $this->webUtamaAccepts($r) && json_decode($r->body(), true)['event'] === 'course.deleted');
    }
}
