<?php

namespace App\Services;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Kesehatan antrean email (Paket D, D1). Satu-satunya sumber angka untuk `php artisan queue:summary` DAN banner
 * "Antrean email macet" di panel admin, supaya keduanya tidak pernah berbeda pendapat.
 *
 * Murni baca-saja: tidak pernah menulis ke `jobs`/`failed_jobs` dan tidak mengembalikan isi payload atau identitas
 * penerima.
 *
 * Definisi "umur job tertua" memakai kolom `available_at`, BUKAN `created_at`:
 *  - `available_at` = kapan job mulai boleh diambil worker. Job yang sengaja ditunda ke masa depan (delay) atau
 *    ditunda ulang oleh backoff percobaan ulang punya `created_at` lama tetapi bukan macet; menghitungnya dari
 *    `created_at` akan memicu alarm palsu.
 *  - Hanya job yang SUDAH boleh diproses (`available_at <= sekarang`) dan tidak sedang dipegang worker
 *    (`reserved_at` kosong, atau sudah melewati `retry_after` sehingga worker lain boleh mengambilnya) yang dihitung.
 *    Umurnya = berapa lama job itu menunggu worker sejak boleh diproses.
 */
class QueueHealth
{
    /** Job tertua menunggu lebih lama dari ini (menit) = macet. */
    public const STALE_AFTER_MINUTES = 30;

    /** failed_jobs lebih banyak dari ini = macet. */
    public const FAILED_LIMIT = 10;

    public const CACHE_KEY = 'queue_health.status';

    /** Banner dibaca di tiap muat halaman admin: cukup periksa tabel antrean sekali per menit. */
    public const CACHE_SECONDS = 60;

    /** Baris payload yang dibaca sekali jalan oleh countByClass/countPendingOf (memori konstan pada backlog besar). */
    private const CHUNK = 500;

    /** Label bila payload tidak bisa dibaca. */
    public const UNKNOWN = '(tidak dikenali)';

