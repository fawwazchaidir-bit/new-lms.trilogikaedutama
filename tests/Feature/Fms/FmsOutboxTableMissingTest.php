<?php

namespace Tests\Feature\Fms;

use App\Models\Enrollment;
use App\Observers\TransactionFmsObserver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Fms\Concerns\SimulatesMidtransPayments;
use Tests\TestCase;

/**
 * L-1 (D4), urutan deploy: kode terpasang SEBELUM migrasi fms_outbox dijalankan. Pelunasan tetap commit (akses diberikan, webhook
 * dijawab 200), baris tidak tercatat, dan ada peringatan di log. Tes ini membuang tabelnya SUNGGUHAN (DDL meng-commit transaksi
 * tes MySQL), jadi dijalankan sendirian dan di akhir skema dipulihkan dari nol (migrate:fresh) supaya tes lain tidak terpengaruh.
 * Versi tanpa DDL (Schema dipalsukan) ada di FmsOutboxRobustnessTest.
 */
class FmsOutboxTableMissingTest extends TestCase
{
    use RefreshDatabase;
    use SimulatesMidtransPayments;

    public function test_tabel_benar_benar_belum_ada_pelunasan_tetap_commit_dan_ada_peringatan(): void
    {
        $this->setUpFmsPayments();
        TransactionFmsObserver::forgetWarnings();
        Log::spy();
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
        $migration = require base_path('database/migrations/2026_12_25_110000_create_fms_outbox_table.php');

        try {
            $migration->down();
            $this->assertFalse(Schema::hasTable('fms_outbox'), 'prasyarat: tabel benar-benar tidak ada');

            $this->pay($trx->code, '150000.00')->assertOk()->assertJson(['result' => 'paid']);

            $this->assertSame('paid', $trx->fresh()->status, 'uang sudah masuk: pelunasan tidak boleh gagal karena tabel outbox belum ada');
            $this->assertSame(1, Enrollment::where('user_id', $buyer->id)->count());
            Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context = []) => $message === 'fms.outbox_table_missing')->once();
        } finally {
            // Pulihkan skema (dan buang data yang sudah ter-commit oleh DDL di atas).
            $this->artisan('migrate:fresh', ['--force' => true]);
        }

        $this->assertTrue(Schema::hasTable('fms_outbox'));
    }
}
