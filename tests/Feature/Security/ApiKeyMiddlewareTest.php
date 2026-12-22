<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Paket A3: ApiKeyMiddleware memakai config('services.lms.api_key') (aman dengan config:cache),
 * perbandingan timing-safe, dan fail-closed bila kunci server kosong.
 */
class ApiKeyMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/enroll';

    public function test_missing_header_is_rejected(): void
    {
        config(['services.lms.api_key' => 'rahasia-test']);

        $this->postJson(self::URL, [])->assertStatus(401)
            ->assertJson(['success' => false]);
    }

    public function test_wrong_key_is_rejected(): void
    {
        config(['services.lms.api_key' => 'rahasia-test']);

        $this->postJson(self::URL, [], ['X-API-KEY' => 'rahasia-salah'])->assertStatus(401);
        $this->postJson(self::URL, [], ['X-API-KEY' => 'rahasia-test '])->assertStatus(401);
    }

    public function test_empty_server_key_fails_closed_for_empty_or_any_header_and_is_logged(): void
    {
        config(['services.lms.api_key' => '']);
        Log::spy();

        $this->postJson(self::URL, [], ['X-API-KEY' => ''])->assertStatus(401);
        $this->postJson(self::URL, [], ['X-API-KEY' => 'sembarang'])->assertStatus(401);
        $this->postJson(self::URL, [])->assertStatus(401);

        Log::shouldHaveReceived('error')->with(\Mockery::pattern('/LMS_API_KEY belum dikonfigurasi/'))->atLeast()->once();
    }

    public function test_null_server_key_fails_closed(): void
    {
        config(['services.lms.api_key' => null]);

        $this->postJson(self::URL, [], ['X-API-KEY' => 'apa-saja'])->assertStatus(401);
    }

    public function test_correct_key_passes_the_middleware(): void
    {
        config(['services.lms.api_key' => 'rahasia-test']);

        $response = $this->postJson(self::URL, [], ['X-API-KEY' => 'rahasia-test']);

        // Body kosong -> 422 dari validasi controller; yang penting bukan 401.
        $this->assertNotSame(401, $response->status());
    }

    public function test_key_is_read_from_services_config_not_env_at_runtime(): void
    {
        // Simulasi config:cache: env() mengembalikan null di luar config/, tetapi config tetap terisi.
        putenv('LMS_API_KEY');
        unset($_ENV['LMS_API_KEY'], $_SERVER['LMS_API_KEY']);
        config(['services.lms.api_key' => 'dari-config-cache']);

        $this->getJson('/api/v1/courses', ['X-API-KEY' => 'dari-config-cache'])->assertOk();
    }

    public function test_get_courses_requires_key(): void
    {
        config(['services.lms.api_key' => 'rahasia-test']);

        $this->getJson('/api/v1/courses')->assertStatus(401);
        $this->getJson('/api/v1/courses', ['X-API-KEY' => 'rahasia-test'])->assertOk();
    }
}
