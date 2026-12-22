<?php

namespace Tests\Feature;

use App\Models\Bundle;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\AbandonedCheckoutReminderNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

class AbandonedCheckoutReminderTest extends TestCase
{
    use BuildsLmsFixtures;
    use RefreshDatabase;

    private const COMMAND = 'checkout:remind-abandoned';

    public function test_dry_run_and_ineligible_transactions_do_not_send_or_record_reminders(): void
    {
        $this->freezeTime();
        Notification::fake();
        $eligible = $this->transaction(60, ['invoice_requested' => true]);
        $recent = $this->transaction(59);
        $paid = $this->transaction(90, ['status' => 'paid']);
        $review = $this->transaction(90, ['needs_review_at' => now()]);
        $cancelled = $this->transaction(90, ['status' => 'cancelled']);

        $this->artisan(self::COMMAND, ['--dry-run' => true])->expectsOutputToContain('1 transaksi memenuhi syarat')->assertSuccessful();
        Notification::assertNothingSent();
        $this->assertNull($eligible->fresh()->checkout_reminded_1h_at);

        $this->artisan(self::COMMAND)->assertSuccessful();
        Notification::assertSentToTimes($eligible->user, AbandonedCheckoutReminderNotification::class, 1);
        foreach ([$recent, $paid, $review, $cancelled] as $excluded) {
            Notification::assertNotSentTo($excluded->user, AbandonedCheckoutReminderNotification::class);
            $this->assertNull($excluded->fresh()->checkout_reminded_1h_at);
            $this->assertNull($excluded->fresh()->checkout_reminded_24h_at);
        }
    }

    public function test_reminders_are_idempotent_and_only_the_current_stage_is_sent(): void
    {
        $this->freezeTime();
        Notification::fake();
        $transaction = $this->transaction(60);

        $this->artisan(self::COMMAND)->assertSuccessful();
        $this->artisan(self::COMMAND)->assertSuccessful();
        Notification::assertSentToTimes($transaction->user, AbandonedCheckoutReminderNotification::class, 1);
        Notification::assertSentTo($transaction->user, AbandonedCheckoutReminderNotification::class,
            fn ($notification) => $notification->afterHours === 1 && $notification->via($transaction->user) === ['mail']);

        $this->travel(23)->hours();
        $older = $this->transaction(24 * 60);
        $this->artisan(self::COMMAND)->assertSuccessful();
        $this->artisan(self::COMMAND)->assertSuccessful();
        Notification::assertSentToTimes($transaction->user, AbandonedCheckoutReminderNotification::class, 2);
        Notification::assertSentToTimes($older->user, AbandonedCheckoutReminderNotification::class, 1);
        Notification::assertSentTo($older->user, AbandonedCheckoutReminderNotification::class,
            fn ($notification) => $notification->afterHours === 24);
        $this->assertNull($older->fresh()->checkout_reminded_1h_at);
        $this->assertNotNull($older->fresh()->checkout_reminded_24h_at);
    }

    public function test_worker_rechecks_status_and_first_reminder_window_before_sending(): void
    {
        $this->freezeTime();
        $transaction = $this->transaction(75);
        $reminder = new AbandonedCheckoutReminderNotification($transaction->id, 1);

        $this->assertTrue($reminder->shouldSend($transaction->user, 'mail'));
        $message = $reminder->toMail($transaction->user);
        $this->assertSame(route('payment.show', $transaction->code), $message->actionUrl);

        $this->travel(24)->hours();
        $this->assertFalse($reminder->shouldSend($transaction->user, 'mail'));

        $second = new AbandonedCheckoutReminderNotification($transaction->id, 24);
        $this->assertTrue($second->shouldSend($transaction->user, 'mail'));
        $this->assertSame(route('checkout.show', $transaction->course->slug), $second->toMail($transaction->user)->actionUrl);

        $transaction->update(['needs_review_at' => now()]);
        $this->assertFalse($second->shouldSend($transaction->user, 'mail'));
        $transaction->update(['needs_review_at' => null, 'status' => 'paid']);
        $this->assertFalse($second->shouldSend($transaction->user, 'mail'));
    }

