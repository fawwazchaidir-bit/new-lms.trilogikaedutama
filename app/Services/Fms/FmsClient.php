<?php

namespace App\Services\Fms;

use App\Models\FmsOutbox;
use App\Support\FmsConfig;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * L-2: klien HTTP ke endpoint penjualan FMS (POST .../api/integration/v1/lms-sales) untuk SATU target (staging atau produksi),
 * dengan kredensial target itu saja. Skema FMS1-HMAC-SHA256 (FmsSignature) persis seperti docs/INTEGRATION.md.
 *
 * Satu percobaan = satu permintaan: TANPA retry di dalam klien (jadwal retry ada di FmsRetryPolicy dan dijalankan pengirim),
 * TANPA mengikuti redirect (tanda tangan terikat pada path), batas waktu pendek. Yang dikirim adalah payload_json BEKU apa
 * adanya (byte persis, tanpa serialisasi ulang); tiap percobaan memakai nonce dan tanda tangan baru dengan Idempotency-Key
 * yang sama ('lms-tx:<transactions.id>', atau 'lms-tx:<id>:r<n>' sesudah Kirim ulang manual; FmsOutbox::idempotencyKey()).
 *
 * Tidak pernah mencatat (log, pesan galat, hasil) rahasia, Key ID, URL, header, isi payload, maupun isi respons.
 */
final class FmsClient
{
    public const USER_AGENT = 'TrilogikaLMS-FmsOutbox/1';

    /** Batas waktu sambung (detik); tidak pernah lebih panjang dari batas waktu permintaan. */
    public const CONNECT_TIMEOUT = 5;

    /** Kode 401 FMS yang sementara (bukan kredensial salah). */
    private const RECOVERABLE_AUTH_CODES = ['TIMESTAMP_SKEW', 'NONCE_REPLAYED'];

    /** L-8 email: batas waktu minimal permintaan GET PDF (detik): badan respons memuat PDF dalam base64, lebih besar dari jawaban POST. */
    public const PDF_MIN_TIMEOUT = 20;

    /**
     * L-8 email: batas total badan respons PDF (karakter): batas base64 untuk PDF 2 MiB ditambah ruang untuk bidang JSON lain. Lebih
     * besar dari ini ditolak SEBELUM json_decode (hasil INVALID).
     */
    public const PDF_MAX_BODY_BYTES = FmsReceiptPdfVerifier::MAX_BASE64_CHARS + 16384;

    private function __construct(
        private readonly string $url,
        private readonly string $path,
        private readonly string $keyId,
        private readonly string $secret,
        private readonly int $timeout,
    ) {}

    /** Klien untuk target ini, atau null bila kredensial belum lengkap atau URL-nya tidak dapat dipakai (lihat problem()). */
    public static function forTarget(string $target): ?self
    {
        if (self::problem($target) !== null) {
            return null;
        }

        $connection = FmsConfig::connection($target);
        $parts = $connection === null ? false : parse_url($connection['url']);

        if ($connection === null || ! is_array($parts)) {
            return null;
        }

        $path = (string) ($parts['path'] ?? '');

        return new self($connection['url'], $path === '' ? '/' : $path, $connection['key_id'], $connection['secret'], FmsConfig::httpTimeout());
    }

