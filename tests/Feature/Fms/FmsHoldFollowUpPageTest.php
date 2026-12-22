<?php

namespace Tests\Feature\Fms;

use App\Livewire\Admin\FmsOutbox as FmsOutboxPage;
use App\Livewire\Admin\FmsOutboxDetail;
use App\Models\FmsOutbox;
use App\Models\User;
use App\Services\Fms\FmsTargetHold;
use App\Support\FmsConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7bSchema;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-7b, tindak lanjut tinjauan: tampilan halaman admin untuk penahanan target.
 *
 *  - R-02: baris menunggu atau gagal BIASA di target yang ditahan menjelaskan bahwa ia tidak dikirim sampai penahanan lepas;
 *  - R3 dan X03: banner dan rincian menyebut jumlah penanda aktif dan menaut ke penanda TERTUA;
 *  - RT-KEP-5: bantuan Tutup pada baris gagal memakai umur retensi yang BERLAKU, bukan angka 90 yang dikunci;
 *  - penanda basi menyebut pemulihan otomatis oleh pengirim.
 */
class FmsHoldFollowUpPageTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use EnsuresFmsL7bSchema;
    use FakesFmsServer;
    use RefreshDatabase;

    private const NOTE = 'Kredensial sudah diperbaiki di FMS, coba lagi.';

    private int $sequence = 970000;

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

    private function pending(string $target = 'staging', array $attributes = []): FmsOutbox
    {
        return $this->outboxRow(array_merge([
            'transaction_id' => ++$this->sequence, 'target' => $target, 'status' => FmsOutbox::STATUS_PENDING,
            'alasan_kode' => null, 'alasan_catatan' => null, 'next_attempt_at' => null,
        ], $attributes));
    }

    private function marker(string $target = 'staging', array $attributes = []): FmsOutbox
    {
        return $this->outboxRow(array_merge([
            'transaction_id' => ++$this->sequence, 'target' => $target, 'status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null,
            'alasan_catatan' => 'FMS menolak permintaan (HTTP 401, AUTH_FAILED). Berhenti sampai diperbaiki.'.FmsTargetHold::NOTE_SENTENCE,
            'attempts' => 1, 'last_http_status' => 401, 'last_reason' => 'AUTH_FAILED', 'last_attempt_at' => now(),
            'sidik_kredensial' => FmsConfig::credentialFingerprint($target),
        ], $attributes));
    }

    private function plainFailed(string $target = 'staging'): FmsOutbox
    {
        return $this->outboxRow([
            'transaction_id' => ++$this->sequence, 'target' => $target, 'status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null,
            'alasan_catatan' => 'FMS menolak permintaan (HTTP 413).', 'attempts' => 1, 'last_http_status' => 413, 'last_reason' => 'PAYLOAD_TOO_LARGE',
        ]);
    }

    // ------------------------------------------------------------------------------------------------- banner daftar (X03, R3)

    public function test_banner_dengan_dua_penanda_menyebut_jumlahnya_dan_menaut_ke_penanda_tertua(): void
    {
        $older = $this->marker('staging', ['last_http_status' => 403, 'last_reason' => 'FORBIDDEN']);
        $newer = $this->marker('staging');

        $html = $this->listHtml();

        $this->assertStringContainsString('data-hold="staging"', $html);
        $this->assertStringContainsString('(HTTP 403 FORBIDDEN)', $html, 'alasan penanda tertua yang dipakai');
        $this->assertMatchesRegularExpression('/<a href="'.preg_quote(route('admin.fms-outbox.show', $older->id), '/').'" data-hold-link/', $html, 'tautan ke penanda TERTUA');
        $this->assertStringNotContainsString(route('admin.fms-outbox.show', $newer->id).'" data-hold-link', $html);
        $this->assertStringContainsString('data-hold-markers="2"', $html);
        $this->assertStringContainsString('2 baris penanda aktif', $html);
        $this->assertStringContainsString('Coba lagi pada salah satunya mengembalikan semuanya', $html);
    }

    public function test_banner_dengan_satu_penanda_tidak_menyebut_jumlah_penanda(): void
    {
        $this->marker('staging');

        $html = $this->listHtml();

        $this->assertStringContainsString('data-hold="staging"', $html);
        $this->assertStringNotContainsString('data-hold-markers', $html);
        $this->assertStringNotContainsString('baris penanda aktif', $html);
    }

    // ---------------------------------------------------------------------------------------- rincian: baris biasa (R-02)

    public function test_baris_menunggu_di_target_ditahan_menjelaskan_penahanan_dan_menaut_ke_penanda(): void
    {
        $marker = $this->marker('staging');
        $pending = $this->pending('staging');

        $html = $this->detail($pending)->html();

        $this->assertStringContainsString('data-hold-notice="target"', $html);
        $this->assertStringContainsString('Target staging sedang ditahan', $html);
        $this->assertStringContainsString('baris ini tidak dikirim sampai penahanan lepas', $html);
        $this->assertMatchesRegularExpression('/<a href="'.preg_quote(route('admin.fms-outbox.show', $marker->id), '/').'" data-hold-link/', $html);
        $this->assertStringNotContainsString('data-hold-notice="aktif"', $html);
    }

    public function test_baris_gagal_biasa_di_target_ditahan_menjelaskan_penahanan_dan_tetap_menawarkan_tombol(): void
    {
        $this->marker('staging');
        $plain = $this->plainFailed('staging');

        $html = $this->detail($plain)->html();

        $this->assertStringContainsString('data-hold-notice="target"', $html);
        preg_match_all('/<button[^>]*data-action="([a-z_]+)"/', $html, $buttons);
        $this->assertEqualsCanonicalizing(['coba_lagi', 'tutup'], $buttons[1], 'tombol tidak berubah; penjelasannya yang bertambah');
    }

    public function test_penjelasan_tidak_muncul_di_target_sehat_target_lain_atau_baris_final(): void
    {
        $this->marker('staging');
        $otherTarget = $this->pending('produksi');
        $sent = $this->pending('staging', ['status' => FmsOutbox::STATUS_SENT, 'receipt_number' => 'LMS-2027-000001', 'sent_at' => now()]);
        $closed = $this->pending('staging', ['status' => FmsOutbox::STATUS_CLOSED, 'ditutup_at' => now()]);

        foreach ([$otherTarget, $sent, $closed] as $row) {
            $this->assertStringNotContainsString('data-hold-notice="target"', $this->detail($row)->html(), $row->status.' '.$row->target);
        }
    }

    public function test_penjelasan_hilang_sesudah_penahanan_lepas(): void
    {
        $marker = $this->marker('staging');
        $pending = $this->pending('staging');
        $this->assertStringContainsString('data-hold-notice="target"', $this->detail($pending)->html());

        $connections = config('fms.connections');
        $connections['staging']['secret'] = 'fmss_BARU-uji-staging';
        config(['fms.connections' => $connections]);

        $this->assertStringNotContainsString('data-hold-notice="target"', $this->detail($pending)->html());
        $this->assertNotNull($marker->id);
    }

    public function test_coba_lagi_pada_baris_gagal_biasa_menampilkan_pesan_target_masih_ditahan(): void
    {
        $marker = $this->marker('staging');
        $plain = $this->plainFailed('staging');

        $html = $this->detail($plain)->set('catatan', self::NOTE)->call('cobaLagi')->html();

        $this->assertMatchesRegularExpression('/data-action-message data-action-ok="1".*?Target staging masih ditahan \(FMS menolak kredensial; baris penanda #'.$marker->id.'\)/s', $html);
        $this->assertSame(FmsOutbox::STATUS_PENDING, $plain->fresh()->status);
        $this->assertSame(FmsOutbox::STATUS_FAILED, $marker->fresh()->status, 'penanda tidak tersentuh');
    }

    // --------------------------------------------------------------------------------------------- rincian: penanda (R3)

    public function test_rincian_penanda_menyebut_penanda_aktif_lain_dan_satu_klik_mengembalikan_semuanya(): void
    {
        $first = $this->marker('staging');
        $second = $this->marker('staging');

        $html = $this->detail($second)->html();

        $this->assertStringContainsString('data-hold-notice="aktif"', $html);
        $this->assertStringContainsString('data-hold-others="1"', $html);
        $this->assertStringContainsString('1 baris penanda lain', $html);

        $after = $this->detail($second)->set('catatan', self::NOTE)->call('cobaLagi')->html();

        $this->assertMatchesRegularExpression('/data-action-message data-action-ok="1".*?1 baris penanda lain target staging ikut dikembalikan/s', $after);
        $this->assertSame(FmsOutbox::STATUS_PENDING, $first->fresh()->status);
        $this->assertSame(FmsOutbox::STATUS_PENDING, $second->fresh()->status);
        $this->assertSame([], FmsTargetHold::activeFor(['staging']));
    }

    public function test_rincian_penanda_tunggal_tidak_menyebut_penanda_lain(): void
    {
        $only = $this->marker('staging');

        $html = $this->detail($only)->html();

        $this->assertStringContainsString('data-hold-notice="aktif"', $html);
        $this->assertStringNotContainsString('data-hold-others', $html);
    }

    public function test_rincian_penanda_basi_menyebut_pemulihan_otomatis(): void
    {
        $marker = $this->marker('staging');
        $connections = config('fms.connections');
        $connections['staging']['secret'] = 'fmss_BARU-uji-staging';
        config(['fms.connections' => $connections]);

        $html = $this->detail($marker)->html();

        $this->assertStringContainsString('data-hold-notice="basi"', $html);
        $this->assertStringContainsString('Kredensial target staging sudah berubah sejak baris ini gagal', $html);
        $this->assertStringContainsString('pengirim mengembalikannya ke antrean otomatis', $html);
    }

    // ------------------------------------------------------------------------------------------ umur retensi (RT-KEP-5)

    public function test_bantuan_tutup_pada_baris_gagal_memakai_umur_retensi_yang_berlaku(): void
    {
        $plain = $this->plainFailed('staging');

        foreach ([[null, 90], [120, 120], [75, 75], [59, 90], [PHP_INT_MAX, 90]] as [$configured, $shown]) {
            config(['fms.retention_days' => $configured]);

            $html = $this->detail($plain)->html();

            $this->assertMatchesRegularExpression('/data-help="tutup-gagal".*?dibersihkan '.$shown.' hari sesudah ditutup \(K-U2\)/s', $html, 'dikonfigurasi: '.var_export($configured, true));
        }
    }
}
