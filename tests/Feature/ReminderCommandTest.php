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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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
        config(['queue.default' => 'sync', 'mail.default' => 'array', 'queue.reminder_max_per_run' => 50]);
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
        // bila dry-run tidak berhati-hati. Tes ini memakai pendengar SQL untuk menangkap SEMUA penulisan.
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
}
