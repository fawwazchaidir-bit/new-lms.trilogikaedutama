<?php

namespace Tests\Feature\Fms\Concerns;

use App\Models\FmsOutbox;
use App\Models\Transaction;
use App\Services\Fms\FmsSignature;
use Closure;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request as PsrRequest;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

/**
 * Pembantu tes pengirim FMS (L-2): "FMS tiruan" lewat Http::fake (tidak ada jaringan sungguhan) bersama Midtrans palsu dari
 * SimulatesMidtransPayments, supaya satu tes dapat melunasi transaksi lewat alur nyata (webhook) lalu menjalankan pengirim.
 *
 * Semua nilai jelas palsu: host .example.test, Key ID dan rahasia dummy. Dua target punya kredensial BERBEDA supaya tes dapat
 * membuktikan target A tidak pernah memakai rahasia target B.
 */
trait FakesFmsServer
{
    use SimulatesMidtransPayments;

    protected string $stagingUrl = 'https://fms-staging.example.test/api/integration/v1/lms-sales';

    protected string $produksiUrl = 'https://fms-produksi.example.test/api/integration/v1/lms-sales';

    /** @var array<string, array{url: string, key_id: string, secret: string}> */
    protected array $fmsCredentials = [];

    /** Permintaan yang sampai ke host FMS tiruan, berurutan: ['target' => ..., 'request' => Request]. */
    protected array $fmsRequests = [];

    /** Isi log (pesan + konteks, JSON) yang tercatat sejak fakeFms(). */
    protected array $loggedLines = [];

    /** Penjawab FMS tiruan: fn (Request $request, string $target, int $nth): mixed. Bawaan: 201 dengan nomor kwitansi. */
    protected ?Closure $fmsResponder = null;

    protected function setUpFms(): void
    {
        $this->setUpFmsPayments();

        $this->fmsCredentials = [
            'staging' => ['url' => $this->stagingUrl, 'key_id' => 'fmsk_0123456789abcdef0123', 'secret' => 'fmss_STAGING-palsu-uji-satu'],
            'produksi' => ['url' => $this->produksiUrl, 'key_id' => 'fmsk_fedcba98765432100123', 'secret' => 'fmss_PRODUKSI-palsu-uji-dua'],
        ];
    }

    /** Pasang saklar dan kredensial kedua target (kecuali yang disebut di $without). */
    protected function enableFmsSync(array $sendTargets = ['staging', 'produksi'], array $without = []): void
    {
        $connections = [];

        foreach ($this->fmsCredentials as $target => $credential) {
            $connections[$target] = in_array($target, $without, true) ? ['url' => null, 'key_id' => null, 'secret' => null] : $credential;
        }

        config([
            'fms.sync_enabled' => true,
            'fms.targets' => ['staging', 'produksi'],
            'fms.send_targets' => $sendTargets,
            'fms.connections' => $connections,
            'fms.http_timeout' => 12,
            'fms.batch_size' => 25,
        ]);
    }

    /**
     * Ganti seluruh Http dengan satu pemalsu yang menjawab Midtrans (status order) dan FMS tiruan. Dipanggil SETELAH
     * setUpFms() dan sebelum alur pembayaran/pengiriman yang ingin diamati; permintaan sebelumnya tidak ikut tercatat.
     */
    protected function fakeFms(?Closure $responder = null): void
    {
        $this->fmsResponder = $responder;
        $this->fmsRequests = [];
        $this->loggedLines = [];

        Http::swap(new Factory);
        Http::fake(function (Request $request) {
            $this->outbound[] = $request->url();

            if (preg_match('#/v2/(.+)/status$#', $request->url(), $m)) {
                $orderId = urldecode($m[1]);

                return isset($this->orders[$orderId])
                    ? Http::response($this->orders[$orderId], 200)
                    : Http::response(['status_code' => '404', 'status_message' => "Transaction doesn't exist."], 404);
            }

            $host = (string) parse_url($request->url(), PHP_URL_HOST);
            $target = match ($host) {
                'fms-staging.example.test' => 'staging',
                'fms-produksi.example.test' => 'produksi',
                default => null,
            };

            if ($target === null) {
                return Http::response([], 200);
            }

            $this->fmsRequests[] = ['target' => $target, 'request' => $request];
            $nth = count($this->fmsRequests);

            if ($this->fmsResponder !== null) {
                return ($this->fmsResponder)($request, $target, $nth);
            }

            return self::created($nth);
        });

        Event::listen(MessageLogged::class, function (MessageLogged $event) {
            $this->loggedLines[] = $event->level.' '.$event->message.' '.json_encode($event->context, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        });
    }

    protected static function created(int $nth = 1): \GuzzleHttp\Promise\PromiseInterface
    {
        return Http::response(['data' => ['receipt_number' => sprintf('LMS-2027-%06d', $nth)]], 201);
    }

    /** Timeout seperti yang dilaporkan cURL (memuat URL, supaya tes dapat membuktikan pesan galat tidak disimpan). */
    protected static function timeoutError(Request $request): ConnectException
    {
        return new ConnectException('cURL error 28: Operation timed out after 12001 milliseconds with 0 bytes received for '.$request->url(), new PsrRequest('POST', $request->url()));
    }

    // ------------------------------------------------------------------------------------------------------------ data

    /** Transaksi kursus tunggal yang dilunasi lewat webhook sungguhan: tiap target mendapat satu baris 'sale' menunggu. */
    protected function queueSale(string $gross = '150000.00', array $courseAttributes = [], ?\App\Models\User $buyer = null): Transaction
    {
        $buyer ??= $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse($courseAttributes));
        $this->pay($trx->code, $gross)->assertOk();

        return $trx->fresh();
    }

