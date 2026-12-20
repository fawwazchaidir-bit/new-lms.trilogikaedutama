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

        $this->stampPaidAt($transaction);
        $this->purchaseGa4($transaction);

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

                // Sudah terkirim (ga4_purchase_sent_at): jangan kirim lagi. sendPurchase() menjaga hal yang sama.
                if ($fresh && ! $fresh->ga4_purchase_sent_at) {
                    $this->ga4->sendPurchase($fresh);
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('ga4.mp_failed', ['code' => $transaction->code, 'exception' => $e::class]);
            }
        }, always: true);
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

    /**
     * Lead dari "Kabari saya" (E13), sisi server saja: halaman selesai memakai layout pengguna yang tidak memuat Pixel, jadi
     * tidak ada event browser untuk didedup. Persetujuan dibaca dari cookie permintaan ini. Kegagalan tidak sampai ke pemanggil.
     */
    public function leadRequest(\App\Models\LeadRequest $lead, bool $consented, string $url, ?string $ip, ?string $userAgent): void
    {
        if (! $this->meta->enabled()) {
            return;
        }

        $id = $lead->getKey();

        defer(function () use ($id, $consented, $url, $ip, $userAgent) {
            try {
                $fresh = \App\Models\LeadRequest::find($id);
                $event = $fresh ? $this->meta->leadRequestEvent($fresh, $consented, $url, $ip, $userAgent) : null;

                if ($event) {
                    $this->meta->send([$event], 'lead-request-'.$id);
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('meta.capi_failed', ['code' => 'lead-request', 'exception' => $e::class]);
            }
        }, always: true);
    }

    /**
     * Lead dari form In-House (E8), sisi server. Berjalan SETELAH respons terkirim (defer) dan tidak pernah melempar galat ke pengunjung:
     * permintaan sudah tersimpan, event hanya pelacakan. event_id `inhouse-{id}` sama dengan eventID Pixel di halaman konfirmasi
     * (deduplikasi). Persetujuan dan data pencocokan dibaca dari cookie permintaan ini oleh pemanggil.
     *
     * @param  array<string, string>  $matching  Consent::matchingData(): fbp, fbc, ip, ua (kosong tanpa persetujuan)
     */
    public function inhouseLead(\App\Models\InhouseRequest $request, bool $consented, string $url, array $matching = []): void
    {
        if (! $this->meta->enabled()) {
            return;
        }

        $id = $request->getKey();

        defer(function () use ($id, $consented, $url, $matching) {
            try {
                $fresh = \App\Models\InhouseRequest::find($id);
                $event = $fresh ? $this->meta->inhouseLeadEvent($fresh, $consented, $url, $matching) : null;

                if ($event) {
                    $this->meta->send([$event], 'inhouse-'.$id);
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('meta.capi_failed', ['code' => 'inhouse-'.$id, 'exception' => $e::class]);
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
