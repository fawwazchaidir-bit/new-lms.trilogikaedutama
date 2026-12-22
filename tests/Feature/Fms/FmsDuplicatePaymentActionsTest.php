<?php

namespace Tests\Feature\Fms;

use App\Models\FmsOutbox;
use App\Models\FmsTindakanAdmin;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Fms\FmsOutboxActions;
use App\Services\Fms\FmsOutboxSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7Schema;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-7 (skenario 7 instruksi 01, "pembayaran ganda"): yang dilepas adalah pembayaran PERTAMA; uang kedua tidak pernah menjadi
 * kwitansi. Lapis pengaman: tidak ada baris 'sale' kedua; isi baris = pembayaran pertama; entri 'review' hanya bisa ditutup;
 * penjaga pembayaran_kedua; penjaga identitas (order_id, nominal, id Midtrans) saat payload dibangun ulang.
 */
class FmsDuplicatePaymentActionsTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use EnsuresFmsL7Schema;
    use FakesFmsServer;
    use RefreshDatabase;

    private const NOTE = 'Pembayaran pertama sah; uang kedua direfund finance.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureFmsL7Schema();
        Carbon::setTestNow(Carbon::parse('2027-01-13 03:00:00', 'UTC'));
        $this->setUpFms();
        $this->fakeStatefulFms();
        $this->fmsPromo();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** @return array{0: User, 1: Transaction, 2: string, 3: string} pembeli, transaksi, kode lama (Rp 150.000), kode aktif berpromo (Rp 135.000) */
    private function twoCodes(): array
    {
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
        $oldCode = $trx->code;
        $newCode = $this->applyPromoTo($buyer, $oldCode);

        return [$buyer, $trx, $oldCode, $newCode];
    }

    private function perform(string $action, FmsOutbox $row, ?User $actor = null): \App\Services\Fms\ActionResult
    {
        return app(FmsOutboxActions::class)->perform($action, $row->id, $actor ?? $this->adminUser(), self::NOTE);
    }

    /** Skenario A: kode berpromo (Rp 135.000) dibayar lebih dulu, lalu kode lama (Rp 150.000) dibayar sebelum ada yang terkirim. */
    private function duplicateBeforeSend(): array
    {
        [$buyer, $trx, $oldCode, $newCode] = $this->twoCodes();
        $this->pay($newCode, '135000.00')->assertOk()->assertJson(['result' => 'paid']);
        $this->pay($oldCode, '150000.00')->assertOk()->assertJson(['result' => 'duplicate_payment']);

        return [$buyer, $trx, $oldCode, $newCode];
    }

    // ------------------------------------------------------------------------------------------- A: sebelum terkirim

    public function test_a_yang_dilepas_pembayaran_pertama_dan_uang_kedua_tidak_pernah_menjadi_kwitansi(): void
    {
        [, $trx, $oldCode, $newCode] = $this->duplicateBeforeSend();
        $staging = $this->saleRow($trx, 'staging');
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $staging->status);
        $this->assertSame(FmsOutbox::REASON_DUPLICATE_PAYMENT, $staging->alasan_kode);
        $this->assertSame($newCode, $staging->order_id, 'baris menyangkut pembayaran PERTAMA');
        $this->assertSame(135000, (int) $staging->gross_amount);
        $this->assertCount(0, $this->reviewRows($trx), 'belum terkirim: belum ada entri tinjauan');

        $released = $this->perform(FmsTindakanAdmin::AKSI_LEPAS, $staging);

        $this->assertTrue($released->ok, $released->message);
        $this->assertContains('DUPLICATE_PAYMENT', explode(',', (string) $staging->fresh()->alasan_disetujui));

        // Uang kedua kini punya entri tinjauan internal supaya refund-nya tidak terlupa.
        $reviews = $this->reviewRows($trx);
        $this->assertCount(1, $reviews);
        $this->assertSame('dup:'.$oldCode, $reviews->first()->dedupe_key);
        $this->assertSame($oldCode, $reviews->first()->order_id);
        $this->assertSame(150000, (int) $reviews->first()->gross_amount);
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $reviews->first()->status);

        $this->enableFmsSync();
        app(FmsOutboxSender::class)->run();

        // Semua permintaan ke FMS membawa pembayaran pertama dan TIDAK PERNAH yang kedua.
        $this->assertCount(1, $this->fmsRequests, 'hanya baris staging yang dilepas');
        foreach ($this->fmsRequests as $entry) {
            $body = json_decode($entry['request']->body(), true);
            $this->assertSame($newCode, $body['order_id']);
            $this->assertSame(135000, $body['gross_amount']);
            $this->assertStringNotContainsString($oldCode, $entry['request']->body());
            // list_price 150000 sah (harga sebelum promo); yang tidak boleh ada adalah nominal uang kedua sebagai yang dibayar.
            $this->assertStringNotContainsString('"gross_amount":150000', $entry['request']->body());
            $this->assertSame(135000, array_sum(array_column($body['items'], 'net_amount')));
            $this->assertSame('lms-tx:'.$trx->id, $this->headerOf($entry['request'], 'Idempotency-Key'));
        }

        $this->assertSame(FmsOutbox::STATUS_SENT, $staging->fresh()->status);
        $this->assertSame(1, $this->fmsReceiptCount('staging'), 'tepat satu kwitansi, untuk pembayaran pertama');
        $this->assertSame(0, $this->fmsReceiptCount('produksi'), 'baris produksi belum dilepas');
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $this->reviewRows($trx)->first()->status, 'uang kedua tetap tidak pernah dikirim');
        $this->assertNull($this->reviewRows($trx)->first()->receipt_number);
    }

    public function test_a_melepas_kedua_target_menghasilkan_satu_entri_tinjauan_dan_satu_kwitansi_per_target(): void
    {
        [, $trx, $oldCode] = $this->duplicateBeforeSend();

        foreach (['staging', 'produksi'] as $target) {
            $this->assertTrue($this->perform(FmsTindakanAdmin::AKSI_LEPAS, $this->saleRow($trx, $target))->ok);
        }
        $this->enableFmsSync();
        app(FmsOutboxSender::class)->run();

        $this->assertCount(1, $this->reviewRows($trx), 'entri uang kedua satu (target *), tidak ganda');
        $this->assertSame('dup:'.$oldCode, $this->reviewRows($trx)->first()->dedupe_key);
        $this->assertSame(1, $this->fmsReceiptCount('staging'));
        $this->assertSame(1, $this->fmsReceiptCount('produksi'));
        $this->assertCount(2, $this->fmsRequests);
        $this->assertSame(2, FmsOutbox::where('transaction_id', $trx->id)->where('kind', FmsOutbox::KIND_SALE)->count(), 'tidak ada baris sale ketiga');
    }

    public function test_a_pembayaran_kedua_yang_diulang_sesudah_lepas_menahan_lagi_dan_tidak_pernah_terkirim_otomatis(): void
    {
        [, $trx, $oldCode] = $this->duplicateBeforeSend();
        $this->assertTrue($this->perform(FmsTindakanAdmin::AKSI_LEPAS, $this->saleRow($trx, 'staging'))->ok);

        // Webhook kode lama datang lagi: penandaan D3 yang sama tidak menggandakan apa pun.
        $this->webhookFor($oldCode, '150000.00')->assertOk();

        $this->assertCount(1, $this->reviewRows($trx));
        $this->assertSame(2, FmsOutbox::where('transaction_id', $trx->id)->where('kind', FmsOutbox::KIND_SALE)->count());
    }

    // ----------------------------------------------------------------------------------------------- B: sesudah terkirim

    public function test_b_entri_tinjauan_uang_kedua_hanya_bisa_ditutup_dan_baris_terkirim_tidak_punya_tindakan(): void
    {
        [, $trx, $oldCode, $newCode] = $this->twoCodes();
        $this->pay($newCode, '135000.00')->assertOk();
        $this->enableFmsSync();
        app(FmsOutboxSender::class)->run();
        $this->pay($oldCode, '150000.00')->assertOk()->assertJson(['result' => 'duplicate_payment']);

        $entry = $this->reviewRows($trx)->first();
        $this->assertNotNull($entry);
        $before = (array) DB::table('fms_outbox')->find($entry->id);

        foreach ([FmsTindakanAdmin::AKSI_LEPAS, FmsTindakanAdmin::AKSI_KIRIM_ULANG, FmsTindakanAdmin::AKSI_COBA_LAGI] as $action) {
            $result = $this->perform($action, $entry);
            $this->assertFalse($result->ok, $action);
            $this->assertSame('jenis_tidak_sah', $result->code, $action);
        }
        $this->assertSame($before, (array) DB::table('fms_outbox')->find($entry->id), 'entri tidak berubah');
        $this->assertCount(0, FmsTindakanAdmin::all(), 'tanpa riwayat untuk penolakan');

        foreach ($this->saleRows($trx) as $sale) {
            foreach (FmsTindakanAdmin::AKSI as $action) {
                $this->assertSame('status_tidak_sah', $this->perform($action, $sale)->code, "{$action} pada baris terkirim");
            }
        }

        $this->assertTrue($this->perform(FmsTindakanAdmin::AKSI_TUTUP, $entry)->ok, 'finance menutup entri sesudah refund');
        $this->assertSame(FmsOutbox::STATUS_CLOSED, $entry->fresh()->status);
        $this->assertSame(2, $this->fmsReceiptCount('staging') + $this->fmsReceiptCount('produksi'), 'dua kwitansi: satu per target, tidak ada untuk uang kedua');
    }

    // ---------------------------------------------------------------------------------------- C: penjaga pembayaran_kedua

    public function test_c_baris_yang_order_id_nya_kode_duplikat_ditolak_untuk_lepas_dan_kirim_ulang(): void
    {
        [, $trx, $oldCode] = $this->duplicateBeforeSend();
        $row = $this->saleRow($trx, 'staging');

        // Baris yang entah bagaimana menyangkut uang KEDUA (kode lama yang ditandai D3 sebagai duplikat).
        $row->forceFill(['order_id' => $oldCode])->save();
        $before = (array) DB::table('fms_outbox')->find($row->id);

        $lepas = $this->perform(FmsTindakanAdmin::AKSI_LEPAS, $row);
        $this->assertSame('pembayaran_kedua', $lepas->code);

        $row->forceFill(['alasan_kode' => 'PERIOD_CLOSED', 'attempts' => 1])->save();
        $before = (array) DB::table('fms_outbox')->find($row->id);
        $kirimUlang = $this->perform(FmsTindakanAdmin::AKSI_KIRIM_ULANG, $row);

        $this->assertSame('pembayaran_kedua', $kirimUlang->code);
        $this->assertSame($before, (array) DB::table('fms_outbox')->find($row->id), 'tanpa efek samping');
        $this->assertSame(0, (int) $row->fresh()->percobaan_manual);
        $this->assertCount(0, FmsTindakanAdmin::all());
    }

    // ------------------------------------------------------------------------------------------ D: penjaga identitas

    public function test_d_kirim_ulang_ditolak_bila_data_pembayaran_berubah_menjadi_pembayaran_lain(): void
    {
        $trx = $this->queueSale();
        $this->fmsRejectReason = 'PERIOD_CLOSED';
        $this->enableFmsSync();
        app(FmsOutboxSender::class)->run();
        $row = $this->saleRow($trx, 'staging');
        $this->assertSame('PERIOD_CLOSED', $row->alasan_kode);
        $before = (array) DB::table('fms_outbox')->find($row->id);

        // raw_response berubah paksa seolah-olah memuat pembayaran lain (kode dan nominal berbeda).
        $raw = $trx->fresh()->raw_response;
        $raw['order_id'] = 'TRX-PEMBAYARAN-LAIN';
        $raw['gross_amount'] = '175000.00';
        DB::table('transactions')->where('id', $trx->id)->update(['raw_response' => json_encode($raw)]);

        $result = $this->perform(FmsTindakanAdmin::AKSI_KIRIM_ULANG, $row);

        $this->assertFalse($result->ok);
        $this->assertSame('identitas_berubah', $result->code);
        $this->assertSame($before, (array) DB::table('fms_outbox')->find($row->id), 'baris dan percobaan_manual tidak berubah');
        $this->assertCount(0, FmsTindakanAdmin::all());
    }

    public function test_d_hanya_id_midtrans_yang_berubah_juga_ditolak(): void
    {
        $trx = $this->queueSale();
        $this->fmsRejectReason = 'PERIOD_CLOSED';
        $this->enableFmsSync();
        app(FmsOutboxSender::class)->run();
        $row = $this->saleRow($trx, 'staging');

        $raw = $trx->fresh()->raw_response;
        $raw['transaction_id'] = 'mid-pembayaran-kedua';
        DB::table('transactions')->where('id', $trx->id)->update(['raw_response' => json_encode($raw)]);

        $this->assertSame('identitas_berubah', $this->perform(FmsTindakanAdmin::AKSI_KIRIM_ULANG, $row)->code);
        $this->assertSame(0, (int) $row->fresh()->percobaan_manual);
    }

    public function test_d_lepas_dengan_payload_belum_lengkap_juga_menjaga_identitas(): void
    {
        $trx = $this->queueSale('150000.00', ['fms_product_code' => null]);
        $row = $this->saleRow($trx, 'staging');
        $this->assertSame(FmsOutbox::REASON_PRODUCT_CODE_MISSING, $row->alasan_kode);
        $trx->fresh()->course->update(['fms_product_code' => 'EL-ISI']);

        $raw = $trx->fresh()->raw_response;
        $raw['gross_amount'] = '140000.00';
        DB::table('transactions')->where('id', $trx->id)->update(['raw_response' => json_encode($raw)]);

        $this->assertSame('identitas_berubah', $this->perform(FmsTindakanAdmin::AKSI_LEPAS, $row)->code);
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->fresh()->status);
    }

    public function test_hanya_transaksi_pertama_yang_pernah_menjadi_kwitansi_tidak_ada_baris_sale_ketiga(): void
    {
        [, $trx, $oldCode, $newCode] = $this->twoCodes();
        $this->pay($newCode, '135000.00')->assertOk();
        $this->pay($oldCode, '150000.00')->assertOk();
        foreach (['staging', 'produksi'] as $target) {
            $this->perform(FmsTindakanAdmin::AKSI_LEPAS, $this->saleRow($trx, $target));
        }
        $this->enableFmsSync();
        app(FmsOutboxSender::class)->run();
        // Pembayaran-pembayaran berulang sesudah semuanya terkirim.
        $this->pay($oldCode, '150000.00')->assertOk();
        $this->pay($newCode, '135000.00')->assertOk();
        app(FmsOutboxSender::class)->run();

        $this->assertSame(2, $this->fmsReceiptCount('staging') + $this->fmsReceiptCount('produksi'));
        foreach ($this->fmsRequests as $entry) {
            $this->assertStringNotContainsString($oldCode, $entry['request']->body());
        }
        $this->assertSame(2, FmsOutbox::where('transaction_id', $trx->id)->where('kind', FmsOutbox::KIND_SALE)->count());
    }
}
