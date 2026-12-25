<?php

namespace Tests\Feature\Fms;

use App\Livewire\Admin\TransactionManager;
use App\Models\Enrollment;
use App\Models\FmsOutbox;
use App\Models\Transaction;
use App\Models\TransactionCode;
use App\Services\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Feature\Fms\Concerns\SimulatesMidtransPayments;
use Tests\TestCase;

/**
 * L-1 (A2) dan L-6: SETIAP jalur yang melunasi transaksi menghasilkan tepat satu baris 'sale' per target di outbox, lewat
 * alur NYATA kode produksi (bukan $tx->update langsung): webhook Midtrans, pembayaran lewat kode lama, sinkron admin,
 * halaman sukses dan halaman tunggu (handlePaymentSuccess), transactions:reconcile --execute, dan pelunasan manual admin.
 * Saklar FMS_SYNC_ENABLED mati (bawaan): baris tetap terisi dan tidak ada permintaan ke FMS.
 */
class FmsOutboxPaidPathsTest extends TestCase
{
    use RefreshDatabase;
    use SimulatesMidtransPayments;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpFmsPayments();
    }

    public function test_webhook_midtrans_membuat_satu_baris_per_target_dengan_isi_dari_raw_response(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->fmsCourse(['title' => 'Professional Trainer ToT']);
        $trx = $this->checkoutCourse($buyer, $course);

        $this->assertSame(0, FmsOutbox::count(), 'transaksi pending tidak membuat baris');
        $this->pay($trx->code, '150000.00', 'settlement', ['payment_type' => 'qris'])->assertOk()->assertJson(['result' => 'paid']);

        $rows = $this->assertQueuedOncePerTarget($trx);
        $this->assertSame(2, FmsOutbox::count());

        $row = $rows->first();
        $payload = $this->payloadOf($row);

        $this->assertSame($trx->code, $row->order_id);
        $this->assertSame(150000, (int) $row->gross_amount);
        $this->assertSame('mid-'.substr(md5($trx->code), 0, 8), $row->midtrans_transaction_id);
        $this->assertSame(hash('sha256', $row->payload_json), $row->payload_sha256, 'payload_sha256 = hash byte persis yang dibekukan');
        $this->assertNotNull($row->next_attempt_at);
        $this->assertSame(0, (int) $row->attempts);

        $this->assertSame('sale.paid', $payload['event']);
        $this->assertSame('lms_checkout', $payload['source']);
        $this->assertSame($trx->id, $payload['lms_transaction_id']);
        $this->assertSame($trx->code, $payload['order_id']);
        $this->assertSame('qris', $payload['payment_method'], 'payment_type apa adanya');
        $this->assertSame(150000, $payload['gross_amount']);
        $this->assertNull($payload['voucher_code']);
        $this->assertNull($payload['company']);
        $this->assertSame(['name' => $buyer->name, 'email' => $buyer->email], $payload['buyer']);
        $this->assertCount(1, $payload['items']);
        $this->assertSame($course->fms_product_code, $payload['items'][0]['product_code']);
        $this->assertSame($course->id, $payload['items'][0]['lms_course_id']);
        $this->assertSame('Professional Trainer ToT', $payload['items'][0]['title']);
        $this->assertSame([150000, 0, 150000], [$payload['items'][0]['list_price'], $payload['items'][0]['discount'], $payload['items'][0]['net_amount']]);

        // Kedua target membekukan byte yang sama persis.
        $this->assertSame($rows[0]->payload_json, $rows[1]->payload_json);

        // Pembeli mendapat akses, dan pelunasan tidak menyentuh jaringan FMS.
        $this->assertSame(1, Enrollment::where('user_id', $buyer->id)->where('course_id', $course->id)->count());
        $this->assertOnlyMidtransCalls();
    }

    public function test_pembayaran_lewat_kode_lama_menulis_order_id_kode_yang_dibayar_bukan_kode_aktif(): void
    {
        $buyer = $this->makeUser('student');
        $this->fmsPromo();
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
        $oldCode = $trx->code;
        $newCode = $this->applyPromoTo($buyer, $oldCode);
        $this->assertNotSame($oldCode, $newCode);

        $this->pay($oldCode, '150000.00')->assertOk()->assertJson(['result' => 'paid']);

        $rows = $this->assertQueuedOncePerTarget($trx);
        $this->assertSame($oldCode, $rows->first()->order_id, 'order_id = kode yang BENAR-BENAR dibayar (kode lama)');
        $this->assertNotSame($trx->fresh()->code, $rows->first()->order_id, 'bukan kode aktif');
        $this->assertSame(150000, (int) $rows->first()->gross_amount);
        $this->assertSame($oldCode, $this->payloadOf($rows->first())['order_id']);
        $this->assertNull($this->payloadOf($rows->first())['voucher_code'], 'kode lama dibayar tanpa promo');
    }

    public function test_pembayaran_kode_aktif_berpromo_menulis_nominal_dan_potongan_kode_itu(): void
    {
        $buyer = $this->makeUser('student');
        $this->fmsPromo();
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
        $newCode = $this->applyPromoTo($buyer, $trx->code);

        $this->pay($newCode, '135000.00')->assertOk()->assertJson(['result' => 'paid']);

        $rows = $this->assertQueuedOncePerTarget($trx);
        $payload = $this->payloadOf($rows->first());

        $this->assertSame($newCode, $payload['order_id']);
        $this->assertSame(135000, $payload['gross_amount']);
        $this->assertSame('HEMAT10', $payload['voucher_code']);
        $this->assertSame([150000, 15000, 135000], [$payload['items'][0]['list_price'], $payload['items'][0]['discount'], $payload['items'][0]['net_amount']]);
    }

    public function test_sinkron_admin_lewat_transaction_manager_menulis_satu_baris_per_target(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
        $this->midtransHas($trx->code, 'settlement', '150000.00');

        Livewire::actingAs($admin)->test(TransactionManager::class)->call('syncMidtrans', $trx->id);

        $this->assertSame('paid', $trx->fresh()->status);
        $this->assertQueuedOncePerTarget($trx);
        $this->assertSame($trx->code, $this->saleRows($trx)->first()->order_id);
    }

    public function test_sinkron_admin_yang_menemukan_pembayaran_di_kode_lama_menulis_kode_lama(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        $this->fmsPromo();
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
        $oldCode = $trx->code;
        $this->applyPromoTo($buyer, $oldCode);
        // Kode aktif belum dikenal Midtrans (404), tetapi kode LAMA sudah dibayar dan webhook-nya hilang.
        $this->midtransHas($oldCode, 'settlement', '150000.00');

        Livewire::actingAs($admin)->test(TransactionManager::class)->call('syncMidtrans', $trx->id);

        $this->assertSame('paid', $trx->fresh()->status);
        $rows = $this->assertQueuedOncePerTarget($trx);
        $this->assertSame($oldCode, $rows->first()->order_id);
    }

    public function test_halaman_sukses_handlePaymentSuccess_menulis_satu_baris_per_target(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
        $this->midtransHas($trx->code, 'settlement', '150000.00');

        $this->actingAs($buyer)->get(route('checkout.success', $trx->code))->assertOk();

        $this->assertSame('paid', $trx->fresh()->status);
        $this->assertQueuedOncePerTarget($trx);

        // Muat ulang halaman sukses: tidak ada baris tambahan.
        $this->actingAs($buyer)->get(route('checkout.success', $trx->code))->assertOk();
        $this->assertSame(2, FmsOutbox::count());
    }

    public function test_halaman_tunggu_tombol_saya_sudah_bayar_menulis_satu_baris_per_target(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
        $this->midtransHas($trx->code, 'settlement', '150000.00');

        $this->actingAs($buyer)->getJson(route('checkout.waiting.status', ['transaction' => $trx->code, 'check' => 1]))
            ->assertOk()->assertJson(['state' => 'paid']);

        $this->assertSame('paid', $trx->fresh()->status);
        $this->assertQueuedOncePerTarget($trx);
    }

    public function test_perintah_reconcile_execute_menulis_satu_baris_per_target(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
        $this->midtransHas($trx->code, 'settlement', '150000.00');

        $this->artisan('transactions:reconcile', ['--execute' => true, '--yes' => true, '--delay-ms' => 0])->assertSuccessful();

        $this->assertSame('paid', $trx->fresh()->status);
        $this->assertQueuedOncePerTarget($trx);
        $this->assertOnlyMidtransCalls();

        // Dijalankan lagi: transaksi sudah lunas, tidak ada baris tambahan.
        $this->artisan('transactions:reconcile', ['--execute' => true, '--yes' => true, '--delay-ms' => 0])->assertSuccessful();
        $this->assertSame(2, FmsOutbox::count());
    }

    public function test_pelunasan_manual_admin_menulis_baris_perlu_ditinjau_manual_payment(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        $course = $this->fmsCourse();
        $trx = $this->checkoutCourse($buyer, $course);

        Livewire::actingAs($admin)->test(TransactionManager::class)
            ->call('openStatusModal', $trx->id)
            ->set('newStatus', 'paid')
            ->set('statusNote', 'transfer bank langsung')
            ->call('updateStatus');

        $this->assertSame('paid', $trx->fresh()->status);
        $this->assertSame('manual', $trx->fresh()->payment_type);

        $rows = $this->saleRows($trx);
        $this->assertSame(['produksi', 'staging'], $rows->pluck('target')->sort()->values()->all());
        foreach ($rows as $row) {
            $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->status);
            $this->assertSame(FmsOutbox::REASON_MANUAL_PAYMENT, $row->alasan_kode);
            $this->assertNull($row->next_attempt_at, 'tidak dikirim');
            $this->assertSame($trx->code, $row->order_id, 'pelunasan manual: tidak ada order Midtrans, dipakai transactions.code');
            $this->assertNull($row->midtrans_transaction_id);
            $this->assertSame(150000, (int) $row->gross_amount);
        }

        $payload = $this->payloadOf($rows->first());
        $this->assertSame('manual', $payload['payment_method']);
        $this->assertNull($payload['midtrans_transaction_id']);
        $this->assertSame($course->fms_product_code, $payload['items'][0]['product_code'], 'payload tetap disusun supaya admin melihat apa yang akan dikirim');
    }

    public function test_saklar_kirim_mati_baris_tetap_terisi_dan_tidak_ada_permintaan_ke_fms(): void
    {
        config([
            'fms.sync_enabled' => false,
            'fms.connections.staging' => ['url' => 'https://fms-staging.contoh.test/api/integration/v1/lms-sales', 'key_id' => 'kid-palsu', 'secret' => 'rahasia-palsu'],
            'fms.connections.produksi' => ['url' => 'https://fms.contoh.test/api/integration/v1/lms-sales', 'key_id' => 'kid-palsu', 'secret' => 'rahasia-palsu'],
        ]);
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());

        $this->pay($trx->code, '150000.00')->assertOk();

        $this->assertQueuedOncePerTarget($trx);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'contoh.test'));
        $this->assertOnlyMidtransCalls();
    }

    public function test_hanya_target_yang_dikonfigurasi_mendapat_baris(): void
    {
        config(['fms.targets' => ['staging']]);
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());

        $this->pay($trx->code, '150000.00')->assertOk();

        $this->assertSame(['staging'], $this->saleRows($trx)->pluck('target')->all());
    }

    public function test_transaksi_legacy_berstatus_success_juga_ditangkap_saat_menjadi_lunas(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->pendingTransaction($buyer, $this->fmsCourse());

        // Data lama memakai 'success'; transisi pending -> success sama dengan pelunasan.
        $trx->update(['status' => 'success', 'payment_type' => 'qris', 'raw_response' => ['order_id' => $trx->code, 'gross_amount' => '150000.00', 'transaction_id' => 'mid-lama']]);

        $this->assertQueuedOncePerTarget($trx);
    }

    public function test_pembayaran_kode_lama_membaca_nominal_dari_buku_kode_bukan_dari_transaksi_yang_diperbarui(): void
    {
        $buyer = $this->makeUser('student');
        $this->fmsPromo();
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
        $oldCode = $trx->code;
        $newCode = $this->applyPromoTo($buyer, $oldCode);

        // Buku kode: kode lama Rp 150.000 tanpa promo, kode baru Rp 135.000.
        $this->assertSame(150000, (int) TransactionCode::where('code', $oldCode)->value('amount'));
        $this->assertSame(135000, (int) TransactionCode::where('code', $newCode)->value('amount'));

        $this->pay($oldCode, '150000.00')->assertOk();

        $this->assertSame(150000, (int) $this->saleRows($trx)->first()->gross_amount);
        $this->assertSame(150000, (int) $trx->fresh()->amount, 'transaksi mengikuti nominal kode yang dibayar');
    }

    public function test_pemanggilan_langsung_applyGatewayStatus_tanpa_order_id_memakai_kode_aktif(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());

        // Tanpa order_id di respons gateway (mis. alat bantu): kode aktif dianggap yang dibayar, id Midtrans tidak ada.
        app(CheckoutService::class)->applyGatewayStatus($trx, ['transaction_status' => 'settlement', 'gross_amount' => '150000.00', 'payment_type' => 'qris']);

        $rows = $this->assertQueuedOncePerTarget($trx);
        $this->assertSame($trx->code, $rows->first()->order_id);
        $this->assertNull($rows->first()->midtrans_transaction_id);
    }
}
