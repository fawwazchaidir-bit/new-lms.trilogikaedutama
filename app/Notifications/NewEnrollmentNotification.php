<?php

namespace App\Notifications;

use App\Models\Enrollment;
use Carbon\CarbonInterface;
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
        $course = $this->enrollment->course;
        $totalLessons = $course->lessons()->count();

        return (new MailMessage)
            ->subject('Selamat Bergabung di Kelas ' . $course->title)
            ->view('emails.new-enrollment', [
                'student' => $notifiable,
                'course' => $course,
                'totalLessons' => $totalLessons,
                'accessLine' => self::accessLine($this->enrollment->expires_at),
            ]);
    }

    /**
     * L-9: kalimat masa akses di email pendaftaran. Peserta dari web utama kini bisa berbatas (WEB_ENROLL_ACCESS_DAYS = 730),
     * pembeli LMS berbatas menurut durasi kursus, dan admin boleh memberi tanggal; kalimat lama (akses tanpa batas waktu) hanya
     * benar untuk yang tanpa batas.
     *
     *  - berbatas: tanggal habisnya, WIB tanpa jam (pola yang sama dengan email pengingat, halaman kelas, dan dasbor);
     *  - tanpa batas (NULL): null, jadi view memakai kalimat lamanya (sengaja tidak diulang di sini supaya keluaran akses tanpa
     *    batas tetap sama persis dengan sebelum L-9).
     *
     * `$this->enrollment` dimuat ulang dari basis data saat antrean dijalankan (SerializesModels), jadi tanggal di email selalu
     * sama dengan yang dilihat peserta di kelas pada saat email dibuat.
     */
    public static function accessLine(?CarbonInterface $expiresAt): ?string
    {
        return $expiresAt === null
            ? null
            : 'Akses ke semua materi kursus sampai '.$expiresAt->copy()->timezone(Enrollment::REPORT_TIMEZONE)->translatedFormat('d F Y');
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
