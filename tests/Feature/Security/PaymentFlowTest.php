<?php

namespace Tests\Feature\Security;

use App\Livewire\Admin\TransactionManager;
use App\Models\Bundle;
use App\Models\Enrollment;
use App\Models\PromoCode;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\AdminPaymentReceivedNotification;
use App\Notifications\InstructorNewEnrollmentNotification;
use App\Notifications\NewEnrollmentNotification;
use App\Notifications\PaymentInvoiceNotification;
use App\Services\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Paket B4 (H4): satu jalur "lunas" yang idempoten. Webhook Midtrans, redirect pembeli, sinkronisasi
 * dan aksi manual admin semuanya lewat CheckoutService::applyGatewayStatus.
 */
class PaymentFlowTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const SERVER_KEY = 'SB-Mid-server-test';

    /** Isi yang dikembalikan API status Midtrans (bisa diubah di tengah tes). */
    private array $gatewayBody = [];
    private int $gatewayHttpStatus = 200;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.midtrans.server_key' => self::SERVER_KEY, 'services.midtrans.is_production' => false]);
        Notification::fake();
        Http::fake(fn () => Http::response($this->gatewayBody, $this->gatewayHttpStatus));
    }

    // ------------------------------------------------------------------ Helper

    private function admin(): User
    {
        return $this->makeUser('admin');
    }

    private function trx(User $buyer, $course, array $attributes = []): Transaction
    {
        return Transaction::create(array_merge([
            'user_id' => $buyer->id,
            'course_id' => $course?->id,
            'code' => Transaction::generateCode('TRX'),
            'original_amount' => 150000,
            'amount' => 150000,
            'discount_amount' => 0,
            'status' => 'pending',
            'snap_token' => 'tok-test',
        ], $attributes));
    }

    private function promo(int $used = 0): PromoCode
    {
        return PromoCode::create([
            'code' => 'HEMAT10', 'slug' => 'hemat10', 'name' => 'Hemat', 'value' => 10, 'is_percentage' => true,
            'is_active' => true, 'used_count' => $used, 'start_date' => now()->subDay(), 'end_date' => now()->addDay(),
        ]);
    }

    /** Atur apa yang dijawab API status Midtrans. */
    private function gateway(Transaction $trx, string $status, array $extra = []): void
    {
        $this->gatewayHttpStatus = 200;
        $this->gatewayBody = array_merge([
            'status_code' => '200',
            'transaction_id' => 'mid-'.$trx->id,
            'order_id' => $trx->code,
            'gross_amount' => number_format((float) $trx->amount, 2, '.', ''),
            'payment_type' => 'bank_transfer',
            'transaction_status' => $status,
            'fraud_status' => 'accept',
        ], $extra);
    }

    /** Kirim webhook bertanda tangan benar untuk $trx dengan status $status. */
    private function webhook(Transaction $trx, string $status, ?string $gross = null, ?string $signature = null)
    {
        $gross ??= number_format((float) $trx->amount, 2, '.', '');
        $code = '200';
        $payload = [
            'order_id' => $trx->code,
            'status_code' => $code,
            'gross_amount' => $gross,
            'transaction_status' => $status,
            'payment_type' => 'bank_transfer',
            'signature_key' => $signature ?? hash('sha512', $trx->code.$code.$gross.self::SERVER_KEY),
        ];

        return $this->postJson(route('midtrans.callback'), $payload);
    }

    private function assertPaidOnceFor(User $buyer, User $admin): void
    {
        Notification::assertSentToTimes($buyer, PaymentInvoiceNotification::class, 1);
        Notification::assertSentToTimes($admin, AdminPaymentReceivedNotification::class, 1);
    }

    // ------------------------------------------------------------------ 1. Tanda tangan

    public function test_invalid_signature_returns_403_and_changes_nothing(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->trx($buyer, $this->makeCourse());
        $this->gateway($trx, 'settlement');

        $this->webhook($trx, 'settlement', null, 'salah')->assertForbidden();
        $this->postJson(route('midtrans.callback'), ['order_id' => $trx->code])->assertForbidden();

        $this->assertSame('pending', $trx->fresh()->status);
        $this->assertSame(0, Enrollment::count());
        Http::assertNothingSent();
    }

    public function test_unknown_order_returns_404(): void
    {
        $buyer = $this->makeUser('student');
        $ghost = new Transaction(['code' => 'TRX-TIDAK-ADA', 'amount' => 1000]);

        $this->webhook($ghost, 'settlement')->assertNotFound();
    }

    // ------------------------------------------------------------------ 2. Settlement

    public function test_settlement_marks_paid_enrolls_and_notifies(): void
    {
        $admin = $this->admin();
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse();
        $trx = $this->trx($buyer, $course);
        $this->gateway($trx, 'settlement');

        $this->webhook($trx, 'settlement')->assertOk()->assertJson(['message' => 'OK', 'result' => 'paid']);

        $fresh = $trx->fresh();
        $this->assertSame('paid', $fresh->status);
        $this->assertSame('bank_transfer', $fresh->payment_type);
        $this->assertSame('settlement', $fresh->raw_response['transaction_status']); // respons terverifikasi, bukan body request
        $this->assertSame('active', Enrollment::where('user_id', $buyer->id)->where('course_id', $course->id)->value('status'));

        $this->assertPaidOnceFor($buyer, $admin);
        Notification::assertSentToTimes($buyer, NewEnrollmentNotification::class, 1);
        Notification::assertSentToTimes($course->instructor, InstructorNewEnrollmentNotification::class, 1);
    }

    public function test_settlement_with_promo_records_usage_exactly_once(): void
    {
        $this->admin();
        $buyer = $this->makeUser('student');
        $promo = $this->promo(used: 4);
        $trx = $this->trx($buyer, $this->makeCourse(), [
            'promo_code_id' => $promo->id, 'amount' => 135000, 'discount_amount' => 15000,
        ]);
        $this->gateway($trx, 'settlement');

        $this->webhook($trx, 'settlement')->assertOk();

        $this->assertSame(1, DB::table('promo_code_usage')->where('transaction_id', $trx->id)->count());
        $this->assertSame(5, $promo->fresh()->used_count);
    }

    public function test_capture_with_accept_is_paid_but_challenge_stays_pending(): void
    {
        $this->admin();
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse();

        $ok = $this->trx($buyer, $course);
        $this->gateway($ok, 'capture');
        $this->webhook($ok, 'capture')->assertOk();
        $this->assertSame('paid', $ok->fresh()->status);

        $buyer2 = $this->makeUser('student');
        $challenge = $this->trx($buyer2, $course);
        $this->gateway($challenge, 'capture', ['fraud_status' => 'challenge']);
        $this->webhook($challenge, 'capture')->assertOk();
        $this->assertSame('pending', $challenge->fresh()->status);
        $this->assertSame(0, Enrollment::where('user_id', $buyer2->id)->count());
    }

    // ------------------------------------------------------------------ 3 & 4. Webhook + redirect, kedua urutan

    public function test_webhook_then_success_page_does_not_double_effects(): void
    {
        $admin = $this->admin();
        $buyer = $this->makeUser('student');
        $promo = $this->promo(used: 0);
        $trx = $this->trx($buyer, $this->makeCourse(), ['promo_code_id' => $promo->id, 'amount' => 135000, 'discount_amount' => 15000]);
        $this->gateway($trx, 'settlement');

        $this->webhook($trx, 'settlement')->assertOk();
        $this->actingAs($buyer)->get(route('checkout.success', $trx->code))->assertOk();

        $this->assertPaidOnceFor($buyer, $admin);
        Notification::assertSentToTimes($buyer, NewEnrollmentNotification::class, 1);
        $this->assertSame(1, $promo->fresh()->used_count);
        $this->assertSame(1, DB::table('promo_code_usage')->where('transaction_id', $trx->id)->count());
    }

    public function test_success_page_then_webhook_does_not_double_effects(): void
    {
        $admin = $this->admin();
        $buyer = $this->makeUser('student');
        $promo = $this->promo(used: 0);
        $trx = $this->trx($buyer, $this->makeCourse(), ['promo_code_id' => $promo->id, 'amount' => 135000, 'discount_amount' => 15000]);
        $this->gateway($trx, 'settlement');

        $this->actingAs($buyer)->get(route('checkout.success', $trx->code))->assertOk();
        $this->webhook($trx, 'settlement')->assertOk()->assertJson(['result' => 'already_paid']);

        $this->assertPaidOnceFor($buyer, $admin);
        Notification::assertSentToTimes($buyer, NewEnrollmentNotification::class, 1);
        $this->assertSame(1, $promo->fresh()->used_count);
    }

    public function test_free_transaction_via_full_promo_is_paid_without_calling_midtrans(): void
    {
        $admin = $this->admin();
        $buyer = $this->makeUser('student');
        $promo = $this->promo();
        $course = $this->makeCourse();
        $trx = $this->trx($buyer, $course, [
            'promo_code_id' => $promo->id, 'amount' => 0, 'discount_amount' => 150000, 'snap_token' => null,
        ]);

        $this->actingAs($buyer)->get(route('checkout.success', $trx->code))->assertOk();

        $fresh = $trx->fresh();
        $this->assertSame('paid', $fresh->status);
        $this->assertSame('free', $fresh->payment_type);
        $this->assertSame(1, $promo->fresh()->used_count);
        $this->assertTrue(Enrollment::where('user_id', $buyer->id)->where('course_id', $course->id)->exists());
        $this->assertPaidOnceFor($buyer, $admin);
        Http::assertNothingSent();
    }

    // ------------------------------------------------------------------ 5. Status turun setelah lunas

    public function test_late_non_paid_statuses_never_downgrade_paid(): void
    {
        $this->admin();
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse();
        $trx = $this->trx($buyer, $course);
        $this->gateway($trx, 'settlement');
        $this->webhook($trx, 'settlement')->assertOk();

        foreach (['expire', 'cancel', 'pending', 'deny'] as $late) {
            $this->gateway($trx, $late);
            $this->webhook($trx, $late)->assertOk()->assertJson(['result' => 'already_paid']);

            $this->assertSame('paid', $trx->fresh()->status, "status turun karena '{$late}'");
        }

        $this->assertTrue(Enrollment::where('user_id', $buyer->id)->where('course_id', $course->id)->exists());
    }

    public function test_legacy_success_status_counts_as_paid_and_is_not_overwritten(): void
    {
        $this->admin();
        $buyer = $this->makeUser('student');
        $trx = $this->trx($buyer, $this->makeCourse(), ['status' => 'success']);
        $this->gateway($trx, 'expire');

        $this->assertTrue($trx->isPaid());
        $this->webhook($trx, 'expire')->assertOk()->assertJson(['result' => 'already_paid']);
        $this->assertSame('success', $trx->fresh()->status);
    }

    // ------------------------------------------------------------------ 6. Bayar terlambat

    public function test_settlement_after_expired_becomes_paid(): void
    {
        $this->admin();
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse();
        $trx = $this->trx($buyer, $course, ['status' => 'expired']);
        $this->gateway($trx, 'settlement');

        $this->webhook($trx, 'settlement')->assertOk();

        $this->assertSame('paid', $trx->fresh()->status);
        $this->assertTrue(Enrollment::where('user_id', $buyer->id)->where('course_id', $course->id)->exists());
    }

    public function test_non_paid_gateway_statuses_map_to_expected_local_status(): void
    {
        $this->admin();
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse();

        foreach (['expire' => 'expired', 'cancel' => 'cancelled', 'deny' => 'failed', 'failure' => 'failed', 'pending' => 'pending'] as $gw => $local) {
            $trx = $this->trx($buyer, $course, ['status' => $gw === 'pending' ? 'failed' : 'pending']);
            $this->gateway($trx, $gw);
            $this->webhook($trx, $gw)->assertOk();

            $this->assertSame($local, $trx->fresh()->status, "gateway '{$gw}'");
        }

        $this->assertSame(0, Enrollment::count());
    }

    public function test_refund_after_paid_is_logged_but_not_applied(): void
    {
        Log::spy();
        $this->admin();
        $buyer = $this->makeUser('student');
        $trx = $this->trx($buyer, $this->makeCourse(), ['status' => 'paid']);
        $this->gateway($trx, 'refund');

        $this->webhook($trx, 'refund')->assertOk()->assertJson(['result' => 'already_paid']);

        $this->assertSame('paid', $trx->fresh()->status);
        Log::shouldHaveReceived('warning')->withArgs(fn ($msg) => str_contains($msg, 'ditinjau manual'))->once();
    }

    // ------------------------------------------------------------------ 7. Nominal

    public function test_underpayment_does_not_grant_access_and_logs_critical(): void
    {
        Log::spy();
        $this->admin();
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse();
        $trx = $this->trx($buyer, $course, ['amount' => 150000]);
        $this->gateway($trx, 'settlement', ['gross_amount' => '100000.00']);

        $this->webhook($trx, 'settlement', '100000.00')->assertOk()->assertJson(['result' => 'underpaid']);

        $this->assertSame('pending', $trx->fresh()->status);
        $this->assertSame(0, Enrollment::count());
        Notification::assertNothingSent();
        Log::shouldHaveReceived('critical')->once();
    }

    public function test_overpayment_is_accepted(): void
    {
        $this->admin();
        $buyer = $this->makeUser('student');
        $trx = $this->trx($buyer, $this->makeCourse(), ['amount' => 150000]);
        $this->gateway($trx, 'settlement', ['gross_amount' => '160000.00']);

        $this->webhook($trx, 'settlement', '160000.00')->assertOk()->assertJson(['result' => 'paid']);

        $this->assertSame('paid', $trx->fresh()->status);
    }

    // ------------------------------------------------------------------ 8. Bundle

    public function test_bundle_transaction_enrolls_all_courses_without_error(): void
    {
        $admin = $this->admin();
        $buyer = $this->makeUser('student');
        $courseA = $this->makeCourse();
        $courseB = $this->makeCourse();
        $bundle = Bundle::create(['title' => 'Paket Hemat', 'slug' => 'paket-hemat', 'price' => 150000, 'is_active' => true]);
        $bundle->courses()->attach([$courseA->id, $courseB->id]);

        $trx = $this->trx($buyer, null, ['bundle_id' => $bundle->id, 'code' => Transaction::generateCode('BDL')]);
        $this->gateway($trx, 'settlement');

        $this->webhook($trx, 'settlement')->assertOk()->assertJson(['result' => 'paid']);

        $this->assertSame('paid', $trx->fresh()->status);
        $this->assertSame(2, Enrollment::where('user_id', $buyer->id)->count());
        $this->assertTrue(Enrollment::where('user_id', $buyer->id)->where('course_id', $courseA->id)->exists());
        $this->assertTrue(Enrollment::where('user_id', $buyer->id)->where('course_id', $courseB->id)->exists());
        Notification::assertSentToTimes($buyer, NewEnrollmentNotification::class, 2);
        $this->assertPaidOnceFor($buyer, $admin);
    }

    // ------------------------------------------------------------------ 9. Enrollment cancelled

    public function test_payment_reactivates_cancelled_enrollment_and_notifies(): void
    {
        $this->admin();
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse();
        $this->enroll($buyer, $course, 'cancelled');
        $trx = $this->trx($buyer, $course);
        $this->gateway($trx, 'settlement');

        $this->webhook($trx, 'settlement')->assertOk();

        $this->assertSame('active', Enrollment::where('user_id', $buyer->id)->where('course_id', $course->id)->value('status'));
        $this->assertSame(1, Enrollment::where('user_id', $buyer->id)->count());
        Notification::assertSentToTimes($buyer, NewEnrollmentNotification::class, 1);
    }

    public function test_payment_does_not_renotify_when_user_is_already_enrolled(): void
    {
        $admin = $this->admin();
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse();
        $this->enroll($buyer, $course, 'active');
        $trx = $this->trx($buyer, $course);
        $this->gateway($trx, 'settlement');

        $this->webhook($trx, 'settlement')->assertOk();

        Notification::assertNotSentTo($buyer, NewEnrollmentNotification::class);
        $this->assertPaidOnceFor($buyer, $admin); // invoice tetap dikirim
    }

    // ------------------------------------------------------------------ 10 & 11. Kegagalan

    public function test_midtrans_status_api_failure_returns_503_and_changes_nothing(): void
    {
        $this->admin();
        $buyer = $this->makeUser('student');
        $trx = $this->trx($buyer, $this->makeCourse());
        $this->gatewayBody = [];
        $this->gatewayHttpStatus = 500;

        $this->webhook($trx, 'settlement')->assertStatus(503);

        $this->assertSame('pending', $trx->fresh()->status);
        $this->assertSame(0, Enrollment::count());
    }

    public function test_internal_exception_returns_500_without_leaking_message(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->trx($buyer, $this->makeCourse());

        $this->mock(CheckoutService::class, function ($mock) {
            $mock->shouldReceive('fetchMidtransStatus')->andThrow(new \RuntimeException('rahasia-internal-xyz'));
        });

        $response = $this->webhook($trx, 'settlement');

        $response->assertStatus(500);
        $this->assertStringNotContainsString('rahasia-internal-xyz', $response->getContent());
        $response->assertJson(['message' => 'Internal error']);
    }

    // ------------------------------------------------------------------ 12. Idempotensi langsung

    public function test_apply_gateway_status_twice_is_idempotent(): void
    {
        $admin = $this->admin();
        $buyer = $this->makeUser('student');
        $promo = $this->promo();
        $trx = $this->trx($buyer, $this->makeCourse(), ['promo_code_id' => $promo->id, 'amount' => 135000, 'discount_amount' => 15000]);
        $service = app(CheckoutService::class);
        $payload = ['transaction_status' => 'settlement', 'gross_amount' => '135000.00', 'payment_type' => 'qris'];

        $this->assertSame('paid', $service->applyGatewayStatus($trx, $payload));
        $this->assertSame('already_paid', $service->applyGatewayStatus($trx, $payload));

        $this->assertPaidOnceFor($buyer, $admin);
        Notification::assertSentToTimes($buyer, NewEnrollmentNotification::class, 1);
        $this->assertSame(1, $promo->fresh()->used_count);
        $this->assertSame(1, Enrollment::where('user_id', $buyer->id)->count());
    }

    public function test_promo_usage_row_prevents_double_count_even_if_status_was_reset(): void
    {
        $this->admin();
        $buyer = $this->makeUser('student');
        $promo = $this->promo();
        $trx = $this->trx($buyer, $this->makeCourse(), ['promo_code_id' => $promo->id, 'amount' => 135000, 'discount_amount' => 15000]);
        $service = app(CheckoutService::class);
        $payload = ['transaction_status' => 'settlement', 'gross_amount' => '135000.00'];

        $service->applyGatewayStatus($trx, $payload);
        $trx->forceFill(['status' => 'pending'])->save(); // mis. admin salah mengembalikan status

        $service->applyGatewayStatus($trx, $payload);

        $this->assertSame(1, $promo->fresh()->used_count);
        $this->assertSame(1, DB::table('promo_code_usage')->where('transaction_id', $trx->id)->count());
    }

    // ------------------------------------------------------------------ Admin manual

    public function test_admin_manual_paid_uses_same_path_and_is_idempotent(): void
    {
        $admin = $this->admin();
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse();
        $promo = $this->promo();
        $trx = $this->trx($buyer, $course, ['promo_code_id' => $promo->id, 'amount' => 135000, 'discount_amount' => 15000]);

        $component = Livewire::actingAs($admin)->test(TransactionManager::class)
            ->call('openStatusModal', $trx->id)
            ->set('newStatus', 'paid')
            ->set('statusNote', 'Transfer manual terkonfirmasi')
            ->call('updateStatus');

        $fresh = $trx->fresh();
        $this->assertSame('paid', $fresh->status);
        $this->assertSame('manual', $fresh->payment_type);
        $this->assertStringContainsString('Manual oleh admin #'.$admin->id, $fresh->raw_response['status_message']);
        $this->assertTrue(Enrollment::where('user_id', $buyer->id)->where('course_id', $course->id)->exists());
        $this->assertSame(1, $promo->fresh()->used_count);

        // Admin menekan lagi: tidak ada efek ganda.
        $component->call('openStatusModal', $trx->id)->set('newStatus', 'success')->call('updateStatus');

        $this->assertSame('paid', $trx->fresh()->status); // 'success' tidak pernah ditulis lagi
        $this->assertPaidOnceFor($buyer, $admin);
        $this->assertSame(1, $promo->fresh()->used_count);
    }

    public function test_admin_cannot_delete_paid_transactions_of_either_spelling(): void
    {
        $admin = $this->admin();
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse();
        $paid = $this->trx($buyer, $course, ['status' => 'paid']);
        $legacy = $this->trx($buyer, $course, ['status' => 'success']);
        $pending = $this->trx($buyer, $course);

        $component = Livewire::actingAs($admin)->test(TransactionManager::class);
        $component->call('deleteTransaction', $paid->id)->call('deleteTransaction', $legacy->id)->call('deleteTransaction', $pending->id);

        $this->assertDatabaseHas('transactions', ['id' => $paid->id]);
        $this->assertDatabaseHas('transactions', ['id' => $legacy->id]);
        $this->assertDatabaseMissing('transactions', ['id' => $pending->id]);
    }

    // ------------------------------------------------------------------ Pemetaan status

    public function test_status_from_gateway_mapping(): void
    {
        $this->assertSame('paid', Transaction::statusFromGateway('settlement'));
        $this->assertSame('paid', Transaction::statusFromGateway('capture', 'accept'));
        $this->assertSame('pending', Transaction::statusFromGateway('capture', 'challenge'));
        $this->assertSame('pending', Transaction::statusFromGateway('pending'));
        $this->assertSame('pending', Transaction::statusFromGateway('authorize'));
        $this->assertSame('failed', Transaction::statusFromGateway('deny'));
        $this->assertSame('failed', Transaction::statusFromGateway('failure'));
        $this->assertSame('cancelled', Transaction::statusFromGateway('cancel'));
        $this->assertSame('expired', Transaction::statusFromGateway('expire'));
        $this->assertNull(Transaction::statusFromGateway('refund'));
        $this->assertNull(Transaction::statusFromGateway('chargeback'));
        $this->assertNull(Transaction::statusFromGateway(''));
    }
}
