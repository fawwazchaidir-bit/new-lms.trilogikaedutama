<?php

namespace App\Console\Commands;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\NotificationSetting;
use App\Models\Submission;
use App\Models\User;
use App\Notifications\AssignmentReminderNotification;
use App\Notifications\LearningReminderNotification;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Pengingat harian untuk peserta yang tidak aktif belajar dan yang belum mengumpulkan tugas akhir.
 *
 * Paket D (D1): perintah ini belum pernah berjalan di produksi, jadi pada hari pertama ia akan menyasar SEMUA peserta
 * yang memenuhi syarat. Karena itu:
 *  - `--dry-run`: hanya menghitung (tidak mengirim, tidak menulis apa pun), mencetak jumlah penerima per jenis dan
 *    contoh ID peserta (ID saja, tanpa nama/email).
 *  - `--limit=N` (bawaan config `queue.reminder_max_per_run` dari REMINDER_MAX_PER_RUN, awal 50): batas TOTAL pengingat
 *    per eksekusi untuk kedua jenis sekaligus. Sisanya terkirim pada eksekusi berikutnya.
 *  - Idempoten: penerima yang sudah diingatkan dalam `reminder_frequency_days` (minimal 1 hari) tidak diantrekan lagi.
 *
 * Kriteria penerima (satu pengingat per pasangan peserta-kursus):
 *  - Belajar: enrollment `active`, belum menamatkan semua lesson, tanpa kemajuan belajar selama `reminder_inactive_days`
 *    (tanpa kemajuan sama sekali: dihitung sejak enrollment dibuat).
 *  - Tugas akhir: enrollment `active` di kursus `submission_enabled`, tenggat belum lewat, belum mengumpulkan
 *    (atau berstatus `revision`).
 */
class SendReminderNotifications extends Command
{
    protected $signature = 'notifications:send-reminders
        {--dry-run : Hanya hitung penerima: tidak mengirim dan tidak menulis apa pun}
        {--limit= : Batas TOTAL pengingat per eksekusi (belajar + tugas akhir). Bawaan: REMINDER_MAX_PER_RUN}';

    protected $description = 'Kirim notifikasi pengingat untuk siswa yang tidak aktif dan tugas akhir yang belum dikerjakan';

    /** Satu pengingat = dua job antrean (kanal mail dan database). */
    private const JOBS_PER_REMINDER = 2;

    public function handle(): int
    {
        $limit = $this->resolveLimit();
        if ($limit === null) {
            return self::FAILURE;
        }
        $dryRun = (bool) $this->option('dry-run');
        // Dry-run tidak boleh menulis apa pun, termasuk mengisi cache pengaturan (tabel cache bila CACHE_STORE=database).
        $remember = !$dryRun;

        $this->info($dryRun
            ? '[DRY-RUN] Hanya menghitung: tidak ada yang dikirim dan tidak ada yang ditulis.'
            : 'Memulai pengiriman notifikasi pengingat...');

        // Cek master toggle dari settings
        if (!NotificationSetting::isEnabled('reminder_enabled', $remember)) {
            $this->info('Reminder dinonaktifkan dari panel admin. Dilewati.');

            return self::SUCCESS;
        }

        // Jendela frekuensi minimal 1 hari: tanpa ini frekuensi 0 mengirim ulang di tiap eksekusi.
        $frequencyDays = max(1, (int) NotificationSetting::getValue('reminder_frequency_days', 7, $remember));

        $learning = [];
        if (NotificationSetting::isEnabled('notif_learning_reminder', $remember)) {
            $learning = $this->learningCandidates($frequencyDays, $remember);
        } else {
            $this->info('Reminder belajar dinonaktifkan.');
        }

        $assignment = [];
        if (NotificationSetting::isEnabled('notif_assignment_reminder', $remember)) {
            $assignment = $this->assignmentCandidates($frequencyDays);
        } else {
            $this->info('Reminder tugas akhir dinonaktifkan.');
        }

        // Selang-seling belajar/tugas supaya salah satu jenis tidak menghabiskan seluruh batas dan membuat jenis lain
        // kelaparan berhari-hari. Urutan tiap jenis deterministik (lihat sortCandidates).
        $ordered = $this->interleave($learning, $assignment);

        if ($dryRun) {
            $this->reportDryRun($learning, $assignment, $ordered, $limit);

            return self::SUCCESS;
        }

        $this->send($ordered, $limit, $frequencyDays, count($learning), count($assignment));

        return self::SUCCESS;
    }

    // ------------------------------------------------------------------ Batas

