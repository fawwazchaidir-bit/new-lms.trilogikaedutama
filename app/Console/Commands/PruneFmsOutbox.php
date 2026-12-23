<?php

namespace App\Console\Commands;

use App\Models\FmsOutbox;
use App\Services\Fms\FmsOutboxPruner;
use App\Services\Fms\FmsPruneReport;
use App\Support\FmsConfig;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * L-7 (butir f, keputusan pemilik K-U2): retensi data pembeli di outbox FMS. Untuk baris terkirim atau ditutup yang berumur lebih
 * dari N hari (bawaan 90), nama pembeli, email pembeli, nama perusahaan, dan NPWP di payload_json dikosongkan (L-7b: nama perusahaan
 * ikut, keputusan pemilik 22 Des 2026) dan waktunya dicatat (pii_purged_at). Identitas penjualan tetap. Baris menunggu, gagal, dan
 * perlu_ditinjau TIDAK disentuh.
 *
 * L-7b (minor #50, U-33): batas aman umur 60 hari. Pembersihan tidak dapat dibatalkan dan finance masih membutuhkan datanya untuk
 * rekonsiliasi. FMS_RETENTION_DAYS di bawah 60 tidak berlaku (dipakai bawaan 90, dengan peringatan di keluaran dan log tiap eksekusi).
 * Tinjauan R4: nilai di atas 3650 juga tidak berlaku (bawaan 90 dengan peringatan yang sama), karena nilai yang meluap membuat batas
 * umur melompat ke masa depan dan membersihkan SEMUA baris final.
 * --days=N di bawah 60 DITOLAK tanpa --force (galat, kode keluar 1, tidak ada baris yang dibaca atau ditulis); --dry-run boleh
 * melapor (tanpa penulisan). --force hanya berlaku bersama --days.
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
        {--days= : Umur (hari) di atas mana baris final dibersihkan (bawaan FMS_RETENTION_DAYS, 90; di bawah 60 hanya dengan --force)}
        {--force : Izinkan --days di bawah batas aman 60 hari (pembersihan tidak dapat dibatalkan); hanya berlaku bersama --days}
        {--limit= : Maksimal baris dibersihkan per eksekusi (bawaan 1000; sisanya dikerjakan eksekusi berikutnya)}
        {--dry-run : Hanya menghitung: tidak ada baris yang diubah}';

    protected $description = 'K-U2: kosongkan nama, email, nama perusahaan, dan NPWP pembeli di payload outbox FMS yang terkirim atau ditutup lebih dari 90 hari';

    public function handle(FmsOutboxPruner $pruner): int
    {
        $days = FmsConfig::retentionDays();
        $dry = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');
        $floor = FmsConfig::RETENTION_FLOOR_DAYS;
        /** @var list<string> peringatan yang dicetak di keluaran (tanpa data pribadi) */
        $warnings = [];

        if ($force && $this->option('days') === null) {
            // --force tidak dapat melonggarkan nilai FMS_RETENTION_DAYS (env di bawah batas tidak berlaku dan tidak dapat dipaksa).
            $this->error('--force hanya berlaku bersama --days=N (nilai FMS_RETENTION_DAYS di bawah batas aman tidak dapat dipaksa). Tidak ada yang diubah.');

            return self::FAILURE;
        }

        if ($this->option('days') !== null) {
            $raw = (string) $this->option('days');

            if (preg_match('/^[1-9][0-9]{0,4}$/', $raw) !== 1) {
                $this->error('--days harus bilangan bulat positif (0, negatif, kosong, atau bukan angka ditolak).');

                return self::FAILURE;
            }

            $days = (int) $raw;

            if ($days < $floor) {
                if (! $force && ! $dry) {
                    // Galat TANPA satu pun pembacaan atau penulisan baris outbox. Crontab membuang keluaran: catat juga di log aplikasi.
                    Log::warning('fms.prune_days_below_floor', ['days' => $days, 'floor' => $floor]);
                    $this->error("--days={$days} di bawah batas aman {$floor} hari. Pembersihan tidak dapat dibatalkan; tidak ada yang diubah. Periksa dulu dengan --dry-run, lalu ulangi dengan --force bila memang disengaja.");

                    return self::FAILURE;
                }

                if ($force) {
                    Log::warning('fms.prune_below_floor_forced', ['days' => $days, 'floor' => $floor, 'dry_run' => $dry]);
                    $warnings[] = "PERINGATAN: --days={$days} di bawah batas aman {$floor} hari dijalankan karena --force; pembersihan tidak dapat dibatalkan.";
                } else {
                    $warnings[] = "PERINGATAN: --days={$days} di bawah batas aman {$floor} hari; eksekusi nyata ditolak tanpa --force (ini hanya laporan --dry-run).";
                }
            }
        } elseif (($below = FmsConfig::retentionDaysBelowFloor()) !== null) {
            // FMS_RETENTION_DAYS 1..59: tidak berlaku. Cron harian tidak boleh gagal start karena salah ketik, jadi bawaan dipakai dan
            // peringatannya tampil di ~/fms-prune.log SETIAP eksekusi (juga yang tanpa pekerjaan) supaya salah ketik terlihat.
            Log::warning('fms.retention_env_below_floor', ['value' => $below, 'floor' => $floor]);
            $warnings[] = "PERINGATAN: FMS_RETENTION_DAYS={$below} di bawah batas aman {$floor} hari dan tidak berlaku; dipakai bawaan ".FmsConfig::DEFAULT_RETENTION_DAYS.' hari. Umur lebih pendek hanya sekali jalan lewat --days=N --force.';
        } elseif (FmsConfig::retentionDaysAboveCeiling()) {
            // Tinjauan R4: nilai yang meluap membuat batas umur melompat ke masa depan dan membersihkan semua baris final (tidak dapat dibatalkan).
            // Nilainya sengaja tidak dicetak (bisa berupa angka yang meluap).
            Log::warning('fms.retention_env_above_ceiling', ['ceiling' => FmsConfig::RETENTION_CEILING_DAYS]);
            $warnings[] = 'PERINGATAN: FMS_RETENTION_DAYS di atas batas atas '.FmsConfig::RETENTION_CEILING_DAYS.' hari dan tidak berlaku; dipakai bawaan '.FmsConfig::DEFAULT_RETENTION_DAYS.' hari.';
        }

        foreach ($warnings as $warning) {
            $this->warn($warning);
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
