<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\DeprecatedApiAuthGet;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Paket D (D7): GET /api/v1/auth (email dan kata sandi di URL) diukur dulu, lalu bisa dimatikan lewat
 * API_AUTH_ALLOW_GET. POST /api/v1/auth tidak boleh berubah sama sekali.
 */
class ApiAuthGetDeprecationTest extends TestCase
{
    use BuildsLmsFixtures;
    use RefreshDatabase;

    private const URL = '/api/v1/auth';

    // Kata sandi uji sengaja khas supaya mudah dicari di berkas log (bukan kata sandi sungguhan).
    private const SECRET = 'Rahasia-D7-Zx93';

    private string $logFile;

    protected function setUp(): void
    {
        parent::setUp();

        // Semua log tes ini ditulis ke berkas sementara supaya isi barisnya bisa diperiksa apa adanya.
        $this->logFile = storage_path('framework/testing/d7-'.bin2hex(random_bytes(4)).'.log');
        @mkdir(dirname($this->logFile), 0775, true);
        config([
            'logging.default' => 'd7test',
            'logging.channels.d7test' => ['driver' => 'single', 'path' => $this->logFile, 'level' => 'debug'],
        ]);
    }

    protected function tearDown(): void
    {
        if (isset($this->logFile) && is_file($this->logFile)) {
            @unlink($this->logFile);
        }

        parent::tearDown();
    }

    private function logContents(): string
    {
        return is_file($this->logFile) ? (string) file_get_contents($this->logFile) : '';
    }

    /** @return array<int, array{message: string, context: array}> */
    private function usedLogLines(): array
    {
        $lines = [];
        foreach (preg_split('/\R/', $this->logContents(), -1, PREG_SPLIT_NO_EMPTY) as $line) {
            if (preg_match('/\.WARNING: api\.auth\.get_used (\{.*\})/', $line, $m)) {
                $lines[] = ['message' => 'api.auth.get_used', 'context' => json_decode($m[1], true)];
            }
        }

        return $lines;
    }

    private function getAuth(string $email, string $password, array $server = [])
    {
        return $this->withServerVariables($server)
            ->getJson(self::URL.'?'.http_build_query(['email' => $email, 'password' => $password]));
    }

    // ---------------------------------------------------------------- flag true (bawaan)

    public function test_get_with_flag_true_still_returns_token_and_deprecation_header(): void
    {
        config(['services.api_auth.allow_get' => true]);
        $admin = $this->makeUser('admin');

        $this->getAuth($admin->email, 'password')
            ->assertOk()
            ->assertJsonStructure(['status', 'token'])
            ->assertHeader('Deprecation', 'true');
    }

    public function test_get_with_flag_true_writes_one_warning_with_only_ip_and_user_agent(): void
    {
        config(['services.api_auth.allow_get' => true]);
        $admin = $this->makeUser('admin');

        $this->getAuth($admin->email, self::SECRET, ['REMOTE_ADDR' => '203.0.113.9', 'HTTP_USER_AGENT' => 'KlienLama/1.0'])
            ->assertStatus(401);

        $lines = $this->usedLogLines();
        $this->assertCount(1, $lines, 'Satu GET harus menghasilkan tepat satu baris api.auth.get_used');
        $this->assertSame(['ip', 'user_agent'], array_keys($lines[0]['context']), 'Konteks log hanya boleh ip dan user_agent');
        $this->assertSame('203.0.113.9', $lines[0]['context']['ip']);
        $this->assertSame('KlienLama/1.0', $lines[0]['context']['user_agent']);
    }

