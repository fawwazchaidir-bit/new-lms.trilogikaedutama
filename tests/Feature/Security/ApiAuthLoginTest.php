<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Paket A2: login API admin (/api/v1/auth) tidak boleh 500, tidak membocorkan status admin, dan ber-throttle.
 */
class ApiAuthLoginTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const URL = '/api/v1/auth';

    protected function setUp(): void
    {
        parent::setUp();

        // Paket D (D7): dua tes GET di bawah mengandalkan rute GET lama masih menyala. Pasang eksplisit supaya tidak tergantung
        // pada API_AUTH_ALLOW_GET di shell atau .env pengembang (phpunit.xml juga mengunci kunci ini).
        config(['services.api_auth.allow_get' => true]);
    }

    // password default UserFactory = "password"

    public function test_unknown_email_returns_401_not_500(): void
    {
        $this->postJson(self::URL, ['email' => 'tidak.ada@example.com', 'password' => 'password'])
            ->assertStatus(401)
            ->assertJson(['status' => 'error', 'message' => 'Invalid credentials']);
    }

    public function test_non_admin_with_correct_password_gets_same_message_as_wrong_password(): void
    {
        $student = $this->makeUser('student');
        $admin = $this->makeUser('admin');

        $nonAdmin = $this->postJson(self::URL, ['email' => $student->email, 'password' => 'password']);
        $wrongPassword = $this->postJson(self::URL, ['email' => $admin->email, 'password' => 'salah-total']);
        $unknown = $this->postJson(self::URL, ['email' => 'x@example.com', 'password' => 'password']);

        foreach ([$nonAdmin, $wrongPassword, $unknown] as $response) {
            $response->assertStatus(401);
        }

        $this->assertSame($wrongPassword->json(), $nonAdmin->json(), 'Respons non-admin harus identik dengan password salah');
        $this->assertSame($wrongPassword->json(), $unknown->json(), 'Respons email tak terdaftar harus identik');
        $this->assertSame('Invalid credentials', $nonAdmin->json('message'));
    }

    public function test_admin_with_correct_password_gets_token_via_post(): void
    {
        $admin = $this->makeUser('admin');

        $this->postJson(self::URL, ['email' => $admin->email, 'password' => 'password'])
            ->assertOk()
            ->assertJson(['status' => 'success'])
            ->assertJsonStructure(['token']);
    }

    public function test_legacy_get_login_still_works_for_admin(): void
    {
        $admin = $this->makeUser('admin');

        $this->getJson(self::URL . '?email=' . urlencode($admin->email) . '&password=password')
            ->assertOk()->assertJsonStructure(['token']);
    }

    public function test_sixth_attempt_within_a_minute_is_throttled(): void
    {
        $payload = ['email' => 'tidak.ada@example.com', 'password' => 'salah'];

        for ($i = 1; $i <= 5; $i++) {
            $this->postJson(self::URL, $payload)->assertStatus(401);
        }

        $this->postJson(self::URL, $payload)->assertStatus(429);
    }

    public function test_get_and_post_share_the_same_throttle_budget(): void
    {
        $payload = ['email' => 'tidak.ada@example.com', 'password' => 'salah'];

        for ($i = 1; $i <= 3; $i++) {
            $this->postJson(self::URL, $payload)->assertStatus(401);
        }
        for ($i = 1; $i <= 2; $i++) {
            $this->getJson(self::URL . '?' . http_build_query($payload))->assertStatus(401);
        }

        $this->getJson(self::URL . '?' . http_build_query($payload))->assertStatus(429);
    }

    public function test_missing_fields_fail_validation(): void
    {
        $this->postJson(self::URL, [])->assertStatus(422)->assertJsonValidationErrors(['email', 'password']);
    }
}
