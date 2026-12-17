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

    // ------------------------------------------------------------ E2-3 CAPI tanpa persetujuan (keputusan pemilik: kirim tanpa data pribadi)

    private function payloadBody(Transaction $trx): array
    {
        return app(MetaCapi::class)->purchaseEvent($trx->fresh());
    }

    public function test_tanpa_persetujuan_terkirim_tanpa_data_pribadi_dengan_sumber_other_dan_pengenal_anonim(): void
    {
        $buyer = User::factory()->create(['name' => 'Nama Rahasia', 'email' => 'rahasia@example.test', 'phone' => '6281234567890']);
        $trx = $this->pending($buyer, $this->course(), [
            'status' => 'paid', 'marketing_consent' => false,
            'attribution' => ['utm_source' => 'meta', 'meta' => ['fbp' => 'fb.1.1.2', 'fbc' => 'fb.1.1.IwAR', 'ip' => '203.0.113.9', 'ua' => 'Mozilla/5.0']],
        ]);

        $event = $this->payloadBody($trx);

        $this->assertSame('other', $event['action_source']);            // bukan `website`: UA tidak ada dan tidak boleh dikirim
        $this->assertSame(route('courses.show', 'professional-trainer'), $event['event_source_url']); // URL produk publik, bukan data pribadi
        $this->assertSame(['external_id' => [hash('sha256', $trx->code)]], $event['user_data']);
        $json = json_encode($event);
        foreach (['rahasia@example.test', 'Nama Rahasia', '6281234567890', '203.0.113.9', 'Mozilla', 'fb.1.1', '"em"', '"ph"', '"fn"', '"ln"', '"fbp"', '"fbc"', '"client_ip_address"', '"client_user_agent"'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $json, $forbidden);
        }
        // Nilai pembelian tetap lengkap untuk laporan agregat.
        $this->assertSame(299000, $event['custom_data']['value']);
        $this->assertSame('IDR', $event['custom_data']['currency']);
        $this->assertSame('purchase-'.$trx->code, $event['event_id']);
    }

    public function test_dengan_persetujuan_tetap_website_dan_data_pencocokan_lengkap(): void
    {
        $buyer = User::factory()->create(['email' => 'rina@example.test', 'name' => 'Rina Kusuma']);
        $trx = $this->pending($buyer, $this->course(), ['status' => 'paid', 'marketing_consent' => true, 'attribution' => ['meta' => ['fbp' => 'fb.1.1.2', 'ip' => '203.0.113.9', 'ua' => 'Mozilla/5.0']]]);

        $event = $this->payloadBody($trx);

        $this->assertSame('website', $event['action_source']);
        $this->assertSame(route('courses.show', 'professional-trainer'), $event['event_source_url']);
        $this->assertSame([hash('sha256', 'rina@example.test')], $event['user_data']['em']);
        $this->assertArrayNotHasKey('external_id', $event['user_data']);
        $this->assertSame('Mozilla/5.0', $event['user_data']['client_user_agent']);
    }

    public function test_saklar_meta_capi_without_consent_mati_tidak_mengirim_tanpa_persetujuan(): void
    {
        config(['tracking.meta.send_without_consent' => false]);
        $held = $this->holdDeferred();
        $buyer = $this->makeUser('student');
        $course = $this->course();
        $denied = $this->pending($buyer, $course, ['marketing_consent' => false]);
        $granted = $this->pending($buyer, $course, ['marketing_consent' => true, 'code' => Transaction::generateCode('TRX')]);

        app(CheckoutService::class)->applyGatewayStatus($denied, $this->gateway($denied));
        app(CheckoutService::class)->applyGatewayStatus($granted, $this->gateway($granted));
        $this->runDeferred($held);

        Http::assertSentCount(1); // hanya yang menyetujui
        $this->assertNull($denied->fresh()->capi_purchase_failed_at); // dilewati, bukan "gagal"
        $this->assertNull($denied->fresh()->capi_purchase_sent_at);
        $this->assertNotNull($granted->fresh()->capi_purchase_sent_at);
        $this->assertNull(app(MetaCapi::class)->leadEvent($denied->fresh(), 'lead-x', 'https://x.test'));
    }

    public function test_event_lebih_tua_dari_7_hari_tidak_dikirim_dan_tidak_ditandai_gagal(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->pending($buyer, $this->course(), ['status' => 'paid', 'paid_at' => now()->subDays(8)]);

        $this->assertFalse(app(MetaCapi::class)->sendPurchase($trx->fresh()));

        Http::assertNothingSent();
        $this->assertNull($trx->fresh()->capi_purchase_failed_at);
    }

    public function test_kirim_ulang_hanya_7_hari_terakhir_dan_yang_terus_gagal_tidak_menahan_yang_lain(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->course();
        $make = fn (array $a) => $this->pending($buyer, $course, $a + ['status' => 'paid', 'code' => Transaction::generateCode('TRX'), 'marketing_consent' => false]);
        $tooOld = $make(['paid_at' => now()->subDays(9), 'capi_purchase_failed_at' => now()->subDays(8)]);
        $stuck = $make(['paid_at' => now()->subDays(2), 'capi_purchase_failed_at' => now()->subHours(30)]);
        $other = $make(['paid_at' => now()->subDays(1), 'capi_purchase_failed_at' => now()->subHours(20)]);

        // Meta menolak: baris tertua (stuck) dicoba lebih dulu, gagal lagi, lalu bergeser ke belakang.
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => 'x'], 400)]);
        $this->artisan('meta:capi-resend', ['--limit' => 1])->expectsOutputToContain('0 terkirim, 1 gagal lagi')->assertSuccessful();
        Http::assertSentCount(1);
        $this->assertTrue($stuck->fresh()->capi_purchase_failed_at->gt($other->fresh()->capi_purchase_failed_at));

        // Putaran berikutnya giliran baris lain, bukan baris yang sama.
        $this->travel(5)->minutes();
        $this->artisan('meta:capi-resend', ['--limit' => 1])->assertSuccessful();
        Http::assertSentCount(2);
        $this->assertTrue($other->fresh()->capi_purchase_failed_at->gt($stuck->fresh()->capi_purchase_failed_at));

        // Yang lebih tua dari 7 hari tidak pernah disentuh.
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('transactions')->where('id', $tooOld->id)->whereNotNull('capi_purchase_sent_at')->count());
        $this->assertTrue($tooOld->fresh()->capi_purchase_failed_at->lt(now()->subDays(7)));
    }

    public function test_kirim_ulang_mengirim_transaksi_tanpa_persetujuan_dalam_7_hari(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->pending($buyer, $this->course(), ['status' => 'paid', 'marketing_consent' => false, 'paid_at' => now()->subDays(3), 'capi_purchase_failed_at' => now()->subDays(3)]);

        $this->artisan('meta:capi-resend')->expectsOutputToContain('1 terkirim, 0 gagal lagi')->assertSuccessful();

        $this->assertNotNull($trx->fresh()->capi_purchase_sent_at);
        Http::assertSent(fn (HttpRequest $request) => $request['data'][0]['user_data'] === ['external_id' => [hash('sha256', $trx->code)]]);
    }
}

