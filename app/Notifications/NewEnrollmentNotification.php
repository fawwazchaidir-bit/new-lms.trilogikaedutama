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
     * L-8 email: kanal pengiriman. Bawaan TETAP dua kanal (email dan notifikasi dalam aplikasi), jadi semua pemakai lama tidak berubah.
     * hanyaKanal() membatasinya: ['database'] untuk transaksi yang email pembelinya diurus jalur kwitansi FMS (notifikasi dalam aplikasi
     * tetap dibuat), ['mail'] untuk email lama pengganti sesudah jalur kwitansi dilewati (notifikasi dalam aplikasi sudah dibuat saat lunas).
     *
     * @var array<int, string>
     */
    public array $kanal = ['mail', 'database'];

    /**
     * Create a new notification instance.
     */
    public function __construct($enrollment)
    {
        $this->enrollment = $enrollment;
    }

    /** L-8 email: batasi kanal pengiriman (lihat $kanal). Mengembalikan instans yang sama. */
    public function hanyaKanal(array $kanal): static
    {
        $this->kanal = array_values($kanal);

        return $this;
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->kanal;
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
                'accessLine' => self::accessLine($this->enrollment->expires_at, $course->renewableInLms()),
            ]);
    }

    /**
     * L-9: kalimat masa akses di email pendaftaran (instruksi resmi L-9 bagian 3.3; menggantikan "Akses selamanya ...", yang tidak
     * benar untuk pembeli LMS 365 hari maupun peserta web 730 hari). Tiga kalimat, semuanya jujur terhadap enrollment dan kursusnya:
     *
     *  - tanpa batas (`expires_at` kosong): "Akses ke semua materi kursus tanpa batas waktu.";
     *  - berbatas dan kursus dapat diperpanjang di LMS (Course::renewableInLms()): tanggal habis, WIB tanpa jam (pola yang sama
     *    dengan email pengingat, halaman kelas, dan dasbor), lalu "Perpanjangan tersedia di LMS menjelang masa akses berakhir.";
     *  - berbatas tetapi kursus TIDAK dapat diperpanjang di LMS (draf, gratis, tanpa lama akses): kalimat perpanjangan di atas tidak
     *    benar (tidak ada tombol, checkout dialihkan), jadi diganti "Hubungi admin untuk perpanjangan." (usulan L9-U10).
     *
     * `$this->enrollment` dimuat ulang dari basis data saat antrean dijalankan (SerializesModels), jadi tanggal di email selalu
     * sama dengan yang dilihat peserta di kelas pada saat email dibuat.
     */
    public static function accessLine(?CarbonInterface $expiresAt, bool $renewableInLms): string
    {
        if ($expiresAt === null) {
            return 'Akses ke semua materi kursus tanpa batas waktu.';
        }

        return 'Akses ke semua materi kursus sampai '.$expiresAt->copy()->timezone(Enrollment::REPORT_TIMEZONE)->translatedFormat('d F Y').'. '
            .($renewableInLms ? 'Perpanjangan tersedia di LMS menjelang masa akses berakhir.' : 'Hubungi admin untuk perpanjangan.');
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
