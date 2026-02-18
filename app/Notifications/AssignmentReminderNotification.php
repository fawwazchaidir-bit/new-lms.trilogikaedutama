<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AssignmentReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    protected $course;
    protected $deadline;
    protected $hasSubmission;

    public function __construct($course, $deadline = null, $hasSubmission = false)
    {
        $this->course = $course;
        $this->deadline = $deadline;
        $this->hasSubmission = $hasSubmission;
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('⚠️ Pengingat Tugas Akhir - ' . $this->course->title)
            ->greeting('Halo, ' . $notifiable->name . '! 👋');

        if ($this->hasSubmission) {
            // Has submission but needs revision
            $mail->line('Tugas akhir Anda pada kursus **' . $this->course->title . '** memerlukan revisi.')
                 ->line('Segera perbaiki dan submit ulang agar bisa mendapatkan sertifikat.');
        } else {
            // No submission yet
            $mail->line('Anda belum mengumpulkan tugas akhir untuk kursus **' . $this->course->title . '**.')
                 ->line('Tugas akhir wajib diselesaikan untuk mendapatkan sertifikat kelulusan.');
        }

        if ($this->deadline) {
            $mail->line('⏰ **Deadline: ' . $this->deadline->format('d M Y, H:i') . ' WIB**');
        }

        if ($this->course->submission_instructions) {
            $mail->line('📋 **Instruksi:** ' . \Illuminate\Support\Str::limit($this->course->submission_instructions, 150));
        }

        $mail->action('Kerjakan Tugas Akhir', url('/classroom/' . $this->course->slug))
             ->line('Jangan sampai terlambat! Segera selesaikan tugas Anda. 🎯');

        return $mail;
    }

    public function toArray(object $notifiable): array
    {
        $message = $this->hasSubmission
            ? 'Tugas akhir perlu revisi'
            : 'Belum mengumpulkan tugas akhir';

        if ($this->deadline) {
            $message .= ' — Deadline: ' . $this->deadline->format('d M Y');
        }

        return [
            'title' => '⚠️ Pengingat Tugas Akhir',
            'message' => $this->course->title . ' — ' . $message,
            'url' => '/classroom/' . $this->course->slug,
            'type' => 'assignment_reminder',
        ];
    }
}
