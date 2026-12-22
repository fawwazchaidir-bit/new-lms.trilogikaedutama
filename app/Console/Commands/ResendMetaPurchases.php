<?php

namespace App\Console\Commands;

use App\Models\Transaction;
use App\Services\Tracking\MetaCapi;
use Illuminate\Console\Command;

/**
 * Paket E (E2 butir 3): kirim ulang Purchase ke Meta Conversions API untuk transaksi lunas yang pengiriman sebelumnya gagal
 * (transactions.capi_purchase_failed_at terisi dan capi_purchase_sent_at kosong). event_id tetap `purchase-{kode}`, jadi bila
 * ternyata Meta sudah menerimanya, Meta mendeduplikasi. Tidak dijadwalkan; jalankan --dry-run lebih dulu.
 */
class ResendMetaPurchases extends Command
{
    protected $signature = 'meta:capi-resend {--dry-run : Hanya tampilkan kode transaksi, jangan mengirim} {--limit=50 : Maksimal transaksi per eksekusi}';

    protected $description = 'Kirim ulang Purchase ke Meta CAPI untuk transaksi lunas yang pengirimannya gagal';

    public function handle(MetaCapi $capi): int
    {
        if (! $capi->enabled()) {
            $this->error('META_PIXEL_ID atau META_CAPI_TOKEN belum diisi: tidak ada yang dikirim.');

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        $sent = 0;
        $failed = 0;
        $total = 0;

        Transaction::query()
            ->where('status', 'paid')
            ->whereNotNull('capi_purchase_failed_at')
            ->whereNull('capi_purchase_sent_at')
            ->whereNull('needs_review_at')
            ->where('amount', '>', 0)
            // Meta menolak event > 7 hari: yang lebih tua tidak pernah bisa berhasil, jadi tidak ikut (dan tidak menyumbat daftar).
            ->where(fn ($q) => $q->where('paid_at', '>=', now()->subDays(MetaCapi::MAX_EVENT_AGE_DAYS))
                ->orWhere(fn ($q2) => $q2->whereNull('paid_at')->where('updated_at', '>=', now()->subDays(MetaCapi::MAX_EVENT_AGE_DAYS))))
            // Yang paling lama tidak dicoba lebih dulu; sendPurchase() memperbarui capi_purchase_failed_at saat gagal lagi, sehingga
            // baris yang terus gagal bergeser ke belakang dan tidak menahan yang lain.
            ->orderBy('capi_purchase_failed_at')
            ->orderBy('id')
            ->limit(max(1, (int) $this->option('limit')))
            ->get()
            ->each(function (Transaction $transaction) use ($capi, $dry, &$sent, &$failed, &$total) {
                $total++;

                if ($dry) {
                    $this->line("[dry-run] kirim ulang {$transaction->code}");

                    return;
                }

                $capi->sendPurchase($transaction) ? $sent++ : $failed++;
            });

        $this->info($dry ? "Dry-run: {$total} transaksi akan dikirim ulang." : "Selesai: {$sent} terkirim, {$failed} gagal lagi.");

        return self::SUCCESS;
    }
}