    public function test_get_log_never_contains_email_password_or_query_string(): void
    {
        config(['services.api_auth.allow_get' => true]);
        $admin = $this->makeUser('admin');

        // Jalur sukses (200), salah kata sandi (401), dan validasi gagal (422): tidak satu pun boleh membocorkan kredensial ke log.
        $this->getAuth($admin->email, 'password')->assertOk();
        $this->getAuth($admin->email, self::SECRET)->assertStatus(401);
        $this->getJson(self::URL.'?'.http_build_query(['email' => 'bukan-email', 'password' => self::SECRET]))->assertStatus(422);

        $log = $this->logContents();
        $this->assertStringContainsString('api.auth.get_used', $log, 'Prasyarat: baris ukur harus tertulis');
        $this->assertCount(3, $this->usedLogLines());
        $this->assertStringNotContainsString($admin->email, $log, 'Email tidak boleh ada di log');
        $this->assertStringNotContainsString('bukan-email', $log);
        $this->assertStringNotContainsString(self::SECRET, $log, 'Kata sandi tidak boleh ada di log');
        $this->assertStringNotContainsString('password=', $log, 'Query string tidak boleh ada di log');
        $this->assertStringNotContainsString('email=', $log);
        $this->assertStringNotContainsString('/api/v1/auth', $log, 'URL penuh tidak boleh ada di log');
    }

    public function test_get_log_truncates_a_very_long_user_agent(): void
    {
        config(['services.api_auth.allow_get' => true]);

        $this->getAuth('x@example.com', 'salah', ['HTTP_USER_AGENT' => str_repeat('A', 2000)])->assertStatus(401);

        $lines = $this->usedLogLines();
        $this->assertCount(1, $lines);
        $this->assertLessThanOrEqual(200, mb_strlen($lines[0]['context']['user_agent']));
        $this->assertNotSame('', $lines[0]['context']['user_agent']);
    }

    public function test_get_with_blank_user_agent_header_logs_empty_string(): void
    {
        config(['services.api_auth.allow_get' => true]);

        // Header ADA tetapi kosong. Untuk header yang benar-benar tidak ada lihat tes berikutnya.
        $this->withServerVariables(['HTTP_USER_AGENT' => ''])->getJson(self::URL.'?email=x%40example.com&password=salah')->assertStatus(401);

        $lines = $this->usedLogLines();
        $this->assertCount(1, $lines);
        $this->assertSame('', $lines[0]['context']['user_agent']);
    }

    /**
     * `curl -A ''` membuang header User-Agent sama sekali, sehingga $request->userAgent() bernilai NULL (bukan ''). Cast (string)
     * di AuthController menjaga konteks log tetap string kosong. Request dibangun manual karena Request::create() selalu mengisi
     * User-Agent bawaan "Symfony", dan header kosong lewat withServerVariables() tidak sama dengan header yang absen.
     */
    public function test_get_without_any_user_agent_header_logs_empty_string_not_null(): void
    {
        config(['services.api_auth.allow_get' => true]);

        $request = Request::create(self::URL.'?email=x%40example.com&password=salah', 'GET', [], [], [], ['REMOTE_ADDR' => '203.0.113.9']);
        $request->headers->set('Accept', 'application/json');
        $request->headers->remove('User-Agent');
        $this->assertNull($request->userAgent(), 'Prasyarat: header User-Agent harus benar-benar absen');

        $response = $this->app->make(Kernel::class)->handle($request);

        $this->assertSame(401, $response->getStatusCode());
        $lines = $this->usedLogLines();
        $this->assertCount(1, $lines);
        $this->assertSame('203.0.113.9', $lines[0]['context']['ip']);
        $this->assertArrayHasKey('user_agent', $lines[0]['context']);
        $this->assertSame('', $lines[0]['context']['user_agent'], 'User-Agent yang absen harus tercatat "" (bukan null)');
    }