    private function resolveLimit(): ?int
    {
        $raw = $this->option('limit');
        if ($raw === null || $raw === '') {
            $raw = config('queue.reminder_max_per_run');
        }

        // 0 dan nilai negatif SENGAJA ditolak: "0" tidak boleh ditafsirkan sebagai "tanpa batas".
        if (!preg_match('/^[1-9]\d*$/', trim((string) $raw))) {
            $this->error('Batas tidak valid ('.(is_scalar($raw) ? $raw : '?').'): harus bilangan bulat >= 1. Tidak ada yang dikirim.');

            return null;
        }

        return (int) $raw;
    }

    // ------------------------------------------------------------------ Pengiriman

    private function send(array $ordered, int $limit, int $frequencyDays, int $eligibleLearning, int $eligibleAssignment): void
    {
        $sent = ['learning' => 0, 'assignment' => 0];
        $failed = 0;
        $total = 0;

        foreach ($ordered as $candidate) {
            if ($total >= $limit) {
                break;
            }

            // Penanda "sudah diantrekan": baris `notifications` baru ditulis OLEH WORKER (kanal database ikut antre,
            // worker produksi 1 job/menit), jadi eksekusi kedua sebelum worker selesai tidak melihatnya. Cache::add
            // atomik: dua eksekusi bersamaan pun tidak mengantrekan peserta yang sama dua kali.
            if (!Cache::add($candidate['marker'], 1, now()->addDays($frequencyDays))) {
                continue;
            }

            try {
                $candidate['user']->notify($candidate['notification']());
                $sent[$candidate['kind']]++;
                $total++;
            } catch (\Throwable $e) {
                Cache::forget($candidate['marker']); // gagal mengantrekan: boleh dicoba lagi pada eksekusi berikutnya
                $failed++;
                // Hanya ID dan kelas galat: pesan galat dan nama/email peserta tidak dicatat.
                Log::error('Gagal mengantrekan pengingat', [
                    'jenis' => $candidate['kind'],
                    'user_id' => $candidate['user']->id,
                    'course_id' => $candidate['course']->id,
                    'exception' => get_class($e),
                ]);
            }
        }

        $this->line('Pengingat belajar     : memenuhi syarat '.$eligibleLearning.', diantrekan '.$sent['learning']);
        $this->line('Pengingat tugas akhir : memenuhi syarat '.$eligibleAssignment.', diantrekan '.$sent['assignment']);
        if ($failed > 0) {
            $this->error("Gagal mengantrekan {$failed} pengingat (lihat log, hanya berisi ID).");
        }
        $remaining = max(0, count($ordered) - $total - $failed);
        $this->info("Total diantrekan {$total} dari batas {$limit}; sisa {$remaining} (diantrekan pada eksekusi berikutnya).");

        Log::info('Pengingat diantrekan', ['belajar' => $sent['learning'], 'tugas_akhir' => $sent['assignment'], 'gagal' => $failed, 'sisa' => $remaining, 'batas' => $limit]);
    }

    // ------------------------------------------------------------------ Dry-run

    private function reportDryRun(array $learning, array $assignment, array $ordered, int $limit): void
    {
        $plan = array_slice($ordered, 0, $limit);
        $planned = ['learning' => 0, 'assignment' => 0];
        foreach ($plan as $candidate) {
            $planned[$candidate['kind']]++;
        }

        $this->line("Batas per eksekusi (--limit): {$limit}");
        foreach ([['Pengingat belajar    ', 'learning', $learning], ['Pengingat tugas akhir', 'assignment', $assignment]] as [$label, $kind, $list]) {
            // Satu peserta di dua kursus = dua pengingat: contoh ID dan jumlah peserta dihitung unik.
            $userIds = array_values(array_unique(array_map(fn ($c) => $c['user']->id, $list)));
            $this->line("{$label} : memenuhi syarat ".count($list).' ('.count($userIds).' peserta unik), dikirim pada eksekusi ini '.$planned[$kind]);
            $this->line('  contoh ID peserta  : '.($userIds === [] ? '-' : implode(', ', array_slice($userIds, 0, 5))));
        }

        $eligible = count($ordered);
        $this->info("Total memenuhi syarat {$eligible}, dikirim pada eksekusi ini ".count($plan).', sisa '.max(0, $eligible - count($plan)).' (hari-hari berikutnya).');
        $this->line('Perkiraan job antrean         : '.(count($plan) * self::JOBS_PER_REMINDER).' (2 per pengingat: kanal mail + database)');
    }

    // ------------------------------------------------------------------ Pengumpulan penerima

