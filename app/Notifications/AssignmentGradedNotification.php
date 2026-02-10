<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AssignmentGradedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public $submission;

    /**
     * Create a new notification instance.
     */
    public function __construct($submission)
    {
        $this->submission = $submission;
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
                    ->subject('Nilai Tugas: ' . $this->submission->lesson->title)
                    ->greeting('Halo ' . $notifiable->name . ',')
                    ->line('Tugas Anda pada pelajaran **' . $this->submission->lesson->title . '** telah dinilai.')
                    ->line('Nilai Anda: **' . $this->submission->grade . '**')
                    ->line('Feedback: ' . ($this->submission->feedback ?? '-'))
                    ->action('Lihat Detail', route('classroom.show', [$this->submission->course->slug, $this->submission->lesson->id]));
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Tugas Dinilai',
            'message' => 'Tugas ' . $this->submission->lesson->title . ' telah dinilai: ' . $this->submission->grade,
            'url' => route('classroom.show', [$this->submission->course->slug, $this->submission->lesson->id]),
            'type' => 'grade'
        ];
    }
}
