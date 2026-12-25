<?php

namespace Tests\Feature\Fms;

use App\Models\FmsOutbox;
use App\Services\Fms\FmsOutboxSchema;
use App\Services\Fms\FmsReviewNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-7, urutan deploy cPanel (tanpa SSH): kode terpasang SEBELUM `php artisan migrate` menjalankan migrasi L-7, atau hanya migrasi
 * pertama (kolom) yang sempat berjalan. Email ringkasan (fms:notify-review) bergantung pada kolom finance_notified_at, jadi pada
 * skema lama ia harus memberi SATU baris petunjuk migrasi, selesai dengan status sukses (cron tidak memuntahkan galat), tanpa email,
 * tanpa menulis apa pun, dan tanpa permintaan jaringan. Pelunasan yang tetap berjalan pada skema lama dengan alamat email terisi
 * tidak boleh mengirim email dan tidak boleh gagal. Bagian pelunasan, hold, pengirim, dan tanda D3 pada skema lama sudah diuji di
 * FmsL7LegacySchemaHotPathTest; backfill dan prune di FmsBackfillPruneLegacySchemaTest; halaman di tes halaman L-7.
 *
 * Tes ini menjatuhkan skema L-7 SUNGGUHAN (DDL meng-commit transaksi tes MySQL), jadi di akhir skema dipulihkan dari nol
 * (migrate:fresh), pola yang sama dengan FmsOutboxTableMissingTest dan FmsL7LegacySchemaHotPathTest. Sengaja tanpa
 * EnsuresFmsL7Schema.
 */
class FmsL7DeployOrderTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use FakesFmsServer;
    use RefreshDatabase;

    public function test_notifikasi_dan_pelunasan_pada_skema_lama_memberi_petunjuk_tanpa_galat_email_atau_jaringan(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-02-10 03:00:00', 'UTC'));
        $this->setUpFms();
        $this->fakeStatefulFms();
        Mail::fake();
        config(['fms.review_notify_email' => 'finance.uji@example.test']);
        $buyer = $this->makeUser('student');
        $columns = require base_path('database/migrations/2026_12_26_100000_add_l7_columns_to_fms_outbox_table.php');
        $history = require base_path('database/migrations/2026_12_26_110000_create_fms_tindakan_admin_table.php');

        try {
            // Fase 1: tidak ada migrasi L-7 sama sekali.
            $history->down();
            $columns->down();
            $this->assertFalse(FmsOutboxSchema::hasL7(), 'prasyarat: skema L-7 tidak ada');
            $this->assertFalse(Schema::hasColumn('fms_outbox', 'finance_notified_at'));

            // Pelunasan nyata di atas batas (baris perlu_ditinjau): tetap paid, baris dibuat, tanpa email dan tanpa FMS.
            $trx = $this->checkoutCourse($buyer, $this->fmsCourse(['price' => 6000000]));
            $this->pay($trx->code, '6000000.00')->assertOk()->assertJson(['result' => 'paid']);
            $this->assertSame('paid', $trx->fresh()->status, 'uang sudah masuk: pelunasan tidak boleh gagal');
            $rows = $this->saleRows($trx);
            $this->assertSame([FmsOutbox::STATUS_NEEDS_REVIEW, FmsOutbox::STATUS_NEEDS_REVIEW], $rows->pluck('status')->all());
            Mail::assertNothingSent();
            Mail::assertNothingQueued();
            $before = count($this->outbound);

            foreach ([[], ['--dry-run' => true]] as $options) {
                $code = Artisan::call('fms:notify-review', $options);
                $output = Artisan::output();

                $this->assertSame(0, $code, 'cron tidak boleh gagal pada skema lama');
                $this->assertStringContainsString('Migrasi L-7 belum dijalankan', $output);
                $this->assertStringContainsString('php artisan migrate', $output);
                $this->assertSame(1, substr_count(trim($output), "\n") + 1, 'satu baris petunjuk saja');
            }

            $report = app(FmsReviewNotifier::class)->run();
            $this->assertTrue($report->schemaMissing);
            $this->assertFalse($report->mailSent);
            Mail::assertNothingSent();
            $this->assertSame($before, count($this->outbound), 'nol permintaan HTTP');
            $this->assertNoFmsRequests();

            // Fase 2: hanya migrasi kolom yang sempat berjalan (tabel riwayat belum ada): L-7 belum lengkap, petunjuk yang sama.
            $columns->up();
            $this->assertTrue(Schema::hasColumn('fms_outbox', 'finance_notified_at'));
            $this->assertFalse(FmsOutboxSchema::hasL7(), 'tabel riwayat belum ada: L-7 belum lengkap');
            $this->assertSame(0, Artisan::call('fms:notify-review'));
            $this->assertStringContainsString('Migrasi L-7 belum dijalankan', Artisan::output());
            Mail::assertNothingSent();

            // Fase 3: kedua migrasi berjalan: notifikasi hidup (baris yang dibuat saat skema lama ikut diberi tahu, tanpa penanda lama).
            $history->up();
            $this->assertTrue(FmsOutboxSchema::hasL7());
            $this->assertSame(0, Artisan::call('fms:notify-review'));
            Mail::assertSentCount(1);
            $this->assertSame(2, FmsOutbox::whereNotNull('finance_notified_at')->count(), 'baris lama diberi tahu sesudah migrasi');
        } finally {
            // Pulihkan skema (dan buang data yang sudah ter-commit oleh DDL di atas).
            Carbon::setTestNow();
            $this->artisan('migrate:fresh', ['--force' => true]);
        }

        $this->assertTrue(FmsOutboxSchema::hasL7(), 'skema L-7 dipulihkan');
    }
}
