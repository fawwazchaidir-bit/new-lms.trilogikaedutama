<?php

namespace Tests\Feature;

use App\Livewire\Payment\Show as PaymentShow;
use App\Models\Course;
use App\Models\Transaction;
use App\Models\User;
use App\Services\CheckoutService;
use App\Services\Tracking\MetaCapi;
use App\Support\Consent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Audit Gelombang 1, Paket E / E2 (PR #28): E2-1, E2-2 dan catatan MINOR E2. E2-3 (CAPI tanpa persetujuan) menunggu keputusan
 * pemilik dan sengaja belum dikerjakan.
 */
class TrackingAuditFixesTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const PIXEL = '1234567890123';

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        config(['tracking.meta.pixel_id' => self::PIXEL, 'tracking.meta.capi_token' => 'EAAB-token-uji', 'tracking.meta.test_event_code' => null]);
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);
        $this->partialMock(CheckoutService::class, fn ($mock) => $mock->shouldReceive('requestSnapToken')->andReturn('snap-uji'));
    }

    private function course(): Course
    {
        return $this->makeCourse(null, ['title' => 'Professional Trainer', 'slug' => 'professional-trainer', 'price' => 299000]);
    }

    private function pending(User $buyer, ?Course $course, array $attributes = []): Transaction
    {
        return Transaction::create(array_merge([
            'user_id' => $buyer->id, 'course_id' => $course?->id, 'code' => Transaction::generateCode('TRX'),
            'original_amount' => 299000, 'amount' => 299000, 'discount_amount' => 0, 'status' => 'pending', 'snap_token' => 'tok',
            'elearning_ack_at' => now(),
        ], $attributes));
    }

    private function gateway(Transaction $trx, array $extra = []): array
    {
        return $extra + ['transaction_status' => 'settlement', 'fraud_status' => 'accept', 'order_id' => $trx->code, 'gross_amount' => (int) $trx->amount.'.00', 'payment_type' => 'qris'];
    }

    private function runDeferred(object $held): void
    {
        foreach ($held->held as $callback) {
            $callback();
        }
        $held->held = [];
    }

    // ------------------------------------------------------------ E2-1 AddPaymentInfo

    public function test_pengubah_klik_ke_event_ada_di_tracking_js_dan_tidak_ganda_di_program_page_js(): void
    {
        $tracking = file_get_contents(base_path('resources/js/tracking.js'));
        $program = file_get_contents(base_path('resources/js/program-page.js'));

        $this->assertStringContainsString("closest?.('[data-track]')", $tracking);
        $this->assertStringContainsString("new CustomEvent('program:track'", $tracking);
        // Satu-satunya tempat: tanpa pengubah di program-page.js, tidak ada event ganda di halaman program.
        $this->assertStringNotContainsString("new CustomEvent('program:track'", $program);
        $this->assertStringNotContainsString("closest?.('[data-track]')", $program);
    }

    public function test_tombol_bayar_tidak_lagi_memicu_add_payment_info_saat_diklik_tetapi_saat_snap_dibuka(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->pending($buyer, $this->course());

        $html = $this->actingAs($buyer)->get(route('payment.show', $trx->code))->assertOk()->getContent();

        // Tombol Bayar tidak bertanda: klik yang ditolak (belum dicentang / token gagal) tidak menghasilkan event.
        preg_match('#<button id="pay-button"[^>]*>#', $html, $m);
        $this->assertStringNotContainsString('data-track', $m[0]);
        $this->assertStringNotContainsString('data-track="add_payment_info"', $html);

        // Event dipancarkan tepat sebelum snap.pay, sekali per halaman.
        $this->assertStringContainsString("detail: { event: 'add_payment_info', source: 'payment' }", $html);
        $this->assertLessThan(strpos($html, 'snap.pay(token'), strpos($html, 'trackAddPaymentInfo();'));
        $this->assertStringContainsString('if (addPaymentInfoSent) return;', $html);
        // Konteks produk tersedia untuk Pixel (AddPaymentInfo membawa isi keranjang).
        $this->assertStringContainsString('"product"', $html);
    }

    // ------------------------------------------------------------ E2-2 banner di atas tombol utama

    public function test_elemen_tombol_utama_menempel_bertanda_data_sticky_cta_di_semua_layar(): void
    {
        $course = $this->course();
        $buyer = $this->makeUser('student');
        $trx = $this->pending($buyer, $course);

        $program = $this->get('/courses/'.$course->slug)->getContent();
        $data = $this->get('/checkout/'.$course->slug)->getContent();
        $payment = $this->actingAs($buyer)->get(route('payment.show', $trx->code))->getContent();

        $this->assertMatchesRegularExpression('#<div data-buy-bar[^>]*data-sticky-cta#', $program);
        $this->assertMatchesRegularExpression('#<div data-sticky-cta[^>]*fixed inset-x-0 bottom-0#', $data);
        $this->assertMatchesRegularExpression('#<div data-sticky-cta[^>]*fixed inset-x-0 bottom-0#', $payment);

        // Offset diukur tracking.js (dimuat di semua halaman), bukan program-page.js.
        $js = file_get_contents(base_path('resources/js/tracking.js'));
        $this->assertStringContainsString("querySelectorAll('[data-sticky-cta]')", $js);
        $this->assertStringContainsString('--buy-bar-offset', $js);
        $this->assertStringContainsString('MutationObserver', $js);
        $this->assertStringContainsString("window.addEventListener('resize', syncStickyOffset)", $js);
    }

    // ------------------------------------------------------------ MINOR E2

    public function test_event_time_purchase_dari_waktu_lunas_bukan_updated_at(): void
    {
        $held = $this->holdDeferred();
        $buyer = $this->makeUser('student');
        $trx = $this->pending($buyer, $this->course());
        Carbon::setTestNow(Carbon::parse('2026-12-17 10:00:00', 'UTC'));

        app(CheckoutService::class)->applyGatewayStatus($trx, $this->gateway($trx));

        $paid = $trx->fresh();
        $this->assertNotNull($paid->paid_at);
        $this->assertSame(Carbon::parse('2026-12-17 10:00:00', 'UTC')->getTimestamp(), $paid->paid_at->getTimestamp());

        // Penulisan lain di kemudian hari (mis. edit admin) menggeser updated_at; event_time tetap waktu lunas.
        Carbon::setTestNow(Carbon::parse('2026-12-17 12:30:00', 'UTC'));
        $paid->touch();
        $this->runDeferred($held);

        Http::assertSent(fn (HttpRequest $request) => $request['data'][0]['event_time'] === Carbon::parse('2026-12-17 10:00:00', 'UTC')->getTimestamp());
        Carbon::setTestNow();
    }

    public function test_event_time_cadangan_settlement_time_wib_lalu_updated_at(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->course();
        $trx = $this->pending($buyer, $course, ['status' => 'paid', 'raw_response' => ['settlement_time' => '2026-12-17 17:05:00']]);

        // Midtrans mencatat WIB (UTC+7): 17:05 WIB = 10:05 UTC.
        $this->assertSame(Carbon::parse('2026-12-17 10:05:00', 'UTC')->getTimestamp(), $trx->fresh()->paidMoment()->getTimestamp());

        $legacy = $this->pending($buyer, $course, ['status' => 'paid', 'code' => Transaction::generateCode('TRX')]);
        $this->assertSame($legacy->fresh()->updated_at->getTimestamp(), $legacy->fresh()->paidMoment()->getTimestamp());
    }

    public function test_purchase_yang_sudah_terkirim_tidak_dikirim_lagi_walau_status_bolak_balik(): void
    {
        $held = $this->holdDeferred();
        $buyer = $this->makeUser('student');
        $trx = $this->pending($buyer, $this->course());
        $service = app(CheckoutService::class);

        $service->applyGatewayStatus($trx, $this->gateway($trx));
        $this->runDeferred($held);
        Http::assertSentCount(1);
        $this->assertNotNull($trx->fresh()->capi_purchase_sent_at);

        // Admin menggeser status ke pending lalu lunas lagi.
        $trx->fresh()->forceFill(['status' => 'pending'])->saveQuietly();
        $service->applyGatewayStatus($trx->fresh(), $this->gateway($trx));
        $this->runDeferred($held);

        Http::assertSentCount(1);
    }

    public function test_send_purchase_langsung_menolak_kirim_ulang_yang_sudah_terkirim(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->pending($buyer, $this->course(), ['status' => 'paid', 'capi_purchase_sent_at' => now()]);

        $this->assertTrue(app(MetaCapi::class)->sendPurchase($trx->fresh()));

        Http::assertNothingSent();
    }

    public function test_hash_string_kosong_tidak_ikut_dikirim(): void
    {
        $buyer = User::factory()->create(['name' => 'Rina', 'email' => 'rina@example.test', 'phone' => null]);
        $trx = $this->pending($buyer, $this->course(), ['status' => 'paid', 'marketing_consent' => true]);

        $data = (array) app(MetaCapi::class)->userData($trx->fresh());

        $this->assertSame(['em' => [hash('sha256', 'rina@example.test')], 'fn' => [hash('sha256', 'rina')]], $data);
        $this->assertNotContains([hash('sha256', '')], $data);
        $this->assertArrayNotHasKey('ph', $data);
        $this->assertArrayNotHasKey('ln', $data);
    }

    public function test_persetujuan_ditarik_dihormati_pada_transaksi_pending_yang_dibuka_lagi(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->pending($buyer, $this->course(), [
            'marketing_consent' => true,
            'attribution' => ['utm_source' => 'meta', 'meta' => ['fbp' => 'fb.1.1.2', 'ip' => '203.0.113.9'], 'google' => ['client_id' => '111.222']],
        ]);

        // Cookie persetujuan sudah "denied" (atau tidak ada di peramban ini): data pencocokan dibuang, UTM tetap.
        $this->actingAs($buyer)->withCookie('te_consent', 'denied')->get(route('payment.show', $trx->code))->assertOk();

        $fresh = $trx->fresh();
        $this->assertFalse($fresh->marketing_consent);
        $this->assertSame(['utm_source' => 'meta'], $fresh->attribution);
    }

    public function test_persetujuan_baru_menambah_data_pencocokan_pada_transaksi_pending(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->pending($buyer, $this->course(), ['marketing_consent' => false, 'attribution' => ['utm_source' => 'meta']]);

        $this->actingAs($buyer)->withUnencryptedCookies(['te_consent' => 'granted', '_fbp' => 'fb.1.9.8'])->get(route('payment.show', $trx->code))->assertOk();

        $fresh = $trx->fresh();
        $this->assertTrue($fresh->marketing_consent);
        $this->assertSame('fb.1.9.8', $fresh->attribution['meta']['fbp']);
        $this->assertSame('meta', $fresh->attribution['utm_source']);
    }

    public function test_sinkron_persetujuan_tidak_menyentuh_transaksi_yang_bukan_pending(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->pending($buyer, $this->course(), ['status' => 'paid', 'marketing_consent' => true, 'attribution' => ['meta' => ['fbp' => 'x']]]);

        Consent::sync($trx->fresh(), request()->duplicate(cookies: ['te_consent' => 'denied']));

        $this->assertTrue($trx->fresh()->marketing_consent);
        $this->assertSame('x', $trx->fresh()->attribution['meta']['fbp']);
    }

    public function test_sinkron_persetujuan_dipanggil_saat_checkout_login_memakai_ulang_transaksi(): void
    {
        $course = $this->course();
        $buyer = $this->makeUser('student');
        $trx = $this->pending($buyer, $course, ['marketing_consent' => true, 'attribution' => ['meta' => ['fbp' => 'x']]]);

        $this->actingAs($buyer)->get('/checkout/'.$course->slug)->assertRedirect(route('payment.show', $trx->code));

        $this->assertFalse($trx->fresh()->marketing_consent);
        $this->assertArrayNotHasKey('meta', (array) $trx->fresh()->attribution);
    }

    public function test_livewire_mount_menyinkronkan_persetujuan_dan_tidak_menyentuh_kolom_uang(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->pending($buyer, $this->course(), ['marketing_consent' => true, 'attribution' => ['meta' => ['fbp' => 'x']]]);

        Livewire::actingAs($buyer)->test(PaymentShow::class, ['transaction' => $trx]);

        $fresh = $trx->fresh();
        $this->assertFalse($fresh->marketing_consent);
        $this->assertSame('299000.00', (string) $fresh->amount);
        $this->assertSame($trx->code, $fresh->code);
        $this->assertSame('pending', $fresh->status);
    }
}
