<?php

namespace Tests\Feature\Fms;

use App\Models\FmsOutbox;
use App\Services\Fms\FmsOutboxPruner;
use App\Support\FmsConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7Schema;
use Tests\TestCase;

/**
 * L-7b (tinjauan R4): batas ATAS umur retensi. Pembersihan tidak dapat dibatalkan, dan FMS_RETENTION_DAYS yang meluap
 * (>= 9,22e18 atau 1e19) membuat batas umur (now - N hari) melompat ke MASA DEPAN, sehingga SEMUA baris terkirim atau ditutup, juga
 * yang baru terkirim satu jam lalu, dibersihkan. Lantai 60 hari hanya melindungi sisi bawah. Sekarang nilai di atas 3650 hari tidak
 * berlaku (dipakai bawaan 90, dengan peringatan di keluaran SETIAP eksekusi dan satu log), dan pembersih sendiri memotong umur yang
 * tidak masuk akal sebelum menghitung batas.
 */
class FmsPruneCeilingTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use EnsuresFmsL7Schema;
    use RefreshDatabase;

    private int $sequence = 830000;

    /** @var list<array{level: string, message: string, context: array}> */
    private array $logged = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureFmsL7Schema();
        Carbon::setTestNow(Carbon::parse('2027-04-20 03:00:00', 'UTC'));
        Http::fake();
        Event::listen(MessageLogged::class, fn (MessageLogged $event) => $this->logged[] = ['level' => $event->level, 'message' => $event->message, 'context' => $event->context]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** @return array{0: int, 1: string} */
    private function prune(array $options = []): array
    {
        $code = Artisan::call('fms:outbox-prune', $options);

        return [$code, Artisan::output()];
    }

    private function sentRow(int $hoursAgo): FmsOutbox
    {
        $id = ++$this->sequence;
        $row = $this->outboxRow([
            'transaction_id' => $id, 'status' => FmsOutbox::STATUS_SENT, 'alasan_kode' => null, 'alasan_catatan' => null,
            'receipt_number' => sprintf('LMS-2027-%06d', $id % 1000000), 'sent_at' => now()->subHours($hoursAgo),
        ]);

        return $this->freeze($row, $this->fixturePayload($id, 'TRX-UJI-'.$id, 150000, ['buyer' => ['name' => 'Budi Pembeli Uji', 'email' => 'budi.uji@example.test']]));
    }

    private function purged(FmsOutbox $row): bool
    {
        return $row->fresh()->pii_purged_at !== null;
    }

    /** @return array<string, array{0: int}> */
    public static function overflowValues(): array
    {
        return [
            'PHP_INT_MAX (nilai yang dibaca dari 99999999999999999999)' => [PHP_INT_MAX],
            'sembilan belas digit' => [999999999999999999],
            'satu lebih dari batas atas' => [FmsConfig::RETENTION_CEILING_DAYS + 1],
            'seratus tahun' => [36500],
        ];
    }

    // ------------------------------------------------------------------------------------------------------------ pembaca

    #[DataProvider('overflowValues')]
    public function test_env_di_atas_batas_atas_tidak_berlaku_dan_jatuh_ke_bawaan_sembilan_puluh(int $value): void
    {
        config(['fms.retention_days' => $value]);

        $this->assertSame(FmsConfig::DEFAULT_RETENTION_DAYS, FmsConfig::retentionDays());
        $this->assertTrue(FmsConfig::retentionDaysAboveCeiling());
        $this->assertNull(FmsConfig::retentionDaysBelowFloor());
    }

    public function test_batas_atas_sendiri_dan_nilai_wajar_berlaku_tanpa_laporan(): void
    {
        $this->assertSame(3650, FmsConfig::RETENTION_CEILING_DAYS);

        foreach ([60, 90, 120, 365, 3650] as $value) {
            config(['fms.retention_days' => $value]);

            $this->assertSame($value, FmsConfig::retentionDays(), (string) $value);
            $this->assertFalse(FmsConfig::retentionDaysAboveCeiling(), (string) $value);
            $this->assertNull(FmsConfig::retentionDaysBelowFloor(), (string) $value);
        }
    }

    // ------------------------------------------------------------------------------------------------------------ perintah

    #[DataProvider('overflowValues')]
    public function test_env_meluap_tidak_membersihkan_baris_yang_baru_terkirim_dan_memberi_peringatan(int $value): void
    {
        config(['fms.retention_days' => $value]);
        $recent = $this->sentRow(1);
        $old = $this->sentRow(100 * 24);

        [$code, $output] = $this->prune();

        $this->assertSame(0, $code, 'cron harian tidak gagal start karena salah ketik');
        $this->assertFalse($this->purged($recent), 'baris yang baru terkirim TIDAK boleh dibersihkan (tidak dapat dibatalkan)');
        $this->assertTrue($this->purged($old), 'umur yang berlaku adalah bawaan 90 hari');
        $this->assertStringContainsString('PERINGATAN: FMS_RETENTION_DAYS di atas batas atas 3650 hari dan tidak berlaku; dipakai bawaan 90 hari.', $output);
        $this->assertStringContainsString('berumur lebih dari 90 hari', $output);
        $this->assertStringNotContainsString((string) $value, $output, 'nilai yang meluap tidak dicetak');
        $this->assertCount(1, array_filter($this->logged, fn (array $entry) => $entry['message'] === 'fms.retention_env_above_ceiling'));
    }

    public function test_peringatan_batas_atas_tampil_juga_pada_eksekusi_tanpa_pekerjaan(): void
    {
        config(['fms.retention_days' => PHP_INT_MAX]);

        [$code, $output] = $this->prune();

        $this->assertSame(0, $code);
        $this->assertStringContainsString('PERINGATAN: FMS_RETENTION_DAYS di atas batas atas 3650 hari', $output);
        $this->assertStringNotContainsString('Dibersihkan:', $output);
    }

    public function test_nilai_wajar_tidak_menghasilkan_peringatan(): void
    {
        config(['fms.retention_days' => 3650]);

        [, $output] = $this->prune(['--dry-run' => true]);

        $this->assertStringNotContainsString('PERINGATAN', $output);
        $this->assertStringContainsString('berumur lebih dari 3650 hari', $output);
    }

    public function test_opsi_days_tetap_dibatasi_lima_digit_dan_tidak_membersihkan_baris_baru(): void
    {
        $recent = $this->sentRow(1);

        [$code] = $this->prune(['--days' => '99999']);
        $this->assertSame(0, $code);
        $this->assertFalse($this->purged($recent), '99999 hari = tahun 1753: tidak ada yang cukup tua');

        [, $dry] = $this->prune(['--days' => '99999', '--dry-run' => true]);
        $this->assertStringContainsString('Akan dibersihkan: 0', $dry);

        [$bad] = $this->prune(['--days' => '9223372036854775807']);
        $this->assertSame(1, $bad, 'lebih dari lima digit ditolak');
        $this->assertFalse($this->purged($recent));
    }

    // ------------------------------------------------------------------------------------------------------------ pembersih

    public function test_pembersih_memotong_umur_yang_tidak_masuk_akal_sebelum_menghitung_batas(): void
    {
        $recent = $this->sentRow(1);
        $old = $this->sentRow(100 * 24);

        $report = app(FmsOutboxPruner::class)->run(PHP_INT_MAX);

        $this->assertLessThanOrEqual(FmsOutboxPruner::MAX_DAYS, $report->days, 'umur dipotong');
        $this->assertTrue($report->cutoff->lessThan(now()), 'batas umur tidak pernah melompat ke masa depan');
        $this->assertFalse($this->purged($recent), 'baris yang baru terkirim aman');
        $this->assertFalse($this->purged($old), '100 hari tidak lebih tua dari 36.500 hari');
        $this->assertSame(0, $report->purged);
    }

    public function test_pembersih_tetap_memakai_umur_biasa_di_bawah_batas(): void
    {
        $recent = $this->sentRow(1);
        $old = $this->sentRow(100 * 24);

        $report = app(FmsOutboxPruner::class)->run(90);

        $this->assertSame(90, $report->days);
        $this->assertFalse($this->purged($recent));
        $this->assertTrue($this->purged($old));
    }
}
