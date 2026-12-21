<?php

namespace Tests\Feature\Fms;

use App\Models\FmsOutbox;
use App\Services\Fms\FmsClient;
use App\Services\Fms\FmsSendResult;
use App\Services\Fms\FmsSignature;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * L-2: klien HTTP FMS. Satu permintaan per percobaan, badan beku apa adanya, tanda tangan FMS1-HMAC-SHA256 baru tiap percobaan
 * dengan Idempotency-Key yang sama, klasifikasi respons menurut kontrak bagian 3. Tanpa jaringan (Http::fake) dan tanpa database.
 */
class FmsClientTest extends TestCase
{
    private const URL = 'https://fms-staging.example.test/api/integration/v1/lms-sales';

    private const KEY = 'fmsk_0123456789abcdef0123';

    private const SECRET = 'fmss_STAGING-palsu-uji-satu';

    /** Badan beku dengan unicode, tanda petik, dan garis miring: harus terkirim byte demi byte. */
    private const BODY = '{"event":"sale.paid","lms_transaction_id":4567,"buyer":{"name":"Pembeli Uji é/ü","email":"uji@example.test"},"items":[{"title":"Kelas \"Uji\" & <Satu>/2"}]}';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2027-01-13 03:00:00', 'UTC'));
        config([
            'fms.connections.staging' => ['url' => self::URL, 'key_id' => self::KEY, 'secret' => self::SECRET],
            'fms.connections.produksi' => ['url' => 'https://fms-produksi.example.test/api/integration/v1/lms-sales', 'key_id' => 'fmsk_fedcba98765432100123', 'secret' => 'fmss_PRODUKSI-palsu-uji-dua'],
            'fms.http_timeout' => 12,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function row(int $transactionId = 4567): FmsOutbox
    {
        return new FmsOutbox(['transaction_id' => $transactionId, 'target' => 'staging', 'payload_json' => self::BODY]);
    }

    private function client(string $target = 'staging'): FmsClient
    {
        $client = FmsClient::forTarget($target);
        $this->assertNotNull($client);

        return $client;
    }

    public function test_header_badan_dan_tanda_tangan_sesuai_skema_fms(): void
    {
        Http::fake(['*' => Http::response(['data' => ['receipt_number' => 'LMS-2027-000123']], 201)]);

        $result = $this->client()->send($this->row());

        $this->assertTrue($result->isSent());
        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) {
            $this->assertSame(self::URL, $request->url());
            $this->assertSame('POST', $request->method());
            $this->assertSame(self::BODY, $request->body(), 'badan = payload_json beku, byte persis, tanpa serialisasi ulang');
            $this->assertSame(self::KEY, $request->header('X-FMS-Key')[0]);
            $this->assertSame('1799809200', $request->header('X-FMS-Timestamp')[0]);
            $this->assertSame('lms-tx:4567', $request->header('Idempotency-Key')[0]);
            $this->assertStringContainsString('application/json', $request->header('Content-Type')[0]);
            $this->assertStringContainsString('application/json', $request->header('Accept')[0]);

            $nonce = $request->header('X-FMS-Nonce')[0];
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{16,64}$/', $nonce);
            $this->assertSame(
                FmsSignature::sign(self::SECRET, 'POST', '/api/integration/v1/lms-sales', [], 1799809200, $nonce, self::BODY),
                $request->header('X-FMS-Signature')[0]
            );

            return true;
        });
    }

