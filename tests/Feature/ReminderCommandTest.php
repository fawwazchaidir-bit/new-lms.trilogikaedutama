<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\NotificationSetting;
use App\Models\Submission;
use App\Models\User;
use App\Notifications\AssignmentReminderNotification;
use App\Notifications\LearningReminderNotification;
use App\Notifications\NewEnrollmentNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket D (D1): `notifications:send-reminders` belum pernah berjalan di produksi. Sebelum `schedule:run` LMS dipasang,
 * perintah ini harus bisa dihitung dulu (--dry-run), dibatasi (--limit), dan idempoten.
 *
 * Kriteria penerima yang dikunci di sini (sama dengan yang dijelaskan di docs/ops/CRON-CPANEL.md):
 *  - Pengingat belajar: enrollment `active`, belum menamatkan semua lesson, tidak ada kemajuan belajar selama
 *    `reminder_inactive_days` (tanpa kemajuan sama sekali: dihitung sejak enrollment dibuat), belum diingatkan
 *    dalam `reminder_frequency_days`.
 *  - Pengingat tugas akhir: enrollment `active` di kursus `submission_enabled`, tenggat belum lewat, belum mengumpulkan
 *    (atau status `revision`), belum diingatkan dalam `reminder_frequency_days`.
 */
class ReminderCommandTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        // Tes tidak boleh bergantung pada .env: antrean sync (notifikasi dijalankan langsung), mailer array, cache array.
        // Batas pengingat TIDAK dipaksa di sini: nilai bawaan config/queue.php (50) harus ikut teruji (lihat tes bawaan di bawah).
        config(['queue.default' => 'sync', 'mail.default' => 'array']);
    }

    // ------------------------------------------------------------------ Fixture

    /** Kursus dengan 3 lesson; tugas akhir aktif/tidak sesuai argumen. */
    private function courseWithLessons(bool $submission = false, array $attributes = []): Course
    {
        $course = $this->makeCourse(null, array_merge(['submission_enabled' => $submission], $attributes));
        $module = CourseModule::factory()->create(['course_id' => $course->id]);
        foreach ([1, 2, 3] as $i) {
            Lesson::factory()->create(['module_id' => $module->id, 'type' => 'text', 'order' => $i, 'slug' => 'l'.$i.'-'.$course->id]);
        }

        return $course;
    }

    /**
     * Peserta aktif di $course. $idleDays = sudah berapa hari tanpa kemajuan belajar (enrollment juga dibuat sebegitu
     * lama lalu). $completed = jumlah lesson yang sudah diselesaikan.
     *
     * @return array{0: User, 1: Enrollment}
     */
    private function learner(Course $course, int $idleDays = 10, int $completed = 0, string $status = 'active'): array
    {
        $user = $this->makeUser('student');
        $enrollment = $this->enroll($user, $course, $status);
        $enrollment->forceFill(['created_at' => now()->subDays($idleDays), 'enrolled_at' => now()->subDays($idleDays)])->saveQuietly();

        $lessons = Lesson::whereHas('module', fn ($q) => $q->where('course_id', $course->id))->orderBy('order')->get();
        foreach ($lessons->take($completed) as $lesson) {
            $progress = LessonProgress::create(['user_id' => $user->id, 'lesson_id' => $lesson->id, 'is_completed' => true, 'completed_at' => now()->subDays($idleDays)]);
            DB::table('lesson_progress')->where('id', $progress->id)->update(['updated_at' => now()->subDays($idleDays)]);
        }

        return [$user, $enrollment];
    }

    private function runReminders(array $options = []): string
    {
        Artisan::call('notifications:send-reminders', $options);

        return Artisan::output();
    }

    private function mails(): int
    {
        return count(app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->all());
    }

    private function stored(string $class): int
    {
        return DB::table('notifications')->where('type', $class)->count();
    }

    // ------------------------------------------------------------------ --dry-run

    public function test_dry_run_does_not_send_or_write_anything_and_prints_counts_and_ids_only(): void
    {
        // Cache database seperti produksi: pembacaan pengaturan (Cache::remember) akan menulis ke tabel `cache`
        // bila dry-run tidak berhati-hati. Tes ini memakai pendengar SQL untuk menangkap SEMUA penulisan oleh PERINTAH
        // ini. Batas yang diketahui (lihat docs/ops/CRON-CPANEL.md bagian 7): routes/console.php (bootstrap artisan)
        // dimuat sebelum pendengar ini dipasang dan mengisi cache pengaturan jam kirim pada SETIAP perintah artisan, dan
        // cache database menghapus entri kedaluwarsa saat dibaca. Itu housekeeping tabel `cache`, bukan data aplikasi.
        config(['cache.default' => 'database']);
        $withTask = $this->courseWithLessons(true);
        $plain = $this->courseWithLessons(false);
        [$a] = $this->learner($withTask);
        [$b] = $this->learner($plain);
        [$c] = $this->learner($plain);

        $before = [
            'notifications' => DB::table('notifications')->count(),
            'jobs' => DB::table('jobs')->count(),
            'failed_jobs' => DB::table('failed_jobs')->count(),
        ];
        $writes = [];
        DB::listen(function ($query) use (&$writes) {
            if (preg_match('/^\s*(insert|update|delete|replace|truncate|alter|create|drop)\b/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });

        $output = $this->runReminders(['--dry-run' => true]);

        $this->assertSame([], $writes, 'Dry-run tidak boleh menulis apa pun ke database (termasuk tabel cache).');
        $this->assertSame(0, DB::table('cache')->count());
        $this->assertSame($before, [
            'notifications' => DB::table('notifications')->count(),
            'jobs' => DB::table('jobs')->count(),
            'failed_jobs' => DB::table('failed_jobs')->count(),
        ]);
        $this->assertSame(0, $this->mails(), 'Dry-run tidak boleh mengirim email.');

        // Hanya hitungan dan ID: tidak ada nama atau email peserta.
        foreach ([$a, $b, $c] as $user) {
            $this->assertStringNotContainsString($user->name, $output);
            $this->assertStringNotContainsString($user->email, $output);
        }
        $this->assertStringContainsString('DRY-RUN', $output);
        $this->assertMatchesRegularExpression('/belajar.*memenuhi syarat\D+3\b/i', $output);
        $this->assertMatchesRegularExpression('/tugas akhir.*memenuhi syarat\D+1\b/i', $output);
        // Contoh ID (belajar) berurutan deterministik: urutan enrollment.
        preg_match('/contoh ID peserta\s*:\s*([0-9, ]+)/i', $output, $m);
        $this->assertSame([$a->id, $b->id, $c->id], array_map('intval', explode(',', $m[1])));
    }

    public function test_dry_run_samples_are_at_most_five_ids_per_kind(): void
    {
        $course = $this->courseWithLessons(false);
        $users = [];
        for ($i = 0; $i < 8; $i++) {
            [$users[]] = $this->learner($course);
        }

        $output = $this->runReminders(['--dry-run' => true]);

        preg_match('/contoh ID peserta\s*:\s*([0-9, ]+)/i', $output, $m);
        $this->assertNotEmpty($m, 'Baris contoh ID harus ada.');
        $ids = array_filter(array_map('trim', explode(',', $m[1])), 'strlen');
        $this->assertCount(5, $ids);
    }

    // ------------------------------------------------------------------ --limit

    public function test_limit_is_the_total_across_both_kinds_and_is_deterministic(): void
    {
        $learnCourse = $this->courseWithLessons(false);
        $taskCourse = $this->courseWithLessons(true, ['submission_validity_days' => null]);
        // 6 peserta pengingat belajar saja, 6 peserta pengingat tugas (kursus tugas: juga memenuhi pengingat belajar)
        for ($i = 0; $i < 6; $i++) {
            $this->learner($learnCourse);
        }
        for ($i = 0; $i < 6; $i++) {
            $this->learner($taskCourse);
        }

        $output = $this->runReminders(['--limit' => 5]);

        $sent = $this->stored(LearningReminderNotification::class) + $this->stored(AssignmentReminderNotification::class);
        $this->assertSame(5, $sent, 'Batas berlaku untuk TOTAL kedua jenis pengingat, bukan per jenis.');
        $this->assertSame(5, $this->mails());
        $this->assertGreaterThan(0, $this->stored(LearningReminderNotification::class), 'Kedua jenis harus kebagian (selang-seling).');
        $this->assertGreaterThan(0, $this->stored(AssignmentReminderNotification::class), 'Kedua jenis harus kebagian (selang-seling).');
        $this->assertStringContainsString('sisa', $output);
    }

    public function test_remaining_recipients_are_sent_on_following_days_without_repeating_anyone(): void
    {
        $course = $this->courseWithLessons(false);
        $all = [];
        for ($i = 0; $i < 7; $i++) {
            [$user] = $this->learner($course);
            $all[] = $user->id;
        }

        $seen = [];
        foreach ([1, 2, 3, 4] as $day) {
            $this->runReminders(['--limit' => 3]);
            $this->travel(1)->days();
            $ids = DB::table('notifications')->where('type', LearningReminderNotification::class)->pluck('notifiable_id')->all();
            $this->assertSame(array_unique($ids), $ids, "Hari {$day}: tidak boleh ada peserta yang dikirimi dua kali.");
            $seen = $ids;
        }

        sort($seen);
        sort($all);
        $this->assertSame($all, $seen, 'Semua peserta akhirnya terkirim, 3 per hari.');
        $this->assertSame(7, $this->mails());
    }

    public function test_limit_defaults_to_config_and_rejects_invalid_values_without_sending(): void
    {
        $course = $this->courseWithLessons(false);
        for ($i = 0; $i < 4; $i++) {
            $this->learner($course);
        }

        config(['queue.reminder_max_per_run' => 2]);
        $this->runReminders();
        $this->assertSame(2, $this->mails(), 'Tanpa --limit dipakai config queue.reminder_max_per_run (REMINDER_MAX_PER_RUN).');

        foreach (['0', '-3', 'banyak', '2.5'] as $invalid) {
            $this->assertSame(1, Artisan::call('notifications:send-reminders', ['--limit' => $invalid]), "--limit={$invalid} harus ditolak.");
        }
        $this->assertSame(2, $this->mails(), 'Nilai batas yang tidak valid tidak boleh mengirim apa pun (0 BUKAN berarti tanpa batas).');
    }

    // ------------------------------------------------------------------ Idempoten

    public function test_running_twice_on_the_same_day_does_not_send_twice_for_both_kinds(): void
    {
        $course = $this->courseWithLessons(true);
        [$user] = $this->learner($course);

        $this->runReminders();
        $this->assertSame(1, $this->stored(LearningReminderNotification::class));
        $this->assertSame(1, $this->stored(AssignmentReminderNotification::class));
        $this->assertSame(2, $this->mails());

        $output = $this->runReminders();

        $this->assertSame(1, $this->stored(LearningReminderNotification::class), 'Pengingat belajar tidak boleh terkirim ganda.');
        $this->assertSame(1, $this->stored(AssignmentReminderNotification::class), 'Pengingat tugas akhir tidak boleh terkirim ganda.');
        $this->assertSame(2, $this->mails());
        $this->assertStringNotContainsString($user->email, $output);
    }

    public function test_idempotency_holds_from_the_notifications_table_even_if_the_cache_is_lost(): void
    {
        $course = $this->courseWithLessons(true);
        $this->learner($course);

        $this->runReminders();
        Cache::flush(); // mis. `php artisan cache:clear` di antara dua eksekusi
        $this->runReminders();

        $this->assertSame(1, $this->stored(LearningReminderNotification::class));
        $this->assertSame(1, $this->stored(AssignmentReminderNotification::class));
        $this->assertSame(2, $this->mails());
    }

    public function test_running_twice_before_the_worker_ran_does_not_queue_duplicates(): void
    {
        // Antrean database: baris `notifications` baru ditulis OLEH WORKER. Eksekusi kedua sebelum worker jalan
        // (worker cron hanya 1 job per menit) tidak boleh mengantrekan pengingat yang sama lagi.
        config(['queue.default' => 'database']);
        $course = $this->courseWithLessons(true);
        $this->learner($course);

        $this->runReminders();
        $jobs = DB::table('jobs')->count();
        $this->assertSame(4, $jobs, '2 pengingat x 2 kanal (mail + database) = 4 job.');

        $this->runReminders();
        $this->runReminders(['--limit' => 10]);

        $this->assertSame($jobs, DB::table('jobs')->count(), 'Eksekusi ulang tidak boleh menambah job.');
    }

    public function test_reminder_is_sent_again_after_the_frequency_window(): void
    {
        $course = $this->courseWithLessons(false);
        $this->learner($course);
        $this->assertSame(7, NotificationSetting::getValue('reminder_frequency_days'));

        $this->runReminders();
        $this->travel(6)->days();
        $this->runReminders();
        $this->assertSame(1, $this->stored(LearningReminderNotification::class), 'Belum 7 hari: tidak dikirim lagi.');

        $this->travel(2)->days();
        $this->runReminders();
        $this->assertSame(2, $this->stored(LearningReminderNotification::class), 'Lewat 7 hari: boleh diingatkan lagi.');
    }

    // ------------------------------------------------------------------ Siapa yang TIDAK dikirimi

    public function test_people_without_a_qualifying_enrollment_are_not_reminded(): void
    {
        // Kursus tanpa tugas akhir: hanya pengingat belajar yang relevan.
        $plain = $this->courseWithLessons(false);
        $this->makeUser('student');                          // tanpa enrollment sama sekali
        $this->learner($plain, 10, 0, 'cancelled');          // enrollment dibatalkan
        $this->learner($plain, 10, 0, 'completed');          // enrollment selesai
        $this->learner($plain, 1);                           // baru 1 hari tanpa kemajuan (batas tidak aktif 3 hari)
        $this->learner($plain, 10, 3);                       // semua lesson tuntas

        // Kursus dengan tugas akhir yang tenggatnya masih jauh.
        $task = $this->courseWithLessons(true, ['submission_deadline' => now()->addDays(30)]);
        $this->learner($task, 10, 0, 'cancelled');
        $this->learner($task, 10, 0, 'completed');
        [$submitted] = $this->learner($task, 10, 3);         // tuntas dan sudah mengumpulkan tugas (menunggu nilai)
        Submission::create(['user_id' => $submitted->id, 'course_id' => $task->id, 'file_path' => 'x', 'file_name' => 'x.pdf', 'file_type' => 'pdf', 'file_size' => 1, 'status' => 'pending']);

        $this->runReminders();

        $this->assertSame(0, $this->stored(LearningReminderNotification::class));
        $this->assertSame(0, $this->stored(AssignmentReminderNotification::class));
        $this->assertSame(0, $this->mails());
    }

    public function test_assignment_reminder_skips_expired_deadline_and_includes_revision(): void
    {
        $expired = $this->courseWithLessons(true, ['submission_deadline' => now()->subDay()]);
        $open = $this->courseWithLessons(true, ['submission_deadline' => now()->addDays(10)]);

        $this->learner($expired, 10, 3);                // tenggat lewat: tidak diingatkan
        [$revision] = $this->learner($open, 10, 3);     // minta revisi: diingatkan
        Submission::create(['user_id' => $revision->id, 'course_id' => $open->id, 'file_path' => 'x', 'file_name' => 'x.pdf', 'file_type' => 'pdf', 'file_size' => 1, 'status' => 'revision']);

        $this->runReminders();

        $this->assertSame(1, $this->stored(AssignmentReminderNotification::class));
        $this->assertSame($revision->id, (int) DB::table('notifications')->where('type', AssignmentReminderNotification::class)->value('notifiable_id'));
    }

    public function test_master_and_per_kind_switches_are_respected(): void
    {
        $course = $this->courseWithLessons(true);
        $this->learner($course);

        NotificationSetting::setValue('notif_assignment_reminder', 0);
        $this->runReminders();
        $this->assertSame(1, $this->stored(LearningReminderNotification::class));
        $this->assertSame(0, $this->stored(AssignmentReminderNotification::class));

        NotificationSetting::setValue('reminder_enabled', 0);
        NotificationSetting::setValue('notif_assignment_reminder', 1);
        $this->travel(10)->days();
        $output = $this->runReminders();
        $this->assertSame(1, $this->stored(LearningReminderNotification::class), 'Saklar utama mati: tidak ada pengiriman.');
        $this->assertSame(0, $this->stored(AssignmentReminderNotification::class));
        $this->assertStringContainsString('dinonaktifkan', $output);
    }

    // ------------------------------------------------------------------ Hitungan hari pertama (data sintetis)

    /**
     * Skrip pembuktian untuk laporan "jumlah penerima hari pertama": data sintetis dengan jawaban yang diketahui.
     * Di produksi pemilik cukup menjalankan `php artisan notifications:send-reminders --dry-run` (hanya menghitung).
     */
    public function test_first_day_counts_match_the_documented_criteria_on_synthetic_data(): void
    {
        $learnOnly = $this->courseWithLessons(false);
        $withTask = $this->courseWithLessons(true, ['submission_deadline' => now()->addDays(20)]);

        // Pengingat belajar: 5 di kursus biasa + 2 di kursus bertugas = 7 memenuhi syarat.
        for ($i = 0; $i < 5; $i++) {
            $this->learner($learnOnly, 4);
        }
        [$u1] = $this->learner($withTask, 30, 1);
        [$u2] = $this->learner($withTask, 3, 2);   // tepat 3 hari tidak aktif = memenuhi (batas >= 3)

        // Bukan penerima: aktif kemarin, tuntas, dibatalkan, selesai, tanpa enrollment.
        $this->learner($learnOnly, 2);
        $this->learner($learnOnly, 20, 3);
        $this->learner($learnOnly, 20, 0, 'cancelled');
        $this->learner($learnOnly, 20, 0, 'completed');
        $this->makeUser('student');

        // Pengingat tugas: 2 di atas (u1, u2) + 1 peserta yang aktif belajar (kemarin) tetapi belum mengumpulkan tugas.
        [$activeNoTask] = $this->learner($withTask, 1, 1);
        // Sudah mengumpulkan: tidak diingatkan tugas.
        [$done] = $this->learner($withTask, 30, 1);
        Submission::create(['user_id' => $done->id, 'course_id' => $withTask->id, 'file_path' => 'x', 'file_name' => 'x.pdf', 'file_type' => 'pdf', 'file_size' => 1, 'status' => 'pending']);

        $output = $this->runReminders(['--dry-run' => true]);

        // Belajar: 5 + u1 + u2 + done (30 hari tanpa kemajuan, belum tuntas) = 8. Tugas: u1 + u2 + activeNoTask = 3.
        $this->assertMatchesRegularExpression('/belajar.*memenuhi syarat\D+8\b/i', $output);
        $this->assertMatchesRegularExpression('/tugas akhir.*memenuhi syarat\D+3\b/i', $output);
        $this->assertMatchesRegularExpression('/total.*memenuhi syarat\D+11\b/i', $output);
        $this->assertSame(0, $this->mails());
    }

    public function test_real_run_output_has_no_names_or_emails(): void
    {
        $course = $this->courseWithLessons(true);
        [$user] = $this->learner($course);

        $output = $this->runReminders();

        $this->assertStringNotContainsString($user->name, $output);
        $this->assertStringNotContainsString($user->email, $output);
        $this->assertSame(2, $this->mails());
    }

    // ------------------------------------------------------------------ Bantuan untuk tes keamanan antrean

    /** Transport email yang selalu gagal; pesan galatnya memuat alamat penerima seperti penolakan SMTP sungguhan. */
    private function useFailingMailTransport(): void
    {
        Mail::extend('selalu-gagal', fn () => new class extends AbstractTransport {
            protected function doSend(SentMessage $message): void
            {
                throw new TransportException('550 <'.$message->getEnvelope()->getRecipients()[0]->getAddress().'> rejected');
            }

            public function __toString(): string
            {
                return 'selalu-gagal';
            }
        });
        config(['mail.mailers.selalu-gagal' => ['transport' => 'selalu-gagal'], 'mail.default' => 'selalu-gagal']);
    }

    private function captureLogs(): \ArrayObject
    {
        $logs = new \ArrayObject();
        Log::listen(function (MessageLogged $e) use ($logs) {
            $logs[] = ['level' => $e->level, 'message' => $e->message, 'context' => $e->context];
        });

        return $logs;
    }

    /**
     * Isi config/queue.php dengan variabel lingkungan yang DIATUR tes (null = tidak ada), supaya nilai bawaan dan
     * penanganan nilai salah teruji dari berkas config yang sebenarnya, bukan dari config() yang sudah dipaksa tes.
     *
     * @param array<string, string|null> $env
     */
    private function queueConfigWithEnv(array $env): array
    {
        $saved = [];
        foreach ($env as $key => $value) {
            $saved[$key] = [$_ENV[$key] ?? null, $_SERVER[$key] ?? null, getenv($key)];
            unset($_ENV[$key], $_SERVER[$key]);
            putenv($key);
            if ($value !== null) {
                $_ENV[$key] = $_SERVER[$key] = $value;
                putenv("{$key}={$value}");
            }
        }

        try {
            return include base_path('config/queue.php');
        } finally {
            foreach ($saved as $key => [$e, $sv, $g]) {
                unset($_ENV[$key], $_SERVER[$key]);
                putenv($key);
                if ($e !== null) {
                    $_ENV[$key] = $e;
                }
                if ($sv !== null) {
                    $_SERVER[$key] = $sv;
                }
                if ($g !== false) {
                    putenv("{$key}={$g}");
                }
            }
        }
    }

    // ------------------------------------------------------------------ Batas bawaan (audit A3)

    public function test_default_limit_comes_from_the_config_file_and_is_50(): void
    {
        $this->assertSame(50, $this->queueConfigWithEnv(['REMINDER_MAX_PER_RUN' => null])['reminder_max_per_run']);

        $course = $this->courseWithLessons(false);
        for ($i = 0; $i < 60; $i++) {
            $this->learner($course);
        }
        // Persis seperti produksi saat .env belum memuat REMINDER_MAX_PER_RUN: config dari berkas, tanpa --limit.
        config(['queue.reminder_max_per_run' => $this->queueConfigWithEnv(['REMINDER_MAX_PER_RUN' => null])['reminder_max_per_run']]);

        $this->runReminders();

        $this->assertSame(50, $this->stored(LearningReminderNotification::class), '60 peserta memenuhi syarat, bawaan hanya 50 per eksekusi.');
        $this->assertSame(50, $this->mails());
    }

    // ------------------------------------------------------------------ Rencana dry-run (audit A5)

    public function test_dry_run_plan_respects_the_limit_and_matches_what_the_real_run_does(): void
    {
        $course = $this->courseWithLessons(false);
        for ($i = 0; $i < 5; $i++) {
            $this->learner($course);
        }

        $output = $this->runReminders(['--dry-run' => true, '--limit' => 2]);

        $this->assertMatchesRegularExpression('/belajar.*memenuhi syarat 5 \(5 peserta unik\), dikirim pada eksekusi ini 2\b/i', $output);
        $this->assertMatchesRegularExpression('/Total memenuhi syarat 5, dikirim pada eksekusi ini 2, sisa 3\b/', $output);
        $this->assertMatchesRegularExpression('/Perkiraan job antrean\s*:\s*4\b/', $output);
        $this->assertSame(0, $this->stored(LearningReminderNotification::class));

        $this->runReminders(['--limit' => 2]);

        $this->assertSame(2, $this->stored(LearningReminderNotification::class), 'Eksekusi nyata mengirim persis sebanyak rencana dry-run.');
    }

    public function test_dry_run_counts_unique_participants_when_one_person_is_in_two_courses(): void
    {
        $one = $this->courseWithLessons(false);
        $two = $this->courseWithLessons(false);
        [$user] = $this->learner($one);
        $this->enroll($user, $two)->forceFill(['created_at' => now()->subDays(10), 'enrolled_at' => now()->subDays(10)])->saveQuietly();

        $output = $this->runReminders(['--dry-run' => true]);

        $this->assertMatchesRegularExpression('/belajar.*memenuhi syarat 2 \(1 peserta unik\)/i', $output);
    }

    // ------------------------------------------------------------------ Saklar, frekuensi, dua kursus, TTL penanda, urutan (audit A7)

    public function test_learning_switch_off_sends_no_learning_reminder(): void
    {
        $this->learner($this->courseWithLessons(false));
        NotificationSetting::setValue('notif_learning_reminder', 0);

        $output = $this->runReminders();

        $this->assertSame(0, $this->stored(LearningReminderNotification::class));
        $this->assertSame(0, $this->mails());
        $this->assertStringContainsString('belajar dinonaktifkan', $output);
    }

    public function test_frequency_zero_is_treated_as_one_day_and_does_not_resend_on_every_run(): void
    {
        $this->learner($this->courseWithLessons(false));
        NotificationSetting::setValue('reminder_frequency_days', 0);

        $this->runReminders();
        $this->runReminders();

        $this->assertSame(1, $this->stored(LearningReminderNotification::class));
    }

    public function test_person_in_two_courses_gets_one_reminder_per_course(): void
    {
        $one = $this->courseWithLessons(false);
        $two = $this->courseWithLessons(false);
        [$user] = $this->learner($one);
        $this->enroll($user, $two)->forceFill(['created_at' => now()->subDays(10), 'enrolled_at' => now()->subDays(10)])->saveQuietly();

        $this->runReminders();
        $this->runReminders();

        $this->assertSame(2, $this->stored(LearningReminderNotification::class), 'Satu pengingat per pasangan peserta-kursus, tidak saling menimpa penanda.');
    }

    public function test_marker_outlives_the_gap_between_runs_even_when_the_worker_never_wrote_the_notification_row(): void
    {
        // Job sudah hilang dari antrean tetapi baris `notifications` tidak pernah tertulis (mis. job kanal database gagal
        // permanen). Penanda cache menahan pengingat itu selama jendela frekuensi, bukan hanya beberapa menit.
        config(['queue.default' => 'database', 'queue.reminder_spacing_seconds' => 0]);
        $this->learner($this->courseWithLessons(false));

        $this->runReminders();
        $this->assertSame(2, DB::table('jobs')->count());
        DB::table('jobs')->delete();

        $this->travel(2)->hours();
        $this->runReminders();

        $this->assertSame(0, DB::table('jobs')->count(), 'Dalam jendela frekuensi, peserta yang sama tidak diantrekan lagi.');
    }

    public function test_never_reminded_people_come_before_those_reminded_long_ago(): void
    {
        $course = $this->courseWithLessons(false);
        [$early] = $this->learner($course);   // enrollment id lebih kecil, tetapi sudah pernah diingatkan 10 hari lalu
        [$late] = $this->learner($course);
        DB::table('notifications')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(), 'type' => LearningReminderNotification::class,
            'notifiable_type' => User::class, 'notifiable_id' => $early->id,
            'data' => json_encode(['url' => LearningReminderNotification::urlFor($course)]),
            'created_at' => now()->subDays(10), 'updated_at' => now()->subDays(10),
        ]);

        $this->runReminders(['--limit' => 1]);

        $recent = DB::table('notifications')->where('type', LearningReminderNotification::class)->where('created_at', '>', now()->subDay())
            ->pluck('notifiable_id')->map(fn ($id) => (int) $id)->all();
        $this->assertSame([$late->id], $recent, 'Yang belum pernah diingatkan didahulukan (anti-kelaparan), walau id enrollment-nya lebih besar.');
    }

    // ------------------------------------------------------------------ Jalur galat (audit A6, reminder-safety F5)

    public function test_enqueue_failure_releases_the_marker_logs_ids_only_counts_the_failure_and_exits_non_zero(): void
    {
        $this->useFailingMailTransport();
        [$user] = $this->learner($this->courseWithLessons(false));
        $logs = $this->captureLogs();

        $exit = Artisan::call('notifications:send-reminders');
        $output = Artisan::output();

        $this->assertSame(1, $exit, 'Pengingat yang gagal diantrekan harus terlihat dari kode keluar (cron/skrip pemantau).');
        $this->assertStringContainsString('Gagal mengantrekan 1', $output);
        $this->assertMatchesRegularExpression('/sisa 1\b/', $output, 'Yang gagal masih dihitung sebagai belum terkirim.');
        $this->assertStringNotContainsString($user->email, $output);
        $this->assertStringNotContainsString($user->email, json_encode($logs->getArrayCopy()), 'Log hanya memuat ID, tanpa email.');
        $failures = collect($logs)->where('message', 'Gagal mengantrekan pengingat')->values();
        $this->assertCount(1, $failures);
        $this->assertSame($user->id, $failures[0]['context']['user_id']);
        $this->assertSame(0, $this->stored(LearningReminderNotification::class));

        // Penanda dilepas: begitu transport pulih, eksekusi berikutnya mengantrekan peserta yang sama.
        config(['mail.default' => 'array']);
        $this->assertSame(0, Artisan::call('notifications:send-reminders'));
        $this->assertSame(1, $this->stored(LearningReminderNotification::class));
    }

    public function test_run_stops_after_consecutive_failures_instead_of_trying_every_candidate(): void
    {
        $this->useFailingMailTransport();
        $course = $this->courseWithLessons(false);
        for ($i = 0; $i < 8; $i++) {
            $this->learner($course);
        }
        $logs = $this->captureLogs();

        $exit = Artisan::call('notifications:send-reminders');
        $output = Artisan::output();

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('Dihentikan', $output);
        $this->assertMatchesRegularExpression('/sisa 8\b/', $output, 'Delapan peserta belum terkirim.');
        $this->assertCount(5, collect($logs)->where('message', 'Gagal mengantrekan pengingat'), 'Berhenti setelah 5 kegagalan beruntun, bukan 8 baris log.');
    }

    public function test_invalid_limit_is_logged_with_the_raw_value_so_a_cron_run_leaves_a_trace(): void
    {
        $this->learner($this->courseWithLessons(false));
        config(['queue.reminder_max_per_run' => 'abc']);
        $logs = $this->captureLogs();

        $exit = Artisan::call('notifications:send-reminders');
        $output = Artisan::output();

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('abc', $output);
        $errors = collect($logs)->where('level', 'error');
        $this->assertCount(1, $errors, 'crontab membuang keluaran ke /dev/null: kegagalan konfigurasi harus ada di laravel.log.');
        $this->assertStringContainsString('abc', json_encode($errors->values()->all()));
        $this->assertSame(0, $this->mails());
    }

    public function test_invalid_limit_value_from_the_environment_is_kept_raw_not_turned_into_zero(): void
    {
        $this->assertSame('abc', $this->queueConfigWithEnv(['REMINDER_MAX_PER_RUN' => 'abc'])['reminder_max_per_run']);
        $this->assertSame('', $this->queueConfigWithEnv(['REMINDER_MAX_PER_RUN' => ''])['reminder_max_per_run']);

        config(['queue.reminder_max_per_run' => '']);
        $this->assertSame(1, Artisan::call('notifications:send-reminders'));
        $this->assertStringContainsString('kosong', Artisan::output());
    }

    // ------------------------------------------------------------------ Penyebaran job (reminder-safety F1)

    /** @return list<string> nama kelas job yang akan diambil worker, berurutan (satu `pop` = satu menit worker produksi) */
    private function workerOrder(int $max = 30): array
    {
        $queue = app('queue')->connection('database');
        $order = [];
        for ($i = 0; $i < $max && ($job = $queue->pop()); $i++) {
            $order[] = $job->payload()['displayName'];
        }

        return $order;
    }

    public function test_reminder_jobs_are_spread_so_a_transactional_email_queued_later_is_not_stuck_behind_them(): void
    {
        config(['queue.default' => 'database', 'queue.reminder_spacing_seconds' => 150]);
        $course = $this->courseWithLessons(false);
        for ($i = 0; $i < 6; $i++) {
            $this->learner($course);
        }
        $this->runReminders();
        $this->assertSame(12, DB::table('jobs')->count());

        // Sesudahnya masuk email transaksi (pendaftaran/invoice/sertifikat memakai antrean yang sama).
        $student = $this->makeUser('student');
        $student->notify(new NewEnrollmentNotification($this->enroll($student, $this->makeCourse())));

        $order = $this->workerOrder();

        $position = array_search(NewEnrollmentNotification::class, $order, true);
        $this->assertNotFalse($position, 'Job transaksi harus bisa diambil worker.');
        $this->assertLessThanOrEqual(2, $position, 'Antrean FIFO: tanpa jeda, email transaksi menunggu SEMUA job pengingat (di produksi hingga ±97 menit). Dengan jeda, hanya pengingat pertama yang mendahului. Urutan: '.json_encode($order));
    }

    public function test_reminders_are_spaced_by_the_configured_seconds_and_the_two_channels_of_one_reminder_share_a_slot(): void
    {
        config(['queue.default' => 'database', 'queue.reminder_spacing_seconds' => 150]);
        $course = $this->courseWithLessons(false);
        for ($i = 0; $i < 4; $i++) {
            $this->learner($course);
        }

        $this->runReminders();

        $at = DB::table('jobs')->orderBy('id')->pluck('available_at')->map(fn ($v) => (int) $v)->all();
        $this->assertCount(8, $at);
        foreach ([0, 1, 2, 3] as $i) {
            $this->assertSame($at[2 * $i], $at[2 * $i + 1], "Pengingat {$i}: kanal mail dan database satu slot waktu.");
            $this->assertEqualsWithDelta($at[0] + $i * 150, $at[2 * $i], 3, "Pengingat {$i} jatuh {$i} x 150 detik setelah yang pertama.");
        }
        $this->assertEqualsWithDelta(time(), $at[0], 5, 'Pengingat pertama langsung boleh diproses.');

        $metrics = app(\App\Services\QueueHealth::class)->metrics();
        $this->assertSame(6, $metrics['delayed'], 'Job yang ditunda sengaja bukan macet.');
        $this->assertFalse($metrics['stuck']);
    }

    public function test_spacing_zero_disables_the_delay_and_an_invalid_value_falls_back_to_the_default(): void
    {
        config(['queue.default' => 'database']);
        $course = $this->courseWithLessons(false);
        for ($i = 0; $i < 3; $i++) {
            $this->learner($course);
        }

        config(['queue.reminder_spacing_seconds' => 0]);
        $this->runReminders(['--limit' => 1]);
        $this->assertSame(0, DB::table('jobs')->where('available_at', '>', time() + 5)->count());
        DB::table('jobs')->delete();

        config(['queue.reminder_spacing_seconds' => 'abc']);
        $output = $this->runReminders(['--limit' => 2]);
        $at = DB::table('jobs')->orderBy('id')->pluck('available_at')->map(fn ($v) => (int) $v)->all();
        $this->assertEqualsWithDelta(150, $at[2] - $at[0], 3, 'Nilai jeda tidak valid: pakai bawaan 150 detik, bukan 0.');
        $this->assertStringContainsString('jeda', $output);
    }

    public function test_dry_run_reports_how_long_the_reminders_are_spread_over(): void
    {
        config(['queue.reminder_spacing_seconds' => 150]);
        $course = $this->courseWithLessons(false);
        for ($i = 0; $i < 5; $i++) {
            $this->learner($course);
        }

        $output = $this->runReminders(['--dry-run' => true]);

        $this->assertMatchesRegularExpression('/Jeda antar pengingat\s*:\s*150 detik/i', $output);
        $this->assertMatchesRegularExpression('/dibagi selama ±10 menit/i', $output, '5 pengingat: yang terakhir 4 x 150 detik = 10 menit setelah yang pertama.');
    }

    // ------------------------------------------------------------------ Idempoten tanpa bergantung cache; backpressure (F3, F4)

    public function test_clearing_the_cache_while_reminder_jobs_are_still_queued_does_not_queue_them_again(): void
    {
        // `optimize:clear` (langkah baku deploy) memanggil cache:clear. Baris `notifications` baru ditulis worker,
        // jadi sebelum worker selesai satu-satunya penjaga sebelumnya adalah penanda cache.
        config(['queue.default' => 'database']);
        $this->learner($this->courseWithLessons(true));
        $this->runReminders();
        $jobs = DB::table('jobs')->count();
        $this->assertSame(4, $jobs);

        Cache::flush();
        $output = $this->runReminders();

        $this->assertSame($jobs, DB::table('jobs')->count(), 'Penanda cache hilang, tetapi pengingat yang masih menunggu di antrean tidak boleh diantrekan lagi.');
        $this->assertStringContainsString('dilewati', $output);
    }

    public function test_a_dead_worker_cannot_make_reminders_pile_up_or_repeat_for_the_same_people(): void
    {
        config(['queue.default' => 'database']);
        $course = $this->courseWithLessons(false);
        for ($i = 0; $i < 3; $i++) {
            $this->learner($course);
        }
        $logs = $this->captureLogs();

        foreach (range(1, 10) as $day) {
            $this->runReminders(['--limit' => 2]);
            $this->travel(1)->days();
        }

        $this->assertSame(4, DB::table('jobs')->count(), 'Worker mati 10 hari: antrean pengingat berhenti di satu gelombang (2 pengingat x 2 kanal), tidak bertambah tiap hari.');
        $this->assertTrue(collect($logs)->contains(fn ($l) => $l['level'] === 'warning' && str_contains($l['message'], 'dilewati')), 'Dilewati karena antrean belum habis harus tercatat di log (cron membuang keluarannya).');
    }

    public function test_next_batch_goes_out_once_the_previous_one_has_been_processed(): void
    {
        config(['queue.default' => 'database', 'queue.reminder_spacing_seconds' => 0]);
        $course = $this->courseWithLessons(false);
        for ($i = 0; $i < 3; $i++) {
            $this->learner($course);
        }

        $this->runReminders(['--limit' => 2]);
        Artisan::call('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--sleep' => 0, '--memory' => 1024]);
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(2, $this->stored(LearningReminderNotification::class));

        $this->travel(1)->days();
        $this->runReminders(['--limit' => 2]);
        Artisan::call('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--sleep' => 0, '--memory' => 1024]);

        $ids = DB::table('notifications')->where('type', LearningReminderNotification::class)->pluck('notifiable_id')->all();
        $this->assertCount(3, $ids);
        $this->assertSame(array_unique($ids), $ids, 'Gelombang kedua mengirim peserta yang tersisa, tanpa mengulang yang sudah.');
    }

    public function test_dry_run_warns_that_a_real_run_would_be_skipped_while_reminder_jobs_are_pending(): void
    {
        config(['queue.default' => 'database']);
        $this->learner($this->courseWithLessons(false));
        $this->runReminders();
        $jobs = DB::table('jobs')->count();

        $output = $this->runReminders(['--dry-run' => true]);

        $this->assertStringContainsString('DILEWATI', $output);
        $this->assertStringContainsString((string) $jobs, $output);
        $this->assertSame($jobs, DB::table('jobs')->count());
    }

    public function test_the_pending_check_only_looks_at_reminder_jobs_not_at_other_emails(): void
    {
        config(['queue.default' => 'database']);
        $course = $this->courseWithLessons(false);
        $this->learner($course);
        // Antrean berisi email transaksi lain: bukan alasan melewati pengingat.
        $student = $this->makeUser('student');
        $student->notify(new NewEnrollmentNotification($this->enroll($student, $this->makeCourse())));
        $this->assertGreaterThan(0, DB::table('jobs')->count());

        $this->runReminders();

        $this->assertSame(2, DB::table('jobs')->where('payload', 'like', '%LearningReminderNotification%')->count(), 'Pengingat tetap diantrekan.');
    }

    public function test_the_pending_check_is_skipped_when_the_default_queue_is_not_the_database_queue(): void
    {
        // Sisa job pengingat di tabel `jobs` tidak relevan bila antrean bawaan bukan `database` (mis. sync).
        $course = $this->courseWithLessons(false);
        $this->learner($course);
        $this->learner($course);
        config(['queue.default' => 'database']);
        $this->runReminders(['--limit' => 1]);
        $this->assertSame(2, DB::table('jobs')->count());

        config(['queue.default' => 'sync']);
        $output = $this->runReminders();

        $this->assertStringNotContainsString('dilewati', $output);
        $this->assertSame(1, $this->stored(LearningReminderNotification::class), 'Peserta kedua dikirim langsung lewat antrean sync.');
        $this->assertSame(1, $this->mails());
    }

    // ------------------------------------------------------------------ Dry-run tidak menulis data aplikasi (reminder-safety F2)

    public function test_dry_run_leaves_a_cold_database_cache_cold_and_never_touches_application_tables(): void
    {
        config(['cache.default' => 'database']);
        $this->learner($this->courseWithLessons(true));
        DB::table('cache')->delete();
        $logs = $this->captureLogs();
        $tables = ['notifications', 'jobs', 'failed_jobs', 'cache'];
        $before = array_map(fn ($t) => DB::table($t)->count(), $tables);

        $this->runReminders(['--dry-run' => true]);

        $this->assertSame($before, array_map(fn ($t) => DB::table($t)->count(), $tables), 'Cache dingin tetap dingin: dry-run sendiri tidak mengisi cache pengaturan maupun penanda.');
        $this->assertCount(0, $logs, 'Dry-run tidak menulis log.');
    }

    public function test_dry_run_with_invalid_settings_reports_them_on_screen_but_writes_no_log(): void
    {
        $this->learner($this->courseWithLessons(false));
        $logs = $this->captureLogs();

        config(['queue.reminder_spacing_seconds' => 'abc']);
        $this->assertStringContainsString('jeda', $this->runReminders(['--dry-run' => true]));

        config(['queue.reminder_max_per_run' => 'abc']);
        $this->assertSame(1, Artisan::call('notifications:send-reminders', ['--dry-run' => true]));
        $this->assertStringContainsString('abc', Artisan::output());

        $this->assertCount(0, $logs, 'Dry-run tidak menulis log, juga bila pengaturannya salah.');
    }
}
