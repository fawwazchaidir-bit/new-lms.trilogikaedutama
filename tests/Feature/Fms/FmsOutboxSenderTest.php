<?php

namespace Tests\Feature\Fms;

use App\Models\Enrollment;
use App\Models\FmsOutbox;
use App\Models\Transaction;
use App\Models\TransactionCode;
use App\Services\Fms\FmsOutboxSender;
use App\Services\Fms\FmsSendReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-2 (D8): pengirim outbox. Transaksi dilunasi lewat alur NYATA (webhook Midtrans palsu) sehingga barisnya dibuat observer;
 * FMS adalah Http::fake yang memverifikasi tanda tangan seperti server FMS. Tidak ada jaringan sungguhan.
 */
class FmsOutboxSenderTest extends TestCase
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

    private function sendOutbox(?int $limit = null, array $only = [], bool $dry = false): FmsSendReport
    {
        return app(FmsOutboxSender::class)->run($limit, $only, $dry);
    }

    /** @param  callable(Request, string, int): mixed  $responder */
    private function respond(callable $responder): void
    {
        $this->fmsResponder = \Closure::fromCallable($responder);
    }

    // ------------------------------------------------------------------------------------------------------- sukses

    public function test_201_dikirim_ke_tiap_target_dengan_kredensial_dan_tanda_tangan_target_itu(): void
    {
        $trx = $this->queueSale();
        $this->enableFmsSync();

        $report = $this->sendOutbox();

        $this->assertSame(2, $report->sent);
        $this->assertCount(2, $this->fmsRequests);

        foreach ($this->fmsRequests as $entry) {
            $request = $entry['request'];
            $row = $this->saleRow($trx, $entry['target']);

            $this->assertSignedFor($request, $entry['target']);
            $this->assertSame($row->payload_json, $request->body(), 'byte persis payload beku');
            $this->assertSame('lms-tx:'.$trx->id, $this->headerOf($request, 'Idempotency-Key'));
            $this->assertStringStartsWith($entry['target'] === 'staging' ? 'https://fms-staging.' : 'https://fms-produksi.', $request->url());
        }

        foreach (['staging' => 'LMS-2027-000001', 'produksi' => 'LMS-2027-000002'] as $target => $receipt) {
            $row = $this->saleRow($trx, $target)->fresh();

            $this->assertSame(FmsOutbox::STATUS_SENT, $row->status);
            $this->assertSame($receipt, $row->receipt_number);
            $this->assertSame(1, $row->attempts);
            $this->assertSame(201, $row->last_http_status);
            $this->assertEquals(now(), $row->sent_at);
            $this->assertNull($row->next_attempt_at);
            $this->assertNull($row->locked_until);
            $this->assertNull($row->last_error);
            $this->assertNull($row->last_reason);
            $this->assertSame(hash('sha256', $row->payload_json), $row->payload_sha256, 'payload beku tidak berubah');
        }

        $this->assertSame(1, Enrollment::where('user_id', $trx->user_id)->count(), 'pelunasan dan akses tidak terpengaruh pengirim');
    }

    public function test_200_pengiriman_ulang_idempoten_ditandai_terkirim(): void
    {
        $trx = $this->queueSale();
        $this->enableFmsSync(['staging']);
        $this->respond(fn () => Http::response(['data' => ['receipt_number' => 'LMS-2027-000777']], 200, ['Idempotent-Replay' => 'true']));

        $report = $this->sendOutbox();

        $this->assertSame(0, $report->sent);
        $this->assertSame(1, $report->replayed);
        $row = $this->saleRow($trx)->fresh();
        $this->assertSame(FmsOutbox::STATUS_SENT, $row->status);
        $this->assertSame('LMS-2027-000777', $row->receipt_number);
        $this->assertSame(200, $row->last_http_status);
    }

    public function test_baris_terkirim_tidak_dikirim_lagi(): void
    {
        $this->queueSale();
        $this->enableFmsSync();
        $this->sendOutbox();
        Carbon::setTestNow(now()->addDays(3));

        $report = $this->sendOutbox();

        $this->assertSame(0, $report->attempted());
        $this->assertCount(2, $this->fmsRequests, 'tiap target hanya sekali');
    }

    // ------------------------------------------------------------------------------------------------ 422, 400/401/403

    /** @return array<string, array{0: mixed, 1: string, 2: ?string}> */
    public static function rejections(): array
    {
        return [
            'PERIOD_CLOSED' => [['error' => ['code' => 'VALIDATION', 'reason' => 'PERIOD_CLOSED', 'message' => 'Periode ditutup', 'requestId' => 'r1']], 'PERIOD_CLOSED', 'PERIOD_CLOSED'],
            'PRODUCT_CODE_UNKNOWN' => [['error' => ['reason' => 'PRODUCT_CODE_UNKNOWN']], 'PRODUCT_CODE_UNKNOWN', 'PRODUCT_CODE_UNKNOWN'],
            'AMOUNT_MISMATCH' => [['error' => ['reason' => 'AMOUNT_MISMATCH']], 'AMOUNT_MISMATCH', 'AMOUNT_MISMATCH'],
            'AMOUNT_OVER_LIMIT' => [['error' => ['reason' => 'AMOUNT_OVER_LIMIT']], 'AMOUNT_OVER_LIMIT', 'AMOUNT_OVER_LIMIT'],
            'ACCESS_PERIOD_INVALID' => [['error' => ['reason' => 'ACCESS_PERIOD_INVALID']], 'ACCESS_PERIOD_INVALID', 'ACCESS_PERIOD_INVALID'],
            'BEFORE_START_DATE' => [['error' => ['reason' => 'BEFORE_START_DATE']], 'BEFORE_START_DATE', 'BEFORE_START_DATE'],
            'reason tidak dikenal' => [['error' => ['reason' => 'ALASAN_BARU_FMS']], 'FMS_REJECTED', 'ALASAN_BARU_FMS'],
            'tanpa reason, hanya code' => [['error' => ['code' => 'IDEMPOTENCY_KEY_REUSED']], 'FMS_REJECTED', 'IDEMPOTENCY_KEY_REUSED'],
            'tanpa isi' => [[], 'FMS_REJECTED', null],
            'reason berisi teks bebas tidak disimpan' => [['error' => ['reason' => "Nama Pembeli <script>\nrahasia"]], 'FMS_REJECTED', null],
        ];
    }

    #[DataProvider('rejections')]
    public function test_422_tidak_di_retry_dan_menjadi_perlu_ditinjau_dengan_alasan_dari_fms(array $body, string $alasanKode, ?string $lastReason): void
    {
        $trx = $this->queueSale();
        $this->enableFmsSync(['staging']);
        $this->respond(fn () => Http::response($body, 422));

        $report = $this->sendOutbox();

        $this->assertSame(1, $report->rejected);
        $row = $this->saleRow($trx)->fresh();
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->status);
        $this->assertSame($alasanKode, $row->alasan_kode);
        $this->assertSame($lastReason, $row->last_reason);
        $this->assertSame(422, $row->last_http_status);
        $this->assertNull($row->next_attempt_at, 'tidak dijadwalkan ulang');
        $this->assertNull($row->locked_until);
        $this->assertSame(1, $row->attempts);
        $this->assertStringContainsString('HTTP 422', (string) $row->alasan_catatan);
        $this->assertStringNotContainsString('script', (string) $row->alasan_catatan.(string) $row->last_reason);
        $this->assertStringNotContainsString('Nama Pembeli', (string) $row->alasan_catatan);

        // Berhari-hari kemudian: tidak pernah dikirim ulang.
        Carbon::setTestNow(now()->addDays(5));
        $this->sendOutbox();
        $this->assertCount(1, $this->fmsRequests);
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->fresh()->status);
    }

    #[DataProvider('failedStatuses')]
    public function test_400_401_403_menjadi_gagal_dan_berhenti(int $status, string $code): void
    {
        $trx = $this->queueSale();
        $this->enableFmsSync(['staging']);
        $this->respond(fn () => Http::response(['error' => ['code' => $code, 'message' => 'x']], $status));

        $report = $this->sendOutbox();

        $this->assertSame(1, $report->failed);
        $row = $this->saleRow($trx)->fresh();
        $this->assertSame(FmsOutbox::STATUS_FAILED, $row->status);
        $this->assertSame($status, $row->last_http_status);
        $this->assertSame($code, $row->last_reason);
        $this->assertNull($row->next_attempt_at);
        $this->assertNull($row->locked_until);
        $this->assertStringContainsString('HTTP '.$status, (string) $row->alasan_catatan);

        Carbon::setTestNow(now()->addDays(3));
        $this->sendOutbox();
        $this->assertCount(1, $this->fmsRequests, 'gagal = berhenti sampai konfigurasi diperbaiki');
    }

    /** @return array<string, array{0: int, 1: string}> */
    public static function failedStatuses(): array
    {
        return [
            '400 kunci idempotensi' => [400, 'IDEMPOTENCY_KEY_INVALID'],
            '401 tanda tangan' => [401, 'AUTH_FAILED'],
            '403 scope' => [403, 'FORBIDDEN'],
        ];
    }

    public function test_401_menghentikan_sisa_baris_target_itu_tetapi_target_lain_jalan_terus(): void
    {
        $first = $this->queueSale();
        $second = $this->queueSale();
        $this->enableFmsSync();
        $this->respond(fn (Request $request, string $target) => $target === 'staging'
            ? Http::response(['error' => ['code' => 'AUTH_FAILED']], 401)
            : self::created());

        $report = $this->sendOutbox();

        $this->assertSame(FmsOutbox::STATUS_FAILED, $this->saleRow($first, 'staging')->fresh()->status);
        $this->assertSame(FmsOutbox::STATUS_SENT, $this->saleRow($first, 'produksi')->fresh()->status);
        $this->assertSame(FmsOutbox::STATUS_SENT, $this->saleRow($second, 'produksi')->fresh()->status);

        $untouched = $this->saleRow($second, 'staging')->fresh();
        $this->assertSame(FmsOutbox::STATUS_PENDING, $untouched->status, 'kunci yang salah tidak menghanguskan baris lain');
        $this->assertSame(0, $untouched->attempts);
        $this->assertNull($untouched->locked_until);
        $this->assertSame(1, $report->deferred);
        $this->assertArrayHasKey('staging', $report->halted);
        $this->assertArrayNotHasKey('produksi', $report->halted);
        $this->assertCount(3, $this->fmsRequests);
    }

    public function test_400_pada_satu_baris_tidak_menghentikan_baris_lain(): void
    {
        $first = $this->queueSale();
        $second = $this->queueSale();
        $this->enableFmsSync(['staging']);
        $this->respond(fn (Request $request, string $target, int $nth) => $nth === 1 ? Http::response(['error' => ['code' => 'IDEMPOTENCY_KEY_INVALID']], 400) : self::created($nth));

        $report = $this->sendOutbox();

        $this->assertSame(FmsOutbox::STATUS_FAILED, $this->saleRow($first)->fresh()->status);
        $this->assertSame(FmsOutbox::STATUS_SENT, $this->saleRow($second)->fresh()->status);
        $this->assertSame([1, 1], [$report->failed, $report->sent]);
    }

    // ----------------------------------------------------------------------------------------------------------- retry

    /** @return array<string, array{0: string, 1: ?int}> */
    public static function transientFailures(): array
    {
        return [
            '500' => ['status:500', 500],
            '502' => ['status:502', 502],
            '503' => ['status:503', 503],
            '504' => ['status:504', 504],
            '429' => ['status:429', 429],
            '409 sedang diproses' => ['status:409', 409],
            'timeout' => ['timeout', null],
            'koneksi gagal' => ['connect', null],
            'galat tak terduga di klien' => ['throw', null],
        ];
    }

    private function failing(string $mode): \Closure
    {
        return function (Request $request) use ($mode) {
            if (str_starts_with($mode, 'status:')) {
                return Http::response(['error' => ['code' => 'GANGGUAN']], (int) substr($mode, 7));
            }

            throw match ($mode) {
                'timeout' => self::timeoutError($request),
                'connect' => new \GuzzleHttp\Exception\ConnectException('cURL error 7: Failed to connect to fms-staging.example.test port 443', new \GuzzleHttp\Psr7\Request('POST', $request->url())),
                default => new \RuntimeException('galat tak terduga '.$request->body()),
            };
        };
    }

    #[DataProvider('transientFailures')]
    public function test_gangguan_sementara_menjadwalkan_ulang_dan_tidak_menjadi_gagal(string $mode, ?int $status): void
    {
        $trx = $this->queueSale();
        $this->enableFmsSync(['staging']);
        $this->respond($this->failing($mode));

        $report = $this->sendOutbox();

        $this->assertSame(1, $report->retry);
        $row = $this->saleRow($trx)->fresh();
        $this->assertSame(FmsOutbox::STATUS_PENDING, $row->status);
        $this->assertSame(1, $row->attempts);
        $this->assertSame($status, $row->last_http_status);
        $this->assertEquals(now()->addMinute(), $row->next_attempt_at, 'gagal pertama: 1 menit');
        $this->assertNull($row->locked_until);
        $this->assertNull($row->sent_at);
        $this->assertNull($row->receipt_number);
        $this->assertNotNull($row->last_error);
        $this->assertStringNotContainsString('example.test', (string) $row->last_error, 'pesan galat jaringan tidak disimpan');
        $this->assertStringNotContainsString('lms_transaction_id', (string) $row->last_error);
    }

    public function test_jadwal_jeda_1_mnt_5_mnt_30_mnt_2_jam_6_jam_lalu_harian(): void
    {
        $trx = $this->queueSale();
        $this->enableFmsSync(['staging']);
        $this->respond(fn () => Http::response([], 503));

        $expected = [60, 300, 1800, 7200, 21600, 86400, 86400, 86400];

        foreach ($expected as $index => $delay) {
            $before = count($this->fmsRequests);

            $this->sendOutbox();

            $this->assertCount($before + 1, $this->fmsRequests, 'percobaan ke-'.($index + 1));
            $row = $this->saleRow($trx)->fresh();
            $this->assertSame($index + 1, $row->attempts);
            $this->assertEquals(now()->addSeconds($delay), $row->next_attempt_at, 'jeda sesudah percobaan ke-'.($index + 1));

            // Satu detik sebelum jatuh tempo: belum dikirim.
            Carbon::setTestNow(now()->addSeconds($delay - 1));
            $early = $this->sendOutbox();
            $this->assertCount($before + 1, $this->fmsRequests, 'belum jatuh tempo');
            $this->assertSame(0, $early->skippedLocked, 'belum jatuh tempo: bukan kandidat sama sekali');

            Carbon::setTestNow(now()->addSecond());
        }
    }

    public function test_409_dan_429_menghormati_retry_after(): void
    {
        $first = $this->queueSale();
        $second = $this->queueSale();
        $third = $this->queueSale();
        $this->enableFmsSync(['staging']);
        $this->respond(fn (Request $request, string $target, int $nth) => match ($nth) {
            1 => Http::response(['error' => ['code' => 'IDEMPOTENCY_IN_PROGRESS']], 409, ['Retry-After' => '7']),
            2 => Http::response(['error' => ['code' => 'RATE_LIMITED']], 429, ['Retry-After' => '90']),
            3 => Http::response([], 503, ['Retry-After' => 'Wed, 13 Jan 2027 03:10:00 GMT']),
            default => self::created($nth),
        });

        $this->sendOutbox();

        $this->assertEquals(now()->addSeconds(7), $this->saleRow($first)->fresh()->next_attempt_at, '409: ikuti Retry-After');
        $this->assertSame('IDEMPOTENCY_IN_PROGRESS', $this->saleRow($first)->fresh()->last_reason);
        $this->assertEquals(now()->addSeconds(90), $this->saleRow($second)->fresh()->next_attempt_at, '429: hormati Retry-After');
        $this->assertEquals(now()->addSeconds(600), $this->saleRow($third)->fresh()->next_attempt_at, 'tanggal HTTP');

        // 6 detik: belum; 7 detik: baris pertama dicoba lagi (dan berhasil), baris lain belum.
        Carbon::setTestNow(now()->addSeconds(6));
        $this->sendOutbox();
        $this->assertCount(3, $this->fmsRequests);

        Carbon::setTestNow(now()->addSecond());
        $this->sendOutbox();
        $this->assertCount(4, $this->fmsRequests);
        $this->assertSame(FmsOutbox::STATUS_SENT, $this->saleRow($first)->fresh()->status);
        $this->assertSame(FmsOutbox::STATUS_PENDING, $this->saleRow($second)->fresh()->status);
    }

    public function test_fms_mati_lalu_hidup_lagi_terkirim_sekali_dengan_isi_sama_dan_nonce_tanda_tangan_baru(): void
    {
        $trx = $this->queueSale();
        $this->enableFmsSync(['staging']);
        $this->respond(fn (Request $request, string $target, int $nth) => match ($nth) {
            1 => throw self::timeoutError($request),
            2 => Http::response([], 503),
            default => self::created($nth),
        });

        foreach ([60, 300, 0] as $wait) {
            $this->sendOutbox();
            Carbon::setTestNow(now()->addSeconds($wait));
        }

        // FMS hidup lagi dan masih ada eksekusi cron berikutnya: tidak ada kiriman tambahan.
        foreach (range(1, 3) as $ignored) {
            $this->sendOutbox();
            Carbon::setTestNow(now()->addDay());
        }

        $requests = array_map(fn (array $entry) => $entry['request'], $this->fmsRequests);
        $this->assertCount(3, $requests, 'dua gagal + satu berhasil, lalu berhenti');

        $row = $this->saleRow($trx)->fresh();
        $this->assertSame(FmsOutbox::STATUS_SENT, $row->status);
        $this->assertSame(3, $row->attempts);

        foreach ($requests as $request) {
            $this->assertSame($row->payload_json, $request->body(), 'isi sama persis di tiap percobaan');
            $this->assertSame('lms-tx:'.$trx->id, $this->headerOf($request, 'Idempotency-Key'));
            $this->assertSignedFor($request, 'staging');
        }

        $this->assertCount(3, array_unique(array_map(fn (Request $r) => $this->headerOf($r, 'X-FMS-Nonce'), $requests)), 'nonce baru');
        $this->assertCount(3, array_unique(array_map(fn (Request $r) => $this->headerOf($r, 'X-FMS-Signature'), $requests)), 'tanda tangan baru');
    }

    public function test_pemutus_gangguan_beruntun_menunda_sisa_baris_target_dan_tidak_menghabiskan_percobaan(): void
    {
        foreach (range(1, 5) as $ignored) {
            $this->queueSale();
        }
        $this->enableFmsSync(['staging']);
        $this->respond(fn (Request $request) => throw self::timeoutError($request));

        $report = $this->sendOutbox();

        $this->assertCount(FmsOutboxSender::CIRCUIT_THRESHOLD, $this->fmsRequests, 'FMS mati tidak menahan eksekusi dengan 25 timeout berurutan');
        $this->assertSame(FmsOutboxSender::CIRCUIT_THRESHOLD, $report->retry);
        $this->assertSame(5 - FmsOutboxSender::CIRCUIT_THRESHOLD, $report->deferred);
        $this->assertArrayHasKey('staging', $report->halted);

        $untouched = FmsOutbox::sales()->where('target', 'staging')->where('attempts', 0)->get();
        $this->assertCount(2, $untouched);
        $this->assertTrue($untouched->every(fn (FmsOutbox $row) => $row->status === FmsOutbox::STATUS_PENDING && $row->locked_until === null));
    }

    // ------------------------------------------------------------------------------------------- tidak pernah dikirim

    public function test_saklar_mati_tidak_ada_permintaan_ke_fms(): void
    {
        $this->queueSale();
        $this->enableFmsSync();
        config(['fms.sync_enabled' => false]);

        $report = $this->sendOutbox();

        $this->assertTrue($report->disabled);
        $this->assertNoFmsRequests();
        $this->assertSame(2, FmsOutbox::sales()->withStatus(FmsOutbox::STATUS_PENDING)->count(), 'baris tetap menunggu');
    }

    public function test_bawaan_config_saklar_mati_dan_tanpa_kredensial_tidak_ada_permintaan(): void
    {
        $this->queueSale();
        // Tanpa memasang apa pun: config bawaan repo (saklar mati, kredensial kosong).
        config(['fms.sync_enabled' => false, 'fms.connections' => ['staging' => ['url' => null, 'key_id' => null, 'secret' => null], 'produksi' => ['url' => null, 'key_id' => null, 'secret' => null]]]);

        $this->sendOutbox();

        $this->assertNoFmsRequests();
    }

    public function test_target_tanpa_kredensial_lengkap_tidak_dikirimi_dan_dilaporkan(): void
    {
        $trx = $this->queueSale();
        $this->enableFmsSync(['staging', 'produksi'], without: ['produksi']);

        $report = $this->sendOutbox();

        $this->assertSame(['staging'], array_map(fn (array $r) => $r['target'], $this->fmsRequests));
        $this->assertArrayHasKey('produksi', $report->unusable);
        $this->assertSame(FmsOutbox::STATUS_SENT, $this->saleRow($trx, 'staging')->fresh()->status);
        $this->assertSame(FmsOutbox::STATUS_PENDING, $this->saleRow($trx, 'produksi')->fresh()->status, 'terkumpul, belum dikirim');
        $this->assertSame(0, $this->saleRow($trx, 'produksi')->fresh()->attempts);
    }

    public function test_setengah_kredensial_tidak_cukup(): void
    {
        $this->queueSale();
        $this->enableFmsSync(['staging']);
        config(['fms.connections.staging.secret' => '']);

        $this->sendOutbox();
        $this->assertNoFmsRequests();

        config(['fms.connections.staging' => $this->fmsCredentials['staging'], 'fms.connections.staging.key_id' => ' ']);
        $this->sendOutbox();
        $this->assertNoFmsRequests();
    }

    public function test_mode_bayangan_hanya_target_di_send_targets_dikirimi(): void
    {
        $trx = $this->queueSale();
        $this->enableFmsSync(['staging']);

        $report = $this->sendOutbox();

        $this->assertSame(['staging'], array_map(fn (array $r) => $r['target'], $this->fmsRequests));
        $this->assertSame(FmsOutbox::STATUS_PENDING, $this->saleRow($trx, 'produksi')->fresh()->status, 'produksi tetap terkumpul di outbox');
        $this->assertSame([], $report->unusable);
    }

    public function test_url_tidak_sah_tidak_dikirimi(): void
    {
        $this->queueSale();
        $this->enableFmsSync(['staging']);
        config(['fms.connections.staging.url' => 'https://pengguna:sandi@fms-staging.example.test/api/integration/v1/lms-sales']);

        $report = $this->sendOutbox();

        $this->assertNoFmsRequests();
        $this->assertArrayHasKey('staging', $report->unusable);
    }

    public function test_hanya_baris_sale_menunggu_yang_dikirim_review_gagal_terkirim_dan_perlu_ditinjau_tidak_pernah(): void
    {
        $first = $this->queueSale();
        $second = $this->queueSale();
        $this->enableFmsSync();

        $this->saleRow($first, 'staging')->update(['status' => FmsOutbox::STATUS_NEEDS_REVIEW, 'alasan_kode' => FmsOutbox::REASON_MANUAL_PAYMENT, 'next_attempt_at' => null]);
        $this->saleRow($first, 'produksi')->update(['status' => FmsOutbox::STATUS_FAILED, 'next_attempt_at' => null]);
        $this->saleRow($second, 'staging')->update(['status' => FmsOutbox::STATUS_SENT, 'sent_at' => now(), 'next_attempt_at' => null]);
        // Entri tinjauan (A1-b) tidak pernah dikirim, bahkan bila statusnya (salah) menunggu dan jatuh tempo.
        $this->saleRow($second, 'produksi')->update(['kind' => FmsOutbox::KIND_REVIEW, 'target' => FmsOutbox::TARGET_REVIEW, 'dedupe_key' => 'dup:X', 'status' => FmsOutbox::STATUS_PENDING, 'next_attempt_at' => now()->subDay()]);
        FmsOutbox::create(['transaction_id' => $second->id, 'target' => 'staging', 'kind' => FmsOutbox::KIND_REVIEW, 'dedupe_key' => 'dup:Y', 'status' => FmsOutbox::STATUS_PENDING, 'order_id' => 'KODE-Y', 'next_attempt_at' => now()->subDay(), 'payload_json' => '{"a":1}']);

        $report = $this->sendOutbox();

        $this->assertNoFmsRequests();
        $this->assertSame(0, $report->attempted());
        $this->assertSame(0, $report->skippedLocked, 'bukan sekadar gagal diklaim: baris itu memang tidak dipilih sebagai kandidat');
    }

    // --------------------------------------------------------------------------------------------- pemeriksaan ulang

    public function test_pemeriksaan_ulang_memindahkan_baris_yang_kini_bertanda_tinjauan_dan_tidak_mengirimnya(): void
    {
        $trx = $this->queueSale();
        $this->enableFmsSync(['staging']);
        // Lewat query builder (tanpa event model): yang diuji pemeriksaan ulang di pengirim, bukan observer.
        DB::table('transactions')->where('id', $trx->id)->update(['needs_review_at' => now(), 'needs_review_note' => '[2027-01-13 10:00] Nominal tidak cocok.']);

        $report = $this->sendOutbox();

        $this->assertNoFmsRequests();
        $this->assertSame(1, $report->held);
        $row = $this->saleRow($trx)->fresh();
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->status);
        $this->assertSame(FmsOutbox::REASON_NEEDS_REVIEW, $row->alasan_kode);
        $this->assertSame(0, $row->attempts, 'tidak pernah dicoba');
        $this->assertNull($row->next_attempt_at);
        $this->assertNull($row->locked_until);
    }

    public function test_pemeriksaan_ulang_pembayaran_ganda_manual_dan_batas_nominal(): void
    {
        $dup = $this->queueSale();
        $manual = $this->queueSale();
        $big = $this->queueSale();
        $this->enableFmsSync(['staging']);

        TransactionCode::create(['transaction_id' => $dup->id, 'code' => 'TRX-KODE-LAMA-1', 'amount' => 150000, 'settled_at' => now(), 'settled_outcome' => TransactionCode::OUTCOME_DUPLICATE]);
        DB::table('transactions')->where('id', $manual->id)->update(['payment_type' => 'manual']);
        config(['fms.order_limit' => 100000]);

        $report = $this->sendOutbox();

        $this->assertNoFmsRequests();
        $this->assertSame(3, $report->held);
        $this->assertSame(FmsOutbox::REASON_DUPLICATE_PAYMENT, $this->saleRow($dup)->fresh()->alasan_kode);
        $this->assertSame(FmsOutbox::REASON_MANUAL_PAYMENT, $this->saleRow($manual)->fresh()->alasan_kode);
        $this->assertSame(FmsOutbox::REASON_OVER_LIMIT, $this->saleRow($big)->fresh()->alasan_kode);
    }

    public function test_payload_beku_yang_berubah_atau_hilang_tidak_dikirim(): void
    {
        $changed = $this->queueSale();
        $missing = $this->queueSale();
        $this->enableFmsSync(['staging']);

        DB::table('fms_outbox')->where('id', $this->saleRow($changed)->id)->update(['payload_json' => '{"diubah":true}']);
        DB::table('fms_outbox')->where('id', $this->saleRow($missing)->id)->update(['payload_json' => null, 'payload_sha256' => null]);

        $report = $this->sendOutbox();

        $this->assertNoFmsRequests();
        $this->assertSame(2, $report->held);
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $this->saleRow($changed)->fresh()->status);
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $this->saleRow($missing)->fresh()->status);
    }

    public function test_terkirim_tetap_dicatat_walau_transaksi_ditandai_tinjauan_selagi_permintaan_berjalan(): void
    {
        $trx = $this->queueSale();
        $this->enableFmsSync(['staging']);
        $this->respond(function (Request $request, string $target, int $nth) use ($trx) {
            // D3 menandai transaksi (webhook pembayaran ganda tiba) tepat selagi FMS memproses penjualan ini.
            Transaction::findOrFail($trx->id)->update(['needs_review_at' => now(), 'needs_review_note' => '[2027-01-13 10:00] Nominal Midtrans tidak cocok.']);

            return self::created($nth);
        });

        $this->sendOutbox();

        $row = $this->saleRow($trx)->fresh();
        $this->assertSame(FmsOutbox::STATUS_SENT, $row->status, 'FMS sudah memegang kwitansinya: tercatat terkirim, bukan tertahan');
        $this->assertSame('LMS-2027-000001', $row->receipt_number);
        $this->assertStringContainsString('bersamaan dengan penandaan tinjauan', (string) $row->alasan_catatan);
        $this->assertCount(1, $this->reviewRows($trx), 'penandaan tetap menghasilkan entri tinjauan');
        $this->assertCount(1, $this->fmsRequests);
    }

    // ------------------------------------------------------------------------------------------------- klaim dan batas

    public function test_dua_eksekusi_tumpang_tindih_tidak_mengirim_baris_yang_sama_dua_kali(): void
    {
        $first = $this->queueSale();
        $second = $this->queueSale();
        $this->enableFmsSync(['staging']);

        $nested = null;
        $this->respond(function (Request $request, string $target, int $nth) use (&$nested) {
            // Selagi eksekusi pertama menunggu jawaban baris pertama, eksekusi kedua (cron menit berikutnya) berjalan.
            if ($nth === 1) {
                $nested = $this->sendOutbox();
            }

            return self::created($nth);
        });

        $outer = $this->sendOutbox();

        $this->assertNotNull($nested);
        $this->assertCount(2, $this->fmsRequests, 'dua baris, masing-masing sekali');
        $this->assertSame(1, $nested->sent, 'eksekusi kedua tidak menyentuh baris yang sedang diklaim; ia mengirim baris lain');
        $this->assertSame(1, $outer->skippedLocked, 'eksekusi pertama melewati baris yang sudah dikirim eksekusi kedua');
        $this->assertSame(1, $outer->sent);

        $transactionIds = array_map(fn (array $r) => $this->headerOf($r['request'], 'Idempotency-Key'), $this->fmsRequests);
        $this->assertEqualsCanonicalizing(['lms-tx:'.$first->id, 'lms-tx:'.$second->id], $transactionIds);
        $this->assertSame([1, 1], [$this->saleRow($first)->fresh()->attempts, $this->saleRow($second)->fresh()->attempts]);
    }

    public function test_klaim_yang_masih_berlaku_dilewati_dan_klaim_yang_kedaluwarsa_diambil_lagi(): void
    {
        $trx = $this->queueSale();
        $this->enableFmsSync(['staging']);
        $row = $this->saleRow($trx);

        $row->update(['locked_until' => now()->addSeconds(30)]);
        $this->sendOutbox();
        $this->assertNoFmsRequests('klaim eksekusi lain masih berlaku');

        // Proses pengirim yang mati meninggalkan klaim; sesudah masa klaim lewat, baris diambil lagi (FMS idempoten).
        Carbon::setTestNow(now()->addSeconds(31));
        $this->sendOutbox();
        $this->assertCount(1, $this->fmsRequests);
        $this->assertSame(FmsOutbox::STATUS_SENT, $row->fresh()->status);
    }

    public function test_klaim_bersyarat_hanya_dimenangkan_satu_pemanggil(): void
    {
        $trx = $this->queueSale();
        $this->enableFmsSync(['staging']);
        $row = $this->saleRow($trx);
        $claim = new \ReflectionMethod(FmsOutboxSender::class, 'claim');
        $sender = app(FmsOutboxSender::class);

        $first = $claim->invoke($sender, $row->id);
        Carbon::setTestNow(now()->addSecond()); // jam berjalan: tanpa syarat klaim, UPDATE kedua pasti mengubah nilai dan "menang"
        $second = $claim->invoke($sender, $row->id);

        $this->assertNotNull($first, 'pemanggil pertama memenangkan klaim');
        $this->assertNotNull($first->locked_until);
        $this->assertNull($second, 'pemanggil kedua (eksekusi yang tumpang tindih) kalah selama klaim berlaku');

        // Klaim tidak pernah berhasil untuk baris yang belum jatuh tempo, bukan menunggu, atau bukan penjualan.
        $set = fn (array $values) => DB::table('fms_outbox')->where('id', $row->id)->update($values);

        $set(['locked_until' => null, 'next_attempt_at' => now()->addMinute()]);
        $this->assertNull($claim->invoke($sender, $row->id), 'belum jatuh tempo');

        $set(['next_attempt_at' => now(), 'status' => FmsOutbox::STATUS_NEEDS_REVIEW]);
        $this->assertNull($claim->invoke($sender, $row->id), 'perlu_ditinjau');

        $set(['status' => FmsOutbox::STATUS_PENDING, 'kind' => FmsOutbox::KIND_REVIEW]);
        $this->assertNull($claim->invoke($sender, $row->id), 'entri tinjauan');

        $set(['kind' => FmsOutbox::KIND_SALE]);
        $this->assertNotNull($claim->invoke($sender, $row->id), 'baris yang sah dapat diklaim');
    }

    public function test_klaim_dilepas_sesudah_percobaan_dan_masa_klaim_melebihi_batas_waktu_permintaan(): void
    {
        $trx = $this->queueSale();
        $this->enableFmsSync(['staging']);
        $lockDuringRequest = null;
        $this->respond(function (Request $request, string $target, int $nth) use ($trx, &$lockDuringRequest) {
            $lockDuringRequest = $this->saleRow($trx)->fresh()->locked_until;

            return Http::response([], 503);
        });

        $this->sendOutbox();

        $this->assertNotNull($lockDuringRequest, 'baris diklaim selama permintaan');
        $this->assertTrue($lockDuringRequest->greaterThan(now()->addSeconds(12)), 'masa klaim lebih panjang dari batas waktu permintaan (12 dtk)');
        $this->assertNull($this->saleRow($trx)->fresh()->locked_until, 'dilepas sesudah hasil dicatat');
    }

    public function test_galat_tak_terduga_pada_satu_baris_tidak_menghentikan_baris_lain_dan_pesannya_tidak_dicatat(): void
    {
        $first = $this->queueSale();
        $second = $this->queueSale();
        $this->enableFmsSync(['staging']);
        $calls = 0;
        $this->partialMock(\App\Services\Fms\FmsOutboxWriter::class, function ($mock) use (&$calls) {
            $mock->shouldReceive('recheckBeforeSend')->andReturnUsing(function () use (&$calls) {
                if (++$calls === 1) {
                    throw new \RuntimeException('galat dengan data pembeli rahasia.pembeli@example.org');
                }

                return true;
            });
        });

        $report = app(FmsOutboxSender::class)->run();

        $this->assertSame(1, $report->errors);
        $this->assertSame(1, $report->sent, 'baris berikutnya tetap diproses');
        $this->assertCount(1, $this->fmsRequests);
        $this->assertSame(FmsOutbox::STATUS_SENT, $this->saleRow($second)->fresh()->status);

        $broken = $this->saleRow($first)->fresh();
        $this->assertSame(FmsOutbox::STATUS_PENDING, $broken->status, 'tidak berubah');
        $this->assertSame(0, $broken->attempts);
        $this->assertNotNull($broken->locked_until, 'klaim lepas sendiri sesudah masa klaim');

        $this->assertNotEmpty(array_filter($this->loggedLines, fn (string $line) => str_contains($line, 'fms.send_row_error') && str_contains($line, 'RuntimeException')));
        $this->assertLogsAreClean(['rahasia.pembeli@example.org', 'galat dengan data pembeli']);
    }

    public function test_batas_baris_per_eksekusi(): void
    {
        foreach (range(1, 3) as $ignored) {
            $this->queueSale();
        }
        $this->enableFmsSync(['staging']);

        $this->sendOutbox(2);
        $this->assertCount(2, $this->fmsRequests);

        $this->sendOutbox(2);
        $this->assertCount(3, $this->fmsRequests);
        $this->assertSame(3, FmsOutbox::sales()->where('target', 'staging')->withStatus(FmsOutbox::STATUS_SENT)->count());
    }

    public function test_batas_bawaan_dari_config_dan_urutan_paling_lama_dulu(): void
    {
        $transactions = [$this->queueSale(), $this->queueSale(), $this->queueSale()];
        $this->enableFmsSync(['staging']);
        config(['fms.batch_size' => 2]);

        $this->sendOutbox();

        $sent = FmsOutbox::sales()->where('target', 'staging')->withStatus(FmsOutbox::STATUS_SENT)->pluck('transaction_id')->all();
        $this->assertEqualsCanonicalizing([$transactions[0]->id, $transactions[1]->id], $sent);
    }

    public function test_opsi_target_membatasi_eksekusi(): void
    {
        $this->queueSale();
        $this->enableFmsSync();

        $report = $this->sendOutbox(null, ['produksi', 'tidak-ada']);

        $this->assertSame(['produksi'], array_map(fn (array $r) => $r['target'], $this->fmsRequests));
        $this->assertSame(['tidak-ada'], $report->ignoredTargets);
    }

    // ----------------------------------------------------------------------------------------------------------- dry-run

    public function test_dry_run_tidak_mengirim_dan_tidak_mengubah_baris(): void
    {
        $this->queueSale();
        $held = $this->queueSale();
        $this->enableFmsSync();
        DB::table('transactions')->where('id', $held->id)->update(['needs_review_at' => now(), 'needs_review_note' => 'Nominal tidak cocok.']);

        $before = FmsOutbox::orderBy('id')->get()->map->getAttributes()->all();
        Carbon::setTestNow(now()->addMinutes(5));

        $report = $this->sendOutbox(null, [], true);

        $this->assertNoFmsRequests();
        $this->assertSame($before, FmsOutbox::orderBy('id')->get()->map->getAttributes()->all(), 'tidak ada kolom yang berubah (termasuk attempts, locked_until, status, updated_at)');
        $this->assertSame(2, $report->wouldSend);
        $this->assertSame(2, $report->wouldHold);
        $this->assertSame(['produksi' => 2, 'staging' => 2], $report->pendingByTarget);
    }

    // ----------------------------------------------------------------------------------------- checkout tidak terhambat

    public function test_pelunasan_tidak_terhambat_saat_fms_mati_dan_tidak_menyentuh_jaringan_fms(): void
    {
        $this->enableFmsSync();
        $this->respond(fn (Request $request) => throw self::timeoutError($request));

        $buyer = $this->makeUser('student');
        $course = $this->fmsCourse();
        $trx = $this->checkoutCourse($buyer, $course);
        $this->pay($trx->code, '150000.00')->assertOk()->assertJson(['result' => 'paid']);

        $this->assertSame('paid', $trx->fresh()->status);
        $this->assertSame(1, Enrollment::where('user_id', $buyer->id)->where('course_id', $course->id)->count(), 'akses diberikan');
        $this->assertCount(2, $this->saleRows($trx), 'baris outbox tercatat');
        $this->assertNoFmsRequests('jalur checkout dan pelunasan tidak pernah memanggil FMS');
        $this->assertOnlyMidtransCalls();
    }

    public function test_pelunasan_manual_admin_dan_sinkron_tidak_menyentuh_fms_walau_saklar_menyala(): void
    {
        $this->enableFmsSync();
        $this->respond(fn () => Http::response([], 500));

        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        $trx = $this->pendingTransaction($buyer, $this->fmsCourse());

        $this->actingAs($admin);
        \Livewire\Livewire::test(\App\Livewire\Admin\TransactionManager::class)
            ->call('openStatusModal', $trx->id)
            ->set('newStatus', 'paid')
            ->set('statusNote', 'uji')
            ->call('updateStatus');

        $this->assertSame('paid', $trx->fresh()->status);
        $this->assertNoFmsRequests();
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $this->saleRow($trx)->status, 'pelunasan manual: perlu ditinjau (MANUAL_PAYMENT)');

        $this->sendOutbox();
        $this->assertNoFmsRequests('perlu_ditinjau tidak pernah dikirim');
    }

    // ---------------------------------------------------------------------------------------------------------- log aman

    public function test_log_dan_kolom_galat_tidak_memuat_rahasia_key_id_host_atau_data_pembeli(): void
    {
        $buyer = $this->makeUser('student');
        foreach ([$buyer, null, null, null] as $owner) {
            $this->queueSale(buyer: $owner);
        }
        $this->enableFmsSync(['staging']);
        $this->respond(fn (Request $request, string $target, int $nth) => match ($nth) {
            1 => throw self::timeoutError($request),
            2 => Http::response(['error' => ['code' => 'VALIDATION', 'reason' => 'PERIOD_CLOSED', 'message' => 'Pembeli '.$buyer->email]], 422),
            3 => Http::response(['error' => ['code' => 'AUTH_FAILED', 'message' => 'Key '.$this->fmsCredentials['staging']['key_id']]], 401),
            default => self::created($nth),
        });
        $this->sendOutbox();
        Carbon::setTestNow(now()->addDay());
        $this->respond(fn (Request $request, string $target, int $nth) => self::created($nth));
        $this->sendOutbox();

        $forbidden = array_merge($this->secretNeedles(), [$buyer->email, $buyer->name, 'Pembeli '.$buyer->email]);
        $this->assertNotEmpty($this->loggedLines, 'ada yang dicatat (penolakan 422/401)');
        $this->assertLogsAreClean($forbidden);

        foreach (FmsOutbox::all() as $row) {
            $columns = implode(' ', array_filter([$row->last_error, $row->last_reason, $row->alasan_catatan]));

            foreach ($forbidden as $needle) {
                $this->assertStringNotContainsString((string) $needle, $columns);
            }
        }
    }
}
