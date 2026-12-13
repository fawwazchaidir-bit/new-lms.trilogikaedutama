<?php

namespace Tests\Feature;

use App\Models\Enrollment;
use App\Models\User;
use App\Notifications\InstructorNewEnrollmentNotification;
use App\Notifications\NewEnrollmentNotification;
use App\Services\QueueHealth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket D (D1): `php artisan queue:summary` (baca-saja) agar antrean email yang macet tidak lagi diam-diam menumpuk
 * berbulan-bulan (1.612 job tertahan sejak 7 Mei 2026 di produksi).
 *
 * Payload di tes ini adalah payload NYATA hasil `$user->notify()` pada antrean database, bukan JSON karangan,
 * supaya pola pencocokan nama kelas teruji terhadap format yang benar-benar ditulis Laravel.
 */
class QueueSummaryCommandTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        config(['queue.default' => 'database', 'mail.default' => 'array']);
    }

    private function dispatchEnrollment(int $times): void
    {
        $student = $this->makeUser('student');
        $course = $this->makeCourse();
        $enrollment = Enrollment::make(['user_id' => $student->id, 'course_id' => $course->id]);
        for ($i = 0; $i < $times; $i++) {
            $student->notify(new NewEnrollmentNotification($enrollment));
        }
    }

    private function dispatchInstructorEnrollment(int $times): void
    {
        $instructor = $this->makeUser('instructor');
        $student = $this->makeUser('student');
        $course = $this->makeCourse($instructor);
        for ($i = 0; $i < $times; $i++) {
            $instructor->notify(new InstructorNewEnrollmentNotification($student, $course));
        }
    }

    /** @return array<string, array{jobs: int, mail: int}> hasil per kelas (nama pendek) dari layanan */
    private function byClass(): array
    {
        $out = [];
        foreach (app(QueueHealth::class)->summary()['by_class'] as $class => $row) {
            $out[$class] = ['jobs' => $row['jobs'], 'mail' => $row['mail']];
        }
        ksort($out);

        return $out;
    }

    /**
     * Satu job per kanal: NewEnrollmentNotification memakai mail + database (2 job per notifikasi),
     * InstructorNewEnrollmentNotification hanya database (1 job per notifikasi, tanpa email).
     */
    public static function classMixes(): array
    {
        return [
            'hanya pendaftaran peserta' => [3, 0, ['NewEnrollmentNotification' => ['jobs' => 6, 'mail' => 3]]],
            'hanya pendaftaran untuk instruktur' => [0, 2, ['InstructorNewEnrollmentNotification' => ['jobs' => 2, 'mail' => 0]]],
            'keduanya (nama yang satu memuat nama yang lain)' => [3, 2, [
                'InstructorNewEnrollmentNotification' => ['jobs' => 2, 'mail' => 0],
                'NewEnrollmentNotification' => ['jobs' => 6, 'mail' => 3],
            ]],
        ];
    }

    #[DataProvider('classMixes')]
    public function test_counts_are_per_exact_class_and_do_not_mix_instructor_and_student_notifications(int $student, int $instructor, array $expected): void
    {
        $this->dispatchEnrollment($student);
        $this->dispatchInstructorEnrollment($instructor);
        DB::table('jobs')->count(); // semua job sudah ada di tabel (tanpa worker)

        $this->assertSame($expected, $this->byClass());

        $exit = Artisan::call('queue:summary');
        $output = Artisan::output();

        $this->assertSame(0, $exit);
        foreach ($expected as $class => $row) {
            // Baris tabel: | kelas | job | mail | ...
            $this->assertMatchesRegularExpression('/\b'.preg_quote($class, '/').'\s*\|\s*'.$row['jobs'].'\s*\|\s*'.$row['mail'].'\b/', $output, "Baris {$class} salah.");
        }
        // Kelas yang tidak ada di antrean tidak boleh muncul (mis. LIKE '%NewEnrollmentNotification%' menangkap keduanya).
        if ($instructor === 0) {
            $this->assertStringNotContainsString('InstructorNewEnrollmentNotification', $output);
        }
        if ($student === 0) {
            $this->assertDoesNotMatchRegularExpression('/(?<!Instructor)NewEnrollmentNotification/', $output);
        }
    }

    public function test_real_payload_matches_the_documented_pattern(): void
    {
        // Mengunci asumsi: di kolom payload (JSON) backslash di-escape, dan kelas notifikasi ada di displayName.
        $this->dispatchEnrollment(1);
        $payload = (string) DB::table('jobs')->value('payload');

        $this->assertStringContainsString('"displayName":"App\\\\Notifications\\\\NewEnrollmentNotification"', $payload);
        $this->assertSame(1, preg_match('/App\\\\\\\\Notifications\\\\\\\\(\w+)/', $payload, $m));
        $this->assertSame('NewEnrollmentNotification', $m[1]);
    }

    public function test_command_is_read_only_and_does_not_print_payload_or_identity(): void
    {
        $this->dispatchEnrollment(2);
        $this->dispatchInstructorEnrollment(1);
        DB::table('jobs')->where('id', DB::table('jobs')->min('id'))->update(['attempts' => 2]);
        DB::table('failed_jobs')->insert(['uuid' => 'a-1', 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()]);

        $before = [DB::table('jobs')->orderBy('id')->get()->toJson(), DB::table('failed_jobs')->orderBy('id')->get()->toJson()];
        $writes = [];
        DB::listen(function ($query) use (&$writes) {
            if (preg_match('/^\s*(insert|update|delete|replace|truncate|alter|create|drop)\b/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });

        Artisan::call('queue:summary');
        $output = Artisan::output();

        $this->assertSame([], $writes, 'queue:summary tidak boleh menulis apa pun.');
        $this->assertSame($before, [DB::table('jobs')->orderBy('id')->get()->toJson(), DB::table('failed_jobs')->orderBy('id')->get()->toJson()]);

        foreach (User::all() as $user) {
            $this->assertStringNotContainsString($user->email, $output);
            $this->assertStringNotContainsString($user->name, $output);
        }
        $this->assertStringNotContainsString('SendQueuedNotifications', $output);
        $this->assertStringNotContainsString('"uuid"', $output);
        $this->assertStringNotContainsString('O:48', $output);
    }

    public function test_oldest_age_uses_available_at_and_ignores_jobs_delayed_into_the_future(): void
    {
        $this->dispatchEnrollment(1);
        $now = time();
        DB::table('jobs')->delete();
        $job = fn (array $o) => array_merge(['queue' => 'default', 'payload' => '{"displayName":"App\\\\Notifications\\\\NewEnrollmentNotification"}', 'attempts' => 0, 'reserved_at' => null], $o);

        DB::table('jobs')->insert([
            // Siap diproses sejak 12 menit lalu (dibuat 12 menit lalu): ini yang tertua yang "menunggu".
            $job(['available_at' => $now - 720, 'created_at' => $now - 720]),
            // Dibuat 5 JAM lalu tetapi sengaja ditunda ke 1 jam lagi: bukan macet, jangan dihitung sebagai tertua.
            $job(['available_at' => $now + 3600, 'created_at' => $now - 18000]),
        ]);

        $summary = app(QueueHealth::class)->summary();

        $this->assertEqualsWithDelta(720, $summary['oldest_age_seconds'], 5);
        $this->assertSame(1, $summary['delayed']);
        $this->assertSame(2, $summary['total']);
        $this->assertFalse($summary['stuck'], '12 menit < 30 menit, dan job tertunda bukan macet.');
    }

    public function test_counts_attempted_jobs_and_failed_jobs_and_marks_stuck(): void
    {
        $now = time();
        $job = fn (array $o) => array_merge(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null, 'available_at' => $now - 60, 'created_at' => $now - 60], $o);
        DB::table('jobs')->insert([$job(['attempts' => 1]), $job(['attempts' => 3]), $job([])]);
        for ($i = 0; $i < 11; $i++) {
            DB::table('failed_jobs')->insert(['uuid' => "u-{$i}", 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()]);
        }

        $summary = app(QueueHealth::class)->summary();

        $this->assertSame(3, $summary['total']);
        $this->assertSame(2, $summary['attempted']);
        $this->assertSame(11, $summary['failed']);
        $this->assertTrue($summary['stuck'], '11 failed_jobs > 10.');

        $this->assertSame(1, Artisan::call('queue:summary'), 'Antrean macet: kode keluar 1 supaya bisa dipantau dari skrip.');
        $this->assertStringContainsString('MACET', Artisan::output());
    }

    public function test_empty_queue_reports_healthy_with_exit_code_zero(): void
    {
        $this->assertSame(0, Artisan::call('queue:summary'));
        $output = Artisan::output();

        $this->assertStringContainsString('Tidak ada job', $output);
        $this->assertStringNotContainsString('MACET', $output);
    }

    public function test_unknown_non_notification_jobs_are_counted_under_their_own_name(): void
    {
        $now = time();
        DB::table('jobs')->insert([
            'queue' => 'default', 'attempts' => 0, 'reserved_at' => null, 'available_at' => $now, 'created_at' => $now,
            'payload' => json_encode(['displayName' => 'App\\Jobs\\ContohJob', 'data' => ['command' => 'x']]),
        ]);
        DB::table('jobs')->insert([
            'queue' => 'default', 'attempts' => 0, 'reserved_at' => null, 'available_at' => $now, 'created_at' => $now,
            'payload' => 'bukan-json',
        ]);

        $by = app(QueueHealth::class)->summary()['by_class'];

        $this->assertSame(1, $by['App\\Jobs\\ContohJob']['jobs']);
        $this->assertSame(1, $by['(tidak dikenali)']['jobs']);
    }

    public function test_summary_is_not_cached_but_status_is(): void
    {
        $health = app(QueueHealth::class);
        $this->assertSame(0, $health->summary()['total']);
        $this->assertSame(0, $health->status()['total']);

        $now = time();
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null, 'available_at' => $now, 'created_at' => $now]);

        $this->assertSame(1, $health->summary()['total'], 'queue:summary selalu membaca langsung.');
        $this->assertSame(0, $health->status()['total'], 'status() (untuk banner) memakai cache pendek.');

        Cache::flush();
        $this->assertSame(1, $health->status()['total']);
    }

    // ------------------------------------------------------------------ Semantik umur job tertua (audit A2, A9)

    private function insertJob(array $overrides = []): void
    {
        $now = time();
        DB::table('jobs')->insert(array_merge([
            'queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null, 'available_at' => $now, 'created_at' => $now,
        ], $overrides));
    }

    public function test_age_counts_from_available_at_not_created_at_for_a_job_that_was_released_for_retry(): void
    {
        // Dibuat 2 jam lalu, tetapi baru boleh diproses 1 menit lalu (mis. ditunda lalu jatuh tempo): umur ±60 detik, bukan macet.
        $this->insertJob(['created_at' => time() - 7200, 'available_at' => time() - 60]);

        $summary = app(QueueHealth::class)->summary();

        $this->assertEqualsWithDelta(60, $summary['oldest_age_seconds'], 5);
        $this->assertFalse($summary['stuck']);
    }

    public function test_only_delayed_jobs_means_there_is_no_oldest_waiting_job(): void
    {
        $this->insertJob(['available_at' => time() + 3600, 'created_at' => time() - 100]);

        $summary = app(QueueHealth::class)->summary();

        $this->assertNull($summary['oldest_age_seconds']);
        $this->assertNull($summary['oldest_available_at']);
        $this->assertFalse($summary['stuck']);
        $this->assertSame(1, $summary['delayed']);

        Artisan::call('queue:summary');
        $this->assertMatchesRegularExpression('/menunggu worker \.+ -\s*$/m', Artisan::output(), 'Tanpa job yang menunggu, umur tertua dicetak "-".');
    }

    public function test_a_job_held_by_a_live_worker_is_not_counted_as_waiting(): void
    {
        $this->insertJob(['available_at' => time() - 7200, 'created_at' => time() - 7200, 'reserved_at' => time() - 10, 'attempts' => 1]);

        $summary = app(QueueHealth::class)->summary();

        $this->assertNull($summary['oldest_age_seconds'], 'Worker sedang memegang job ini (reserved_at 10 detik lalu): bukan menunggu.');
        $this->assertFalse($summary['stuck']);
    }

    public function test_a_job_reserved_by_a_dead_worker_counts_as_waiting_again_after_retry_after(): void
    {
        // reserved_at 2 jam lalu >> retry_after (90 dtk): worker itu mati dan worker lain boleh mengambilnya, jadi macet.
        $this->insertJob(['available_at' => time() - 7200, 'created_at' => time() - 7200, 'reserved_at' => time() - 7200, 'attempts' => 1]);

        $summary = app(QueueHealth::class)->summary();

        $this->assertEqualsWithDelta(7200, $summary['oldest_age_seconds'], 5);
        $this->assertTrue($summary['stuck']);
    }

    public function test_delayed_count_only_counts_jobs_whose_available_at_is_in_the_future(): void
    {
        $this->insertJob(['available_at' => time() - 100]);
        $this->insertJob(['available_at' => time() - 200]);
        $this->assertSame(0, app(QueueHealth::class)->summary()['delayed'], 'Semua job sudah boleh diproses: tidak ada yang tertunda.');

        $this->insertJob(['available_at' => time() + 600]);
        $this->insertJob(['available_at' => time() + 900]);
        $summary = app(QueueHealth::class)->summary();
        $this->assertSame(2, $summary['delayed'], 'Dua job tertunda, dua siap.');
        $this->assertSame(4, $summary['total']);
    }

    // ------------------------------------------------------------------ Backlog besar (queue-ops F1)

    public function test_by_class_reads_payloads_in_chunks_so_a_huge_backlog_does_not_exhaust_php_memory(): void
    {
        // Driver MySQL PDO memakai query ter-buffer: ->cursor() memuat SEMUA payload sekaligus ke memori PHP (±85 MB untuk
        // 75 ribu job nyata, mati di memory_limit 64M). Dibaca per potongan, memori tetap konstan.
        $payload = json_encode(['displayName' => 'App\\Notifications\\NewEnrollmentNotification', 'data' => ['command' => 'x']]);
        $now = time();
        foreach (array_chunk(range(1, 1200), 400) as $chunk) {
            DB::table('jobs')->insert(array_map(fn () => ['queue' => 'default', 'payload' => $payload, 'attempts' => 0, 'reserved_at' => null, 'available_at' => $now, 'created_at' => $now], $chunk));
        }

        $selects = 0;
        DB::listen(function ($query) use (&$selects) {
            if (preg_match('/^\s*select\b.*\bpayload\b.*from\s+[`"]?jobs[`"]?/i', $query->sql)) {
                $selects++;
            }
        });

        $by = app(QueueHealth::class)->countByClass();

        $this->assertSame(['NewEnrollmentNotification' => ['jobs' => 1200, 'mail' => 0]], $by);
        $this->assertGreaterThanOrEqual(3, $selects, '1200 baris dibaca dalam potongan (<= 500 baris per query), bukan satu query raksasa.');
    }
}
