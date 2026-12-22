<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\InhouseRequest;
use App\Models\Lesson;
use App\Services\Tracking\MetaCapi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E8, tambahan setelah E13): Lead sisi server (Meta Conversions API) untuk form permintaan In-House. event_id `inhouse-{id}`
 * sama dengan eventID Pixel di halaman konfirmasi (deduplikasi). Kebijakan E2-3: dengan persetujuan cookie data ter-hash + fbp/fbc/IP/UA;
 * tanpa persetujuan hanya `external_id` buram. Instansi, jumlah peserta, dan catatan tidak pernah dikirim.
 */
class InhouseLeadCapiTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const COOKIES_GRANTED = ['te_consent' => 'granted', '_fbp' => 'fb.1.1700000000.123456', '_fbc' => 'fb.1.1700000000.IwAR9'];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'program_pages.inhouse_form' => true,
            'program_pages.sales_email' => 'sales@trilogika.test',
            'program_pages.admin_whatsapp' => '',
            'tracking.meta.pixel_id' => '123456789',
            'tracking.meta.capi_token' => 'token-uji-rahasia',
            'tracking.meta.send_without_consent' => true,
            'tracking.google.ga4_measurement_id' => null,
            'tracking.google.ads_id' => null,
        ]);
        Notification::fake();
        Http::swap(new Factory);
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);
    }

    private function course(): Course
    {
        $course = $this->makeCourse(null, ['title' => 'Professional Trainer', 'slug' => 'professional-trainer', 'price' => 299000]);
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video', 'slug' => 'v-'.$course->id, 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);

        return $course;
    }

    private function form(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Budi Santoso', 'organization' => 'PT Maju Bersama', 'participants' => '25', 'phone' => '812 3456 7890',
            'email' => 'Budi@Maju.Test', 'notes' => 'Rahasia internal: target Maret 2027', 'website' => '',
            '_started' => Crypt::encryptString((string) now()->subSeconds(30)->timestamp),
        ], $overrides);
    }

    /** Kirim form dengan cookie tertentu; kembalikan callback `defer` yang tertahan (dijalankan setelah respons). */
    private function submit(Course $course, array $cookies = [], array $overrides = [], ?object $held = null): object
    {
        $held ??= $this->holdDeferred();
        $this->withUnencryptedCookies($cookies)->post(route('inhouse.store', $course->slug), $this->form($overrides));

        return $held;
    }

    private function flush(object $held): void
    {
        foreach ($held->held as $callback) {
            $callback();
        }
    }

    /** @return list<array<string, mixed>> */
    private function sentEvents(): array
    {
        $events = [];
        Http::assertSent(function ($request) use (&$events) {
            $events[] = $request->data()['data'][0];

            return true;
        });

        return $events;
    }

    // ------------------------------------------------------------ Dengan persetujuan

    public function test_dengan_persetujuan_lead_membawa_data_ter_hash_fbp_fbc_ip_dan_user_agent(): void
    {
        $course = $this->course();

        $held = $this->withHeader('User-Agent', 'Mozilla/5.0 (UjiCAPI)')->submit($course, self::COOKIES_GRANTED);
        $row = InhouseRequest::firstOrFail();

        $this->assertCount(1, $held->held);
        Http::assertNothingSent();                                   // dijalankan setelah respons, bukan saat permintaan
        $this->flush($held);

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/123456789/events') && $request['data'][0]['event_name'] === 'Lead');
        [$event] = $this->sentEvents();

        $this->assertSame('inhouse-'.$row->id, $event['event_id']);
        $this->assertSame('website', $event['action_source']);
        $this->assertSame(route('inhouse.create', $course->slug), $event['event_source_url']);
        $this->assertEqualsWithDelta(time(), $event['event_time'], 5);

        $user = $event['user_data'];
        $this->assertSame([hash('sha256', 'budi@maju.test')], $user['em']);
        $this->assertSame([hash('sha256', '6281234567890')], $user['ph']);
        $this->assertSame([hash('sha256', 'budi')], $user['fn']);
        $this->assertSame([hash('sha256', 'santoso')], $user['ln']);
        $this->assertSame('fb.1.1700000000.123456', $user['fbp']);
        $this->assertSame('fb.1.1700000000.IwAR9', $user['fbc']);
        $this->assertSame('127.0.0.1', $user['client_ip_address']);
        $this->assertSame('Mozilla/5.0 (UjiCAPI)', $user['client_user_agent']);

        $this->assertSame(['value' => 0, 'currency' => 'IDR', 'content_ids' => [(string) $course->id], 'content_type' => 'product', 'content_category' => 'inhouse_request'], $event['custom_data']);
    }

    public function test_data_instansi_peserta_catatan_dan_email_mentah_tidak_pernah_dikirim_ke_meta(): void
    {
        $held = $this->submit($this->course(), self::COOKIES_GRANTED);
        $this->flush($held);

        $json = json_encode($this->sentEvents()[0]);

        foreach (['Budi', 'Santoso', 'Maju', 'PT Maju', 'Rahasia internal', 'Maret 2027', '@', '6281234567890', '812 3456 7890'] as $needle) {
            $this->assertStringNotContainsStringIgnoringCase($needle, $json, $needle);
        }
        $this->assertStringNotContainsString('token-uji-rahasia', $json);                    // token CAPI hanya di URL permintaan, bukan di isi
    }

    public function test_dengan_persetujuan_tanpa_cookie_fbp_fbc_kuncinya_dilewati_dan_fbc_dirakit_dari_fbclid(): void
    {
        $course = $this->course();
        $this->get(route('inhouse.create', ['course' => $course->slug, 'fbclid' => 'IwAR0abc']));

        $held = $this->submit($course, ['te_consent' => 'granted']);
        $this->flush($held);

        $user = $this->sentEvents()[0]['user_data'];
        $this->assertArrayNotHasKey('fbp', $user);
        $this->assertStringStartsWith('fb.1.', $user['fbc']);
        $this->assertStringEndsWith('.IwAR0abc', $user['fbc']);
        foreach ($user as $key => $value) {
            $this->assertNotNull($value, $key);
            $this->assertNotSame('', $value, $key);
        }
    }

    // ------------------------------------------------------------ Tanpa persetujuan

    public function test_tanpa_persetujuan_hanya_external_id_buram_tanpa_data_pribadi(): void
    {
        foreach ([[], ['te_consent' => 'denied', '_fbp' => 'fb.1.1.1', '_fbc' => 'fb.1.1.x']] as $i => $cookies) {
            Http::swap(new Factory);
            Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);
            $course = $i === 0 ? $this->course() : Course::firstOrFail();

            $held = $this->withHeader('User-Agent', 'Mozilla/5.0 (Rahasia)')->submit($course, $cookies, ['email' => "tanpa{$i}@maju.test", 'organization' => "PT Uji {$i}"]);
            $this->flush($held);

            [$event] = $this->sentEvents();
            $row = InhouseRequest::orderByDesc('id')->firstOrFail();

            $this->assertSame('inhouse-'.$row->id, $event['event_id']);
            $this->assertSame('other', $event['action_source']);
            $this->assertSame(['external_id' => [hash('sha256', 'inhouse-'.$row->id)]], $event['user_data']);
            $json = json_encode($event);
            foreach (['@', 'Budi', 'Santoso', '6281234567890', 'Rahasia', '127.0.0.1', 'fb.1.'] as $needle) {
                $this->assertStringNotContainsString($needle, $json, $needle);
            }
        }
    }

    public function test_saklar_tanpa_persetujuan_mati_tidak_ada_event_untuk_pengunjung_yang_menolak_cookie(): void
    {
        config(['tracking.meta.send_without_consent' => false]);

        $held = $this->submit($this->course(), ['te_consent' => 'denied']);
        $this->flush($held);

        Http::assertNothingSent();
        $this->assertSame(1, InhouseRequest::count());                                         // permintaan tetap tersimpan

        // Dengan persetujuan tetap terkirim.
        $held = $this->submit(Course::firstOrFail(), self::COOKIES_GRANTED, ['email' => 'lain@maju.test', 'organization' => 'PT Lain']);
        $this->flush($held);
        Http::assertSentCount(1);
    }

    // ------------------------------------------------------------ Deduplikasi dengan Pixel

    public function test_event_id_server_sama_dengan_event_id_pixel_di_halaman_konfirmasi(): void
    {
        $course = $this->course();
        $held = $this->holdDeferred();

        $html = $this->withUnencryptedCookies(self::COOKIES_GRANTED)->followingRedirects()->post(route('inhouse.store', $course->slug), $this->form())->getContent();
        $row = InhouseRequest::firstOrFail();

        $this->assertStringContainsString('"lead":{"event_id":"inhouse-'.$row->id.'","value":0}', $html);      // eventID Pixel
        $this->flush($held);
        $this->assertSame('inhouse-'.$row->id, $this->sentEvents()[0]['event_id']);                          // event_id CAPI
    }

    // ------------------------------------------------------------ Hanya permintaan baru yang sah

    public function test_klik_ganda_bot_dan_isian_tidak_sah_tidak_menghasilkan_event_kedua_atau_apa_pun(): void
    {
        $course = $this->course();
        $held = $this->holdDeferred();

        $this->submit($course, self::COOKIES_GRANTED, [], $held);
        $this->submit($course, self::COOKIES_GRANTED, [], $held);                                          // klik ganda: duplikat
        $this->submit($course, self::COOKIES_GRANTED, ['website' => 'http://spam.test', 'email' => 'bot@maju.test'], $held);
        $this->submit($course, self::COOKIES_GRANTED, ['participants' => '0', 'email' => 'salah@maju.test'], $held);
        $this->submit($course, self::COOKIES_GRANTED, ['_started' => Crypt::encryptString((string) now()->subHours(3)->timestamp), 'email' => 'lama@maju.test'], $held);

        $this->assertSame(1, InhouseRequest::count());
        $this->assertCount(1, $held->held);
        $this->flush($held);
        Http::assertSentCount(1);
    }

    public function test_batas_per_menit_dan_email_menolak_tanpa_event(): void
    {
        $course = $this->course();
        $held = $this->holdDeferred();

        for ($i = 1; $i <= 5; $i++) {
            $this->submit($course, [], ['email' => "u{$i}@maju.test", 'organization' => "PT {$i}"], $held);
        }
        $this->submit($course, [], ['email' => 'u6@maju.test', 'organization' => 'PT 6'], $held);          // ke-6 dalam semenit: ditolak

        $this->assertSame(5, InhouseRequest::count());
        $this->assertCount(5, $held->held);
    }

    // ------------------------------------------------------------ Tidak aktif / gagal

    public function test_tanpa_pixel_atau_token_capi_tidak_ada_event_dan_tidak_ada_callback(): void
    {
        foreach ([['capi_token' => null, 'pixel_id' => '123456789'], ['capi_token' => 'token-uji-rahasia', 'pixel_id' => null]] as $i => $meta) {
            config(['tracking.meta.capi_token' => $meta['capi_token'], 'tracking.meta.pixel_id' => $meta['pixel_id']]);
            $course = Course::first() ?? $this->course();

            $held = $this->submit($course, self::COOKIES_GRANTED, ['email' => "off{$i}@maju.test", 'organization' => "PT Off {$i}"]);

            $this->assertFalse(app(MetaCapi::class)->enabled());
            $this->assertCount(0, $held->held);
        }

        Http::assertNothingSent();
        $this->assertSame(2, InhouseRequest::count());
    }

    public function test_meta_gagal_atau_timeout_tidak_mengganggu_pengunjung_dan_hanya_dicatat_tanpa_data_pribadi(): void
    {
        Log::spy();
        $course = $this->course();

        foreach (['http500' => Http::response([], 500), 'timeout' => fn () => throw new ConnectionException('cURL error 28: timeout')] as $label => $fake) {
            Http::swap(new Factory);
            Http::fake(['graph.facebook.com/*' => $fake]);

            $held = $this->submit($course, self::COOKIES_GRANTED, ['email' => "{$label}@maju.test", 'organization' => "PT {$label}"]);
            $this->flush($held);                                                                          // tidak melempar
        }

        $this->assertSame(2, InhouseRequest::count());                                                    // permintaan tersimpan
        Log::shouldHaveReceived('warning')->withArgs(function ($message, $context = []) {
            $flat = json_encode($context);

            return $message === 'meta.capi_failed' && str_starts_with((string) ($context['code'] ?? ''), 'inhouse-')
                && ! str_contains($flat, '@') && ! str_contains($flat, 'Budi') && ! str_contains($flat, 'token-uji-rahasia');
        })->twice();
    }

    public function test_tracker_yang_melempar_galat_tidak_menggagalkan_form(): void
    {
        $this->mock(\App\Services\Tracking\ConversionTracker::class, fn ($mock) => $mock->shouldReceive('inhouseLead')->andThrow(new \RuntimeException('boom')));
        Log::spy();
        $course = $this->course();

        $response = $this->submit($course);

        $this->assertSame(1, InhouseRequest::count());
        Log::shouldHaveReceived('warning')->withArgs(fn ($message) => $message === 'inhouse.tracking_failed')->once();
    }

    public function test_tidak_ada_purchase_dan_jalur_uang_tidak_disebut(): void
    {
        $held = $this->submit($this->course(), self::COOKIES_GRANTED);
        $this->flush($held);

        $this->assertSame('Lead', $this->sentEvents()[0]['event_name']);
        $this->assertStringNotContainsString('Purchase', json_encode($this->sentEvents()));

        $source = file_get_contents(base_path('app/Http/Controllers/InhouseRequestController.php'));
        foreach (['applyGatewayStatus', 'transaction_codes', 'needs_review_at', 'Transaction::'] as $needle) {
            $this->assertStringNotContainsString($needle, $source, $needle);
        }
    }
}
