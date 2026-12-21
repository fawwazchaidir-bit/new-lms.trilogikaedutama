<?php

namespace App\Services\Fms;

use App\Models\FmsOutbox;
use App\Support\FmsConfig;
use Illuminate\Http\Client\ConnectionException;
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
 * 'lms-tx:<transactions.id>' yang sama.
 *
 * Tidak pernah mencatat (log, pesan galat, hasil) rahasia, Key ID, URL, header, isi payload, maupun isi respons.
 */
final class FmsClient
{
    public const USER_AGENT = 'TrilogikaLMS-FmsOutbox/1';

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

    /** Kirim payload beku sebuah baris 'sale'. Tidak melempar galat: apa pun yang terjadi dikembalikan sebagai hasil yang terklasifikasi. */
    public function send(FmsOutbox $row): FmsSendResult
    {
        $body = (string) $row->payload_json;
        $timestamp = Carbon::now()->getTimestamp();
        $nonce = FmsSignature::newNonce();

        try {
            $response = Http::withHeaders([
                'X-FMS-Key' => $this->keyId,
                'X-FMS-Timestamp' => (string) $timestamp,
                'X-FMS-Nonce' => $nonce,
                'X-FMS-Signature' => FmsSignature::sign($this->secret, 'POST', $this->path, [], $timestamp, $nonce, $body),
                'Idempotency-Key' => 'lms-tx:'.$row->transaction_id,
            ])
                ->withBody($body, 'application/json')
                ->withUserAgent(self::USER_AGENT)
                ->acceptJson()
                ->connectTimeout(min(5, $this->timeout))
                ->timeout($this->timeout)
                ->withoutRedirecting()
                ->post($this->url);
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

            return new FmsSendResult(FmsSendResult::SENT, $status, null, null, self::receipt($data['receipt_number'] ?? null), null, $status === 200);
        }

        if ($status === 422) {
            $reason = self::token($error['reason'] ?? null)
                ?? self::token($json['reason'] ?? null)
                ?? self::token(is_array($error['details'] ?? null) ? ($error['details']['reason'] ?? null) : null)
                ?? $code;

            return new FmsSendResult(FmsSendResult::REJECTED, 422, $reason, null, null, 'HTTP 422');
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
