<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Transaction;
use App\Services\CheckoutService;
use App\Services\Tracking\Ga4MeasurementProtocol;
use App\Support\Consent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Audit Gelombang 1, Paket E / E3 (PR #29): E3-1 (session_id GA4) dan catatan MINOR GA4 (penanda kirim, kirim ulang, tidak
 * dobel). Aturan persetujuan dan perilaku E3 lainnya tetap diuji di GoogleTrackingTest.
 */
class GoogleTrackingAuditFixesTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const GA4 = 'G-ABCDE12345';

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        config([
            'tracking.meta.pixel_id' => null, 'tracking.meta.capi_token' => null,
            'tracking.google.ga4_measurement_id' => self::GA4, 'tracking.google.ga4_api_secret' => 'rahasia-uji',
            'tracking.google.ads_id' => null,
        ]);
        $this->fakeGoogle(Http::response([], 204));
        $this->partialMock(CheckoutService::class, fn ($mock) => $mock->shouldReceive('requestSnapToken')->andReturn('snap-uji'));
    }

    private function fakeGoogle(mixed $response): void
    {
        Http::swap(new Factory);
        Http::fake(['www.google-analytics.com/*' => $response]);
    }

    private function course(): Course
    {
        return $this->makeCourse(null, ['title' => 'Professional Trainer', 'slug' => 'professional-trainer', 'price' => 299000]);
    }

    private function trx($buyer, ?Course $course, array $attributes = []): Transaction
    {
        return Transaction::create(array_merge([
            'user_id' => $buyer->id, 'course_id' => $course?->id, 'code' => Transaction::generateCode('TRX'),
            'original_amount' => 299000, 'amount' => 299000, 'discount_amount' => 0, 'status' => 'pending', 'snap_token' => 'tok',
            'elearning_ack_at' => now(), 'marketing_consent' => true,
            'attribution' => ['google' => ['client_id' => '123456789.1700000000', 'session_id' => '1700000000']],
        ], $attributes));
    }

    private function gateway(Transaction $trx): array
    {
        return ['transaction_status' => 'settlement', 'fraud_status' => 'accept', 'order_id' => $trx->code, 'gross_amount' => (int) $trx->amount.'.00', 'payment_type' => 'qris'];
    }

    private function runDeferred(object $held): void
    {
        foreach ($held->held as $callback) {
            $callback();
        }
        $held->held = [];
    }

    private function requestWith(array $cookies): Request
    {
        return Request::create('/', 'GET', [], $cookies);
    }

    // ------------------------------------------------------------ E3-1 session_id

    public function test_session_id_dari_cookie_ga_stream_dua_format_dan_hanya_dengan_persetujuan(): void
    {
        $granted = ['te_consent' => 'granted', '_ga' => 'GA1.1.123456789.1700000000'];

        // Format lama GS1: segmen ketiga = waktu mulai sesi.
        $this->assertSame(
            ['client_id' => '123456789.1700000000', 'session_id' => '1700001234'],
            Consent::googleIds($this->requestWith($granted + ['_ga_ABCDE12345' => 'GS1.1.1700001234.1.1.1700001300.60.0.0']))
        );
        // Format baru GS2: "s<waktu>" sebelum "$".
        $this->assertSame('1700005678', Consent::googleIds($this->requestWith($granted + ['_ga_ABCDE12345' => 'GS2.1.s1700005678$o2$g1$t1700005700$j30$l0$h0']))['session_id']);

        // Stream milik properti lain, format aneh, atau tanpa persetujuan: tidak diambil.
        $this->assertArrayNotHasKey('session_id', Consent::googleIds($this->requestWith($granted + ['_ga_ZZZZZ99999' => 'GS1.1.1700001234.1.1.1.1.0.0'])));
        $this->assertArrayNotHasKey('session_id', Consent::googleIds($this->requestWith($granted + ['_ga_ABCDE12345' => '<script>1</script>'])));
        $this->assertSame([], Consent::googleIds($this->requestWith(['te_consent' => 'denied', '_ga' => 'GA1.1.1.2', '_ga_ABCDE12345' => 'GS1.1.1700001234.1.1.1.1.0.0'])));
    }

    public function test_cookie_ga_stream_terbaca_server_walau_nama_bergantung_measurement_id(): void
    {
        $course = $this->course();
        $buyer = $this->makeUser('student');

        $this->withUnencryptedCookies([
            'te_consent' => 'granted', '_ga' => 'GA1.1.123456789.1700000000', '_ga_ABCDE12345' => 'GS1.1.1700001234.1.1.1700001300.60.0.0',
        ])->actingAs($buyer)->get('/checkout/'.$course->slug);

        $google = Transaction::where('user_id', $buyer->id)->firstOrFail()->attribution['google'];
        $this->assertSame('123456789.1700000000', $google['client_id']);
        $this->assertSame('1700001234', $google['session_id']); // lolos EncryptCookies (wildcard _ga_*)
    }

    public function test_purchase_membawa_session_id_engagement_time_dan_timestamp_waktu_lunas(): void
    {
        $held = $this->holdDeferred();
        $buyer = $this->makeUser('student');
        $trx = $this->trx($buyer, $this->course());
        Carbon::setTestNow(Carbon::parse('2026-12-17 10:00:00', 'UTC'));

        app(CheckoutService::class)->applyGatewayStatus($trx, $this->gateway($trx));
        Carbon::setTestNow(Carbon::parse('2026-12-17 10:20:00', 'UTC')); // dikirim 20 menit kemudian (mis. kirim ulang)
        $this->runDeferred($held);

        Http::assertSent(function (HttpRequest $request) {
            $params = $request['events'][0]['params'];

            return $request['client_id'] === '123456789.1700000000'
                && $params['session_id'] === '1700000000'
                && $params['engagement_time_msec'] === 100
                && $request['timestamp_micros'] === Carbon::parse('2026-12-17 10:00:00', 'UTC')->getTimestamp() * 1_000_000;
        });
        Carbon::setTestNow();
    }

    public function test_tanpa_session_id_tetap_terkirim_dan_stempel_lama_dilewati(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->trx($buyer, $this->course(), ['status' => 'paid', 'attribution' => ['google' => ['client_id' => '123456789.1700000000']], 'paid_at' => now()->subHours(80)]);

        $payload = app(Ga4MeasurementProtocol::class)->purchasePayload($trx->fresh());

        $this->assertArrayNotHasKey('session_id', $payload['events'][0]['params']);
        $this->assertSame(100, $payload['events'][0]['params']['engagement_time_msec']);
        $this->assertArrayNotHasKey('timestamp_micros', $payload); // lebih tua dari 72 jam: GA4 akan menolak
    }

    public function test_session_id_tidak_sah_tidak_dikirim(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->trx($buyer, $this->course(), ['status' => 'paid', 'attribution' => ['google' => ['client_id' => '123456789.1700000000', 'session_id' => 'abc<x>']]]);

        $payload = app(Ga4MeasurementProtocol::class)->purchasePayload($trx->fresh());

        $this->assertArrayNotHasKey('session_id', $payload['events'][0]['params']);
    }

    // ------------------------------------------------------------ MINOR GA4: penanda, tidak dobel, kirim ulang

    public function test_penanda_terkirim_dan_gagal_tercatat(): void
    {
        $buyer = $this->makeUser('student');
        $ok = $this->trx($buyer, $this->course(), ['status' => 'paid']);

        $this->assertTrue(app(Ga4MeasurementProtocol::class)->sendPurchase($ok->fresh()));
        $this->assertNotNull($ok->fresh()->ga4_purchase_sent_at);
        $this->assertNull($ok->fresh()->ga4_purchase_failed_at);

        $this->fakeGoogle(Http::response([], 500));
        $bad = $this->trx($buyer, null, ['status' => 'paid', 'code' => Transaction::generateCode('TRX')]);

        $this->assertFalse(app(Ga4MeasurementProtocol::class)->sendPurchase($bad->fresh()));
        $this->assertNull($bad->fresh()->ga4_purchase_sent_at);
        $this->assertNotNull($bad->fresh()->ga4_purchase_failed_at);
    }

    public function test_transaksi_yang_tidak_layak_kirim_tidak_ditandai_gagal(): void
    {
        $buyer = $this->makeUser('student');
        $noConsent = $this->trx($buyer, $this->course(), ['status' => 'paid', 'marketing_consent' => false]);

        $this->assertFalse(app(Ga4MeasurementProtocol::class)->sendPurchase($noConsent->fresh()));

        $this->assertNull($noConsent->fresh()->ga4_purchase_failed_at); // bukan kegagalan: tidak layak, tidak tersangkut di kirim ulang
        Http::assertNothingSent();
    }

    public function test_purchase_yang_sudah_terkirim_tidak_dikirim_lagi(): void
    {
        $held = $this->holdDeferred();
        $buyer = $this->makeUser('student');
        $trx = $this->trx($buyer, $this->course());
        $service = app(CheckoutService::class);

        $service->applyGatewayStatus($trx, $this->gateway($trx));
        $this->runDeferred($held);
        Http::assertSentCount(1);

        // Admin menggeser status ke pending lalu lunas lagi.
        $trx->fresh()->forceFill(['status' => 'pending'])->saveQuietly();
        $service->applyGatewayStatus($trx->fresh(), $this->gateway($trx));
        $this->runDeferred($held);

        Http::assertSentCount(1);
    }

    public function test_ga4_purchase_resend_hanya_untuk_yang_gagal_dan_layak_dan_dry_run_tidak_mengirim(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->course();
        $failed = $this->trx($buyer, $course, ['status' => 'paid', 'ga4_purchase_failed_at' => now()]);
        $sent = $this->trx($buyer, $course, ['status' => 'paid', 'code' => Transaction::generateCode('TRX'), 'ga4_purchase_failed_at' => now(), 'ga4_purchase_sent_at' => now()]);
        $this->trx($buyer, $course, ['status' => 'paid', 'code' => Transaction::generateCode('TRX')]); // tidak pernah gagal
        $this->trx($buyer, $course, ['status' => 'paid', 'code' => Transaction::generateCode('TRX'), 'ga4_purchase_failed_at' => now(), 'marketing_consent' => false]); // tanpa persetujuan: tersangkut selamanya bila ikut

        $this->artisan('ga4:purchase-resend', ['--dry-run' => true])->expectsOutputToContain('Dry-run: 1 transaksi')->assertSuccessful();
        Http::assertNothingSent();

        $this->artisan('ga4:purchase-resend')->expectsOutputToContain('1 terkirim, 0 gagal lagi')->assertSuccessful();

        Http::assertSentCount(1);
        $this->assertNotNull($failed->fresh()->ga4_purchase_sent_at);
        $this->assertNull($failed->fresh()->ga4_purchase_failed_at);
    }

    public function test_ga4_purchase_resend_gagal_dengan_pesan_bila_tidak_dikonfigurasi(): void
    {
        config(['tracking.google.ga4_api_secret' => null]);

        $this->artisan('ga4:purchase-resend')->expectsOutputToContain('GA4_MEASUREMENT_ID atau GA4_API_SECRET belum diisi')->assertFailed();
    }

    // ------------------------------------------------------------ Sinkron persetujuan membawa ID Google

    public function test_sinkron_persetujuan_melengkapi_session_id_yang_belum_ada_dan_membuangnya_bila_ditarik(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->trx($buyer, $this->course(), ['attribution' => ['utm_source' => 'google', 'google' => ['client_id' => '123456789.1700000000']]]);

        Consent::sync($trx->fresh(), $this->requestWith([
            'te_consent' => 'granted', '_ga' => 'GA1.1.123456789.1700000000', '_ga_ABCDE12345' => 'GS2.1.s1700009999$o1$g1$t1700010000$j0$l0$h0',
        ]));
        $this->assertSame('1700009999', $trx->fresh()->attribution['google']['session_id']);
        $this->assertSame('google', $trx->fresh()->attribution['utm_source']);

        Consent::sync($trx->fresh(), $this->requestWith(['te_consent' => 'denied']));
        $this->assertFalse($trx->fresh()->marketing_consent);
        $this->assertSame(['utm_source' => 'google'], $trx->fresh()->attribution);
    }
}
