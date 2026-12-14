<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\SecurityHeaders;
use App\Models\Certificate;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\Submission;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Paket D6: header keamanan di grup `web`.
 *
 * Tes ini sengaja memakai tumpukan middleware yang sama dengan produksi (tanpa `withoutMiddleware`):
 * yang diperiksa adalah respons asli dari kernel, bukan hanya kelas middleware-nya.
 */
class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const YOUTUBE_ID = 'dQw4w9WgXcQ';

    /** Nilai yang diwajibkan instruksi D6. Referrer-Policy BUKAN no-referrer (embed YouTube Unlisted butuh referer origin). */
    private const EXPECTED = [
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'SAMEORIGIN',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
    }

    /** Header harus ada, bernilai persis seperti instruksi, dan hanya SATU kali (tidak digandakan). */
    private function assertSecurityHeaders($response, string $where = ''): void
    {
        foreach (self::EXPECTED as $name => $value) {
            $this->assertSame(
                [$value],
                $response->headers->all(strtolower($name)),
                "Header {$name} salah/ganda/tidak ada {$where}"
            );
        }
    }

    private function assertNoSecurityHeaders($response, string $where = ''): void
    {
        foreach (array_keys(self::EXPECTED) as $name) {
            $this->assertFalse($response->headers->has($name), "Header {$name} tidak boleh ada {$where}");
        }
    }

    private function lessonOf(string $type, ?string $content, string $slug): array
    {
        $course = $this->makeCourse();
        $module = CourseModule::factory()->create(['course_id' => $course->id]);
        $lesson = Lesson::factory()->create([
            'module_id' => $module->id,
            'type' => $type,
            'order' => 1,
            'title' => 'Materi Uji',
            'slug' => $slug,
            'content' => $content,
            'is_preview' => false,
        ]);

        return [$course, $lesson];
    }

    // ---------------------------------------------------------------- halaman publik

    public static function publicPages(): array
    {
        return [
            'beranda' => ['/'],
            'login' => ['/login'],
            'daftar' => ['/register'],
            'lupa password' => ['/forgot-password'],
            'tentang' => ['/about'],
            'katalog kursus' => ['/courses'],
            'validasi sertifikat' => ['/certificate/validate'],
        ];
    }

    #[DataProvider('publicPages')]
    public function test_public_pages_carry_all_security_headers(string $uri): void
    {
        $response = $this->get($uri)->assertOk();

        $this->assertSecurityHeaders($response, "pada {$uri}");
    }

    public function test_head_request_carries_the_headers_like_curl_dash_i(): void
    {
        $response = $this->call('HEAD', '/login');

        $response->assertOk();
        $this->assertSecurityHeaders($response, 'pada HEAD /login');
    }

    public function test_referrer_policy_is_never_no_referrer(): void
    {
        foreach (['/', '/login'] as $uri) {
            $policy = $this->get($uri)->headers->get('Referrer-Policy');

            $this->assertNotNull($policy);
            $this->assertNotSame('no-referrer', $policy);
            $this->assertSame('strict-origin-when-cross-origin', $policy);
        }
    }

    // ---------------------------------------------------------------- halaman kelas

    public function test_classroom_page_carries_headers_and_keeps_the_youtube_embed(): void
    {
        [$course, $lesson] = $this->lessonOf('video', 'https://www.youtube.com/watch?v='.self::YOUTUBE_ID, 'video-uji');
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        $response = $this->actingAs($student)
            ->get(route('classroom.show', [$course->slug, $lesson->slug]))
            ->assertOk()
            ->assertSee('youtube-nocookie.com/embed/'.self::YOUTUBE_ID, false);

        $this->assertSecurityHeaders($response, 'pada halaman kelas');
    }

    public function test_permissions_policy_does_not_disable_any_feature_the_youtube_iframe_asks_for(): void
    {
        [$course, $lesson] = $this->lessonOf('video', 'https://www.youtube.com/watch?v='.self::YOUTUBE_ID, 'video-uji');
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        $response = $this->actingAs($student)->get(route('classroom.show', [$course->slug, $lesson->slug]))->assertOk();

        // Fitur yang dimatikan header: nama sebelum "=".
        preg_match_all('/([a-z-]+)=\(/', (string) $response->headers->get('Permissions-Policy'), $disabled);

        // Fitur yang diminta iframe lewat atribut allow="...".
        $this->assertSame(1, preg_match('/<iframe[^>]*id="youtube-player"[^>]*>/s', $response->getContent(), $tag));
        $this->assertSame(1, preg_match('/\sallow="([^"]+)"/', $tag[0], $allow));
        $requested = array_filter(array_map('trim', explode(';', $allow[1])));

        $this->assertContains('fullscreen', $requested);
        $this->assertSame([], array_intersect($requested, $disabled[1]), 'Permissions-Policy mematikan fitur yang dipakai iframe YouTube');
        $this->assertEqualsCanonicalizing(['camera', 'microphone', 'geolocation'], $disabled[1]);
    }

    // ---------------------------------------------------------------- endpoint PDF dan unduhan

    public function test_lesson_pdf_endpoint_has_each_header_exactly_once(): void
    {
        Storage::disk('local')->put('lesson_documents/materi.pdf', '%PDF-1.4 contoh');
        [$course, $lesson] = $this->lessonOf('document', 'lesson_documents/materi.pdf', 'dokumen-uji');
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        $response = $this->actingAs($student)->get(route('lesson.document', $lesson))->assertOk();

        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        // Controller sudah mengirim X-Content-Type-Options sendiri; middleware tidak boleh menggandakannya.
        $this->assertSame(['nosniff'], $response->headers->all('x-content-type-options'));
        $this->assertSecurityHeaders($response, 'pada PDF materi');
    }

    public function test_lesson_pdf_not_modified_response_still_carries_the_headers(): void
    {
        Storage::disk('local')->put('lesson_documents/materi.pdf', '%PDF-1.4 contoh');
        [$course, $lesson] = $this->lessonOf('document', 'lesson_documents/materi.pdf', 'dokumen-uji');
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        $first = $this->actingAs($student)->get(route('lesson.document', $lesson))->assertOk();
        $lastModified = $first->headers->get('Last-Modified');
        $this->assertNotNull($lastModified);

        $second = $this->actingAs($student)
            ->get(route('lesson.document', $lesson), ['If-Modified-Since' => $lastModified]);

        $second->assertStatus(304);
        $this->assertSecurityHeaders($second, 'pada 304');
    }

    public function test_forbidden_pdf_request_carries_the_headers_too(): void
    {
        Storage::disk('local')->put('lesson_documents/materi.pdf', '%PDF-1.4 contoh');
        [, $lesson] = $this->lessonOf('document', 'lesson_documents/materi.pdf', 'dokumen-uji');
        $outsider = $this->makeUser('student');

        $response = $this->actingAs($outsider)->get(route('lesson.document', $lesson))->assertForbidden();

        $this->assertSecurityHeaders($response, 'pada 403');
    }

    public function test_submission_download_has_each_header_exactly_once(): void
    {
        $course = $this->makeCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);
        Storage::disk('local')->put('submissions/laporan.pdf', '%PDF-1.4 tugas');
        $submission = Submission::create([
            'user_id' => $student->id,
            'course_id' => $course->id,
            'file_path' => 'submissions/laporan.pdf',
            'file_name' => 'laporan.pdf',
            'file_type' => 'application/pdf',
            'file_size' => 14,
            'status' => 'pending',
        ]);

        $response = $this->actingAs($student)->get(route('submission.download', $submission))->assertOk();

        $this->assertSame(['nosniff'], $response->headers->all('x-content-type-options'));
        $this->assertSecurityHeaders($response, 'pada unduhan tugas');
    }

    public function test_certificate_pdf_endpoint_carries_the_headers(): void
    {
        $student = $this->makeUser('student');
        $course = $this->makeCourse();

        $published = Certificate::create([
            'user_id' => $student->id,
            'course_id' => $course->id,
            'certificate_code' => 'LMS-2026-00001',
            'uuid' => (string) Str::uuid(),
            'status' => 'published',
            'issued_at' => now(),
        ]);
        $draft = Certificate::create([
            'user_id' => $student->id,
            'course_id' => $course->id,
            'certificate_code' => 'LMS-2026-00002',
            'uuid' => (string) Str::uuid(),
            'status' => 'draft',
            'issued_at' => now(),
        ]);

        // QR PNG membutuhkan ekstensi imagick yang tidak ada di semua mesin (masalah D2, bukan D6).
        // Di sini QR diganti PNG sungguhan buatan GD supaya Html2Pdf benar-benar menghasilkan PDF.
        $png = $this->tinyPng();
        QrCode::shouldReceive('format->size->color->generate')->andReturn($png);

        $pdf = $this->get(route('certificate.pdf', $published->uuid))->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        // Isi PDF dibaca dari berkas bila responsnya BinaryFileResponse (PDF sertifikat disajikan dari cache berkas, lihat D2);
        // getContent() pada BinaryFileResponse selalu kosong. Tes ini harus lulus sebelum maupun sesudah D2 digabung.
        $respons = $pdf->baseResponse;
        $isi = $respons instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse
            ? (string) file_get_contents($respons->getFile()->getPathname())
            : (string) $pdf->getContent();
        $this->assertStringStartsWith('%PDF', $isi);
        $this->assertSecurityHeaders($pdf, 'pada PDF sertifikat');

        $this->assertSecurityHeaders(
            $this->get(route('certificate.show', $published->uuid))->assertOk(),
            'pada /certificate/{uuid}'
        );

        $notFound = $this->get(route('certificate.pdf', $draft->uuid))->assertNotFound();
        $this->assertSecurityHeaders($notFound, 'pada 404 sertifikat');
    }

    private function tinyPng(): string
    {
        $image = imagecreatetruecolor(8, 8);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    // ---------------------------------------------------------------- redirect, galat, Livewire

    public function test_redirect_response_carries_the_headers(): void
    {
        $response = $this->get('/dashboard')->assertRedirect('/login');

        $this->assertSecurityHeaders($response, 'pada redirect ke login');
    }

    public function test_livewire_update_endpoint_carries_the_headers(): void
    {
        // Rute POST /livewire/update didaftarkan Livewire dengan middleware `web`: headernya harus ikut
        // pada respons pembaruan komponen (hanya sampai ke tumpukan middleware asli lewat HTTP).
        $response = $this->postJson('/livewire/update', ['components' => []], ['X-Livewire' => 'true']);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSecurityHeaders($response, 'pada /livewire/update');
    }

    public function test_middleware_is_the_outermost_global_middleware_so_every_other_layer_error_carries_the_headers(): void
    {
        // Urutan menentukan apakah respons galat dari middleware lain (419 CSRF, 503 pemeliharaan, 413) ikut membawa
        // header: SecurityHeaders harus yang PERTAMA (terluar). assertContains saja tidak menangkap pergeseran urutan.
        $global = app(\Illuminate\Contracts\Http\Kernel::class)->getGlobalMiddleware();
        $this->assertSame(SecurityHeaders::class, $global[0], 'SecurityHeaders harus middleware global pertama (bootstrap/app.php).');

        $update = app(Router::class)->getRoutes()->getByName('livewire.update');
        $this->assertNotNull($update);
        $this->assertContains('web', $update->gatherMiddleware());
    }

    // ---------------------------------------------------------------- galat dan respons di luar rute

    public function test_unknown_url_404_carries_the_headers(): void
    {
        // 404 untuk URL yang tidak cocok rute dilempar sebelum grup `web` jalan: dulu tanpa satu pun header.
        foreach (['/tidak-ada-halaman', '/folder/tidak/ada', '/livewire/tidak-ada'] as $uri) {
            $this->assertSecurityHeaders($this->get($uri)->assertNotFound(), "pada 404 {$uri}");
        }
        $this->assertSecurityHeaders($this->post('/tidak-ada-halaman')->assertStatus(404), 'pada POST 404');
    }

    public function test_method_not_allowed_405_carries_the_headers(): void
    {
        $this->assertSecurityHeaders($this->put('/')->assertStatus(405), 'pada 405');
    }

    public function test_health_endpoint_carries_the_headers(): void
    {
        $this->assertSecurityHeaders($this->get('/up')->assertOk(), 'pada /up');
    }

    public function test_csrf_mismatch_419_carries_the_headers(): void
    {
        // CSRF dimatikan saat PHPUnit (runningUnitTests): nyalakan lagi agar 419 yang sebenarnya terjadi.
        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });

        $login = $this->post('/login', ['email' => 'a@contoh.test', 'password' => 'x']);
        $this->assertSame(419, $login->getStatusCode(), 'CSRF seharusnya aktif di tes ini.');
        $this->assertSecurityHeaders($login, 'pada 419 POST /login');

        $livewire = $this->postJson('/livewire/update', ['components' => []], ['X-Livewire' => 'true']);
        $this->assertSame(419, $livewire->getStatusCode());
        $this->assertSecurityHeaders($livewire, 'pada 419 POST /livewire/update');
    }

    public function test_maintenance_mode_503_carries_the_headers(): void
    {
        $this->app->bind(MaintenanceMode::class, fn () => new class implements MaintenanceMode
        {
            public function activate(array $payload): void {}

            public function deactivate(): void {}

            public function active(): bool
            {
                return true;
            }

            public function data(): array
            {
                return ['retry' => 60, 'status' => 503];
            }
        });

        $response = $this->get('/login');

        $this->assertSame(503, $response->getStatusCode(), 'Mode pemeliharaan seharusnya aktif di tes ini.');
        $this->assertSecurityHeaders($response, 'pada 503 pemeliharaan');
    }

    public function test_oversized_post_413_carries_the_headers(): void
    {
        $response = $this->call('POST', '/login', [], [], [], ['CONTENT_LENGTH' => 9999999999]);

        $this->assertSame(413, $response->getStatusCode(), 'ValidatePostSize seharusnya menolak isi sebesar ini.');
        $this->assertSecurityHeaders($response, 'pada 413');
    }

    // ---------------------------------------------------------------- API: keputusan D6

    public function test_api_responses_are_not_touched_by_the_web_headers(): void
    {
        // Keputusan D6: header ini untuk halaman yang dirender browser; API hanya JSON server-ke-server
        // (web utama), tidak pernah dibingkai atau dirender. Rute api/* di luar grup `web`.
        $this->assertNoSecurityHeaders($this->postJson('/api/v1/auth', []), 'pada POST /api/v1/auth');
        $this->assertNoSecurityHeaders($this->getJson('/api/v1/courses'), 'pada GET /api/v1/courses');
        // Termasuk 404 untuk jalur api yang tidak ada: pengecualian ini berlaku per jalur, bukan per grup rute.
        $this->assertNoSecurityHeaders($this->getJson('/api/v1/tidak-ada'), 'pada 404 /api/v1/tidak-ada');
        $this->assertNoSecurityHeaders($this->postJson('/api/tidak-ada'), 'pada 404 /api/tidak-ada');
    }

    // ---------------------------------------------------------------- perilaku middleware

    public function test_middleware_keeps_a_stricter_value_set_by_a_controller(): void
    {
        $response = (new SecurityHeaders())->handle(Request::create('/'), function () {
            return new Response('x', 200, ['X-Frame-Options' => 'DENY']);
        });

        $this->assertSame(['DENY'], $response->headers->all('x-frame-options'));
        $this->assertSame(['nosniff'], $response->headers->all('x-content-type-options'));
    }

    public function test_middleware_does_not_double_a_header_a_controller_already_sent(): void
    {
        $response = (new SecurityHeaders())->handle(Request::create('/'), function () {
            return new Response('x', 200, ['X-Content-Type-Options' => 'nosniff']);
        });

        $this->assertSame(['nosniff'], $response->headers->all('x-content-type-options'));
    }

    public function test_no_content_security_policy_is_added(): void
    {
        // CSP butuh rancangan terpisah (Livewire/Alpine inline, Midtrans Snap, YouTube): bukan bagian D6.
        $response = $this->get('/login');

        $this->assertFalse($response->headers->has('Content-Security-Policy'));
        $this->assertFalse($response->headers->has('Content-Security-Policy-Report-Only'));
    }
}