    /**
     * Ringkasan murah untuk banner (tanpa membaca payload), di-cache CACHE_SECONDS. Tidak pernah melempar galat:
     * halaman admin harus tetap tampil walau tabel antrean tidak terbaca.
     *
     * @return array<string, mixed>
     */
    public function status(): array
    {
        try {
            return Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, function () {
                try {
                    return $this->metrics();
                } catch (\Throwable $e) {
                    Log::warning('Kesehatan antrean tidak terbaca', ['error' => get_class($e)]);

                    return $this->unavailable();
                }
            });
        } catch (\Throwable $e) {
            return $this->unavailable();
        }
    }

    /**
     * Ringkasan lengkap untuk `queue:summary`: angka yang sama dengan status() (tanpa cache) ditambah hitungan
     * per kelas dari kolom payload.
     *
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        return $this->metrics() + ['by_class' => $this->countByClass()];
    }

    /** @return array<string, mixed> */
    public function metrics(): array
    {
        $now = time();
        $jobs = $this->jobsQuery();

        $totals = $this->jobsQuery()
            ->selectRaw('COUNT(*) AS jobs_total')
            ->selectRaw('COALESCE(SUM(CASE WHEN available_at > ? THEN 1 ELSE 0 END), 0) AS jobs_delayed', [$now])
            ->selectRaw('COALESCE(SUM(CASE WHEN attempts > 0 THEN 1 ELSE 0 END), 0) AS jobs_attempted')
            ->first();

        $retryAfter = (int) config('queue.connections.database.retry_after', 90);
        $oldest = $jobs
            ->where('available_at', '<=', $now)
            ->where(fn ($q) => $q->whereNull('reserved_at')->orWhere('reserved_at', '<=', $now - $retryAfter))
            ->min('available_at');

        $failed = (int) $this->failedConnection()->table((string) config('queue.failed.table', 'failed_jobs'))->count();

        $age = $oldest === null ? null : max(0, $now - (int) $oldest);

        $reasons = [];
        if ($age !== null && $age > self::STALE_AFTER_MINUTES * 60) {
            $reasons[] = 'Job tertua menunggu '.self::humanAge($age).' (batas '.self::STALE_AFTER_MINUTES.' menit)';
        }
        if ($failed > self::FAILED_LIMIT) {
            $reasons[] = "{$failed} job gagal di failed_jobs (batas ".self::FAILED_LIMIT.')';
        }

        return [
            'available' => true,
            'generated_at' => $now,
            'total' => (int) $totals->jobs_total,
            'delayed' => (int) $totals->jobs_delayed,
            'attempted' => (int) $totals->jobs_attempted,
            'failed' => $failed,
            'oldest_available_at' => $oldest === null ? null : (int) $oldest,
            'oldest_age_seconds' => $age,
            'stuck' => $reasons !== [],
            'reasons' => $reasons,
        ];
    }

    /**
     * Hitung job per kelas dari kolom payload. Nama kelas dicocokkan PENUH dan diakhiri tanda kutip penutup
     * ("displayName":"App\\Notifications\\NamaKelas"), sehingga NewEnrollmentNotification tidak ikut menghitung
     * InstructorNewEnrollmentNotification (itu yang terjadi bila memakai LIKE '%NewEnrollmentNotification%').
     * Di kolom payload (JSON) tiap backslash tertulis ganda.
     *
     * Satu notifikasi = dua job (satu per kanal: mail dan database); kolom `mail` = job berkanal mail = jumlah email.
     *
     * @return array<string, array{jobs: int, mail: int}>
     */
    public function countByClass(): array
    {
        $counts = [];
        // Dibaca per potongan (chunkById), BUKAN ->cursor(): driver MySQL PDO memakai query ter-buffer, jadi cursor tetap
        // memuat seluruh kolom payload ke memori PHP (±85 MB untuk 75 ribu job nyata, mati di memory_limit 64M),
        // tepat ketika antrean menumpuk dan alat ini paling dibutuhkan. Dengan potongan, memori konstan.
        $this->jobsQuery()->select('id', 'payload')->chunkById(self::CHUNK, function ($rows) use (&$counts) {
            foreach ($rows as $row) {
                [$label, $isMail] = $this->classify((string) $row->payload);
                $counts[$label] ??= ['jobs' => 0, 'mail' => 0];
                $counts[$label]['jobs']++;
                $counts[$label]['mail'] += $isMail ? 1 : 0;
            }
        });

        uasort($counts, fn ($a, $b) => $b['jobs'] <=> $a['jobs']);

        return $counts;
    }

    /**
     * Jumlah job di tabel antrean (menunggu, tertunda, atau sedang dikerjakan) yang kelasnya salah satu dari
     * $shortNames (nama pendek di App\Notifications, mis. "LearningReminderNotification"). Penyaring LIKE hanya
     * mempersempit baris; kecocokan NAMA PENUH tetap dipastikan lewat classify() (alasan yang sama dengan countByClass).
     * Melempar galat bila tabel tidak terbaca: pemanggil memutuskan.
     *
     * @param list<string> $shortNames
     */
    public function countPendingOf(array $shortNames): int
    {
        $count = 0;
        $query = $this->jobsQuery()->select('id', 'payload')->where(function ($q) use ($shortNames) {
            foreach ($shortNames as $name) {
                $q->orWhere('payload', 'like', '%'.$name.'%');
            }
        });
        $query->chunkById(self::CHUNK, function ($rows) use (&$count, $shortNames) {
            foreach ($rows as $row) {
                if (in_array($this->classify((string) $row->payload)[0], $shortNames, true)) {
                    $count++;
                }
            }
        });

        return $count;
    }

    /** @return array{0: string, 1: bool} [label kelas, apakah job berkanal mail] */
    private function classify(string $payload): array
    {
        $backslashes = preg_quote('\\\\', '/'); // dua backslash literal, seperti tertulis di JSON

        $label = null;
        if (preg_match('/"displayName":"App'.$backslashes.'Notifications'.$backslashes.'(\w+)"/', $payload, $m)) {
            $label = $m[1];
        }

        $data = json_decode($payload, true);
        if ($label === null) {
            $name = is_array($data) ? ($data['displayName'] ?? null) : null;
            $label = is_string($name) && $name !== '' ? $name : self::UNKNOWN;
        }

        $command = is_array($data) ? (string) ($data['data']['command'] ?? '') : '';
        $isMail = $command !== '' && preg_match('/s:8:"channels";a:\d+:\{[^}]*s:4:"mail"/', $command) === 1;

        return [$label, $isMail];
    }

    /** @return array<string, mixed> */
    private function unavailable(): array
    {
        return [
            'available' => false, 'generated_at' => time(), 'total' => 0, 'delayed' => 0, 'attempted' => 0, 'failed' => 0,
            'oldest_available_at' => null, 'oldest_age_seconds' => null, 'stuck' => false, 'reasons' => [],
        ];
    }

    public static function humanAge(int $seconds): string
    {
        if ($seconds < 3600) {
            return max(1, intdiv($seconds, 60)).' menit';
        }
        if ($seconds < 86400) {
            return intdiv($seconds, 3600).' jam '.intdiv($seconds % 3600, 60).' menit';
        }

        return intdiv($seconds, 86400).' hari '.intdiv($seconds % 86400, 3600).' jam';
    }

    private function jobsQuery(): \Illuminate\Database\Query\Builder
    {
        return DB::connection(config('queue.connections.database.connection'))
            ->table((string) config('queue.connections.database.table', 'jobs'));
    }

    private function failedConnection(): ConnectionInterface
    {
        return DB::connection(config('queue.failed.database'));
    }
}
