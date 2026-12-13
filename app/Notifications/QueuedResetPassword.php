<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Password;

/**
 * SATU-SATUNYA email tautan atur/reset password (berbahasa Indonesia), dipakai dua jalur:
 *  - web: "Lupa password" (PasswordResetLinkController -> User::sendPasswordResetNotification), dikirim langsung
 *    (notifyNow) supaya tidak menunggu worker cron yang hanya memproses 1 job per menit;
 *  - API server-to-server (EnrollmentApiController), dua cara kirim (config services.api_reset_mail.mode):
 *      - after_response: notifyNow() setelah respons API terkirim (tanpa worker).
 *      - queue: diantrekan karena kelas ini ShouldQueue; butuh `queue:work` berjalan.
 *
 * Kelas ini tetap turunan ResetPassword bawaan Laravel: pembuatan tautan (route('password.reset', ...)) dan
 * token dipakai ulang; yang diganti hanya isi pesan.
 *
 * Catatan: tautan memakai config('app.url') bila dikirim dari worker (CLI), jadi APP_URL produksi harus
 * https://<domain-lms>.
 */
class QueuedResetPassword extends ResetPassword implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    /**
     * Isi email. Subjek, tombol, dan penutup sengaja ditulis langsung (bukan lewat berkas lang) seperti kelas
     * notifikasi lain di folder ini. Masa berlaku dibaca dari config supaya selalu sama dengan yang dipakai broker.
     * Tautan dari resetUrl() bawaan: url(route('password.reset', ['token', 'email'], false)).
     *
     * @param  mixed  $notifiable
     */
    public function toMail($notifiable): MailMessage
    {
        $name = trim((string) ($notifiable->name ?? ''));
        $expire = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject('Atur Ulang Kata Sandi — LMS Trilogika')
            ->greeting($name !== '' ? "Halo, {$name}!" : 'Halo!')
            ->line('Kami menerima permintaan untuk mengatur ulang kata sandi akun Anda di LMS Trilogika. Klik tombol di bawah ini untuk membuat kata sandi yang baru.')
            ->action('Atur Ulang Kata Sandi', $this->resetUrl($notifiable))
            ->line("Tautan ini berlaku selama {$expire} menit. Setelah itu, Anda perlu meminta tautan yang baru.")
            ->line('Jika Anda tidak merasa meminta pengaturan ulang kata sandi, abaikan saja email ini. Kata sandi Anda tidak akan berubah.')
            ->salutation('Salam, Tim Trilogika Edutama');
    }

    /**
     * Dicek saat email benar-benar akan dikirim (bukan saat diantrekan): token yang sudah diganti oleh permintaan
     * reset berikutnya, atau sudah kedaluwarsa karena job menumpuk, tidak dikirim sebagai tautan mati.
     */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return Password::tokenExists($notifiable, $this->token);
    }
}
