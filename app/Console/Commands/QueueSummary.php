<?php

namespace App\Console\Commands;

use App\Services\QueueHealth;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Paket D (D1): ringkasan antrean email, baca-saja. Tidak mengubah baris `jobs`/`failed_jobs` dan tidak mencetak
 * payload atau identitas penerima. Kode keluar 1 bila antrean tampak macet (job tertua > 30 menit atau
 * failed_jobs > 10), supaya bisa dipantau dari skrip.
 */
class QueueSummary extends Command
{
    protected $signature = 'queue:summary';

    protected $description = 'Ringkasan antrean email (baca-saja): job per kelas, umur job tertua, percobaan ulang, failed_jobs';

    public function handle(QueueHealth $health): int
    {
        $summary = $health->summary();

        $this->info('Ringkasan antrean (baca-saja; tidak mengubah data apa pun)');
        $this->newLine();

        if ($summary['total'] === 0) {
            $this->line('Tidak ada job di antrean.');
        } else {
            $this->table(['Kelas', 'Job', 'Mail'], collect($summary['by_class'])
                ->map(fn ($row, $class) => [$class, $row['jobs'], $row['mail']])->values()->all());
            $this->line('Satu job per kanal: notifikasi mail + database = 2 job, hanya database = 1 job. Kolom Mail = job berkanal mail = jumlah email.');
            $this->newLine();
        }

        $oldest = $summary['oldest_age_seconds'];
        $this->line('Total job di antrean ............... '.$summary['total']);
        $this->line('Job tertunda (available_at di masa depan; bukan macet) ... '.$summary['delayed']);
        $this->line('Job tertua yang menunggu worker ..... '.($oldest === null
            ? '-'
            : QueueHealth::humanAge($oldest).' (boleh diproses sejak '.Carbon::createFromTimestamp($summary['oldest_available_at'])->timezone(config('app.timezone'))->format('d-m-Y H:i').')'));
        $this->line('Job pernah dicoba (attempts > 0) .... '.$summary['attempted']);
        $this->line('failed_jobs ........................ '.$summary['failed']);
        $this->newLine();

        if ($summary['stuck']) {
            $this->error('STATUS: ANTREAN EMAIL MACET');
            foreach ($summary['reasons'] as $reason) {
                $this->line(' - '.$reason);
            }
            $this->line('Periksa ~/queue-cron.log dan crontab worker (lihat docs/ops/CRON-CPANEL.md).');

            return self::FAILURE;
        }

        $this->info('STATUS: sehat (job tertua <= '.QueueHealth::STALE_AFTER_MINUTES.' menit dan failed_jobs <= '.QueueHealth::FAILED_LIMIT.').');

        return self::SUCCESS;
    }
}
