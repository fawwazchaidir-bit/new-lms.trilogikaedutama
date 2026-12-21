<?php

namespace Tests\Feature\Fms;

use App\Models\FmsOutbox;
use App\Models\Transaction;
use App\Models\TransactionCode;
use App\Services\Fms\FmsOutboxWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Fms\Concerns\SimulatesMidtransPayments;
use Tests\TestCase;

/**
 * L-1 (D3/D8): pemeriksaan ulang SEBELUM kirim. Penandaan D3 bisa datang sesudah baris dibuat (status lunas ditulis lebih dulu,
 * dan jalur penandaan bisa saja tidak lewat observer), jadi penulis menyediakan recheckBeforeSend() untuk pengirim: baris yang kini
 * memenuhi alasan perlu_ditinjau TIDAK dikirim melainkan dipindah ke perlu_ditinjau. Keadaan diubah lewat query builder (tanpa event
 * model) supaya yang diuji benar-benar pemeriksaan ulang, bukan observer.
 */
class FmsOutboxRecheckTest extends TestCase
{
    use RefreshDatabase;
    use SimulatesMidtransPayments;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpFmsPayments();
    }

    private function writer(): FmsOutboxWriter
    {
        return app(FmsOutboxWriter::class);
    }

    /** Transaksi lunas sah dengan satu baris menunggu (target staging). */
    private function queued(): array
    {
        config(['fms.targets' => ['staging']]);
        $trx = $this->checkoutCourse($this->makeUser('student'), $this->fmsCourse());
        $this->pay($trx->code, '150000.00')->assertOk();

        return [$trx, $this->saleRows($trx)->first()];
    }

    public function test_baris_bersih_boleh_dikirim_dan_tidak_berubah(): void
    {
        [, $row] = $this->queued();

        $this->assertTrue($this->writer()->recheckBeforeSend($row));

        $fresh = $row->fresh();
        $this->assertSame(FmsOutbox::STATUS_PENDING, $fresh->status);
        $this->assertNull($fresh->alasan_kode);
        $this->assertEquals($row->updated_at, $fresh->updated_at);
    }

    public function test_transaksi_ditandai_perlu_tinjauan_sesudah_baris_dibuat_tidak_dikirim(): void
    {
        [$trx, $row] = $this->queued();
        DB::table('transactions')->where('id', $trx->id)->update(['needs_review_at' => now(), 'needs_review_note' => '[2027-01-02 10:00] Nominal tidak cocok.']);

        $this->assertFalse($this->writer()->recheckBeforeSend($row->fresh()));

        $fresh = $row->fresh();
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $fresh->status);
        $this->assertSame(FmsOutbox::REASON_NEEDS_REVIEW, $fresh->alasan_kode);
        $this->assertNull($fresh->next_attempt_at);
        $this->assertNull($fresh->locked_until);
        $this->assertStringContainsString('Nominal tidak cocok', (string) $fresh->alasan_catatan);
    }

    public function test_kode_duplikat_tercatat_sesudah_baris_dibuat_tidak_dikirim(): void
    {
        [$trx, $row] = $this->queued();
        TransactionCode::create(['transaction_id' => $trx->id, 'code' => 'TRX-GANDA-UJI-1', 'amount' => 150000, 'discount_amount' => 0, 'settled_at' => now(), 'settled_outcome' => TransactionCode::OUTCOME_DUPLICATE]);

        $this->assertFalse($this->writer()->recheckBeforeSend($row->fresh()));

        $this->assertSame(FmsOutbox::REASON_DUPLICATE_PAYMENT, $row->fresh()->alasan_kode);
        $this->assertStringContainsString('TRX-GANDA-UJI-1', (string) $row->fresh()->alasan_catatan);
    }

    public function test_jenis_pembayaran_manual_tidak_dikirim(): void
    {
        [$trx, $row] = $this->queued();
        DB::table('transactions')->where('id', $trx->id)->update(['payment_type' => 'manual']);

        $this->assertFalse($this->writer()->recheckBeforeSend($row->fresh()));

        $this->assertSame(FmsOutbox::REASON_MANUAL_PAYMENT, $row->fresh()->alasan_kode);
    }

    public function test_batas_diturunkan_sesudah_baris_dibuat_tidak_dikirim(): void
    {
        [, $row] = $this->queued();
        config(['fms.order_limit' => 100000]);

        $this->assertFalse($this->writer()->recheckBeforeSend($row->fresh()));

        $this->assertSame(FmsOutbox::REASON_OVER_LIMIT, $row->fresh()->alasan_kode);
    }

    public function test_transaksi_diturunkan_dari_lunas_sesudah_baris_dibuat_tidak_dikirim(): void
    {
        [$trx, $row] = $this->queued();
        DB::table('transactions')->where('id', $trx->id)->update(['status' => 'pending']);

        $this->assertFalse($this->writer()->recheckBeforeSend($row->fresh()));

        $fresh = $row->fresh();
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $fresh->status);
        $this->assertStringContainsString('tidak lagi berstatus lunas', (string) $fresh->alasan_catatan);
    }

    public function test_beberapa_alasan_sekaligus_memakai_prioritas_dan_mencatat_semuanya(): void
    {
        [$trx, $row] = $this->queued();
        DB::table('transactions')->where('id', $trx->id)->update(['needs_review_at' => now(), 'payment_type' => 'manual']);
        config(['fms.order_limit' => 100000]);

        $this->assertFalse($this->writer()->recheckBeforeSend($row->fresh()));

        $fresh = $row->fresh();
        $this->assertSame(FmsOutbox::REASON_NEEDS_REVIEW, $fresh->alasan_kode);
        foreach (['NEEDS_REVIEW', 'MANUAL_PAYMENT', 'OVER_LIMIT'] as $reason) {
            $this->assertStringContainsString($reason, (string) $fresh->alasan_catatan);
        }
    }

    public function test_transaksi_yang_sudah_tidak_ada_tidak_menghalangi_payload_beku_tetap_boleh_dikirim(): void
    {
        [$trx, $row] = $this->queued();
        DB::table('transactions')->where('id', $trx->id)->delete();

        $this->assertNull(Transaction::find($trx->id));
        $this->assertTrue($this->writer()->recheckBeforeSend($row->fresh()));
        $this->assertSame(FmsOutbox::STATUS_PENDING, $row->fresh()->status);
    }

    public function test_baris_yang_bukan_menunggu_atau_bukan_sale_tidak_pernah_dikirim(): void
    {
        [$trx, $row] = $this->queued();

        foreach ([FmsOutbox::STATUS_SENT, FmsOutbox::STATUS_FAILED, FmsOutbox::STATUS_NEEDS_REVIEW] as $status) {
            $row->forceFill(['status' => $status])->save();
            $this->assertFalse($this->writer()->recheckBeforeSend($row->fresh()), $status);
            $this->assertSame($status, $row->fresh()->status, 'baris yang bukan menunggu tidak diubah');
        }

        $review = FmsOutbox::create(['transaction_id' => $trx->id, 'target' => FmsOutbox::TARGET_REVIEW, 'kind' => FmsOutbox::KIND_REVIEW, 'dedupe_key' => 'dup:X', 'status' => FmsOutbox::STATUS_PENDING, 'order_id' => 'X']);
        $this->assertFalse($this->writer()->recheckBeforeSend($review), 'entri tinjauan tidak pernah dikirim, apa pun statusnya');
    }

    public function test_pemeriksaan_ulang_idempoten(): void
    {
        [$trx, $row] = $this->queued();
        DB::table('transactions')->where('id', $trx->id)->update(['needs_review_at' => now()]);

        $this->assertFalse($this->writer()->recheckBeforeSend($row->fresh()));
        $afterFirst = $row->fresh()->only(['status', 'alasan_kode', 'alasan_catatan']);

        $this->assertFalse($this->writer()->recheckBeforeSend($row->fresh()), 'sudah perlu_ditinjau: tidak dikirim');
        $this->assertSame($afterFirst, $row->fresh()->only(['status', 'alasan_kode', 'alasan_catatan']));
    }
}