    public function test_second_reminder_ends_at_48_hours_for_the_command_and_worker(): void
    {
        $this->freezeTime();
        Notification::fake();
        $atDeadline = $this->transaction(48 * 60);
        $threeDays = $this->transaction(3 * 24 * 60);
        $oldCheckout = $this->transaction(200 * 24 * 60);

        $this->artisan(self::COMMAND, ['--dry-run' => true])
            ->expectsOutputToContain('1 transaksi memenuhi syarat')
            ->assertSuccessful();
        $this->artisan(self::COMMAND)->assertSuccessful();
        Notification::assertSentToTimes($atDeadline->user, AbandonedCheckoutReminderNotification::class, 1);

        foreach ([$threeDays, $oldCheckout] as $stale) {
            Notification::assertNotSentTo($stale->user, AbandonedCheckoutReminderNotification::class);
            $this->assertNull($stale->fresh()->checkout_reminded_24h_at);
            $this->assertFalse((new AbandonedCheckoutReminderNotification($stale->id, 24))->shouldSend($stale->user, 'mail'));
        }

        $reminder = new AbandonedCheckoutReminderNotification($atDeadline->id, 24);
        $this->assertTrue($reminder->shouldSend($atDeadline->user, 'mail'));
        $this->travel(1)->seconds();
        $this->assertFalse($reminder->shouldSend($atDeadline->user, 'mail'));
    }

    public function test_access_granted_after_queueing_suppresses_reminders_from_the_command_and_worker(): void
    {
        $this->freezeTime();
        Notification::fake();
        $manual = $this->transaction(90);
        $viaWebsite = $this->transaction(100);
        $expired = $this->transaction(110);
        $manualNotification = new AbandonedCheckoutReminderNotification($manual->id, 1);
        $externalNotification = new AbandonedCheckoutReminderNotification($viaWebsite->id, 1);

        $this->assertTrue($manualNotification->shouldSend($manual->user, 'mail'));
        $this->assertTrue($externalNotification->shouldSend($viaWebsite->user, 'mail'));

        $this->enroll($manual->user, $manual->course);
        $this->enroll($expired->user, $expired->course)->update(['expires_at' => now()->subDay()]);
        $this->seedRoles();
        config(['services.lms.api_key' => 'uji-pengingat-akses-course']);
        $this->postJson('/api/v1/enroll', [
            'name' => $viaWebsite->user->name,
            'email' => $viaWebsite->user->email,
            'course_id' => $viaWebsite->course_id,
        ], ['X-API-KEY' => 'uji-pengingat-akses-course'])->assertOk();

        $this->assertFalse($manualNotification->shouldSend($manual->user, 'mail'));
        $this->assertFalse($externalNotification->shouldSend($viaWebsite->user, 'mail'));

        $this->artisan(self::COMMAND, ['--dry-run' => true])
            ->expectsOutputToContain('1 transaksi memenuhi syarat')
            ->assertSuccessful();
        $this->artisan(self::COMMAND)->assertSuccessful();
        Notification::assertSentToTimes($expired->user, AbandonedCheckoutReminderNotification::class, 1);
        Notification::assertNotSentTo($manual->user, AbandonedCheckoutReminderNotification::class);
        Notification::assertNotSentTo($viaWebsite->user, AbandonedCheckoutReminderNotification::class);
    }

    public function test_only_the_latest_checkout_can_be_reminded_for_the_same_buyer_and_course(): void
    {
        $this->freezeTime();
        Notification::fake();
        $supersededByPaid = $this->transaction(120);
        $supersededByCancelled = $this->transaction(120);
        $sameSecond = $this->transaction(120);
        $olderNotification = new AbandonedCheckoutReminderNotification($sameSecond->id, 1);
        $this->assertTrue($olderNotification->shouldSend($sameSecond->user, 'mail'));

        $this->transaction(90, ['user_id' => $supersededByPaid->user_id, 'course_id' => $supersededByPaid->course_id, 'status' => 'paid']);
        $this->transaction(80, ['user_id' => $supersededByCancelled->user_id, 'course_id' => $supersededByCancelled->course_id, 'status' => 'cancelled']);
        $latest = $this->transaction(120, ['user_id' => $sameSecond->user_id, 'course_id' => $sameSecond->course_id]);
        $otherCourse = $this->transaction(90, ['user_id' => $sameSecond->user_id]);
        $otherBuyer = $this->transaction(90, ['course_id' => $sameSecond->course_id]);

        $this->artisan(self::COMMAND, ['--dry-run' => true])
            ->expectsOutputToContain('3 transaksi memenuhi syarat')
            ->assertSuccessful();
        $this->artisan(self::COMMAND)->assertSuccessful();
        foreach ([$supersededByPaid, $supersededByCancelled, $sameSecond] as $superseded) {
            $this->assertNull($superseded->fresh()->checkout_reminded_1h_at);
            $this->assertFalse((new AbandonedCheckoutReminderNotification($superseded->id, 1))->shouldSend($superseded->user, 'mail'));
        }

        $this->assertFalse($olderNotification->shouldSend($sameSecond->user, 'mail'));
        foreach ([$latest, $otherCourse, $otherBuyer] as $eligible) {
            Notification::assertSentTo($eligible->user, AbandonedCheckoutReminderNotification::class,
                fn ($notification) => $notification->transactionId === $eligible->id);
        }
    }