    protected function saleRow(Transaction|int $transaction, string $target = 'staging'): FmsOutbox
    {
        return $this->saleRows($transaction)->firstWhere('target', $target);
    }

    // ------------------------------------------------------------------------------------------------------- pemeriksaan

    /** Header permintaan sebagai string (header di Http::fake berupa daftar nilai). */
    protected function headerOf(Request $request, string $name): string
    {
        return (string) ($request->header($name)[0] ?? '');
    }

    /**
     * Verifikasi seperti server FMS: tanda tangan dihitung ulang dari header dan badan MENTAH dengan rahasia target ini, dan
     * TIDAK cocok bila dihitung dengan rahasia target lain.
     */
    protected function assertSignedFor(Request $request, string $target): void
    {
        $credential = $this->fmsCredentials[$target];
        $other = $this->fmsCredentials[$target === 'staging' ? 'produksi' : 'staging'];

        $path = (string) parse_url($request->url(), PHP_URL_PATH);
        $timestamp = $this->headerOf($request, 'X-FMS-Timestamp');
        $nonce = $this->headerOf($request, 'X-FMS-Nonce');
        $signature = $this->headerOf($request, 'X-FMS-Signature');

        $this->assertSame($credential['key_id'], $this->headerOf($request, 'X-FMS-Key'));
        $this->assertSame('POST', $request->method());
        $this->assertSame($signature, FmsSignature::sign($credential['secret'], 'POST', $path, [], $timestamp, $nonce, $request->body()), 'tanda tangan cocok dengan rahasia target');
        $this->assertNotSame($signature, FmsSignature::sign($other['secret'], 'POST', $path, [], $timestamp, $nonce, $request->body()), 'tidak cocok dengan rahasia target lain');
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{16,64}$/', $nonce);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $signature);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_.:-]{8,128}$/', $this->headerOf($request, 'Idempotency-Key'));
    }

    /** Tidak ada satu pun permintaan ke host FMS (permintaan ke Midtrans tidak dihitung). */
    protected function assertNoFmsRequests(string $message = 'tidak boleh ada permintaan ke FMS'): void
    {
        $this->assertSame([], array_map(fn (array $r) => $r['target'], $this->fmsRequests), $message);
    }

    /** Seluruh log yang tercatat tidak memuat satu pun dari nilai terlarang (rahasia, Key ID, host, data pembeli). */
    protected function assertLogsAreClean(array $forbidden): void
    {
        $joined = implode("\n", $this->loggedLines);

        foreach (array_filter($forbidden) as $needle) {
            $this->assertStringNotContainsString((string) $needle, $joined, 'log memuat nilai yang tidak boleh dicatat');
        }
    }

    /** Nilai yang tidak boleh muncul di log, keluaran perintah, atau halaman: rahasia, Key ID lengkap, host FMS. */
    protected function secretNeedles(): array
    {
        $needles = ['example.test'];

        foreach ($this->fmsCredentials as $credential) {
            $needles[] = $credential['secret'];
            $needles[] = $credential['key_id'];
        }

        return $needles;
    }
}
