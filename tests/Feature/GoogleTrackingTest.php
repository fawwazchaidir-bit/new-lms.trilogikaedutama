<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\PromoCode;
use App\Models\Transaction;
use App\Services\CheckoutService;
use App\Services\Tracking\Ga4MeasurementProtocol;
use App\Support\Consent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E3): Google Tag (GA4 + Google Ads) dengan aturan persetujuan yang sama dengan E2, dan `purchase` GA4 dari SERVER
 * lewat Measurement Protocol (tepat sekali per transaksi, tidak dobel untuk satu transaction_id).
 */
class GoogleTrackingTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const GA4 = 'G-ABCDE12345';

    private const SECRET = 'rahasia-api-secret-uji';

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        config([
            'tracking.meta.pixel_id' => null, 'tracking.meta.capi_token' => null,
            'tracking.google.ga4_measurement_id' => self::GA4, 'tracking.google.ga4_api_secret' => self::SECRET,
            'tracking.google.ads_id' => 'AW-1122334455', 'tracking.google.ads_purchase_label' => 'LABELRAHASIA',
        ]);
        $this->fakeGoogle(Http::response([], 204));
        $this->partialMock(CheckoutService::class, fn ($mock) => $mock->shouldReceive('requestSnapToken')->andReturn('snap-uji'));
    }

    private function fakeGoogle(mixed $response): void
    {
        Http::swap(new Factory);
        Http::fake(['www.google-analytics.com/*' => $response, 'graph.facebook.com/*' => Http::response([], 200)]);
    }

    private function course(array $attributes = []): Course
    {
        return $this->makeCourse(null, array_merge(['title' => 'Professional Trainer', 'slug' => 'professional-trainer', 'price' => 299000], $attributes));
    }

    private function trx($buyer, ?Course $course, array $attributes = []): Transaction
    {
        return Transaction::create(array_merge([
            'user_id' => $buyer->id, 'course_id' => $course?->id, 'code' => Transaction::generateCode('TRX'),
            'original_amount' => 299000, 'amount' => 299000, 'discount_amount' => 0, 'status' => 'pending', 'snap_token' => 'tok',
            'marketing_consent' => true, 'attribution' => ['google' => ['client_id' => '123456789.1700000000']],
        ], $attributes));
    }

    private function gateway(Transaction $trx, ?int $amount = null): array
    {
        return ['transaction_status' => 'settlement', 'fraud_status' => 'accept', 'order_id' => $trx->code, 'gross_amount' => ($amount ?? (int) $trx->amount).'.00', 'payment_type' => 'qris'];
    }

    private function runDeferred(object $held): void
    {
        foreach ($held->held as $callback) {
            $callback();
        }
        $held->held = [];
    }

    private function googleRequests(): int
    {
        return Http::recorded(fn (HttpRequest $r) => str_contains($r->url(), 'google-analytics.com'))->count();
    }

    // ------------------------------------------------------------ Skrip dan banner

    public function test_tanpa_id_google_dan_meta_tidak_ada_skrip_banner_atau_permintaan(): void
    {
        config(['tracking.google.ga4_measurement_id' => null, 'tracking.google.ads_id' => null, 'tracking.google.ga4_api_secret' => null]);
        $course = $this->course();

        foreach (['/courses/'.$course->slug, '/checkout/'.$course->slug, '/courses'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('tracking-config', $html, $url);
            $this->assertStringNotContainsString('consent-banner', $html, $url);
            $this->assertStringNotContainsString('googletagmanager', $html, $url);
            $this->assertStringNotContainsString('gtag', $html, $url);
        }
    }

    public function test_hanya_id_ga4_cukup_untuk_banner_dan_konfigurasi_tanpa_rahasia_dan_tanpa_skrip_google(): void
    {
        config(['tracking.google.ads_id' => null]);
        $course = $this->course();

        $html = $this->get('/courses/'.$course->slug)->assertOk()->getContent();

        $this->assertStringContainsString('id="consent-banner"', $html);
        preg_match('#id="tracking-config">(.*?)</script>#s', $html, $m);
        $config = json_decode($m[1], true);
        $this->assertSame(['ga4Id' => self::GA4, 'adsId' => ''], $config['google']);
        $this->assertSame('', $config['meta']['pixelId']);
        // Rahasia dan skrip Google tidak ada di HTML; skrip baru dimuat JS setelah "Setuju".
        $this->assertStringNotContainsString(self::SECRET, $html);
        $this->assertStringNotContainsString('LABELRAHASIA', $html);
        $this->assertStringNotContainsString('googletagmanager.com', $html);
        $this->assertStringNotContainsString('google-analytics.com', $html);
    }

    public function test_js_memetakan_lima_event_dan_tidak_pernah_mengirim_purchase_dari_browser(): void
    {
        $js = file_get_contents(base_path('resources/js/tracking.js'));

        foreach (["'view_item'", "'begin_checkout'", "'generate_lead'", "'add_payment_info'"] as $event) {
            $this->assertStringContainsString($event, $js);
        }
        $this->assertStringNotContainsString("'purchase'", $js);
        $this->assertStringNotContainsString('"purchase"', $js);
        $this->assertStringNotContainsString("'conversion'", $js);   // konversi Ads diimpor dari GA4, bukan dikirim dari sini
        $this->assertStringNotContainsString('send_to', $js);
        // Skrip Google hanya dimuat lewat jalur persetujuan yang sama dengan Meta.
        $this->assertStringContainsString("if (current === 'granted') loadAll();", $js);
        $this->assertSame(1, substr_count($js, 'googletagmanager.com'));
        $this->assertStringContainsString("window.gtag('config', ga4Id)", $js);
        $this->assertStringContainsString("window.gtag('config', adsId)", $js);
    }

    // ------------------------------------------------------------ client_id dari cookie _ga

    public function test_client_id_ga_disimpan_hanya_dengan_persetujuan_dan_format_sah(): void
    {
        $course = $this->course();

        // Cookie klien tes menumpuk antar-iterasi: tiap kasus menyebut kedua cookie secara eksplisit.
        $cases = [
            'setuju + _ga sah' => [['te_consent' => 'granted', '_ga' => 'GA1.1.1234567890.1700000000'], '1234567890.1700000000'],
            'setuju + _ga GA1.2' => [['te_consent' => 'granted', '_ga' => 'GA1.2.55.66'], '55.66'],
            'tanpa persetujuan' => [['te_consent' => '', '_ga' => 'GA1.1.1234567890.1700000000'], null],
            'ditolak' => [['te_consent' => 'denied', '_ga' => 'GA1.1.1234567890.1700000000'], null],
            'format aneh' => [['te_consent' => 'granted', '_ga' => '<script>alert(1)</script>'], null],
            'tanpa _ga' => [['te_consent' => 'granted', '_ga' => ''], null],
        ];

        foreach ($cases as $label => [$cookies, $expected]) {
            $buyer = $this->makeUser('student');
            $this->withUnencryptedCookies($cookies)->actingAs($buyer)->get('/checkout/'.$course->slug);
            $transaction = Transaction::where('user_id', $buyer->id)->firstOrFail();

            $this->assertSame($expected, $transaction->attribution['google']['client_id'] ?? null, $label);
            $this->flushSession();
        }
    }

    // ------------------------------------------------------------ Purchase (Measurement Protocol)

    public function test_purchase_ga4_dikirim_setelah_respons_tanpa_antrean_dengan_parameter_yang_benar(): void
    {
        Queue::fake();
        $held = $this->holdDeferred();
        $course = $this->course();
        $buyer = $this->makeUser('student');
        $trx = $this->trx($buyer, $course, ['amount' => 269100, 'discount_amount' => 29900]);

        app(CheckoutService::class)->applyGatewayStatus($trx, $this->gateway($trx, 269100));

        $this->assertSame(0, $this->googleRequests()); // webhook dijawab tanpa menunggu Google
        Queue::assertNothingPushed();
        $this->runDeferred($held);

        Http::assertSent(function (HttpRequest $request) use ($trx, $course) {
            if (! str_starts_with($request->url(), 'https://www.google-analytics.com/mp/collect?measurement_id='.self::GA4.'&api_secret='.self::SECRET)) {
                return false;
            }
            $event = $request['events'][0];

            return $request['client_id'] === '123456789.1700000000'
                && $event['name'] === 'purchase'
                && $event['params']['transaction_id'] === $trx->code
                && $event['params']['value'] === 269100          // setelah promo
                && $event['params']['currency'] === 'IDR'
                && $event['params']['items'][0]['item_id'] === (string) $course->id
                && $event['params']['items'][0]['item_name'] === 'Professional Trainer'
                && $event['params']['items'][0]['price'] === 269100
                && $event['params']['items'][0]['quantity'] === 1;
        });
    }

    public function test_purchase_ga4_hanya_satu_kali_walau_webhook_berulang_dan_admin_sync(): void
    {
        $held = $this->holdDeferred();
        $trx = $this->trx($this->makeUser('student'), $this->course());
        $service = app(CheckoutService::class);

        for ($i = 0; $i < 4; $i++) {
            $service->applyGatewayStatus($trx->fresh(), $this->gateway($trx));
        }
        $this->runDeferred($held);

        $this->assertSame(1, $this->googleRequests());
    }

    public function test_purchase_tidak_dikirim_tanpa_persetujuan_client_id_rp0_atau_perlu_tinjauan(): void
    {
        $ga4 = app(Ga4MeasurementProtocol::class);
        $buyer = $this->makeUser('student');

        $noConsent = $this->trx($buyer, $this->course(), ['status' => 'paid', 'marketing_consent' => false]);
        $unknown = $this->trx($buyer, $this->course(['slug' => 'a', 'title' => 'A']), ['status' => 'paid', 'marketing_consent' => null]);
        $noClient = $this->trx($buyer, $this->course(['slug' => 'b', 'title' => 'B']), ['status' => 'paid', 'attribution' => ['utm_source' => 'x']]);
        $free = $this->trx($buyer, $this->course(['slug' => 'c', 'title' => 'C']), ['status' => 'paid', 'amount' => 0]);
        $review = $this->trx($buyer, $this->course(['slug' => 'd', 'title' => 'D']), ['status' => 'paid', 'needs_review_at' => now()]);
        $pending = $this->trx($buyer, $this->course(['slug' => 'e', 'title' => 'E']));
        $ok = $this->trx($buyer, $this->course(['slug' => 'f', 'title' => 'F']), ['status' => 'paid']);

        foreach ([$noConsent, $unknown, $noClient, $free, $review, $pending] as $transaction) {
            $this->assertNull($ga4->purchasePayload($transaction), $transaction->code);
            $this->assertFalse($ga4->sendPurchase($transaction));
        }
        $this->assertNotNull($ga4->purchasePayload($ok));
        $this->assertSame(0, $this->googleRequests());
    }

    public function test_tanpa_api_secret_tidak_ada_pengiriman_server(): void
    {
        config(['tracking.google.ga4_api_secret' => null]);
        $held = $this->holdDeferred();
        $trx = $this->trx($this->makeUser('student'), $this->course());

        app(CheckoutService::class)->applyGatewayStatus($trx, $this->gateway($trx));
        $this->runDeferred($held);

        $this->assertFalse(app(Ga4MeasurementProtocol::class)->enabled());
        $this->assertSame(0, $this->googleRequests());
    }

    public function test_bundle_memakai_id_bundle_sebagai_item(): void
    {
        $course = $this->course();
        $bundle = \App\Models\Bundle::create(['title' => 'Paket Hemat', 'slug' => 'paket', 'price' => 400000, 'is_active' => true]);
        $bundle->courses()->attach($course->id);
        $trx = $this->trx($this->makeUser('student'), null, ['bundle_id' => $bundle->id, 'status' => 'paid', 'amount' => 400000]);

        $payload = app(Ga4MeasurementProtocol::class)->purchasePayload($trx);

        $this->assertSame((string) $bundle->id, $payload['events'][0]['params']['items'][0]['item_id']);
        $this->assertSame('Paket Hemat', $payload['events'][0]['params']['items'][0]['item_name']);
    }

    public function test_google_lambat_atau_mati_tidak_mengubah_pembayaran_dan_dicatat_tanpa_data_pribadi(): void
    {
        $this->fakeGoogle(fn () => throw new ConnectionException('cURL error 28 rahasia@example.test'));
        Log::spy();
        $held = $this->holdDeferred();
        $buyer = $this->makeUser('student');
        $trx = $this->trx($buyer, $this->course());

        $this->assertSame('paid', app(CheckoutService::class)->applyGatewayStatus($trx, $this->gateway($trx)));
        $this->runDeferred($held); // tidak melempar

        $this->assertSame('paid', $trx->fresh()->status);
        $this->assertTrue($buyer->enrollments()->exists());
        Log::shouldHaveReceived('warning')->with('ga4.mp_failed', ['code' => $trx->code, 'exception' => ConnectionException::class])->once();
        Log::shouldNotHaveReceived('warning', fn ($message, $context = []) => str_contains(json_encode($context), 'rahasia@example.test') || str_contains(json_encode($context), '123456789.1700000000'));
    }

    public function test_respons_http_error_dicatat_sebagai_gagal(): void
    {
        $this->fakeGoogle(Http::response('x', 500));
        Log::spy();
        $trx = $this->trx($this->makeUser('student'), $this->course(), ['status' => 'paid']);

        $this->assertFalse(app(Ga4MeasurementProtocol::class)->sendPurchase($trx));

        Log::shouldHaveReceived('warning')->with('ga4.mp_failed', ['code' => $trx->code, 'exception' => 'HTTP 500'])->once();
    }

    public function test_meta_dan_ga4_berjalan_terpisah_gagal_satu_tidak_menahan_yang_lain(): void
    {
        config(['tracking.meta.pixel_id' => '999', 'tracking.meta.capi_token' => 'tok']);
        Http::swap(new Factory);
        Http::fake(['graph.facebook.com/*' => fn () => throw new ConnectionException('mati'), 'www.google-analytics.com/*' => Http::response([], 204)]);
        $held = $this->holdDeferred();
        $trx = $this->trx($this->makeUser('student'), $this->course());

        app(CheckoutService::class)->applyGatewayStatus($trx, $this->gateway($trx));
        $this->assertCount(2, $held->held); // satu callback per layanan
        $this->runDeferred($held);

        $this->assertSame(1, $this->googleRequests());
        $this->assertNotNull($trx->fresh()->capi_purchase_failed_at);
    }

    public function test_cookie_ga_tidak_dienkripsi_dan_consent_helper_membacanya(): void
    {
        $request = \Illuminate\Http\Request::create('/', 'GET', [], ['te_consent' => 'granted', '_ga' => 'GA1.1.111.222']);

        $this->assertSame('111.222', Consent::googleClientId($request));
        $this->assertNull(Consent::googleClientId(\Illuminate\Http\Request::create('/', 'GET', [], ['_ga' => 'GA1.1.111.222'])));
    }

    public function test_promo_dan_halaman_program_mengisi_value_view_item_dari_harga_tampil(): void
    {
        $course = $this->course();
        PromoCode::create(['code' => 'HEMAT10', 'slug' => 'hemat10', 'name' => 'Hemat', 'value' => 10, 'is_percentage' => true, 'is_active' => true, 'used_count' => 0, 'start_date' => now()->subDay(), 'end_date' => now()->addDay()]);

        preg_match('#id="tracking-config">(.*?)</script>#s', $this->get('/courses/'.$course->slug.'?promo=HEMAT10')->getContent(), $m);
        $config = json_decode($m[1], true);

        $this->assertSame(269100, $config['product']['value']);
        $this->assertSame('ViewContent', $config['events'][0]['name']); // dipetakan JS ke view_item
    }
}
