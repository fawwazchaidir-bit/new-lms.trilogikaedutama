<?php

namespace App\Console\Commands;

use App\Models\Transaction;
use App\Services\FinanceInvoiceMailer;
use Illuminate\Console\Command;

/**
 * Paket E (E7): kirim permintaan invoice yang belum sempat terkirim ke tim finance (mis. FINANCE_EMAIL baru diisi sesudah
 * transaksinya lunas). Hanya transaksi yang layak (invoice diminta, lunas, nominal > 0, tidak perlu tinjauan, belum pernah
 * dikirim). Tidak dijadwalkan otomatis; jalankan --dry-run lebih dulu.
 */
class SendPendingFinanceEmails extends Command
{
    protected $signature = 'finance:send-pending {--dry-run : Hanya tampilkan kode transaksi, jangan mengirim} {--limit=50 : Maksimal transaksi per eksekusi}';

    protected $description = 'Kirim email permintaan invoice ke tim finance untuk transaksi lunas yang belum terkirim';

    public function handle(FinanceInvoiceMailer $mailer): int
    {
        if ($mailer->recipient() === null) {
            $this->error('FINANCE_EMAIL belum diisi atau tidak sah: tidak ada yang dikirim.');

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        $total = 0;
        $sent = 0;

        Transaction::query()
            ->where('invoice_requested', true)
            ->whereIn('status', Transaction::PAID_STATUSES)
            ->whereNull('finance_emailed_at')
            ->whereNull('needs_review_at')
            ->where('amount', '>', 0)
            ->orderBy('id')
            ->limit(max(1, (int) $this->option('limit')))
            ->get()
            ->each(function (Transaction $transaction) use ($mailer, $dry, &$total, &$sent) {
                $total++;

                if ($dry) {
                    $this->line("[dry-run] kirim {$transaction->code}");

                    return;
                }

                $mailer->send($transaction) && $sent++;
            });

        $this->info($dry ? "Dry-run: {$total} transaksi akan dikirim." : "Selesai: {$sent} dari {$total} diantrekan.");

        return self::SUCCESS;
    }
}
