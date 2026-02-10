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
        return (new MailMessage)
                    ->subject('Selamat! Anda Telah Menyelesaikan Kursus ' . $this->course->title)
                    ->greeting('Selamat ' . $notifiable->name . '!')
                    ->line('Anda telah berhasil menyelesaikan kursus **' . $this->course->title . '**.')
                    ->line('Sertifikat kelulusan Anda sudah siap.')
                    ->action('Download Sertifikat', route('certificate.show', $this->certificate->uuid))
                    ->line('Teruslah belajar dan tingkatkan skill Anda!');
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
