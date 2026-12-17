<?php

namespace App\Support;

/**
 * Paket E (E2/E3): apa yang perlu diketahui skrip pelacakan di halaman ini. Diisi oleh view halaman (selama dirender)
 * dan dibaca oleh x-tracking.scripts di akhir layout. Satu instance per permintaan (lihat current()).
 *
 * Tidak ada skrip, banner, atau permintaan pihak ketiga bila tidak ada ID yang diisi di .env (config/tracking.php).
 */
class TrackingContext
{
    /**
     * Konteks untuk permintaan INI. Disimpan pada objek Request (bukan singleton container) supaya tidak pernah bocor ke
     * permintaan berikutnya pada proses yang sama (Octane, atau banyak permintaan dalam satu tes).
     */
    public static function current(): self
    {
        $request = request();
        $context = $request->attributes->get('tracking.context');

        if (! $context instanceof self) {
            $context = new self;
            $request->attributes->set('tracking.context', $context);
        }

        return $context;
    }

    /** @var list<array{name: string, params: array<string, mixed>}> */
    public array $events = [];

    /** @var array{ids: list<string>, name: string, value: int}|null */
    public ?array $product = null;

    /** @var array{event_id: string, value: int}|null */
    public ?array $lead = null;

    /** Ada pelacak yang dikonfigurasi (Meta Pixel, GA4, atau Google Ads)? Bila tidak: tanpa skrip dan tanpa banner. */
    public function enabled(): bool
    {
        return filled(config('tracking.meta.pixel_id')) || filled(config('tracking.google.ga4_measurement_id')) || filled(config('tracking.google.ads_id'));
    }

    /** Event yang dipicu sekali saat halaman dibuka (mis. ViewContent). */
    public function event(string $name, array $params = []): void
    {
        $this->events[] = ['name' => $name, 'params' => $params];
    }

    public function product(string|int $id, string $name, int|float $value): void
    {
        $this->product = ['ids' => [(string) $id], 'name' => $name, 'value' => (int) round($value)];
    }

    public function lead(string $eventId, int|float $value): void
    {
        $this->lead = ['event_id' => $eventId, 'value' => (int) round($value)];
    }

    /** Konfigurasi untuk browser. Hanya ID publik (Pixel ID); token CAPI tidak pernah masuk ke sini. */
    public function toArray(): array
    {
        return [
            'meta' => ['pixelId' => (string) config('tracking.meta.pixel_id')],
            'google' => ['ga4Id' => (string) config('tracking.google.ga4_measurement_id'), 'adsId' => (string) config('tracking.google.ads_id')],
            'consent' => ['cookie' => (string) config('tracking.consent.cookie'), 'days' => (int) config('tracking.consent.days')],
            'product' => $this->product,
            'events' => $this->events,
            'lead' => $this->lead,
        ];
    }
}
