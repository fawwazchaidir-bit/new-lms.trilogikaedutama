<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LearningReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    protected $enrollment;
    protected $completedLessons;
    protected $totalLessons;

    public function __construct($enrollment, $completedLessons, $totalLessons)
    {
        $this->enrollment = $enrollment;
        $this->completedLessons = $completedLessons;
        $this->totalLessons = $totalLessons;
    }

    /**
     * Tautan yang tersimpan di kolom `data` tabel notifications. `notifications:send-reminders` memakai nilai yang
     * SAMA untuk mengenali pengingat yang sudah terkirim (jangan menulis ulang string ini di tempat lain).
     */
    public static function urlFor($course): string
    {
        return '/courses/' . $course->slug . '/learn';
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $course = $this->enrollment->course;
        $progress = $this->totalLessons > 0
            ? round(($this->completedLessons / $this->totalLessons) * 100)
            : 0;

        $lastActivity = $this->enrollment->updated_at->diffForHumans();

        return (new MailMessage)
            ->subject('Ayo Lanjutkan Belajar! 📚 - ' . $course->title)
            ->view('emails.learning-reminder', [
                'student' => $notifiable,
                'course' => $course,
                'progress' => $progress,
                'completedLessons' => $this->completedLessons,
                'totalLessons' => $this->totalLessons,
                'lastActivity' => $lastActivity,
            ]);
    }

    public function toArray(object $notifiable): array
    {
        $course = $this->enrollment->course;
        $progress = $this->totalLessons > 0
            ? round(($this->completedLessons / $this->totalLessons) * 100)
            : 0;

        return [
            'title' => '📚 Lanjutkan Belajar',
            'message' => $course->title . ' — Progress: ' . $progress . '%',
            'url' => self::urlFor($course),
            'type' => 'learning_reminder',
        ];
    }
}
