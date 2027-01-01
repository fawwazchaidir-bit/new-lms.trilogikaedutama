<?php

namespace Tests\Feature\Fms;

use App\Services\Fms\FmsClient;
use App\Services\Fms\FmsReceiptEmailCodes;
use App\Services\Fms\FmsReceiptPdfResult;
use App\Services\Fms\FmsSignature;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request as PsrRequest;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Fms\Concerns\FakesFmsReceiptPdf;
use Tests\TestCase;

/**
 * L-8 email (L8-2): FmsClient::receiptPdf(). GET bertanda tangan FMS1 dengan badan kosong, tanpa Idempotency-Key, hasil terklasifikasi,
 * tidak pernah melempar dan tidak pernah mencatat. Tanpa jaringan (Http::fake) dan tanpa database.
 */
class FmsReceiptPdfClientTest extends TestCase
{
    use FakesFmsReceiptPdf;

    private const URL = 'https://fms-staging.example.test/api/integration/v1/lms-sales';

    private const NOMOR = 'KW-LMS-2027-000123';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2027-01-13 03:00:00', 'UTC'));
        $this->fmsCredentials = [
            'staging' => ['url' => self::URL, 'key_id' => 'fmsk_0123456789abcdef0123', 'secret' => 'fmss_STAGING-palsu-uji-satu'],
            'produksi' => ['url' => 'https://fms-produksi.example.test/api/integration/v1/lms-sales', 'key_id' => 'fmsk_fedcba98765432100123', 'secret' => 'fmss_PRODUKSI-palsu-uji-dua'],
        ];
        config(['fms.connections' => $this->fmsCredentials, 'fms.http_timeout' => 12]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function client(string $target = 'staging'): FmsClient
    {
        $client = FmsClient::forTarget($target);
        $this->assertNotNull($client);

        return $client;
    }

    /** Ganti seluruh Http dengan pemalsu baru yang menjawab semua permintaan dengan $respons (Http::fake kedua tidak menimpa stub pertama). */
    private function jawab(mixed $respons): void
    {
        Http::swap(new Factory);
        Http::fake(['*' => $respons]);
    }

    /** @return list<Request> */
    private function permintaan(): array
    {
        return collect(Http::recorded())->map(fn (array $pair) => $pair[0])->values()->all();
    }

    // ---------------------------------------------------------------------------------------------------- permintaan

    public function test_get_bertanda_tangan_fms1_badan_kosong_tanpa_idempotency_key(): void
    {
        Http::fake(['*' => $this->fmsPdfResponse(self::NOMOR)]);

        $hasil = $this->client()->receiptPdf(4567);

        $this->assertTrue($hasil->isOk());
        Http::assertSentCount(1);
        [$request] = $this->permintaan();

        $this->assertSame(self::URL.'/4567/pdf', $request->url());
        $this->assertSignedGetFor($request, 'staging', 4567);
        $this->assertSame('1799809200', $request->header('X-FMS-Timestamp')[0]);
        $this->assertSame(FmsClient::USER_AGENT, $request->header('User-Agent')[0]);
        $this->assertStringContainsString('application/json', $request->header('Accept')[0]);

        // Hash badan kosong: sha256 string kosong, persis seperti klien contoh FMS untuk GET.
        $this->assertSame('e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855', hash('sha256', $request->body()));
        $kanonik = FmsSignature::canonicalString('GET', '/api/integration/v1/lms-sales/4567/pdf', [], '1799809200', $request->header('X-FMS-Nonce')[0], '');
        $this->assertStringEndsWith("\ne3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855", $kanonik);
        $this->assertStringContainsString("\nGET\n/api/integration/v1/lms-sales/4567/pdf\n\n", $kanonik, 'metode GET, path tanpa query, query kanonik kosong');
    }

    public function test_setiap_permintaan_memakai_nonce_dan_tanda_tangan_baru(): void
    {
        Http::fake(['*' => $this->fmsPdfResponse(self::NOMOR)]);

        $this->client()->receiptPdf(4567);
        Carbon::setTestNow(Carbon::now()->addMinute());
        $this->client()->receiptPdf(4567);

        [$a, $b] = $this->permintaan();

        $this->assertNotSame($a->header('X-FMS-Nonce'), $b->header('X-FMS-Nonce'), 'nonce baru');
        $this->assertNotSame($a->header('X-FMS-Signature'), $b->header('X-FMS-Signature'), 'tanda tangan baru');
        $this->assertNotSame($a->header('X-FMS-Timestamp'), $b->header('X-FMS-Timestamp'));
        $this->assertSignedGetFor($a, 'staging', 4567);
        $this->assertSignedGetFor($b, 'staging', 4567);
    }

    public function test_kredensial_target_terpisah_target_a_hanya_memakai_rahasia_a(): void
    {
        Http::fake(['*' => $this->fmsPdfResponse(self::NOMOR)]);

        $this->client('staging')->receiptPdf(4567);
        $this->client('produksi')->receiptPdf(4567);

        [$staging, $produksi] = $this->permintaan();

        $this->assertSame('https://fms-staging.example.test/api/integration/v1/lms-sales/4567/pdf', $staging->url());
        $this->assertSame('https://fms-produksi.example.test/api/integration/v1/lms-sales/4567/pdf', $produksi->url());
        $this->assertSignedGetFor($staging, 'staging');
        $this->assertSignedGetFor($produksi, 'produksi');
    }

    public function test_path_yang_ditandatangani_mengikuti_url_koneksi_termasuk_awalan_dan_garis_miring_akhir(): void
    {
        config(['fms.connections.staging.url' => 'https://fms.example.test/sub/api/integration/v1/lms-sales/']);
        Http::fake(['*' => $this->fmsPdfResponse(self::NOMOR)]);

        $this->client()->receiptPdf(88);

        [$request] = $this->permintaan();
        $this->assertSame('https://fms.example.test/sub/api/integration/v1/lms-sales/88/pdf', $request->url());
        $this->assertSame(
            FmsSignature::sign('fmss_STAGING-palsu-uji-satu', 'GET', '/sub/api/integration/v1/lms-sales/88/pdf', [], $request->header('X-FMS-Timestamp')[0], $request->header('X-FMS-Nonce')[0], ''),
            $request->header('X-FMS-Signature')[0]
        );
    }

    public function test_batas_waktu_tanpa_redirect_dan_tanpa_lompatan_sambung(): void
    {
        $opsi = $this->client()->receiptPdfPending(4567)->getOptions();

        $this->assertSame(20, $opsi['timeout'], 'minimal 20 detik walau FMS_HTTP_TIMEOUT 12: badan memuat PDF base64');
        $this->assertSame(5, $opsi['connect_timeout']);
        $this->assertFalse($opsi['allow_redirects'], 'redirect tidak diikuti: tanda tangan terikat pada path');

        config(['fms.http_timeout' => 45]);
        $this->assertSame(45, $this->client()->receiptPdfPending(4567)->getOptions()['timeout'], 'FMS_HTTP_TIMEOUT yang lebih panjang dihormati');

        // Permintaan POST lama tidak berubah (regresi): batas waktunya tetap FMS_HTTP_TIMEOUT.
        config(['fms.http_timeout' => 12]);
        $baris = new \App\Models\FmsOutbox(['transaction_id' => 1, 'target' => 'staging', 'payload_json' => '{}']);
        $this->assertSame(12, $this->client()->pending($baris)->getOptions()['timeout']);
    }

    public function test_id_tidak_sah_tidak_mengirim_permintaan(): void
    {
        Http::fake(['*' => $this->fmsPdfResponse(self::NOMOR)]);

        foreach ([0, -5] as $id) {
            $hasil = $this->client()->receiptPdf($id);

            $this->assertSame(FmsReceiptPdfResult::FAILED, $hasil->kind);
            $this->assertSame('FMS_GALAT_KLIEN', $hasil->code);
        }

        Http::assertNothingSent();
    }

    // ---------------------------------------------------------------------------------------------------- 200

    public function test_200_di_bawah_data_dan_di_puncak_keduanya_dibaca(): void
    {
        $pdf = self::tinyPdf('uji bentuk');

        foreach ([true, false] as $dibungkus) {
            $this->jawab($this->fmsPdfResponse(self::NOMOR, $pdf, 'RECEIPT', $dibungkus));

            $hasil = $this->client()->receiptPdf(4567);

            $this->assertTrue($hasil->isOk(), $dibungkus ? 'dibungkus data' : 'di puncak');
            $this->assertSame(200, $hasil->httpStatus);
            $this->assertNull($hasil->code);
            $this->assertSame(self::NOMOR, $hasil->invoiceNumber);
            $this->assertSame('RECEIPT', $hasil->documentType);
            $this->assertSame($pdf, base64_decode((string) $hasil->pdfBase64, true));
        }
    }

    public function test_nomor_dipakai_apa_adanya_tanpa_validasi_pola_seri(): void
    {
        foreach (['KW-LMS-2027-000123', 'LMS-2027-000123', 'APA/SAJA.1'] as $nomor) {
            $this->jawab($this->fmsPdfResponse($nomor));

            $this->assertSame($nomor, $this->client()->receiptPdf(1)->invoiceNumber);
        }
    }

    public function test_file_name_dari_fms_tidak_dibawa_ke_hasil_dan_document_type_aneh_diabaikan(): void
    {
        Http::fake(['*' => Http::response(['data' => [
            'invoiceNumber' => self::NOMOR, 'documentType' => "RECEIPT\n<script>", 'fileName' => '../../etc/passwd', 'pdfBase64' => base64_encode(self::tinyPdf()),
        ]], 200)]);

        $hasil = $this->client()->receiptPdf(4567);

        $this->assertTrue($hasil->isOk());
        $this->assertNull($hasil->documentType, 'documentType yang bukan token aman diabaikan');
        $this->assertStringNotContainsString('passwd', print_r($hasil, true));
        $this->assertFalse(property_exists($hasil, 'fileName'), 'nama berkas tidak pernah dipakai: Mailable membuatnya dari nomor');
    }

    /** @return array<string, array{0: mixed, 1: int}> */
    public static function respons200TidakSah(): array
    {
        return [
            'bukan json' => ['<html>bukan json</html>', 200],
            'json bukan objek' => ['"teks"', 200],
            'tanpa nomor' => [['data' => ['pdfBase64' => 'JVBERi0=']], 200],
            'tanpa pdf' => [['data' => ['invoiceNumber' => 'KW-1']], 200],
            'nomor kosong' => [['data' => ['invoiceNumber' => '', 'pdfBase64' => 'JVBERi0=']], 200],
            'nomor angka' => [['data' => ['invoiceNumber' => 123, 'pdfBase64' => 'JVBERi0=']], 200],
            'nomor terlalu panjang' => [['data' => ['invoiceNumber' => str_repeat('A', 65), 'pdfBase64' => 'JVBERi0=']], 200],
            'pdf bukan string' => [['data' => ['invoiceNumber' => 'KW-1', 'pdfBase64' => ['x']]], 200],
            'pdf null' => [['data' => ['invoiceNumber' => 'KW-1', 'pdfBase64' => null]], 200],
            'kosong' => [[], 200],
        ];
    }

    #[DataProvider('respons200TidakSah')]
    public function test_200_tanpa_bidang_yang_dibutuhkan_tidak_sah(mixed $badan, int $status): void
    {
        Http::fake(['*' => Http::response($badan, $status)]);

        $hasil = $this->client()->receiptPdf(4567);

        $this->assertSame(FmsReceiptPdfResult::INVALID, $hasil->kind);
        $this->assertSame(200, $hasil->httpStatus);
        $this->assertSame('FMS_RESPONS_TIDAK_SAH', $hasil->code);
        $this->assertNull($hasil->pdfBase64);
    }

    public function test_badan_lebih_besar_dari_batas_ditolak_sebelum_json_decode(): void
    {
        $batas = FmsClient::PDF_MAX_BODY_BYTES;
        $this->assertSame(2_796_204 + 16_384, $batas);

        // JSON yang SAH tetapi badannya melewati batas: hasil INVALID, tanpa mengurai isinya.
        $lebih = '{"data":{"invoiceNumber":"KW-1","pdfBase64":"'.str_repeat('A', $batas).'"}}';
        $this->jawab(Http::response($lebih, 200));
        $hasil = $this->client()->receiptPdf(4567);
        $this->assertSame(FmsReceiptPdfResult::INVALID, $hasil->kind);
        $this->assertNull($hasil->pdfBase64);

        // Tepat PDF 2 MiB (base64 2.796.204 karakter + pembungkus JSON) masih diterima.
        $this->jawab($this->fmsPdfResponse(self::NOMOR, '%PDF-'.str_repeat('A', 2 * 1024 * 1024 - 5)));
        $this->assertTrue($this->client()->receiptPdf(4567)->isOk());
    }

    // ---------------------------------------------------------------------------------------------------- status lain

    /** @return array<string, array{0: int, 1: mixed, 2: string, 3: string}> */
    public static function tabelStatus(): array
    {
        return [
            '404 belum ada' => [404, ['error' => ['code' => 'NOT_FOUND']], 'not_found', 'FMS_404_BELUM_ADA'],
            '404 tanpa badan' => [404, '', 'not_found', 'FMS_404_BELUM_ADA'],
            '401 jam melenceng' => [401, ['error' => ['code' => 'TIMESTAMP_SKEW']], 'retry', 'FMS_401_SEMENTARA'],
            '401 nonce terpakai' => [401, ['error' => ['code' => 'NONCE_REPLAYED']], 'retry', 'FMS_401_SEMENTARA'],
            '401 tanda tangan salah' => [401, ['error' => ['code' => 'INVALID_SIGNATURE']], 'auth', 'FMS_401_AUTH'],
            '401 tanpa kode' => [401, '', 'auth', 'FMS_401_AUTH'],
            '403 tanpa izin baca' => [403, ['error' => ['code' => 'FORBIDDEN']], 'auth', 'FMS_403_IZIN'],
            '429' => [429, ['error' => ['code' => 'RATE']], 'retry', 'FMS_429'],
            '500' => [500, '', 'retry', 'FMS_5XX'],
            '502 html' => [502, '<html>Bad Gateway</html>', 'retry', 'FMS_5XX'],
            '503' => [503, ['error' => ['code' => 'UNAVAILABLE']], 'retry', 'FMS_5XX'],
            '408' => [408, '', 'retry', 'FMS_HTTP_408'],
            '425' => [425, '', 'retry', 'FMS_HTTP_425'],
            '409' => [409, '', 'retry', 'FMS_HTTP_409'],
            '204 tak terduga' => [204, '', 'retry', 'FMS_HTTP_204'],
            '202 tak terduga' => [202, ['data' => []], 'retry', 'FMS_HTTP_202'],
            '400' => [400, ['error' => ['code' => 'BAD_REQUEST']], 'failed', 'FMS_HTTP_400'],
            '405' => [405, '', 'failed', 'FMS_HTTP_405'],
            '410' => [410, '', 'failed', 'FMS_HTTP_410'],
            '422' => [422, ['error' => ['code' => 'X']], 'failed', 'FMS_HTTP_422'],
            '301 redirect tidak diikuti' => [301, '', 'failed', 'FMS_HTTP_301'],
            '302' => [302, '', 'failed', 'FMS_HTTP_302'],
        ];
    }

    #[DataProvider('tabelStatus')]
    public function test_klasifikasi_status_http(int $status, mixed $badan, string $kind, string $kode): void
    {
        Http::fake(['*' => Http::response($badan, $status)]);

        $hasil = $this->client()->receiptPdf(4567);

        $this->assertSame($kind, $hasil->kind);
        $this->assertSame($status, $hasil->httpStatus);
        $this->assertSame($kode, $hasil->code);
        $this->assertTrue(FmsReceiptEmailCodes::isValid($hasil->code), 'kode dari daftar tertutup');
        $this->assertNull($hasil->pdfBase64);
        Http::assertSentCount(1); // satu permintaan per pemanggilan: tanpa retry dan tanpa mengikuti redirect
    }

    public function test_hanya_auth_dan_transport_menghitung_sebagai_masalah_transport(): void
    {
        $tabel = [
            [404, false, false], [401, true, true], [403, true, true], [500, false, true], [429, false, false], [400, false, false],
        ];

        foreach ($tabel as [$status, $auth, $transport]) {
            $this->jawab(Http::response(['error' => ['code' => 'X']], $status));
            $hasil = $this->client()->receiptPdf(1);

            $this->assertSame($auth, $hasil->isAuthProblem(), "auth untuk $status");
            $this->assertSame($transport, $hasil->isTransportProblem(), "transport untuk $status");
        }
    }

    // ---------------------------------------------------------------------------------------------------- galat jaringan

    public function test_timeout_dan_koneksi_gagal_menjadi_retry_tanpa_membocorkan_pesan_galat(): void
    {
        $n = 0;
        Http::fake(function (Request $request) use (&$n) {
            return match ($n++) {
                0 => throw new ConnectException('cURL error 28: Operation timed out after 20001 milliseconds with 0 bytes received for '.$request->url(), new PsrRequest('GET', $request->url())),
                1 => throw new ConnectException('cURL error 6: Could not resolve host: fms-staging.example.test', new PsrRequest('GET', $request->url())),
                default => throw new \RuntimeException('galat tak terduga dengan data pembeli@contoh.test'),
            };
        });

        $timeout = $this->client()->receiptPdf(1);
        $koneksi = $this->client()->receiptPdf(1);
        $lain = $this->client()->receiptPdf(1);

        foreach ([[$timeout, 'FMS_TIMEOUT'], [$koneksi, 'FMS_KONEKSI'], [$lain, 'FMS_GALAT_KLIEN']] as [$hasil, $kode]) {
            $this->assertSame(FmsReceiptPdfResult::RETRY, $hasil->kind);
            $this->assertNull($hasil->httpStatus);
            $this->assertSame($kode, $hasil->code);

            $dump = print_r($hasil, true);
            foreach (['example.test', 'pembeli@', 'cURL', 'timed out', 'resolve'] as $jarum) {
                $this->assertStringNotContainsString($jarum, $dump, 'pesan galat tidak boleh bocor ke hasil');
            }
        }

        $this->assertTrue($timeout->isTransportProblem());
        $this->assertTrue($koneksi->isTransportProblem());
        $this->assertFalse($lain->isTransportProblem(), 'galat klien bukan masalah transport');
    }

    public function test_klien_tidak_pernah_mencatat_log_apa_pun(): void
    {
        $baris = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$baris) {
            $baris[] = $e->level.' '.$e->message;
        });

