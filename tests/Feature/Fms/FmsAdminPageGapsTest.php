<?php

namespace Tests\Feature\Fms;

use App\Livewire\Admin\FmsOutbox as FmsOutboxPage;
use App\Livewire\Payment\Show as PaymentShow;
use App\Models\FmsOutbox;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-1 (D9) dan L-4: celah tes halaman admin outbox dan layar gratis yang ditemukan audit (F09, F10, F11).
 */
class FmsAdminPageGapsTest extends TestCase
{
    use FakesFmsServer;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2027-01-13 03:00:00', 'UTC'));
        $this->setUpFms();
        $this->fakeFms();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        // WithPagination mengganti tampilan paginasi bawaan secara statis; kembalikan supaya tes lain tidak bergantung urutan.
        Paginator::defaultView('pagination::tailwind');
        Paginator::defaultSimpleView('pagination::simple-tailwind');

        parent::tearDown();
    }

    // ------------------------------------------------------------------ F09: filter alasan dari FMS

    public function test_filter_alasan_menampilkan_alasan_penolakan_fms_dan_tanpa_kwitansi(): void
    {
        $closed = $this->queueSale();
        $noReceipt = $this->queueSale();
        $plain = $this->queueSale();
        FmsOutbox::where('transaction_id', $closed->id)->where('target', 'staging')->update(['status' => FmsOutbox::STATUS_NEEDS_REVIEW, 'alasan_kode' => 'PERIOD_CLOSED']);
        FmsOutbox::where('transaction_id', $noReceipt->id)->where('target', 'staging')->update(['status' => FmsOutbox::STATUS_NEEDS_REVIEW, 'alasan_kode' => FmsOutbox::REASON_FMS_NO_RECEIPT]);

        foreach (['PERIOD_CLOSED' => $closed, FmsOutbox::REASON_FMS_NO_RECEIPT => $noReceipt] as $reason => $trx) {
            $html = Livewire::actingAs($this->makeUser('admin'))->test(FmsOutboxPage::class)->set('reasonFilter', $reason)->html();

            $this->assertStringContainsString('<option value="'.$reason.'">', $html, 'alasan dari FMS ada di pilihan filter');
            $this->assertSame(1, substr_count($html, 'data-row '), 'hanya baris dengan alasan itu: '.$reason);
            $this->assertStringContainsString($trx->code, $html);
            $this->assertStringNotContainsString($plain->code, $html);
        }
    }

    // ------------------------------------------------------------------ F10: semua kolom di-escape

    public function test_target_kode_transaksi_dan_alasan_kode_di_escape(): void
    {
        $trx = $this->queueSale();
        FmsOutbox::where('transaction_id', $trx->id)->where('target', 'staging')->update([
            'target' => '<b id="x1">t</b>',
            'alasan_kode' => '<i id="x2">k</i>',
            'status' => FmsOutbox::STATUS_NEEDS_REVIEW,
        ]);
        Transaction::whereKey($trx->id)->update(['code' => '<u id="x3">c</u>']);

        $html = Livewire::actingAs($this->makeUser('admin'))->test(FmsOutboxPage::class)->html();

        foreach (['x1', 'x2', 'x3'] as $id) {
            $this->assertStringNotContainsString('id="'.$id.'"', $html, 'teks mentah tidak boleh menjadi markup: '.$id);
        }
        $this->assertStringContainsString('&lt;u id=&quot;x3&quot;&gt;c&lt;/u&gt;', $html);
        $this->assertStringContainsString('&lt;i id=&quot;x2&quot;&gt;k&lt;/i&gt;', $html);
    }

    // ------------------------------------------------------------------ F11: layar gratis memuat aturan masa akses

    public function test_layar_gratis_memuat_aturan_masa_akses_di_ringkasan_dan_di_syarat_pembelian(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->fmsCourse(['access_duration_days' => 365]);
        $trx = $this->pendingTransaction($buyer, $course, ['amount' => 0, 'original_amount' => 0, 'discount_amount' => 0]);

        $html = Livewire::actingAs($buyer)->test(PaymentShow::class, ['transaction' => $trx])->html();

        $this->assertStringContainsString('Transaksi ini gratis', $html, 'prasyarat: cabang transaksi gratis');
        $this->assertStringContainsString('data-ack-block', $html);
        $this->assertStringContainsString('wire:model="ack"', $html);
        $this->assertSame(2, substr_count($html, 'data-access-rule'), 'ringkasan pesanan dan di bawah pernyataan e-learning');
        $this->assertSame(2, substr_count($html, 'Akses 12 bulan sejak pembelian.'));
    }

    public function test_layar_gratis_tanpa_durasi_tidak_memuat_aturan(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->fmsCourse(['access_duration_days' => null]);
        $trx = $this->pendingTransaction($buyer, $course, ['amount' => 0, 'original_amount' => 0, 'discount_amount' => 0]);

        $html = Livewire::actingAs($buyer)->test(PaymentShow::class, ['transaction' => $trx])->html();

        $this->assertStringContainsString('Transaksi ini gratis', $html);
        $this->assertStringNotContainsString('data-access-rule', $html);
    }
}
