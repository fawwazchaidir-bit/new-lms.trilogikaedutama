<?php

namespace Tests\Feature\Security;

use App\Livewire\Payment\Show;
use App\Models\PromoCode;
use App\Models\Transaction;
use App\Services\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Paket B2 (H3): halaman pembayaran dan halaman sukses hanya untuk pemilik transaksi (atau admin);
 * kode transaksi tidak lagi bisa ditebak dan tidak memanjang.
 */
class TransactionOwnershipTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private function pendingTransaction($owner, string $status = 'pending'): Transaction
    {
        $course = $this->makeCourse(null, ['price' => 150000]);

        return Transaction::create([
            'user_id' => $owner->id,
            'course_id' => $course->id,
            'code' => Transaction::generateCode('TRX'),
            'original_amount' => 150000,
            'amount' => 150000,
            'discount_amount' => 0,
            'status' => $status,
            'snap_token' => 'tok-test',
        ]);
    }

    // ------------------------------------------------------------------ Halaman pembayaran

    public function test_owner_can_open_payment_page(): void
    {
        $owner = $this->makeUser('student');
        $trx = $this->pendingTransaction($owner);

        $this->actingAs($owner)->get(route('payment.show', $trx->code))->assertOk();
    }

    public function test_other_user_gets_404_on_payment_page(): void
    {
        $owner = $this->makeUser('student');
        $other = $this->makeUser('student');
        $trx = $this->pendingTransaction($owner);

        $this->actingAs($other)->get(route('payment.show', $trx->code))->assertNotFound();
    }

    public function test_admin_can_open_any_payment_page(): void
    {
        $owner = $this->makeUser('student');
        $admin = $this->makeUser('admin');
        $trx = $this->pendingTransaction($owner);

        $this->actingAs($admin)->get(route('payment.show', $trx->code))->assertOk();
    }

    public function test_guest_is_redirected_from_payment_page(): void
    {
        $owner = $this->makeUser('student');
        $trx = $this->pendingTransaction($owner);

        $this->get(route('payment.show', $trx->code))->assertRedirect();
    }

    public function test_livewire_component_rejects_other_user(): void
    {
        $owner = $this->makeUser('student');
        $other = $this->makeUser('student');
        $trx = $this->pendingTransaction($owner);

        Livewire::actingAs($other)->test(Show::class, ['transaction' => $trx])->assertNotFound();
    }

    public function test_livewire_component_is_rechecked_on_follow_up_request(): void
    {
        $owner = $this->makeUser('student');
        $other = $this->makeUser('student');
        $trx = $this->pendingTransaction($owner);

        $component = Livewire::actingAs($owner)->test(Show::class, ['transaction' => $trx])->assertOk();

        // Transaksi dipindah tangan di tengah sesi: request berikutnya dari pemilik lama ditolak.
        $trx->update(['user_id' => $other->id]);

        $component->call('regenerateToken')->assertNotFound();
    }

    public function test_transaction_property_is_locked_against_client_tampering(): void
    {
        $owner = $this->makeUser('student');
        $victim = $this->makeUser('student');
        $mine = $this->pendingTransaction($owner);
        $theirs = $this->pendingTransaction($victim);

        $component = Livewire::actingAs($owner)->test(Show::class, ['transaction' => $mine]);

        try {
            $component->set('transaction', $theirs->id);
            $this->fail('Properti transaction harus terkunci.');
        } catch (CannotUpdateLockedPropertyException $e) {
            $this->assertTrue(true);
        }
    }

    public function test_regenerate_token_refused_for_non_pending_transaction(): void
    {
        $owner = $this->makeUser('student');
        $trx = $this->pendingTransaction($owner, 'paid');
        $trx->update(['snap_token' => null]);

        Livewire::actingAs($owner)
            ->test(Show::class, ['transaction' => $trx])
            ->call('regenerateToken')
            ->assertDispatched('token-regeneration-failed');

        $this->assertNull($trx->fresh()->snap_token);
    }

    // ------------------------------------------------------------------ Halaman sukses

    public function test_other_user_gets_404_on_success_page(): void
    {
        $owner = $this->makeUser('student');
        $other = $this->makeUser('student');
        $trx = $this->pendingTransaction($owner);

        $this->actingAs($other)->get(route('checkout.success', $trx->code))->assertNotFound();
    }

    public function test_other_user_cannot_trigger_status_check_via_success_page(): void
    {
        \Illuminate\Support\Facades\Http::fake();

        $owner = $this->makeUser('student');
        $other = $this->makeUser('student');
        $trx = $this->pendingTransaction($owner);

        $this->actingAs($other)->get(route('checkout.success', $trx->code))->assertNotFound();

        // Tidak ada panggilan keluar ke Midtrans untuk transaksi orang lain.
        \Illuminate\Support\Facades\Http::assertNothingSent();
    }

    public function test_owner_sees_success_page_for_paid_transaction(): void
    {
        $owner = $this->makeUser('student');
        $trx = $this->pendingTransaction($owner, 'paid');

        $this->actingAs($owner)->get(route('checkout.success', $trx->code))->assertOk();
    }

    // ------------------------------------------------------------------ Kode transaksi

    public function test_generated_code_is_unguessable_short_and_unique(): void
    {
        $a = Transaction::generateCode('TRX');
        $b = Transaction::generateCode('TRX');

        $this->assertMatchesRegularExpression('/^TRX-[0-9A-Z]{26}$/', $a);
        $this->assertLessThanOrEqual(50, strlen($a));
        $this->assertNotSame($a, $b);
        $this->assertMatchesRegularExpression('/^BDL-[0-9A-Z]{26}$/', Transaction::generateCode('BDL'));
    }

    public function test_applying_promo_does_not_lengthen_transaction_code(): void
    {
        $owner = $this->makeUser('student');
        $trx = $this->pendingTransaction($owner);
        $originalCode = $trx->code;

        // Promo 100% supaya tidak memanggil Snap (jaringan); yang diuji adalah format kode barunya.
        PromoCode::create([
            'code' => 'GRATIS100', 'slug' => 'gratis100', 'name' => 'Gratis', 'value' => 100,
            'is_percentage' => true, 'is_active' => true, 'start_date' => now()->subDay(), 'end_date' => now()->addDay(),
        ]);

        $this->actingAs($owner);
        $result = app(CheckoutService::class)->applyPromoCode($trx, 'GRATIS100');

        $fresh = $trx->fresh();
        $this->assertSame($result['new_transaction_code'], $fresh->code);
        $this->assertNotSame($originalCode, $fresh->code);
        $this->assertMatchesRegularExpression('/^TRX-[0-9A-Z]{26}$/', $fresh->code);
        $this->assertStringNotContainsString('-P', $fresh->code);
    }
}
