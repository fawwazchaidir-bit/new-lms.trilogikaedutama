<?php

namespace Tests\Feature\Fms;

use App\Livewire\Admin\TransactionManager;
use App\Models\FmsOutbox;
use App\Models\Transaction;
use App\Services\Fms\FmsOutboxSender;
use App\Services\Fms\FmsOutboxWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-1 (A1-b), temuan peninjau F3 dan celah tes F01, F05, F06, F07: entri tinjauan 'review:<sha1>' dibuat PER BARIS catatan D3
 * (bukan per gabungan seluruh catatan yang terus bertambah), tidak menyalin baris "Selesai ditinjau" atau alamat email, tidak
 * pernah menggandakan catatan pada penandaan ulang, dan tidak kehilangan pembayaran ganda yang datang sesudah penolakan 422.
 */
class FmsReviewEntriesPerLineTest extends TestCase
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

        parent::tearDown();
    }

    /** Transaksi dengan dua kode: [pembeli, transaksi, kode lama (150.000), kode aktif sesudah promo (135.000)]. */
    private function twoCodes(): array
    {
        $buyer = $this->makeUser('student');
        $this->fmsPromo();
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
        $oldCode = $trx->code;
        $newCode = $this->applyPromoTo($buyer, $oldCode);

        return [$buyer, $trx, $oldCode, $newCode];
    }

    /** Tiga kode: c1 (awal), c2 (promo), c3 (promo dilepas, aktif). Semuanya 150.000 kecuali c2 (135.000). */
    private function threeCodes(): array
    {
        $buyer = $this->makeUser('student');
        $this->fmsPromo();
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
        $c1 = $trx->code;
        $c2 = $this->applyPromoTo($buyer, $c1);
        $this->actingAs($buyer)->postJson(route('promo.remove'), ['transaction_code' => $c2])->assertOk();
        $c3 = $trx->fresh()->code;
        $this->assertCount(3, array_unique([$c1, $c2, $c3]));

        return [$buyer, $trx, $c1, $c2, $c3];
    }

    private function markSent(Transaction $trx): void
    {
        FmsOutbox::where('transaction_id', $trx->id)->where('kind', FmsOutbox::KIND_SALE)
            ->update(['status' => FmsOutbox::STATUS_SENT, 'sent_at' => now(), 'attempts' => 1, 'receipt_number' => 'LMS-2027-000001']);
    }

    /** @return \Illuminate\Support\Collection<int, FmsOutbox> entri tinjauan umum (bukan duplikat) */
    private function generalEntries(Transaction $trx): \Illuminate\Support\Collection
    {
        return $this->reviewRows($trx)->filter(fn (FmsOutbox $row) => str_starts_with($row->dedupe_key, 'review:'))->values();
    }

    // ------------------------------------------------------------------ F3

    public function test_dua_penandaan_berturut_menghasilkan_dua_entri_dan_yang_kedua_tidak_mengulang_yang_pertama(): void
    {
        [, $trx, $c1, $c2, $c3] = $this->threeCodes();
        $this->pay($c3, '150000.00')->assertOk()->assertJson(['result' => 'paid']);
        $this->markSent($trx);

        // Dua kode lama dibayar dengan nominal yang SALAH, satu demi satu (D3 menambah satu baris catatan tiap kali).
        $this->pay($c1, '149000.00')->assertOk()->assertJson(['result' => 'needs_review']);
        $afterFirst = $this->generalEntries($trx);
        $this->assertCount(1, $afterFirst);
        $this->assertStringContainsString($c1, (string) $afterFirst->first()->alasan_catatan);

        $this->pay($c2, '100.00')->assertOk()->assertJson(['result' => 'needs_review']);
        $entries = $this->generalEntries($trx);

        $this->assertCount(2, $entries, 'dua kejadian = dua entri, bukan entri baru yang mengulang kejadian pertama');
        $this->assertSame($afterFirst->first()->id, $entries->first()->id, 'entri pertama tidak berubah dan tidak diganti');
        $second = $entries->last();
        $this->assertStringContainsString($c2, (string) $second->alasan_catatan);
        $this->assertStringNotContainsString($c1, (string) $second->alasan_catatan, 'kejadian pertama tidak dihitung dua kali');
        $this->assertStringNotContainsString($c2, (string) $entries->first()->alasan_catatan);
        foreach ($entries as $entry) {
            $this->assertSame(FmsOutbox::REASON_NEEDS_REVIEW, $entry->alasan_kode);
            $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $entry->status);
            $this->assertSame(FmsOutbox::TARGET_REVIEW, $entry->target);
        }

        // Diulang (webhook ulang, penandaan ulang): tetap dua.
        $this->webhookFor($c1, '149000.00')->assertOk();
        $this->webhookFor($c2, '100.00')->assertOk();
        $this->assertCount(2, $this->generalEntries($trx));
    }

    public function test_kunci_entri_adalah_hash_satu_baris_catatan(): void
    {
        [, $trx, $c1] = $this->threeCodes();
        $c3 = $trx->fresh()->code;
        $this->pay($c3, '150000.00')->assertOk();
        $this->markSent($trx);
        $this->pay($c1, '149000.00')->assertOk()->assertJson(['result' => 'needs_review']);

        $lines = array_values(array_filter(array_map('trim', explode("\n", (string) $trx->fresh()->needs_review_note))));
        $this->assertCount(1, $lines);
        $this->assertSame('review:'.sha1($lines[0]), $this->generalEntries($trx)->first()->dedupe_key);
    }

    public function test_penandaan_identik_pada_menit_yang_sama_tidak_menambah_entri(): void
    {
        [, $trx, $oldCode, $newCode] = $this->twoCodes();
        $this->pay($newCode, '135000.00')->assertOk();
        $this->markSent($trx);

        $trx->fresh()->markNeedsReview('Catatan sama persis tanpa kode apa pun');
        $trx->fresh()->markNeedsReview('Catatan sama persis tanpa kode apa pun');

        $this->assertCount(1, $this->generalEntries($trx), 'baris catatan identik pada menit yang sama = satu kejadian');
    }

    // ------------------------------------------------------------------ F05 (W22)

    public function test_penandaan_ulang_sesudah_selesai_ditinjau_tidak_membawa_baris_selesai(): void
    {
        [, $trx, $oldCode, $newCode] = $this->twoCodes();
        $this->pay($newCode, '135000.00')->assertOk();
        $this->markSent($trx);
        $this->pay($oldCode, '150000.00')->assertOk()->assertJson(['result' => 'duplicate_payment']);

        Livewire::actingAs($this->makeUser('admin'))->test(TransactionManager::class)->call('resolveReview', $trx->id);
        $this->assertNull($trx->fresh()->needs_review_at);
        $this->assertStringContainsString('Selesai ditinjau', (string) $trx->fresh()->needs_review_note, 'prasyarat: catatan memuat baris Selesai ditinjau');

        Carbon::setTestNow(now()->addMinutes(5));
        $trx->fresh()->markNeedsReview('Kejadian kedua tanpa kode apa pun');

        $entries = $this->generalEntries($trx);
        $this->assertCount(1, $entries);
        $this->assertStringContainsString('Kejadian kedua', (string) $entries->first()->alasan_catatan);
        $this->assertStringNotContainsString('Selesai ditinjau', (string) $entries->first()->alasan_catatan);
        $this->assertCount(1, $this->reviewRows($trx)->where('dedupe_key', 'dup:'.$oldCode), 'entri duplikat pertama tetap satu');
    }

    // ------------------------------------------------------------------ F06 (R10)

    public function test_penandaan_berulang_pada_baris_yang_sudah_ditahan_tidak_menggandakan_catatan(): void
    {
        [, $trx, $oldCode, $newCode] = $this->twoCodes();
        $this->pay($newCode, '135000.00')->assertOk();
        $this->pay($oldCode, '150000.00')->assertOk()->assertJson(['result' => 'duplicate_payment']);
        $row = $this->saleRow($trx)->fresh();
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->status, 'prasyarat: baris ditahan sebelum terkirim');
        $before = $row->alasan_catatan;

        app(FmsOutboxWriter::class)->onReviewFlagged($trx->fresh());
        app(FmsOutboxWriter::class)->onReviewFlagged($trx->fresh());

        $this->assertSame($before, $this->saleRow($trx)->fresh()->alasan_catatan, 'idempoten: keadaan yang sama tidak mengubah catatan');
        $this->assertSame($row->alasan_kode, $this->saleRow($trx)->fresh()->alasan_kode);
    }

    // ------------------------------------------------------------------ F07 (R07)

    public function test_entri_tinjauan_tidak_menyalin_alamat_email_dari_catatan(): void
    {
        [, $trx, $oldCode, $newCode] = $this->twoCodes();
        $this->pay($newCode, '135000.00')->assertOk();
        $this->markSent($trx);

        $trx->fresh()->markNeedsReview('Hubungi rahasia.pembeli@contoh.test soal nominal berbeda');

        $entry = $this->generalEntries($trx)->first();
        $this->assertNotNull($entry);
        $this->assertStringContainsString('soal nominal berbeda', (string) $entry->alasan_catatan);
        $this->assertStringNotContainsString('rahasia.pembeli@contoh.test', (string) $entry->alasan_catatan);
        $this->assertStringNotContainsString('@', (string) $entry->alasan_catatan);
    }

    // ------------------------------------------------------------------ F01 (W05)

    public function test_baris_ditolak_422_lalu_pembayaran_ganda_tetap_mendapat_entri_dan_alasan_fms_tidak_ditimpa(): void
    {
        [, $trx, $oldCode, $newCode] = $this->twoCodes();
        $this->pay($newCode, '135000.00')->assertOk();
        $this->enableFmsSync(['staging']);
        $this->fmsResponder = fn (Request $request) => Http::response(['error' => ['code' => 'UNPROCESSABLE', 'reason' => 'PERIOD_CLOSED']], 422);

        app(FmsOutboxSender::class)->run();

        $staging = $this->saleRow($trx)->fresh();
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $staging->status);
        $this->assertSame('PERIOD_CLOSED', $staging->alasan_kode);
        $this->assertSame(1, (int) $staging->attempts, 'prasyarat: sudah pernah dikirim (diproses FMS)');

        // Uang masuk dua kali sesudah FMS menolak penjualan itu.
        $this->pay($oldCode, '150000.00')->assertOk()->assertJson(['result' => 'duplicate_payment']);

        $staging = $this->saleRow($trx)->fresh();
        $this->assertSame('PERIOD_CLOSED', $staging->alasan_kode, 'alasan penolakan FMS tidak ditimpa DUPLICATE_PAYMENT');
        $this->assertStringContainsString('Ditolak FMS', (string) $staging->alasan_catatan);
        $entries = $this->reviewRows($trx);
        $this->assertCount(1, $entries, 'uang yang masuk dua kali tetap tercatat sebagai entri tinjauan (A1-b)');
        $this->assertSame('dup:'.$oldCode, $entries->first()->dedupe_key);
        $this->assertSame(FmsOutbox::REASON_DUPLICATE_PAYMENT, $entries->first()->alasan_kode);
        $this->assertSame(150000, (int) $entries->first()->gross_amount);

        // Baris produksi (belum pernah dikirim) ditahan karena alasan kita sendiri.
        $produksi = $this->saleRow($trx, 'produksi')->fresh();
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $produksi->status);
        $this->assertSame(FmsOutbox::REASON_DUPLICATE_PAYMENT, $produksi->alasan_kode);
    }
}
