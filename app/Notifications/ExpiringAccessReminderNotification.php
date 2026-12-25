<?php

namespace App\Notifications;

use App\Models\Enrollment;
use App\Support\AccessRenewal;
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
 *
 * L-9: tombol checkout hanya untuk kursus yang dapat diperpanjang di LMS (Course::renewableInLms()). Untuk kursus draf, gratis, atau
 * tanpa lama akses email tetap terkirim, tetapi berisi "Masa akses Anda berakhir {tanggal}. Hubungi admin untuk perpanjangan." dan tautan
 * WhatsApp admin (tanpa tombol bila ADMIN_WHATSAPP kosong). Syarat dihitung saat email dibangun (worker), bukan saat diantrekan.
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
        $renewable = $course->renewableInLms();

        return (new MailMessage)
            ->subject('Masa akses kelas Anda segera berakhir - '.$course->title)
            ->view('emails.expiring-access-reminder', [
                'student' => $notifiable,
                'course' => $course,
                'expiresAt' => $this->enrollment->expires_at->copy()->timezone('Asia/Jakarta'),
                // Hari tersisa menurut kalender WIB (pembaca di Indonesia), bukan UTC: akses yang habis 5 Jan WIB tidak boleh terhitung 4 hari.
                'daysLeft' => max(0, (int) now('Asia/Jakarta')->startOfDay()->diffInDays($this->enrollment->expires_at->copy()->timezone('Asia/Jakarta')->startOfDay(), false)),
                // E17 (keputusan pemilik 17 Des): perpanjangan sebelum habis diizinkan, jadi tautannya langsung ke checkout.
                // L-9: hanya untuk kursus yang dapat diperpanjang di LMS (Course::renewableInLms()); selain itu tidak ada tautan checkout.
                'renewUrl' => $renewable ? route('checkout.show', $course->slug) : null,
                'continueUrl' => route('classroom.show', $course->slug),
                // L-9: kursus yang tidak dapat diperpanjang di LMS: email tetap terkirim, tetapi berisi teks dan tautan admin (tersembunyi
                // bila ADMIN_WHATSAPP kosong), bukan tombol checkout. Dihitung hanya pada cabang itu.
                'renewable' => $renewable,
                'adminMessage' => $renewable ? null : AccessRenewal::adminMessage($this->enrollment->expires_at),
                'adminUrl' => $renewable ? null : AccessRenewal::adminUrl($course),
            ]);
    }

    public function toArray(object $notifiable): array
    {
        $course = $this->enrollment->course;

        return [
            'title' => '⏳ Masa Akses Segera Berakhir',
            'message' => $course->title.' — akses berakhir '.$this->enrollment->expires_at->copy()->timezone('Asia/Jakarta')->translatedFormat('d F Y'),
            'url' => $course->status === 'published' ? self::urlFor($course) : '/dashboard',
            'type' => 'access_expiring',
        ];
    }
}
