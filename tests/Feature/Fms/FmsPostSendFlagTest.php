<?php

namespace Tests\Feature\Fms;

use App\Models\FmsOutbox;
use App\Models\FmsTindakanAdmin;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Fms\FmsOutboxActions;
use App\Services\Fms\FmsOutboxSender;
use App\Services\Fms\FmsOutboxWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7Schema;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-7 (butir c, skenario 14 instruksi 01): tanda D3 yang jatuh SESUDAH baris 'terkirim'. Baris tidak berubah statusnya (kwitansi
 * sudah ada), tetapi ditandai (ditandai_setelah_kirim_at beserta catatan tanpa data pribadi) supaya finance melihat ada uang masuk
 * tanpa kwitansi. Entri tinjauan L-6 tetap dibuat persis seperti sebelumnya; tanda baru melengkapinya.
 */
class FmsPostSendFlagTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use EnsuresFmsL7Schema;
    use FakesFmsServer;
    use RefreshDatabase;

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

    /** Pelunasan pertama lewat kode berpromo, lalu kedua baris terkirim lewat pengirim sungguhan. */
    private function paidAndSent(): array
    {
        [$buyer, $trx, $oldCode, $newCode] = $this->twoCodes();
        $this->pay($newCode, '135000.00')->assertOk()->assertJson(['result' => 'paid']);
        $this->enableFmsSync();
        app(FmsOutboxSender::class)->run();
        $this->assertSame([FmsOutbox::STATUS_SENT, FmsOutbox::STATUS_SENT], $this->saleRows($trx)->pluck('status')->all());

        return [$buyer, $trx, $oldCode, $newCode];
    }

    private const WATCHED = ['id', 'status', 'receipt_number', 'payload_sha256', 'payload_json', 'sent_at', 'order_id', 'alasan_kode', 'attempts', 'percobaan_manual'];

    private function essence(FmsOutbox $row): array
    {
        return collect($row->fresh()->getAttributes())->only(self::WATCHED)->all();
    }

    // ------------------------------------------------------------------------------------------------------ skenario 14

    public function test_pembayaran_ganda_sesudah_terkirim_menandai_baris_tanpa_mengubah_status_dan_kwitansinya(): void
    {
        [, $trx, $oldCode] = $this->paidAndSent();
        $before = $this->saleRows($trx)->map(fn (FmsOutbox $row) => $this->essence($row))->all();
        Carbon::setTestNow(Carbon::parse('2027-01-13 05:30:00', 'UTC'));

        $this->pay($oldCode, '150000.00')->assertOk()->assertJson(['result' => 'duplicate_payment']);

        $sales = $this->saleRows($trx);
        $this->assertSame($before, $sales->map(fn (FmsOutbox $row) => $this->essence($row))->all(), 'status, kwitansi, payload, sent_at tidak berubah');
        foreach ($sales as $row) {
            $this->assertSame(FmsOutbox::STATUS_SENT, $row->status);
            $this->assertNotNull($row->ditandai_setelah_kirim_at, 'ditandai sesudah terkirim');
            $this->assertSame('2027-01-13 05:30:00', $row->ditandai_setelah_kirim_at->utc()->format('Y-m-d H:i:s'));
            $this->assertStringContainsString('DUPLICATE_PAYMENT', (string) $row->ditandai_setelah_kirim_catatan);
            $this->assertStringContainsString($oldCode, (string) $row->ditandai_setelah_kirim_catatan);
            $this->assertStringContainsString('150.000', (string) $row->ditandai_setelah_kirim_catatan);
        }

        // Entri tinjauan L-6 tetap dibuat (tanda baru melengkapi, bukan menggantikan).
        $reviews = $this->reviewRows($trx);
        $this->assertCount(1, $reviews);
        $this->assertSame('dup:'.$oldCode, $reviews->first()->dedupe_key);
    }

    public function test_tanda_kedua_mempertahankan_waktu_pertama_dan_menambah_catatan_tanpa_menggandakan(): void
    {
        [, $trx, $oldCode] = $this->paidAndSent();
        Carbon::setTestNow(Carbon::parse('2027-01-13 05:30:00', 'UTC'));
        $this->pay($oldCode, '150000.00')->assertOk();
        $firstNote = $this->saleRow($trx, 'staging')->ditandai_setelah_kirim_catatan;

        Carbon::setTestNow(Carbon::parse('2027-01-14 08:00:00', 'UTC'));
        Transaction::find($trx->id)->markNeedsReview('Nominal pembayaran tidak sesuai tagihan.');

        $row = $this->saleRow($trx, 'staging');
        $this->assertSame('2027-01-13 05:30:00', $row->ditandai_setelah_kirim_at->utc()->format('Y-m-d H:i:s'), 'waktu tanda PERTAMA dipertahankan');
        $this->assertStringStartsWith((string) $firstNote, (string) $row->ditandai_setelah_kirim_catatan);
        $this->assertStringContainsString('NEEDS_REVIEW: ', (string) $row->ditandai_setelah_kirim_catatan);
        $this->assertStringContainsString('Nominal pembayaran tidak sesuai tagihan', (string) $row->ditandai_setelah_kirim_catatan);
        $this->assertSame(1, substr_count((string) $row->ditandai_setelah_kirim_catatan, 'DUPLICATE_PAYMENT'), 'baris yang sama tidak ditulis dua kali');
    }

    public function test_pemanggilan_ulang_untuk_keadaan_yang_sama_tidak_mengubah_apa_pun_termasuk_updated_at(): void
    {
        [, $trx, $oldCode] = $this->paidAndSent();
        Carbon::setTestNow(Carbon::parse('2027-01-13 05:30:00', 'UTC'));
        $this->pay($oldCode, '150000.00')->assertOk();
        $snapshot = fn () => $this->saleRows($trx)->map(fn (FmsOutbox $row) => $row->getAttributes())->all();
        $before = $snapshot();

        Carbon::setTestNow(Carbon::parse('2027-01-15 09:00:00', 'UTC'));
        foreach (range(1, 3) as $ignored) {
            app(FmsOutboxWriter::class)->onReviewFlagged(Transaction::find($trx->id));
            $this->webhookFor($oldCode, '150000.00')->assertOk();
        }

        $this->assertSame($before, $snapshot(), 'tanpa hal baru: tidak ada save() dan updated_at tidak tersentuh');
        $this->assertCount(1, $this->reviewRows($trx));
    }

    public function test_catatan_tanda_tidak_memuat_alamat_email(): void
    {
        [, $trx] = $this->paidAndSent();

        Transaction::find($trx->id)->markNeedsReview('Hubungi pembeli budi.santoso@contoh.id soal nominal.');

        $note = (string) $this->saleRow($trx, 'staging')->ditandai_setelah_kirim_catatan;
        $this->assertStringContainsString('[email]', $note);
        $this->assertStringNotContainsString('budi.santoso@contoh.id', $note);
    }

    // ----------------------------------------------------------------------------------------------- baris lain tidak ditandai

    public function test_baris_ditutup_admin_tidak_ditandai_dan_tidak_menghasilkan_entri_tinjauan(): void
    {
        $trx = $this->queueSale('6000000.00', ['price' => 6000000]);
        $row = $this->saleRow($trx, 'staging');
        $this->assertTrue(app(FmsOutboxActions::class)->perform(FmsTindakanAdmin::AKSI_TUTUP, $row->id, $this->adminUser(), 'Sudah direfund oleh finance.')->ok);
        $closed = $row->fresh()->getAttributes();

        Transaction::find($trx->id)->markNeedsReview('Tanda D3 sesudah baris ditutup.');

        $this->assertSame($closed, $row->fresh()->getAttributes(), 'baris final tidak disentuh');
        $this->assertNull($row->fresh()->ditandai_setelah_kirim_at);
        $this->assertSame(FmsOutbox::STATUS_CLOSED, $row->fresh()->status);
        $this->assertCount(0, $this->reviewRows($trx), 'tidak ada entri tinjauan untuk baris yang sudah ditutup');
    }

    public function test_baris_yang_ditolak_fms_tidak_ditandai_sesudah_kirim(): void
    {
        $trx = $this->queueSale();
        $this->fmsRejectReason = 'PERIOD_CLOSED';
        $this->enableFmsSync();
        app(FmsOutboxSender::class)->run();
        $row = $this->saleRow($trx, 'staging');
        $this->assertSame('PERIOD_CLOSED', $row->alasan_kode);

        Transaction::find($trx->id)->markNeedsReview('Tanda D3 sesudah penolakan FMS.');

        $this->assertNull($row->fresh()->ditandai_setelah_kirim_at, 'bukan terkirim: tidak ada kwitansi untuk dibandingkan');
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->fresh()->status);
        $this->assertSame('PERIOD_CLOSED', $row->fresh()->alasan_kode, 'alasan dari FMS tidak ditimpa');
    }

    public function test_baris_menunggu_menjadi_perlu_ditinjau_tanpa_tanda_sesudah_kirim(): void
    {
        $trx = $this->queueSale();

        Transaction::find($trx->id)->markNeedsReview('Tanda D3 sebelum terkirim.');

        foreach ($this->saleRows($trx) as $row) {
            $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->status);
            $this->assertNull($row->ditandai_setelah_kirim_at);
        }
    }

    // ----------------------------------------------------------------------------------------- tanda selagi permintaan berjalan

    public function test_tanda_d3_selagi_permintaan_berjalan_menghasilkan_terkirim_dengan_tanda_sesudah_kirim(): void
    {
        $trx = $this->queueSale();
        $flagged = false;
        $this->fakeFms(function (Request $request, string $target, int $nth) use ($trx, &$flagged) {
            if ($target === 'staging' && ! $flagged) {
                $flagged = true;
                Transaction::find($trx->id)->markNeedsReview('Tanda D3 jatuh selagi permintaan berjalan.');
            }

            return self::created($nth);
        });
        $this->enableFmsSync(['staging']);

        app(FmsOutboxSender::class)->run();

        $row = $this->saleRow($trx, 'staging');
        $this->assertSame(FmsOutbox::STATUS_SENT, $row->status, 'kwitansi ada di FMS: terkirim menang');
        $this->assertNotNull($row->receipt_number);
        $this->assertNotNull($row->ditandai_setelah_kirim_at);
        $this->assertStringContainsString('Tanda D3 jatuh selagi permintaan berjalan', (string) $row->ditandai_setelah_kirim_catatan);
    }

    public function test_pengirim_tanpa_tanda_d3_tidak_mengisi_kolom_tanda(): void
    {
        $trx = $this->queueSale();
        $this->enableFmsSync();

        app(FmsOutboxSender::class)->run();

        foreach ($this->saleRows($trx) as $row) {
            $this->assertSame(FmsOutbox::STATUS_SENT, $row->status);
            $this->assertNull($row->ditandai_setelah_kirim_at);
            $this->assertNull($row->ditandai_setelah_kirim_catatan);
        }
    }

    public function test_hanya_baris_terkirim_yang_ditandai_pada_transaksi_dengan_satu_target_terkirim(): void
    {
        [, $trx, $oldCode, $newCode] = $this->twoCodes();
        $this->pay($newCode, '135000.00')->assertOk();
        $this->enableFmsSync(['staging']);
        app(FmsOutboxSender::class)->run(); // hanya staging terkirim; produksi menunggu

        $this->pay($oldCode, '150000.00')->assertOk()->assertJson(['result' => 'duplicate_payment']);

        $rows = $this->saleRows($trx)->keyBy('target');
        $this->assertSame(FmsOutbox::STATUS_SENT, $rows['staging']->status);
        $this->assertNotNull($rows['staging']->ditandai_setelah_kirim_at);
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $rows['produksi']->status, 'yang menunggu ditahan seperti sebelumnya');
        $this->assertNull($rows['produksi']->ditandai_setelah_kirim_at);
    }
}
