<?php

namespace Tests\Feature\Fms;

use App\Models\FmsOutbox;
use App\Services\Fms\FmsClient;
use App\Services\Fms\FmsOutboxSender;
use App\Services\Fms\FmsOutboxWriter;
use App\Services\Fms\FmsRetryPolicy;
use App\Services\Fms\FmsSendReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-2: tepi pengirim yang dilewati tes lain (temuan audit F02, F03, F04, F08, F12) dan perilaku respons yang diperbaiki
 * (KS-3: 401 sementara dicoba lagi; KS-4: 200/201 tanpa nomor kwitansi bukan 'terkirim').
 */
class FmsSenderEdgeCasesTest extends TestCase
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

    private function sendOutbox(): FmsSendReport
    {
        return app(FmsOutboxSender::class)->run();
    }

    // ------------------------------------------------------------------ F02: batas nominal pada pemeriksaan ulang

    public function test_nominal_tepat_batas_lima_juta_lolos_pemeriksaan_ulang_dan_benar_benar_terkirim(): void
    {
        $trx = $this->queueSale('5000000.00', ['price' => 5000000]);
        $row = $this->saleRow($trx);
        $this->assertSame(FmsOutbox::STATUS_PENDING, $row->status, (string) $row->alasan_catatan);
        $this->enableFmsSync(['staging']);

        $this->assertSame([], app(FmsOutboxWriter::class)->reasonsBeforeSend($row->fresh()));
        $this->assertTrue(app(FmsOutboxWriter::class)->recheckBeforeSend($row->fresh()));

        $report = $this->sendOutbox();

        $this->assertSame(1, $report->sent);
        $this->assertSame(0, $report->held);
        $this->assertSame(FmsOutbox::STATUS_SENT, $row->fresh()->status);
    }

    public function test_satu_rupiah_di_atas_batas_ditahan_saat_akan_dikirim(): void
    {
        $trx = $this->queueSale('5000000.00', ['price' => 5000000]);
        $row = $this->saleRow($trx);
        // Nominal di baris naik sesudah dibuat (mis. diubah di luar jalur normal): pemeriksaan ulang tetap menjaga batas.
        $row->forceFill(['gross_amount' => 5000001])->save();
        $this->enableFmsSync(['staging']);

        $report = $this->sendOutbox();

        $this->assertSame(1, $report->held);
        $this->assertSame(0, $report->sent);
        $this->assertSame(FmsOutbox::REASON_OVER_LIMIT, $row->fresh()->alasan_kode);
        $this->assertNoFmsRequests();
    }

    // ------------------------------------------------------------------ F03: hasil permintaan tidak menimpa baris yang ditahan

    /** @return array<string, array{0: int, 1: array}> */
    public static function responsesWhileHeld(): array
    {
        return [
            '503 gangguan' => [503, []],
            '400 permintaan salah' => [400, ['error' => ['code' => 'IDEMPOTENCY_KEY_INVALID']]],
            '422 ditolak FMS' => [422, ['error' => ['code' => 'UNPROCESSABLE', 'reason' => 'PERIOD_CLOSED']]],
        ];
    }

    #[DataProvider('responsesWhileHeld')]
    public function test_baris_ditahan_selagi_permintaan_berjalan_tidak_ditimpa_hasil_gangguan_atau_penolakan(int $status, array $body): void
    {
        $trx = $this->queueSale();
        $this->enableFmsSync(['staging']);
        $this->fmsResponder = function (Request $request) use ($trx, $status, $body) {
            // Pemeriksaan lain (D3) menahan baris ini selagi permintaan masih berjalan.
            app(FmsOutboxWriter::class)->holdPending(FmsOutbox::where('transaction_id', $trx->id)->where('target', 'staging')->first(), FmsOutbox::REASON_NEEDS_REVIEW, 'ditahan selagi permintaan');

            return Http::response($body, $status);
        };

        $this->sendOutbox();

        $row = $this->saleRow($trx)->fresh();
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->status, 'tidak berubah menjadi gagal/menunggu');
        $this->assertSame(FmsOutbox::REASON_NEEDS_REVIEW, $row->alasan_kode, 'alasan penahan tidak diganti alasan dari hasil permintaan');
        $this->assertStringContainsString('ditahan selagi permintaan', (string) $row->alasan_catatan);
        $this->assertNull($row->next_attempt_at, 'tidak dijadwalkan ulang');
        $this->assertNull($row->locked_until);
    }

    // ------------------------------------------------------------------ F04: pemutus sirkuit hanya untuk gangguan BERUNTUN

    public function test_gangguan_tidak_beruntun_tidak_memutus_target(): void
    {
        foreach (range(1, 6) as $ignored) {
            $this->queueSale();
        }
        $this->enableFmsSync(['staging']);
        $this->fmsResponder = fn (Request $request, string $target, int $nth) => $nth % 2 === 1 ? Http::response([], 503) : self::created($nth);

        $report = $this->sendOutbox();

        $this->assertSame([], $report->halted, 'tidak pernah tiga gangguan beruntun');
        $this->assertSame(0, $report->deferred);
        $this->assertCount(6, $this->fmsRequests);
        $this->assertSame([3, 3], [$report->sent, $report->retry]);
    }

    // ------------------------------------------------------------------ F08: terkirim membersihkan galat percobaan sebelumnya

    public function test_baris_yang_akhirnya_terkirim_membersihkan_galat_dan_reason_lama(): void
    {
        $trx = $this->queueSale();
        $this->enableFmsSync(['staging']);
        $this->fmsResponder = fn (Request $request, string $target, int $nth) => $nth === 1 ? Http::response(['error' => ['code' => 'RATE_LIMITED']], 429) : self::created($nth);

        $this->sendOutbox();
        $row = $this->saleRow($trx)->fresh();
        $this->assertSame('HTTP 429', $row->last_error);
        $this->assertSame('RATE_LIMITED', $row->last_reason, 'prasyarat: percobaan pertama meninggalkan galat dan reason');

        Carbon::setTestNow(now()->addSeconds(FmsRetryPolicy::SCHEDULE[0] + 1));
        $this->sendOutbox();

        $row = $this->saleRow($trx)->fresh();
        $this->assertSame(FmsOutbox::STATUS_SENT, $row->status);
        $this->assertNull($row->last_error, 'halaman admin tidak boleh terus menampilkan galat lama pada baris terkirim');
        $this->assertNull($row->last_reason);
        $this->assertNull($row->next_attempt_at);
        $this->assertSame(2, $row->attempts);
    }

    // ------------------------------------------------------------------ F12: parameter permintaan HTTP

    public function test_permintaan_memakai_batas_waktu_pendek_user_agent_dan_tidak_mengikuti_redirect(): void
    {
        $trx = $this->queueSale();
        $this->enableFmsSync(['staging']);
        config(['fms.http_timeout' => 9]);
        $row = $this->saleRow($trx);

        $client = FmsClient::forTarget('staging');
        $this->assertNotNull($client);
        $options = $client->pending($row)->getOptions();

        $this->assertSame(9, $client->timeout());
        $this->assertSame(9, $options['timeout'], 'batas waktu permintaan dari FMS_HTTP_TIMEOUT');
        $this->assertSame(5, $options['connect_timeout'], 'batas waktu sambung pendek');
        $this->assertFalse($options['allow_redirects'], 'redirect tidak diikuti: tanda tangan terikat pada path');
        $this->assertSame(FmsClient::USER_AGENT, $options['headers']['User-Agent']);
        $this->assertSame('application/json', $options['headers']['Accept']);
    }

    public function test_batas_waktu_sambung_tidak_pernah_lebih_panjang_dari_batas_waktu_permintaan(): void
    {
        $trx = $this->queueSale();
        $this->enableFmsSync(['staging']);
        config(['fms.http_timeout' => 3]);

        $options = FmsClient::forTarget('staging')->pending($this->saleRow($trx))->getOptions();

        $this->assertSame(3, $options['timeout']);
        $this->assertSame(3, $options['connect_timeout']);
    }

    public function test_permintaan_yang_dikirim_membawa_user_agent_dan_header_idempotensi(): void
    {
        $trx = $this->queueSale();
        $this->enableFmsSync(['staging']);

        $this->sendOutbox();

        $this->assertCount(1, $this->fmsRequests);
        $request = $this->fmsRequests[0]['request'];
        $this->assertSame(FmsClient::USER_AGENT, $this->headerOf($request, 'User-Agent'));
        $this->assertSame('lms-tx:'.$trx->id, $this->headerOf($request, 'Idempotency-Key'));
    }

    // ------------------------------------------------------------------ KS-3: 401 sementara

    /** @return array<string, array{0: string}> */
    public static function recoverableAuthCodes(): array
    {
        return [
            'jam melenceng' => ['TIMESTAMP_SKEW'],
            'nonce terpakai' => ['NONCE_REPLAYED'],
        ];
    }

    #[DataProvider('recoverableAuthCodes')]
    public function test_401_sementara_dicoba_lagi_bukan_gagal_permanen(string $code): void
    {
        $trx = $this->queueSale();
        $this->enableFmsSync(['staging']);
        $this->fmsResponder = fn (Request $request, string $target, int $nth) => $nth === 1
            ? Http::response(['error' => ['code' => $code]], 401)
            : self::created($nth);

        $report = $this->sendOutbox();

        $row = $this->saleRow($trx)->fresh();
        $this->assertSame(1, $report->retry);
        $this->assertSame(0, $report->failed);
        $this->assertSame(FmsOutbox::STATUS_PENDING, $row->status, 'masih menunggu: tidak dihanguskan');
        $this->assertSame(401, $row->last_http_status);
        $this->assertSame($code, $row->last_reason);
        $this->assertEquals(now()->addSeconds(FmsRetryPolicy::SCHEDULE[0]), $row->next_attempt_at);

        // Sesudah gangguan reda (jam disinkronkan), baris yang sama terkirim dengan isi yang sama.
        Carbon::setTestNow(now()->addSeconds(FmsRetryPolicy::SCHEDULE[0] + 1));
        $this->sendOutbox();

        $this->assertSame(FmsOutbox::STATUS_SENT, $row->fresh()->status);
        $this->assertSame($this->fmsRequests[0]['request']->body(), $this->fmsRequests[1]['request']->body());
    }

    public function test_401_kredensial_salah_tetap_gagal_menurut_kontrak(): void
    {
        $trx = $this->queueSale();
        $this->enableFmsSync(['staging']);
        $this->fmsResponder = fn () => Http::response(['error' => ['code' => 'AUTH_FAILED']], 401);

        $report = $this->sendOutbox();

        $this->assertSame(1, $report->failed);
        $this->assertSame(FmsOutbox::STATUS_FAILED, $this->saleRow($trx)->fresh()->status);
        $this->assertArrayHasKey('staging', $report->halted);
    }

    public function test_jam_melenceng_menunda_sisa_baris_target_pada_eksekusi_yang_sama(): void
    {
        foreach (range(1, 5) as $ignored) {
            $this->queueSale();
        }
        $this->enableFmsSync(['staging']);
        $this->fmsResponder = fn () => Http::response(['error' => ['code' => 'TIMESTAMP_SKEW']], 401);

        $report = $this->sendOutbox();

        $this->assertCount(FmsOutboxSender::CIRCUIT_THRESHOLD, $this->fmsRequests, 'jam melenceng berlaku untuk semua baris: tidak ada gunanya mengirim sisanya');
        $this->assertSame(2, $report->deferred);
        $this->assertArrayHasKey('staging', $report->halted);
        $this->assertSame(0, FmsOutbox::sales()->withStatus(FmsOutbox::STATUS_FAILED)->count(), 'tidak ada baris yang dihanguskan');
    }

    // ------------------------------------------------------------------ KS-4: 200/201 tanpa nomor kwitansi

    /** @return array<string, array{0: int, 1: mixed}> */
    public static function responsesWithoutReceipt(): array
    {
        return [
            '201 data kosong' => [201, ['data' => []]],
            '201 tanpa data' => [201, ['ok' => true]],
            '200 nomor tidak sah' => [200, ['data' => ['receipt_number' => "bukan nomor\n<script>"]]],
            '201 bukan JSON' => [201, '<html>ok</html>'],
        ];
    }

    #[DataProvider('responsesWithoutReceipt')]
    public function test_200_atau_201_tanpa_nomor_kwitansi_bukan_terkirim_melainkan_perlu_ditinjau_dan_tidak_diulang(int $status, mixed $body): void
    {
        $trx = $this->queueSale();
        $this->enableFmsSync(['staging']);
        $this->fmsResponder = fn () => Http::response($body, $status);

        $report = $this->sendOutbox();

        $this->assertSame(1, $report->unconfirmed);
        $this->assertSame(0, $report->sent + $report->replayed);
        $row = $this->saleRow($trx)->fresh();
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->status);
        $this->assertSame(FmsOutbox::REASON_FMS_NO_RECEIPT, $row->alasan_kode);
        $this->assertNull($row->receipt_number);
        $this->assertNull($row->sent_at, 'bukan terkirim');
        $this->assertNull($row->next_attempt_at, 'tidak diulang: FMS idempoten, jawabannya sama');
        $this->assertNull($row->locked_until);
        $this->assertSame($status, $row->last_http_status);
        $this->assertSame(1, $row->attempts);
        $this->assertStringContainsString('kwitansi', (string) $row->alasan_catatan);
        $this->assertStringNotContainsString('script', (string) $row->alasan_catatan.(string) $row->last_error, 'isi respons tidak disimpan');

        Carbon::setTestNow(now()->addDays(3));
        $this->sendOutbox();
        $this->assertCount(1, $this->fmsRequests, 'perlu_ditinjau tidak dikirim lagi');
    }

    public function test_baris_tanpa_kwitansi_tetap_terlihat_di_filter_alasan_halaman_admin(): void
    {
        $this->assertContains(FmsOutbox::REASON_FMS_NO_RECEIPT, FmsOutbox::knownReasons());
    }

    public function test_pembayaran_ganda_sesudah_respons_tanpa_kwitansi_tetap_menghasilkan_entri_tinjauan(): void
    {
        $buyer = $this->makeUser('student');
        $this->fmsPromo();
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
        $oldCode = $trx->code;
        $newCode = $this->applyPromoTo($buyer, $oldCode);
        $this->pay($newCode, '135000.00')->assertOk();
        $this->enableFmsSync(['staging']);
        $this->fmsResponder = fn () => Http::response(['data' => []], 201);
        $this->sendOutbox();

        $this->pay($oldCode, '150000.00')->assertOk()->assertJson(['result' => 'duplicate_payment']);

        $this->assertSame(FmsOutbox::REASON_FMS_NO_RECEIPT, $this->saleRow($trx)->fresh()->alasan_kode, 'alasan dari respons FMS tidak ditimpa');
        $this->assertCount(1, $this->reviewRows($trx), 'FMS sudah memproses penjualan ini: uang yang masuk dua kali tetap tercatat');
    }
}
