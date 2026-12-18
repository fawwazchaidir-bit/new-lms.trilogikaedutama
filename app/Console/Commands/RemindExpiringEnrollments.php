<?php

namespace App\Console\Commands;

use App\Models\Enrollment;
use App\Notifications\ExpiringAccessReminderNotification;
use App\Services\QueueHealth;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Paket E (E17): pengingat 30 hari sebelum masa akses kelas habis. Pola D1 (lihat notifications:send-reminders):
 *
 *  - `--dry-run`: hanya menghitung; tidak mengirim dan tidak menulis apa pun (penanda, log, antrean). Cetak jumlah dan contoh
 *    ID enrollment (ID saja, tanpa nama/email).
 *  - `--limit=N` (bawaan config `queue.reminder_max_per_run`): batas pengingat per eksekusi; sisanya pada eksekusi berikutnya.
 *  - Jeda (`queue.reminder_spacing_seconds`): pengingat ke-i diproses i x jeda detik setelah eksekusi, supaya email transaksi
 *    tidak antre di belakang gelombang pengingat (antrean database FIFO, worker produksi 1 job/menit).
 *  - Backpressure: bila job pengingat akses sebelumnya masih menunggu di antrean, eksekusi nyata dilewati.
 *  - Idempoten per enrollment per masa akses: `enrollments.expiry_reminded_for` menyimpan nilai expires_at yang sudah diingatkan.
 *    Klaim penanda berupa UPDATE bersyarat yang atomik (dua eksekusi bersamaan hanya satu yang menang). Perpanjangan mengubah
 *    expires_at, jadi masa akses berikutnya boleh diingatkan lagi.
 *
 * Penerima: enrollment berstatus active/completed yang akses berakhir dalam `--days` hari ke depan (bawaan 30) dan belum lewat.
 * Peserta tanpa batas (expires_at NULL), yang sudah habis, dan yang dibatalkan tidak diingatkan.
 *
 * `schedule:run` LMS belum dipasang di produksi: perintah ini dijalankan manual sampai pemilik memasang scheduler. TIDAK
 * dijadwalkan di kode (docs/ops/CRON-CPANEL.md bagian 11).
 */
class RemindExpiringEnrollments extends Command
{
    protected $signature = 'enrollments:remind-expiring
        {--dry-run : Hanya hitung penerima: tidak mengirim dan tidak mengubah data}
        {--limit= : Batas pengingat per eksekusi. Bawaan: REMINDER_MAX_PER_RUN}
        {--days= : Berapa hari sebelum akses habis pengingat dikirim. Bawaan: checkout.renewal_window_days (RENEWAL_WINDOW_DAYS, 30), sama dengan jendela perpanjangan}';

    protected $description = 'Kirim pengingat 30 hari sebelum masa akses kelas habis (idempoten per enrollment per masa akses)';

    private const DEFAULT_SPACING_SECONDS = 150;

    private const MAX_CONSECUTIVE_FAILURES = 5;

    public function handle(QueueHealth $health): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $limit = $this->positiveInt($this->option('limit') !== null && $this->option('limit') !== '' ? $this->option('limit') : config('queue.reminder_max_per_run'));
        $days = $this->positiveInt($this->option('days') !== null && $this->option('days') !== '' ? $this->option('days') : \App\Models\Enrollment::renewalWindowDays());

        if ($limit === null || $days === null) {
            $this->error('--limit dan --days harus bilangan bulat >= 1. Tidak ada yang dikirim.');

            return self::FAILURE;
        }

        $spacingRaw = config('queue.reminder_spacing_seconds');
        $spacing = (is_int($spacingRaw) || (is_string($spacingRaw) && preg_match('/^\d+$/', $spacingRaw))) ? (int) $spacingRaw : self::DEFAULT_SPACING_SECONDS;

        $this->info($dryRun
            ? '[DRY-RUN] Hanya menghitung: tidak ada yang dikirim dan tidak ada data yang diubah.'
            : 'Memulai pengiriman pengingat masa akses...');

        if (! $dryRun && $this->pendingJobs($health) > 0) {
            $this->warn('Pengingat masa akses dilewati: masih ada job pengingat sebelumnya di antrean. Tidak ada yang diantrekan.');
            Log::warning('Pengingat masa akses dilewati: gelombang sebelumnya belum habis di antrean');

            return self::SUCCESS;
        }

