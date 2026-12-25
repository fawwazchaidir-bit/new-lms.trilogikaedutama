<?php

namespace Tests\Feature\Fms;

use App\Livewire\Admin\FmsOutboxDetail;
use App\Models\FmsOutbox;
use App\Models\FmsTindakanAdmin;
use App\Services\Fms\FmsOutboxActions;
use App\Services\Fms\FmsOutboxSender;
use App\Services\Fms\FmsReasonToken;
use App\Services\Fms\PostPurchasePeriodResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7Schema;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-7 (tindak lanjut tinjauan): Lepas dan Kirim ulang manual.
 *
 *  - SEC-1: Lepas pada baris yang ditahan D3 karena uang KEDUA yang bukan pembayaran ganda (kode lama dibayar dengan nominal berbeda)
 *    meninggalkan entri tinjauan internal, sama seperti bila kejadian yang sama tiba sesudah penjualan terkirim;
 *  - F-1: persetujuan alasan hanya berlaku untuk alasan yang dilihat admin; alasan yang muncul sesudah halaman dimuat ditolak
 *    ('alasan_berubah') sampai halaman dibaca ulang;
 *  - F7: baris menunggu sesudah Kirim ulang tidak lagi menampilkan alasan dan catatan penolakan lama (jejaknya ada di riwayat);
 *  - F-5: kebutuhan persetujuan periode cadangan juga dibaca dari catatan backfill, bukan hanya dari teks alasan yang dipotong;
 *  - penutup mutan N04, M27, N07: alasan_disetujui pada Kirim ulang, persetujuan periode pada Kirim ulang, dan penolakan transaksi
 *    tidak lunas pada Lepas dengan payload tak lengkap.
 */
class FmsReleaseResendHardeningTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use EnsuresFmsL7Schema;
    use FakesFmsServer;
    use RefreshDatabase;

    private const NOTE = 'Sudah dicek finance, boleh dilanjutkan.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureFmsL7Schema();
        Carbon::setTestNow(Carbon::parse('2027-01-13 03:00:00', 'UTC'));
        $this->setUpFms();
        $this->fakeStatefulFms();
        $this->fmsPromo();
        config(['fms.targets' => ['staging', 'produksi']]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function perform(string $action, FmsOutbox|int $row, bool $approvePeriod = false, ?string $token = null, string $note = self::NOTE): \App\Services\Fms\ActionResult
    {
        return app(FmsOutboxActions::class)->perform($action, $row instanceof FmsOutbox ? $row->id : $row, $this->adminUser(), $note, $approvePeriod, $token);
    }

    private function runSender(array $targets = ['staging', 'produksi']): void
    {
        $this->enableFmsSync($targets);
        app(FmsOutboxSender::class)->run();
    }

    /** Baris yang ditolak FMS (422) sesudah dikirim satu kali: siap untuk Kirim ulang. */
    private function rejectedRow(string $reason = 'AMOUNT_MISMATCH', string $gross = '150000.00', array $courseAttributes = []): array
    {
        $trx = $this->queueSale($gross, $courseAttributes);
        $this->fmsRejectReason = $reason;
        $this->runSender(['staging']);
        $row = $this->saleRow($trx, 'staging');
        $this->assertSame($reason, $row->alasan_kode);

        return [$trx, $row];
    }

    /** @return array{0: \App\Models\Transaction, 1: string, 2: string} transaksi, kode lama (Rp 150.000), kode aktif berpromo (Rp 135.000) */
    private function twoCodes(): array
    {
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
        $oldCode = $trx->code;
        $newCode = $this->applyPromoTo($buyer, $oldCode);

        return [$trx, $oldCode, $newCode];
    }

    // ---------------------------------------------------------------------------------------------- SEC-1: uang kedua

    public function test_lepas_baris_yang_ditahan_uang_kedua_dengan_nominal_berbeda_meninggalkan_entri_tinjauan(): void
    {
        [$trx, $oldCode, $newCode] = $this->twoCodes();
        $this->pay($newCode, '135000.00')->assertOk()->assertJson(['result' => 'paid']);
        $this->pay($oldCode, '100000.00')->assertOk()->assertJson(['result' => 'needs_review']);
        $staging = $this->saleRow($trx, 'staging');
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $staging->status);
        $this->assertSame(FmsOutbox::REASON_NEEDS_REVIEW, $staging->alasan_kode);
        $this->assertCount(0, $this->reviewRows($trx), 'prasyarat: belum ada entri tinjauan sebelum Lepas');

        $this->assertTrue($this->perform(FmsTindakanAdmin::AKSI_LEPAS, $staging)->ok);
        $this->runSender(['staging']);

        $this->assertSame(FmsOutbox::STATUS_SENT, $staging->fresh()->status, 'pembayaran pertama terkirim');
        $reviews = $this->reviewRows($trx);
        $this->assertCount(1, $reviews, 'uang kedua tidak hilang jejaknya di outbox');
        $review = $reviews->first();
        $this->assertStringStartsWith('review:', (string) $review->dedupe_key);
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $review->status);
        $this->assertSame(FmsOutbox::REASON_NEEDS_REVIEW, $review->alasan_kode);
        $this->assertSame(FmsOutbox::TARGET_REVIEW, $review->target);
        $this->assertStringContainsString('Rp 100.000', (string) $review->alasan_catatan);
        $this->assertStringNotContainsString('@', (string) $review->alasan_catatan, 'tanpa data pembeli');

        // Entri tinjauan tidak pernah dikirim, dan satu-satunya kwitansi adalah pembayaran PERTAMA.
        $this->assertCount(1, $this->fmsRequests);
        $body = json_decode($this->fmsRequests[0]['request']->body(), true);
        $this->assertSame($newCode, $body['order_id']);
        $this->assertSame(135000, $body['gross_amount']);
        $this->assertSame(1, $this->fmsReceiptCount('staging'));
    }

    public function test_entri_tinjauan_dari_lepas_tidak_berganda_untuk_dua_target_atau_kejadian_yang_sama_sesudah_terkirim(): void
    {
        [$trx, $oldCode, $newCode] = $this->twoCodes();
        $this->pay($newCode, '135000.00')->assertOk();
        $this->pay($oldCode, '100000.00')->assertOk();

        foreach (['staging', 'produksi'] as $target) {
            $this->assertTrue($this->perform(FmsTindakanAdmin::AKSI_LEPAS, $this->saleRow($trx, $target))->ok);
        }
        $this->runSender();

        $this->assertCount(1, $this->reviewRows($trx), 'dua target, satu entri (kunci review:<sha1 baris>)');

        // Kejadian yang sama diproses lagi sesudah terkirim (mis. penandaan ulang): kunci sama, tidak ada entri baru.
        app(\App\Services\Fms\FmsOutboxWriter::class)->onReviewFlagged($trx->fresh());
        $this->assertCount(1, $this->reviewRows($trx));
    }

    public function test_lepas_baris_tanpa_alasan_keadaan_tidak_membuat_entri_tinjauan(): void
    {
        $trx = $this->queueSale('6000000.00', ['price' => 6000000]);
        $row = $this->saleRow($trx, 'staging');
        $this->assertSame(FmsOutbox::REASON_OVER_LIMIT, $row->alasan_kode);

        $this->assertTrue($this->perform(FmsTindakanAdmin::AKSI_LEPAS, $row)->ok);

        $this->assertCount(0, $this->reviewRows($trx), 'OVER_LIMIT bukan uang kedua: tidak ada entri tinjauan');
    }

    // ------------------------------------------------------------------------------------------------- F-1: token alasan

    public function test_alasan_yang_muncul_sesudah_halaman_dimuat_tidak_ikut_disetujui_lepas(): void
    {
        $trx = $this->queueSale('6000000.00', ['price' => 6000000]);
        $row = $this->saleRow($trx, 'staging');
        $admin = $this->adminUser();
        $page = Livewire::actingAs($admin)->test(FmsOutboxDetail::class, ['outbox' => $row->id]);

        // Sesudah halaman dimuat, D3 menandai transaksi yang sama: alasan baru yang belum pernah dilihat admin.
        $trx->fresh()->markNeedsReview('Nominal pembayaran tidak sama dengan tagihan');
        $before = (array) DB::table('fms_outbox')->find($row->id);
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $before['status']);

        $page->set('catatan', 'OVER_LIMIT sudah ditangani finance.')->call('lepas');

        $page->assertSeeHtml('data-action-code="alasan_berubah"');
        $this->assertSame($before, (array) DB::table('fms_outbox')->find($row->id), 'ditolak tanpa efek samping');
        $this->assertSame(0, FmsTindakanAdmin::count());

        // Sesudah membaca ulang (halaman sudah menampilkan alasan terbaru), tindakan yang sama diterima dan menyetujui keduanya.
        $page->set('catatan', 'OVER_LIMIT dan tanda D3 sudah ditinjau finance.')->call('lepas');

        $released = $row->fresh();
        $this->assertSame(FmsOutbox::STATUS_PENDING, $released->status);
        $approved = explode(',', (string) $released->alasan_disetujui);
        $this->assertContains('OVER_LIMIT', $approved);
        $this->assertContains('NEEDS_REVIEW', $approved);
        $this->assertSame(1, FmsTindakanAdmin::count());
    }

    public function test_alasan_d3_baru_pada_baris_ditolak_fms_tidak_ikut_disetujui_kirim_ulang(): void
    {
        [$trx, $row] = $this->rejectedRow();
        $page = Livewire::actingAs($this->adminUser())->test(FmsOutboxDetail::class, ['outbox' => $row->id]);

        $trx->fresh()->markNeedsReview('Nominal pembayaran tidak sama dengan tagihan');
        $before = (array) DB::table('fms_outbox')->find($row->id);

        $page->set('catatan', 'Penyebab penolakan sudah diperbaiki.')->call('kirimUlang');

        $page->assertSeeHtml('data-action-code="alasan_berubah"');
        $this->assertSame($before, (array) DB::table('fms_outbox')->find($row->id));
        $this->assertSame(0, (int) $row->fresh()->percobaan_manual, 'nomor percobaan manual tidak naik pada penolakan');

        $page->set('catatan', 'Tanda D3 baru ikut ditinjau finance.')->call('kirimUlang');

        $this->assertSame(1, (int) $row->fresh()->percobaan_manual);
        $this->assertContains('NEEDS_REVIEW', explode(',', (string) $row->fresh()->alasan_disetujui));
    }

    public function test_halaman_tanpa_perubahan_alasan_tetap_dapat_menindak_dan_token_tidak_dikirim_klien(): void
    {
        $trx = $this->queueSale('6000000.00', ['price' => 6000000]);
        $row = $this->saleRow($trx, 'staging');
        $page = Livewire::actingAs($this->adminUser())->test(FmsOutboxDetail::class, ['outbox' => $row->id]);

        $page->set('catatan', self::NOTE)->call('lepas');

        $this->assertSame(FmsOutbox::STATUS_PENDING, $row->fresh()->status);

        // Properti penentu terkunci: klien tidak dapat menyetel token sendiri.
        $this->expectException(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);
        Livewire::actingAs($this->adminUser())->test(FmsOutboxDetail::class, ['outbox' => $this->saleRow($this->queueSale('6000000.00', ['price' => 6000000]), 'staging')->id])->set('alasanToken', 'x');
    }

    public function test_layanan_menolak_token_yang_tidak_cocok_tanpa_efek_samping_dan_menerima_tanpa_token(): void
    {
        $trx = $this->queueSale('6000000.00', ['price' => 6000000]);
        $row = $this->saleRow($trx, 'staging');
        $before = (array) DB::table('fms_outbox')->find($row->id);

        $refused = $this->perform(FmsTindakanAdmin::AKSI_LEPAS, $row, token: str_repeat('0', 40));

        $this->assertFalse($refused->ok);
        $this->assertSame('alasan_berubah', $refused->code);
        $this->assertSame($before, (array) DB::table('fms_outbox')->find($row->id));
        $this->assertSame(0, FmsTindakanAdmin::count());

        $this->assertTrue($this->perform(FmsTindakanAdmin::AKSI_LEPAS, $row, token: app(FmsReasonToken::class)->for($row->fresh()))->ok, 'token yang cocok diterima');
    }

    public function test_tutup_tidak_dibatasi_token_karena_tidak_menyetujui_alasan(): void
    {
        $row = $this->outboxRow();

        $result = $this->perform(FmsTindakanAdmin::AKSI_TUTUP, $row, token: str_repeat('0', 40));

        $this->assertTrue($result->ok, $result->message);
    }

    // ------------------------------------------------------------------------------------------ F7 dan N04 (kirim ulang)

    public function test_kirim_ulang_mengosongkan_alasan_penolakan_lama_di_baris_dan_menyimpannya_di_riwayat(): void
    {
        [, $row] = $this->rejectedRow();
        $this->assertStringContainsString('AMOUNT_MISMATCH', (string) $row->alasan_catatan);

        $this->assertTrue($this->perform(FmsTindakanAdmin::AKSI_KIRIM_ULANG, $row)->ok);

        $after = $row->fresh();
        $this->assertSame(FmsOutbox::STATUS_PENDING, $after->status);
        $this->assertNull($after->alasan_kode, 'status menunggu tidak lagi menampilkan alasan penolakan yang basi');
        $this->assertStringNotContainsString('AMOUNT_MISMATCH', (string) $after->alasan_catatan);
        $this->assertStringContainsString('Dikirim ulang manual ke-1', (string) $after->alasan_catatan);
        $this->assertSame('AMOUNT_MISMATCH', FmsTindakanAdmin::where('outbox_id', $row->id)->first()->alasan_sebelum, 'jejak ada di riwayat');
    }

    public function test_kirim_ulang_mencatat_alasan_keadaan_yang_disetujui_sehingga_tidak_ditahan_lagi(): void
    {
        [, $row] = $this->rejectedRow('PERIOD_CLOSED');
        $this->assertNull($row->alasan_disetujui, 'prasyarat: belum ada alasan keadaan yang disetujui');

        // Batas pesanan diturunkan sesudah penolakan: baris kini juga OVER_LIMIT. Kirim ulang menyetujuinya (dicatat), jadi tidak
        // ditahan lagi oleh pemeriksaan ulang sebelum kirim.
        config(['fms.order_limit' => 100000]);

        $this->assertTrue($this->perform(FmsTindakanAdmin::AKSI_KIRIM_ULANG, $row)->ok);

        $after = $row->fresh();
        $this->assertContains('OVER_LIMIT', explode(',', (string) $after->alasan_disetujui), 'alasan keadaan yang disetujui dicatat');
        $this->assertNotNull($after->dilepas_at);

        $this->fmsRejectReason = null;
        $this->runSender(['staging']);

        $sent = $row->fresh();
        $this->assertSame(FmsOutbox::STATUS_SENT, $sent->status, 'tidak ditahan lagi sebagai OVER_LIMIT');
        $this->assertSame('lms-tx:'.$row->transaction_id.':r1', $this->fmsKeysSentTo()[1] ?? null);
    }

    // ------------------------------------------------------------------------------------------------- M27: periode cadangan

    public function test_kirim_ulang_dengan_periode_cadangan_butuh_persetujuan_finance(): void
    {
        $trx = $this->queueSale('150000.00', ['access_duration_days' => null]);
        $row = $this->saleRow($trx, 'staging');
        $this->assertSame(FmsOutbox::REASON_ACCESS_PERIOD_MISSING, $row->alasan_kode);
        // Seolah-olah baris ini sudah pernah dilihat FMS dan ditolak: jalurnya Kirim ulang, bukan Lepas.
        FmsOutbox::whereKey($row->id)->update(['alasan_kode' => 'ACCESS_PERIOD_INVALID', 'attempts' => 1]);
        $before = (array) DB::table('fms_outbox')->find($row->id);

        $refused = $this->perform(FmsTindakanAdmin::AKSI_KIRIM_ULANG, $row);

        $this->assertFalse($refused->ok);
        $this->assertSame('perlu_persetujuan_periode', $refused->code);
        $this->assertSame($before, (array) DB::table('fms_outbox')->find($row->id), 'tanpa efek samping');
        $this->assertSame(0, FmsTindakanAdmin::count());

        $this->assertTrue($this->perform(FmsTindakanAdmin::AKSI_KIRIM_ULANG, $row, approvePeriod: true)->ok);

        $after = $row->fresh();
        $item = $this->payloadOf($after)['items'][0];
        $paidAt = $this->payloadOf($after)['paid_at'];
        $this->assertSame($paidAt, $item['access_start']);
        $this->assertSame(Carbon::parse($paidAt)->addDays(365)->getTimestamp(), Carbon::parse($item['access_end'])->getTimestamp());
        $this->assertSame(1, (int) $after->percobaan_manual);
        $this->assertStringContainsString('Periode cadangan disetujui admin #', (string) $after->catatan_backfill);
        $this->assertTrue((bool) FmsTindakanAdmin::first()->persetujuan_periode);
    }

    // ------------------------------------------------------------------------- N07: Lepas, payload tak lengkap, tidak lunas

    public function test_lepas_dengan_payload_tak_lengkap_ditolak_bila_transaksi_tidak_lagi_lunas(): void
    {
        $trx = $this->queueSale('150000.00', ['fms_product_code' => null]);
        $row = $this->saleRow($trx, 'staging');
        $this->assertSame(FmsOutbox::REASON_PRODUCT_CODE_MISSING, $row->alasan_kode);
        $trx->fresh()->course->update(['fms_product_code' => 'EL-UJI-9']);
        DB::table('transactions')->where('id', $trx->id)->update(['status' => 'cancelled']);
        $before = (array) DB::table('fms_outbox')->find($row->id);

        $refused = $this->perform(FmsTindakanAdmin::AKSI_LEPAS, $row);

        $this->assertFalse($refused->ok);
        $this->assertSame('transaksi_tidak_lunas', $refused->code);
        $this->assertSame($before, (array) DB::table('fms_outbox')->find($row->id));
        $this->assertSame(0, FmsTindakanAdmin::count());
    }

    // ------------------------------------------------------------------------------- F-5: persetujuan periode dari backfill

    public function test_lepas_baris_backfill_periode_cadangan_butuh_persetujuan_walau_teks_alasan_terpotong(): void
    {
        // Payload lengkap (periode cadangan sudah terisi), alasan_catatan TIDAK memuat ACCESS_PERIOD_MISSING (mis. terpotong 1000
        // karakter atau ditimpa tahanan D3 baru), tetapi catatan backfill menandai periode cadangan.
        $row = $this->outboxRow([
            'alasan_kode' => FmsOutbox::REASON_NEEDS_REVIEW,
            'alasan_catatan' => 'NEEDS_REVIEW: transaksi bertanda perlu tinjauan (D3)',
            'catatan_backfill' => 'Backfill: '.PostPurchasePeriodResolver::NOTE_FALLBACK.' (sebab: uji)',
        ]);
        $before = (array) DB::table('fms_outbox')->find($row->id);

        $refused = $this->perform(FmsTindakanAdmin::AKSI_LEPAS, $row);

        $this->assertFalse($refused->ok);
        $this->assertSame('perlu_persetujuan_periode', $refused->code);
        $this->assertSame($before, (array) DB::table('fms_outbox')->find($row->id));

        $this->assertTrue($this->perform(FmsTindakanAdmin::AKSI_LEPAS, $row, approvePeriod: true)->ok);
        $this->assertStringContainsString('Periode cadangan disetujui admin #', (string) $row->fresh()->catatan_backfill);

        // Halaman menampilkan kotak persetujuan untuk baris seperti ini sebelum tindakan.
        $other = $this->outboxRow([
            'alasan_kode' => FmsOutbox::REASON_NEEDS_REVIEW,
            'alasan_catatan' => 'NEEDS_REVIEW: x',
            'catatan_backfill' => 'Backfill: '.PostPurchasePeriodResolver::NOTE_FALLBACK,
        ]);
        Livewire::actingAs($this->adminUser())->test(FmsOutboxDetail::class, ['outbox' => $other->id])->assertSeeHtml('data-period-approval');
    }

    public function test_baris_tanpa_tanda_periode_cadangan_tidak_meminta_persetujuan(): void
    {
        $row = $this->outboxRow(['catatan_backfill' => 'Backfill: periode diturunkan dari enrollment']);

        $this->assertTrue($this->perform(FmsTindakanAdmin::AKSI_LEPAS, $row)->ok);
        Livewire::actingAs($this->adminUser())->test(FmsOutboxDetail::class, ['outbox' => $this->outboxRow(['catatan_backfill' => 'Backfill: periode diturunkan dari enrollment'])->id])->assertDontSeeHtml('data-period-approval');
    }
}
