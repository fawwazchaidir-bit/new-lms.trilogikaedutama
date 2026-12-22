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
     * Akun yang baru dibuat web utama lewat API enroll: email ini satu-satunya cara pembeli baru mengatur kata
     * sandi, jadi tidak boleh berbunyi "Anda meminta atur ulang ... abaikan saja". Properti (bukan promosi
     * konstruktor) supaya job lama di tabel jobs, yang diserialisasi tanpanya, tetap bisa dirender (nilai false).
     */
    public bool $newAccount = false;

    public function __construct($token, bool $newAccount = false)
    {
        parent::__construct($token);

        $this->newAccount = $newAccount;
    }

    /**
     * Isi email: view buatan sendiri (emails.reset-password, rangka yang sama dengan email lain), BUKAN email markdown
     * bawaan Laravel. Alasannya keamanan dan bahasa: nama pengguna bebas diisi siapa pun saat daftar, dan lewat
     * markdown tautan/gambar di dalam nama ikut dirender di email resmi LMS; teks tetap Indonesia walau terjemahan
     * framework berubah. Masa berlaku dibaca dari config supaya selalu sama dengan yang dipakai broker. Tautan dari
     * resetUrl() bawaan: url(route('password.reset', ['token', 'email'], false)).
     *
     * @param  mixed  $notifiable
     */
    public function toMail($notifiable): MailMessage
    {
        $url = $this->resetUrl($notifiable);
        $actionText = $this->newAccount ? 'Atur Kata Sandi' : 'Atur Ulang Kata Sandi';

        return (new MailMessage)
            ->subject($this->newAccount ? 'Atur Kata Sandi Akun Baru — LMS Trilogika' : 'Atur Ulang Kata Sandi — LMS Trilogika')
            ->action($actionText, $url)
            ->view('emails.reset-password', [
                'name' => trim((string) preg_replace('/\s+/u', ' ', (string) ($notifiable->name ?? ''))),
                'url' => $url,
                'expire' => config('auth.passwords.'.config('auth.defaults.passwords').'.expire'),
                'newAccount' => $this->newAccount,
            ]);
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
