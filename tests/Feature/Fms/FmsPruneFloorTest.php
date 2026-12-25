<?php

namespace Tests\Feature\Fms;

use App\Models\FmsOutbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7Schema;
use Tests\TestCase;

/**
 * L-7b (minor #50, U-33): batas aman retensi 60 hari pada `php artisan fms:outbox-prune`.
 *
 *  - FMS_RETENTION_DAYS 1..59: TIDAK berlaku (dipakai bawaan 90) dengan peringatan di keluaran SETIAP eksekusi dan satu log;
 *  - --days 1..59 tanpa --force: galat, kode keluar 1, tanpa satu pun kueri (tidak ada yang dibaca atau ditulis);
 *  - --dry-run boleh melapor (dengan peringatan), --force dengan --days di bawah batas berjalan, --force tanpa --days galat.
 */
class FmsPruneFloorTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use EnsuresFmsL7Schema;
    use RefreshDatabase;

    private int $sequence = 820000;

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

    private function sentRow(int $daysAgo): FmsOutbox
    {
        $id = ++$this->sequence;
        $row = $this->outboxRow([
            'transaction_id' => $id, 'status' => FmsOutbox::STATUS_SENT, 'alasan_kode' => null, 'alasan_catatan' => null,
            'receipt_number' => sprintf('LMS-2027-%06d', $id % 1000000), 'sent_at' => now()->subDays($daysAgo),
        ]);

        return $this->freeze($row, $this->fixturePayload($id, 'TRX-UJI-'.$id, 150000, ['buyer' => ['name' => 'Budi Pembeli Uji', 'email' => 'budi.uji@example.test']]));
    }

    private function purged(FmsOutbox $row): bool
    {
        return $row->fresh()->pii_purged_at !== null;
    }

    /** @return list<string> pesan log (level warning) dengan nama ini */
    private function warningsNamed(string $message): array
    {
        return array_values(array_map(fn (array $entry) => json_encode($entry['context']), array_filter($this->logged, fn (array $entry) => $entry['level'] === 'warning' && $entry['message'] === $message)));
    }

    // ------------------------------------------------------------------------------------------------------------ env

    public function test_env_di_bawah_batas_tidak_berlaku_dipakai_bawaan_90_dengan_peringatan_dan_log(): void
    {
        foreach ([1, 30, 59] as $value) {
            $this->logged = [];
            config(['fms.retention_days' => $value]);
            $at80 = $this->sentRow(80);
            $at100 = $this->sentRow(100);

            [$code, $output] = $this->prune();

            $this->assertSame(0, $code, "kode keluar tidak berubah (cron harian tidak boleh gagal start): {$value}");
            $this->assertStringContainsString("PERINGATAN: FMS_RETENTION_DAYS={$value} di bawah batas aman 60 hari dan tidak berlaku; dipakai bawaan 90 hari.", $output);
            $this->assertStringContainsString('--days=N --force', $output, 'peringatan menyebut jalan yang sah');
            $this->assertStringContainsString('berumur lebih dari 90 hari', $output, 'umur yang dipakai: bawaan 90');
            $this->assertFalse($this->purged($at80), "{$value}: 80 hari BELUM dibersihkan (umur 90 yang berlaku)");
            $this->assertTrue($this->purged($at100), "{$value}: 100 hari dibersihkan");
            $this->assertCount(1, $this->warningsNamed('fms.retention_env_below_floor'), 'satu log per eksekusi');
            $this->assertStringContainsString('"value":'.$value, $this->warningsNamed('fms.retention_env_below_floor')[0]);
        }
    }

    public function test_peringatan_tampil_juga_pada_eksekusi_tanpa_pekerjaan_supaya_salah_ketik_terlihat(): void
    {
        config(['fms.retention_days' => 30]);

        [$code, $output] = $this->prune();

        $this->assertSame(0, $code);
        $this->assertStringContainsString('PERINGATAN: FMS_RETENTION_DAYS=30', $output);
        $this->assertStringNotContainsString('Dibersihkan:', $output, 'tanpa pekerjaan: hanya peringatan');
    }

    public function test_env_enam_puluh_dan_sembilan_puluh_berlaku_tanpa_peringatan(): void
    {
        foreach ([60 => [59, 61], 90 => [89, 91]] as $value => [$young, $old]) {
            $this->logged = [];
            config(['fms.retention_days' => $value]);
            $younger = $this->sentRow($young);
            $older = $this->sentRow($old);

            [, $output] = $this->prune();

            $this->assertStringNotContainsString('PERINGATAN', $output, (string) $value);
            $this->assertFalse($this->purged($younger), "{$value}: {$young} hari belum");
            $this->assertTrue($this->purged($older), "{$value}: {$old} hari sudah");
            $this->assertSame([], $this->warningsNamed('fms.retention_env_below_floor'));
        }
    }

    public function test_env_kosong_nol_negatif_atau_bukan_angka_jatuh_ke_bawaan_tanpa_peringatan(): void
    {
        foreach ([null, 0, -5] as $value) {
            config(['fms.retention_days' => $value]);

            [, $output] = $this->prune(['--dry-run' => true]);

            $this->assertStringNotContainsString('PERINGATAN', $output, var_export($value, true));
            $this->assertStringContainsString('berumur lebih dari 90 hari', $output);
        }
    }

    // --------------------------------------------------------------------------------------------------------- --days

    public function test_days_di_bawah_batas_tanpa_force_galat_kode_satu_tanpa_satu_pun_kueri(): void
    {
        $row = $this->sentRow(100);
        $before = $row->fresh()->getAttributes();

        foreach ([1, 30, 59] as $days) {
            $this->logged = [];
            $queries = [];
            DB::listen(function ($query) use (&$queries) {
                $queries[] = $query->sql;
            });

            [$code, $output] = $this->prune(['--days' => (string) $days]);

            $this->assertSame(1, $code, "--days={$days}");
            $this->assertStringContainsString("--days={$days} di bawah batas aman 60 hari.", $output);
            $this->assertStringContainsString('Pembersihan tidak dapat dibatalkan; tidak ada yang diubah.', $output);
            $this->assertStringContainsString('--dry-run', $output, 'menyebut cara memeriksa dulu');
            $this->assertStringContainsString('--force', $output, 'menyebut cara yang sah');
            $this->assertSame([], $queries, "--days={$days}: tidak ada kueri sama sekali (tidak membaca atau menulis baris outbox)");
            $this->assertCount(1, $this->warningsNamed('fms.prune_days_below_floor'));
        }

        $this->assertSame($before, $row->fresh()->getAttributes(), 'baris tidak berubah');
        $this->assertFalse($this->purged($row));
    }

    public function test_days_tepat_di_batas_berlaku_tanpa_force(): void
    {
        $at59 = $this->sentRow(59);
        $at61 = $this->sentRow(61);

        [$code, $output] = $this->prune(['--days' => '60']);

        $this->assertSame(0, $code);
        $this->assertStringNotContainsString('PERINGATAN', $output);
        $this->assertFalse($this->purged($at59));
        $this->assertTrue($this->purged($at61));
    }

    public function test_days_di_bawah_batas_dengan_force_berjalan_dengan_peringatan_dan_log(): void
    {
        $at20 = $this->sentRow(20);
        $at40 = $this->sentRow(40);

        [$code, $output] = $this->prune(['--days' => '30', '--force' => true]);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('PERINGATAN: --days=30 di bawah batas aman 60 hari dijalankan karena --force', $output);
        $this->assertFalse($this->purged($at20));
        $this->assertTrue($this->purged($at40));
        $this->assertCount(1, $this->warningsNamed('fms.prune_below_floor_forced'));
        $this->assertSame([], $this->warningsNamed('fms.prune_days_below_floor'), 'bukan penolakan');
    }

    public function test_dry_run_dengan_days_di_bawah_batas_boleh_melapor_tanpa_menulis(): void
    {
        $row = $this->sentRow(100);
        $before = $row->fresh()->getAttributes();

        [$code, $output] = $this->prune(['--days' => '30', '--dry-run' => true]);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('[DRY-RUN]', $output);
        $this->assertStringContainsString('Akan dibersihkan: 1', $output);
        $this->assertStringContainsString('eksekusi nyata ditolak tanpa --force', $output);
        $this->assertSame($before, $row->fresh()->getAttributes());
    }

    public function test_dry_run_dengan_force_dan_days_di_bawah_batas_melapor_tanpa_menulis(): void
    {
        $row = $this->sentRow(100);

        [$code, $output] = $this->prune(['--days' => '30', '--dry-run' => true, '--force' => true]);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Akan dibersihkan: 1', $output);
        $this->assertFalse($this->purged($row), 'dry-run tidak pernah menulis, juga dengan --force');
    }

    public function test_force_tanpa_days_galat_tanpa_kueri_walau_env_di_bawah_batas(): void
    {
        $row = $this->sentRow(100);

        foreach ([[], ['--dry-run' => true]] as $extra) {
            config(['fms.retention_days' => 30]);
            $queries = [];
            DB::listen(function ($query) use (&$queries) {
                $queries[] = $query->sql;
            });

            [$code, $output] = $this->prune(['--force' => true] + $extra);

            $this->assertSame(1, $code);
            $this->assertStringContainsString('--force hanya berlaku bersama --days=N', $output);
            $this->assertSame([], $queries);
        }

        $this->assertFalse($this->purged($row));
    }

    public function test_force_dengan_days_di_atas_batas_berlaku_tanpa_peringatan(): void
    {
        $row = $this->sentRow(100);

        [$code, $output] = $this->prune(['--days' => '90', '--force' => true]);

        $this->assertSame(0, $code);
        $this->assertStringNotContainsString('PERINGATAN', $output);
        $this->assertTrue($this->purged($row));
    }

    public function test_days_tetap_mengikuti_format_lama_dan_force_tidak_melonggarkannya(): void
    {
        foreach (['0', '-3', 'abc', '', '1.5', '100000'] as $value) {
            [$code, $output] = $this->prune(['--days' => $value, '--force' => true]);

            $this->assertSame(1, $code, "--days={$value}");
            $this->assertStringContainsString('--days harus bilangan bulat positif', $output);
        }
    }

    public function test_keluaran_peringatan_tidak_memuat_data_pribadi_atau_identitas_baris(): void
    {
        $row = $this->sentRow(100);
        config(['fms.retention_days' => 30]);

        [, $output] = $this->prune();
        [, $forced] = $this->prune(['--days' => '30', '--force' => true]);

        foreach ([$output, $forced, implode("\n", array_map(fn (array $entry) => $entry['message'].json_encode($entry['context']), $this->logged))] as $text) {
            foreach (['Budi', 'budi.uji', '@example.test', 'TRX-UJI', (string) $row->receipt_number, 'LMS-2027'] as $needle) {
                $this->assertStringNotContainsString($needle, $text);
            }
        }
    }
}