    /**
     * Pengingat belajar untuk siswa yang tidak aktif. Dioptimasi: pre-load semua data untuk menghindari N+1 query.
     *
     * @return list<array<string, mixed>> kandidat (sudah tersaring dan terurut)
     */
    private function learningCandidates(int $frequencyDays, bool $remember): array
    {
        $inactiveDays = (int) NotificationSetting::getValue('reminder_inactive_days', 3, $remember);

        // Ambil semua enrollment aktif + eager load relasi. Hanya `user` dan `course`: view email tidak memakai
        // `course.lessons`, dan relasi yang termuat ikut diserialisasi ke job (worker memuat ulang seluruh isi lesson).
        $enrollments = Enrollment::where('status', 'active')
            ->with(['user', 'course'])
            ->orderBy('id')
            ->get();

        if ($enrollments->isEmpty()) {
            return [];
        }

        // ── Pre-load: Lesson IDs per course (via course_modules) ──
        $courseIds = $enrollments->pluck('course_id')->unique();
        $lessonIdsByCourse = DB::table('lessons')
            ->join('course_modules', 'lessons.module_id', '=', 'course_modules.id')
            ->whereIn('course_modules.course_id', $courseIds)
            ->select('course_modules.course_id', 'lessons.id')
            ->get()
            ->groupBy('course_id')
            ->map(fn ($lessons) => $lessons->pluck('id')->toArray());

        // ── Pre-load: Total lessons per course ──
        $totalLessonsByCourse = $lessonIdsByCourse->map(fn ($ids) => count($ids));

        // ── Pre-load: Completed lesson count per user+course ──
        $allLessonIds = $lessonIdsByCourse->flatten()->toArray();
        $completedCounts = [];
        $lastActivities = [];
        if (!empty($allLessonIds)) {
            $completedCounts = DB::table('lesson_progress')
                ->join('lessons', 'lesson_progress.lesson_id', '=', 'lessons.id')
                ->join('course_modules', 'lessons.module_id', '=', 'course_modules.id')
                ->where('lesson_progress.is_completed', true)
                ->whereIn('lesson_progress.lesson_id', $allLessonIds)
                ->select('lesson_progress.user_id', 'course_modules.course_id', DB::raw('COUNT(*) as completed'))
                ->groupBy('lesson_progress.user_id', 'course_modules.course_id')
                ->get()
                ->keyBy(fn ($row) => $row->user_id.'-'.$row->course_id)
                ->map(fn ($row) => $row->completed)
                ->toArray();

            // ── Pre-load: Last activity per user+course (via course_modules) ──
            $lastActivities = DB::table('lesson_progress')
                ->join('lessons', 'lesson_progress.lesson_id', '=', 'lessons.id')
                ->join('course_modules', 'lessons.module_id', '=', 'course_modules.id')
                ->whereIn('lesson_progress.lesson_id', $allLessonIds)
                ->select('lesson_progress.user_id', 'course_modules.course_id', DB::raw('MAX(lesson_progress.updated_at) as last_at'))
                ->groupBy('lesson_progress.user_id', 'course_modules.course_id')
                ->get()
                ->keyBy(fn ($row) => $row->user_id.'-'.$row->course_id)
                ->map(fn ($row) => $row->last_at ? Carbon::parse($row->last_at) : null)
                ->toArray();
        }

        $lastReminded = $this->lastReminders(LearningReminderNotification::class, $enrollments->pluck('user_id')->unique());
        $cutoff = now()->subDays($frequencyDays)->getTimestamp();

        $candidates = [];
        foreach ($enrollments as $enrollment) {
            $user = $enrollment->user;
            $course = $enrollment->course;

            if (!$user || !$course) {
                continue;
            }

            $key = $user->id.'-'.$course->id;
            $totalLessons = $totalLessonsByCourse[$course->id] ?? 0;
            $completedLessons = $completedCounts[$key] ?? 0;

            // Skip jika sudah selesai semua
            if ($totalLessons > 0 && $completedLessons >= $totalLessons) {
                continue;
            }

            // Cek aktivitas terakhir
            $lastAt = $lastActivities[$key] ?? null;
            $idleDays = $lastAt ? $lastAt->diffInDays(now()) : $enrollment->created_at->diffInDays(now());
            if ($idleDays < $inactiveDays) {
                continue;
            }

            // Sudah diingatkan dalam jendela frekuensi? Cocokkan lewat url yang SAMA dengan yang ditulis notifikasi.
            $reminderKey = $user->id.':'.LearningReminderNotification::urlFor($course);
            $last = $lastReminded[$reminderKey] ?? null;
            if ($last !== null && $last >= $cutoff) {
                continue;
            }
            $marker = "reminders.sent.learning.{$user->id}.{$course->id}";
            if (Cache::has($marker)) {
                continue;
            }

            $candidates[] = [
                'kind' => 'learning',
                'user' => $user,
                'course' => $course,
                'enrollment_id' => $enrollment->id,
                'last_reminded' => $last ?? 0,
                'marker' => $marker,
                'notification' => fn () => new LearningReminderNotification($enrollment, $completedLessons, $totalLessons),
            ];
        }

        return $this->sortCandidates($candidates);
    }

