<?php

namespace App\Console\Commands;

use App\Services\Fms\FmsOutboxSender;
use App\Services\Fms\FmsSendReport;
use App\Support\FmsConfig;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * L-2: kirim baris penjualan di outbox (fms_outbox) ke FMS. Dijalankan cron cPanel tiap menit (docs/ops/CRON-CPANEL.md bagian 13),
 * BUKAN dari antrean email dan BUKAN dari schedule:run (yang belum terpasang di produksi). Aman dijalankan tumpang tindih
 * (tiap baris diklaim dengan UPDATE bersyarat) dan berulang (FMS idempoten per Idempotency-Key).
 *
 * Keluaran hanya hitungan dan nama target: tidak pernah memuat URL, Key ID, rahasia, isi payload, atau data pembeli.
 */
class SendFmsOutbox extends Command
{
    protected $signature = 'fms:send-outbox
        {--limit= : Maksimal baris per eksekusi (bawaan FMS_SEND_BATCH, 25)}
        {--dry-run : Hanya menghitung: tidak ada permintaan ke FMS dan tidak ada baris yang diubah}
        {--target= : Batasi ke target ini (csv, mis. staging); hanya target yang ada di FMS_SYNC_SEND_TARGETS}';

    protected $description = 'Kirim penjualan LMS di outbox ke FMS (mati bila FMS_SYNC_ENABLED=false)';

    public function handle(FmsOutboxSender $sender): int
    {
        $limit = null;

        if ($this->option('limit') !== null) {
            $raw = (string) $this->option('limit');

            if (preg_match('/^[1-9][0-9]{0,5}$/', $raw) !== 1) {
                // Crontab membuang keluaran: catat juga di log aplikasi (nilai asli dipotong).
                Log::warning('fms.send_outbox_invalid_limit', ['value' => mb_substr($raw, 0, 20)]);
                $this->error('--limit harus bilangan bulat positif (0, negatif, kosong, atau bukan angka ditolak).');

                return self::FAILURE;
            }

            $limit = (int) $raw;
        }

        $only = [];

        if ($this->option('target') !== null) {
            $only = array_values(array_unique(array_filter(array_map(
                fn (string $name) => (string) preg_replace('/[^a-z0-9_-]/', '', strtolower(trim($name))),
                explode(',', (string) $this->option('target'))
            ))));

            if ($only === []) {
                $this->error('--target tidak berisi nama target yang sah.');

                return self::FAILURE;
            }
        }

        $dry = (bool) $this->option('dry-run');
        $report = $sender->run($limit, $only, $dry);

        $this->print($report, $dry, $limit ?? FmsConfig::batchSize());

        return self::SUCCESS;
    }

    private function print(FmsSendReport $report, bool $dry, int $limit): void
    {
        $stamp = now()->timezone('Asia/Jakarta')->format('Y-m-d H:i:s').' WIB';

        if ($report->tableMissing) {
            $this->warn("[{$stamp}] Tabel fms_outbox belum ada: jalankan php artisan migrate. Tidak ada yang dikirim.");

            return;
        }

        if (! $dry && $report->disabled) {
            // Satu baris per eksekusi (cron tiap menit): ~/fms-outbox.log tetap ringkas dan jelas mengapa tidak ada yang terkirim.
            $this->line("[{$stamp}] FMS_SYNC_ENABLED mati: tidak ada permintaan keluar, tidak ada yang dikirim.");

            return;
        }

        $noteworthy = $dry
            || $report->attempted() > 0
            || $report->held + $report->skippedLocked + $report->deferred + $report->errors + $report->replayed > 0
            || $report->unusable !== [] || $report->ignoredTargets !== [] || $report->halted !== []
            || $this->output->isVerbose();

        // Eksekusi sehat tanpa pekerjaan (kasus terbanyak) tidak mencetak apa pun; cron tidak memenuhi log tiap menit.
        if (! $noteworthy) {
            return;
        }

        if ($dry) {
            $this->line('[DRY-RUN] Hanya menghitung: tidak ada permintaan ke FMS dan tidak ada baris yang diubah.');
        }

        $this->line("[{$stamp}] Saklar FMS_SYNC_ENABLED: ".($report->disabled ? 'MATI (tidak ada permintaan keluar)' : 'menyala'));
        $this->line('Batas per eksekusi: '.$limit);
        $this->line('Target yang dikirimi: '.($report->targets === [] ? '-' : implode(', ', $report->targets)));

        foreach ($report->unusable as $target => $problem) {
            $this->warn("Target {$target} tidak dikirimi: {$problem}.");
        }

        foreach ($report->ignoredTargets as $target) {
            $this->warn("Target {$target} (--target) diabaikan: bukan target kirim (FMS_SYNC_SEND_TARGETS).");
        }

        if ($dry) {
            foreach ($report->pendingByTarget as $target => $total) {
                $this->line("Menunggu di {$target}: {$total}");
            }

            if ($report->disabled) {
                $this->line('Tidak ada yang akan dikirim: saklar mati.');

                return;
            }

            $this->line("Akan dikirim pada eksekusi ini: {$report->wouldSend}");
            $this->line("Akan dipindah ke perlu ditinjau oleh pemeriksaan ulang: {$report->wouldHold}");

            return;
        }

        foreach ($report->halted as $target => $why) {
            $this->warn("Target {$target} dihentikan: {$why}.");
        }

        $this->info(sprintf(
            'Selesai: terkirim %d, pengiriman ulang diterima %d, dijadwalkan ulang %d, ditolak FMS (perlu ditinjau) %d, tanpa kwitansi (perlu ditinjau) %d, gagal %d, dipindah ke perlu ditinjau %d, dilewati (diklaim proses lain) %d, ditunda %d, galat %d.',
            $report->sent, $report->replayed, $report->retry, $report->rejected, $report->unconfirmed, $report->failed, $report->held, $report->skippedLocked, $report->deferred, $report->errors
        ));
    }
}
