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
        $this->app->bind(WebUtamaWebhook::class, fn () => new WebUtamaWebhook([0, 0, 0]));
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

    public function test_signature_depends_on_secret_timestamp_and_body_and_is_never_the_raw_secret(): void
    {
        $sig = WebUtamaWebhook::signature('1700000000', '{"a":1}', 'rahasia');

        $this->assertSame(hash_hmac('sha256', '1700000000.{"a":1}', 'rahasia'), $sig);
        $this->assertSame(64, strlen($sig));
        $this->assertNotSame('rahasia', $sig);
        $this->assertNotSame($sig, WebUtamaWebhook::signature('1700000000', '{"a":1}', 'secret-lain'));
        $this->assertNotSame($sig, WebUtamaWebhook::signature('1700000000', '{"a":2}', 'rahasia'));
        $this->assertNotSame($sig, WebUtamaWebhook::signature('1700000001', '{"a":1}', 'rahasia'));
    }

    public function test_the_secret_itself_is_never_sent_in_any_header_or_the_body(): void
    {
        Http::fake(['*' => Http::response([], 200)]);

        app(WebUtamaWebhook::class)->send('course.updated', ['id' => 1, 'title' => 'A', 'status' => 'published']);

        Http::assertSent(function (Request $request) {
            foreach ($request->headers() as $values) {
                foreach ($values as $value) {
                    $this->assertStringNotContainsString(self::SECRET, (string) $value);
                }
            }
            $this->assertStringNotContainsString(self::SECRET, $request->body());

            return true;
        });
    }

    // ------------------------------------------------------------------ kontrak payload (L-2)

    public function test_course_payload_has_exactly_the_types_web_utama_requires(): void
    {
        $category = \App\Models\Category::factory()->create(['name' => 'Pemasaran Digital']);
        $course = $this->makeCourse(null, [
            'title' => 'Dasar Pemasaran', 'price' => '150000.00', 'status' => 'published',
            'description' => 'Belajar pemasaran', 'thumbnail' => 'thumbnails/a.jpg', 'category_id' => $category->id,
        ]);
        $course = $course->fresh('category'); // dibaca ulang dari DB: kolom decimal(10,2) datang sebagai teks
        $this->assertSame('150000.00', $course->price);

        $payload = WebUtamaWebhook::coursePayload($course);
        // Lewat JSON sungguhan: tipe yang dilihat web utama adalah tipe hasil json_decode.
        $wire = json_decode(json_encode($payload), true);

        $this->assertIsInt($wire['id']);
        $this->assertSame($course->id, $wire['id']);
        $this->assertSame('Dasar Pemasaran', $wire['title']);
        $this->assertSame('published', $wire['status']);
        $this->assertIsInt($wire['price'], 'price harus angka, bukan "150000.00"');
        $this->assertSame(150000, $wire['price']);
        $this->assertSame('Belajar pemasaran', $wire['description']);
        $this->assertSame('Pemasaran Digital', $wire['category_name']);
        $this->assertSame('thumbnails/a.jpg', $wire['thumbnail']);
        $this->assertNull(WebUtamaWebhook::payloadProblem('course.created', $payload));
    }

    public function test_optional_texts_are_strings_or_null_never_arrays_or_objects(): void
    {
        $course = $this->makeCourse(null, ['description' => null, 'thumbnail' => null])->load('category');
        $course->category_id = null;
        $course->unsetRelation('category');

        $wire = json_decode(json_encode(WebUtamaWebhook::coursePayload($course)), true);

        foreach (['description', 'thumbnail', 'category_name'] as $field) {
            $this->assertTrue($wire[$field] === null || is_string($wire[$field]), "{$field} harus string atau null");
        }
        $this->assertNull(WebUtamaWebhook::payloadProblem('course.created', $wire));
    }

    public function test_status_is_normalised_to_lowercase_so_published_means_active(): void
    {
        $course = $this->course(['status' => 'published']);
        $course->status = ' Published ';

        $this->assertSame('published', WebUtamaWebhook::coursePayload($course)['status']);
    }

    /** @return array<string, array{0: mixed, 1: int|float|null}> */
    public static function priceCases(): array
    {
        return [
            'decimal DB "150000.00" -> int' => ['150000.00', 150000],
            'int' => [150000, 150000],
            'gratis eksplisit 0 tetap 0' => [0, 0],
            '"0.00" tetap 0 (gratis eksplisit)' => ['0.00', 0],
            'pecahan' => ['149999.50', 149999.5],
            'float bulat' => [150000.0, 150000],
            'spasi' => [' 75000 ', 75000],
            'null -> dihilangkan, BUKAN 0' => [null, null],
            'kosong -> dihilangkan' => ['', null],
            'bukan angka' => ['gratis', null],
            'negatif' => [-1, null],
            'array' => [[150000], null],
            'tak hingga' => [INF, null],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('priceCases')]
    public function test_price_is_a_number_and_is_never_defaulted_to_zero(mixed $input, int|float|null $expected): void
    {
        $this->assertSame($expected, WebUtamaWebhook::price($input));
    }

    public function test_an_invalid_price_is_omitted_from_the_payload_instead_of_sent_as_free(): void
    {
        $course = $this->course();
        $course->price = null;

        $payload = WebUtamaWebhook::coursePayload($course);

        // Web utama: Rp0 = gratis (langsung lunas). Tanpa harga valid, kunci harus tidak ada, bukan 0.
        $this->assertArrayNotHasKey('price', $payload);
    }

    /** @return array<string, array{0: string, 1: array, 2: string}> */
    public static function invalidPayloads(): array
    {
        $ok = ['id' => 5, 'title' => 'A', 'status' => 'published', 'price' => 1000];

        return [
            'id string' => ['course.updated', ['id' => '5'] + $ok, 'course.id'],
            'id nol' => ['course.updated', ['id' => 0] + $ok, 'course.id'],
            'id hilang' => ['course.created', array_diff_key($ok, ['id' => 1]), 'course.id'],
            'title hilang' => ['course.created', array_diff_key($ok, ['title' => 1]), 'course.title'],
            'title array' => ['course.created', ['title' => ['x']] + $ok, 'course.title'],
            'title kosong' => ['course.created', ['title' => '  '] + $ok, 'course.title'],
            'status hilang' => ['course.updated', array_diff_key($ok, ['status' => 1]), 'course.status'],
            'status bukan teks' => ['course.updated', ['status' => true] + $ok, 'course.status'],
            'price teks' => ['course.updated', ['price' => '150000.00'] + $ok, 'course.price'],
            'price negatif' => ['course.updated', ['price' => -5] + $ok, 'course.price'],
            'description array' => ['course.created', ['description' => ['x']] + $ok, 'course.description'],
            'category_name objek' => ['course.created', ['category_name' => ['id' => 1]] + $ok, 'course.category_name'],
            'thumbnail angka' => ['course.created', ['thumbnail' => 12] + $ok, 'course.thumbnail'],
            'deleted tanpa id' => ['course.deleted', [], 'course.id'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidPayloads')]
    public function test_a_payload_that_web_utama_would_reject_is_refused_locally_without_any_request(string $event, array $course, string $field): void
    {
        Http::fake(['*' => Http::response([], 200)]);

        $result = app(WebUtamaWebhook::class)->send($event, $course);

        $this->assertFalse($result->ok);
        $this->assertSame(0, $result->attempts);
        $this->assertNull($result->status);
        $this->assertStringContainsString($field, $result->message);
        $this->assertStringContainsString('kontrak web utama', $result->message);
        Http::assertNothingSent();
    }

    public function test_course_deleted_only_needs_a_numeric_id(): void
    {
        Http::fake(['*' => Http::response(['message' => 'ok'], 200)]);

        $result = app(WebUtamaWebhook::class)->send('course.deleted', ['id' => 9]);

        $this->assertTrue($result->ok);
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
        $this->assertSame(4, $result->attempts);
        Http::assertSentCount(4);
    }

    public function test_connection_failures_are_retried_and_reported_without_throwing(): void
    {
        Http::fake(function () {
            throw new ConnectionException('cURL error 28: timed out');
        });

        $result = app(WebUtamaWebhook::class)->send('course.updated', ['id' => 1, 'title' => 'A', 'status' => 'published']);

        $this->assertFalse($result->ok);
        $this->assertNull($result->status);
        $this->assertSame(4, $result->attempts);
        $this->assertStringContainsString('Tidak dapat tersambung', $result->message);
    }

    /**
     * Guzzle hanya mengubah 5 kode cURL (6, 7, 28, 35, 52) menjadi ConnectException; galat lain (SSL 60, reset 56,
     * redirect berulang, URL cacat) keluar sebagai RequestException/TransferException. Semuanya harus menjadi hasil gagal.
     *
     * @return array<string, array{0: \Throwable}>
     */
    public static function transportFailures(): array
    {
        $request = new \GuzzleHttp\Psr7\Request('POST', self::URL);

        return [
            'cURL 60 sertifikat SSL' => [new \GuzzleHttp\Exception\RequestException('cURL error 60: SSL certificate problem: certificate has expired', $request)],
            'cURL 56 koneksi di-reset' => [new \GuzzleHttp\Exception\RequestException('cURL error 56: Recv failure: Connection reset by peer', $request)],
            'terlalu banyak redirect' => [new \GuzzleHttp\Exception\TooManyRedirectsException('Will not follow more than 5 redirects', $request)],
            'TransferException umum' => [new \GuzzleHttp\Exception\TransferException('transfer terputus')],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('transportFailures')]
    public function test_any_transport_error_becomes_a_failed_result_and_never_an_exception(\Throwable $error): void
    {
        Http::fake(function () use ($error) {
            throw $error;
        });

        $result = app(WebUtamaWebhook::class)->send('course.updated', ['id' => 1, 'title' => 'A', 'status' => 'published']);

        $this->assertFalse($result->ok);
        $this->assertNull($result->status);
        $this->assertSame(4, $result->attempts, 'Galat transport diulang seperti gagal sambung.');
        $this->assertStringContainsString('Tidak dapat tersambung', $result->message);
        $this->assertStringContainsString($error->getMessage(), $result->message);
    }

    public function test_a_transient_transport_error_recovers_on_retry(): void
    {
        $calls = 0;
        Http::fake(function () use (&$calls) {
            if (++$calls === 1) {
                throw new \GuzzleHttp\Exception\RequestException('cURL error 56: Recv failure', new \GuzzleHttp\Psr7\Request('POST', self::URL));
            }

            return Http::response(['message' => 'ok'], 200);
        });

        $result = app(WebUtamaWebhook::class)->send('course.updated', ['id' => 1, 'title' => 'A', 'status' => 'published']);

        $this->assertTrue($result->ok);
        $this->assertSame(2, $result->attempts);
    }

    /**
     * Satu kasus per tes (aplikasi baru tiap kasus): Http::fake() kedua dalam satu tes diabaikan karena stub
     * yang dipasang pertama yang menang, jadi beberapa status tidak boleh diuji berurutan dalam satu tes.
     *
     * @return array<string, array{0: int}>
     */
    public static function nonRetryableStatuses(): array
    {
        return [400 => [400], 401 => [401], 403 => [403], 404 => [404], 422 => [422]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('nonRetryableStatuses')]
    public function test_configuration_and_data_errors_are_sent_once_and_never_retried(int $status): void
    {
        Http::fake(['*' => Http::response(['message' => 'ditolak'], $status)]);

        $result = app(WebUtamaWebhook::class)->send('course.updated', ['id' => 1, 'title' => 'A', 'status' => 'published']);

        $this->assertFalse($result->ok);
        $this->assertSame($status, $result->status);
        $this->assertSame(1, $result->attempts);
        Http::assertSentCount(1);
    }

    public function test_default_backoff_is_one_three_nine_seconds_between_four_attempts(): void
    {
        \Illuminate\Support\Sleep::fake();
        Http::fake(['*' => Http::response('busy', 503)]);

        // Pengirim BAWAAN (bukan [0,0,0] dari setUp): jeda asli antar percobaan.
        $result = (new WebUtamaWebhook())->send('course.updated', ['id' => 1, 'title' => 'A', 'status' => 'published']);

        $this->assertFalse($result->ok);
        $this->assertSame(503, $result->status);
        $this->assertSame(4, $result->attempts);
        \Illuminate\Support\Sleep::assertSequence([
            \Illuminate\Support\Sleep::for(1000)->milliseconds(),
            \Illuminate\Support\Sleep::for(3000)->milliseconds(),
            \Illuminate\Support\Sleep::for(9000)->milliseconds(),
        ]);
        Http::assertSentCount(4);
        $this->assertStringContainsString('503', $result->message);
    }

    public function test_503_then_success_recovers_with_a_fresh_signature_and_timestamp_each_time(): void
    {
        Carbon::setTestNow(Carbon::createFromTimestamp(time()));
        $calls = 0;
        Http::fake(function () use (&$calls) {
            Carbon::setTestNow(now()->addSeconds(7)); // jeda backoff berjalan

            return ++$calls === 1 ? Http::response(['error' => 'Busy, please retry'], 503) : Http::response(['message' => 'Program created'], 201);
        });

        $result = app(WebUtamaWebhook::class)->send('course.created', ['id' => 3, 'title' => 'A', 'status' => 'published', 'price' => 1]);

        $this->assertTrue($result->ok);
        $this->assertSame(2, $result->attempts);
        $seen = [];
        Http::assertSent(function (Request $r) use (&$seen) {
            $seen[] = [$r->header('X-LMS-Timestamp')[0], $r->header('X-LMS-Signature')[0]];

            return true;
        });
        $this->assertNotSame($seen[0][0], $seen[1][0]);
        $this->assertNotSame($seen[0][1], $seen[1][1]);
    }

    public function test_401_message_points_to_the_secret_and_the_server_clock(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Unauthorized'], 401)]);

        $result = app(WebUtamaWebhook::class)->send('course.updated', ['id' => 1, 'title' => 'A', 'status' => 'published']);

        $this->assertStringContainsString('WEB_UTAMA_WEBHOOK_SECRET', $result->message);
        $this->assertStringContainsString('jam server', $result->message);
    }

    /** @return array<string, array{0: int}> */
    public static function retryableStatuses(): array
    {
        return [408 => [408], 425 => [425], 429 => [429], 500 => [500], 502 => [502], 503 => [503], 504 => [504]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('retryableStatuses')]
    public function test_temporary_errors_are_retried_three_times_four_attempts_in_total(int $status): void
    {
        Http::fake(['*' => Http::response('sementara', $status)]);

        $result = app(WebUtamaWebhook::class)->send('course.updated', ['id' => 1, 'title' => 'A', 'status' => 'published']);

        $this->assertFalse($result->ok);
        $this->assertSame($status, $result->status);
        $this->assertSame(4, $result->attempts);
        Http::assertSentCount(4);
    }

    /** Status 5xx di luar daftar (501 tidak diimplementasikan, 520-an dari proxy) tidak diulang: sengaja, sesuai README. */
    public function test_other_server_errors_are_not_retried(): void
    {
        Http::fake(['*' => Http::response('x', 501)]);

        $result = app(WebUtamaWebhook::class)->send('course.updated', ['id' => 1, 'title' => 'A', 'status' => 'published']);

        $this->assertSame(1, $result->attempts);
        Http::assertSentCount(1);
    }

    public function test_program_deleted_response_is_success_and_marked_ignored(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Program deleted, event ignored'], 200)]);

        $result = app(WebUtamaWebhook::class)->send('course.updated', ['id' => 1, 'title' => 'A', 'status' => 'published']);

        $this->assertTrue($result->ok);
        $this->assertTrue($result->ignored);
        Http::assertSentCount(1);
    }

    public static function nonStringMessages(): array
    {
        return [
            'array' => [['a', 'b']],
            'objek' => [['detail' => 'x']],
            'angka' => [42],
            'null' => [null],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('nonStringMessages')]
    public function test_a_2xx_reply_with_a_non_string_message_is_success_not_an_exception(mixed $message): void
    {
        Http::fake(['*' => Http::response(['message' => $message], 200)]);

        $result = app(WebUtamaWebhook::class)->send('course.updated', ['id' => 1, 'title' => 'A', 'status' => 'published']);

        $this->assertTrue($result->ok);
        $this->assertFalse($result->ignored);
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

    public function test_sync_command_keeps_going_after_a_transport_error_and_reports_it(): void
    {
        $calls = 0;
        Http::fake(function () use (&$calls) {
            // 4 percobaan kursus pertama gagal (SSL 60), kursus kedua diterima.
            if (++$calls <= 4) {
                throw new \GuzzleHttp\Exception\RequestException('cURL error 60: SSL certificate problem', new \GuzzleHttp\Psr7\Request('POST', self::URL));
            }

            return Http::response(['message' => 'ok'], 200);
        });
        $this->course(['title' => 'Kursus Pertama']);
        $this->course(['title' => 'Kursus Kedua']);

        $exit = Artisan::call('courses:sync-to-main');
        $output = Artisan::output();

        $this->assertSame(1, $exit, $output);
        $this->assertStringContainsString('✗ Kursus Pertama: Tidak dapat tersambung ke web utama', $output);
        $this->assertStringContainsString('✓ Kursus Kedua', $output);
        $this->assertStringContainsString('Sync selesai: 1 diterima, 0 diabaikan, 1 gagal.', $output);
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
