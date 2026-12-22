<?php

namespace App\Services;

use App\Models\Course;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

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
 *
 * Perlakuan respons web utama (kontrak L-2):
 *  - 2xx (termasuk 200 "Program deleted, event ignored")  : sukses, tidak diulang
 *  - 400 / 401 / 403 / 404 / 422                           : gagal, TIDAK diulang (konfigurasi atau data salah)
 *  - 408 / 425 / 429 / 500 / 502 / 503 / 504, timeout, gagal sambung : diulang maksimal 3 kali (4 percobaan
 *    total) dengan jeda 1 dtk, 3 dtk, 9 dtk; timestamp dan signature BARU di tiap percobaan
 */
class WebUtamaWebhook
{
    /** Batas waktu satu panggilan HTTP (detik). */
    private const TIMEOUT_SECONDS = 10;

    /** Status yang layak diulang: sibuk/sementara. 401/403/404/422 berarti konfigurasi atau data salah, jangan diulang. */
    private const RETRYABLE_STATUSES = [408, 425, 429, 500, 502, 503, 504];

    /**
     * @param  list<int>  $retryDelaysMs  jeda sebelum retry ke-1, ke-2, dst. (milidetik); kosong = tanpa retry.
     *                                    Bawaan: 3 retry (4 percobaan) dengan backoff 1 dtk, 3 dtk, 9 dtk.
     */
    public function __construct(private array $retryDelaysMs = [1000, 3000, 9000])
    {
    }

    /** hex(hmac_sha256("{timestamp}.{body}", secret)): persis seperti verifikasi di web utama. */
    public static function signature(string $timestamp, string $body, string $secret): string
    {
        return hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }

    /**
     * Muatan kursus sesuai kontrak web utama (LmsWebhookController::payloadProblem):
     *  - id: int; title: string; status: string ('published' = aktif di web utama)
     *  - price: angka (int/float), BUKAN string "150000.00". Web utama tidak pernah men-default harga ke 0 (Rp0 berarti
     *    gratis), jadi harga yang tidak valid dihilangkan dari muatan, tidak dikirim sebagai 0.
     *  - description, category_name, thumbnail: string atau null (tidak pernah array/objek)
     */
    public static function coursePayload(Course $course): array
    {
        $payload = [
            'id' => (int) $course->id,
            'title' => (string) $course->title,
            'slug' => (string) $course->slug,
            'description' => self::text($course->description),
            'price' => self::price($course->price),
            'thumbnail' => self::text($course->thumbnail),
            'status' => strtolower(trim((string) $course->status)),
            'category_name' => self::text($course->category?->name),
        ];

        if ($payload['price'] === null) {
            unset($payload['price']);
        }

        return $payload;
    }

    /** Angka (int bila bulat, float bila pecahan) dari nilai harga; null bila bukan angka, negatif, atau tak hingga. */
    public static function price(mixed $value): int|float|null
    {
        if (is_string($value)) {
            $value = trim($value);
        }

        if (! (is_int($value) || is_float($value) || (is_string($value) && $value !== '' && is_numeric($value)))) {
            return null;
        }

        $number = $value + 0; // string numerik -> int/float

        if ((is_float($number) && ! is_finite($number)) || $number < 0) {
            return null;
        }

        if (is_float($number) && floor($number) === $number && $number < 1.0e15) {
            return (int) $number;
        }

        return $number;
    }

    /** String, atau null bila kosong/tidak ada. Array/objek tidak pernah lolos. */
    private static function text(mixed $value): ?string
    {
        if ($value === null || is_array($value) || (is_object($value) && ! $value instanceof \Stringable)) {
            return null;
        }

        $text = (string) $value;

        return $text === '' ? null : $text;
    }

    /**
     * Alasan muatan tidak memenuhi kontrak web utama (sehingga pasti dijawab 422 di sana), atau null bila valid.
     * Memeriksa lebih dulu di sisi LMS supaya pesannya jelas dan tidak membuang satu request.
     *
     * @param  array<string, mixed>  $course
     */
    public static function payloadProblem(string $event, array $course): ?string
    {
        $id = $course['id'] ?? null;

        if (! (is_int($id) && $id > 0)) {
            return 'course.id harus angka bulat (int) positif';
        }

        if ($event === 'course.deleted') {
            return null;
        }

        if (! (isset($course['title']) && is_string($course['title']) && trim($course['title']) !== '')) {
            return 'course.title harus berupa teks yang tidak kosong';
        }

        if (! (isset($course['status']) && is_string($course['status']) && $course['status'] !== '')) {
            return "course.status harus berupa teks (mis. 'published')";
        }

        if (array_key_exists('price', $course) && ! ((is_int($course['price']) || is_float($course['price'])) && is_finite($course['price']) && $course['price'] >= 0)) {
            return 'course.price harus berupa angka (int/float) >= 0, bukan teks';
        }

        foreach (['description', 'category_name', 'thumbnail'] as $field) {
            if (isset($course[$field]) && ! is_string($course[$field])) {
                return "course.{$field} harus berupa teks (atau null), bukan array/objek/angka";
            }
        }

        return null;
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

        if ($problem = self::payloadProblem($event, $course)) {
            Log::warning("WebUtamaWebhook: {$event} tidak dikirim, muatan tidak sesuai kontrak web utama: {$problem}", ['course_id' => $course['id'] ?? null]);

            return new WebUtamaWebhookResult(false, null, 'Data kursus tidak sesuai kontrak web utama: '.$problem.'.', attempts: 0);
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
                Sleep::for(max(0, (int) $this->retryDelaysMs[$attempt - 2]))->milliseconds();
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
        // 'message' bisa berupa array/objek (proxy, WAF, atau web utama yang berubah): jangan di-cast ke string.
        $message = $response->json('message');

        return is_string($message) && str_contains(strtolower($message), 'event ignored');
    }

    private function failureMessage(Response $response): string
    {
        $status = $response->status();

        return match (true) {
            $status === 400 => 'HTTP 400: web utama menolak bentuk request (event atau course kosong). Tidak diulang.',
            $status === 401 => 'HTTP 401: ditolak web utama. Cek WEB_UTAMA_WEBHOOK_SECRET sama dengan LMS_WEBHOOK_SECRET di web utama, dan jam server LMS sinkron (selisih maksimum 300 detik).',
            $status === 422 => 'HTTP 422: data kursus ditolak web utama (id, title, atau status tidak valid). Tidak diulang.',
            $status === 503 => 'HTTP 503: web utama sedang sibuk; sudah diulang sampai batas.',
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
