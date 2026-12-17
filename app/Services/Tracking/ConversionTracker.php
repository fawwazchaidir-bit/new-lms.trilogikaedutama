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
    public function __construct(private MetaCapi $meta) {}

    public function purchase(Transaction $transaction): void
    {
        $id = $transaction->getKey();

        $this->stampPaidAt($transaction);

        if ($this->meta->enabled()) {
            defer(function () use ($id) {
                try {
                    $fresh = Transaction::find($id);

                    // Sudah terkirim (capi_purchase_sent_at): jangan kirim lagi. sendPurchase() menjaga hal yang sama.
                    if ($fresh && ! $fresh->capi_purchase_sent_at) {
                        $this->meta->sendPurchase($fresh);
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('meta.capi_failed', ['code' => $transaction->code, 'exception' => $e::class]);
                }
            }, always: true);
        }
    }

    /**
     * Catat waktu lunas SEKALI (audit E2). Penulisan mentah (tanpa event model) supaya tidak menyentuh updated_at maupun
     * buku kode D3, dan tidak menimpa waktu yang sudah ada.
     */
    private function stampPaidAt(Transaction $transaction): void
    {
        try {
            if ($transaction->paid_at) {
                return;
            }

            $moment = $transaction->paidMoment();
            Transaction::whereKey($transaction->getKey())->whereNull('paid_at')->toBase()->update(['paid_at' => $moment]);
            $transaction->setAttribute('paid_at', $moment);
            $transaction->syncOriginalAttribute('paid_at');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('tracking.paid_at_failed', ['code' => $transaction->code, 'exception' => $e::class]);
        }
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
