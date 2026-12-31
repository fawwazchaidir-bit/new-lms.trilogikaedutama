<?php

namespace App\Console\Commands;

use App\Services\Fms\FmsNotifyReport;
use App\Services\Fms\FmsReviewNotifier;
use App\Support\FmsConfig;
use Illuminate\Console\Command;

/**
 * L-7 (butir e): email ringkasan ke finance bila ada baris outbox FMS perlu_ditinjau yang baru. Dijalankan cron cPanel TERSENDIRI tiap
 * jam (docs/ops/CRON-CPANEL.md bagian 13b), gaya yang sama dengan fms:send-outbox: BUKAN dari schedule:run (yang belum terpasang di
 * produksi) dan tidak didaftarkan di routes/console.php. Aman dijalankan tumpang tindih dan berulang (baris diklaim dengan UPDATE
 * bersyarat; baris yang sudah diberi tahu tidak diberi tahu lagi).
 *
 * MATI bawaan: FMS_REVIEW_NOTIFY_EMAIL kosong = tidak ada email dan tidak ada penanda yang ditulis. Perintah ini TIDAK PERNAH memakai
 * jaringan ke FMS dan tidak bergantung pada FMS_SYNC_ENABLED.
 *
 * L-7c (U-39 sebagian): email dan keluaran juga menyebut target yang sedang ditahan (kredensial ditolak atau URL target salah), hanya nama
 * target dan kode sebab (KREDENSIAL_DITOLAK atau URL_TARGET_SALAH). Penahanan hanya dihitung bila FMS_SYNC_ENABLED menyala.
 *
 * L-8 email: email dan keluaran juga menyebut email kwitansi yang gagal (hanya hitungan per kode galat), dan hanya bila FMS_RECEIPT_EMAIL_ENABLED menyala.
 *
 * Keluaran hanya hitungan: tidak pernah memuat alamat penerima, id baris, kode transaksi, atau data pembeli. Kegagalan mengirim email
 * tidak membuat perintah gagal (baris dicoba lagi pada eksekusi berikutnya); hanya galat ganda (email gagal DAN penanda tidak dapat
 * dilepas) yang menghasilkan status gagal.
 */
class NotifyFmsReview extends Command
{
    protected $signature = 'fms:notify-review
        {--dry-run : Hanya menghitung: tidak ada email dan tidak ada baris yang ditandai}';

    protected $description = 'Kirim email ringkasan ke finance bila ada baris outbox FMS perlu ditinjau yang baru (mati bila FMS_REVIEW_NOTIFY_EMAIL kosong)';

    public function handle(FmsReviewNotifier $notifier): int
    {
        $report = $notifier->run((bool) $this->option('dry-run'));

        $this->print($report);

        return $report->releaseFailed ? self::FAILURE : self::SUCCESS;
    }

    private function print(FmsNotifyReport $report): void
    {
        $stamp = now()->timezone('Asia/Jakarta')->format('Y-m-d H:i:s').' WIB';

        if ($report->schemaMissing) {
            $this->warn("[{$stamp}] Migrasi L-7 belum dijalankan (kolom penanda email outbox belum ada): jalankan php artisan migrate. Tidak ada email.");

            return;
        }

        if ($report->disabled) {
            // Satu baris per eksekusi (cron tiap jam): jelas mengapa tidak ada email, tanpa memenuhi ~/fms-notify.log.
            $this->line("[{$stamp}] Email ringkasan MATI: FMS_REVIEW_NOTIFY_EMAIL kosong atau bukan alamat email yang sah. Tidak ada email.");

            return;
        }

        $noteworthy = $report->dryRun || $report->pending > 0 || $report->heldNew > 0 || $report->receiptPending > 0 || $this->output->isVerbose();

        // Eksekusi sehat tanpa baris baru (kasus terbanyak) tidak mencetak apa pun; cron per jam tidak memenuhi log.
        if (! $noteworthy) {
            return;
        }

        if ($report->dryRun) {
            $this->line('[DRY-RUN] Hanya menghitung: tidak ada email dan tidak ada baris yang ditandai.');
        }

        $this->line("[{$stamp}] Baris perlu ditinjau yang belum diberi tahu: {$report->pending}. Jeda minimal antar email: ".FmsConfig::reviewNotifyIntervalMinutes().' menit.');

        // L-7c: penahanan target yang belum diumumkan (hanya hitungan; nama target dan kode sebab dicetak oleh describe()).
        if ($report->holds !== [] || $report->heldNew > 0) {
            $this->line("Penanda penahanan target yang belum diumumkan: {$report->heldNew}.");
        }

        // L-8 email: hanya dicetak bila ada (keluaran lama tidak berubah).
        if ($report->receiptPending > 0) {
            $this->line("Email kwitansi gagal yang belum diumumkan: {$report->receiptPending}.");
        }

        if ($report->pending === 0 && $report->heldNew === 0 && $report->receiptPending === 0) {
            $this->line('Tidak ada yang akan dikirim: tidak ada baris baru.');

            return;
        }

        if ($report->deferred) {
            $until = $report->deferredUntil?->copy()->timezone('Asia/Jakarta')->format('Y-m-d H:i:s');
            $this->line("Ditunda: email terakhir masih dalam jeda; baris tetap baru dan masuk email berikutnya yang melewati {$until} WIB.");

            return;
        }

        if ($report->dryRun) {
            $this->describe($report);
            $this->line('Akan dikirim pada eksekusi ini: 1 email ringkasan.');

            return;
        }

        if ($report->notified === 0 && $report->heldNotified === 0 && $report->receiptNotified === 0) {
            $this->line('Tidak ada yang diberi tahu (baris sudah diambil proses lain atau berpindah status).');

            return;
        }

        $this->describe($report);

        if ($report->limitReached) {
            $this->line('Batas baris per eksekusi tercapai: sisanya masuk email berikutnya (sesudah jeda).');
        }

        if ($report->mailFailed) {
            $this->warn('Email GAGAL dikirim: baris dilepas dan dicoba lagi pada eksekusi berikutnya (kelas galat ada di log aplikasi).');
        }

        if ($report->releaseFailed) {
            $this->error('Penanda baris tidak dapat dilepas setelah email gagal (galat database): baris itu tidak akan diberi tahu lagi. Periksa log aplikasi.');

            return;
        }

        if ($report->mailSent) {
            $this->info(match (true) {
                $report->receiptNotified > 0 => "Selesai: 1 email ringkasan untuk {$report->notified} baris, {$report->heldNotified} penanda penahanan target, dan {$report->receiptNotified} email kwitansi gagal.",
                $report->heldNotified > 0 => "Selesai: 1 email ringkasan untuk {$report->notified} baris dan {$report->heldNotified} penanda penahanan target.",
                default => "Selesai: 1 email ringkasan untuk {$report->notified} baris.",
            });
        }
    }

    private function describe(FmsNotifyReport $report): void
    {
        foreach ($report->byReason as $reason => $count) {
            $this->line("  {$reason}: {$count}");
        }

        if ($report->internalReviews > 0) {
            $this->line("  tinjauan internal (tidak dikirim ke FMS): {$report->internalReviews}");
        }

        foreach ($report->byTarget as $target => $count) {
            $this->line("  target {$target}: {$count}");
        }

        // L-7c: hanya nama target dan kode sebab tetap.
        foreach ($report->holds as $target => $code) {
            $this->line("  target ditahan {$target}: {$code}");
        }

        // L-8 email: hanya kode galat dari daftar tertutup dan jumlahnya.
        foreach ($report->receiptFailed as $code => $count) {
            $this->line("  email kwitansi gagal {$code}: {$count}");
        }
    }
}
