<?php

namespace App\Console\Commands;

use App\Models\FmsOutbox;
use App\Services\Fms\FmsBackfillReport;
use App\Services\Fms\FmsOutboxBackfill;
use App\Support\FmsConfig;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * L-7 (butir d): backfill outbox FMS untuk transaksi yang sudah lunas pada/sesudah FMS_SYNC_START_AT tetapi belum punya baris
 * (observer belum terpasang saat itu). Dijalankan SEKALI oleh admin dari terminal/cron cPanel setelah L-1 live dan SEBELUM
 * pengiriman dinyalakan; BUKAN cron berulang dan bukan dari schedule:run (docs/ops/CRON-CPANEL.md bagian 13c).
 *
 * BAWAAN HANYA MELAPORKAN (tidak ada baris ditulis). Baru dengan --apply baris dibuat. Idempoten: dijalankan lagi, transaksi yang
 * sudah punya baris dilewati dan tidak diubah. Memakai pembangun payload, aturan alasan, dan penyisipan yang SAMA dengan observer.
 * TIDAK ada permintaan jaringan dan tidak ada kredensial yang dibaca.
 *
 * Keluaran hanya hitungan: tidak pernah memuat id transaksi, order_id, nominal per transaksi, nama, email, atau NPWP pembeli.
 */
class OutboxBackfillFms extends Command
{
    protected $signature = 'fms:outbox-backfill
        {--dry-run : Lapor saja (sama dengan bawaan): tidak ada baris yang ditulis}
        {--apply : Tulis baris outbox untuk transaksi yang belum punya (bawaan hanya melaporkan)}
        {--from= : Tanggal WIB (YYYY-MM-DD); hanya dapat memajukan batas FMS_SYNC_START_AT, tidak memundurkannya}
        {--chunk=200 : Transaksi per bongkahan (1 sampai 1000)}';

    protected $description = 'Backfill outbox FMS untuk transaksi lunas yang belum punya baris (bawaan hanya melaporkan; --apply menulis)';

    public function handle(FmsOutboxBackfill $backfill): int
    {
        $apply = (bool) $this->option('apply');

        if ($apply && (bool) $this->option('dry-run')) {
            $this->error('Pilih salah satu: --apply (menulis) atau --dry-run (lapor saja). Tidak ada yang dilakukan.');

            return self::FAILURE;
        }

        $from = null;

        if ($this->option('from') !== null) {
            $from = $this->parseFrom((string) $this->option('from'));

            if ($from === null) {
                $this->error('--from harus tanggal WIB berformat YYYY-MM-DD yang sah (mis. --from=2027-01-01).');

                return self::FAILURE;
            }
        }

        $raw = (string) $this->option('chunk');

        if (preg_match('/^[1-9][0-9]{0,3}$/', $raw) !== 1 || (int) $raw > FmsOutboxBackfill::MAX_CHUNK) {
            $this->error('--chunk harus bilangan bulat 1 sampai '.FmsOutboxBackfill::MAX_CHUNK.'.');

            return self::FAILURE;
        }

        $report = $backfill->run($apply, $from, (int) $raw);

        $this->print($report, $from);

        // Tinjauan RV-D3-3: --apply tanpa skema L-7 tidak menulis apa pun; kode keluar 0 akan menutupi bahwa backfill belum terjadi.
        // Mode lapor tetap sukses (hanya petunjuk).
        if ($report->schemaMissing && $apply) {
            return self::FAILURE;
        }

        return $report->errors > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** YYYY-MM-DD (WIB, awal hari) yang sungguh ada di kalender; selain itu null. */
    private function parseFrom(string $raw): ?CarbonInterface
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) !== 1) {
            return null;
        }

        try {
            $date = Carbon::createFromFormat('!Y-m-d', $raw, 'Asia/Jakarta');
        } catch (\Throwable) {
            return null;
        }

        // "2027-02-31" bergulir ke Maret tanpa galat: dibandingkan ulang dengan masukan.
        return $date !== false && $date->format('Y-m-d') === $raw ? $date : null;
    }

    private function print(FmsBackfillReport $report, ?CarbonInterface $from): void
    {
        $stamp = now()->timezone('Asia/Jakarta')->format('Y-m-d H:i:s').' WIB';

        if ($report->schemaMissing) {
            $this->warn("[{$stamp}] Migrasi L-7 belum dijalankan (tabel/kolom outbox belum ada): jalankan php artisan migrate. Tidak ada yang dilakukan.");

            return;
        }

        if ($report->noTargets) {
            $this->warn("[{$stamp}] Tidak ada target yang dikonfigurasi (FMS_SYNC_TARGETS): tidak ada yang dilakukan.");

            return;
        }

        $this->line("[{$stamp}] ".($report->apply
            ? 'MODE --apply: baris outbox ditulis untuk transaksi yang belum punya.'
            : 'MODE LAPOR SAJA (bawaan): tidak ada baris ditulis.'));

        if ($report->syncEnabled) {
            $this->warn('Peringatan: FMS_SYNC_ENABLED menyala. Baris berstatus menunggu langsung masuk antrean kirim; kontrak: jalankan backfill SEBELUM pengiriman dinyalakan.');
        }

        $this->line('Cakupan: transaksi lunas sejak '.$report->effectiveFrom?->copy()->timezone('Asia/Jakarta')->format('Y-m-d H:i').' WIB'
            .' (FMS_SYNC_START_AT '.FmsConfig::startAt()->format('Y-m-d H:i').' WIB; --from '.($from === null ? '-' : $from->format('Y-m-d')).').');
        $this->line('Target yang barisnya dibuat: '.implode(', ', $report->targets));
        $this->line('Transaksi lunas bernominal > 0 pada jendela waktu: '.$report->examined);
        $this->line('  sudah punya baris untuk semua target (dilewati, tidak diubah): '.$report->alreadyHaveRows);
        $this->line('  di luar cakupan sesudah pemeriksaan waktu lunas: '.$report->outOfScope);
        $this->line('  kandidat (kurang baris untuk setidaknya satu target): '.$report->candidates);
        $this->line(($report->apply ? 'Baris dibuat: ' : 'Baris yang akan dibuat: ').$report->rows);

        foreach ([FmsOutbox::STATUS_PENDING, FmsOutbox::STATUS_NEEDS_REVIEW] as $status) {
            $this->line("  {$status}: ".($report->byStatus[$status] ?? 0));
        }

        if ($report->byReason !== []) {
            ksort($report->byReason);
            $this->line('Per alasan: '.implode(', ', array_map(fn (string $reason, int $count) => "{$reason} {$count}", array_keys($report->byReason), $report->byReason)));
        }

        $this->line(sprintf(
            'Periode akses (per kandidat): diturunkan dari enrollment %d; cadangan tanggal bayar + 365 hari (perlu persetujuan finance) %d; tanpa payload %d.',
            $report->periodFromEnrollment, $report->periodFallback, $report->periodNone
        ));

        if ($report->createdMeanwhile > 0) {
            $this->line('Sudah dibuat proses lain di sela-sela (dilewati): '.$report->createdMeanwhile);
        }

        $this->line('Galat: '.$report->errors);

        if ($report->errors > 0) {
            $this->error('Ada transaksi yang gagal diproses (galat database); transaksi lain tetap diproses. Jalankan lagi setelah masalahnya diperbaiki: perintah ini idempoten.');
        }

        if ($report->apply) {
            $this->info('Selesai. Dibuat: '.$report->rows.' baris.');
        } else {
            $this->info('LAPOR SAJA: tidak ada baris ditulis. Jalankan dengan --apply untuk menulis (idempoten).');
        }
    }
}
