<?php

namespace Tests\Feature\Fms;

use App\Models\Enrollment;
use App\Models\FmsOutbox;
use App\Support\BundleSplitter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Fms\Concerns\SimulatesMidtransPayments;
use Tests\TestCase;

/**
 * L-1 (D5) dan L-6: isi payload penjualan. Harga berpecahan (nominal Midtrans bulat, bukan transactions.amount mentah), bundle
 * dengan dan tanpa promo (jumlah net_amount = gross_amount, pembagian sama dengan item_details Midtrans), nilai negatif
 * (BUNDLE_SPLIT_INVALID), data perusahaan, dan voucher.
 */
class FmsSalePayloadTest extends TestCase
{
    use RefreshDatabase;
    use SimulatesMidtransPayments;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpFmsPayments();
    }

    /** @param  array<string, mixed>  $payload */
    private function assertNetSumsToGross(array $payload): void
    {
        $this->assertSame($payload['gross_amount'], array_sum(array_column($payload['items'], 'net_amount')), 'jumlah net_amount = gross_amount');
        foreach ($payload['items'] as $item) {
            $this->assertSame($item['list_price'] - $item['discount'], $item['net_amount']);
            $this->assertGreaterThanOrEqual(0, $item['list_price']);
            $this->assertGreaterThanOrEqual(0, $item['discount']);
        }
    }

    // ------------------------------------------------------------------ harga berpecahan (A4)

    public function test_harga_berpecahan_gross_amount_adalah_nominal_midtrans_bulat_bukan_amount_mentah(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse(['price' => 99999.50]));
        $this->assertSame('99999.50', $trx->fresh()->amount, 'prasyarat: transaksi menyimpan harga pecahan');
        $this->assertSame(99999, end($this->snapCalls)['transaction_details']['gross_amount'], 'Snap menagih rupiah bulat (terpotong)');

        $this->pay($trx->code, '99999.00')->assertOk()->assertJson(['result' => 'paid']);

        $rows = $this->assertQueuedOncePerTarget($trx);
        $payload = $this->payloadOf($rows->first());
        $this->assertSame(99999, $payload['gross_amount'], 'nominal yang ditagih Midtrans, bukan 99999,50');
        $this->assertSame(99999, (int) $rows->first()->gross_amount);
        $this->assertSame([99999, 0, 99999], [$payload['items'][0]['list_price'], $payload['items'][0]['discount'], $payload['items'][0]['net_amount']]);
        $this->assertSame('99999.50', $trx->fresh()->amount, 'transactions.amount tidak diubah');
        $this->assertNetSumsToGross($payload);
    }

    public function test_harga_berpecahan_dibayar_lewat_kode_lama_tetap_nominal_midtrans(): void
    {
        $buyer = $this->makeUser('student');
        $this->fmsPromo();
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse(['price' => 99999.50]));
        $oldCode = $trx->code;
        $this->applyPromoTo($buyer, $oldCode);

        $this->pay($oldCode, '99999.00')->assertOk()->assertJson(['result' => 'paid']);

        $rows = $this->assertQueuedOncePerTarget($trx);
        $this->assertSame(99999, $this->payloadOf($rows->first())['gross_amount']);
        $this->assertSame($oldCode, $this->payloadOf($rows->first())['order_id']);
    }

    // ------------------------------------------------------------------ bundle (A3)

    public function test_bundle_tanpa_promo_jumlah_net_sama_dengan_gross_dan_sama_dengan_item_details_midtrans(): void
    {
        $buyer = $this->makeUser('student');
        $courses = [$this->fmsCourse(), $this->fmsCourse(), $this->fmsCourse()];
        $trx = $this->checkoutBundle($buyer, $this->fmsBundle($courses, 100000));
        $itemDetails = $this->snapCalls[0]['item_details'];

        $this->pay($trx->code, '100000.00')->assertOk()->assertJson(['result' => 'paid']);

        $rows = $this->assertQueuedOncePerTarget($trx);
        $payload = $this->payloadOf($rows->first());
        $this->assertCount(3, $payload['items']);
        $this->assertSame(100000, $payload['gross_amount']);
        $this->assertNetSumsToGross($payload);

        // Pembagian SAMA dengan yang ditagih Midtrans (item_details): tidak memicu AMOUNT_MISMATCH di FMS.
        $this->assertSame(array_column($itemDetails, 'price'), array_column($payload['items'], 'list_price'));
        $this->assertSame(BundleSplitter::split(100000, 3), array_column($payload['items'], 'list_price'));
        $this->assertSame([33334, 33333, 33333], array_column($payload['items'], 'net_amount'), 'sisa pembulatan ke item pertama');
        $this->assertSame([0, 0, 0], array_column($payload['items'], 'discount'));
        foreach ($courses as $i => $course) {
            $this->assertSame($course->id, $payload['items'][$i]['lms_course_id'], 'urutan item = urutan item_details');
            $this->assertSame($course->fms_product_code, $payload['items'][$i]['product_code']);
        }
        $this->assertSame(3, Enrollment::where('user_id', $buyer->id)->count());
    }

    public function test_bundle_dengan_promo_membagi_potongan_dengan_cara_sama_dan_jumlah_net_sama_dengan_gross(): void
    {
        $buyer = $this->makeUser('student');
        $this->fmsPromo();
        $trx = $this->checkoutBundle($buyer, $this->fmsBundle([$this->fmsCourse(), $this->fmsCourse(), $this->fmsCourse()], 100000));
        $newCode = $this->applyPromoTo($buyer, $trx->code);

        $this->pay($newCode, '90000.00')->assertOk()->assertJson(['result' => 'paid']);

        $payload = $this->payloadOf($this->assertQueuedOncePerTarget($trx)->first());
        $this->assertSame(90000, $payload['gross_amount']);
        $this->assertSame('HEMAT10', $payload['voucher_code']);
        $this->assertSame([33334, 33333, 33333], array_column($payload['items'], 'list_price'), 'harga bundle bulat dibagi');
        $this->assertSame([3334, 3333, 3333], array_column($payload['items'], 'discount'), 'potongan dibagi dengan cara yang sama');
        $this->assertSame([30000, 30000, 30000], array_column($payload['items'], 'net_amount'));
        $this->assertNetSumsToGross($payload);
    }

    public function test_bundle_dibayar_lewat_kode_lama_tanpa_promo_memakai_harga_penuh(): void
    {
        $buyer = $this->makeUser('student');
        $this->fmsPromo();
        $trx = $this->checkoutBundle($buyer, $this->fmsBundle([$this->fmsCourse(), $this->fmsCourse()], 100000));
        $oldCode = $trx->code;
        $this->applyPromoTo($buyer, $oldCode);

        $this->pay($oldCode, '100000.00')->assertOk()->assertJson(['result' => 'paid']);

        $payload = $this->payloadOf($this->assertQueuedOncePerTarget($trx)->first());
        $this->assertSame($oldCode, $payload['order_id']);
        $this->assertSame(100000, $payload['gross_amount']);
        $this->assertSame([50000, 50000], array_column($payload['items'], 'net_amount'));
        $this->assertSame([0, 0], array_column($payload['items'], 'discount'));
        $this->assertNull($payload['voucher_code']);
    }

    public function test_bundle_berharga_pecahan_dibagi_dari_nilai_mentah_seperti_item_details(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutBundle($buyer, $this->fmsBundle([$this->fmsCourse(), $this->fmsCourse()], 99999.50));
        $itemDetails = $this->snapCalls[0]['item_details'];
        $this->assertSame(99999, array_sum(array_column($itemDetails, 'price')));

        $this->pay($trx->code, '99999.00')->assertOk()->assertJson(['result' => 'paid']);

        $rows = $this->assertQueuedOncePerTarget($trx);
        $payload = $this->payloadOf($rows->first());
        $this->assertSame(99999, $payload['gross_amount']);
        $this->assertSame(array_column($itemDetails, 'price'), array_column($payload['items'], 'list_price'));
        $this->assertSame([49999, 50000], array_column($payload['items'], 'net_amount'));
        $this->assertNetSumsToGross($payload);
    }

    public function test_bundle_dengan_satu_kursus_n_sama_dengan_1_adalah_satu_item_utuh(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutBundle($buyer, $this->fmsBundle([$this->fmsCourse()], 77777));

        $this->pay($trx->code, '77777.00')->assertOk();

        $payload = $this->payloadOf($this->assertQueuedOncePerTarget($trx)->first());
        $this->assertCount(1, $payload['items']);
        $this->assertSame([77777, 0, 77777], [$payload['items'][0]['list_price'], $payload['items'][0]['discount'], $payload['items'][0]['net_amount']]);
    }

    public function test_pembagian_yang_menghasilkan_nilai_negatif_menahan_baris_bundle_split_invalid(): void
    {
        $buyer = $this->makeUser('student');
        $bundle = $this->fmsBundle([$this->fmsCourse(), $this->fmsCourse(), $this->fmsCourse()], 101);
        // Potongan hampir sama dengan harga bundle: sisa pembulatan list dan potongan jatuh di item yang berbeda.
        $trx = $this->pendingTransaction($buyer, null, ['bundle_id' => $bundle->id, 'original_amount' => 101, 'amount' => 1, 'discount_amount' => 100]);

        $this->pay($trx->code, '1.00')->assertOk()->assertJson(['result' => 'paid']);

        $rows = $this->saleRows($trx);
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->status);
            $this->assertSame(FmsOutbox::REASON_BUNDLE_SPLIT_INVALID, $row->alasan_kode);
        }
        $payload = $this->payloadOf($rows->first());
        $this->assertSame([-1, 1, 1], array_column($payload['items'], 'net_amount'));
        $this->assertSame(1, array_sum(array_column($payload['items'], 'net_amount')), 'jumlah tetap = gross_amount');
    }

    // ------------------------------------------------------------------ pembeli, perusahaan, voucher

    public function test_pembeli_individu_company_null_dan_perusahaan_diisi_apa_adanya(): void
    {
        $buyer = $this->makeUser('student');
        $individual = $this->checkoutCourse($buyer, $this->fmsCourse());
        $this->pay($individual->code, '150000.00')->assertOk();
        $this->assertNull($this->payloadOf($this->saleRows($individual)->first())['company']);

        $company = $this->checkoutCourse($buyer, $this->fmsCourse());
        $company->update(['invoice_requested' => true, 'company_name' => 'PT Contoh Palsu', 'company_npwp' => '012345678901234', 'company_address' => 'Jl. Uji 1']);
        $this->pay($company->code, '150000.00')->assertOk();

        $payload = $this->payloadOf($this->saleRows($company)->first());
        $this->assertSame(['is_company_paid' => true, 'name' => 'PT Contoh Palsu', 'npwp' => '012345678901234'], $payload['company']);
        $this->assertArrayNotHasKey('company_address', $payload['company']);
    }

    public function test_urutan_kunci_payload_mengikuti_contoh_kontrak(): void
    {
        $trx = $this->checkoutCourse($this->makeUser('student'), $this->fmsCourse());
        $this->pay($trx->code, '150000.00')->assertOk();

        $payload = $this->payloadOf($this->saleRows($trx)->first());

        $this->assertSame(
            ['event', 'source', 'lms_transaction_id', 'order_id', 'midtrans_transaction_id', 'paid_at', 'payment_method', 'gross_amount', 'voucher_code', 'buyer', 'company', 'items'],
            array_keys($payload)
        );
        $this->assertSame(
            ['product_code', 'lms_course_id', 'title', 'list_price', 'discount', 'net_amount', 'access_start', 'access_end'],
            array_keys($payload['items'][0])
        );
        $this->assertIsInt($payload['lms_transaction_id']);
        $this->assertIsInt($payload['gross_amount']);
    }

    public function test_judul_dengan_karakter_khusus_dibekukan_sebagai_utf8_tanpa_escape(): void
    {
        $course = $this->fmsCourse(['title' => 'Pelatihan "Trainer" — Level 4 / Ékspert']);
        $trx = $this->checkoutCourse($this->makeUser('student'), $course);
        $this->pay($trx->code, '150000.00')->assertOk();

        $row = $this->saleRows($trx)->first();

        $this->assertStringContainsString('Pelatihan \"Trainer\" — Level 4 / Ékspert', $row->payload_json);
        $this->assertSame('Pelatihan "Trainer" — Level 4 / Ékspert', $this->payloadOf($row)['items'][0]['title']);
    }

    public function test_payload_tidak_berubah_walau_data_sumber_diubah_sesudahnya(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->fmsCourse(['title' => 'Judul Awal']);
        $trx = $this->checkoutCourse($buyer, $course);
        $this->pay($trx->code, '150000.00')->assertOk();
        $row = $this->saleRows($trx)->first();
        $frozen = $row->payload_json;

        $course->update(['title' => 'Judul Baru', 'fms_product_code' => 'EL-BARU-L9']);
        $buyer->update(['name' => 'Nama Baru', 'email' => 'baru@contoh.test']);

        $this->assertSame($frozen, $row->fresh()->payload_json, 'isi payload dibekukan saat baris dibuat');
        $this->assertSame(hash('sha256', $frozen), $row->fresh()->payload_sha256);
    }

    public function test_payload_tidak_memuat_data_perusahaan_di_catatan_alasan_dan_log(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse(['price' => 6000000]));
        $trx->update(['invoice_requested' => true, 'company_name' => 'PT Rahasia Palsu', 'company_npwp' => '998877665544332']);

        $this->pay($trx->code, '6000000.00')->assertOk();

        $row = $this->saleRows($trx)->first();
        $this->assertSame(FmsOutbox::REASON_OVER_LIMIT, $row->alasan_kode);
        foreach ([$buyer->email, $buyer->name, 'PT Rahasia Palsu', '998877665544332'] as $secret) {
            $this->assertStringNotContainsString($secret, (string) $row->alasan_catatan);
            $this->assertStringNotContainsString($secret, (string) $row->last_error);
        }
    }
}