        $candidates = $this->candidates($days);
        $plan = $candidates->take($limit);

        if ($dryRun) {
            $this->line("Memenuhi syarat           : {$candidates->count()} enrollment ({$candidates->pluck('user_id')->unique()->count()} peserta unik)");
            $this->line("Dikirim pada eksekusi ini : {$plan->count()} (batas {$limit})");
            $this->line('Contoh ID enrollment      : '.($plan->isEmpty() ? '-' : $plan->take(5)->pluck('id')->implode(', ')));
            $this->line('Perkiraan job antrean     : '.($plan->count() * 2).' (2 per pengingat: kanal mail + database)');
            $this->line('Jeda antar pengingat      : '.($spacing > 0 ? "{$spacing} detik" : 'tanpa jeda'));

            return self::SUCCESS;
        }

        $sent = 0;
        $failed = 0;
        $consecutive = 0;

        foreach ($plan as $enrollment) {
            // Klaim atomik per (enrollment, expires_at): hanya satu eksekusi yang boleh mengirim untuk masa akses ini.
            $claimed = Enrollment::whereKey($enrollment->id)
                ->where('expires_at', $enrollment->expires_at)
                ->where(fn ($q) => $q->whereNull('expiry_reminded_for')->orWhereColumn('expiry_reminded_for', '<>', 'expires_at'))
                ->update(['expiry_reminded_for' => $enrollment->expires_at]);

            if ($claimed !== 1) {
                continue;
            }

            try {
                $notification = new ExpiringAccessReminderNotification($enrollment);

                if ($spacing > 0 && $sent > 0) {
                    $notification->delay($sent * $spacing);
                }

                $enrollment->user->notify($notification);
                $sent++;
                $consecutive = 0;
            } catch (\Throwable $e) {
                // Gagal mengantrekan: lepas klaim supaya eksekusi berikutnya mencoba lagi. Hanya ID dan kelas galat yang dicatat.
                Enrollment::whereKey($enrollment->id)->update(['expiry_reminded_for' => null]);
                $failed++;
                $consecutive++;
                Log::error('Gagal mengantrekan pengingat masa akses', ['enrollment_id' => $enrollment->id, 'exception' => get_class($e)]);

                if ($consecutive >= self::MAX_CONSECUTIVE_FAILURES) {
                    $this->error('Dihentikan setelah '.self::MAX_CONSECUTIVE_FAILURES.' kegagalan beruntun: periksa antrean dan konfigurasi email.');
                    break;
                }
            }
        }

        $remaining = max(0, $candidates->count() - $sent);
        $this->info("Diantrekan {$sent} dari batas {$limit}; sisa {$remaining} (eksekusi berikutnya).");

        if ($failed > 0) {
            $this->error("Gagal mengantrekan {$failed} pengingat (lihat log, hanya berisi ID).");
        }

        Log::info('Pengingat masa akses diantrekan', ['diantrekan' => $sent, 'gagal' => $failed, 'sisa' => $remaining, 'batas' => $limit]);

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** @return \Illuminate\Support\Collection<int, Enrollment> */
    private function candidates(int $days)
    {
        return Enrollment::query()
            ->enrolled()
            ->whereNotNull('expires_at')
            ->where('expires_at', '>', now())
            ->where('expires_at', '<=', now()->addDays($days))
            ->where(fn ($q) => $q->whereNull('expiry_reminded_for')->orWhereColumn('expiry_reminded_for', '<>', 'expires_at'))
            ->whereHas('user', fn ($q) => $q->whereNotNull('email'))
            ->whereHas('course')
            ->with(['user', 'course'])
            ->orderBy('expires_at')
            ->orderBy('id')
            ->get();
    }

    private function pendingJobs(QueueHealth $health): int
    {
        $default = (string) config('queue.default');

        if (config("queue.connections.{$default}.driver") !== 'database') {
            return 0;
        }

        try {
            return $health->countPendingOf(['ExpiringAccessReminderNotification']);
        } catch (\Throwable) {
            return 0;
        }
    }

    private function positiveInt(mixed $value): ?int
    {
        return (is_int($value) || is_string($value)) && preg_match('/^[1-9]\d*$/', trim((string) $value)) ? (int) $value : null;
    }
}