    public function test_setiap_percobaan_memakai_nonce_dan_tanda_tangan_baru_dengan_isi_dan_kunci_idempotensi_sama(): void
    {
        Http::fake(['*' => Http::response([], 503)]);

        $row = $this->row();
        $this->client()->send($row);
        Carbon::setTestNow(Carbon::now()->addMinute());
        $this->client()->send($row);

        $requests = collect(Http::recorded())->map(fn (array $pair) => $pair[0])->values();
        $this->assertCount(2, $requests);

        $this->assertSame($requests[0]->body(), $requests[1]->body(), 'isi sama persis');
        $this->assertSame(self::BODY, $requests[1]->body());
        $this->assertSame($requests[0]->header('Idempotency-Key'), $requests[1]->header('Idempotency-Key'));
        $this->assertSame(['lms-tx:4567'], $requests[1]->header('Idempotency-Key'));
        $this->assertNotSame($requests[0]->header('X-FMS-Nonce'), $requests[1]->header('X-FMS-Nonce'), 'nonce baru');
        $this->assertNotSame($requests[0]->header('X-FMS-Signature'), $requests[1]->header('X-FMS-Signature'), 'tanda tangan baru');
        $this->assertNotSame($requests[0]->header('X-FMS-Timestamp'), $requests[1]->header('X-FMS-Timestamp'));
    }

    public function test_kredensial_target_terpisah_target_a_hanya_memakai_rahasia_a(): void
    {
        Http::fake(['*' => Http::response([], 201)]);

        $this->client('staging')->send($this->row());
        $this->client('produksi')->send($this->row());

        [$staging, $produksi] = collect(Http::recorded())->map(fn (array $pair) => $pair[0])->all();

        $this->assertSame('https://fms-staging.example.test/api/integration/v1/lms-sales', $staging->url());
        $this->assertSame('https://fms-produksi.example.test/api/integration/v1/lms-sales', $produksi->url());
        $this->assertSame('fmsk_0123456789abcdef0123', $staging->header('X-FMS-Key')[0]);
        $this->assertSame('fmsk_fedcba98765432100123', $produksi->header('X-FMS-Key')[0]);

        foreach ([[$staging, 'fmss_STAGING-palsu-uji-satu', 'fmss_PRODUKSI-palsu-uji-dua'], [$produksi, 'fmss_PRODUKSI-palsu-uji-dua', 'fmss_STAGING-palsu-uji-satu']] as [$request, $own, $other]) {
            $args = ['POST', '/api/integration/v1/lms-sales', [], $request->header('X-FMS-Timestamp')[0], $request->header('X-FMS-Nonce')[0], $request->body()];
            $this->assertSame($request->header('X-FMS-Signature')[0], FmsSignature::sign($own, ...$args));
            $this->assertNotSame($request->header('X-FMS-Signature')[0], FmsSignature::sign($other, ...$args));
        }
    }

    public function test_path_yang_ditandatangani_adalah_path_url_termasuk_prefiks(): void
    {
        config(['fms.connections.staging.url' => 'https://fms-staging.example.test/fms/api/integration/v1/lms-sales/']);
        Http::fake(['*' => Http::response([], 201)]);

        $this->client()->send($this->row());

        Http::assertSent(function (Request $request) {
            $this->assertSame('https://fms-staging.example.test/fms/api/integration/v1/lms-sales', $request->url());
            $this->assertSame(
                FmsSignature::sign(self::SECRET, 'POST', '/fms/api/integration/v1/lms-sales', [], $request->header('X-FMS-Timestamp')[0], $request->header('X-FMS-Nonce')[0], self::BODY),
                $request->header('X-FMS-Signature')[0]
            );

            return true;
        });
    }

    // ------------------------------------------------------------------------------------------------ klasifikasi respons

