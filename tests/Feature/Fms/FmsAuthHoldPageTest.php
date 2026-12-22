<?php

namespace Tests\Feature\Fms;

use App\Livewire\Admin\FmsOutbox as FmsOutboxPage;
use App\Livewire\Admin\FmsOutboxDetail;
use App\Models\FmsOutbox;
use App\Models\FmsTindakanAdmin;
use App\Models\User;
use App\Services\Fms\FmsOutboxSchema;
use App\Support\FmsConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7bSchema;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-7b (L7-1): perilaku penahanan target terlihat jelas di halaman admin Outbox FMS. Daftar tetap HANYA BACA (banner dengan tautan
 * biasa ke baris penanda, tanpa tombol; daftar metode publik dikunci tes lama), rincian baris penanda menjelaskan penahanan dan
 * menawarkan Coba lagi dan Tutup, dan "cron mati" tidak menyala hanya karena target ditahan. Tanpa data pembeli, tanpa rahasia, Key ID,
 * URL, atau sidik jari di HTML.
 */
class FmsAuthHoldPageTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use EnsuresFmsL7bSchema;
    use FakesFmsServer;
    use RefreshDatabase;

    private const NOTE = 'Kredensial sudah diperbaiki di FMS, coba lagi.';

    private int $sequence = 950000;

    private ?User $admin = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureFmsL7bSchema();
        Carbon::setTestNow(Carbon::parse('2027-01-13 03:00:00', 'UTC'));
        $this->setUpFms();
        $this->fakeFms();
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

    private function detail(FmsOutbox $row, ?User $as = null)
    {
        return Livewire::actingAs($as ?? $this->admin())->test(FmsOutboxDetail::class, ['outbox' => $row->id]);
    }

    private function pending(string $target = 'staging', array $attributes = []): FmsOutbox
    {
        return $this->outboxRow(array_merge([
            'transaction_id' => ++$this->sequence, 'target' => $target, 'status' => FmsOutbox::STATUS_PENDING,
            'alasan_kode' => null, 'alasan_catatan' => null, 'next_attempt_at' => null,
        ], $attributes));
    }

    /** Baris penanda: gagal dengan sidik konfigurasi target saat ini (seperti yang ditulis pengirim sesudah 401). */
    private function marker(string $target = 'staging', array $attributes = []): FmsOutbox
    {
        return $this->outboxRow(array_merge([
            'transaction_id' => ++$this->sequence, 'target' => $target, 'status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null,
            'alasan_catatan' => 'FMS menolak permintaan (HTTP 401, AUTH_FAILED). Berhenti sampai diperbaiki.',
            'attempts' => 1, 'last_http_status' => 401, 'last_reason' => 'AUTH_FAILED', 'last_attempt_at' => now(),
            'sidik_kredensial' => FmsConfig::credentialFingerprint($target),
        ], $attributes));
    }

    private function changeSecret(string $target = 'staging'): void
    {
        $connections = config('fms.connections');
        $connections[$target]['secret'] = 'fmss_BARU-uji-'.$target;
        config(['fms.connections' => $connections]);
    }

    // ------------------------------------------------------------------------------------------------------------- daftar

    public function test_target_ditahan_tampil_sebagai_ditahan_dengan_alasan_waktu_dan_jumlah_dan_target_sehat_tetap_dikirimi(): void
    {
        $this->enableFmsSync();
        $marker = $this->marker('staging');
        $this->pending('staging');
        $this->pending('staging');
        $this->pending('produksi');

        $html = $this->listHtml();

        $this->assertMatchesRegularExpression('/data-target-state="staging".*?Ditahan: FMS menolak kredensial \(HTTP 401 AUTH_FAILED\), penolakan terakhir 13 Jan 2027, 10:00 WIB\. 2 baris menunggu tidak dikirim\./s', $html);
        $this->assertStringContainsString('Lepas otomatis saat URL, Key ID, atau rahasia di .env berubah; atau buka baris penanda dan pilih Coba lagi.', $html);
        $this->assertMatchesRegularExpression('/data-target-state="produksi".*?Dikirimi/s', $html, 'target lain tidak ikut tertahan');
        $this->assertDoesNotMatchRegularExpression('/data-target-state="produksi"[^>]*>(?:(?!<\/li>).)*Ditahan/s', $html);
        $this->assertNotNull($marker->id);
    }

    public function test_banner_menahan_memuat_tautan_biasa_ke_baris_penanda_tanpa_tombol(): void
    {
        $this->enableFmsSync();
        $marker = $this->marker('staging');
        $this->pending('staging');

        $html = $this->listHtml();

        $this->assertStringContainsString('data-hold="staging"', $html);
        $this->assertStringNotContainsString('data-hold="produksi"', $html);
        $this->assertStringContainsString('Target staging ditahan.', $html);
        $this->assertStringContainsString('(HTTP 401 AUTH_FAILED)', $html);
        $this->assertMatchesRegularExpression('/<a href="'.preg_quote(route('admin.fms-outbox.show', $marker->id), '/').'" data-hold-link/', $html);
        $this->assertStringNotContainsString('wire:click', $html, 'daftar tetap hanya baca');
        $this->assertStringNotContainsString('<form', $html);
        $this->assertStringNotContainsString('<button', $html);
    }

    public function test_tanpa_penanda_tidak_ada_banner_dan_target_dikirimi(): void
    {
        $this->enableFmsSync();
        $this->pending('staging');
        // Baris gagal biasa (tanpa sidik) bukan penanda.
        $this->outboxRow(['status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null, 'last_http_status' => 401, 'last_reason' => 'AUTH_FAILED']);

        $html = $this->listHtml();

        $this->assertStringNotContainsString('data-hold', $html);
        $this->assertStringNotContainsString('Ditahan', $html);
        $this->assertMatchesRegularExpression('/data-target-state="staging".*?Dikirimi/s', $html);
    }

    public function test_sesudah_kredensial_diubah_banner_dan_status_ditahan_hilang(): void
    {
        $this->enableFmsSync();
        $this->marker('staging');
        $this->assertStringContainsString('data-hold="staging"', $this->listHtml());

        $this->changeSecret('staging');
        $html = $this->listHtml();

        $this->assertStringNotContainsString('data-hold', $html);
        $this->assertStringNotContainsString('Ditahan', $html);
        $this->assertMatchesRegularExpression('/data-target-state="staging".*?Dikirimi/s', $html);
    }

    public function test_perubahan_rahasia_target_lain_tidak_melepas_penahanan(): void
    {
        $this->enableFmsSync();
        $this->marker('staging');
        $this->changeSecret('produksi');

        $this->assertStringContainsString('data-hold="staging"', $this->listHtml());
    }

    public function test_banner_keterlambatan_cron_tidak_menyala_untuk_target_ditahan_tetapi_tetap_untuk_target_lain(): void
    {
        $this->enableFmsSync();
        $this->marker('staging');
        $this->pending('staging', ['next_attempt_at' => now()->subHour()]);
        $this->pending('staging', ['next_attempt_at' => now()->subHours(3)]);

        $held = $this->listHtml();
        $this->assertStringNotContainsString('data-overdue', $held, 'penahanan bukan tanda cron mati');
        $this->assertStringContainsString('data-hold="staging"', $held);

        $this->pending('produksi', ['next_attempt_at' => now()->subMinutes(40)]);
        $mixed = $this->listHtml();
        $this->assertStringContainsString('data-overdue', $mixed, 'target sehat yang terlambat tetap melaporkan cron');
        $this->assertStringContainsString('1 baris menunggu sudah lewat jadwal lebih dari 15 menit', $mixed, 'hanya baris produksi yang dihitung');
    }

    public function test_saklar_mati_tetap_menampilkan_penahanan_supaya_terlihat_sebelum_dinyalakan(): void
    {
        $this->enableFmsSync();
        $this->marker('staging');
        config(['fms.sync_enabled' => false]);

        $html = $this->listHtml();

        $this->assertStringContainsString('Pengiriman ke FMS MATI', $html);
        $this->assertMatchesRegularExpression('/data-target-state="staging".*?Hanya terkumpul: pengiriman mati/s', $html);
        $this->assertStringContainsString('data-hold="staging"', $html, 'penahanan terlihat sebelum saklar dinyalakan');
    }

    public function test_target_tanpa_kredensial_lengkap_tidak_menampilkan_penahanan(): void
    {
        $this->enableFmsSync(['staging', 'produksi'], without: ['produksi']);
        $this->marker('staging');
        // Penanda lama untuk target yang kini tanpa kredensial lengkap: sidik konfigurasi null tidak dapat cocok dengan apa pun.
        $this->outboxRow(['target' => 'produksi', 'status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null, 'sidik_kredensial' => '0123456789abcdef']);

        $html = $this->listHtml();

        $this->assertStringContainsString('data-hold="staging"', $html);
        $this->assertStringNotContainsString('data-hold="produksi"', $html);
        $this->assertMatchesRegularExpression('/data-target-state="produksi".*?Tidak dikirimi: kredensial belum lengkap/s', $html);
    }

    public function test_kueri_halaman_tidak_memuat_payload_dan_tidak_select_bintang_dan_html_tanpa_rahasia_sidik_atau_url(): void
    {
        $this->enableFmsSync();
        $marker = $this->marker('staging');
        $this->pending('staging');
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            if (str_contains($query->sql, 'fms_outbox')) {
                $queries[] = $query->sql;
            }
        });

        $html = $this->actingAs($this->admin())->get(route('admin.fms-outbox.index'))->assertOk()->getContent();

        $this->assertNotEmpty($queries);
        foreach ($queries as $sql) {
            $this->assertStringNotContainsString('payload_json', $sql);
            $this->assertStringNotContainsString('select *', strtolower($sql));
        }

        foreach (array_merge($this->secretNeedles(), [(string) $marker->sidik_kredensial, 'Pembeli Uji', 'pembeli.uji@example.test']) as $needle) {
            $this->assertStringNotContainsString($needle, $html);
        }
    }

    public function test_alasan_dari_basis_data_di_banner_di_escape(): void
    {
        $this->enableFmsSync();
        $this->marker('staging', ['last_reason' => '<script>alert(1)</script>']);

        $html = $this->listHtml();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function test_tanpa_migrasi_l7b_halaman_tetap_tampil_tanpa_penahanan(): void
    {
        $migration = require base_path('database/migrations/2026_12_27_100000_add_sidik_kredensial_to_fms_outbox_table.php');
        $this->enableFmsSync();
        $admin = $this->admin();

        try {
            $migration->down();
            $this->assertFalse(FmsOutboxSchema::hasL7b());
            $row = $this->outboxRow(['status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null, 'last_http_status' => 401, 'last_reason' => 'AUTH_FAILED']);

            $html = Livewire::actingAs($admin)->test(FmsOutboxPage::class)->assertOk()->html();
            $this->assertStringNotContainsString('data-hold', $html);
            $this->assertMatchesRegularExpression('/data-target-state="staging".*?Dikirimi/s', $html);

            $detail = Livewire::actingAs($admin)->test(FmsOutboxDetail::class, ['outbox' => $row->id])->assertOk();
            $this->assertStringNotContainsString('data-hold-notice', $detail->html());
        } finally {
            Carbon::setTestNow();
            $this->artisan('migrate:fresh', ['--force' => true]);
        }

        $this->assertTrue(FmsOutboxSchema::hasL7b());
    }

    public function test_komponen_tidak_menambah_metode_publik_baru(): void
    {
        $own = function (string $class): array {
            $reflection = new \ReflectionClass($class);

            return array_values(array_map(fn (\ReflectionMethod $m) => $m->getName(), array_filter(
                $reflection->getMethods(\ReflectionMethod::IS_PUBLIC),
                fn (\ReflectionMethod $m) => $m->getFileName() === $reflection->getFileName(),
            )));
        };

        $this->assertEqualsCanonicalizing(['updatedStatusFilter', 'updatedTargetFilter', 'updatedReasonFilter', 'updatedSearch', 'render'], $own(FmsOutboxPage::class));
        $this->assertEqualsCanonicalizing(['mount', 'lepas', 'tutup', 'cobaLagi', 'kirimUlang', 'render'], $own(FmsOutboxDetail::class), 'detail: tindakan yang sama seperti sebelum L-7b, tanpa metode publik baru');
    }

    // ------------------------------------------------------------------------------------------------------------ rincian

    public function test_rincian_penanda_aktif_menjelaskan_penahanan_dan_menawarkan_coba_lagi_dan_tutup(): void
    {
        $this->enableFmsSync();
        $marker = $this->marker('staging');

        $page = $this->detail($marker);
        $html = $page->html();

        $this->assertStringContainsString('data-hold-notice="aktif"', $html);
        $this->assertStringContainsString('Baris ini penanda penahanan target staging.', $html);
        $this->assertStringContainsString('baris lain target ini tetap menunggu dan tidak dikirim', $html);
        $this->assertStringContainsString('Coba lagi', $html);
        $this->assertStringNotContainsString('data-hold-notice="basi"', $html);
        preg_match_all('/<button[^>]*data-action="([a-z_]+)"/', $html, $buttons);
        $this->assertEqualsCanonicalizing(['coba_lagi', 'tutup'], $buttons[1]);

        foreach (array_merge($this->secretNeedles(), [(string) $marker->sidik_kredensial]) as $needle) {
            $this->assertStringNotContainsString($needle, $html);
        }
    }

    public function test_rincian_penanda_basi_sesudah_kredensial_berubah(): void
    {
        $this->enableFmsSync();
        $marker = $this->marker('staging');
        $this->changeSecret('staging');

        $html = $this->detail($marker)->html();

        $this->assertStringContainsString('data-hold-notice="basi"', $html);
        $this->assertStringContainsString('Kredensial target staging sudah berubah sejak baris ini gagal', $html);
        $this->assertStringNotContainsString('data-hold-notice="aktif"', $html);
        preg_match_all('/<button[^>]*data-action="([a-z_]+)"/', $html, $buttons);
        $this->assertEqualsCanonicalizing(['coba_lagi', 'tutup'], $buttons[1], 'tombol tetap sama');
    }

    public function test_rincian_baris_yang_bukan_penanda_tidak_menampilkan_keterangan_penahanan(): void
    {
        $this->enableFmsSync();
        $plainFailed = $this->outboxRow(['status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null, 'last_http_status' => 400, 'last_reason' => 'IDEMPOTENCY_KEY_INVALID']);
        $pendingWithOldFingerprint = $this->pending('staging', ['sidik_kredensial' => FmsConfig::credentialFingerprint('staging')]);
        $sentWithOldFingerprint = $this->pending('staging', ['status' => FmsOutbox::STATUS_SENT, 'receipt_number' => 'LMS-2027-000001', 'sent_at' => now(), 'sidik_kredensial' => FmsConfig::credentialFingerprint('staging')]);
        $review = $this->outboxRow(['alasan_kode' => FmsOutbox::REASON_OVER_LIMIT, 'sidik_kredensial' => FmsConfig::credentialFingerprint('staging')]);

        foreach ([$plainFailed, $pendingWithOldFingerprint, $sentWithOldFingerprint, $review] as $row) {
            $this->assertStringNotContainsString('data-hold-notice', $this->detail($row)->html(), 'status '.$row->status);
        }
    }

    public function test_bantuan_tutup_pada_baris_gagal_menjelaskan_akibatnya_dan_tidak_muncul_pada_baris_lain(): void
    {
        $failed = $this->outboxRow(['status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null, 'last_http_status' => 413]);
        $needsReview = $this->outboxRow(['alasan_kode' => FmsOutbox::REASON_OVER_LIMIT]);

        $help = $this->detail($failed)->html();
        $this->assertStringContainsString('data-help="tutup-gagal"', $help);
        $this->assertStringContainsString('TIDAK akan dikirim ke FMS dan tidak punya kwitansi', $help);
        $this->assertStringContainsString('Datanya dibersihkan 90 hari sesudah ditutup (K-U2)', $help);
        $this->assertStringContainsString('Gunakan Coba lagi bila penjualan ini masih harus dikirim', $help);

        $this->assertStringNotContainsString('data-help="tutup-gagal"', $this->detail($needsReview)->html());
    }

    public function test_coba_lagi_lewat_halaman_melepas_penahanan_dan_daftar_tidak_lagi_menampilkannya(): void
    {
        $this->enableFmsSync();
        $marker = $this->marker('staging');
        $this->pending('staging');
        $this->assertStringContainsString('data-hold="staging"', $this->listHtml());

        $this->detail($marker)->set('catatan', self::NOTE)->call('cobaLagi')->assertSee('Baris dikembalikan ke antrean')->assertSeeHtml('data-action-ok="1"');

        $this->assertSame(FmsOutbox::STATUS_PENDING, $marker->fresh()->status);
        $html = $this->listHtml();
        $this->assertStringNotContainsString('data-hold', $html);
        $this->assertMatchesRegularExpression('/data-target-state="staging".*?Dikirimi/s', $html);
        $this->assertSame(1, FmsTindakanAdmin::count());
    }

    public function test_tutup_lewat_halaman_melepas_penahanan_dan_membutuhkan_catatan(): void
    {
        $this->enableFmsSync();
        $marker = $this->marker('staging');

        $this->detail($marker)->call('tutup')->assertHasErrors(['catatan' => 'required']);
        $this->assertStringContainsString('data-hold="staging"', $this->listHtml(), 'tanpa catatan: tidak berubah');

        $this->detail($marker)->set('catatan', self::NOTE)->call('tutup')->assertSeeHtml('data-action-ok="1"');

        $this->assertSame(FmsOutbox::STATUS_CLOSED, $marker->fresh()->status);
        $this->assertStringNotContainsString('data-hold', $this->listHtml());
    }

    public function test_non_admin_tidak_dapat_membuka_atau_menindak_baris_penanda(): void
    {
        $marker = $this->marker('staging');
        $student = $this->makeUser('student');

        $this->actingAs($student)->get(route('admin.fms-outbox.show', $marker->id))->assertForbidden();
        $this->actingAs($student)->get(route('admin.fms-outbox.index'))->assertForbidden();
        Livewire::actingAs($student)->test(FmsOutboxDetail::class, ['outbox' => $marker->id])->assertForbidden();

        $this->assertSame(FmsOutbox::STATUS_FAILED, $marker->fresh()->status);
        $this->assertSame(0, FmsTindakanAdmin::count());
    }
}
