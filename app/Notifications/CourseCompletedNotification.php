<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CourseCompletedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public $course;
    public $certificate;

    /**
     * Create a new notification instance.
     */
    public function __construct($course, $certificate)
    {
        $this->course = $course;
        $this->certificate = $certificate;
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $totalLessons = $this->course->lessons()->count();
        $duration = $this->course->duration ?? 'N/A';

        return (new MailMessage)
            ->subject('Selamat! Anda Telah Menyelesaikan Kursus ' . $this->course->title)
            ->view('emails.course-completed', [
                'student' => $notifiable,
                'course' => $this->course,
                'certificate' => $this->certificate,
                'totalLessons' => $totalLessons,
                'duration' => $duration,
                'headerBadge' => '<p style="color: #ffffff; font-size: 11px; margin: 0 0 2px; text-transform: uppercase; letter-spacing: 1px;">Certificate</p><p style="color: #ffffff; font-size: 14px; font-weight: 700; margin: 0;">🏆 Ready</p>',
            ]);
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Kursus Selesai',
            'message' => 'Selamat! Anda lulus kursus ' . $this->course->title,
            'url' => route('certificate.show', $this->certificate->uuid),
            'type' => 'certificate'
        ];
    }
}
