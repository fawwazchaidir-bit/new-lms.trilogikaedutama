<?php

namespace App\Services\Tracking;

use App\Models\Transaction;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Paket E (E3 butir 3): `purchase` GA4 dari SERVER lewat Measurement Protocol. Pembeli sering tidak kembali ke halaman sukses,
 * jadi `purchase` tidak pernah dikirim dari browser. Konversi Google Ads diimpor dari GA4 (`purchase` = key event).
 *
 * Titik kirim dan aturannya sama dengan Meta CAPI (ConversionTracker): tepat sekali per transaksi lunas, setelah respons,
 * di luar transaksi DB, tanpa antrean. `client_id` berasal dari cookie `_ga` yang disimpan saat transaksi dibuat HANYA
 * bila pembeli menyetujui cookie; tanpa client_id tidak ada yang dikirim.
 */
class Ga4MeasurementProtocol
{
    public function enabled(): bool
    {
        return filled(config('tracking.google.ga4_measurement_id')) && filled(config('tracking.google.ga4_api_secret'));
    }

    /**
     * @return array{client_id: string, events: list<array<string, mixed>>}|null null bila tidak boleh/bisa dikirim
     */
    public function purchasePayload(Transaction $transaction): ?array
    {
        $clientId = $transaction->attribution['google']['client_id'] ?? null;

        // Aturan sama dengan Meta: lunas, nominal > 0, tidak perlu tinjauan; plus butuh persetujuan (client_id).
        if (! $transaction->isPaid() || (int) round((float) $transaction->amount) <= 0 || $transaction->needs_review_at
            || $transaction->marketing_consent !== true || ! is_string($clientId) || $clientId === '') {
            return null;
        }

        $transaction->loadMissing('course', 'bundle');
        $item = $transaction->bundle_id ? $transaction->bundle : $transaction->course;
        $value = (int) round((float) $transaction->amount);

        $params = [
            'transaction_id' => $transaction->code,   // GA4 mendeduplikasi purchase per transaction_id
            'value' => $value,                        // nominal dibayar, setelah promo
            'currency' => 'IDR',
            // Audit E3-1: engagement_time_msec agar event dihitung sebagai aktivitas sesi; session_id mengaitkan pembelian
            // ke sesi iklan pembeli (tanpa itu cenderung tercatat "direct/unassigned").
            'engagement_time_msec' => 100,
            'items' => [[
                'item_id' => (string) ($transaction->bundle_id ?: $transaction->course_id),
                'item_name' => (string) ($item?->title ?? 'E-Learning Mandiri'),
                'price' => $value,
                'quantity' => 1,
            ]],
        ];

        $sessionId = $transaction->attribution['google']['session_id'] ?? null;
        if (is_string($sessionId) && preg_match('/^\d{9,12}$/', $sessionId) === 1) {
            $params['session_id'] = $sessionId;
        }

        $payload = [
            'client_id' => $clientId,
            'events' => [['name' => 'purchase', 'params' => $params]],
        ];

        // timestamp_micros = waktu LUNAS (bukan saat dikirim). GA4 mengabaikan stempel yang lebih tua dari 72 jam atau di
        // masa depan: dalam kasus itu dilewati (event dicatat pada waktu terima).
        $paidAt = $transaction->paidMoment();
        $ageSeconds = now()->getTimestamp() - $paidAt->getTimestamp();
        if ($ageSeconds >= 0 && $ageSeconds < 71 * 3600) {
            $payload['timestamp_micros'] = $paidAt->getTimestamp() * 1_000_000;
        }

        return $payload;
    }

    /** Kirim `purchase`. Tidak melempar galat; gagal = satu baris log `ga4.mp_failed` (kode + kelas galat, tanpa data pribadi). */
    public function sendPurchase(Transaction $transaction): bool
    {
        // Audit E3: purchase yang sudah terkirim tidak dikirim lagi (admin menggeser status lunas -> pending -> lunas).
        if ($transaction->ga4_purchase_sent_at) {
            return true;
        }

        $payload = $this->enabled() ? $this->purchasePayload($transaction) : null;

        if ($payload === null) {
            return false;
        }

        $url = 'https://www.google-analytics.com/mp/collect?measurement_id='.urlencode((string) config('tracking.google.ga4_measurement_id'))
            .'&api_secret='.urlencode((string) config('tracking.google.ga4_api_secret'));

        try {
            $response = Http::timeout((int) config('tracking.google.timeout', 5))->acceptJson()->asJson()->post($url, $payload);

            // Measurement Protocol menjawab 2xx walau payload salah; validasi lewat /debug/mp/collect saat uji (lihat PR).
            if ($response->successful()) {
                $transaction->forceFill(['ga4_purchase_sent_at' => now(), 'ga4_purchase_failed_at' => null])->saveQuietly();

                return true;
            }

            Log::warning('ga4.mp_failed', ['code' => $transaction->code, 'exception' => 'HTTP '.$response->status()]);
        } catch (\Throwable $e) {
            Log::warning('ga4.mp_failed', ['code' => $transaction->code, 'exception' => $e::class]);
        }

        // Penanda untuk `ga4:purchase-resend`.
        $transaction->forceFill(['ga4_purchase_failed_at' => now()])->saveQuietly();

        return false;
    }
}