        foreach ([200, 404, 401, 403, 429, 500, 400] as $status) {
            $this->jawab($status === 200 ? $this->fmsPdfResponse(self::NOMOR) : Http::response([], $status));
            $this->client()->receiptPdf(1);
        }

        Http::swap(new Factory);
        Http::fake(function (Request $request) {
            throw new ConnectException('cURL error 28: Operation timed out', new PsrRequest('GET', $request->url()));
        });
        $this->client()->receiptPdf(1);

        $this->assertSame([], $baris, 'klien PDF tidak mencatat apa pun (log, URL, host, Key ID, rahasia, isi respons)');
    }

    public function test_hasil_menyembunyikan_isi_pdf_saat_di_dump_dan_menolak_serialisasi(): void
    {
        Http::fake(['*' => $this->fmsPdfResponse(self::NOMOR, self::tinyPdf('ISI-PRIBADI-PEMBELI'))]);

        $hasil = $this->client()->receiptPdf(4567);

        $this->assertTrue($hasil->isOk());
        $this->assertStringNotContainsString(substr((string) $hasil->pdfBase64, 0, 30), print_r($hasil, true));
        $this->assertStringContainsString('disembunyikan', print_r($hasil, true));
        $this->expectException(\LogicException::class);
        serialize($hasil);
    }
}
