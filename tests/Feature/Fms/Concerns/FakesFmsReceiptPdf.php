<?php

namespace Tests\Feature\Fms\Concerns;

use App\Services\Fms\FmsSignature;
use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Assert;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

/**
 * L-8 email: FMS tiruan untuk kwitansi PDF. Memakai $fmsResponder milik FakesFmsServer (trait lama TIDAK diubah; satu Http::fake saja,
 * karena stub pertama menang):
 *
 *  - POST .../lms-sales      -> 201 dengan nomor kwitansi seri kontrak v1.1 (KW-LMS-2027-nnnnnn), stabil per (target, lms_transaction_id);
 *  - GET  .../lms-sales/{id}/pdf -> PDF sah dengan nomor yang sama dengan POST sebelumnya; 404 bila belum pernah di-POST (seperti FMS
 *                                  asli: "404 bila belum ada"). $fmsPdfOverride[$id] = skenario() menggantikan jawabannya;
 *  - $fmsMode = 'timeout' | 'koneksi' | <status HTTP> membuat SEMUA permintaan ke FMS gagal (FMS mati), null = sehat.
 *
 * Skema respons GET (invoiceNumber, documentType, fileName, pdfBase64) berasal dari instruksi pemilik dan BELUM terverifikasi terhadap
 * FMS asli (paket L8-0 di sisi FMS belum ada di staging).
 */
trait FakesFmsReceiptPdf
{
    use FakesFmsServer;

    /** Seri nomor kontrak LMS v1.1. Kontrak FMS v2 memakai 'LMS-2027-': ubah properti ini untuk membuktikan LMS tidak memvalidasi pola. */
    protected string $seriKwitansi = 'KW-LMS-2027-';

    /** "<target>:<lms_transaction_id>" => nomor kwitansi yang sudah dijawab POST. @var array<string, string> */
    protected array $fmsReceipts = [];

    protected int $fmsReceiptSeq = 0;

    /** lms_transaction_id => skenario(): fn (Request $request, string $nomor): mixed. @var array<int, Closure> */
    protected array $fmsPdfOverride = [];

    /** null = FMS sehat; 'timeout' atau 'koneksi' = gagal tersambung; int = semua permintaan dijawab status HTTP itu. */
    protected string|int|null $fmsMode = null;

    /** Pesan MIME yang diterima transport email uji, berurutan. @var list<Email> */
    protected array $emailTerkirim = [];

    /** Jumlah percobaan kirim yang sampai ke transport (termasuk yang dibuat gagal). */
    protected int $emailPercobaan = 0;

    /** Berapa pengiriman berikutnya yang dibuat melempar TransportException (pesan galatnya sengaja memuat alamat penerima). */
    protected int $emailGagalSisa = 0;

    /** Dipanggil di tengah kirim (sesudah penanda ditulis, sebelum transport menerima): untuk mensimulasikan proses lain yang berjalan serentak. */
    protected ?Closure $emailHook = null;

    // ------------------------------------------------------------------------------------------------------------ pasang

    /**
     * Konfigurasi siap pakai L-8 email: sakelar dan sync menyala, kredensial kedua target lengkap. $send = target yang DIKIRIMI,
     * $targets = target yang barisnya dikumpulkan (bawaan keduanya, seperti produksi nyata).
     *
     * @param  list<string>  $send
     * @param  list<string>|null  $targets
     */
    protected function enableReceiptEmail(array $send = ['produksi'], ?array $targets = null): void
    {
        $this->enableFmsSync($send);
        config([
            'services.fms_receipt_email.enabled' => true,
            'fms.targets' => $targets ?? ['staging', 'produksi'],
            'fms.send_targets' => $send,
        ]);
    }

    /** Pasang FMS tiruan (Midtrans palsu ikut) dengan jawaban POST dan GET di atas. Dipanggil sesudah setUpFms(). */
    protected function fakeReceiptFms(): void
    {
        $this->fmsReceipts = [];
        $this->fmsReceiptSeq = 0;
        $this->fmsPdfOverride = [];
        $this->fmsMode = null;

        $this->fakeFms(fn (Request $request, string $target, int $nth) => $this->receiptAnswer($request, $target));
    }

