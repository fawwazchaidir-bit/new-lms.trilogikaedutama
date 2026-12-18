<?php

namespace Tests\Feature;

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
        return Transaction::forceCreate($attributes + [
            'user_id' => User::factory()->create()->id,
            'course_id' => $this->makeCourse(null, ['price' => 299000])->id,
            'code' => 'TEST-'.Str::random(12),
            'status' => 'pending',
            'amount' => 299000,
            'created_at' => now()->subMinutes($minutesAgo),
        ]);
    }
}