    /**
     * Mengapa target ini tidak dapat dikirimi (teks pendek untuk halaman admin dan perintah; tidak memuat nilai apa pun), atau
     * null bila siap. Pemeriksaan URL: skema https (http hanya untuk host lokal atau lingkungan local/testing), tanpa userinfo,
     * query, atau fragmen (yang ditandatangani adalah path yang dilihat FMS).
     */
    public static function problem(string $target): ?string
    {
        $connection = FmsConfig::connection($target);

        if ($connection === null) {
            return 'kredensial belum lengkap (URL, Key ID, dan rahasia)';
        }

        $parts = parse_url($connection['url']);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return 'URL tidak sah';
        }

        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return 'URL tidak boleh memuat userinfo, query, atau fragmen';
        }

        $scheme = strtolower((string) $parts['scheme']);
        $host = strtolower(trim((string) $parts['host'], '[]'));
        $local = in_array($host, ['localhost', '127.0.0.1', '::1'], true) || app()->environment(['local', 'testing']);

        if ($scheme === 'https' || ($scheme === 'http' && $local)) {
            return null;
        }

        return 'URL harus https';
    }

    /** Batas waktu permintaan (detik): pendek supaya FMS yang lambat tidak menahan cron. */
    public function timeout(): int
    {
        return $this->timeout;
    }

    public function connectTimeout(): int
    {
        return min(self::CONNECT_TIMEOUT, $this->timeout);
    }

    /**
     * Permintaan siap kirim untuk satu percobaan (belum dikirim): header tanda tangan dengan nonce dan cap waktu BARU, badan
     * beku apa adanya, Idempotency-Key tetap, User-Agent, batas waktu pendek, tanpa mengikuti redirect. Publik supaya tes dapat
     * memeriksa batas waktu dan header yang benar-benar dipakai (Http::fake tidak memperlihatkan opsi Guzzle).
     */
    public function pending(FmsOutbox $row): PendingRequest
    {
        $body = (string) $row->payload_json;
        $timestamp = Carbon::now()->getTimestamp();
        $nonce = FmsSignature::newNonce();

        return Http::withHeaders([
            'X-FMS-Key' => $this->keyId,
            'X-FMS-Timestamp' => (string) $timestamp,
            'X-FMS-Nonce' => $nonce,
            'X-FMS-Signature' => FmsSignature::sign($this->secret, 'POST', $this->path, [], $timestamp, $nonce, $body),
            // 'lms-tx:<id>' untuk percobaan otomatis, 'lms-tx:<id>:r<n>' sesudah Kirim ulang manual ke-n (kontrak bagian 3). Satu
            // baris selalu memakai kunci yang sama di semua percobaan otomatis (kunci diturunkan dari kolom yang tidak berubah).
            'Idempotency-Key' => $row->idempotencyKey(),
        ])
            ->withBody($body, 'application/json')
            ->withUserAgent(self::USER_AGENT)
            ->acceptJson()
            ->connectTimeout($this->connectTimeout())
            ->timeout($this->timeout)
            ->withoutRedirecting();
    }

    /**
     * L-8 email: permintaan GET kwitansi PDF siap kirim (belum dikirim): GET {url}/{lms_transaction_id}/pdf, skema FMS1 yang sama
     * dengan POST (string kanonik memakai metode GET, path yang ditandatangani = path URL koneksi + /{id}/pdf, tanpa query, badan KOSONG
     * sehingga hash badan = sha256 string kosong), header X-FMS-Key/Timestamp/Nonce/Signature dengan nonce dan cap waktu BARU, User-Agent
     * yang sama, TANPA Idempotency-Key (GET tidak menulis), tanpa mengikuti redirect, batas waktu max(FMS_HTTP_TIMEOUT, 20). Publik
     * supaya tes dapat memeriksa header dan opsi yang benar-benar dipakai.
     */
    public function receiptPdfPending(int $lmsTransactionId): PendingRequest
    {
        return $this->pdfRequest($lmsTransactionId, new FmsDownloadLimit(self::PDF_MAX_BODY_BYTES));
    }

    /** Permintaan GET PDF dengan batas unduhan $limit (on_headers dan sink php://memory; lihat FmsDownloadLimit). */
    private function pdfRequest(int $lmsTransactionId, FmsDownloadLimit $limit): PendingRequest
    {
        $path = rtrim($this->path, '/').'/'.$lmsTransactionId.'/pdf';
        $timestamp = Carbon::now()->getTimestamp();
        $nonce = FmsSignature::newNonce();

        return Http::withHeaders([
            'X-FMS-Key' => $this->keyId,
            'X-FMS-Timestamp' => (string) $timestamp,
            'X-FMS-Nonce' => $nonce,
            'X-FMS-Signature' => FmsSignature::sign($this->secret, 'GET', $path, [], $timestamp, $nonce, ''),
        ])
            ->withUserAgent(self::USER_AGENT)
            ->acceptJson()
            ->connectTimeout($this->connectTimeout())
            ->timeout(max($this->timeout, self::PDF_MIN_TIMEOUT))
            ->withoutRedirecting()
            // Batas ukuran sebelum badan masuk memori, dan sink php://memory (sink bawaan php://temp pindah ke berkas sementara di atas 2 MiB).
            ->withOptions(['sink' => $limit->sink(), 'on_headers' => $limit->onHeaders()]);
    }

    /**
     * L-8 email: ambil kwitansi PDF sebuah transaksi dari FMS (GET .../lms-sales/{id}/pdf, scope lms-sales:read). Satu permintaan, tanpa
     * retry di klien. TIDAK melempar galat dan TIDAK mencatat apa pun (log, URL, host, Key ID, rahasia, atau isi respons): apa pun yang
     * terjadi dikembalikan sebagai hasil terklasifikasi (FmsReceiptPdfResult). GET tidak pernah menulis fms_outbox dan tidak ikut
     * penahanan target (FmsTargetHold hanya bereaksi pada hasil POST).
     */
    public function receiptPdf(int $lmsTransactionId): FmsReceiptPdfResult
    {
        if ($lmsTransactionId <= 0) {
            return new FmsReceiptPdfResult(FmsReceiptPdfResult::FAILED, null, FmsReceiptEmailCodes::FMS_CLIENT_ERROR);
        }

        $limit = new FmsDownloadLimit(self::PDF_MAX_BODY_BYTES);

        try {
            $response = $this->pdfRequest($lmsTransactionId, $limit)->get(rtrim($this->url, '/').'/'.$lmsTransactionId.'/pdf');
        } catch (\Throwable $e) {
            // Respons lebih besar dari batas (Content-Length atau badan chunked): diputus sebelum memenuhi memori. Deterministik, seperti
            // badan terlalu besar yang lolos unduhan: hasil INVALID (jadwal ulang dengan backoff, tanpa menghitung pemutus transport).
            if ($limit->exceeded) {
                return new FmsReceiptPdfResult(FmsReceiptPdfResult::INVALID, null, FmsReceiptEmailCodes::FMS_INVALID_RESPONSE);
            }

            if ($e instanceof ConnectionException) {
                // Pesan cURL bisa memuat host dan alamat IP: hanya golongannya yang disimpan.
                return new FmsReceiptPdfResult(
                    FmsReceiptPdfResult::RETRY,
                    null,
                    stripos($e->getMessage(), 'timed out') !== false ? FmsReceiptEmailCodes::FMS_TIMEOUT : FmsReceiptEmailCodes::FMS_CONNECTION,
                );
            }

            return new FmsReceiptPdfResult(FmsReceiptPdfResult::RETRY, null, FmsReceiptEmailCodes::FMS_CLIENT_ERROR);
        }

        return self::interpretPdf($response);
    }

    /** Klasifikasi respons GET PDF (lihat FmsReceiptPdfResult). Publik supaya tabelnya bisa diuji langsung. */
    public static function interpretPdf(Response $response): FmsReceiptPdfResult
    {
        $status = $response->status();

        if ($status === 200) {
            return self::interpretPdfBody($response);
        }

        if ($status === 404) {
            return new FmsReceiptPdfResult(FmsReceiptPdfResult::NOT_FOUND, 404, FmsReceiptEmailCodes::FMS_NOT_FOUND);
        }

        if ($status === 401) {
            $json = $response->json();
            $error = is_array($json) && is_array($json['error'] ?? null) ? $json['error'] : [];

            return in_array(self::token($error['code'] ?? null), self::RECOVERABLE_AUTH_CODES, true)
                ? new FmsReceiptPdfResult(FmsReceiptPdfResult::RETRY, 401, FmsReceiptEmailCodes::FMS_AUTH_TEMPORARY)
                : new FmsReceiptPdfResult(FmsReceiptPdfResult::AUTH, 401, FmsReceiptEmailCodes::FMS_AUTH);
        }

        if ($status === 403) {
            return new FmsReceiptPdfResult(FmsReceiptPdfResult::AUTH, 403, FmsReceiptEmailCodes::FMS_FORBIDDEN);
        }

        if ($status === 429) {
            return new FmsReceiptPdfResult(FmsReceiptPdfResult::RETRY, 429, FmsReceiptEmailCodes::FMS_RATE_LIMITED);
        }

        if ($status >= 500) {
            return new FmsReceiptPdfResult(FmsReceiptPdfResult::RETRY, $status, FmsReceiptEmailCodes::FMS_SERVER_ERROR);
        }

        // 408/425/409 dan 2xx selain 200 (tidak ada di kontrak): sementara, dicoba lagi.
        if (in_array($status, [408, 425, 409], true) || ($status >= 200 && $status < 300)) {
            return new FmsReceiptPdfResult(FmsReceiptPdfResult::RETRY, $status, FmsReceiptEmailCodes::http($status));
        }

        // 400, 3xx (URL salah: redirect tidak diikuti), dan 4xx lain: deterministik.
        return new FmsReceiptPdfResult(FmsReceiptPdfResult::FAILED, $status, FmsReceiptEmailCodes::http($status));
    }

    /** 200: badan dibatasi SEBELUM json_decode; nomor kwitansi dan pdfBase64 harus berupa string (isinya diperiksa verifikator). */
    private static function interpretPdfBody(Response $response): FmsReceiptPdfResult
    {
        $invalid = new FmsReceiptPdfResult(FmsReceiptPdfResult::INVALID, 200, FmsReceiptEmailCodes::FMS_INVALID_RESPONSE);

        if (strlen($response->body()) > self::PDF_MAX_BODY_BYTES) {
            return $invalid;
        }

        $json = $response->json();

        if (! is_array($json)) {
            return $invalid;
        }

        // Bentuk respons belum terverifikasi terhadap FMS asli: bidang boleh di bawah "data" atau di puncak (seperti interpret()).
        $data = is_array($json['data'] ?? null) ? $json['data'] : $json;
        $number = $data['invoiceNumber'] ?? null;
        $base64 = $data['pdfBase64'] ?? null;

        if (! is_string($number) || $number === '' || strlen($number) > 64 || ! is_string($base64)) {
            return $invalid;
        }

        $type = $data['documentType'] ?? null;

        return new FmsReceiptPdfResult(
            FmsReceiptPdfResult::OK,
            200,
            null,
            $number,
            is_string($type) && preg_match('/^[A-Za-z0-9_.:-]{1,40}$/', $type) === 1 ? $type : null,
            $base64,
        );
    }

    /** Kirim payload beku sebuah baris 'sale'. Tidak melempar galat: apa pun yang terjadi dikembalikan sebagai hasil yang terklasifikasi. */
    public function send(FmsOutbox $row): FmsSendResult
    {
        try {
            $response = $this->pending($row)->post($this->url);
        } catch (ConnectionException $e) {
            // Pesan cURL bisa memuat host dan alamat IP: hanya golongannya yang disimpan.
            return new FmsSendResult(FmsSendResult::RETRY, null, null, null, null, stripos($e->getMessage(), 'timed out') !== false ? 'timeout' : 'koneksi gagal');
        } catch (\Throwable $e) {
            return new FmsSendResult(FmsSendResult::RETRY, null, null, null, null, 'galat klien ('.class_basename($e).')');
        }

        return self::interpret($response);
    }

    /** Klasifikasi respons menurut kontrak bagian 3 dan docs/INTEGRATION.md bagian 3. Publik supaya tabelnya bisa diuji langsung. */
    public static function interpret(Response $response): FmsSendResult
    {
        $status = $response->status();
        $json = $response->json();
        $json = is_array($json) ? $json : [];
        $error = is_array($json['error'] ?? null) ? $json['error'] : [];
        $code = self::token($error['code'] ?? null);

        if ($status === 201 || $status === 200) {
            $data = is_array($json['data'] ?? null) ? $json['data'] : $json;
            $receipt = self::receipt($data['receipt_number'] ?? null);

            if ($receipt === null) {
                // Tidak ada baris 'terkirim' tanpa nomor kwitansi: finance tidak punya yang dicocokkan dan penyimpangan bentuk
                // respons FMS tidak akan terlihat. Mengulang percuma (FMS memutar ulang jawaban yang sama), jadi perlu_ditinjau.
                return new FmsSendResult(FmsSendResult::UNCONFIRMED, $status, null, null, null, 'HTTP '.$status.' tanpa nomor kwitansi yang terbaca', $status === 200);
            }

            return new FmsSendResult(FmsSendResult::SENT, $status, null, null, $receipt, null, $status === 200);
        }

        // 401 yang dapat pulih (docs/INTEGRATION.md FMS bagian 3): jam melenceng (TIMESTAMP_SKEW) dan nonce terpakai (NONCE_REPLAYED;
        // tiap percobaan memakai nonce baru). Bukan kredensial salah: dicoba lagi dengan jadwal biasa, bukan 'gagal' permanen.
        if ($status === 401 && in_array($code, self::RECOVERABLE_AUTH_CODES, true)) {
            return new FmsSendResult(FmsSendResult::RETRY, 401, $code, self::retryAfter($response), null, 'HTTP 401 '.$code);
        }

        if ($status === 422) {
            $reason = self::token($error['reason'] ?? null)
                ?? self::token($json['reason'] ?? null)
                ?? self::token(is_array($error['details'] ?? null) ? ($error['details']['reason'] ?? null) : null)
                ?? $code;

            return new FmsSendResult(FmsSendResult::REJECTED, 422, $reason, null, null, 'HTTP 422');
        }

        // 409 LMS_TRANSACTION_CONFLICT (kontrak bagian 3): kwitansi untuk lms_transaction_id ini sudah ada di FMS dengan isi berbeda.
        // Mengulangnya (kunci dan isi sama) selalu menghasilkan jawaban yang sama, jadi bukan retry: perlu_ditinjau, pemulihannya Tutup
        // sesudah finance mencocokkan di Admin FMS. 409 lain (IDEMPOTENCY_IN_PROGRESS, tanpa kode) tetap dicoba lagi.
        if ($status === 409 && $code === FmsOutbox::REASON_FMS_CONFLICT) {
            return new FmsSendResult(FmsSendResult::REJECTED, 409, $code, null, null, 'HTTP 409 '.$code);
        }

        if (in_array($status, [409, 429, 408, 425], true) || $status >= 500) {
            return new FmsSendResult(FmsSendResult::RETRY, $status, $code, self::retryAfter($response), null, 'HTTP '.$status);
        }

        if ($status >= 200 && $status < 300) {
            // 2xx selain 200/201 tidak ada di kontrak: ulangi (aman, kunci idempotensi sama) alih-alih menganggapnya terkirim.
            return new FmsSendResult(FmsSendResult::RETRY, $status, $code, self::retryAfter($response), null, 'HTTP '.$status.' tak terduga');
        }

        // 400/401/403 (konfigurasi atau permintaan salah), 3xx (URL salah: redirect tidak diikuti), dan 4xx lain: deterministik.
        return new FmsSendResult(FmsSendResult::FAILED, $status, $code, null, null, 'HTTP '.$status);
    }

    /** Retry-After dalam detik (angka atau tanggal HTTP), dibatasi 1 detik sampai 24 jam; null bila tidak ada atau tak terbaca. */
    private static function retryAfter(Response $response): ?int
    {
        $value = trim((string) $response->header('Retry-After'));

        if ($value === '') {
            return null;
        }

        if (preg_match('/^\d{1,9}$/', $value) === 1) {
            $seconds = (int) $value;
        } else {
            try {
                $seconds = Carbon::parse($value)->getTimestamp() - Carbon::now()->getTimestamp();
            } catch (\Throwable) {
                return null;
            }
        }

        return max(FmsRetryPolicy::MIN_RETRY_AFTER, min(FmsRetryPolicy::MAX_RETRY_AFTER, $seconds));
    }

    /** Kode/reason yang aman dicatat: hanya [A-Za-z0-9_.:-], 1 sampai 100 karakter; selain itu null (isi respons bebas tidak disimpan). */
    private static function token(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[A-Za-z0-9_.:-]{1,100}$/', $value) === 1 ? $value : null;
    }

    /** Nomor kwitansi (mis. LMS-2027-000123): huruf, angka, titik, garis, garis miring; maks. 64. */
    private static function receipt(mixed $value): ?string
    {
        return is_string($value) && preg_match('#^[A-Za-z0-9._/-]{1,64}$#', $value) === 1 ? $value : null;
    }
}
