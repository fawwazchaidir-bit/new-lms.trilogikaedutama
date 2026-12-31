<?php

namespace Tests\Feature\Fms;

use App\Services\Fms\FmsClient;
use App\Services\Fms\FmsDownloadLimit;
use App\Services\Fms\FmsReceiptEmailCodes;
use App\Services\Fms\FmsReceiptPdfResult;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Request as PsrRequest;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * L-8 email (tinjauan TSU-03 dan TSU-06): unduhan GET PDF dibatasi SEBELUM badan masuk ke memori proses cron.
 *
 * TSU-03: badan dibaca penuh (Response::body) baru dibandingkan dengan batas, jadi respons raksasa (halaman galat besar atau PDF tanpa
 * batas) menghabiskan memory_limit dan mematikan seluruh proses cron (fatal tidak tertangkap Throwable; terukur dengan FMS tiruan nyata
 * dan memory_limit 128M: "Allowed memory size exhausted", baris terklaim dan terulang tiap tiga menit). TSU-06: sink bawaan Guzzle php://temp
 * pindah ke berkas sementara di disk begitu badan melewati 2 MiB (terukur dengan strace), padahal aturannya PDF tidak pernah ke disk.
 *
 * Tes ini memeriksa komponennya dan pemetaan hasilnya lewat Http::fake (yang meneruskan opsi `sink` dan `on_headers` ke penutup uji,
 * seperti yang dilakukan Guzzle). Perilaku handler cURL nyata terhadap server nyata dibuktikan harness
 * docs/paket-e/harness-l8/probe-batas-unduhan.php (hasilnya di docs/paket-e/bukti-l8-email/batas-unduhan.txt): tes unit tidak memutar server.
 */
class FmsReceiptPdfUnduhanTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'fms.connections' => ['staging' => ['url' => 'https://fms-staging.example.test/api/integration/v1/lms-sales', 'key_id' => 'fmsk_0123456789abcdef0123', 'secret' => 'fmss_STAGING-palsu-uji-satu']],
            'fms.http_timeout' => 12,
        ]);
    }

    private function client(): FmsClient
    {
        $client = FmsClient::forTarget('staging');
        $this->assertNotNull($client);

        return $client;
    }

    // ---------------------------------------------------------------------------------------------------- sink

    public function test_sink_menerima_sampai_batas_dan_menolak_byte_berikutnya_tanpa_menyimpannya(): void
    {
        $batas = new FmsDownloadLimit(1000);
        $sink = $batas->sink();

        $this->assertSame(600, @fwrite($sink, str_repeat('a', 600)));
        $this->assertSame(400, @fwrite($sink, str_repeat('b', 400)), 'tepat di batas masih diterima');
        $this->assertFalse($batas->exceeded);

        $this->assertFalse(@fwrite($sink, 'c'), 'byte ke-1001 ditolak');
        $this->assertTrue($batas->exceeded);

        rewind($sink);
        $isi = (string) stream_get_contents($sink);
        $this->assertSame(1000, strlen($isi), 'yang tersimpan tidak pernah melebihi batas');
        $this->assertSame(str_repeat('a', 600).str_repeat('b', 400), $isi);

        $this->assertFalse(@fwrite($sink, 'd'), 'sesudah gagal, penulisan berikutnya tetap ditolak');
    }

    public function test_satu_tulisan_besar_yang_melewati_batas_ditolak_seluruhnya(): void
    {
        $batas = new FmsDownloadLimit(1000);
        $sink = $batas->sink();

        $this->assertFalse(@fwrite($sink, str_repeat('x', 1001)));
        $this->assertTrue($batas->exceeded);
        rewind($sink);
        $this->assertSame('', (string) stream_get_contents($sink), 'tidak ada byte yang lolos');
    }

    public function test_memori_tetap_terbatas_walau_pengirim_mengirim_ratusan_kali_lebih_banyak(): void
    {
        $batas = new FmsDownloadLimit(512 * 1024);
        $sink = $batas->sink();
        $potongan = str_repeat('Z', 256 * 1024);
        $awal = memory_get_usage();

        for ($i = 0; $i < 400; $i++) {
            @fwrite($sink, $potongan);
        }

        $this->assertTrue($batas->exceeded);
        $this->assertLessThan(4 * 1024 * 1024, memory_get_usage() - $awal, '100 MB yang dikirim tidak pernah ditampung (batas 512 KiB)');
        $this->assertSame(512 * 1024, ftell($sink));
    }

    public function test_sink_adalah_php_memory_bukan_berkas_dan_tiap_sink_punya_hitungan_sendiri(): void
    {
        $batas = new FmsDownloadLimit(10);
        $a = $batas->sink();
        $b = $batas->sink();

        $this->assertSame('php://memory', stream_get_meta_data($a)['uri']);
        $this->assertSame(10, @fwrite($a, str_repeat('a', 10)));
        $this->assertSame(10, @fwrite($b, str_repeat('b', 10)), 'sink kedua mulai dari nol');
        $this->assertFalse($batas->exceeded);
    }

    // ---------------------------------------------------------------------------------------------------- on_headers

    /** @return array<string, array{0: array<string, string>, 1: bool}> */
    public static function headerRespons(): array
    {
        return [
            'Content-Length di bawah batas' => [['Content-Length' => '999'], false],
            'Content-Length tepat di batas' => [['Content-Length' => '1000'], false],
            'Content-Length melewati batas' => [['Content-Length' => '1001'], true],
            'Content-Length raksasa' => [['Content-Length' => '314572800'], true],
            'tanpa Content-Length (chunked)' => [['Transfer-Encoding' => 'chunked'], false],
            'Content-Length bukan angka' => [['Content-Length' => 'banyak'], false],
            'Content-Length kosong' => [['Content-Length' => ''], false],
            'Content-Length dengan spasi' => [['Content-Length' => ' 5000 '], true],
        ];
    }

    /** @param  array<string, string>  $header */
    #[\PHPUnit\Framework\Attributes\DataProvider('headerRespons')]
    public function test_on_headers_membatalkan_hanya_bila_content_length_melewati_batas(array $header, bool $dibatalkan): void
    {
        $batas = new FmsDownloadLimit(1000);
        $aksi = $batas->onHeaders();

        if ($dibatalkan) {
            $this->expectException(\LengthException::class);
        }

        try {
            $aksi(new PsrResponse(200, $header));
        } finally {
            $this->assertSame($dibatalkan, $batas->exceeded);
        }

        $this->assertFalse($dibatalkan);
    }

    // ---------------------------------------------------------------------------------------------------- permintaan dan hasil

    public function test_permintaan_pdf_memakai_sink_memori_dan_on_headers_dan_tiap_permintaan_punya_sink_baru(): void
    {
        $a = $this->client()->receiptPdfPending(4567)->getOptions();
        $b = $this->client()->receiptPdfPending(4567)->getOptions();

        $this->assertIsResource($a['sink']);
        $this->assertSame('php://memory', stream_get_meta_data($a['sink'])['uri'], 'bukan php://temp bawaan Guzzle (berpindah ke berkas sementara di atas 2 MiB)');
        $this->assertIsCallable($a['on_headers']);
        $this->assertNotSame($a['sink'], $b['sink']);
        // Opsi lama tetap: tanpa redirect, batas waktu minimal.
        $this->assertFalse($a['allow_redirects']);
        $this->assertGreaterThanOrEqual(FmsClient::PDF_MIN_TIMEOUT, $a['timeout']);
    }

    public function test_batas_sink_sama_dengan_batas_badan_yang_diterima_klien(): void
    {
        $sink = $this->client()->receiptPdfPending(1)->getOptions()['sink'];
        $sisa = FmsClient::PDF_MAX_BODY_BYTES;

        while ($sisa > 0) {
            $n = min($sisa, 1024 * 1024);
            $this->assertSame($n, @fwrite($sink, str_repeat('a', $n)));
            $sisa -= $n;
        }

        $this->assertSame(FmsClient::PDF_MAX_BODY_BYTES, ftell($sink), 'tepat batas badan: diterima');
        $this->assertFalse(@fwrite($sink, 'a'), 'satu byte lagi: ditolak');
    }

    public function test_content_length_raksasa_menjadi_hasil_invalid_tanpa_mengunduh_badan(): void
    {
        $unduhan = 0;
        Http::fake(function (Request $request, array $options) use (&$unduhan) {
            // Seperti Guzzle: on_headers dipanggil sesudah header diterima dan sebelum badan; galatnya dibungkus RequestException.
            try {
                ($options['on_headers'])(new PsrResponse(200, ['Content-Length' => (string) (300 * 1024 * 1024)]));
            } catch (\Throwable $e) {
                throw new RequestException('An error was encountered during the on_headers event', new PsrRequest('GET', $request->url()), null, $e);
            }

            $unduhan++;

            return Http::response('{}', 200);
        });

        $hasil = $this->client()->receiptPdf(4567);

        $this->assertSame(FmsReceiptPdfResult::INVALID, $hasil->kind);
        $this->assertSame(FmsReceiptEmailCodes::FMS_INVALID_RESPONSE, $hasil->code);
        $this->assertNull($hasil->pdfBase64);
        $this->assertSame(0, $unduhan, 'badan tidak pernah diunduh');
        $this->assertFalse($hasil->isTransportProblem(), 'respons yang terlalu besar bukan masalah jaringan (tidak menghitung pemutus)');
    }

    public function test_badan_chunked_raksasa_menjadi_hasil_invalid_dan_tidak_pernah_ditampung(): void
    {
        $tertulis = 0;
        Http::fake(function (Request $request, array $options) use (&$tertulis) {
            // Seperti handler Guzzle: badan ditulis ke sink potongan demi potongan; penulisan yang gagal melempar RuntimeException.
            $sink = $options['sink'];
            $potongan = str_repeat('A', 1024 * 1024);

            for ($i = 0; $i < 300; $i++) {
                $n = @fwrite($sink, $potongan);

                if ($n === false) {
                    throw new \RuntimeException('Unable to write to stream');
                }

                $tertulis += $n;
            }

            return Http::response('{}', 200);
        });

        $hasil = $this->client()->receiptPdf(4567);

        $this->assertSame(FmsReceiptPdfResult::INVALID, $hasil->kind);
        $this->assertSame(FmsReceiptEmailCodes::FMS_INVALID_RESPONSE, $hasil->code);
        $this->assertLessThanOrEqual(FmsClient::PDF_MAX_BODY_BYTES, $tertulis, 'yang sempat ditampung tidak pernah melebihi batas badan');
        $this->assertGreaterThan(0, $tertulis);
    }

    public function test_galat_lain_tanpa_batas_terlewati_tetap_retry_galat_klien(): void
    {
        Http::fake(function () {
            throw new \RuntimeException('galat tak terkait ukuran');
        });

        $hasil = $this->client()->receiptPdf(4567);

        $this->assertSame(FmsReceiptPdfResult::RETRY, $hasil->kind);
        $this->assertSame(FmsReceiptEmailCodes::FMS_CLIENT_ERROR, $hasil->code);
    }

    public function test_badan_normal_tetap_diterima_lewat_sink_dan_tidak_berubah_artinya(): void
    {
        Http::fake(['*' => Http::response(['data' => ['invoiceNumber' => 'KW-LMS-2027-000123', 'documentType' => 'RECEIPT', 'fileName' => 'k.pdf', 'pdfBase64' => base64_encode('%PDF-1.4 uji')]], 200)]);

        $hasil = $this->client()->receiptPdf(4567);

        $this->assertTrue($hasil->isOk());
        $this->assertSame('KW-LMS-2027-000123', $hasil->invoiceNumber);
        $this->assertSame(base64_encode('%PDF-1.4 uji'), $hasil->pdfBase64);
    }
}
