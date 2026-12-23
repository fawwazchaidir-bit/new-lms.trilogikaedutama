<?php

namespace Tests\Feature\Fms;

use App\Livewire\Admin\FmsOutbox as FmsOutboxPage;
use App\Livewire\Admin\FmsOutboxDetail;
use App\Models\FmsOutbox;
use App\Models\User;
use App\Services\Fms\FmsOutboxSender;
use App\Services\Fms\FmsTargetHold;
use App\Support\FmsConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7bSchema;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-7c (U-38 = YA): halaman Outbox FMS (daftar dan rincian) menampilkan SEBAB penahanan per target, kredensial atau URL, dengan teks
 * tetap buatan LMS (bukan teks dari FMS). Daftar tetap hanya baca (tanpa tombol, formulir, atau metode publik baru); HTML tidak memuat URL,
 * host, Location, Key ID, rahasia, sidik, atau data pembeli. Teks sebab kredensial L-7b tidak berubah.
 */
class FmsUrlHoldPageTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use EnsuresFmsL7bSchema;
    use FakesFmsServer;
    use RefreshDatabase;

    private const NOTE = 'URL target sudah diperbaiki, coba lagi.';

    private int $sequence = 980000;

    private ?User $admin = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureFmsL7bSchema();
        Carbon::setTestNow(Carbon::parse('2027-01-13 03:00:00', 'UTC'));
        $this->setUpFms();
        $this->fakeFms();
        $this->enableFmsSync();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Paginator::defaultView('pagination::tailwind');
        Paginator::defaultSimpleView('pagination::simple-tailwind');

        parent::tearDown();
    }

    private function admin(): User
    {
        return $this->admin ??= $this->adminUser();
    }

    private function listHtml(): string
    {
        return Livewire::actingAs($this->admin())->test(FmsOutboxPage::class)->html();
    }

    private function detail(FmsOutbox $row)
    {
        return Livewire::actingAs($this->admin())->test(FmsOutboxDetail::class, ['outbox' => $row->id]);
    }

    private function pending(string $target = 'staging'): FmsOutbox
    {
        return $this->outboxRow([
            'transaction_id' => ++$this->sequence, 'target' => $target, 'status' => FmsOutbox::STATUS_PENDING,
            'alasan_kode' => null, 'alasan_catatan' => null, 'next_attempt_at' => null,
        ]);
    }

    private function marker(int $status = 404, string $target = 'staging', array $attributes = []): FmsOutbox
    {
        return $this->outboxRow(array_merge([
            'transaction_id' => ++$this->sequence, 'target' => $target, 'status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null,
            'alasan_catatan' => FmsTargetHold::failureNote(FmsTargetHold::causeFor($status), $status, null, true),
            'attempts' => 1, 'last_http_status' => $status, 'last_reason' => null, 'last_attempt_at' => now(),
            'sidik_kredensial' => FmsConfig::credentialFingerprint($target),
        ], $attributes));
    }

    // ------------------------------------------------------------------------------------------------------------- daftar

    public function test_banner_daftar_sebab_url_memakai_teks_tetap_tanpa_kode_reason_dan_menaut_ke_penanda(): void
    {
        $marker = $this->marker(404, 'staging', ['last_reason' => 'NOT_FOUND']);
        $this->pending();
        $this->pending();

        $html = $this->listHtml();

        $this->assertStringContainsString('data-hold="staging"', $html);
        $this->assertStringContainsString('data-hold-cause="url"', $html);
        $this->assertStringContainsString('Target staging ditahan.', $html);
        $this->assertStringContainsString('URL target tidak ditemukan atau ditolak FMS (HTTP 404); 2 baris menunggu tidak dikirim. Periksa URL target di', $html);
        $this->assertStringNotContainsString('FMS menolak kredensial', $html);
        preg_match('/<div[^>]*data-hold="staging".*?<\/div>/s', $html, $banner);
        $this->assertNotSame([], $banner);
        $this->assertStringNotContainsString('NOT_FOUND', $banner[0], 'banner tidak menampilkan kode reason dari URL yang salah (kolom daftar menampilkan token tersaring seperti biasa)');
        $this->assertMatchesRegularExpression('/<a href="'.preg_quote(route('admin.fms-outbox.show', $marker->id), '/').'" data-hold-link/', $html);
        $this->assertStringNotContainsString('data-hold-mixed', $html);
    }

    public function test_banner_daftar_sebab_kredensial_tidak_berubah(): void
    {
        $this->marker(401, 'staging', ['last_reason' => 'AUTH_FAILED']);
        $this->pending();

        $html = $this->listHtml();

        $this->assertStringContainsString('data-hold-cause="kredensial"', $html);
        $this->assertStringContainsString('FMS menolak kredensial (HTTP 401 AUTH_FAILED); 1 baris menunggu tidak dikirim sampai URL, Key ID, atau rahasia target di', $html);
        $this->assertStringNotContainsString('URL target tidak ditemukan atau ditolak FMS', $html);
    }

    public function test_status_target_di_kotak_keadaan_per_sebab(): void
    {
        $this->marker(405, 'staging');
        $this->marker(403, 'produksi', ['last_reason' => 'FORBIDDEN']);

        $html = $this->listHtml();

        $this->assertMatchesRegularExpression('/data-target-state="staging".*?Ditahan: URL target tidak ditemukan atau ditolak FMS \(HTTP 405\)/s', $html);
        $this->assertMatchesRegularExpression('/data-target-state="produksi".*?Ditahan: FMS menolak kredensial \(HTTP 403 FORBIDDEN\)/s', $html);
    }

    public function test_banner_campuran_menyebut_sebab_tertua_dan_kalimat_tetap_sebab_lain(): void
    {
        $this->marker(401, 'staging', ['last_reason' => 'AUTH_FAILED']);
        $this->marker(404);

        $html = $this->listHtml();

        $this->assertStringContainsString('data-hold-cause="kredensial"', $html, 'sebab penanda tertua');
        $this->assertStringContainsString('data-hold-causes="kredensial,url"', $html);
        $this->assertStringContainsString('data-hold-mixed', $html);
        $this->assertStringContainsString('Ada penanda lain dengan sebab berbeda (kredensial dan URL target)', $html);
        $this->assertStringContainsString('data-hold-markers="2"', $html);
    }

    public function test_daftar_tetap_hanya_baca_tanpa_tombol_formulir_atau_metode_publik_baru(): void
    {
        $this->marker(404);
        $this->pending();

        $html = $this->listHtml();

        $this->assertStringNotContainsString('wire:click', $html);
        $this->assertStringNotContainsString('<form', $html);
        $this->assertStringNotContainsString('<button', $html);

        $class = new \ReflectionClass(FmsOutboxPage::class);
        $own = array_values(array_map(fn (\ReflectionMethod $m) => $m->getName(), array_filter(
            $class->getMethods(\ReflectionMethod::IS_PUBLIC),
            fn (\ReflectionMethod $m) => $m->getFileName() === $class->getFileName(),
        )));
        $this->assertEqualsCanonicalizing(['updatedStatusFilter', 'updatedTargetFilter', 'updatedReasonFilter', 'updatedSearch', 'render'], $own);
    }

    public function test_banner_cron_mati_tidak_menghitung_target_yang_ditahan_karena_url(): void
    {
        $this->marker(404);
        $this->pending('staging');
        FmsOutbox::sales()->withStatus(FmsOutbox::STATUS_PENDING)->update(['next_attempt_at' => now()->subHours(3)]);

        $this->assertStringNotContainsString('data-overdue', $this->listHtml(), 'penahanan bukan tanda cron mati');
    }

    // ------------------------------------------------------------------------------------------------------------- rincian

    public function test_rincian_penanda_sebab_url_menjelaskan_url_dan_status_tanpa_kode_reason(): void
    {
        $marker = $this->marker(302, 'staging', ['last_reason' => 'REDIRECT_KODE']);

        $html = $this->detail($marker)->html();

        $this->assertStringContainsString('data-hold-notice="aktif" data-hold-cause="url"', $html);
        $this->assertStringContainsString('URL target tidak ditemukan atau ditolak FMS (HTTP 302)', $html);
        $this->assertStringContainsString('Perbaiki URL target di', $html);
        $this->assertStringNotContainsString('FMS menolak kredensial target ini', $html);
        $this->assertStringContainsString('Coba lagi', $html);
        $this->assertStringNotContainsString('data-hold-mixed', $html);
    }

    public function test_rincian_penanda_sebab_kredensial_tidak_berubah(): void
    {
        $marker = $this->marker(401, 'staging', ['last_reason' => 'AUTH_FAILED']);

        $html = $this->detail($marker)->html();

        $this->assertStringContainsString('data-hold-notice="aktif" data-hold-cause="kredensial"', $html);
        $this->assertStringContainsString('FMS menolak kredensial target ini; selama URL, Key ID, dan rahasia target di', $html);
        $this->assertStringNotContainsString('URL target tidak ditemukan atau ditolak FMS (HTTP', $html);
    }

    public function test_rincian_penanda_campuran_menyebut_sebab_lain_dan_jumlah_penanda_lain(): void
    {
        $credential = $this->marker(403, 'staging', ['last_reason' => 'FORBIDDEN']);
        $url = $this->marker(404);

        $html = $this->detail($url)->html();

        $this->assertStringContainsString('data-hold-cause="url"', $html, 'sebab baris ini sendiri');
        $this->assertStringContainsString('data-hold-mixed', $html);
        $this->assertStringContainsString('Ada penanda lain dengan sebab berbeda (kredensial dan URL target)', $html);
        $this->assertStringContainsString('data-hold-others="1"', $html);
        $this->assertNotNull($credential->id);
    }

    public function test_rincian_baris_menunggu_di_target_ditahan_karena_url_menjelaskan_sebab_dan_menaut_ke_penanda(): void
    {
        $marker = $this->marker(404);
        $pending = $this->pending();

        $html = $this->detail($pending)->html();

        $this->assertStringContainsString('data-hold-notice="target" data-hold-cause="url"', $html);
        $this->assertStringContainsString('Target staging sedang ditahan.', $html);
        $this->assertStringContainsString('URL target tidak ditemukan atau ditolak FMS (HTTP 404); baris ini tidak dikirim sampai penahanan lepas', $html);
        $this->assertMatchesRegularExpression('/<a href="'.preg_quote(route('admin.fms-outbox.show', $marker->id), '/').'" data-hold-link/', $html);
        $this->assertStringNotContainsString('FMS menolak kredensial target ini', $html);
    }

    public function test_rincian_penanda_basi_sebab_url_menyebut_pemulihan_otomatis_tanpa_kata_kredensial(): void
    {
        $marker = $this->marker(404);
        $connections = config('fms.connections');
        $connections['staging']['url'] = 'https://fms-staging.example.test/api/integration/v2/lms-sales';
        config(['fms.connections' => $connections]);

        $html = $this->detail($marker)->html();

        $this->assertStringContainsString('data-hold-notice="basi" data-hold-cause="url"', $html);
        $this->assertStringContainsString('URL, Key ID, atau rahasia target staging sudah berubah sejak baris ini gagal (URL target tidak ditemukan atau ditolak FMS)', $html);
        $this->assertStringContainsString('pengirim mengembalikannya ke antrean otomatis', $html);
        $this->assertStringNotContainsString('Kredensial target staging sudah berubah', $html);
    }

    public function test_pesan_hasil_coba_lagi_dan_tutup_pada_baris_di_target_ditahan_karena_url_menyebut_sebab_url(): void
    {
        $first = $this->marker(404);
        $second = $this->marker(404);

        $closed = $this->detail($first)->set('catatan', self::NOTE)->call('tutup')->html();
        $this->assertMatchesRegularExpression('/data-action-message data-action-ok="1".*?Target staging masih ditahan oleh baris penanda #'.$second->id.'/s', $closed);

        $plain = $this->outboxRow([
            'transaction_id' => ++$this->sequence, 'target' => 'staging', 'status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null,
            'attempts' => 1, 'last_http_status' => 400, 'alasan_catatan' => 'FMS menolak permintaan (HTTP 400).',
        ]);
        $retry = $this->detail($plain)->set('catatan', self::NOTE)->call('cobaLagi')->html();

        $this->assertMatchesRegularExpression('/data-action-message data-action-ok="1".*?Target staging masih ditahan \(URL target tidak ditemukan atau ditolak FMS; baris penanda #'.$second->id.'\)/s', $retry);
    }

    // ---------------------------------------------------------------------------------------------------------------- privasi

    public function test_html_daftar_dan_rincian_tanpa_url_host_location_key_id_rahasia_sidik_atau_data_pembeli(): void
    {
        $buyer = $this->makeUser('student');
        $this->queueSale('150000.00', [], $buyer);
        $this->queueSale('150000.00', [], $buyer);
        $this->fmsResponder = fn (Request $request, string $t) => Http::response(
            ['error' => ['code' => 'fms-lain.example.test', 'message' => 'milik '.$buyer->name.' '.$buyer->email]],
            302,
            ['Location' => 'https://lain.example.test/halaman-lain?token=rahasia-lokasi'],
        );

        app(FmsOutboxSender::class)->run();
        Carbon::setTestNow(now()->addMinute());
        app(FmsOutboxSender::class)->run();

        $marker = FmsOutbox::sales()->where('target', 'staging')->where('status', FmsOutbox::STATUS_FAILED)->whereNotNull('sidik_kredensial')->first();
        $this->assertNotNull($marker);
        $pending = FmsOutbox::sales()->where('target', 'staging')->where('status', FmsOutbox::STATUS_PENDING)->first();
        $this->assertNotNull($pending);

        $pages = [
            'daftar' => $this->listHtml(),
            'rincian penanda' => $this->detail($marker)->html(),
            'rincian baris menunggu' => $this->detail($pending)->html(),
        ];
        $needles = array_merge(
            array_diff($this->secretNeedles(), ['example.test']),
            [$buyer->name, $buyer->email, (string) $marker->sidik_kredensial, 'lain.example.test', 'rahasia-lokasi', 'halaman-lain', 'fms-staging.example.test', '/api/integration', 'fms-lain'],
        );

        foreach ($pages as $label => $html) {
            $text = html_entity_decode($html, ENT_QUOTES);

            $this->assertStringContainsString('data-hold-cause="url"', $text, $label);
            foreach (array_filter($needles) as $needle) {
                $this->assertStringNotContainsString((string) $needle, $text, "{$label} memuat {$needle}");
            }
        }
    }
}
