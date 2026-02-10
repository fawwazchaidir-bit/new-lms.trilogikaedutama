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

        return (new MailMessage)
            ->subject('Ayo Lanjutkan Belajar! 📚 - ' . $course->title)
            ->greeting('Halo, ' . $notifiable->name . '! 👋')
            ->line('Kami perhatikan Anda belum membuka kursus **' . $course->title . '** akhir-akhir ini.')
            ->line('**Progress Anda saat ini: ' . $progress . '%** (' . $this->completedLessons . '/' . $this->totalLessons . ' lesson)')
            ->line('Jangan biarkan semangat belajar Anda padam! Luangkan waktu 15 menit hari ini untuk melanjutkan pelajaran berikutnya.')
            ->action('Lanjutkan Belajar', url('/classroom/' . $course->slug))
            ->line('Konsistensi adalah kunci menuju penguasaan. Semangat! 💪');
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
            'url' => '/classroom/' . $course->slug,
            'type' => 'learning_reminder',
        ];
    }
}
