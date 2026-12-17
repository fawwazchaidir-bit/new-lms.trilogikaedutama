<?php

namespace App\Notifications;

use App\Models\Enrollment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Paket E (E17): pengingat 30 hari sebelum masa akses kelas habis. Lewat antrean (kanal mail + database), satu kali per
 * enrollment per masa akses (penandanya enrollments.expiry_reminded_for, dikelola `enrollments:remind-expiring`).
 *
 * Isi sengaja jujur: akses materi berakhir pada tanggal tertentu; nilai, progres, dan sertifikat tetap tersimpan, dan
 * perpanjangan lewat pembelian ulang menambah masa akses dari tanggal habisnya (tidak ada hari yang hilang).
 */
class ExpiringAccessReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(protected Enrollment $enrollment) {}

    /** Tautan di kolom `data` tabel notifications: halaman program kursus (tombol "Perpanjang Akses" ada di sana). */
    public static function urlFor($course): string
    {
        return '/courses/'.$course->slug;
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $course = $this->enrollment->course;

        return (new MailMessage)
            ->subject('Masa akses kelas Anda segera berakhir - '.$course->title)
            ->view('emails.expiring-access-reminder', [
                'student' => $notifiable,
                'course' => $course,
                'expiresAt' => $this->enrollment->expires_at->copy()->timezone('Asia/Jakarta'),
                'daysLeft' => max(0, (int) now()->startOfDay()->diffInDays($this->enrollment->expires_at->copy()->startOfDay(), false)),
                'renewUrl' => route('courses.show', $course->slug),
                'continueUrl' => route('classroom.show', $course->slug),
            ]);
    }

    public function toArray(object $notifiable): array
    {
        $course = $this->enrollment->course;

        return [
            'title' => '⏳ Masa Akses Segera Berakhir',
            'message' => $course->title.' — akses berakhir '.$this->enrollment->expires_at->copy()->timezone('Asia/Jakarta')->translatedFormat('d F Y'),
            'url' => self::urlFor($course),
            'type' => 'access_expiring',
        ];
    }
}
