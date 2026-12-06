<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Paket A1: route debug /test-notification (sleep + email sungguhan) tidak boleh ada lagi.
 */
class DebugRoutesRemovedTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    public function test_test_notification_route_is_gone_for_guests_and_logged_in_users(): void
    {
        $this->get('/test-notification')->assertNotFound();

        $this->actingAs($this->makeUser('student'))->get('/test-notification')->assertNotFound();
    }

    public function test_error_log_is_not_tracked_and_is_ignored(): void
    {
        $this->assertFileDoesNotExist(public_path('error_log'));
        $this->assertStringContainsString("\nerror_log\n", file_get_contents(base_path('.gitignore')));
    }
}
