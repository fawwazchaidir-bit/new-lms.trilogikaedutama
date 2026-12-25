<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\AkunNonaktif;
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
        // L-13b (usulan N19): instruktur yang dinonaktifkan tidak lagi menerima pemberitahuan (kursusnya tetap tayang).
        if (AkunNonaktif::nonaktif($notifiable instanceof User ? $notifiable : null)) {
            return [];
        }

        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $hasAttachment = !empty($this->submission->file_path) || !empty($this->submission->file_name);

        return (new MailMessage)
            ->subject('📝 Tugas Baru Masuk - ' . $this->submission->course->title)
            ->view('emails.instructor-submission', [
                'instructor' => $notifiable,
                'submission' => $this->submission,
                'course' => $this->submission->course,
                'hasAttachment' => $hasAttachment,
            ]);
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
