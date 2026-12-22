<?php

namespace App\Console\Commands;

use App\Models\FmsOutbox;
use App\Services\Fms\FmsOutboxPruner;
use App\Services\Fms\FmsPruneReport;
use App\Support\FmsConfig;
use Illuminate\Console\Command;

/**
 * L-7 (butir f, keputusan pemilik K-U2): retensi data pembeli di outbox FMS. Untuk baris terkirim atau ditutup yang berumur lebih
 * dari N hari (bawaan 90), nama, email, dan NPWP pembeli di payload_json dikosongkan dan waktunya dicatat (pii_purged_at).
 * Identitas penjualan tetap. Baris menunggu, gagal, dan perlu_ditinjau TIDAK disentuh.
 *
 * Dijalankan cron cPanel TERSENDIRI sekali sehari (docs/ops/CRON-CPANEL.md bagian 13a), gaya yang sama dengan fms:send-outbox: BUKAN
 * dari schedule:run (yang belum terpasang di produksi) dan tidak didaftarkan di routes/console.php. Aman dijalankan tumpang tindih
 * dan berulang (baris dikunci per baris; yang sudah dibersihkan dilewati). Berjalan terlepas dari FMS_SYNC_ENABLED: retensi bukan
 * pengiriman, dan perintah ini TIDAK PERNAH memakai jaringan.
 *
 * Keluaran hanya hitungan: tidak pernah memuat id baris, payload, atau data pembeli. Eksekusi tanpa pekerjaan tidak mencetak apa pun
 * (cron harian tidak memenuhi log), kecuali -v atau --dry-run.
 */
class PruneFmsOutbox extends Command
{
    protected $signature = 'fms:outbox-prune
        {--days= : Umur (hari) di atas mana baris final dibersihkan (bawaan FMS_RETENTION_DAYS, 90)}
        {--limit= : Maksimal baris dibersihkan per eksekusi (bawaan 1000; sisanya dikerjakan eksekusi berikutnya)}
        {--dry-run : Hanya menghitung: tidak ada baris yang diubah}';

    protected $description = 'K-U2: kosongkan nama, email, dan NPWP pembeli di payload outbox FMS yang terkirim atau ditutup lebih dari 90 hari';

    public function handle(FmsOutboxPruner $pruner): int
    {
        $days = FmsConfig::retentionDays();

        if ($this->option('days') !== null) {
            $raw = (string) $this->option('days');

            if (preg_match('/^[1-9][0-9]{0,4}$/', $raw) !== 1) {
                $this->error('--days harus bilangan bulat positif (0, negatif, kosong, atau bukan angka ditolak).');

                return self::FAILURE;
            }

            $days = (int) $raw;
        }

        $limit = FmsOutboxPruner::DEFAULT_LIMIT;

        if ($this->option('limit') !== null) {
            $raw = (string) $this->option('limit');

            if (preg_match('/^[1-9][0-9]{0,5}$/', $raw) !== 1) {
                $this->error('--limit harus bilangan bulat positif (0, negatif, kosong, atau bukan angka ditolak).');

                return self::FAILURE;
            }

            $limit = (int) $raw;
        }

        $dry = (bool) $this->option('dry-run');
        $report = $pruner->run($days, $dry, $limit);

        $this->print($report);

        return $report->errors > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function print(FmsPruneReport $report): void
    {
        $stamp = now()->timezone('Asia/Jakarta')->format('Y-m-d H:i:s').' WIB';

        if ($report->schemaMissing) {
            $this->warn("[{$stamp}] Migrasi L-7 belum dijalankan (kolom retensi outbox belum ada): jalankan php artisan migrate. Tidak ada yang dibersihkan.");

            return;
        }

        $noteworthy = $report->dryRun
            || $report->purged > 0 || $report->unreadable > 0 || $report->unexpectedShape > 0 || $report->changedMeanwhile > 0 || $report->errors > 0
            || $this->output->isVerbose();

        // Eksekusi sehat tanpa pekerjaan (kasus terbanyak) tidak mencetak apa pun; cron harian tidak memenuhi ~/fms-prune.log.
        if (! $noteworthy) {
            return;
        }

        if ($report->dryRun) {
            $this->line('[DRY-RUN] Hanya menghitung: tidak ada baris yang diubah.');
        }

        $this->line("[{$stamp}] Retensi K-U2: baris terkirim atau ditutup berumur lebih dari {$report->days} hari; batas {$report->limit} baris per eksekusi.");
        $this->line(($report->dryRun ? 'Akan dibersihkan: ' : 'Dibersihkan: ').$report->purged
            .sprintf(' (terkirim %d, ditutup %d); bidang pribadi dikosongkan: %d.', $report->byStatus[FmsOutbox::STATUS_SENT] ?? 0, $report->byStatus[FmsOutbox::STATUS_CLOSED] ?? 0, $report->fieldsBlanked));

        if ($report->unreadable > 0) {
            $this->warn("Payload tidak terbaca (bukan JSON), dibiarkan dan perlu diperiksa manual: {$report->unreadable}.");
        }

        if ($report->unexpectedShape > 0) {
            $this->warn("Payload berbentuk tak terduga (bagian pembeli atau perusahaan bukan objek), dibiarkan dan perlu diperiksa manual: {$report->unexpectedShape}.");
        }

        if ($report->changedMeanwhile > 0) {
            $this->line("Dilewati karena berubah sejak dipilih: {$report->changedMeanwhile}.");
        }

        if ($report->limitReached) {
            $this->line('Batas per eksekusi tercapai: sisanya dikerjakan eksekusi berikutnya.');
        }

        if ($report->errors > 0) {
            $this->error("Galat database pada {$report->errors} baris (baris itu dilewati; dicoba lagi pada eksekusi berikutnya).");
        }

        $this->info(sprintf(
            'Selesai%s: %d baris, galat %d.',
            $report->dryRun ? ' (dry-run)' : '', $report->purged, $report->errors
        ));
    }
}
