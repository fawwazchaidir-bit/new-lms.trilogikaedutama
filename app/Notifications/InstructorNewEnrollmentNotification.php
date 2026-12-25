<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\AkunNonaktif;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InstructorNewEnrollmentNotification extends Notification implements ShouldQueue
{
    use Queueable;

    protected $student;
    protected $course;

    public function __construct($student, $course)
    {
        $this->student = $student;
        $this->course = $course;
    }

    public function via(object $notifiable): array
    {
        // L-13b (usulan N19): instruktur yang dinonaktifkan tidak lagi menerima pemberitahuan (kursusnya tetap tayang).
        if (AkunNonaktif::nonaktif($notifiable instanceof User ? $notifiable : null)) {
            return [];
        }

        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => '👤 Siswa Baru Terdaftar',
            'message' => $this->student->name . ' baru saja mendaftar di kursus ' . $this->course->title,
            'url' => '/admin/courses',
            'type' => 'instructor_new_enrollment',
        ];
    }
}
