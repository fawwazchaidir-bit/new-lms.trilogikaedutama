<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewEnrollmentNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public $enrollment;

    /**
     * Create a new notification instance.
     */
    public function __construct($enrollment)
    {
        $this->enrollment = $enrollment;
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
                    ->subject('Selamat Bergabung di Kelas ' . $this->enrollment->course->title)
                    ->greeting('Halo ' . $notifiable->name . '!')
                    ->line('Terima kasih telah mendaftar di kelas **' . $this->enrollment->course->title . '**.')
                    ->line('Anda sekarang dapat mengakses semua materi pelajaran dan mulai belajar.')
                    ->action('Mulai Belajar', route('classroom.show', $this->enrollment->course->slug))
                    ->line('Selamat belajar dan semoga sukses!');
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Pendaftaran Berhasil',
            'message' => 'Anda telah terdaftar di kelas ' . $this->enrollment->course->title,
            'url' => route('classroom.show', $this->enrollment->course->slug),
            'type' => 'enrollment'
        ];
    }
}