    /** Pemakaian lewat HEAD juga bagian dari yang diukur: tanpa baris ini, pemanggil HEAD luput dari hitungan 7 hari. */
    public function test_head_request_with_flag_true_is_logged_and_marked_deprecated(): void
    {
        config(['services.api_auth.allow_get' => true]);

        $this->call('HEAD', self::URL, ['email' => 'x@example.com', 'password' => self::SECRET], [], [], ['REMOTE_ADDR' => '203.0.113.7'])
            ->assertStatus(401)
            ->assertHeader('Deprecation', 'true');

        $lines = $this->usedLogLines();
        $this->assertCount(1, $lines, 'Satu HEAD harus menghasilkan tepat satu baris api.auth.get_used');
        $this->assertSame(['ip', 'user_agent'], array_keys($lines[0]['context']));
        $this->assertSame('203.0.113.7', $lines[0]['context']['ip']);
        $this->assertStringNotContainsString(self::SECRET, $this->logContents());
    }

    /** GET polos tanpa parameter (mis. uji hidup di dokumen pemilik) juga harus terukur, walau validasi menjawab 422. */
    public function test_get_without_any_parameter_is_still_logged_once(): void
    {
        config(['services.api_auth.allow_get' => true]);

        $this->getJson(self::URL)
            ->assertStatus(422)
            ->assertHeader('Deprecation', 'true');

        $lines = $this->usedLogLines();
        $this->assertCount(1, $lines, 'GET tanpa parameter harus tetap menghasilkan tepat satu baris api.auth.get_used');
        $this->assertSame(['ip', 'user_agent'], array_keys($lines[0]['context']));
    }

    public function test_deprecation_header_is_also_sent_on_failed_get_responses(): void
    {
        config(['services.api_auth.allow_get' => true]);

        // 401: kredensial salah
        $this->getAuth('tidak.ada@example.com', 'salah')->assertStatus(401)->assertHeader('Deprecation', 'true');
        // 422: validasi (dibuat oleh exception handler, bukan controller)
        $this->getJson(self::URL)->assertStatus(422)->assertHeader('Deprecation', 'true');
        // 429: throttle 5,1 (percobaan ke-6)
        for ($i = 0; $i < 3; $i++) {
            $this->getAuth('tidak.ada@example.com', 'salah')->assertStatus(401);
        }
        $this->getAuth('tidak.ada@example.com', 'salah')->assertStatus(429)->assertHeader('Deprecation', 'true');
    }

    public function test_throttle_5_per_minute_is_unchanged_for_get_and_post(): void
    {
        config(['services.api_auth.allow_get' => true]);
        $payload = ['email' => 'tidak.ada@example.com', 'password' => 'salah'];

        for ($i = 1; $i <= 5; $i++) {
            $this->getJson(self::URL.'?'.http_build_query($payload))->assertStatus(401);
        }

        $this->getJson(self::URL.'?'.http_build_query($payload))->assertStatus(429);
        // Anggaran dipakai bersama: POST dari IP yang sama ikut terkena.
        $this->postJson(self::URL, $payload)->assertStatus(429);
    }

    // ---------------------------------------------------------------- flag false

    public function test_get_with_flag_false_returns_405_json_with_allow_post(): void
    {
        config(['services.api_auth.allow_get' => false]);

        $this->getJson(self::URL)
            ->assertStatus(405)
            ->assertExactJson(['status' => 'error', 'message' => 'Gunakan POST'])
            ->assertHeader('Allow', 'POST')
            ->assertHeader('Deprecation', 'true');
    }

    public function test_get_with_flag_false_does_not_process_credentials_in_the_url(): void
    {
        config(['services.api_auth.allow_get' => false]);
        $admin = $this->makeUser('admin');

        DB::flushQueryLog();
        DB::enableQueryLog();

        // Kredensial admin yang BENAR di URL: tetap 405, tidak ada token, tidak ada kueri sama sekali (tidak ada pencarian user).
        $this->getAuth($admin->email, 'password')->assertStatus(405);
        // Tanpa parameter: 405, bukan 422 (validasi belum boleh berjalan).
        $this->getJson(self::URL)->assertStatus(405);

        $this->assertSame([], DB::getQueryLog(), 'Saat dimatikan, GET tidak boleh menyentuh database');
        DB::disableQueryLog();
        $this->assertSame(0, DB::table('personal_access_tokens')->count(), 'Tidak boleh ada token yang dibuat dari GET');
    }

