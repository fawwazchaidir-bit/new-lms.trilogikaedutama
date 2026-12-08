<?php

namespace App\Services;

use App\Models\Course;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Pengirim webhook kursus LMS -> website utama (POST .../api/webhooks/lms/course-update).
 *
 * Kontrak (docs/LMS-WEBHOOK-HMAC.md di repo web utama):
 *  - X-LMS-Timestamp : unix time (detik) saat request dibuat
 *  - X-LMS-Signature : hex(hmac_sha256("{timestamp}.{raw_body}", secret))
 *  - raw_body        : string JSON PERSIS yang dikirim (tidak di-encode ulang setelah ditandatangani)
 *
 * Website menolak (401) secret mentah, timestamp lebih tua/lebih baru dari 300 detik dari jamnya, dan signature
 * yang sama bila sudah pernah sukses diproses. Karena itu timestamp dan signature dibuat BARU untuk setiap
 * percobaan, termasuk retry.
 */
class WebUtamaWebhook
{
    /** Batas waktu satu panggilan HTTP (detik). */
    private const TIMEOUT_SECONDS = 10;

    /** Status yang layak diulang: sibuk/sementara. 401/403/404/422 berarti konfigurasi atau data salah, jangan diulang. */
    private const RETRYABLE_STATUSES = [408, 425, 429, 500, 502, 503, 504];

    /**
     * @param  list<int>  $retryDelaysMs  jeda sebelum percobaan ke-2, ke-3, dst. (milidetik); kosong = tanpa retry.
     */
    public function __construct(private array $retryDelaysMs = [1000, 3000])
    {
    }

    /** hex(hmac_sha256("{timestamp}.{body}", secret)): persis seperti verifikasi di web utama. */
    public static function signature(string $timestamp, string $body, string $secret): string
    {
        return hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }

    /** Muatan kursus yang dikenal website utama (bentuk tidak berubah dari versi sebelumnya). */
    public static function coursePayload(Course $course): array
    {
        return [
            'id' => $course->id,
            'title' => $course->title,
            'slug' => $course->slug,
            'description' => $course->description,
            'price' => $course->price ?? 0,
            'thumbnail' => $course->thumbnail,
            'status' => $course->status,
            'category_name' => $course->category?->name,
        ];
    }

    /** Pesan galat bila URL atau secret belum diisi; null bila siap kirim. Tidak ada secret bawaan. */
    public function configurationProblem(): ?string
    {
        if ($this->url() === '') {
            return 'WEB_UTAMA_WEBHOOK_URL belum diisi di .env.';
        }

        if ($this->secret() === '') {
            return 'WEB_UTAMA_WEBHOOK_SECRET belum diisi di .env (harus sama dengan LMS_WEBHOOK_SECRET di web utama).';
        }

        return null;
    }

    /**
     * Tidak pernah melempar exception: semua kegagalan dikembalikan sebagai WebUtamaWebhookResult(ok: false).
     *
     * @param  array<string, mixed>  $course  isi `course` pada body (lihat coursePayload())
     */
    public function send(string $event, array $course): WebUtamaWebhookResult
    {
        if ($problem = $this->configurationProblem()) {
            Log::warning("WebUtamaWebhook: {$event} tidak dikirim. {$problem}", ['course_id' => $course['id'] ?? null]);

            return new WebUtamaWebhookResult(false, null, $problem, attempts: 0);
        }

        try {
            $body = json_encode(
                ['event' => $event, 'course' => $course],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            );
        } catch (\JsonException $e) {
            return new WebUtamaWebhookResult(false, null, 'Data kursus tidak bisa dijadikan JSON: '.$e->getMessage(), attempts: 0);
        }

        $maxAttempts = count($this->retryDelaysMs) + 1;
        $result = null;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            if ($attempt > 1) {
                usleep(max(0, (int) $this->retryDelaysMs[$attempt - 2]) * 1000);
            }

            $result = $this->attempt($event, $course, $body, $attempt);

            if ($result->ok || ! $this->shouldRetry($result)) {
                break;
            }
        }

        return $result;
    }

    private function attempt(string $event, array $course, string $body, int $attempt): WebUtamaWebhookResult
    {
        // Timestamp dan signature dibuat per percobaan: retry yang tertunda tidak melewati toleransi 300 detik.
        $timestamp = (string) now()->getTimestamp();

        try {
            $response = Http::timeout(self::TIMEOUT_SECONDS)
                ->withHeaders([
                    'X-LMS-Timestamp' => $timestamp,
                    'X-LMS-Signature' => self::signature($timestamp, $body, $this->secret()),
                    'Accept' => 'application/json',
                ])
                ->withBody($body, 'application/json')
                ->post($this->url());
        } catch (\Throwable $e) {
            // Bukan hanya ConnectionException: Guzzle membungkus galat cURL selain 5 kode koneksi (mis. SSL 60,
            // reset koneksi 56, terlalu banyak redirect) sebagai RequestException/TransferException. Semua galat
            // transport diperlakukan sama: dicatat, dilaporkan sebagai gagal (status null), dan boleh diulang.
            Log::error("WebUtamaWebhook: {$event} gagal tersambung", [
                'course_id' => $course['id'] ?? null,
                'attempt' => $attempt,
                'exception' => $e::class,
                'error' => $e->getMessage(),
            ]);

            return new WebUtamaWebhookResult(false, null, 'Tidak dapat tersambung ke web utama: '.$e->getMessage(), attempts: $attempt);
        }

        if ($response->successful()) {
            $ignored = $this->isIgnored($response);

            Log::info("WebUtamaWebhook: {$event} diterima", [
                'course_id' => $course['id'] ?? null,
                'status' => $response->status(),
                'ignored' => $ignored,
            ]);

            return new WebUtamaWebhookResult(
                true,
                $response->status(),
                $ignored ? 'Diabaikan web utama: program kursus ini sudah dihapus di web utama.' : 'Diterima web utama.',
                $ignored,
                $attempt,
            );
        }

        Log::error("WebUtamaWebhook: {$event} ditolak", [
            'course_id' => $course['id'] ?? null,
            'status' => $response->status(),
            'attempt' => $attempt,
            'body' => mb_substr($response->body(), 0, 300),
        ]);

        return new WebUtamaWebhookResult(false, $response->status(), $this->failureMessage($response), attempts: $attempt);
    }

    private function shouldRetry(WebUtamaWebhookResult $result): bool
    {
        // Gagal sambung (status null) dan status sementara diulang; 401/403/404/422 tidak.
        return $result->status === null || in_array($result->status, self::RETRYABLE_STATUSES, true);
    }

    private function isIgnored(Response $response): bool
    {
        return str_contains(strtolower((string) $response->json('message', '')), 'event ignored');
    }

    private function failureMessage(Response $response): string
    {
        $status = $response->status();

        return match (true) {
            $status === 401 => 'HTTP 401: ditolak web utama. Cek WEB_UTAMA_WEBHOOK_SECRET sama dengan LMS_WEBHOOK_SECRET di web utama, dan jam server LMS sinkron (selisih maksimum 300 detik).',
            $status === 422 => 'HTTP 422: data kursus ditolak web utama.',
            default => "HTTP {$status}: web utama gagal memproses.",
        };
    }

    private function url(): string
    {
        return trim((string) config('services.web_utama.webhook_url'));
    }

    private function secret(): string
    {
        return (string) config('services.web_utama.webhook_secret');
    }
}