    /** @return array<string, array{0: int, 1: array, 2: array, 3: string, 4: ?string, 5: ?int}> status, body, headers, kind, reason, retryAfter */
    public static function responses(): array
    {
        return [
            '201 kwitansi dibuat' => [201, ['data' => ['receipt_number' => 'LMS-2027-000123']], [], FmsSendResult::SENT, null, null],
            '200 pengiriman ulang idempoten' => [200, ['data' => ['receipt_number' => 'LMS-2027-000123']], ['Idempotent-Replay' => 'true'], FmsSendResult::SENT, null, null],
            '422 reason PERIOD_CLOSED' => [422, ['error' => ['code' => 'VALIDATION', 'reason' => 'PERIOD_CLOSED']], [], FmsSendResult::REJECTED, 'PERIOD_CLOSED', null],
            '422 reason di tingkat atas' => [422, ['reason' => 'PRODUCT_CODE_UNKNOWN'], [], FmsSendResult::REJECTED, 'PRODUCT_CODE_UNKNOWN', null],
            '422 hanya code' => [422, ['error' => ['code' => 'IDEMPOTENCY_KEY_REUSED']], [], FmsSendResult::REJECTED, 'IDEMPOTENCY_KEY_REUSED', null],
            '422 reason tak aman dibuang' => [422, ['error' => ['reason' => "bad reason\nwith spaces <b>"]], [], FmsSendResult::REJECTED, null, null],
            '422 tanpa isi' => [422, [], [], FmsSendResult::REJECTED, null, null],
            '400 kunci idempotensi salah' => [400, ['error' => ['code' => 'IDEMPOTENCY_KEY_INVALID']], [], FmsSendResult::FAILED, 'IDEMPOTENCY_KEY_INVALID', null],
            '401 tanda tangan salah' => [401, ['error' => ['code' => 'AUTH_FAILED']], [], FmsSendResult::FAILED, 'AUTH_FAILED', null],
            '403 scope kurang' => [403, ['error' => ['code' => 'FORBIDDEN']], [], FmsSendResult::FAILED, 'FORBIDDEN', null],
            '404 endpoint salah' => [404, [], [], FmsSendResult::FAILED, null, null],
            '413 terlalu besar' => [413, ['error' => ['code' => 'PAYLOAD_TOO_LARGE']], [], FmsSendResult::FAILED, 'PAYLOAD_TOO_LARGE', null],
            '302 redirect tidak diikuti' => [302, [], ['Location' => 'https://lain.example.test/'], FmsSendResult::FAILED, null, null],
            '409 sedang diproses' => [409, ['error' => ['code' => 'IDEMPOTENCY_IN_PROGRESS']], ['Retry-After' => '7'], FmsSendResult::RETRY, 'IDEMPOTENCY_IN_PROGRESS', 7],
            '429 batas laju' => [429, ['error' => ['code' => 'RATE_LIMITED']], ['Retry-After' => '45'], FmsSendResult::RETRY, 'RATE_LIMITED', 45],
            '429 tanpa Retry-After' => [429, [], [], FmsSendResult::RETRY, null, null],
            '500' => [500, [], [], FmsSendResult::RETRY, null, null],
            '502' => [502, [], [], FmsSendResult::RETRY, null, null],
            '503 dengan Retry-After' => [503, ['error' => ['code' => 'INTEGRATION_DISABLED']], ['Retry-After' => '120'], FmsSendResult::RETRY, 'INTEGRATION_DISABLED', 120],
            '504' => [504, [], [], FmsSendResult::RETRY, null, null],
            '408' => [408, [], [], FmsSendResult::RETRY, null, null],
            '202 tak ada di kontrak diulang' => [202, [], [], FmsSendResult::RETRY, null, null],
            '429 Retry-After bukan angka dibuang' => [429, [], ['Retry-After' => 'segera'], FmsSendResult::RETRY, null, null],
            '429 Retry-After tanggal HTTP' => [429, [], ['Retry-After' => 'Wed, 13 Jan 2027 03:05:00 GMT'], FmsSendResult::RETRY, null, 300],
            '429 Retry-After berlebihan dibatasi 24 jam' => [429, [], ['Retry-After' => '999999'], FmsSendResult::RETRY, null, 86400],
            '429 Retry-After 0 dibatasi 1 detik' => [429, [], ['Retry-After' => '0'], FmsSendResult::RETRY, null, 1],
        ];
    }

    #[DataProvider('responses')]
    public function test_klasifikasi_respons_menurut_kontrak(int $status, array $body, array $headers, string $kind, ?string $reason, ?int $retryAfter): void
    {
        Http::fake(['*' => Http::response($body, $status, $headers)]);

        $result = $this->client()->send($this->row());

        $this->assertSame($kind, $result->kind);
        $this->assertSame($status, $result->httpStatus);
        $this->assertSame($reason, $result->reason);
        $this->assertSame($retryAfter, $result->retryAfter);
        Http::assertSentCount(1); // satu permintaan per percobaan: tanpa retry dan tanpa mengikuti redirect
    }