    public function test_get_with_flag_false_writes_nothing_to_the_log(): void
    {
        config(['services.api_auth.allow_get' => false]);
        $admin = $this->makeUser('admin');

        $this->getAuth($admin->email, self::SECRET)->assertStatus(405);

        $log = $this->logContents();
        $this->assertStringNotContainsString($admin->email, $log);
        $this->assertStringNotContainsString(self::SECRET, $log);
        $this->assertSame([], $this->usedLogLines());
    }

    public function test_head_request_with_flag_false_is_also_405(): void
    {
        config(['services.api_auth.allow_get' => false]);

        $this->call('HEAD', self::URL, ['email' => 'x@example.com', 'password' => 'salah'])->assertStatus(405);
    }

    /** Penjaga bukti utama urutan: middleware rute diurutkan ulang Laravel menurut prioritas, bukan menurut urutan penulisan. */
    public function test_gate_runs_before_throttle_in_the_resolved_middleware_order(): void
    {
        $router = $this->app['router'];
        $resolved = fn (string $method) => array_values($router->gatherRouteMiddleware(
            $router->getRoutes()->match(Request::create(self::URL, $method))
        ));

        $get = $resolved('GET');
        $gate = array_search(DeprecatedApiAuthGet::class, $get, true);
        $throttle = array_search(ThrottleRequests::class.':5,1', $get, true);

        $this->assertNotFalse($gate, 'Rute GET harus memakai DeprecatedApiAuthGet');
        $this->assertNotFalse($throttle, 'Rute GET harus tetap memakai throttle:5,1');
        $this->assertLessThan($throttle, $gate, 'Penjaga harus berjalan sebelum throttle');

        $this->assertNotContains(DeprecatedApiAuthGet::class, $resolved('POST'), 'Rute POST tidak boleh memakai penjaga GET');
        $this->assertContains(ThrottleRequests::class.':5,1', $resolved('POST'));
    }

    public function test_disabled_get_does_not_consume_the_throttle_budget(): void
    {
        config(['services.api_auth.allow_get' => false]);
        $payload = ['email' => 'tidak.ada@example.com', 'password' => 'salah'];

        // 12 GET (lebih dari batas 5) semuanya 405, tidak ada yang menjadi 429.
        for ($i = 1; $i <= 12; $i++) {
            $this->getJson(self::URL.'?'.http_build_query($payload))->assertStatus(405);
        }

        // Anggaran POST dari IP yang sama masih utuh: 5 percobaan 401, baru yang ke-6 ditolak.
        for ($i = 1; $i <= 5; $i++) {
            $this->postJson(self::URL, $payload)->assertStatus(401);
        }
        $this->postJson(self::URL, $payload)->assertStatus(429);
    }

    /** Nilai string dari config (mis. dari tes atau cache lama) juga harus terbaca benar: "false" = mati. */
    public function test_string_false_in_config_is_treated_as_false(): void
    {
        foreach (['false', 'FALSE', '0', '', 'off', 'no'] as $value) {
            config(['services.api_auth.allow_get' => $value]);

            $this->getJson(self::URL)->assertStatus(405);
        }

        foreach (['true', '1', 'on', 'yes', true] as $value) {
            config(['services.api_auth.allow_get' => $value]);

            $this->getJson(self::URL)->assertStatus(422); // lolos gerbang, sampai ke validasi
        }
    }

    // ---------------------------------------------------------------- POST tidak berubah

