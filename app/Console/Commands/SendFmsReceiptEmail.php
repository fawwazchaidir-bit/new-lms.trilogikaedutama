<?php

namespace App\Console\Commands;

use App\Services\Fms\FmsReceiptEmailReport;
use App\Services\Fms\FmsReceiptEmailSender;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * L-8 email: kirim email "Pendaftaran terkonfirmasi" (akses kelas + kwitansi resmi FMS sebagai PDF terlampir) dan kwitansi susulan.
 * Dijalankan cron cPanel tiap menit (docs/ops/CRON-CPANEL.md bagian 13d), BUKAN dari antrean dan BUKAN dari schedule:run (belum terpasang
 * di produksi); TIDAK didaftarkan di routes/console.php. Email dikirim SINKRON dari perintah ini: PDF hanya hidup di memori proses (lampiran
 * dari memori), tidak pernah ditulis ke disk, database, tabel jobs, atau log.
 *
 * Aman dijalankan tumpang tindih (kunci cache 55 detik + klaim baris atomik dengan sewa 180 detik) dan berulang (paling banyak satu email
 * konfirmasi dan satu email kwitansi per transaksi). Hanya MEMBACA outbox dan transaksi; tidak pernah menulis fms_outbox atau tabel D3.
 * Sakelar FMS_RECEIPT_EMAIL_ENABLED mati (atau FMS belum siap): baris yang masih berjalan dikuras ke email lama sekali, tanpa jaringan.
 *
 * Keluaran hanya hitungan: tidak pernah memuat nama, email, id, nomor kwitansi, URL, Key ID, rahasia, atau isi PDF. Eksekusi sehat tanpa
 * pekerjaan tidak mencetak apa pun (cron tiap menit tidak memenuhi berkas log).
 */
class SendFmsReceiptEmail extends Command
{
    protected $signature = 'fms:send-receipt-email
        {--limit= : Maksimal baris yang dikerjakan (jaringan dan email) per eksekusi (bawaan 10; 1 sampai 100)}
        {--detik= : Batas tunggu PDF sebelum email konfirmasi tanpa lampiran, dalam detik (bawaan 900 = 15 menit; 60 sampai 7200)}
        {--dry-run : Hanya menghitung: tidak ada kirim, tidak ada permintaan ke FMS, tidak ada perubahan baris}';

    protected $description = 'Kirim email Pendaftaran terkonfirmasi dengan kwitansi FMS terlampir (mati bila FMS_RECEIPT_EMAIL_ENABLED=false)';

    public function handle(FmsReceiptEmailSender $sender): int
    {
        $limit = $this->bounded('limit', '/^[1-9][0-9]{0,2}$/', 1, 100);
        $wait = $this->bounded('detik', '/^[1-9][0-9]{1,3}$/', 60, 7200);

        if ($limit === false || $wait === false) {
            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        $report = $sender->run($limit, $wait, $dry);

        $this->print($report);

        return self::SUCCESS;
    }

    /** Nilai opsi bulat dalam rentang, null bila opsi tidak diberikan, false (dan pesan galat) bila tidak sah. */
    private function bounded(string $option, string $pattern, int $min, int $max): int|false|null
    {
        if ($this->option($option) === null) {
            return null;
        }

        $raw = (string) $this->option($option);

        if (preg_match($pattern, $raw) !== 1 || (int) $raw < $min || (int) $raw > $max) {
            // Crontab membuang keluaran: catat juga di log aplikasi (nilai asli dipotong).
            Log::warning('fms.receipt_email_invalid_option', ['option' => $option, 'value' => mb_substr($raw, 0, 20)]);
            $this->error("--{$option} harus bilangan bulat {$min} sampai {$max} (kosong, nol, negatif, di luar rentang, atau bukan angka ditolak).");

            return false;
        }

        return (int) $raw;
    }

    private function print(FmsReceiptEmailReport $report): void
    {
        $stamp = now()->timezone('Asia/Jakarta')->format('Y-m-d H:i:s').' WIB';

        if ($report->tableMissing) {
            $this->warn("[{$stamp}] Tabel fms_receipt_emails atau fms_outbox belum ada: jalankan php artisan migrate. Tidak ada yang dikirim.");

            return;
        }

        if ($report->overlapped) {
            $this->line("[{$stamp}] Eksekusi sebelumnya masih berjalan: tidak ada yang dikerjakan.");

            return;
        }

        if (! $report->noteworthy() && ! $this->output->isVerbose()) {
            return;
        }

        if ($report->dryRun) {
            $this->line('[DRY-RUN] Hanya menghitung: tidak ada email, tidak ada permintaan ke FMS, tidak ada baris yang diubah.');
            $this->line("[{$stamp}] Jalur kwitansi: ".($report->problem === null ? 'siap' : 'BELUM siap ('.$report->problem.')'));
            $this->line("Baris aktif: {$report->activeTotal}");
            $this->line("Akan dimajukan tanpa kirim ulang (penanda terputus): {$report->wouldRecover}");
            $this->line("Akan dikeluarkan ke email lama: {$report->wouldLegacy}");
            $this->line("Akan dikerjakan pada eksekusi ini: {$report->wouldWork}");

            return;
        }

        if ($report->problem !== null) {
            $this->line("[{$stamp}] Jalur kwitansi belum siap ({$report->problem}): tidak ada permintaan keluar, tidak ada email kwitansi baru.");
        }

        if ($report->breakerTripped) {
            $this->warn('Dihentikan: tiga kegagalan transport atau izin FMS beruntun (sisa baris dikerjakan pada eksekusi berikutnya).');
        }

        if ($report->timeBudgetReached) {
            $this->warn('Dihentikan: batas waktu eksekusi terlewati (sisa baris dikerjakan pada eksekusi berikutnya).');
        }

        $this->info(sprintf(
            'Selesai: gabungan %d, konfirmasi tanpa lampiran %d, kwitansi susulan %d, dijadwalkan ulang %d, gagal %d, dikeluarkan ke email lama %d, dilewati tanpa email %d, dimajukan tanpa kirim ulang %d, dilepas %d, dilewati (diklaim proses lain) %d, galat tak terduga %d.',
            $report->sentCombined, $report->sentConfirmation, $report->sentFollowUp, $report->retryScheduled, $report->failed,
            $report->legacyFallback, $report->skippedSilently, $report->recovered, $report->released, $report->skippedLocked, $report->errors
        ));
    }
}
