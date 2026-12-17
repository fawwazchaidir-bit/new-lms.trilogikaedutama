<?php

namespace App\Services\Tracking;

use App\Models\Transaction;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Paket E (E2, 3.3): Meta Conversions API (server). Dipanggil SETELAH respons terkirim dan di luar transaksi DB
 * (lihat ConversionTracker), dengan timeout 5 detik dan tanpa percobaan ulang yang memblokir. Gagal = satu baris log
 * `meta.capi_failed` (kode transaksi + kelas galat, tanpa data pribadi) dan penanda di transaksi untuk
 * `meta:capi-resend`.
 */
class MetaCapi
{
    public function enabled(): bool
    {
        return filled(config('tracking.meta.pixel_id')) && filled(config('tracking.meta.capi_token'));
    }

    /**
     * Purchase untuk transaksi lunas, atau null bila tidak boleh dikirim:
     *  - transaksi Rp 0 (promo 100% / kursus gratis);
     *  - transaksi bertanda perlu tinjauan (needs_review_at): uangnya belum tentu sah.
     * Bundle dan kursus sama-sama boleh; content_ids berisi ID bundle untuk bundle.
     *
     * @return array<string, mixed>|null
     */
    public function purchaseEvent(Transaction $transaction): ?array
    {
        if (! $transaction->isPaid() || (int) round((float) $transaction->amount) <= 0 || $transaction->needs_review_at) {
            return null;
        }

        $transaction->loadMissing('user', 'course', 'bundle');
        $isBundle = (bool) $transaction->bundle_id;
        $contentId = (string) ($isBundle ? $transaction->bundle_id : $transaction->course_id);
        $url = $transaction->course ? route('courses.show', $transaction->course->slug) : url('/courses');

        return [
            'event_name' => 'Purchase',
            'event_time' => $transaction->paidMoment()->getTimestamp(), // waktu LUNAS, bukan updated_at (audit E2)
            'event_id' => 'purchase-'.$transaction->code,
            'action_source' => 'website',
            'event_source_url' => $url,
            'user_data' => $this->userData($transaction),
            'custom_data' => [
                'value' => (int) round((float) $transaction->amount), // nominal yang benar-benar dibayar, setelah promo
                'currency' => 'IDR',
                'content_ids' => [$contentId],
                'content_type' => 'product',
                'order_id' => $transaction->code,
            ],
        ];
    }

    /** Lead (form tamu berhasil atau pembeli login memulai checkout): event_id sama dengan event browser. */
    public function leadEvent(Transaction $transaction, string $eventId, string $url): ?array
    {
        $transaction->loadMissing('user');

        return [
            'event_name' => 'Lead',
            'event_time' => time(),
            'event_id' => $eventId,
            'action_source' => 'website',
            'event_source_url' => $url,
            'user_data' => $this->userData($transaction),
            'custom_data' => [
                'value' => (int) round((float) $transaction->original_amount),
                'currency' => 'IDR',
                'content_ids' => [(string) ($transaction->bundle_id ?: $transaction->course_id)],
                'content_type' => 'product',
            ],
        ];
    }

    /**
     * Data pencocokan HANYA bila pembeli menyetujui cookie saat transaksi dibuat (marketing_consent = true). Tanpa
     * persetujuan: tidak ada email, telepon, nama, fbp/fbc, IP, atau user agent yang dikirim (objek kosong).
     *
     * @return array<string, mixed>|object
     */
    public function userData(Transaction $transaction): array|object
    {
        if ($transaction->marketing_consent !== true || ! $transaction->user) {
            return (object) [];
        }

        $user = $transaction->user;
        $meta = (array) ($transaction->attribution['meta'] ?? []);

        $name = trim((string) preg_replace('/\s+/u', ' ', (string) $user->name));
        $parts = explode(' ', mb_strtolower($name), 2);

        // Audit E2: nilai kosong TIDAK di-hash (hash string kosong adalah nilai tetap yang sama untuk semua orang dan
        // merusak pencocokan); field-nya dilewati.
        $email = mb_strtolower(trim((string) $user->email));
        $phone = $user->phone ? (string) PhoneNumber::normalize($user->phone) : '';
        $first = str_replace(' ', '', $parts[0] ?? '');
        $last = str_replace(' ', '', $parts[1] ?? '');

        $data = [
            'em' => $email !== '' ? [self::hash($email)] : null,
            'ph' => $phone !== '' ? [self::hash($phone)] : null,
            'fn' => $first !== '' ? [self::hash($first)] : null,
            'ln' => $last !== '' ? [self::hash($last)] : null,
            'fbp' => $meta['fbp'] ?? null,
            'fbc' => $meta['fbc'] ?? null,
            'client_ip_address' => $meta['ip'] ?? null,
            'client_user_agent' => $meta['ua'] ?? null,
        ];

        return array_filter($data, fn ($value) => $value !== null && $value !== [''] && $value !== '');
    }

    /** SHA-256 heksa dari nilai yang sudah dinormalkan (huruf kecil, tanpa spasi). */
    public static function hash(string $normalized): string
    {
        return hash('sha256', $normalized);
    }

    /**
     * Kirim satu atau beberapa event. Mengembalikan true bila Meta menjawab sukses. Tidak melempar galat.
     *
     * @param  list<array<string, mixed>>  $events
     */
    public function send(array $events, string $logCode): bool
    {
        if (! $this->enabled() || $events === []) {
            return false;
        }

        $payload = ['data' => $events];
        if (filled($testCode = config('tracking.meta.test_event_code'))) {
            $payload['test_event_code'] = $testCode;
        }

        $url = 'https://graph.facebook.com/'.config('tracking.meta.graph_version').'/'.config('tracking.meta.pixel_id').'/events';

        try {
            $response = Http::timeout((int) config('tracking.meta.timeout', 5))
                ->acceptJson()
                ->asJson()
                ->post($url.'?access_token='.urlencode((string) config('tracking.meta.capi_token')), $payload);

            if ($response->successful()) {
                return true;
            }

            // Kode status saja: isi respons Meta bisa memuat data yang kita kirim.
            Log::warning('meta.capi_failed', ['code' => $logCode, 'exception' => 'HTTP '.$response->status()]);
        } catch (\Throwable $e) {
            Log::warning('meta.capi_failed', ['code' => $logCode, 'exception' => $e::class]);
        }

        return false;
    }

    /** Kirim Purchase dan catat penandanya di transaksi (terkirim atau gagal). */
    public function sendPurchase(Transaction $transaction): bool
    {
        // Audit E2: Purchase yang sudah terkirim tidak dikirim lagi (mis. admin menggeser status lunas -> pending -> lunas).
        if ($transaction->capi_purchase_sent_at) {
            return true;
        }

        $event = $this->purchaseEvent($transaction);

        if ($event === null) {
            return false;
        }

        $ok = $this->send([$event], $transaction->code);

        $transaction->forceFill($ok
            ? ['capi_purchase_sent_at' => now(), 'capi_purchase_failed_at' => null]
            : ['capi_purchase_failed_at' => now()])->saveQuietly();

        return $ok;
    }
}
