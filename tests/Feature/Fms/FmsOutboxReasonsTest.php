<?php

namespace Tests\Feature\Fms;

use App\Livewire\Admin\TransactionManager;
use App\Models\Enrollment;
use App\Models\FmsOutbox;
use App\Models\Transaction;
use App\Models\TransactionCode;
use App\Services\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Fms\Concerns\SimulatesMidtransPayments;
use Tests\TestCase;

/**
 * L-1 (D2/D5) dan L-5: alasan_kode baris perlu_ditinjau. NEEDS_REVIEW (D3), DUPLICATE_PAYMENT, MANUAL_PAYMENT, OVER_LIMIT,
 * PRODUCT_CODE_MISSING, ACCESS_PERIOD_MISSING (dan GROSS_AMOUNT_INVALID), prioritasnya bila lebih dari satu berlaku, dan
 * kenyataan bahwa pembeli TIDAK pernah ditolak (needs_review_at tidak diisi fitur ini).
 */
class FmsOutboxReasonsTest extends TestCase
{
    use RefreshDatabase;
    use SimulatesMidtransPayments;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpFmsPayments();
    }

    /** @return \Illuminate\Support\Collection<int, FmsOutbox> */
    private function assertHeld(Transaction $trx, string $code): \Illuminate\Support\Collection
    {
        $rows = $this->saleRows($trx);
        $this->assertSame(['produksi', 'staging'], $rows->pluck('target')->sort()->values()->all());

        foreach ($rows as $row) {
            $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->status);
            $this->assertSame($code, $row->alasan_kode);
            $this->assertNull($row->next_attempt_at, 'baris perlu_ditinjau tidak dijadwalkan untuk dikirim');
            $this->assertNotSame('', trim((string) $row->alasan_catatan));
        }

        return $rows;
    }

    // ------------------------------------------------------------------ NEEDS_REVIEW

    public function test_kuota_promo_terlampaui_memindahkan_baris_ke_perlu_ditinjau_needs_review(): void
    {
        $course = $this->fmsCourse();
        $promo = $this->fmsPromo();
        $promo->update(['max_uses' => 1]);

        // Pembeli X memasang lalu melepas promo (slot dibebaskan, token berdiskon tetap hidup); Y mengambil slot terakhir.
        $x = $this->makeUser('student');
        $y = $this->makeUser('student');
        $tx = $this->checkoutCourse($x, $course);
        $xb = $this->applyPromoTo($x, $tx->code);
        $this->actingAs($x)->postJson(route('promo.remove'), ['transaction_code' => $xb])->assertOk();
        $ty = $this->checkoutCourse($y, $course);
        $yb = $this->applyPromoTo($y, $ty->code);
        $this->pay($yb, '135000.00')->assertOk()->assertJson(['result' => 'paid']);
        $this->assertQueuedOncePerTarget($ty);

        // Token berdiskon X dibayar sesudah kuota habis: akses tetap diberikan (uang masuk), tetapi transaksi ditandai D3.
        $this->pay($xb, '135000.00')->assertOk()->assertJson(['result' => 'paid']);

        $this->assertNotNull($tx->fresh()->needs_review_at);
        $rows = $this->assertHeld($tx, FmsOutbox::REASON_NEEDS_REVIEW);
        $this->assertStringContainsString('Kuota promo', (string) $rows->first()->alasan_catatan, 'catatan D3 disalin');
        $this->assertStringNotContainsString($x->email, (string) $rows->first()->alasan_catatan);
        $this->assertSame(1, Enrollment::where('user_id', $x->id)->count(), 'pembeli tetap mendapat akses');
        $this->assertCount(0, $this->reviewRows($tx), 'belum terkirim: cukup memindahkan baris, tanpa entri tinjauan');
        $this->assertQueuedOncePerTarget($ty); // transaksi Y tidak terpengaruh
    }

    public function test_transaksi_yang_sudah_bertanda_perlu_tinjauan_lalu_dilunasi_admin_memakai_needs_review_dan_mencatat_manual(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
        $trx->markNeedsReview('Nominal tidak cocok, diputuskan admin.');

        Livewire::actingAs($admin)->test(TransactionManager::class)
            ->call('openStatusModal', $trx->id)->set('newStatus', 'paid')->set('statusNote', 'cek bank')->call('updateStatus');

        $this->assertSame('paid', $trx->fresh()->status);
        $rows = $this->assertHeld($trx, FmsOutbox::REASON_NEEDS_REVIEW);
        $this->assertStringContainsString('NEEDS_REVIEW', (string) $rows->first()->alasan_catatan);
        $this->assertStringContainsString('MANUAL_PAYMENT', (string) $rows->first()->alasan_catatan, 'semua alasan dicatat');
        $this->assertStringContainsString('Nominal tidak cocok', (string) $rows->first()->alasan_catatan);
    }

    public function test_duplicate_payment_berprioritas_di_atas_needs_review_dan_manual(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
        TransactionCode::create(['transaction_id' => $trx->id, 'code' => 'TRX-KODE-GANDA-UJI', 'amount' => 150000, 'discount_amount' => 0, 'settled_at' => now(), 'settled_outcome' => TransactionCode::OUTCOME_DUPLICATE]);
        $trx->markNeedsReview('Pembayaran ganda: kode TRX-KODE-GANDA-UJI juga lunas.');

        Livewire::actingAs($admin)->test(TransactionManager::class)
            ->call('openStatusModal', $trx->id)->set('newStatus', 'paid')->call('updateStatus');

        $rows = $this->assertHeld($trx, FmsOutbox::REASON_DUPLICATE_PAYMENT);
        foreach (['DUPLICATE_PAYMENT', 'NEEDS_REVIEW', 'MANUAL_PAYMENT'] as $reason) {
            $this->assertStringContainsString($reason, (string) $rows->first()->alasan_catatan);
        }
        $this->assertStringContainsString('TRX-KODE-GANDA-UJI', (string) $rows->first()->alasan_catatan);
    }

    // ------------------------------------------------------------------ OVER_LIMIT (L-5)

    public function test_nominal_di_atas_5_juta_tetap_berhasil_dibeli_dan_barisnya_over_limit(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->fmsCourse(['price' => 6000000]);
        $trx = $this->checkoutCourse($buyer, $course); // checkout TIDAK menolak
        $this->assertSame(6000000, (int) $trx->amount);

        $this->pay($trx->code, '6000000.00')->assertOk()->assertJson(['result' => 'paid']);

        $this->assertSame('paid', $trx->fresh()->status);
        $this->assertNull($trx->fresh()->needs_review_at, 'L-5: ditandai di outbox, BUKAN di transaksi');
        $this->assertSame(1, Enrollment::where('user_id', $buyer->id)->where('course_id', $course->id)->count());

        $rows = $this->assertHeld($trx, FmsOutbox::REASON_OVER_LIMIT);
        $this->assertSame(6000000, (int) $rows->first()->gross_amount);
        $this->assertSame(6000000, $this->payloadOf($rows->first())['gross_amount'], 'payload tetap disusun');
        $this->assertStringContainsString('6.000.000', (string) $rows->first()->alasan_catatan);
    }

    public function test_batas_tepat_5_juta_masih_sah_dan_satu_rupiah_di_atasnya_over_limit(): void
    {
        $buyer = $this->makeUser('student');
        $atLimit = $this->checkoutCourse($buyer, $this->fmsCourse(['price' => 5000000]));
        $this->pay($atLimit->code, '5000000.00')->assertOk();
        $this->assertQueuedOncePerTarget($atLimit);

        $over = $this->checkoutCourse($buyer, $this->fmsCourse(['price' => 5000001]));
        $this->pay($over->code, '5000001.00')->assertOk();
        $this->assertHeld($over, FmsOutbox::REASON_OVER_LIMIT);
    }

    public function test_batas_dapat_diatur_lewat_konfigurasi(): void
    {
        config(['fms.order_limit' => 100000]);
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());

        $this->pay($trx->code, '150000.00')->assertOk();

        $this->assertHeld($trx, FmsOutbox::REASON_OVER_LIMIT);
    }

    public function test_bundle_di_atas_5_juta_tetap_dibeli_dan_barisnya_over_limit(): void
    {
        $buyer = $this->makeUser('student');
        $bundle = $this->fmsBundle([$this->fmsCourse(), $this->fmsCourse()], 5500000);
        $trx = $this->checkoutBundle($buyer, $bundle);

        $this->pay($trx->code, '5500000.00')->assertOk()->assertJson(['result' => 'paid']);

        $this->assertNull($trx->fresh()->needs_review_at);
        $this->assertSame(2, Enrollment::where('user_id', $buyer->id)->count());
        $this->assertHeld($trx, FmsOutbox::REASON_OVER_LIMIT);
    }

    // ------------------------------------------------------------------ PRODUCT_CODE_MISSING

    public function test_kursus_tanpa_kode_produk_tetap_bisa_dibeli_dan_barisnya_product_code_missing(): void
    {
        foreach ([null, '', '   '] as $i => $empty) {
            $buyer = $this->makeUser('student');
            $course = $this->fmsCourse(['fms_product_code' => $empty]);
            $trx = $this->checkoutCourse($buyer, $course);

            $this->pay($trx->code, '150000.00')->assertOk()->assertJson(['result' => 'paid']);

            $rows = $this->assertHeld($trx, FmsOutbox::REASON_PRODUCT_CODE_MISSING);
            $this->assertStringContainsString('#'.$course->id, (string) $rows->first()->alasan_catatan);
            $this->assertNull($this->payloadOf($rows->first())['items'][0]['product_code']);
            $this->assertSame(1, Enrollment::where('user_id', $buyer->id)->count(), 'pembeli tetap mendapat akses');
            $this->assertNull($trx->fresh()->needs_review_at);
        }
    }

    public function test_bundle_dengan_satu_kursus_tanpa_kode_produk_ditahan(): void
    {
        $buyer = $this->makeUser('student');
        $withCode = $this->fmsCourse();
        $without = $this->fmsCourse(['fms_product_code' => null]);
        $trx = $this->checkoutBundle($buyer, $this->fmsBundle([$withCode, $without], 200000));

        $this->pay($trx->code, '200000.00')->assertOk();

        $rows = $this->assertHeld($trx, FmsOutbox::REASON_PRODUCT_CODE_MISSING);
        $this->assertStringContainsString('#'.$without->id, (string) $rows->first()->alasan_catatan);
        $this->assertStringNotContainsString('#'.$withCode->id.',', (string) $rows->first()->alasan_catatan);
    }

    // ------------------------------------------------------------------ ACCESS_PERIOD_MISSING

    public function test_kursus_tanpa_durasi_akses_barisnya_access_period_missing(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse(['access_duration_days' => null]));

        $this->pay($trx->code, '150000.00')->assertOk()->assertJson(['result' => 'paid']);

        $rows = $this->assertHeld($trx, FmsOutbox::REASON_ACCESS_PERIOD_MISSING);
        $item = $this->payloadOf($rows->first())['items'][0];
        $this->assertNull($item['access_start']);
        $this->assertNull($item['access_end']);
        $this->assertStringContainsString('DURASI_KOSONG', (string) $rows->first()->alasan_catatan);
        $this->assertNull(Enrollment::where('user_id', $buyer->id)->first()->expires_at, 'tanpa durasi: akses tanpa batas (perilaku E17)');
    }

    public function test_enrollment_lama_tanpa_batas_barisnya_access_period_missing(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->fmsCourse();
        $this->enroll($buyer, $course); // peserta dari web utama: tanpa batas (expires_at NULL)
        $trx = $this->pendingTransaction($buyer, $course);

        $this->pay($trx->code, '150000.00')->assertOk()->assertJson(['result' => 'paid']);

        $rows = $this->assertHeld($trx, FmsOutbox::REASON_ACCESS_PERIOD_MISSING);
        $this->assertStringContainsString('ENROLLMENT_TANPA_BATAS', (string) $rows->first()->alasan_catatan);
        $this->assertNull(Enrollment::where('user_id', $buyer->id)->first()->expires_at, 'pembelian tidak pernah memperpendek akses tanpa batas');
    }

    // ------------------------------------------------------------------ prioritas

    public function test_prioritas_product_code_missing_di_atas_over_limit_di_atas_access_period_missing(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->fmsCourse(['price' => 6000000, 'fms_product_code' => null, 'access_duration_days' => null]);
        $trx = $this->checkoutCourse($buyer, $course);

        $this->pay($trx->code, '6000000.00')->assertOk();

        $rows = $this->assertHeld($trx, FmsOutbox::REASON_PRODUCT_CODE_MISSING);
        foreach (['PRODUCT_CODE_MISSING', 'OVER_LIMIT', 'ACCESS_PERIOD_MISSING'] as $reason) {
            $this->assertStringContainsString($reason, (string) $rows->first()->alasan_catatan, 'semua alasan dicatat di catatan');
        }
        $this->assertLessThan(
            strpos((string) $rows->first()->alasan_catatan, 'OVER_LIMIT'),
            strpos((string) $rows->first()->alasan_catatan, 'PRODUCT_CODE_MISSING'),
            'catatan menyebut alasan berdasarkan prioritas'
        );
    }

    public function test_prioritas_over_limit_di_atas_access_period_missing(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse(['price' => 6000000, 'access_duration_days' => null]));

        $this->pay($trx->code, '6000000.00')->assertOk();

        $this->assertHeld($trx, FmsOutbox::REASON_OVER_LIMIT);
    }

    public function test_prioritas_manual_payment_di_atas_product_code_missing_dan_over_limit(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse(['price' => 6000000, 'fms_product_code' => null]));

        Livewire::actingAs($admin)->test(TransactionManager::class)
            ->call('openStatusModal', $trx->id)->set('newStatus', 'paid')->call('updateStatus');

        $rows = $this->assertHeld($trx, FmsOutbox::REASON_MANUAL_PAYMENT);
        foreach (['MANUAL_PAYMENT', 'PRODUCT_CODE_MISSING', 'OVER_LIMIT'] as $reason) {
            $this->assertStringContainsString($reason, (string) $rows->first()->alasan_catatan);
        }
    }

    // ------------------------------------------------------------------ nominal Midtrans

    public function test_nominal_midtrans_lebih_besar_dari_tagihan_ditahan_dengan_nominal_midtrans(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());

        // Midtrans melaporkan lebih dari yang ditagih (D3 hanya menolak yang KURANG): jangan dikirim sebagai penjualan sah.
        app(CheckoutService::class)->applyGatewayStatus($trx, ['order_id' => $trx->code, 'transaction_status' => 'settlement', 'gross_amount' => '200000.00', 'payment_type' => 'qris']);

        $rows = $this->assertHeld($trx, FmsOutbox::REASON_GROSS_AMOUNT_INVALID);
        $this->assertSame(200000, (int) $rows->first()->gross_amount, 'nominal yang dilaporkan Midtrans');
    }

    public function test_nominal_midtrans_tidak_ada_di_raw_response_ditahan(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());

        // applyGatewayStatus sendiri menolak jawaban tanpa nominal (dianggap kurang bayar), jadi keadaan ini hanya bisa datang dari
        // penulisan langsung (alat bantu, data lama): outbox tetap tidak boleh mengirimnya sebagai penjualan sah.
        $trx->update(['status' => 'paid', 'payment_type' => 'qris', 'raw_response' => ['order_id' => $trx->code, 'transaction_id' => 'mid-uji']]);

        $rows = $this->assertHeld($trx, FmsOutbox::REASON_GROSS_AMOUNT_INVALID);
        $this->assertSame(150000, (int) $rows->first()->gross_amount, 'cadangan: nominal yang ditagih transaksi');
    }
}