    protected function receiptAnswer(Request $request, string $target): mixed
    {
        if ($this->fmsMode === 'timeout') {
            throw self::timeoutError($request);
        }

        if ($this->fmsMode === 'koneksi') {
            throw new \GuzzleHttp\Exception\ConnectException('cURL error 6: Could not resolve host: fms.example.test', new \GuzzleHttp\Psr7\Request($request->method(), $request->url()));
        }

        if (is_int($this->fmsMode)) {
            return Http::response([], $this->fmsMode);
        }

        $path = (string) parse_url($request->url(), PHP_URL_PATH);

        if ($request->method() === 'GET' && preg_match('#/lms-sales/(\d+)/pdf$#', $path, $m) === 1) {
            $id = (int) $m[1];
            $nomor = $this->fmsReceipts[$target.':'.$id] ?? null;

            if ($nomor === null) {
                return self::skenario404()($request, '');
            }

            return isset($this->fmsPdfOverride[$id])
                ? ($this->fmsPdfOverride[$id])($request, $nomor)
                : $this->fmsPdfResponse($nomor);
        }

        if ($request->method() === 'POST') {
            $id = (int) (json_decode($request->body(), true)['lms_transaction_id'] ?? 0);
            $nomor = $this->fmsReceipts[$target.':'.$id] ??= $this->seriKwitansi.sprintf('%06d', ++$this->fmsReceiptSeq);

            return Http::response(['data' => ['receipt_number' => $nomor]], 201);
        }

        return Http::response([], 404);
    }

    /**
     * Pasang transport email uji sebagai mailer bawaan: perintah kirim memakai Mailer SUNGGUHAN (MIME dan lampiran dari memori ikut
     * teruji), pesan direkam di $emailTerkirim, dan $emailGagalSisa membuat kirim melempar TransportException.
     */
    protected function pasangEmailUji(): void
    {
        $this->emailTerkirim = [];
        $this->emailPercobaan = 0;
        $this->emailGagalSisa = 0;
        $this->emailHook = null;

        Mail::extend('uji-l8', fn () => new TransportUjiL8(function (RawMessage $message, ?Envelope $envelope) {
            $this->emailPercobaan++;

            if ($this->emailHook !== null) {
                ($this->emailHook)($message);
            }

            if ($this->emailGagalSisa > 0) {
                $this->emailGagalSisa--;

                throw new TransportException('Connection could not be established with host "smtp.example.test" saat mengirim ke pembeli-uji@contoh.test');
            }

            $this->emailTerkirim[] = $message;

            return new SentMessage($message, $envelope ?? Envelope::create($message));
        }));

        config(['mail.mailers.uji-l8' => ['transport' => 'uji-l8'], 'mail.default' => 'uji-l8']);
        Mail::forgetMailers();
    }

    /** Email yang diterima transport uji dengan subjek berawalan ini. @return list<Email> */
    protected function emailDenganSubjek(string $awalan): array
    {
        return array_values(array_filter($this->emailTerkirim, fn (Email $e) => str_starts_with((string) $e->getSubject(), $awalan)));
    }

    /** Lampiran PDF sebuah pesan: ['nama' => ..., 'isi' => ...]. @return list<array{nama: string, isi: string, mime: string}> */
    protected function lampiranPdf(Email $email): array
    {
        $hasil = [];

        foreach ($email->getAttachments() as $bagian) {
            $hasil[] = ['nama' => (string) $bagian->getPreparedHeaders()->getHeaderParameter('Content-Disposition', 'filename'), 'isi' => $bagian->getBody(), 'mime' => $bagian->getMediaType().'/'.$bagian->getMediaSubtype()];
        }

        return $hasil;
    }