    /**
     * Pengingat tugas akhir untuk siswa yang belum submit atau perlu revisi. Dioptimasi: pre-load submissions
     * dan riwayat pengingat.
     *
     * @return list<array<string, mixed>> kandidat (sudah tersaring dan terurut)
     */
    private function assignmentCandidates(int $frequencyDays): array
    {
        // Ambil kursus yang memiliki submission_enabled
        $courses = Course::where('submission_enabled', true)->get();
        if ($courses->isEmpty()) {
            return [];
        }

        $courseIds = $courses->pluck('id');

        // Ambil semua enrollment aktif di kursus-kursus ini sekaligus
        $enrollments = Enrollment::whereIn('course_id', $courseIds)
            ->where('status', 'active')
            ->with('user')
            ->orderBy('id')
            ->get();

        if ($enrollments->isEmpty()) {
            return [];
        }

        // ── Pre-load: Semua submissions untuk kursus+user yang relevan ──
        $userIds = $enrollments->pluck('user_id')->unique();
        $submissions = Submission::whereIn('course_id', $courseIds)
            ->whereIn('user_id', $userIds)
            ->get()
            ->keyBy(fn ($s) => $s->user_id.'-'.$s->course_id);

        $lastReminded = $this->lastReminders(AssignmentReminderNotification::class, $userIds);
        $cutoff = now()->subDays($frequencyDays)->getTimestamp();
        $coursesById = $courses->keyBy('id');

        $candidates = [];
        foreach ($enrollments as $enrollment) {
            $user = $enrollment->user;
            if (!$user) {
                continue;
            }

            $course = $coursesById[$enrollment->course_id] ?? null;
            if (!$course) {
                continue;
            }

            // Cek deadline (ini tetap per user karena tergantung enrollment date)
            $deadline = $course->getUserSubmissionDeadline($user->id);

            // Skip jika deadline sudah lewat
            if ($deadline && now()->isAfter($deadline)) {
                continue;
            }

            // Cek apakah sudah punya submission (dari pre-loaded data)
            $submission = $submissions[$user->id.'-'.$course->id] ?? null;

            $hasSubmission = false;
            if (!$submission) {
                // belum mengumpulkan: diingatkan
            } elseif ($submission->status === 'revision') {
                $hasSubmission = true;
            } else {
                continue;
            }

            $reminderKey = $user->id.':'.AssignmentReminderNotification::urlFor($course);
            $last = $lastReminded[$reminderKey] ?? null;
            if ($last !== null && $last >= $cutoff) {
                continue;
            }
            $marker = "reminders.sent.assignment.{$user->id}.{$course->id}";
            if (Cache::has($marker)) {
                continue;
            }

            $candidates[] = [
                'kind' => 'assignment',
                'user' => $user,
                'course' => $course,
                'enrollment_id' => $enrollment->id,
                'last_reminded' => $last ?? 0,
                'marker' => $marker,
                'notification' => fn () => new AssignmentReminderNotification($course, $deadline, $hasSubmission),
            ];
        }

        return $this->sortCandidates($candidates);
    }

    /**
     * Waktu pengingat terakhir per "userId:url" (timestamp), dari seluruh riwayat tabel notifications.
     *
     * @return array<string, int>
     */
    private function lastReminders(string $type, $userIds): array
    {
        $last = [];
        foreach ($userIds->chunk(1000) as $chunk) {
            $rows = DB::table('notifications')
                ->where('type', $type)
                ->where('notifiable_type', User::class)
                ->whereIn('notifiable_id', $chunk->all())
                ->select('notifiable_id', 'data', 'created_at')
                ->get();

            foreach ($rows as $row) {
                $url = (json_decode($row->data, true)['url'] ?? '');
                $key = $row->notifiable_id.':'.$url;
                $at = $row->created_at ? Carbon::parse($row->created_at)->getTimestamp() : 0;
                $last[$key] = max($last[$key] ?? 0, $at);
            }
        }

        return $last;
    }

    /**
     * Urutan deterministik: yang belum pernah diingatkan lebih dulu, lalu yang pengingat terakhirnya paling lama,
     * lalu id enrollment. Dengan batas harian, urutan murni berdasarkan id akan terus mengingatkan peserta yang sama
     * tiap siklus frekuensi dan membuat peserta di belakang antrean tidak pernah kebagian.
     */
    private function sortCandidates(array $candidates): array
    {
        usort($candidates, fn ($a, $b) => [$a['last_reminded'], $a['enrollment_id']] <=> [$b['last_reminded'], $b['enrollment_id']]);

        return $candidates;
    }

    /** @return list<array<string, mixed>> */
    private function interleave(array $a, array $b): array
    {
        $out = [];
        for ($i = 0, $n = max(count($a), count($b)); $i < $n; $i++) {
            if (isset($a[$i])) {
                $out[] = $a[$i];
            }
            if (isset($b[$i])) {
                $out[] = $b[$i];
            }
        }

        return $out;
    }
}