    public function test_post_is_unchanged_regardless_of_the_flag(): void
    {
        $admin = $this->makeUser('admin');

        foreach ([true, false] as $flag) {
            config(['services.api_auth.allow_get' => $flag]);
            $this->app['cache']->store()->clear(); // reset anggaran throttle antar putaran

            $ok = $this->postJson(self::URL, ['email' => $admin->email, 'password' => 'password'])
                ->assertOk()
                ->assertJson(['status' => 'success'])
                ->assertJsonStructure(['token']);
            $this->assertFalse($ok->headers->has('Deprecation'), 'POST tidak boleh membawa header Deprecation');

            $bad = $this->postJson(self::URL, ['email' => $admin->email, 'password' => 'salah-total'])
                ->assertStatus(401)
                ->assertJson(['status' => 'error', 'message' => 'Invalid credentials']);
            $this->assertFalse($bad->headers->has('Deprecation'));

            $invalid = $this->postJson(self::URL, [])->assertStatus(422);
            $this->assertFalse($invalid->headers->has('Deprecation'));
        }
    }

    public function test_post_does_not_write_the_get_used_log_line(): void
    {
        config(['services.api_auth.allow_get' => true]);
        $admin = $this->makeUser('admin');

        $this->postJson(self::URL, ['email' => $admin->email, 'password' => 'password'])->assertOk();
        $this->postJson(self::URL, ['email' => $admin->email, 'password' => self::SECRET])->assertStatus(401);

        $this->assertSame([], $this->usedLogLines());
        $this->assertStringNotContainsString('api.auth.get_used', $this->logContents());
        $this->assertStringNotContainsString(self::SECRET, $this->logContents());
    }

    // ---------------------------------------------------------------- parsing nilai .env -> config

    /** @return array<string, array{0: ?string, 1: bool}> */
    public static function envValueProvider(): array
    {
        return [
            'tidak diisi (bawaan)' => [null, true],
            'true' => ['true', true],
            'TRUE' => ['TRUE', true],
            '1' => ['1', true],
            'on' => ['on', true],
            'yes' => ['yes', true],
            'false' => ['false', false],
            'FALSE' => ['FALSE', false],
            '(false)' => ['(false)', false],
            '0' => ['0', false],
            'kosong' => ['', false],
            'off' => ['off', false],
            'no' => ['no', false],
            'null' => ['null', false],
            'salah ketik (gagal-tertutup)' => ['fasle', false],
        ];
    }

    /**
     * Env::get() membaca tiga sumber sekaligus ($_ENV, $_SERVER, dan getenv()/putenv()), dan phpunit.xml mengunci kunci ini lewat
     * putenv (force="true"). Karena itu ketiganya harus diatur bersama: membersihkan $_ENV dan $_SERVER saja membuat kasus
     * "tidak diisi" tetap membaca nilai dari putenv, dan tes tidak lagi menguji nilai bawaan yang sebenarnya.
     */
    #[DataProvider('envValueProvider')]
    public function test_env_value_is_parsed_into_a_strict_boolean_in_services_config(?string $raw, bool $expected): void
    {
        $key = 'API_AUTH_ALLOW_GET';
        $before = [$_ENV[$key] ?? null, $_SERVER[$key] ?? null, getenv($key)];

        try {
            if ($raw === null) {
                unset($_ENV[$key], $_SERVER[$key]);
                putenv($key); // tanpa tanda "=": menghapus variabel dari lingkungan proses
            } else {
                $_ENV[$key] = $_SERVER[$key] = $raw;
                putenv($key.'='.$raw);
            }

            if ($raw === null) {
                $this->assertFalse(getenv($key), 'Prasyarat: kasus "tidak diisi" harus tanpa nilai di getenv()');
                $this->assertArrayNotHasKey($key, $_ENV);
                $this->assertArrayNotHasKey($key, $_SERVER);
            }

            $services = require config_path('services.php');

            $this->assertSame($expected, $services['api_auth']['allow_get'], 'Nilai '.var_export($raw, true).' salah terbaca');
        } finally {
            $restore = function (array &$bag, ?string $old) use ($key): void {
                if ($old === null) {
                    unset($bag[$key]);
                } else {
                    $bag[$key] = $old;
                }
            };
            $restore($_ENV, $before[0]);
            $restore($_SERVER, $before[1]);
            putenv($before[2] === false ? $key : $key.'='.$before[2]);
        }
    }
}
