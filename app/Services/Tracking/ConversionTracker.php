<?php

namespace App\Services\Tracking;

use App\Models\Transaction;

/**
 * Paket E (E2/E3): satu pintu untuk kejadian konversi sisi server. Dipanggil CheckoutService TEPAT SEKALI per
 * transaksi lunas (blok `$outcome === 'paid'`, setelah commit, di tempat yang sama dengan sendPaymentNotifications()),
 * jadi berlaku untuk webhook, tombol Sync admin, halaman sukses, dan transactions:reconcile --execute.
 *
 * Pengiriman memakai defer(): setelah respons terkirim (webhook tetap dijawab cepat), di proses yang sama, TANPA
 * antrean `jobs` (worker produksi hanya 1 job per menit dan dipakai email). Kegagalan tidak pernah sampai ke pemanggil.
 */
class ConversionTracker
{
    public function __construct(private MetaCapi $meta, private Ga4MeasurementProtocol $ga4) {}

    public function purchase(Transaction $transaction): void
    {
        $id = $transaction->getKey();

        $this->purchaseGa4($transaction);

        if ($this->meta->enabled()) {
            defer(function () use ($id) {
                try {
                    $fresh = Transaction::find($id);

                    if ($fresh) {
                        $this->meta->sendPurchase($fresh);
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('meta.capi_failed', ['code' => $transaction->code, 'exception' => $e::class]);
                }
            }, always: true);
        }
    }

    /**
     * GA4 `purchase` (Measurement Protocol): tempat dan aturan yang sama dengan Meta. Dikirim terpisah dari Meta supaya
     * kegagalan satu tidak menahan yang lain.
     */
    public function purchaseGa4(Transaction $transaction): void
    {
        if (! $this->ga4->enabled()) {
            return;
        }

        $id = $transaction->getKey();

        defer(function () use ($id, $transaction) {
            try {
                $fresh = Transaction::find($id);

                if ($fresh) {
                    $this->ga4->sendPurchase($fresh);
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('ga4.mp_failed', ['code' => $transaction->code, 'exception' => $e::class]);
            }
        }, always: true);
    }

    /** Lead sisi server (E2 butir 6): event_id sama dengan event Pixel di browser supaya terdeduplikasi. */
    public function lead(Transaction $transaction, string $eventId, string $url): void
    {
        if (! $this->meta->enabled()) {
            return;
        }

        $id = $transaction->getKey();

        defer(function () use ($id, $eventId, $url) {
            try {
                $fresh = Transaction::find($id);
                $event = $fresh ? $this->meta->leadEvent($fresh, $eventId, $url) : null;

                if ($event) {
                    $this->meta->send([$event], $fresh->code);
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('meta.capi_failed', ['code' => 'lead', 'exception' => $e::class]);
            }
        }, always: true);
    }
}