    /** Nomor yang dijawab POST untuk transaksi ini di target ini (null bila FMS belum pernah menerimanya). */
    protected function fmsNomor(int $lmsTransactionId, string $target = 'produksi'): ?string
    {
        return $this->fmsReceipts[$target.':'.$lmsTransactionId] ?? null;
    }

    /** Permintaan GET PDF yang sampai ke FMS tiruan, berurutan: ['target' => ..., 'request' => Request]. @return list<array{target: string, request: Request}> */
    protected function fmsGetRequests(): array
    {
        return array_values(array_filter($this->fmsRequests, fn (array $r) => $r['request']->method() === 'GET'));
    }

    // ------------------------------------------------------------------------------------------------------------ jawaban

    protected function fmsPdfResponse(string $nomor, ?string $pdf = null, string $documentType = 'RECEIPT', bool $dibungkus = true): PromiseInterface
    {
        return $this->fmsPdfBody($nomor, base64_encode($pdf ?? self::tinyPdf()), $documentType, $dibungkus);
    }

    /** Jawaban 200 dengan string base64 APA ADANYA (untuk menguji base64 rusak atau raksasa). */
    protected function fmsPdfBody(string $nomor, string $base64, string $documentType = 'RECEIPT', bool $dibungkus = true): PromiseInterface
    {
        $isi = ['invoiceNumber' => $nomor, 'documentType' => $documentType, 'fileName' => "Kwitansi-{$nomor}.pdf", 'pdfBase64' => $base64];

        return Http::response($dibungkus ? ['data' => $isi] : $isi, 200);
    }

