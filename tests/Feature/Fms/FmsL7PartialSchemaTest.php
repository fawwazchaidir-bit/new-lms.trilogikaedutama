<?php

namespace Tests\Feature\Fms;

use App\Models\FmsOutbox;
use App\Models\Transaction;
use App\Services\Fms\FmsOutboxSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-7 (tinjauan RV-D3-1): skema L-7 SETENGAH JADI. Migrasi kolom menjalankan satu ALTER per kolom dan DDL MySQL tidak transaksional,
 * jadi migrasi yang terhenti di tengah meninggalkan sebagian kolom. Jalur panas (tanda D3 sesudah terkirim di penulis outbox, dan
 * pengirim yang menerima kwitansi selagi baris ditahan) memeriksa tiap kolom L-7 sendiri-sendiri, seperti hold(): kolom yang ada
 * ditulis, yang tidak ada dilewati, dan pelunasan atau pengiriman tidak pernah gagal karenanya (uang sudah masuk). Menjalankan ulang
 * migrate melengkapi kolom yang hilang.
 *
 * Tes ini menjatuhkan kolom SUNGGUHAN (DDL meng-commit transaksi tes MySQL), jadi di akhir skema dipulihkan dari nol (migrate:fresh),
 * sama dengan FmsL7LegacySchemaHotPathTest. Sengaja tanpa EnsuresFmsL7Schema.
 */
class FmsL7PartialSchemaTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use FakesFmsServer;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** @return array<string, array{0: string, 1: string}> kolom yang dijatuhkan, kolom saudaranya yang masih ada */
    public static function missingColumn(): array
    {
        return [
            'catatan tanda D3 hilang, penanda waktu ada' => ['ditandai_setelah_kirim_catatan', 'ditandai_setelah_kirim_at'],
            'penanda waktu hilang, catatan ada' => ['ditandai_setelah_kirim_at', 'ditandai_setelah_kirim_catatan'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('missingColumn')]
    public function test_tanda_d3_sesudah_terkirim_tidak_melempar_galat_database_pada_skema_setengah_jadi(string $dropped, string $remaining): void
    {
        Carbon::setTestNow(Carbon::parse('2027-01-13 03:00:00', 'UTC'));
        $this->setUpFms();
        $this->fakeStatefulFms();
        $buyer = $this->makeUser('student');

        try {
            $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
            $this->pay($trx->code, '150000.00')->assertOk();
            $this->enableFmsSync(['staging']);
            $this->assertSame(1, app(FmsOutboxSender::class)->run()->sent);
            $this->assertSame(FmsOutbox::STATUS_SENT, $this->saleRow($trx, 'staging')->status);

            Schema::table('fms_outbox', fn ($table) => $table->dropColumn($dropped));
            $this->assertFalse(Schema::hasColumn('fms_outbox', $dropped), 'prasyarat: satu kolom L-7 hilang');
            $this->assertTrue(Schema::hasColumn('fms_outbox', $remaining));

            // Tanda D3 sesudah terkirim: harus selesai tanpa galat, uang tidak terdampak, kolom yang ada tetap ditulis.
            Transaction::find($trx->id)->markNeedsReview('Pembayaran kedua masuk lewat kode lain; perlu refund.');

            $this->assertSame('paid', $trx->fresh()->status);
            $sent = $this->saleRow($trx, 'staging');
            $this->assertSame(FmsOutbox::STATUS_SENT, $sent->status, 'baris terkirim tidak berubah');
            $this->assertNotNull($sent->receipt_number);
            $this->assertNotNull($sent->getAttribute($remaining), 'kolom yang ada tetap ditulis');
            $this->assertCount(1, $this->reviewRows($trx), 'entri tinjauan internal tetap dibuat');

            // Idempoten: kejadian yang sama diproses ulang tanpa galat dan tanpa entri baru.
            Transaction::find($trx->id)->markNeedsReview('Pembayaran kedua masuk lewat kode lain; perlu refund.');
            $this->assertCount(1, $this->reviewRows($trx));
        } finally {
            Carbon::setTestNow();
            $this->artisan('migrate:fresh', ['--force' => true]);
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('missingColumn')]
    public function test_pengirim_mencatat_terkirim_walau_ditandai_d3_selagi_permintaan_berjalan_pada_skema_setengah_jadi(string $dropped, string $remaining): void
    {
        Carbon::setTestNow(Carbon::parse('2027-01-13 03:00:00', 'UTC'));
        $this->setUpFms();
        $buyer = $this->makeUser('student');
        $flagged = false;
        $trxId = 0;

        try {
            $this->fakeStatefulFms();
            $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
            $trxId = $trx->id;
            $this->pay($trx->code, '150000.00')->assertOk();
            Schema::table('fms_outbox', fn ($table) => $table->dropColumn($dropped));

            // FMS menjawab 201 TETAPI selagi permintaan berjalan, D3 menandai transaksi (baris yang sedang dikirim ditahan).
            $this->fakeFms(function ($request, string $target, int $nth) use (&$flagged, $trxId) {
                if (! $flagged) {
                    $flagged = true;
                    Transaction::find($trxId)->markNeedsReview('Tanda D3 selagi permintaan berjalan.');
                }

                return self::created($nth);
            });
            $this->enableFmsSync(['staging']);

            $report = app(FmsOutboxSender::class)->run();

            $this->assertSame(0, $report->errors, 'tidak ada galat per baris (kolom yang tidak ada tidak ikut ditulis)');
            $this->assertSame(1, $report->sent);
            $row = $this->saleRow($trx, 'staging');
            $this->assertSame(FmsOutbox::STATUS_SENT, $row->status, 'kwitansi yang sudah ada di FMS tercatat terkirim');
            $this->assertNotNull($row->receipt_number);
            $this->assertNotNull($row->getAttribute($remaining), 'kolom yang ada tetap ditulis');
        } finally {
            Carbon::setTestNow();
            $this->artisan('migrate:fresh', ['--force' => true]);
        }
    }
}
