<?php

namespace Tests\Feature\Fms;

use App\Models\FmsOutbox;
use App\Services\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Fms\Concerns\SimulatesMidtransPayments;
use Tests\TestCase;

/**
 * L-1 (D3 butir a, kontrak bagian 2): yang TIDAK masuk outbox. Transaksi Rp 0 (kelas gratis, promo 100%), transaksi yang tidak
 * pernah lunas (gagal, kedaluwarsa, dibatalkan, pending), dan transaksi yang lunas sebelum FMS_SYNC_START_AT (1 Jan 2027 00.00 WIB).
 */
class FmsOutboxScopeTest extends TestCase
{
    use RefreshDatabase;
    use SimulatesMidtransPayments;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpFmsPayments();
    }

    /**
     * Jam dinding WIB -> waktu uji dalam UTC (zona penyimpanan). Carbon::setTestNow dengan instans berzona lain membuat atribut
     * tanggal model terbaca bergeser di tes (bukan di produksi), jadi tes selalu memakai instans UTC.
     */
    private function travelToWib(string $wall): void
    {
        Carbon::setTestNow(Carbon::parse($wall, 'Asia/Jakarta')->utc());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_transaksi_rp_0_promo_100_persen_tidak_membuat_baris(): void
    {
        $buyer = $this->makeUser('student');
        $this->fmsPromo(100, 'GRATIS100');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
        $this->applyPromoTo($buyer, $trx->code, 'GRATIS100');
        $this->assertSame(0, (int) $trx->fresh()->amount, 'prasyarat: promo 100% menjadikan transaksi gratis');

        $paid = app(CheckoutService::class)->handlePaymentSuccess($trx->fresh());

        $this->assertTrue($paid);
        $this->assertSame('paid', $trx->fresh()->status);
        $this->assertSame(0, FmsOutbox::count(), 'Rp 0: tidak dikirim, tidak ada kwitansi');
    }

    public function test_transaksi_gagal_kedaluwarsa_dibatalkan_dan_pending_tidak_membuat_baris(): void
    {
        foreach (['deny' => 'failed', 'expire' => 'expired', 'cancel' => 'cancelled', 'pending' => 'pending'] as $gatewayStatus => $expected) {
            $trx = $this->checkoutCourse($this->makeUser('student'), $this->fmsCourse());

            $this->pay($trx->code, '150000.00', $gatewayStatus)->assertOk();

            $this->assertSame($expected, $trx->fresh()->status, $gatewayStatus);
        }

        $this->assertSame(0, FmsOutbox::count());
    }

    public function test_kurang_bayar_tidak_membuat_baris_karena_transaksi_tidak_lunas(): void
    {
        $trx = $this->checkoutCourse($this->makeUser('student'), $this->fmsCourse());

        $this->pay($trx->code, '100000.00')->assertOk()->assertJson(['result' => 'underpaid']);

        $this->assertSame('pending', $trx->fresh()->status);
        $this->assertSame(0, FmsOutbox::count());
    }

    public function test_sebelum_fms_sync_start_at_tidak_membuat_baris_dan_tepat_pada_batas_membuat(): void
    {
        config(['fms.start_at' => '2027-01-01T00:00:00+07:00']);
        $buyer = $this->makeUser('student');

        // 31 Des 2026 23.59.59 WIB: sebelum batas.
        $this->travelToWib('2026-12-31 23:59:59');
        $before = $this->checkoutCourse($buyer, $this->fmsCourse());
        $this->pay($before->code, '150000.00')->assertOk()->assertJson(['result' => 'paid']);
        $this->assertSame('paid', $before->fresh()->status);
        $this->assertSame(0, FmsOutbox::count(), 'lunas sebelum 1 Jan 2027 00.00 WIB: tidak masuk outbox');

        // Tepat 1 Jan 2027 00.00.00 WIB: batas termasuk (inklusif).
        $this->travelToWib('2027-01-01 00:00:00');
        $at = $this->checkoutCourse($this->makeUser('student'), $this->fmsCourse());
        $this->pay($at->code, '150000.00')->assertOk();
        $this->assertQueuedOncePerTarget($at);
    }

    public function test_waktu_lunas_dari_settlement_time_midtrans_menentukan_batas_bukan_waktu_pemrosesan(): void
    {
        config(['fms.start_at' => '2027-01-01T00:00:00+07:00']);
        // Webhook diproses 1 Jan 00.05 WIB, tetapi Midtrans mencatat settlement 31 Des 23.58 WIB: penjualan Desember.
        $this->travelToWib('2027-01-01 00:05:00');
        $trx = $this->checkoutCourse($this->makeUser('student'), $this->fmsCourse());

        $this->pay($trx->code, '150000.00', 'settlement', ['settlement_time' => '2026-12-31 23:58:00'])->assertOk()->assertJson(['result' => 'paid']);

        $this->assertSame('paid', $trx->fresh()->status);
        $this->assertSame(0, FmsOutbox::count());

        // Sebaliknya: settlement 1 Jan 00.01 WIB, diproses sesudahnya: masuk.
        $next = $this->checkoutCourse($this->makeUser('student'), $this->fmsCourse());
        $this->pay($next->code, '150000.00', 'settlement', ['settlement_time' => '2027-01-01 00:01:00'])->assertOk();
        $this->assertQueuedOncePerTarget($next);
    }

    public function test_paid_at_di_payload_memakai_paid_moment_dalam_wib(): void
    {
        config(['fms.start_at' => '2027-01-01T00:00:00+07:00']);
        $this->travelToWib('2027-01-12 14:10:00');
        $trx = $this->checkoutCourse($this->makeUser('student'), $this->fmsCourse());

        $this->pay($trx->code, '150000.00', 'settlement', ['settlement_time' => '2027-01-12 14:03:22'])->assertOk();

        $payload = $this->payloadOf($this->saleRows($trx)->first());
        $this->assertSame('2027-01-12T14:03:22+07:00', $payload['paid_at']);
    }

    public function test_paid_at_tanpa_settlement_time_memakai_waktu_pelunasan_dalam_wib(): void
    {
        $this->travelToWib('2027-01-12 14:03:22');
        $trx = $this->checkoutCourse($this->makeUser('student'), $this->fmsCourse());

        $this->pay($trx->code, '150000.00')->assertOk();

        $this->assertSame('2027-01-12T14:03:22+07:00', $this->payloadOf($this->saleRows($trx)->first())['paid_at']);
    }
}
