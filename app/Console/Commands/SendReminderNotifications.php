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
     */
    private function sendLearningReminders()
    {
        $this->info('→ Mengecek siswa yang tidak aktif...');
        $sent = 0;

        // Ambil semua enrollment yang aktif
        $enrollments = Enrollment::where('status', 'active')
            ->with(['user', 'course.lessons'])
            ->get();

        foreach ($enrollments as $enrollment) {
            $user = $enrollment->user;
            $course = $enrollment->course;

            if (!$user || !$course) continue;

            // Hitung total dan selesai
            $totalLessons = $course->lessons()->count();
            $completedLessons = LessonProgress::where('user_id', $user->id)
                ->whereIn('lesson_id', $course->lessons()->pluck('lessons.id'))
                ->where('is_completed', true)
                ->count();

            // Skip jika sudah selesai semua
            if ($totalLessons > 0 && $completedLessons >= $totalLessons) continue;

            // Cek aktivitas terakhir (lesson progress terakhir)
            $lastActivity = LessonProgress::where('user_id', $user->id)
                ->whereIn('lesson_id', $course->lessons()->pluck('lessons.id'))
                ->latest('updated_at')
                ->first();

            $inactiveDays = (int) NotificationSetting::getValue('reminder_inactive_days', 3);

            if ($lastActivity) {
                $daysSinceLastActivity = $lastActivity->updated_at->diffInDays(now());
                if ($daysSinceLastActivity < $inactiveDays) continue;
            } else {
                // Tidak pernah membuka pelajaran, cek apakah enrollment > 3 hari
                $daysSinceEnrollment = $enrollment->created_at->diffInDays(now());
                if ($daysSinceEnrollment < $inactiveDays) continue;
            }

            // Cek apakah sudah pernah kirim reminder dalam X hari terakhir
            $frequencyDays = (int) NotificationSetting::getValue('reminder_frequency_days', 7);
            $recentReminder = $user->notifications()
                ->where('type', LearningReminderNotification::class)
                ->where('created_at', '>=', now()->subDays($frequencyDays))
                ->whereJsonContains('data->url', '/classroom/' . $course->slug)
                ->exists();

            if ($recentReminder) continue;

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
     */
    private function sendAssignmentReminders()
    {
        $this->info('→ Mengecek tugas akhir yang belum dikerjakan...');
        $sent = 0;

        // Ambil kursus yang memiliki submission_enabled
        $courses = Course::where('submission_enabled', true)->get();

        foreach ($courses as $course) {
            // Ambil semua student yang terdaftar di kursus ini
            $enrollments = Enrollment::where('course_id', $course->id)
                ->where('status', 'active')
                ->with('user')
                ->get();

            foreach ($enrollments as $enrollment) {
                $user = $enrollment->user;
                if (!$user) continue;

                // Cek deadline
                $deadline = $course->getUserSubmissionDeadline($user->id);

                // Skip jika deadline sudah lewat
                if ($deadline && now()->isAfter($deadline)) continue;

                // Cek apakah sudah punya submission
                $submission = Submission::where('user_id', $user->id)
                    ->where('course_id', $course->id)
                    ->first();

                $shouldRemind = false;
                $hasSubmission = false;

                if (!$submission) {
                    // Belum pernah submit sama sekali
                    $shouldRemind = true;
                } elseif ($submission->status === 'revision') {
                    // Butuh revisi
                    $shouldRemind = true;
                    $hasSubmission = true;
                }
                // Jika sudah graded/pending, tidak perlu reminder

                if (!$shouldRemind) continue;

                // Cek apakah sudah pernah kirim reminder dalam X hari terakhir
                $frequencyDays = (int) NotificationSetting::getValue('reminder_frequency_days', 7);
                $recentReminder = $user->notifications()
                    ->where('type', AssignmentReminderNotification::class)
                    ->where('created_at', '>=', now()->subDays($frequencyDays))
                    ->whereJsonContains('data->url', '/classroom/' . $course->slug)
                    ->exists();

                if ($recentReminder) continue;

                try {
                    $user->notify(new AssignmentReminderNotification($course, $deadline, $hasSubmission));
                    $sent++;
                    $this->line("  ✅ Reminder tugas dikirim ke {$user->name} untuk kursus: {$course->title}");
                } catch (\Exception $e) {
                    Log::error("Failed to send assignment reminder: {$e->getMessage()}");
                    $this->error("  ❌ Gagal kirim ke {$user->name}: {$e->getMessage()}");
                }
            }
        }

        $this->info("→ Total reminder tugas dikirim: {$sent}");
    }
}
