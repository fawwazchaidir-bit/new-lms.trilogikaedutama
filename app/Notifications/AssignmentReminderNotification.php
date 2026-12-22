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

    /**
     * Tautan yang tersimpan di kolom `data` tabel notifications. `notifications:send-reminders` memakai nilai yang
     * SAMA untuk mengenali pengingat yang sudah terkirim (jangan menulis ulang string ini di tempat lain).
     */
    public static function urlFor($course): string
    {
        // Rute kelas yang sebenarnya (classroom.show = /courses/{slug}/learn), jalur relatif seperti yang disimpan di `data`.
        return route('classroom.show', $course->slug, false);
    }

    /**
     * Tautan lama `/classroom/{slug}` (rute itu tidak pernah ada; kini hanya dialihkan). Baris notifications yang dibuat
     * sebelum perbaikan masih memuatnya, jadi `notifications:send-reminders` harus mengenali keduanya agar pengingat yang
     * sudah terkirim tidak terkirim ulang tepat setelah rilis.
     */
    public static function legacyUrlFor($course): string
    {
        return '/classroom/' . $course->slug;
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $deadline = $this->deadline ?? now()->addDays(7);
        $daysLeft = max(0, now()->diffInDays($deadline, false));
        
        // Mock assignment object - adjust based on your actual implementation
        $assignment = (object) [
            'title' => 'Tugas Akhir',
            'description' => $this->course->submission_instructions ?? 'Selesaikan tugas akhir untuk mendapatkan sertifikat',
            'id' => null,
        ];

        return (new MailMessage)
            ->subject('⚠️ Pengingat Tugas Akhir - ' . $this->course->title)
            ->view('emails.assignment-reminder', [
                'student' => $notifiable,
                'course' => $this->course,
                'assignment' => $assignment,
                'deadline' => $deadline,
                'daysLeft' => (int) ceil($daysLeft),
                'points' => 100,
            ]);
    }

    public function toArray(object $notifiable): array
    {
        $message = $this->hasSubmission
            ? 'Tugas akhir perlu revisi'
            : 'Belum mengumpulkan tugas akhir';

        if ($this->deadline) {
            $message .= ' — Batas waktu: ' . $this->deadline->copy()->timezone('Asia/Jakarta')->translatedFormat('d M Y');
        }

        return [
            'title' => '⚠️ Pengingat Tugas Akhir',
            'message' => $this->course->title . ' — ' . $message,
            'url' => self::urlFor($this->course),
            'type' => 'assignment_reminder',
        ];
    }
}
