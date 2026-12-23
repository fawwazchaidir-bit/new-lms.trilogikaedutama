<?php

namespace App\Console\Commands;

use App\Services\Fms\FmsOutboxSender;
use App\Services\Fms\FmsSendReport;
use App\Services\Fms\FmsTargetHold;
use App\Support\FmsConfig;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * L-2: kirim baris penjualan di outbox (fms_outbox) ke FMS. Dijalankan cron cPanel tiap menit (docs/ops/CRON-CPANEL.md bagian 13),
 * BUKAN dari antrean email dan BUKAN dari schedule:run (yang belum terpasang di produksi). Aman dijalankan tumpang tindih
 * (tiap baris diklaim dengan UPDATE bersyarat) dan berulang (FMS idempoten per Idempotency-Key).
 *
 * Keluaran hanya hitungan dan nama target: tidak pernah memuat URL, Key ID, rahasia, sidik jari, id baris, isi payload, atau data pembeli.
 *
 * L-7b: target yang DITAHAN (FMS menolak kredensialnya dan konfigurasinya belum berubah; lihat FmsTargetHold) dilaporkan dengan baris
 * "DITAHAN" dan tidak dikirimi apa pun. Cron berjalan tiap menit, jadi eksekusi yang HANYA berisi penahanan mencetaknya sekali tiap
 * HOLD_LOG_EVERY_MINUTES menit (atau selalu dengan -v dan --dry-run) supaya ~/fms-outbox.log tidak memuat 1.440 baris per hari.
 * Tindak lanjut tinjauan: penanda basi yang dikembalikan ke antrean dan probe penahanan (opsional) dilaporkan sebagai hitungan.
 *
 * L-7c (U-38): URL target yang salah (FMS menjawab 404, 405, atau 3xx) menahan target seperti kredensial salah; baris "DITAHAN" dan
 * "dihentikan" menyebut SEBAB (kredensial atau URL) dengan teks tetap buatan LMS, tanpa URL, host, atau teks dari FMS.
 */
class SendFmsOutbox extends Command
{
    /** Eksekusi yang hanya berisi penahanan mencetak keluaran pada menit kelipatan ini (jam dinding), kecuali -v atau --dry-run. */
    public const HOLD_LOG_EVERY_MINUTES = 15;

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
            || $report->staleRequeued > 0 || $report->probed > 0
            || ($report->suspended !== [] && now()->minute % self::HOLD_LOG_EVERY_MINUTES === 0)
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
        $active = $report->activeTargets();
        $this->line('Target yang dikirimi: '.($active === [] ? '-' : implode(', ', $active)));

        foreach ($report->unusable as $target => $problem) {
            $this->warn("Target {$target} tidak dikirimi: {$problem}.");
        }

        foreach ($report->suspended as $target => $hold) {
            $since = $hold->since === null ? 'waktu tidak tercatat' : $hold->since->copy()->timezone('Asia/Jakarta')->format('Y-m-d H:i').' WIB';

            // L-7c: teks per sebab, semuanya buatan LMS (bukan teks dari FMS). Kalimat sebab kredensial tidak berubah satu byte dari L-7b.
            $line = $hold->cause === FmsTargetHold::CAUSE_URL
                ? sprintf(
                    'Target %s DITAHAN: URL target tidak ditemukan atau ditolak FMS (%s), penolakan terakhir %s; %d baris menunggu tidak dikirim. Periksa URL target di .env: lepas otomatis bila URL, Key ID, atau rahasia target berubah; atau pilih "Coba lagi" pada baris penanda di Admin > Outbox FMS.',
                    $target, $hold->describe(), $since, $hold->pending
                )
                : sprintf(
                    'Target %s DITAHAN: FMS menolak kredensial (%s), penolakan terakhir %s; %d baris menunggu tidak dikirim. Lepas otomatis bila URL, Key ID, atau rahasia target berubah; atau pilih "Coba lagi" pada baris penanda di Admin > Outbox FMS.',
                    $target, $hold->describe(), $since, $hold->pending
                );

            $this->warn($hold->mixedCauses() ? $line.' '.$hold->mixedNote() : $line);
        }

        foreach ($report->ignoredTargets as $target) {
            $this->warn("Target {$target} (--target) diabaikan: bukan target kirim (FMS_SYNC_SEND_TARGETS).");
        }

        // L-7b (tinjauan RT-KEP-2 dan R1): hanya hitungan, tanpa id baris, sidik, atau data pembeli.
        if ($report->staleRequeued > 0) {
            $this->line(($dry ? 'Akan dikembalikan ke antrean' : 'Dikembalikan ke antrean otomatis').": {$report->staleRequeued} baris penanda basi (URL, Key ID, atau rahasia target berubah sejak ditolak FMS).");
        }

        if ($report->probed > 0) {
            $this->line("Probe penahanan (FMS_HOLD_PROBE_MINUTES): {$report->probed} target dicoba ulang dengan satu permintaan ke baris penanda.");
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
