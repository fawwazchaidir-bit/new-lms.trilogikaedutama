<?php

namespace App\Console\Commands;

use App\Models\Transaction;
use App\Services\Tracking\Ga4MeasurementProtocol;
use Illuminate\Console\Command;

/**
 * Paket E (audit E3): kirim ulang `purchase` ke GA4 Measurement Protocol untuk transaksi lunas yang pengiriman sebelumnya gagal
 * (transactions.ga4_purchase_failed_at terisi dan ga4_purchase_sent_at kosong). transaction_id tetap kode transaksi, jadi bila
 * ternyata GA4 sudah menerimanya, GA4 mendeduplikasi. Tidak dijadwalkan; jalankan --dry-run lebih dulu.
 */
class ResendGa4Purchases extends Command
{
    protected $signature = 'ga4:purchase-resend {--dry-run : Hanya tampilkan kode transaksi, jangan mengirim} {--limit=50 : Maksimal transaksi per eksekusi}';

    protected $description = 'Kirim ulang purchase ke GA4 Measurement Protocol untuk transaksi lunas yang pengirimannya gagal';

    public function handle(Ga4MeasurementProtocol $ga4): int
    {
        if (! $ga4->enabled()) {
            $this->error('GA4_MEASUREMENT_ID atau GA4_API_SECRET belum diisi: tidak ada yang dikirim.');

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        $sent = 0;
        $failed = 0;
        $total = 0;

        Transaction::query()
            ->where('status', 'paid')
            ->whereNotNull('ga4_purchase_failed_at')
            ->whereNull('ga4_purchase_sent_at')
            ->whereNull('needs_review_at')
            ->where('marketing_consent', true) // tanpa persetujuan tidak ada client_id: tidak pernah bisa dikirim
            ->where('amount', '>', 0)
            ->orderBy('id')
            ->limit(max(1, (int) $this->option('limit')))
            ->get()
            ->each(function (Transaction $transaction) use ($ga4, $dry, &$sent, &$failed, &$total) {
                $total++;

                if ($dry) {
                    $this->line("[dry-run] kirim ulang {$transaction->code}");

                    return;
                }

                $ga4->sendPurchase($transaction) ? $sent++ : $failed++;
            });

        $this->info($dry ? "Dry-run: {$total} transaksi akan dikirim ulang." : "Selesai: {$sent} terkirim, {$failed} gagal lagi.");

        return self::SUCCESS;
    }
}