    public function test_a_paid_bundle_or_newer_bundle_checkout_suppresses_reminders_for_that_bundle(): void
    {
        $this->freezeTime();
        Notification::fake();
        $bundle = Bundle::create(['title' => 'Paket Uji', 'slug' => 'paket-uji', 'price' => 299000, 'is_active' => true]);
        $paidBuyer = $this->transaction(150, ['bundle_id' => $bundle->id, 'course_id' => null]);
        $newerBuyer = $this->transaction(120, ['bundle_id' => $bundle->id, 'course_id' => null]);
        $notification = new AbandonedCheckoutReminderNotification($paidBuyer->id, 1);
        $this->assertTrue($notification->shouldSend($paidBuyer->user, 'mail'));

        $this->transaction(180, [
            'user_id' => $paidBuyer->user_id, 'bundle_id' => $bundle->id, 'course_id' => null, 'status' => 'paid',
        ]);
        $latest = $this->transaction(90, ['user_id' => $newerBuyer->user_id, 'bundle_id' => $bundle->id, 'course_id' => null]);

        $this->assertFalse($notification->shouldSend($paidBuyer->user, 'mail'));
        $this->assertFalse((new AbandonedCheckoutReminderNotification($newerBuyer->id, 1))->shouldSend($newerBuyer->user, 'mail'));

        $this->artisan(self::COMMAND, ['--dry-run' => true])
            ->expectsOutputToContain('1 transaksi memenuhi syarat')
            ->assertSuccessful();
        $this->artisan(self::COMMAND)->assertSuccessful();
        Notification::assertNotSentTo($paidBuyer->user, AbandonedCheckoutReminderNotification::class);
        Notification::assertSentTo($latest->user, AbandonedCheckoutReminderNotification::class,
            fn ($notification) => $notification->transactionId === $latest->id);
        $this->assertNull($newerBuyer->fresh()->checkout_reminded_1h_at);
    }

    public function test_database_queue_respects_limit_spacing_and_backpressure(): void
    {
        $this->freezeTime();
        config(['queue.default' => 'database', 'queue.reminder_spacing_seconds' => 180]);

        $first = $this->transaction(120);
        $second = $this->transaction(100);
        $third = $this->transaction(90);

        $this->artisan(self::COMMAND, ['--limit' => 2])->assertSuccessful();
        $this->assertSame([now()->timestamp, now()->addSeconds(180)->timestamp],
            DB::table('jobs')->orderBy('id')->pluck('available_at')->map(fn ($value) => (int) $value)->all());
        $this->assertNotNull($first->fresh()->checkout_reminded_1h_at);
        $this->assertNotNull($second->fresh()->checkout_reminded_1h_at);

        $this->artisan(self::COMMAND)->expectsOutputToContain('masih berada di antrean')->assertSuccessful();
        $this->assertDatabaseCount('jobs', 2);
        $this->assertNull($third->fresh()->checkout_reminded_1h_at);
    }

    private function transaction(int $minutesAgo, array $attributes = []): Transaction
    {
        $attributes['user_id'] ??= User::factory()->create()->id;
        if (! array_key_exists('course_id', $attributes)) {
            $attributes['course_id'] = $this->makeCourse(null, ['price' => 299000])->id;
        }

        return Transaction::forceCreate($attributes + [
            'code' => 'TEST-'.Str::random(12),
            'status' => 'pending',
            'amount' => 299000,
            'created_at' => now()->subMinutes($minutesAgo),
        ]);
    }
}
