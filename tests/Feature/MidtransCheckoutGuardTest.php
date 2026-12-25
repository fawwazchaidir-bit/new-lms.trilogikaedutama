<?php

namespace Tests\Feature;

use App\Exceptions\CheckoutException;
use App\Livewire\Payment\Show as PaymentShow;
use App\Models\Enrollment;
use App\Models\PromoCode;
use App\Models\Transaction;
use App\Services\CheckoutService;
use App\Services\MidtransConfigCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Feature\Concerns\ConfiguresMidtransForTests;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * D11: CheckoutService menolak membuat transaksi baru bila konfigurasi Midtrans tidak valid, dan hal-hal yang TIDAK
 * boleh ikut terblokir (kursus gratis, promo 100%, transaksi pending yang sudah bertoken, webhook, pengecekan status).
 */
class MidtransCheckoutGuardTest extends TestCase
{
    use BuildsLmsFixtures;
    use ConfiguresMidtransForTests;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->setUpMidtransKeys();
    }

    // ------------------------------------------------------------------ Checkout ditolak tanpa baris transactions

    public function test_checkout_is_refused_without_a_new_transaction_row_when_configuration_is_invalid(): void
    {
        $this->fakeSnap();
        $this->breakConfig();
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse(null, ['price' => 150000]);
        Log::spy();

        try {
            app(CheckoutService::class)->findOrCreateCourseTransaction($buyer, $course);
            $this->fail('CheckoutException diharapkan');
        } catch (CheckoutException $e) {
            $this->assertSame(MidtransConfigCheck::PESAN_PEMBELI, $e->getMessage());
            $this->assertStringContainsString('Pembayaran sedang tidak tersedia, hubungi admin', $e->getMessage());
        }

        $this->assertSame(0, Transaction::count(), 'tidak boleh ada baris transactions baru');
        $this->assertSame([], $this->snapCalls, 'gateway tidak boleh dipanggil');
    }

    public function test_bundle_checkout_is_refused_without_a_new_transaction_row_when_configuration_is_invalid(): void
    {
        $this->fakeSnap();
        $this->breakConfig();
        $buyer = $this->makeUser('student');
        $bundle = \App\Models\Bundle::create(['title' => 'Paket Uji', 'slug' => 'paket-uji', 'price' => 200000, 'is_active' => true]);
        $bundle->courses()->attach($this->makeCourse()->id);

        try {
            app(CheckoutService::class)->findOrCreateBundleTransaction($buyer, $bundle->load('courses'));
            $this->fail('CheckoutException diharapkan');
        } catch (CheckoutException $e) {
            $this->assertSame(MidtransConfigCheck::PESAN_PEMBELI, $e->getMessage());
        }

        $this->assertSame(0, Transaction::count());
        $this->assertSame([], $this->snapCalls);
    }

    public function test_refusal_is_logged_with_fixed_keyword_and_short_reason_but_no_key_value(): void
    {
        $this->fakeSnap();
        $this->breakConfig();
        Log::spy();

        try {
            app(CheckoutService::class)->findOrCreateCourseTransaction($this->makeUser('student'), $this->makeCourse(null, ['price' => 150000]));
        } catch (CheckoutException) {
        }

        Log::shouldHaveReceived('error')->once()->withArgs(function (string $message, array $context = []) {
            $this->assertSame('midtrans.config_invalid', $message);
            $this->assertContains('server_key_beda_mode', $context['alasan']);
            $this->assertSame('checkout.kursus.baru', $context['konteks']);
            $this->assertNoKeyFragment(json_encode($context), $this->serverKey, 'konteks log');
            $this->assertNoKeyFragment(json_encode($context), $this->clientKey, 'konteks log');

            return true;
        });
    }

    public function test_http_checkout_shows_the_message_instead_of_a_500_and_creates_no_transaction(): void
    {
        $this->fakeSnap();
        $this->breakConfig();
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse(null, ['price' => 150000]);

        $this->actingAs($buyer)->from(route('courses.show', $course->slug))->get(route('checkout.show', $course->slug))
            ->assertRedirect(route('courses.show', $course->slug))
            ->assertSessionHas('error', MidtransConfigCheck::PESAN_PEMBELI);

        $this->assertSame(0, Transaction::count());
        $this->assertSame([], $this->snapCalls);
    }

    public function test_buyer_actually_sees_the_refusal_message_on_the_course_page(): void
    {
        $this->fakeSnap();
        $this->breakConfig();
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse(null, ['price' => 150000]);

        // Redirect back() mendarat di halaman kursus; pesannya harus benar-benar tampil di sana.
        $this->actingAs($buyer)->from(route('courses.show', $course->slug))->followingRedirects()
            ->get(route('checkout.show', $course->slug))
            ->assertOk()
            ->assertSee('data-checkout-error', false)
            ->assertSee(MidtransConfigCheck::PESAN_PEMBELI);

        // Tanpa galat, blok pesan tidak ada.
        $this->actingAs($buyer)->get(route('courses.show', $course->slug))->assertOk()->assertDontSee('data-checkout-error', false);
    }

    public function test_http_bundle_checkout_shows_the_message_instead_of_a_500(): void
    {
        $this->fakeSnap();
        $this->breakConfig();
        $buyer = $this->makeUser('student');
        $bundle = \App\Models\Bundle::create(['title' => 'Paket Uji', 'slug' => 'paket-uji', 'price' => 200000, 'is_active' => true]);
        $bundle->courses()->attach($this->makeCourse()->id);

        $this->actingAs($buyer)->from(route('courses.index'))->get(route('checkout.bundle', $bundle->slug))
            ->assertRedirect(route('courses.index'))
            ->assertSessionHas('error', MidtransConfigCheck::PESAN_PEMBELI);

        $this->assertSame(0, Transaction::count());
    }

    public function test_valid_configuration_still_creates_the_transaction_and_token(): void
    {
        $this->fakeSnap();
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse(null, ['price' => 150000]);

        $result = app(CheckoutService::class)->findOrCreateCourseTransaction($buyer, $course);

        $this->assertFalse($result['is_existing']);
        $this->assertSame('snap-1', $result['transaction']->fresh()->snap_token);
        $this->assertCount(1, $this->snapCalls);
    }

    public function test_only_non_blocking_problems_do_not_refuse_checkout(): void
    {
        $this->fakeSnap();
        $this->validProduction();
        config(['app.url' => 'http://lms.contoh.test']);

        $result = app(CheckoutService::class)->findOrCreateCourseTransaction($this->makeUser('student'), $this->makeCourse(null, ['price' => 150000]));

        $this->assertNotNull($result['transaction']->fresh()->snap_token);
    }

    // ------------------------------------------------------------------ Yang TIDAK boleh terpengaruh

    public function test_buyer_can_continue_an_existing_pending_transaction_with_its_old_token(): void
    {
        $this->fakeSnap();
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse(null, ['price' => 150000]);
        $pending = $this->pending($buyer, $course);
        $this->breakConfig();

        $result = app(CheckoutService::class)->findOrCreateCourseTransaction($buyer, $course);

        $this->assertTrue($result['is_existing']);
        $this->assertSame($pending->id, $result['transaction']->id);
        $this->assertSame('tok-lama', $result['transaction']->snap_token);
        $this->assertSame([], $this->snapCalls);
    }

    public function test_existing_pending_transaction_without_token_is_kept_when_configuration_is_invalid(): void
    {
        $this->fakeSnap();
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse(null, ['price' => 150000]);
        $pending = $this->pending($buyer, $course, ['snap_token' => null]);
        $this->breakConfig();

        $this->expectException(CheckoutException::class);
        $this->expectExceptionMessage(MidtransConfigCheck::PESAN_PEMBELI);
        try {
            app(CheckoutService::class)->findOrCreateCourseTransaction($buyer, $course);
        } finally {
            $this->assertNotNull(Transaction::find($pending->id), 'baris pending yang ada tidak boleh dihapus karena konfigurasi salah');
        }
    }

    public function test_existing_bundle_transaction_without_token_is_kept_and_not_recreated_when_configuration_is_invalid(): void
    {
        $this->fakeSnap();
        $buyer = $this->makeUser('student');
        $bundle = \App\Models\Bundle::create(['title' => 'Paket Uji', 'slug' => 'paket-uji', 'price' => 200000, 'is_active' => true]);
        $bundle->courses()->attach($this->makeCourse()->id);
        $pending = $this->pending($buyer, null, ['bundle_id' => $bundle->id, 'code' => Transaction::generateCode('BDL'), 'snap_token' => null]);
        $this->breakConfig();

        try {
            app(CheckoutService::class)->findOrCreateBundleTransaction($buyer, $bundle->load('courses'));
            $this->fail('CheckoutException diharapkan');
        } catch (CheckoutException $e) {
            $this->assertSame(MidtransConfigCheck::PESAN_PEMBELI, $e->getMessage(), 'bukan sinyal REDIRECT_RECREATE (akan berputar)');
        }

        $this->assertNotNull(Transaction::find($pending->id));
        $this->assertSame(1, Transaction::count());
    }

    public function test_free_course_enrollment_still_works_when_configuration_is_invalid(): void
    {
        $this->fakeSnap();
        $this->midtrans(['server' => null, 'client' => null, 'production' => 'no']);
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse(null, ['price' => 0]);

        $this->actingAs($buyer)->get(route('checkout.show', $course->slug))
            ->assertRedirect(route('classroom.show', $course->slug))
            ->assertSessionMissing('error');

        $this->assertTrue(Enrollment::where('user_id', $buyer->id)->where('course_id', $course->id)->exists());
        $this->assertSame(0, Transaction::count());
    }

    public function test_full_promo_on_an_existing_transaction_does_not_use_the_gateway_and_is_not_affected(): void
    {
        $this->fakeSnap();
        $buyer = $this->makeUser('student');
        $trx = $this->pending($buyer, $this->makeCourse(null, ['price' => 150000]));
        PromoCode::create([
            'code' => 'GRATIS100', 'slug' => 'gratis100', 'name' => 'Gratis', 'value' => 100,
            'is_percentage' => true, 'is_active' => true, 'start_date' => now()->subDay(), 'end_date' => now()->addDay(),
        ]);
        $this->breakConfig();

        $this->actingAs($buyer);
        $result = app(CheckoutService::class)->applyPromoCode($trx, 'GRATIS100');

        $this->assertSame(0, $result['final_amount']);
        $this->assertSame(0, (int) $trx->fresh()->amount);
        $this->assertSame([], $this->snapCalls);
    }

    public function test_webhook_is_still_processed_when_configuration_is_invalid(): void
    {
        $this->breakConfig();
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse(null, ['price' => 150000]);
        $trx = $this->pending($buyer, $course);
        Http::fake(fn () => Http::response([
            'status_code' => '200', 'order_id' => $trx->code, 'gross_amount' => '150000.00',
            'payment_type' => 'bank_transfer', 'transaction_status' => 'settlement', 'fraud_status' => 'accept',
        ], 200));
        $payload = ['order_id' => $trx->code, 'status_code' => '200', 'gross_amount' => '150000.00', 'transaction_status' => 'settlement'];
        $payload['signature_key'] = hash('sha512', $trx->code.'200'.'150000.00'.$this->serverKey);

        $this->postJson(route('midtrans.callback'), $payload)->assertOk()->assertJson(['result' => 'paid']);

        $this->assertSame('paid', $trx->fresh()->status);
        $this->assertTrue(Enrollment::where('user_id', $buyer->id)->where('course_id', $course->id)->exists());
    }

    public function test_return_from_midtrans_still_verifies_status_when_configuration_is_invalid(): void
    {
        $this->breakConfig();
        $buyer = $this->makeUser('student');
        $trx = $this->pending($buyer, $this->makeCourse(null, ['price' => 150000]));
        Http::fake(fn () => Http::response([
            'status_code' => '200', 'order_id' => $trx->code, 'gross_amount' => '150000.00',
            'payment_type' => 'bank_transfer', 'transaction_status' => 'settlement', 'fraud_status' => 'accept',
        ], 200));

        $this->actingAs($buyer)->get(route('checkout.success', $trx->code))->assertOk();

        $this->assertSame('paid', $trx->fresh()->status);
    }

    // ------------------------------------------------------------------ Halaman pembayaran (Livewire)

    public function test_payment_page_regenerate_token_refuses_with_clear_message_when_configuration_is_invalid(): void
    {
        $this->fakeSnap();
        $this->breakConfig();
        $buyer = $this->makeUser('student');
        $trx = $this->pending($buyer, $this->makeCourse(null, ['price' => 150000]), ['snap_token' => null]);
        Log::spy();

        Livewire::actingAs($buyer)->test(PaymentShow::class, ['transaction' => $trx])
            ->call('regenerateToken')
            ->assertDispatched('token-regeneration-failed', message: MidtransConfigCheck::PESAN_PEMBELI)
            // Penolakan BERHENTI di situ: tidak ada event kedua dengan pesan umum yang menimpa pesan jelas, dan tidak
            // ada event token baru. (Show memanggil \Midtrans\Snap langsung, jadi $this->snapCalls tidak bisa
            // mendeteksi panggilan gateway di sini; yang bisa diamati adalah efek lanjutannya.)
            ->assertNotDispatched('token-regeneration-failed', message: 'Gagal memuat ulang pembayaran. Silakan coba lagi.')
            ->assertNotDispatched('token-regenerated');

        $this->assertNull($trx->fresh()->snap_token);
        Log::shouldHaveReceived('error')->withArgs(fn (string $message) => $message === 'midtrans.config_invalid')->once();
        // Tanpa `return` setelah penolakan, kode lanjut ke SDK dan menulis log "Midtrans Token Error" tambahan.
        Log::shouldNotHaveReceived('error', [\Mockery::pattern('/^Midtrans Token Error/')]);
    }

    public function test_payment_page_status_check_comes_before_the_configuration_check(): void
    {
        // Transaksi yang tidak lagi pending harus mendapat pesan "tidak lagi menunggu pembayaran", bukan pesan konfigurasi,
        // dan tidak mencatat midtrans.config_invalid: urutan penjaga di regenerateToken tidak boleh tertukar.
        $this->fakeSnap();
        $this->breakConfig();
        $buyer = $this->makeUser('student');
        $trx = $this->pending($buyer, $this->makeCourse(null, ['price' => 150000]), ['status' => 'paid']);
        Log::spy();

        Livewire::actingAs($buyer)->test(PaymentShow::class, ['transaction' => $trx])
            ->call('regenerateToken')
            ->assertDispatched('token-regeneration-failed', message: 'Transaksi ini tidak lagi menunggu pembayaran.')
            ->assertNotDispatched('token-regeneration-failed', message: MidtransConfigCheck::PESAN_PEMBELI);

        Log::shouldNotHaveReceived('error');
    }

    // ------------------------------------------------------------------ Bundel bertoken, promo, dan pesan di halaman

    public function test_buyer_can_continue_an_existing_pending_bundle_transaction_with_its_old_token(): void
    {
        $this->fakeSnap();
        $buyer = $this->makeUser('student');
        $bundle = \App\Models\Bundle::create(['title' => 'Paket Uji', 'slug' => 'paket-uji', 'price' => 200000, 'is_active' => true]);
        $bundle->courses()->attach($this->makeCourse()->id);
        $pending = $this->pending($buyer, null, ['bundle_id' => $bundle->id, 'code' => Transaction::generateCode('BDL'), 'amount' => 200000, 'original_amount' => 200000]);
        $this->breakConfig();

        $result = app(CheckoutService::class)->findOrCreateBundleTransaction($buyer, $bundle->load('courses'));

        $this->assertTrue($result['is_existing']);
        $this->assertSame($pending->id, $result['transaction']->id);
        $this->assertSame('tok-lama', $result['transaction']->snap_token);
        $this->assertSame([], $this->snapCalls);
    }

    private function partialPromo(): PromoCode
    {
        return PromoCode::create([
            'code' => 'HEMAT10', 'slug' => 'hemat10', 'name' => 'Hemat', 'value' => 10,
            'is_percentage' => true, 'is_active' => true, 'start_date' => now()->subDay(), 'end_date' => now()->addDay(),
        ]);
    }

    public function test_applying_a_partial_promo_is_refused_with_the_clear_message_and_leaves_the_transaction_untouched(): void
    {
        $this->fakeSnap();
        $buyer = $this->makeUser('student');
        $trx = $this->pending($buyer, $this->makeCourse(null, ['price' => 150000]));
        $this->partialPromo();
        $this->breakConfig();
        $before = $trx->fresh()->only(['code', 'amount', 'original_amount', 'snap_token', 'promo_code_id']);
        Log::spy();

        $this->actingAs($buyer);
        try {
            app(CheckoutService::class)->applyPromoCode($trx, 'HEMAT10');
            $this->fail('CheckoutException diharapkan');
        } catch (CheckoutException $e) {
            $this->assertSame(MidtransConfigCheck::PESAN_PEMBELI, $e->getMessage(), 'bukan "Gagal memperbarui pembayaran" dari gateway');
        }

        $this->assertSame([], $this->snapCalls, 'gateway tidak boleh ditembak pada konfigurasi yang pasti gagal');
        $this->assertSame($before, $trx->fresh()->only(['code', 'amount', 'original_amount', 'snap_token', 'promo_code_id']));
        Log::shouldHaveReceived('error')->withArgs(fn (string $m, array $c = []) => $m === 'midtrans.config_invalid' && ($c['konteks'] ?? null) === 'checkout.promo')->once();
    }

    public function test_promo_endpoint_shows_the_clear_message_to_the_buyer_when_configuration_is_invalid(): void
    {
        $this->fakeSnap();
        $buyer = $this->makeUser('student');
        $trx = $this->pending($buyer, $this->makeCourse(null, ['price' => 150000]));
        $this->partialPromo();
        $this->breakConfig();

        $this->actingAs($buyer)->postJson(route('promo.validate'), ['code' => 'HEMAT10', 'transaction_code' => $trx->code])
            ->assertOk()
            ->assertJson(['success' => false, 'message' => MidtransConfigCheck::PESAN_PEMBELI]);

        $this->assertSame([], $this->snapCalls);
    }

    public function test_removing_a_promo_is_refused_with_the_clear_message_and_leaves_the_transaction_untouched(): void
    {
        $this->fakeSnap();
        $buyer = $this->makeUser('student');
        $promo = $this->partialPromo();
        $trx = $this->pending($buyer, $this->makeCourse(null, ['price' => 150000]), [
            'promo_code_id' => $promo->id, 'original_amount' => 150000, 'discount_amount' => 15000, 'amount' => 135000,
        ]);
        $this->breakConfig();
        $before = $trx->fresh()->only(['code', 'amount', 'original_amount', 'discount_amount', 'snap_token', 'promo_code_id']);

        try {
            app(CheckoutService::class)->removePromoCode($trx);
            $this->fail('CheckoutException diharapkan');
        } catch (CheckoutException $e) {
            $this->assertSame(MidtransConfigCheck::PESAN_PEMBELI, $e->getMessage());
        }

        $this->assertSame([], $this->snapCalls);
        $this->assertSame($before, $trx->fresh()->only(['code', 'amount', 'original_amount', 'discount_amount', 'snap_token', 'promo_code_id']));
    }

    public function test_promo_flow_still_works_on_a_valid_configuration(): void
    {
        $this->fakeSnap();
        $buyer = $this->makeUser('student');
        $trx = $this->pending($buyer, $this->makeCourse(null, ['price' => 150000]));
        $this->partialPromo();

        $this->actingAs($buyer);
        $result = app(CheckoutService::class)->applyPromoCode($trx, 'HEMAT10');

        $this->assertSame(135000, $result['final_amount']);
        $this->assertCount(1, $this->snapCalls);
        $this->assertSame($result['new_transaction_code'], $trx->fresh()->code);
    }

    public function test_log_reason_lists_only_the_blocking_codes_not_every_issue(): void
    {
        $this->fakeSnap();
        $this->breakConfig();                          // dua galat pemblokir: server_key_beda_mode, client_key_beda_mode
        config(['app.url' => 'http://lms.contoh.test']); // ditambah galat yang TIDAK memblokir: app_url_bukan_https
        Log::spy();

        try {
            app(CheckoutService::class)->findOrCreateCourseTransaction($this->makeUser('student'), $this->makeCourse(null, ['price' => 150000]));
            $this->fail('CheckoutException diharapkan');
        } catch (CheckoutException) {
        }

        Log::shouldHaveReceived('error')->once()->withArgs(function (string $message, array $context = []) {
            $this->assertSame('midtrans.config_invalid', $message);
            $this->assertSame(['server_key_beda_mode', 'client_key_beda_mode'], $context['alasan']);

            return true;
        });
    }

    public function test_direct_link_to_checkout_lands_on_the_course_page_where_the_message_is_visible(): void
    {
        // Tautan langsung (email, WhatsApp, atau sesudah login) tidak punya halaman kursus sebagai Referer: back() akan
        // mendaratkan pembeli di halaman lain yang tidak menampilkan pesan (F5 peninjau).
        $this->fakeSnap();
        $this->breakConfig();
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse(null, ['price' => 150000]);

        $this->actingAs($buyer)->get(route('checkout.show', $course->slug))
            ->assertRedirect(route('courses.show', $course->slug))
            ->assertSessionHas('error', MidtransConfigCheck::PESAN_PEMBELI);

        $this->actingAs($buyer)->from(route('dashboard'))->followingRedirects()
            ->get(route('checkout.show', $course->slug))
            ->assertOk()
            ->assertSee('data-checkout-error', false)
            ->assertSee(MidtransConfigCheck::PESAN_PEMBELI);

        $this->assertSame(0, Transaction::count());
    }

    public function test_unexpected_checkout_error_also_lands_on_the_course_page_not_on_the_previous_page(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse(null, ['price' => 150000]);
        $this->mock(CheckoutService::class, function ($mock) {
            $mock->shouldReceive('findOrCreateCourseTransaction')->andThrow(new \RuntimeException('rincian internal'));
        });

        $this->actingAs($buyer)->from(route('dashboard'))->get(route('checkout.show', $course->slug))
            ->assertRedirect(route('courses.show', $course->slug))
            ->assertSessionHas('error', 'Terjadi kesalahan. Silakan coba lagi.');
    }
}
