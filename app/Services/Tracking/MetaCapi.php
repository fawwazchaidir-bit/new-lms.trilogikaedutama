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

    /** Batas Meta: event yang lebih tua dari 7 hari ditolak. */
    public const MAX_EVENT_AGE_DAYS = 7;

    /** Pembeli menyetujui cookie saat transaksi dibuat (marketing_consent = true). */
    public static function consented(Transaction $transaction): bool
    {
        return $transaction->marketing_consent === true;
    }

    /** Keputusan pemilik E2-3: tanpa persetujuan tetap dikirim, tanpa data pribadi. Saklar: META_CAPI_WITHOUT_CONSENT. */
    public function sendsWithoutConsent(): bool
    {
        return (bool) config('tracking.meta.send_without_consent', true);
    }

    /**
     * Purchase untuk transaksi lunas, atau null bila tidak boleh dikirim:
     *  - transaksi Rp 0 (promo 100% / kursus gratis);
     *  - transaksi bertanda perlu tinjauan (needs_review_at): uangnya belum tentu sah;
     *  - tanpa persetujuan cookie bila saklar META_CAPI_WITHOUT_CONSENT mati.
     * Bundle dan kursus sama-sama boleh; content_ids berisi ID bundle untuk bundle.
     *
     * @return array<string, mixed>|null
     */
    public function purchaseEvent(Transaction $transaction): ?array
    {
        if (! $transaction->isPaid() || (int) round((float) $transaction->amount) <= 0 || $transaction->needs_review_at) {
            return null;
        }

        if (! self::consented($transaction) && ! $this->sendsWithoutConsent()) {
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
        ] + $this->sourceFields($transaction, $url) + [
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
        if (! self::consented($transaction) && ! $this->sendsWithoutConsent()) {
            return null;
        }

        $transaction->loadMissing('user');

        return [
            'event_name' => 'Lead',
            'event_time' => time(),
            'event_id' => $eventId,
        ] + $this->sourceFields($transaction, $url) + [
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
     * Lead dari permintaan "Kabari saya" (E13): tidak ada transaksi, jadi persetujuan dibaca dari cookie saat permintaan dibuat.
     * Kebijakan sama dengan transaksi (E2-3): DENGAN persetujuan membawa email/telepon/nama yang di-hash (plus IP dan user agent
     * permintaan); TANPA persetujuan hanya `external_id` buram (hash dari ID permintaan), tanpa data pribadi apa pun.
     *
     * @return array<string, mixed>|null
     */
    public function leadRequestEvent(\App\Models\LeadRequest $lead, bool $consented, string $url, ?string $ip = null, ?string $userAgent = null): ?array
    {
        if (! $consented && ! $this->sendsWithoutConsent()) {
            return null;
        }

        $eventId = 'lead-request-'.$lead->getKey();

        if (! $consented) {
            $userData = ['external_id' => [self::hash($eventId)]];
        } else {
            $name = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $lead->name)));
            $parts = explode(' ', $name, 2);
            $phone = $lead->whatsapp ? (string) PhoneNumber::normalize($lead->whatsapp) : '';
            $email = mb_strtolower(trim((string) $lead->email));
            $first = str_replace(' ', '', $parts[0] ?? '');
            $last = str_replace(' ', '', $parts[1] ?? '');

            $userData = array_filter([
                'em' => $email !== '' ? [self::hash($email)] : null,
                'ph' => $phone !== '' ? [self::hash($phone)] : null,
                'fn' => $first !== '' ? [self::hash($first)] : null,
                'ln' => $last !== '' ? [self::hash($last)] : null,
                'client_ip_address' => $ip,
                'client_user_agent' => $userAgent ? mb_substr($userAgent, 0, 400) : null,
            ], fn ($value) => $value !== null && $value !== [''] && $value !== '');
        }

        return [
            'event_name' => 'Lead',
            'event_time' => time(),
            'event_id' => $eventId,
            'action_source' => $consented ? 'website' : 'other',
            'event_source_url' => $url,
            'user_data' => $userData,
            'custom_data' => [
                'currency' => 'IDR',
                'content_ids' => [(string) $lead->course_id],
                'content_type' => 'product',
                'content_category' => $lead->type,
            ],
        ];
    }

    /**
     * Lead dari form permintaan penawaran In-House (E8): tidak ada transaksi, jadi persetujuan dibaca dari cookie saat permintaan dibuat.
     * `event_id` = `inhouse-{id}`, SAMA dengan eventID Pixel di halaman konfirmasi, supaya Meta mendeduplikasi event browser dan server
     * (dengan persetujuan keduanya terkirim; tanpa persetujuan hanya event server ini yang ada).
     *
     * Kebijakan E2-3 (sama dengan transaksi dan "Kabari saya"): DENGAN persetujuan membawa email/telepon/nama yang di-hash, plus fbp/fbc,
     * IP, dan user agent permintaan ($matching, dari Consent::matchingData); TANPA persetujuan hanya `external_id` buram (hash dari
     * event_id), tanpa data pribadi apa pun. Nama instansi, jumlah peserta, dan catatan TIDAK PERNAH dikirim ke Meta.
     *
     * @param  array<string, string>  $matching  fbp, fbc, ip, ua (kosong bila tanpa persetujuan)
     * @return array<string, mixed>|null
     */
    public function inhouseLeadEvent(\App\Models\InhouseRequest $request, bool $consented, string $url, array $matching = []): ?array
    {
        if (! $consented && ! $this->sendsWithoutConsent()) {
            return null;
        }

        $eventId = 'inhouse-'.$request->getKey();

        if (! $consented) {
            $userData = ['external_id' => [self::hash($eventId)]];
        } else {
            $name = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $request->name)));
            $parts = explode(' ', $name, 2);
            $phone = (string) PhoneNumber::normalize($request->phone);
            $email = mb_strtolower(trim((string) $request->email));
            $first = str_replace(' ', '', $parts[0] ?? '');
            $last = str_replace(' ', '', $parts[1] ?? '');

            // Nilai kosong TIDAK di-hash (hash string kosong sama untuk semua orang dan merusak pencocokan): field dilewati.
            $userData = array_filter([
                'em' => $email !== '' ? [self::hash($email)] : null,
                'ph' => $phone !== '' ? [self::hash($phone)] : null,
                'fn' => $first !== '' ? [self::hash($first)] : null,
                'ln' => $last !== '' ? [self::hash($last)] : null,
                'fbp' => $matching['fbp'] ?? null,
                'fbc' => $matching['fbc'] ?? null,
                'client_ip_address' => $matching['ip'] ?? null,
                'client_user_agent' => $matching['ua'] ?? null,
            ], fn ($value) => $value !== null && $value !== [''] && $value !== '');
        }

        return [
            'event_name' => 'Lead',
            'event_time' => time(),
            'event_id' => $eventId,
            'action_source' => $consented ? 'website' : 'other',
            'event_source_url' => $url,
            'user_data' => $userData,
            'custom_data' => [
                'value' => 0,
                'currency' => 'IDR',
                'content_ids' => [(string) $request->course_id],
                'content_type' => 'product',
                'content_category' => 'inhouse_request',
            ],
        ];
    }

    /**
     * Sumber event. Dengan persetujuan: `website` (Meta mewajibkan client_user_agent untuk `website`, yang dikirim hanya dengan
     * persetujuan). Tanpa persetujuan tidak ada browser/UA yang boleh dikirim, jadi sumbernya `other` supaya event tidak
     * ditolak karena UA hilang. URL halaman produk (publik, bukan data pribadi) ikut di keduanya.
     *
     * @return array<string, string>
     */
    private function sourceFields(Transaction $transaction, string $url): array
    {
        return ['action_source' => self::consented($transaction) ? 'website' : 'other', 'event_source_url' => $url];
    }

    /**
     * Data pencocokan HANYA bila pembeli menyetujui cookie saat transaksi dibuat (marketing_consent = true). Tanpa
     * persetujuan (keputusan pemilik E2-3): TIDAK ada email, telepon, nama, fbp/fbc, IP, atau user agent. Meta menolak event
     * tanpa satu pun parameter pelanggan, jadi yang dikirim hanya `external_id` = SHA-256 dari kode transaksi (pengenal
     * buram milik kita sendiri; tidak memuat atau mengarah ke data diri). Tidak mencocokkan orang, tetapi pembelian tetap
     * terhitung di laporan agregat.
     *
     * @return array<string, mixed>
     */
    public function userData(Transaction $transaction): array|object
    {
        if (! self::consented($transaction) || ! $transaction->user) {
            return ['external_id' => [self::hash((string) $transaction->code)]];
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

        // Meta menolak event lebih tua dari 7 hari: jangan menembak (dan jangan menandai gagal, kirim ulang tidak akan pernah berhasil).
        if ($event['event_time'] < now()->subDays(self::MAX_EVENT_AGE_DAYS)->getTimestamp()) {
            Log::info('meta.capi_skipped_too_old', ['code' => $transaction->code]);

            return false;
        }

        $ok = $this->send([$event], $transaction->code);

        $transaction->forceFill($ok
            ? ['capi_purchase_sent_at' => now(), 'capi_purchase_failed_at' => null]
            : ['capi_purchase_failed_at' => now()])->saveQuietly();

        return $ok;
    }
}
