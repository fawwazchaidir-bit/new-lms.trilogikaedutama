<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InstructorNewSubmissionNotification extends Notification implements ShouldQueue
{
    use Queueable;

    protected $submission;

    public function __construct($submission)
    {
        $this->submission = $submission;
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $student = $this->submission->user;
        $course = $this->submission->course;

        $mail = (new MailMessage)
            ->subject('📝 Tugas Baru Masuk - ' . $course->title)
            ->greeting('Halo, ' . $notifiable->name . '!')
            ->line('Ada tugas akhir baru yang perlu direview:')
            ->line('**Siswa:** ' . $student->name)
            ->line('**Kursus:** ' . $course->title)
            ->line('**File:** ' . $this->submission->file_name)
            ->line('**Waktu Submit:** ' . $this->submission->updated_at->format('d M Y, H:i') . ' WIB');

        if ($this->submission->is_late) {
            $mail->line('⚠️ **Catatan:** Tugas ini dikumpulkan terlambat.');
        }

        if ($this->submission->notes) {
            $mail->line('**Catatan Siswa:** ' . $this->submission->notes);
        }

        $mail->action('Review Tugas', url('/admin/courses/' . $course->id . '/submissions'))
             ->line('Segera review agar siswa dapat melanjutkan proses kelulusan.');

        return $mail;
    }

    public function toArray(object $notifiable): array
    {
        $student = $this->submission->user;
        $course = $this->submission->course;

        return [
            'title' => '📝 Tugas Baru Masuk',
            'message' => $student->name . ' mengumpulkan tugas di kursus ' . $course->title,
            'url' => '/admin/courses/' . $course->id . '/submissions',
            'type' => 'instructor_new_submission',
        ];
    }
}
