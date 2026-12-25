<?php

namespace Tests\Feature\Fms;

use App\Services\Fms\FmsOutboxSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7Schema;
use Tests\TestCase;

/**
 * L-7, urutan deploy cPanel: kode terpasang SEBELUM `php artisan migrate` menjalankan migrasi L-7. fms:outbox-backfill dan
 * fms:outbox-prune membutuhkan kolom dan tabel L-7, jadi harus memberi SATU petunjuk migrasi, selesai tanpa galat (status sukses,
 * supaya cron tidak memuntahkan galat), tanpa menulis apa pun, dan tanpa permintaan jaringan.
 *
 * DDL meng-commit transaksi tes MySQL, jadi tes ini TIDAK membuat data sebelum atau sesudah DDL dan memulihkan skema di finally
 * (up() aman diulang). Pola sama dengan FmsL7MigrationTest.
 */
class FmsBackfillPruneLegacySchemaTest extends TestCase
{
    use EnsuresFmsL7Schema;
    use RefreshDatabase;

    public function test_backfill_dan_prune_memberi_petunjuk_migrasi_tanpa_galat_saat_skema_l7_belum_ada(): void
    {
        $this->ensureFmsL7Schema();
        $columns = require base_path('database/migrations/2026_12_26_100000_add_l7_columns_to_fms_outbox_table.php');
        $history = require base_path('database/migrations/2026_12_26_110000_create_fms_tindakan_admin_table.php');
        Http::fake();

        try {
            $history->down();
            $columns->down();
            $this->assertFalse(FmsOutboxSchema::hasL7(), 'prasyarat: skema L-7 tidak ada');

            // Tinjauan RV-D3-3: cron (prune) dan laporan (backfill tanpa --apply) tetap sukses supaya tidak memuntahkan galat; HANYA
            // backfill --apply, yang dijalankan sekali oleh manusia dan tidak menulis apa pun di sini, berstatus GAGAL: kode keluar 0
            // akan menutupi bahwa backfill belum terjadi.
            foreach ([['fms:outbox-backfill', [], 0], ['fms:outbox-backfill', ['--apply' => true], 1], ['fms:outbox-prune', [], 0], ['fms:outbox-prune', ['--dry-run' => true], 0]] as [$command, $options, $expected]) {
                $code = Artisan::call($command, $options);
                $output = Artisan::output();

                $this->assertSame($expected, $code, $command.' '.json_encode($options));
                $this->assertStringContainsString('Migrasi L-7 belum dijalankan', $output);
                $this->assertStringContainsString('php artisan migrate', $output);
                $this->assertSame(1, substr_count(trim($output), "\n") + 1, 'satu baris petunjuk saja');
            }

            Http::assertNothingSent();
        } finally {
            $columns->up();
            $history->up();
        }

        $this->assertTrue(FmsOutboxSchema::hasL7(), 'skema L-7 dipulihkan');
    }
}
