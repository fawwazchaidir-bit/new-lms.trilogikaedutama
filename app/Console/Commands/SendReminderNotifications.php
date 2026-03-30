<?php

namespace App\Console\Commands;

use App\Models\Enrollment;
use App\Models\LessonProgress;
use App\Models\Course;
use App\Models\Submission;
use App\Models\NotificationSetting;
use App\Notifications\LearningReminderNotification;
use App\Notifications\AssignmentReminderNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SendReminderNotifications extends Command
{
    protected $signature = 'notifications:send-reminders';
    protected $description = 'Kirim notifikasi pengingat untuk siswa yang tidak aktif dan tugas akhir yang belum dikerjakan';

    public function handle()
    {
        $this->info('Memulai pengiriman notifikasi pengingat...');

        // Cek master toggle dari settings
        if (!NotificationSetting::isEnabled('reminder_enabled')) {
            $this->info('⏸️ Reminder dinonaktifkan dari panel admin. Skipping...');
            return;
        }

        if (NotificationSetting::isEnabled('notif_learning_reminder')) {
            $this->sendLearningReminders();
        } else {
            $this->info('⏸️ Reminder belajar dinonaktifkan.');
        }

        if (NotificationSetting::isEnabled('notif_assignment_reminder')) {
            $this->sendAssignmentReminders();
        } else {
            $this->info('⏸️ Reminder tugas akhir dinonaktifkan.');
        }

        $this->info('Selesai!');
    }

    /**
     * Kirim pengingat belajar untuk siswa yang tidak aktif selama 3+ hari
     * Dioptimasi: pre-load semua data untuk menghindari N+1 query
     */
    private function sendLearningReminders()
    {
        $this->info('→ Mengecek siswa yang tidak aktif...');
        $sent = 0;

        // Cache settings sekali saja, tidak perlu query berulang
        $inactiveDays = (int) NotificationSetting::getValue('reminder_inactive_days', 3);
        $frequencyDays = (int) NotificationSetting::getValue('reminder_frequency_days', 7);
        $cutoffDate = now()->subDays($frequencyDays);

        // Ambil semua enrollment aktif + eager load relasi
        $enrollments = Enrollment::where('status', 'active')
            ->with(['user', 'course.lessons'])
            ->get();

        if ($enrollments->isEmpty()) {
            $this->info('→ Tidak ada enrollment aktif.');
            return;
        }

        // ── Pre-load: Lesson IDs per course (via course_modules) ──
        $courseIds = $enrollments->pluck('course_id')->unique();
        $lessonIdsByCourse = DB::table('lessons')
            ->join('course_modules', 'lessons.module_id', '=', 'course_modules.id')
            ->whereIn('course_modules.course_id', $courseIds)
            ->select('course_modules.course_id', 'lessons.id')
            ->get()
            ->groupBy('course_id')
            ->map(fn($lessons) => $lessons->pluck('id')->toArray());

        // ── Pre-load: Total lessons per course ──
        $totalLessonsByCourse = $lessonIdsByCourse->map(fn($ids) => count($ids));

        // ── Pre-load: Completed lesson count per user+course ──
        $allLessonIds = $lessonIdsByCourse->flatten()->toArray();
        $completedCounts = [];
        if (!empty($allLessonIds)) {
            $completedCounts = DB::table('lesson_progress')
                ->join('lessons', 'lesson_progress.lesson_id', '=', 'lessons.id')
                ->join('course_modules', 'lessons.module_id', '=', 'course_modules.id')
                ->where('lesson_progress.is_completed', true)
                ->whereIn('lesson_progress.lesson_id', $allLessonIds)
                ->select('lesson_progress.user_id', 'course_modules.course_id', DB::raw('COUNT(*) as completed'))
                ->groupBy('lesson_progress.user_id', 'course_modules.course_id')
                ->get()
                ->keyBy(fn($row) => $row->user_id . '-' . $row->course_id)
                ->map(fn($row) => $row->completed)
                ->toArray();
        }

        // ── Pre-load: Last activity per user+course (via course_modules) ──
        $lastActivities = [];
        if (!empty($allLessonIds)) {
            $lastActivities = DB::table('lesson_progress')
                ->join('lessons', 'lesson_progress.lesson_id', '=', 'lessons.id')
                ->join('course_modules', 'lessons.module_id', '=', 'course_modules.id')
                ->whereIn('lesson_progress.lesson_id', $allLessonIds)
                ->select('lesson_progress.user_id', 'course_modules.course_id', DB::raw('MAX(lesson_progress.updated_at) as last_at'))
                ->groupBy('lesson_progress.user_id', 'course_modules.course_id')
                ->get()
                ->keyBy(fn($row) => $row->user_id . '-' . $row->course_id)
                ->map(fn($row) => $row->last_at ? \Carbon\Carbon::parse($row->last_at) : null)
                ->toArray();
        }

        // ── Pre-load: Recent learning reminders ──
        $userIds = $enrollments->pluck('user_id')->unique();
        $recentReminderKeys = DB::table('notifications')
            ->where('type', LearningReminderNotification::class)
            ->where('created_at', '>=', $cutoffDate)
            ->whereIn('notifiable_id', $userIds)
            ->where('notifiable_type', \App\Models\User::class)
            ->select('notifiable_id', 'data')
            ->get()
            ->map(function ($n) {
                $data = json_decode($n->data, true);
                $url = $data['url'] ?? '';
                return $n->notifiable_id . ':' . $url;
            })
            ->flip()
            ->toArray();

        // ── Loop: Hanya logic, tanpa query tambahan ──
        foreach ($enrollments as $enrollment) {
            $user = $enrollment->user;
            $course = $enrollment->course;

            if (!$user || !$course) continue;

            $key = $user->id . '-' . $course->id;
            $totalLessons = $totalLessonsByCourse[$course->id] ?? 0;
            $completedLessons = $completedCounts[$key] ?? 0;

            // Skip jika sudah selesai semua
            if ($totalLessons > 0 && $completedLessons >= $totalLessons) continue;

            // Cek aktivitas terakhir
            $lastAt = $lastActivities[$key] ?? null;

            if ($lastAt) {
                $daysSinceLastActivity = $lastAt->diffInDays(now());
                if ($daysSinceLastActivity < $inactiveDays) continue;
            } else {
                $daysSinceEnrollment = $enrollment->created_at->diffInDays(now());
                if ($daysSinceEnrollment < $inactiveDays) continue;
            }

            // Cek apakah sudah pernah kirim reminder dalam X hari terakhir
            $reminderKey = $user->id . ':/classroom/' . $course->slug;
            if (isset($recentReminderKeys[$reminderKey])) continue;

            try {
                $user->notify(new LearningReminderNotification($enrollment, $completedLessons, $totalLessons));
                $sent++;
                $this->line("  ✅ Reminder belajar dikirim ke {$user->name} untuk kursus: {$course->title}");
            } catch (\Exception $e) {
                Log::error("Failed to send learning reminder: {$e->getMessage()}");
                $this->error("  ❌ Gagal kirim ke {$user->name}: {$e->getMessage()}");
            }
        }

        $this->info("→ Total reminder belajar dikirim: {$sent}");
    }

    /**
     * Kirim pengingat tugas akhir untuk siswa yang belum submit atau perlu revisi
     * Dioptimasi: pre-load submissions dan recent reminders
     */
    private function sendAssignmentReminders()
    {
        $this->info('→ Mengecek tugas akhir yang belum dikerjakan...');
        $sent = 0;

        // Cache settings sekali
        $frequencyDays = (int) NotificationSetting::getValue('reminder_frequency_days', 7);
        $cutoffDate = now()->subDays($frequencyDays);

        // Ambil kursus yang memiliki submission_enabled
        $courses = Course::where('submission_enabled', true)->get();

        if ($courses->isEmpty()) {
            $this->info('→ Tidak ada kursus dengan submission.');
            return;
        }

        $courseIds = $courses->pluck('id');

        // Ambil semua enrollment aktif di kursus-kursus ini sekaligus
        $enrollments = Enrollment::whereIn('course_id', $courseIds)
            ->where('status', 'active')
            ->with('user')
            ->get();

        if ($enrollments->isEmpty()) {
            $this->info('→ Tidak ada enrollment aktif.');
            return;
        }

        // ── Pre-load: Semua submissions untuk kursus+user yang relevan ──
        $userIds = $enrollments->pluck('user_id')->unique();
        $submissions = Submission::whereIn('course_id', $courseIds)
            ->whereIn('user_id', $userIds)
            ->get()
            ->keyBy(fn($s) => $s->user_id . '-' . $s->course_id);

        // ── Pre-load: Recent assignment reminders ──
        $recentReminderKeys = DB::table('notifications')
            ->where('type', AssignmentReminderNotification::class)
            ->where('created_at', '>=', $cutoffDate)
            ->whereIn('notifiable_id', $userIds)
            ->where('notifiable_type', \App\Models\User::class)
            ->select('notifiable_id', 'data')
            ->get()
            ->map(function ($n) {
                $data = json_decode($n->data, true);
                $url = $data['url'] ?? '';
                return $n->notifiable_id . ':' . $url;
            })
            ->flip()
            ->toArray();

        // ── Index courses by id ──
        $coursesById = $courses->keyBy('id');

        // ── Loop ──
        foreach ($enrollments as $enrollment) {
            $user = $enrollment->user;
            if (!$user) continue;

            $course = $coursesById[$enrollment->course_id] ?? null;
            if (!$course) continue;

            // Cek deadline (ini tetap per user karena tergantung enrollment date)
            $deadline = $course->getUserSubmissionDeadline($user->id);

            // Skip jika deadline sudah lewat
            if ($deadline && now()->isAfter($deadline)) continue;

            // Cek apakah sudah punya submission (dari pre-loaded data)
            $key = $user->id . '-' . $course->id;
            $submission = $submissions[$key] ?? null;

            $shouldRemind = false;
            $hasSubmission = false;

            if (!$submission) {
                $shouldRemind = true;
            } elseif ($submission->status === 'revision') {
                $shouldRemind = true;
                $hasSubmission = true;
            }

            if (!$shouldRemind) continue;

            // Cek apakah sudah pernah kirim reminder dalam X hari terakhir
            $reminderKey = $user->id . ':/classroom/' . $course->slug;
            if (isset($recentReminderKeys[$reminderKey])) continue;

            try {
                $user->notify(new AssignmentReminderNotification($course, $deadline, $hasSubmission));
                $sent++;
                $this->line("  ✅ Reminder tugas dikirim ke {$user->name} untuk kursus: {$course->title}");
            } catch (\Exception $e) {
                Log::error("Failed to send assignment reminder: {$e->getMessage()}");
                $this->error("  ❌ Gagal kirim ke {$user->name}: {$e->getMessage()}");
            }
        }

        $this->info("→ Total reminder tugas dikirim: {$sent}");
    }
}
