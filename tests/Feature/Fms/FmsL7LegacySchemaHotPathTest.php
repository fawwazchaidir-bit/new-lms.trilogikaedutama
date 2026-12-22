<?php

namespace Tests\Feature\Fms;

use App\Models\FmsOutbox;
use App\Models\Transaction;
use App\Services\Fms\FmsOutboxActions;
use App\Services\Fms\FmsOutboxSchema;
use App\Services\Fms\FmsOutboxSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-7, urutan deploy cPanel: kode L-7 terpasang SEBELUM `php artisan migrate` menjalankan migrasi L-7 (atau fms_outbox dibuat ulang
 * dalam bentuk LAMA oleh tes migrasi L-1 di tengah suite). Jalur pelunasan dan pengirim TIDAK BOLEH gagal karena kolom L-7 belum ada:
 * pelunasan tetap commit, baris tetap dibuat dan ditahan, tanda D3 sesudah kirim tidak menggagalkan apa pun, dan tindakan admin
 * menolak dengan pesan jelas.
 *
 * Tes ini menjatuhkan skema L-7 SUNGGUHAN (DDL meng-commit transaksi tes MySQL), jadi dijalankan sendirian dan di akhir skema
 * dipulihkan dari nol (migrate:fresh), sama dengan FmsOutboxTableMissingTest. Sengaja tanpa EnsuresFmsL7Schema.
 */
class FmsL7LegacySchemaHotPathTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use FakesFmsServer;
    use RefreshDatabase;

    public function test_pelunasan_hold_pengirim_dan_tanda_d3_tetap_jalan_tanpa_kolom_l7_dan_tindakan_menolak_dengan_jelas(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-01-13 03:00:00', 'UTC'));
        $this->setUpFms();
        $this->fakeStatefulFms();
        $admin = $this->adminUser();
        $buyer = $this->makeUser('student');
        $columns = require base_path('database/migrations/2026_12_26_100000_add_l7_columns_to_fms_outbox_table.php');
        $history = require base_path('database/migrations/2026_12_26_110000_create_fms_tindakan_admin_table.php');

        try {
            $history->down();
            $columns->down();
            $this->assertFalse(FmsOutboxSchema::hasL7(), 'prasyarat: skema L-7 tidak ada');
            $this->assertFalse(Schema::hasColumn('fms_outbox', 'percobaan_manual'));

            // 1. Pelunasan: baris dibuat tanpa menyebut kolom L-7.
            $held = $this->checkoutCourse($buyer, $this->fmsCourse());
            $this->pay($held->code, '150000.00')->assertOk()->assertJson(['result' => 'paid']);
            $this->assertSame('paid', $held->fresh()->status, 'uang sudah masuk: pelunasan tidak boleh gagal');
            $rows = $this->saleRows($held);
            $this->assertCount(2, $rows);
            $this->assertSame([FmsOutbox::STATUS_PENDING, FmsOutbox::STATUS_PENDING], $rows->pluck('status')->all());
            $this->assertArrayNotHasKey('percobaan_manual', $rows->first()->getAttributes(), 'baris berbentuk lama');
            $this->assertSame('lms-tx:'.$held->id, $rows->first()->idempotencyKey(), 'tanpa kolom: kunci biasa');

            // 2. Tanda D3 pada baris yang menunggu: ditahan (hold) tanpa menyentuh kolom L-7.
            Transaction::find($held->id)->markNeedsReview('Tanda D3 pada skema lama.');
            foreach ($this->saleRows($held) as $row) {
                $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->status);
                $this->assertSame(FmsOutbox::REASON_NEEDS_REVIEW, $row->alasan_kode);
            }

            // 3. Pengirim: terkirim lewat jalur record() tanpa kolom L-7; kunci tetap 'lms-tx:<id>'.
            $sent = $this->checkoutCourse($buyer, $this->fmsCourse());
            $this->pay($sent->code, '150000.00')->assertOk();
            $this->enableFmsSync(['staging']);
            $report = app(FmsOutboxSender::class)->run();
            $this->assertSame(1, $report->sent);
            $this->assertSame('lms-tx:'.$sent->id, $this->headerOf($this->fmsRequests[0]['request'], 'Idempotency-Key'));
            $this->assertSame(FmsOutbox::STATUS_SENT, $this->saleRows($sent)->firstWhere('target', 'staging')->status);

            // 4. Tanda D3 sesudah terkirim: tidak ada kolom untuk ditandai, dan tidak ada galat yang membatalkan apa pun.
            Transaction::find($sent->id)->markNeedsReview('Tanda D3 sesudah kirim pada skema lama.');
            $this->assertSame(FmsOutbox::STATUS_SENT, $this->saleRows($sent)->firstWhere('target', 'staging')->status, 'baris terkirim tidak berubah');
            $this->assertSame('paid', $sent->fresh()->status);

            // 5. Tindakan admin menolak dengan pesan yang jelas, tanpa galat SQL.
            $result = app(FmsOutboxActions::class)->perform('tutup', $this->saleRows($held)->first()->id, $admin, 'Mencoba sebelum migrasi.');
            $this->assertFalse($result->ok);
            $this->assertSame('migrasi_belum_dijalankan', $result->code);
            $this->assertStringContainsString('php artisan migrate', $result->message);
        } finally {
            // Pulihkan skema (dan buang data yang sudah ter-commit oleh DDL di atas).
            Carbon::setTestNow();
            $this->artisan('migrate:fresh', ['--force' => true]);
        }

        $this->assertTrue(FmsOutboxSchema::hasL7(), 'skema L-7 dipulihkan');
    }
}