    public function test_201_dan_200_membawa_nomor_kwitansi_dan_penanda_pengiriman_ulang(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push(['data' => ['receipt_number' => 'LMS-2027-000123']], 201)
            ->push(['data' => ['receipt_number' => 'LMS-2027-000123']], 200)
            ->push(['data' => ['receipt_number' => "bukan nomor\n<script>"]], 201)
            ->push('<html>ok</html>', 201), ]);

        $first = $this->client()->send($this->row());
        $again = $this->client()->send($this->row());
        $unsafe = $this->client()->send($this->row());
        $noJson = $this->client()->send($this->row());

        $this->assertSame('LMS-2027-000123', $first->receiptNumber);
        $this->assertFalse($first->replay);
        $this->assertSame('LMS-2027-000123', $again->receiptNumber);
        $this->assertTrue($again->replay, '200 = permintaan yang sama pernah diterima');
        $this->assertNull($unsafe->receiptNumber, 'nomor yang tidak aman tidak disimpan');
        // Tanpa nomor kwitansi yang terbaca bukan 'terkirim' (KS-4): perlu ditinjau, tidak diulang.
        $this->assertFalse($unsafe->isSent());
        $this->assertTrue($unsafe->isUnconfirmed());
        $this->assertFalse($noJson->isSent());
        $this->assertTrue($noJson->isUnconfirmed());
        $this->assertNull($noJson->receiptNumber);
    }

    public function test_respons_bukan_json_tidak_menjatuhkan_klien(): void
    {
        Http::fake(['*' => Http::response('<html><body>Bad Gateway</body></html>', 502)]);

        $result = $this->client()->send($this->row());

        $this->assertTrue($result->isRetry());
        $this->assertSame(502, $result->httpStatus);
        $this->assertNull($result->reason);
        $this->assertSame('HTTP 502', $result->error);
    }

    public function test_timeout_dan_koneksi_gagal_menjadi_retry_tanpa_membocorkan_pesan_galat(): void
    {
        $calls = 0;
        Http::fake(['*' => function (Request $request) use (&$calls) {
            $calls++;
            $message = $calls === 1
                ? 'cURL error 28: Operation timed out after 12001 milliseconds for '.$request->url()
                : 'cURL error 6: Could not resolve host: fms-staging.example.test';

            throw new \GuzzleHttp\Exception\ConnectException($message, new \GuzzleHttp\Psr7\Request('POST', $request->url()));
        }]);

        $timeout = $this->client()->send($this->row());
        $dns = $this->client()->send($this->row());

        foreach ([[$timeout, 'timeout'], [$dns, 'koneksi gagal']] as [$result, $label]) {
            $this->assertTrue($result->isRetry());
            $this->assertNull($result->httpStatus);
            $this->assertSame($label, $result->error, 'hanya golongan galat, bukan pesan cURL (memuat host/URL)');
            $this->assertTrue($result->isTransportProblem());
        }
    }

    public function test_hanya_penolakan_401_dan_403_dianggap_masalah_kredensial_dan_hanya_gangguan_dianggap_transport(): void
    {
        $auth = new FmsSendResult(FmsSendResult::FAILED, 401);
        $bad = new FmsSendResult(FmsSendResult::FAILED, 400);
        $limit = new FmsSendResult(FmsSendResult::RETRY, 429);
        $busy = new FmsSendResult(FmsSendResult::RETRY, 409);

        $this->assertTrue($auth->isAuthProblem());
        $this->assertTrue((new FmsSendResult(FmsSendResult::FAILED, 403))->isAuthProblem());
        $this->assertFalse($bad->isAuthProblem(), '400 bisa khusus satu baris: tidak menghentikan target');
        $this->assertTrue($limit->isTransportProblem());
        $this->assertFalse($busy->isTransportProblem(), '409 hanya berarti sedang diproses');
        $this->assertTrue((new FmsSendResult(FmsSendResult::RETRY, 503))->isTransportProblem());
        $this->assertFalse((new FmsSendResult(FmsSendResult::REJECTED, 422))->isTransportProblem());
    }

    // ------------------------------------------------------------------------------------------------ kredensial dan URL

    /** @return array<string, array{0: array<string, ?string>, 1: ?string}> */
    public static function connections(): array
    {
        $ok = ['url' => 'https://fms.example.test/api/integration/v1/lms-sales', 'key_id' => 'fmsk_0123456789abcdef0123', 'secret' => 'fmss_palsu'];

        return [
            'lengkap dengan https' => [$ok, null],
            'tanpa URL' => [['url' => null] + $ok, 'kredensial belum lengkap (URL, Key ID, dan rahasia)'],
            'tanpa Key ID' => [['key_id' => ''] + $ok, 'kredensial belum lengkap (URL, Key ID, dan rahasia)'],
            'tanpa rahasia' => [['secret' => null] + $ok, 'kredensial belum lengkap (URL, Key ID, dan rahasia)'],
            'http diizinkan di lingkungan testing (produksi: lihat tes berikutnya)' => [['url' => 'http://fms.example.test/api/integration/v1/lms-sales'] + $ok, null],
            'userinfo ditolak' => [['url' => 'https://user:pass@fms.example.test/api/integration/v1/lms-sales'] + $ok, 'URL tidak boleh memuat userinfo, query, atau fragmen'],
            'query ditolak' => [['url' => 'https://fms.example.test/api/integration/v1/lms-sales?x=1'] + $ok, 'URL tidak boleh memuat userinfo, query, atau fragmen'],
            'fragmen ditolak' => [['url' => 'https://fms.example.test/api/integration/v1/lms-sales#a'] + $ok, 'URL tidak boleh memuat userinfo, query, atau fragmen'],
            'bukan URL' => [['url' => 'fms.example.test/lms-sales'] + $ok, 'kredensial belum lengkap (URL, Key ID, dan rahasia)'],
        ];
    }

    #[DataProvider('connections')]
    public function test_target_yang_tidak_dapat_dipakai_dilaporkan_tanpa_nilai_dan_tidak_membuat_klien(array $connection, ?string $problem): void
    {
        config(['fms.connections.staging' => $connection]);

        // Di lingkungan testing http diizinkan (host lokal/pengembangan); kasus produksi diuji terpisah di bawah.
        $this->assertSame($problem, FmsClient::problem('staging'));
        $this->assertSame($problem === null, FmsClient::forTarget('staging') !== null);

        if ($problem !== null) {
            $this->assertStringNotContainsString('pass', $problem);
            $this->assertStringNotContainsString('example.test', $problem);
        }
    }

    public function test_di_produksi_http_polos_ke_host_publik_ditolak_tetapi_host_lokal_boleh(): void
    {
        $this->app['env'] = 'production';

        config(['fms.connections.staging' => ['url' => 'http://fms.example.test/api/integration/v1/lms-sales', 'key_id' => 'fmsk_0123456789abcdef0123', 'secret' => 'fmss_palsu']]);
        $this->assertSame('URL harus https', FmsClient::problem('staging'));
        $this->assertNull(FmsClient::forTarget('staging'));

        config(['fms.connections.staging.url' => 'http://127.0.0.1:8351/api/integration/v1/lms-sales']);
        $this->assertNull(FmsClient::problem('staging'), 'FMS tiruan lokal untuk bukti manual');

        config(['fms.connections.staging.url' => 'https://fms.example.test/api/integration/v1/lms-sales']);
        $this->assertNull(FmsClient::problem('staging'));
    }

    public function test_target_tidak_dikenal_tidak_punya_klien(): void
    {
        $this->assertNull(FmsClient::forTarget('tidak-ada'));
        $this->assertSame('kredensial belum lengkap (URL, Key ID, dan rahasia)', FmsClient::problem('tidak-ada'));
    }
}
