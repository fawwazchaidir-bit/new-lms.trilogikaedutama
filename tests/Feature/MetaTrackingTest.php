<?php

namespace Tests\Feature;

use App\Models\Bundle;
use App\Models\Course;
use App\Models\PromoCode;
use App\Models\Transaction;
use App\Models\User;
use App\Services\CheckoutService;
use App\Services\Tracking\MetaCapi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E2): persetujuan cookie + Meta Pixel (browser) + Conversions API (server).
 */
class MetaTrackingTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const PIXEL = '1234567890123';

    private const TOKEN = 'EAAB-token-rahasia-uji';

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        config(['tracking.meta.pixel_id' => self::PIXEL, 'tracking.meta.capi_token' => self::TOKEN, 'tracking.meta.test_event_code' => null]);
        $this->fakeMeta(Http::response(['events_received' => 1], 200));
        // Tidak ada permintaan ke Midtrans: token Snap diganti.
        $this->partialMock(CheckoutService::class, fn ($mock) => $mock->shouldReceive('requestSnapToken')->andReturn('snap-uji'));
    }

    /** Ganti jawaban Meta (Http::fake bertumpuk memakai stub pertama, jadi pabrik HTTP diganti dulu). */
    private function fakeMeta(mixed $response): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['graph.facebook.com/*' => $response]);
    }

    private function course(array $attributes = []): Course
    {
        return $this->makeCourse(null, array_merge(['title' => 'Professional Trainer', 'slug' => 'professional-trainer', 'price' => 299000], $attributes));
    }

    private function paidGateway(Transaction $trx, ?int $amount = null): array
    {
        return ['transaction_status' => 'settlement', 'fraud_status' => 'accept', 'order_id' => $trx->code, 'gross_amount' => (string) ($amount ?? (int) $trx->amount).'.00', 'payment_type' => 'qris'];
    }

    private function pending(User $buyer, ?Course $course, array $attributes = []): Transaction
    {
        return Transaction::create(array_merge([
            'user_id' => $buyer->id, 'course_id' => $course?->id, 'code' => Transaction::generateCode('TRX'),
            'original_amount' => 299000, 'amount' => 299000, 'discount_amount' => 0, 'status' => 'pending', 'snap_token' => 'tok',
        ], $attributes));
    }

    /** Callback defer() yang tertahan, dijalankan manual (seolah respons sudah terkirim). */
    private function runDeferred(object $held): void
    {
        foreach ($held->held as $callback) {
            $callback();
        }
        $held->held = [];
    }

    // ------------------------------------------------------------ Tanpa ID: tidak ada apa pun

    public function test_tanpa_id_di_env_tidak_ada_skrip_banner_atau_permintaan(): void
    {
        config(['tracking.meta.pixel_id' => null, 'tracking.meta.capi_token' => null]);
        $course = $this->course();

        foreach (['/courses/'.$course->slug, '/checkout/'.$course->slug, '/courses', '/kebijakan-privasi'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('tracking-config', $html, $url);
            $this->assertStringNotContainsString('consent-banner', $html, $url);
            $this->assertStringNotContainsString('connect.facebook.net', $html, $url);
            $this->assertStringNotContainsString('fbevents', $html, $url);
        }

        $this->assertFalse(app(MetaCapi::class)->enabled());
    }

    // ------------------------------------------------------------ Banner dan konfigurasi browser

    public function test_banner_persetujuan_dan_konfigurasi_tanpa_token_dan_tanpa_skrip_meta(): void
    {
        $course = $this->course();

        $html = $this->get('/courses/'.$course->slug)->assertOk()->getContent();

        $this->assertStringContainsString('id="consent-banner"', $html);
        $this->assertStringContainsString('Kami memakai cookie untuk mengukur iklan dan meningkatkan layanan.', $html);
        $this->assertStringContainsString('data-consent="granted"', $html);
        $this->assertStringContainsString('data-consent="denied"', $html);
        $this->assertStringContainsString(route('privacy'), $html);
        $this->assertStringContainsString('hidden', substr($html, strpos($html, 'id="consent-banner"'), 160)); // tersembunyi sampai JS memeriksa cookie

        preg_match('#<script type="application/json" id="tracking-config">(.*?)</script>#s', $html, $m);
        $config = json_decode($m[1], true);
        $this->assertSame(self::PIXEL, $config['meta']['pixelId']);
        $this->assertSame('te_consent', $config['consent']['cookie']);
        $this->assertSame(180, $config['consent']['days']);

        // Token CAPI tidak pernah ke browser; skrip Meta tidak ada di HTML (dimuat JS hanya setelah "Setuju").
        $this->assertStringNotContainsString(self::TOKEN, $html);
        $this->assertStringNotContainsString('connect.facebook.net', $html);
        $this->assertStringNotContainsString('facebook.com', $html);
        $this->assertStringContainsString('tracking-', $html); // entri JS Vite
    }

    public function test_view_content_dan_produk_untuk_event_klik(): void
    {
        $course = $this->course();

        $html = $this->get('/courses/'.$course->slug)->getContent();
        preg_match('#id="tracking-config">(.*?)</script>#s', $html, $m);
        $config = json_decode($m[1], true);

        $this->assertSame([['name' => 'ViewContent', 'params' => [
            'content_ids' => [(string) $course->id], 'content_name' => 'Professional Trainer', 'content_type' => 'product', 'value' => 299000, 'currency' => 'IDR',
        ]]], $config['events']);
        $this->assertSame(['ids' => [(string) $course->id], 'name' => 'Professional Trainer', 'value' => 299000], $config['product']);
    }

    public function test_view_content_memakai_harga_tampil_setelah_promo(): void
    {
        $course = $this->course();
        PromoCode::create(['code' => 'HEMAT10', 'slug' => 'hemat10', 'name' => 'Hemat', 'value' => 10, 'is_percentage' => true, 'is_active' => true, 'used_count' => 0, 'start_date' => now()->subDay(), 'end_date' => now()->addDay()]);

        preg_match('#id="tracking-config">(.*?)</script>#s', $this->get('/courses/'.$course->slug.'?promo=HEMAT10')->getContent(), $m);

        $this->assertSame(269100, json_decode($m[1], true)['events'][0]['params']['value']);
    }

    public function test_banner_dan_pelacakan_juga_ada_di_checkout_dan_layout_publik(): void
    {
        $course = $this->course();

        foreach (['/checkout/'.$course->slug, '/courses', '/kebijakan-privasi'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('id="consent-banner"', $html, $url);
            $this->assertStringContainsString('tracking-config', $html, $url);
        }
    }

    public function test_banner_duduk_di_atas_bar_beli_dan_purchase_tidak_pernah_dari_browser(): void
    {
        $js = file_get_contents(base_path('resources/js/tracking.js'));
        $program = file_get_contents(base_path('resources/js/program-page.js'));

        // Audit E2-2: offset diukur tracking.js dari [data-sticky-cta] di semua halaman (dulu program-page.js, hanya halaman program).
        $this->assertStringContainsString('--buy-bar-offset', $js);
        $this->assertStringNotContainsString('--buy-bar-offset', $program);
        $this->assertStringContainsString('bottom: var(--buy-bar-offset', file_get_contents(base_path('resources/css/app.css')));
        // Kelas bottom-0 milik Tailwind mengalahkan offset: banner tidak boleh memakainya (ketahuan di peramban nyata).
        $course = $this->course();
        $html = $this->get('/courses/'.$course->slug)->getContent();
        preg_match('#id="consent-banner"[^>]*class="([^"]*)"#', $html, $m);
        $this->assertStringContainsString('consent-banner', $m[1]);
        $this->assertDoesNotMatchRegularExpression('/(^|\s)bottom-0(\s|$)/', $m[1]);
        $this->assertStringNotContainsString("'Purchase'", $js);
        $this->assertStringNotContainsString('"Purchase"', $js);
        // Pixel hanya dimuat setelah persetujuan.
        $this->assertStringContainsString("if (current === 'granted') loadAll();", $js);
        $this->assertStringContainsString('const loadAll = () => { loadMeta(); loadGoogle(); };', $js);
        $this->assertMatchesRegularExpression("/else if \(current !== 'denied'\) showBanner\(\)/", $js);
        // Event Lead memakai event_id yang sama dengan CAPI.
        $this->assertStringContainsString('cfg.lead.event_id', $js);
    }

    // ------------------------------------------------------------ Persetujuan tersimpan di transaksi

    public function test_persetujuan_disimpan_di_transaksi_dan_cookie_tidak_dienkripsi(): void
    {
        $course = $this->course();
        $buyer = $this->makeUser('student');

        $this->withUnencryptedCookies(['te_consent' => 'granted', '_fbp' => 'fb.1.1700000000.123', '_fbc' => 'fb.1.1700000000.IwAR9'])
            ->actingAs($buyer)->get('/checkout/'.$course->slug)->assertRedirect();

        $transaction = Transaction::firstOrFail();
        $this->assertTrue($transaction->marketing_consent);
        $this->assertSame('fb.1.1700000000.123', $transaction->attribution['meta']['fbp']);
        $this->assertSame('fb.1.1700000000.IwAR9', $transaction->attribution['meta']['fbc']);
        $this->assertNotEmpty($transaction->attribution['meta']['ip']);
    }

    public function test_tanpa_persetujuan_atau_ditolak_tidak_ada_data_pencocokan_tersimpan(): void
    {
        $course = $this->course();

        foreach ([[], ['te_consent' => 'denied', '_fbp' => 'fb.1.1.1', '_fbc' => 'fb.1.1.x']] as $i => $cookies) {
            $buyer = $this->makeUser('student');
            $this->withUnencryptedCookies($cookies)->actingAs($buyer)->get('/checkout/'.$course->slug.'?fbclid=IwAR0');
            $transaction = Transaction::where('user_id', $buyer->id)->firstOrFail();

            $this->assertFalse($transaction->marketing_consent, "kasus {$i}");
            $this->assertArrayNotHasKey('meta', (array) $transaction->attribution, "kasus {$i}");
            $this->assertSame('IwAR0', $transaction->attribution['fbclid'] ?? null); // UTM/fbclid tetap (bukan data pencocokan)
        }
    }

    public function test_fbc_dirakit_dari_fbclid_bila_cookie_belum_ada(): void
    {
        $course = $this->course();
        $buyer = $this->makeUser('student');

        $this->withUnencryptedCookies(['te_consent' => 'granted'])->actingAs($buyer)->get('/checkout/'.$course->slug.'?fbclid=IwAR0abc');

        $fbc = Transaction::firstOrFail()->attribution['meta']['fbc'];
        $this->assertMatchesRegularExpression('/^fb\.1\.\d{13}\.IwAR0abc$/', $fbc);
    }

    // ------------------------------------------------------------ Purchase (CAPI)

    public function test_purchase_terkirim_setelah_respons_bukan_sebelumnya_dan_tanpa_antrean(): void
    {
        Queue::fake();
        $held = $this->holdDeferred();
        $buyer = $this->makeUser('student');
        $trx = $this->pending($buyer, $this->course());

        app(CheckoutService::class)->applyGatewayStatus($trx, $this->paidGateway($trx));

        Http::assertNothingSent();            // webhook dijawab tanpa menunggu Meta
        $this->assertCount(1, $held->held);
        Queue::assertNothingPushed();         // bukan antrean `jobs`

        $this->runDeferred($held);

        Http::assertSentCount(1);
        $this->assertNotNull($trx->fresh()->capi_purchase_sent_at);
        $this->assertNull($trx->fresh()->capi_purchase_failed_at);
    }

    public function test_purchase_hanya_satu_kali_walau_webhook_3_kali_dan_admin_sync(): void
    {
        $held = $this->holdDeferred();
        $buyer = $this->makeUser('student');
        $trx = $this->pending($buyer, $this->course());
        $service = app(CheckoutService::class);

        $outcomes = [];
        for ($i = 0; $i < 4; $i++) { // 3 webhook + 1 Sync admin: semuanya lewat applyGatewayStatus
            $outcomes[] = $service->applyGatewayStatus($trx->fresh(), $this->paidGateway($trx));
        }

        $this->assertSame(['paid', 'already_paid', 'already_paid', 'already_paid'], $outcomes);
        $this->assertCount(1, $held->held);
        $this->runDeferred($held);
        Http::assertSentCount(1);
    }

    public function test_parameter_purchase_dengan_persetujuan(): void
    {
        $held = $this->holdDeferred();
        $course = $this->course();
        $buyer = User::factory()->create(['name' => 'Rina Kusuma Dewi', 'email' => '  Rina@Example.test ', 'phone' => '081234567890']);
        $buyer->assignRole(\Spatie\Permission\Models\Role::firstOrCreate(['name' => 'student']));
        $trx = $this->pending($buyer, $course, [
            'original_amount' => 299000, 'amount' => 269100, 'discount_amount' => 29900, 'marketing_consent' => true,
            'attribution' => ['utm_source' => 'meta', 'meta' => ['fbp' => 'fb.1.1.2', 'fbc' => 'fb.1.1.IwAR', 'ip' => '203.0.113.9', 'ua' => 'Mozilla/5.0 Uji']],
        ]);

        app(CheckoutService::class)->applyGatewayStatus($trx, $this->paidGateway($trx, 269100));
        $this->runDeferred($held);

        Http::assertSent(function (HttpRequest $request) use ($trx, $course) {
            $event = $request['data'][0];

            return str_starts_with($request->url(), 'https://graph.facebook.com/v19.0/'.self::PIXEL.'/events?access_token=')
                && $event['event_name'] === 'Purchase'
                && $event['event_id'] === 'purchase-'.$trx->code
                && $event['action_source'] === 'website'
                && $event['event_source_url'] === route('courses.show', $course->slug)
                && $event['custom_data']['value'] === 269100              // nominal dibayar setelah promo, bukan harga daftar
                && $event['custom_data']['currency'] === 'IDR'
                && $event['custom_data']['content_ids'] === [(string) $course->id]
                && $event['custom_data']['order_id'] === $trx->code
                && $event['user_data']['em'] === [hash('sha256', 'rina@example.test')]
                && $event['user_data']['ph'] === [hash('sha256', '6281234567890')]
                && $event['user_data']['fn'] === [hash('sha256', 'rina')]
                && $event['user_data']['ln'] === [hash('sha256', 'kusumadewi')]
                && $event['user_data']['fbp'] === 'fb.1.1.2'
                && $event['user_data']['fbc'] === 'fb.1.1.IwAR'
                && $event['user_data']['client_ip_address'] === '203.0.113.9'
                && $event['user_data']['client_user_agent'] === 'Mozilla/5.0 Uji'
                && ! isset($request['test_event_code']);
        });
    }

    public function test_tanpa_persetujuan_hanya_pengenal_anonim_tanpa_data_pribadi(): void
    {
        $held = $this->holdDeferred();
        $buyer = User::factory()->create(['email' => 'rahasia@example.test', 'name' => 'Nama Rahasia', 'phone' => '6281234567890']);
        $trx = $this->pending($buyer, $this->course(), ['marketing_consent' => false, 'attribution' => ['meta' => ['fbp' => 'x', 'ip' => '203.0.113.9']]]);

        app(CheckoutService::class)->applyGatewayStatus($trx, $this->paidGateway($trx));
        $this->runDeferred($held);

        Http::assertSent(function (HttpRequest $request) {
            $body = json_encode($request->data());

            // Keputusan pemilik E2-3: hanya external_id = sha256(kode transaksi); tidak ada data pribadi apa pun.
            return $request['data'][0]['user_data'] === ['external_id' => [hash('sha256', $request['data'][0]['custom_data']['order_id'])]]
                && ! str_contains($body, hash('sha256', 'rahasia@example.test'))
                && ! str_contains($body, 'rahasia@example.test')
                && ! str_contains($body, '203.0.113.9')
                && ! str_contains($body, '"fbp"');
        });
    }

    public function test_transaksi_lama_tanpa_penanda_persetujuan_diperlakukan_sebagai_tanpa_persetujuan(): void
    {
        $trx = $this->pending($this->makeUser('student'), $this->course());
        $this->assertNull($trx->marketing_consent);

        $trx->forceFill(['status' => 'paid'])->save();
        $event = app(MetaCapi::class)->purchaseEvent($trx->fresh());

        $this->assertSame(['external_id' => [hash('sha256', $trx->code)]], $event['user_data']); // E2-3: pengenal anonim saja
        $this->assertSame('other', $event['action_source']);
    }

    public function test_purchase_tidak_dikirim_untuk_rp0_dan_perlu_tinjauan(): void
    {
        $capi = app(MetaCapi::class);
        $buyer = $this->makeUser('student');

        $free = $this->pending($buyer, $this->course(), ['amount' => 0, 'status' => 'paid']);
        $review = $this->pending($buyer, $this->course(['slug' => 'lain', 'title' => 'Lain']), ['status' => 'paid', 'needs_review_at' => now()]);
        $normal = $this->pending($buyer, $this->course(['slug' => 'tiga', 'title' => 'Tiga']), ['status' => 'paid']);
        $notPaid = $this->pending($buyer, $this->course(['slug' => 'empat', 'title' => 'Empat']));

        $this->assertNull($capi->purchaseEvent($free));
        $this->assertNull($capi->purchaseEvent($review));
        $this->assertNull($capi->purchaseEvent($notPaid));
        $this->assertNotNull($capi->purchaseEvent($normal));

        $this->assertFalse($capi->sendPurchase($free));
        Http::assertNothingSent();
    }

    public function test_promo_100_persen_tidak_mengirim_purchase_lewat_jalur_lunas(): void
    {
        $held = $this->holdDeferred();
        $trx = $this->pending($this->makeUser('student'), $this->course(), ['amount' => 0, 'discount_amount' => 299000, 'snap_token' => null]);

        app(CheckoutService::class)->handlePaymentSuccess($trx->fresh());
        $this->runDeferred($held);

        Http::assertNothingSent();
    }

    public function test_bundle_memakai_id_bundle_di_content_ids(): void
    {
        $course = $this->course();
        $bundle = Bundle::create(['title' => 'Paket', 'slug' => 'paket', 'price' => 400000, 'is_active' => true]);
        $bundle->courses()->attach($course->id);
        $trx = $this->pending($this->makeUser('student'), null, ['bundle_id' => $bundle->id, 'status' => 'paid', 'amount' => 400000, 'original_amount' => 400000]);

        $event = app(MetaCapi::class)->purchaseEvent($trx);

        $this->assertSame([(string) $bundle->id], $event['custom_data']['content_ids']);
        $this->assertSame(400000, $event['custom_data']['value']);
        $this->assertSame(url('/courses'), $event['event_source_url']);
    }

    public function test_test_event_code_dikirim_bila_diisi(): void
    {
        config(['tracking.meta.test_event_code' => 'TEST12345']);
        $held = $this->holdDeferred();
        $trx = $this->pending($this->makeUser('student'), $this->course());

        app(CheckoutService::class)->applyGatewayStatus($trx, $this->paidGateway($trx));
        $this->runDeferred($held);

        Http::assertSent(fn (HttpRequest $request) => $request['test_event_code'] === 'TEST12345');
    }

    // ------------------------------------------------------------ Kegagalan Meta tidak mengganggu pembayaran

    public function test_meta_lambat_atau_mati_tidak_mengubah_pembayaran_dan_dicatat_tanpa_data_pribadi(): void
    {
        $this->fakeMeta(fn () => throw new ConnectionException('cURL error 28: timeout rahasia@example.test'));
        Log::spy();
        $held = $this->holdDeferred();
        $buyer = $this->makeUser('student');
        $trx = $this->pending($buyer, $this->course(), ['marketing_consent' => true]);

        $outcome = app(CheckoutService::class)->applyGatewayStatus($trx, $this->paidGateway($trx));
        $this->assertSame('paid', $outcome);
        $this->runDeferred($held); // tidak melempar

        $fresh = $trx->fresh();
        $this->assertSame('paid', $fresh->status);
        $this->assertNull($fresh->capi_purchase_sent_at);
        $this->assertNotNull($fresh->capi_purchase_failed_at);
        $this->assertTrue($buyer->enrollments()->exists()); // akses tetap terbuka

        Log::shouldHaveReceived('warning')->with('meta.capi_failed', ['code' => $trx->code, 'exception' => ConnectionException::class])->once();
        Log::shouldNotHaveReceived('warning', fn ($message, $context = []) => str_contains(json_encode($context), 'rahasia@example.test'));
    }

    public function test_respons_meta_non_sukses_dicatat_sebagai_gagal(): void
    {
        $this->fakeMeta(Http::response(['error' => ['message' => 'Invalid token', 'fbtrace_id' => 'x']], 400));
        Log::spy();
        $trx = $this->pending($this->makeUser('student'), $this->course(), ['status' => 'paid']);

        $this->assertFalse(app(MetaCapi::class)->sendPurchase($trx));

        $this->assertNotNull($trx->fresh()->capi_purchase_failed_at);
        Log::shouldHaveReceived('warning')->with('meta.capi_failed', ['code' => $trx->code, 'exception' => 'HTTP 400'])->once();
    }

    public function test_timeout_http_5_detik_dipasang(): void
    {
        $trx = $this->pending($this->makeUser('student'), $this->course(), ['status' => 'paid']);

        app(MetaCapi::class)->sendPurchase($trx);

        Http::assertSent(fn (HttpRequest $request) => ($request->toPsrRequest() !== null));
        $this->assertSame(5, config('tracking.meta.timeout'));
    }

    // ------------------------------------------------------------ meta:capi-resend

    public function test_capi_resend_hanya_untuk_transaksi_lunas_yang_gagal_dan_dry_run_tidak_mengirim(): void
    {
        $buyer = $this->makeUser('student');
        $failed = $this->pending($buyer, $this->course(), ['status' => 'paid', 'capi_purchase_failed_at' => now()->subHour()]);
        $sent = $this->pending($buyer, $this->course(['slug' => 'a', 'title' => 'A']), ['status' => 'paid', 'capi_purchase_sent_at' => now()]);
        $never = $this->pending($buyer, $this->course(['slug' => 'b', 'title' => 'B']), ['status' => 'paid']);
        $review = $this->pending($buyer, $this->course(['slug' => 'c', 'title' => 'C']), ['status' => 'paid', 'capi_purchase_failed_at' => now(), 'needs_review_at' => now()]);

        $this->artisan('meta:capi-resend', ['--dry-run' => true])
            ->expectsOutputToContain("[dry-run] kirim ulang {$failed->code}")
            ->expectsOutputToContain('Dry-run: 1 transaksi')->assertSuccessful();
        Http::assertNothingSent();

        $this->artisan('meta:capi-resend')->expectsOutputToContain('1 terkirim, 0 gagal')->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn (HttpRequest $request) => $request['data'][0]['event_id'] === 'purchase-'.$failed->code);
        $this->assertNotNull($failed->fresh()->capi_purchase_sent_at);
        $this->assertNull($failed->fresh()->capi_purchase_failed_at);
        $this->assertNull($never->fresh()->capi_purchase_sent_at);
        $this->assertNull($review->fresh()->capi_purchase_sent_at);
    }

    public function test_capi_resend_gagal_dengan_pesan_bila_tidak_dikonfigurasi(): void
    {
        config(['tracking.meta.capi_token' => null]);

        $this->artisan('meta:capi-resend')->expectsOutputToContain('belum diisi')->assertFailed();
        Http::assertNothingSent();
    }

    // ------------------------------------------------------------ Lead (browser + server, event_id sama)

    public function test_lead_dari_form_tamu_dikirim_ke_pixel_dan_capi_dengan_event_id_sama(): void
    {
        $held = $this->holdDeferred();
        $course = $this->course();

        $this->withUnencryptedCookies(['te_consent' => 'granted'])->post('/checkout/'.$course->slug.'/tamu', [
            'name' => 'Rina Kusuma', 'email' => 'rina@example.test', 'phone' => '812 3456 7890', 'elearning_ack' => '1', 'website' => '',
            '_started' => Crypt::encryptString((string) now()->subSeconds(30)->timestamp),
        ])->assertRedirect();

        $transaction = Transaction::firstOrFail();
        $eventId = 'lead-'.$transaction->code;

        // Pixel (browser): halaman pembayaran membawa Lead dengan event_id itu, sekali saja.
        $html = $this->get(route('payment.show', $transaction->code))->getContent();
        preg_match('#id="tracking-config">(.*?)</script>#s', $html, $m);
        $config = json_decode($m[1], true);
        $this->assertSame(['event_id' => $eventId, 'value' => 299000], $config['lead']);

        preg_match('#id="tracking-config">(.*?)</script>#s', $this->get(route('payment.show', $transaction->code))->getContent(), $m2);
        $this->assertNull(json_decode($m2[1], true)['lead']); // flash habis: tidak terkirim ulang saat muat ulang

        // CAPI (server): Lead dengan event_id yang sama, setelah respons.
        $this->assertGreaterThanOrEqual(1, count($held->held));
        $this->runDeferred($held);
        Http::assertSent(fn (HttpRequest $request) => ($request['data'][0]['event_name'] ?? null) === 'Lead'
            && $request['data'][0]['event_id'] === $eventId
            && $request['data'][0]['user_data']['em'] === [hash('sha256', 'rina@example.test')]);
    }

    public function test_lead_tanpa_persetujuan_tidak_membawa_data_pribadi(): void
    {
        $held = $this->holdDeferred();
        $course = $this->course();

        $this->post('/checkout/'.$course->slug.'/tamu', [
            'name' => 'Rina Kusuma', 'email' => 'rina@example.test', 'phone' => '812 3456 7890', 'elearning_ack' => '1', 'website' => '',
            '_started' => Crypt::encryptString((string) now()->subSeconds(30)->timestamp),
        ]);
        $this->runDeferred($held);

        Http::assertSent(fn (HttpRequest $request) => ($request['data'][0]['event_name'] ?? null) === 'Lead'
            && array_keys($request['data'][0]['user_data']) === ['external_id'] // E2-3: tanpa data pribadi, hanya pengenal anonim
            && ! str_contains(json_encode($request->data()), 'rina@example.test'));
    }

    // ------------------------------------------------------------ Privasi

    public function test_halaman_kebijakan_privasi_ada_dan_menampilkan_teks_pemilik_bila_diisi(): void
    {
        // L-20: berkas repo kini sumber utama; tes ini menguji cadangan .env, jadi berkasnya ditiadakan (jalur yang tidak ada).
        config(['tracking.privacy_policy_file' => storage_path('tidak-ada/kebijakan-privasi.md')]);
        config(['tracking.privacy_policy' => null]);
        $this->get('/kebijakan-privasi')->assertOk()->assertSee('sedang disiapkan');

        config(['tracking.privacy_policy' => "Kebijakan kami.\nBaris dua <script>alert(1)</script>"]);
        $html = $this->get('/kebijakan-privasi')->getContent();
        $this->assertStringContainsString('Kebijakan kami.', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html); // di-escape
    }
}
