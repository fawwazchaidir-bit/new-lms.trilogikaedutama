<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use App\Models\AlumniCode;
use App\Support\ProgramClaims;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email "Kursus selesai" dengan tautan sertifikat. Paket E (E13, keputusan pemilik 18 Des 2026): bila kursus punya potongan alumni, kode
 * ikut dikirim di sini (kode, persen, masa berlaku, tombol ke program BNSP di web utama). Alumni jarang membuka lagi halaman selesai,
 * tetapi email sertifikat pasti dibuka. Tidak bergantung saklar `alumni_codes_redeemable`.
 *
 * ShouldQueueAfterCommit: email diantrekan SESUDAH transaksi penerbitan sertifikat commit, tepat setelah kode alumni dibuat (juga
 * sesudah commit, lebih dulu terdaftar), jadi kode dijamin sudah ada saat email disusun.
 */
class CourseCompletedNotification extends Notification implements ShouldQueueAfterCommit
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
        $duration = $this->course->duration ?? '-';
        $alumni = $this->alumniBlock($notifiable);

        return (new MailMessage)
            ->subject('Selamat! Anda Telah Menyelesaikan Kursus ' . $this->course->title)
            ->view('emails.course-completed', [
                'student' => $notifiable,
                'course' => $this->course,
                'certificate' => $this->certificate,
                'totalLessons' => $totalLessons,
                'duration' => $duration,
                'alumni' => $alumni,
                'headerBadge' => '<p style="color: #ffffff; font-size: 11px; margin: 0 0 2px; text-transform: uppercase; letter-spacing: 1px;">Sertifikat</p><p style="color: #ffffff; font-size: 14px; font-weight: 700; margin: 0;">🏆 Siap</p>',
            ]);
    }

    /**
     * Bagian kode potongan alumni untuk email, atau null (kursus tanpa potongan, tidak ada kode, atau kode sudah dipakai/kedaluwarsa).
     * Hanya kode milik penerima ini sendiri.
     *
     * @return array{code: string, percent: int, valid_until: string, url: ?string}|null
     */
    protected function alumniBlock(object $notifiable): ?array
    {
        $userId = $notifiable->id ?? null;

        if (! $userId || ! $this->course?->id) {
            return null;
        }

        $code = AlumniCode::where('user_id', $userId)->where('course_id', $this->course->id)->first();

        if (! $code || $code->status() !== AlumniCode::STATUS_VALID) {
            return null;
        }

        return [
            'code' => $code->code,
            'percent' => $code->percent,
            'valid_until' => $code->expires_at->copy()->timezone('Asia/Jakarta')->translatedFormat('d F Y'),
            'url' => ProgramClaims::certificationUrl($this->course, 'email'),
        ];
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