    /** PDF sah 586 byte (pdfinfo dan qpdf --check lolos): tabel xref dihitung dari offset sebenarnya. */
    public static function tinyPdf(string $label = 'Kwitansi uji'): string
    {
        $objs = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 100] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
        ];
        $stream = 'BT /F1 12 Tf 20 50 Td ('.str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $label).') Tj ET';
        $objs[4] = '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream";
        $objs[5] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';

        $out = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objs as $number => $body) {
            $offsets[$number] = strlen($out);
            $out .= "$number 0 obj\n$body\nendobj\n";
        }

        $xref = strlen($out);
        $out .= "xref\n0 ".(count($objs) + 1)."\n0000000000 65535 f \n";

        foreach ($offsets as $offset) {
            $out .= sprintf("%010d 00000 n \n", $offset);
        }

        return $out."trailer\n<< /Size ".(count($objs) + 1)." /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    }

    // ------------------------------------------------------------------------------------------------------------ skenario

    /** @return Closure(Request, string): mixed */
    public static function skenario404(): Closure
    {
        return fn (Request $request, string $nomor) => Http::response(['error' => ['code' => 'NOT_FOUND']], 404);
    }

    /** @return Closure(Request, string): mixed */
    public static function skenario5xx(int $status = 503): Closure
    {
        return fn (Request $request, string $nomor) => Http::response(['error' => ['code' => 'UNAVAILABLE']], $status);
    }

    /** @return Closure(Request, string): mixed */
    public static function skenarioTimeout(): Closure
    {
        return function (Request $request, string $nomor) {
            throw self::timeoutError($request);
        };
    }

    /** @return Closure(Request, string): mixed */
    public static function skenario401Skew(): Closure
    {
        return fn (Request $request, string $nomor) => Http::response(['error' => ['code' => 'TIMESTAMP_SKEW']], 401);
    }

    /** @return Closure(Request, string): mixed */
    public static function skenario401Auth(): Closure
    {
        return fn (Request $request, string $nomor) => Http::response(['error' => ['code' => 'INVALID_SIGNATURE']], 401);
    }

    /** @return Closure(Request, string): mixed */
    public static function skenario403Izin(): Closure
    {
        return fn (Request $request, string $nomor) => Http::response(['error' => ['code' => 'FORBIDDEN']], 403);
    }

    /** PDF sah tetapi nomornya lain dari yang dijawab POST. @return Closure(Request, string): mixed */
    public function skenarioNomorBeda(): Closure
    {
        return fn (Request $request, string $nomor) => $this->fmsPdfResponse($nomor.'-X');
    }

    /** @return Closure(Request, string): mixed */
    public function skenarioBase64Rusak(): Closure
    {
        return fn (Request $request, string $nomor) => $this->fmsPdfBody($nomor, '!!!bukan-base64!!!');
    }

    /** @return Closure(Request, string): mixed */
    public function skenarioBukanPdf(): Closure
    {
        return fn (Request $request, string $nomor) => $this->fmsPdfResponse($nomor, '<html><body>bukan pdf</body></html>');
    }

    /** PDF 2 MiB + 1 byte: lolos batas panjang base64 (2.796.204) tetapi gagal batas ukuran hasil decode. @return Closure(Request, string): mixed */
    public function skenarioTerlaluBesar(): Closure
    {
        return fn (Request $request, string $nomor) => $this->fmsPdfResponse($nomor, '%PDF-'.str_repeat('A', 2 * 1024 * 1024 - 4));
    }

    /**
     * String 2.796.205 karakter yang SENGAJA bukan base64 sah: membuktikan urutan "ukuran sebelum decode" (hasil harus PDF_TERLALU_BESAR,
     * bukan PDF_BASE64_RUSAK). @return Closure(Request, string): mixed
     */
    public function skenarioBase64Raksasa(): Closure
    {
        return fn (Request $request, string $nomor) => $this->fmsPdfBody($nomor, str_repeat('A', 2_796_205).'!');
    }

    /** @return Closure(Request, string): mixed */
    public static function skenarioJsonRusak(): Closure
    {
        return fn (Request $request, string $nomor) => Http::response('<html>bukan json</html>', 200);
    }

    /** @return Closure(Request, string): mixed */
    public static function skenarioTanpaBidang(): Closure
    {
        return fn (Request $request, string $nomor) => Http::response(['data' => ['invoiceNumber' => $nomor]], 200);
    }

    // ------------------------------------------------------------------------------------------------------------ pemeriksaan

    /**
     * Verifikasi seperti server FMS untuk permintaan GET PDF: tanda tangan dihitung ulang (metode GET, path .../{id}/pdf tanpa query,
     * badan KOSONG) dengan rahasia target ini dan TIDAK cocok dengan rahasia target lain; tanpa Idempotency-Key.
     */
    protected function assertSignedGetFor(Request $request, string $target, ?int $lmsTransactionId = null): void
    {
        $credential = $this->fmsCredentials[$target];
        $other = $this->fmsCredentials[$target === 'staging' ? 'produksi' : 'staging'];

        $path = (string) parse_url($request->url(), PHP_URL_PATH);
        $timestamp = $this->headerOf($request, 'X-FMS-Timestamp');
        $nonce = $this->headerOf($request, 'X-FMS-Nonce');
        $signature = $this->headerOf($request, 'X-FMS-Signature');

        Assert::assertSame('GET', $request->method());
        Assert::assertSame('', $request->body(), 'GET tanpa badan');
        Assert::assertMatchesRegularExpression('#^/api/integration/v1/lms-sales/\d+/pdf$#', $path);

        if ($lmsTransactionId !== null) {
            Assert::assertSame('/api/integration/v1/lms-sales/'.$lmsTransactionId.'/pdf', $path);
        }

        Assert::assertSame($credential['key_id'], $this->headerOf($request, 'X-FMS-Key'));
        Assert::assertSame($signature, FmsSignature::sign($credential['secret'], 'GET', $path, [], $timestamp, $nonce, ''), 'tanda tangan cocok dengan rahasia target');
        Assert::assertNotSame($signature, FmsSignature::sign($other['secret'], 'GET', $path, [], $timestamp, $nonce, ''), 'tidak cocok dengan rahasia target lain');
        Assert::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{16,64}$/', $nonce);
        Assert::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $signature);
        Assert::assertSame([], $request->header('Idempotency-Key'), 'GET tidak memakai Idempotency-Key');
    }
}
