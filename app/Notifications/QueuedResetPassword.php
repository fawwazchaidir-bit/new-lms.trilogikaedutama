<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Password;

/**
 * Email tautan atur/reset password untuk API server-to-server. Isi dan tampilan email sama dengan bawaan Laravel
 * (ResetPassword). Dua cara kirim (config services.api_reset_mail.mode, lihat EnrollmentApiController):
 *  - after_response: notifyNow() setelah respons API terkirim (tanpa worker).
 *  - queue: diantrekan karena kelas ini ShouldQueue; butuh `queue:work` berjalan.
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
     * Dicek saat email benar-benar akan dikirim (bukan saat diantrekan): token yang sudah diganti oleh permintaan
     * reset berikutnya, atau sudah kedaluwarsa karena job menumpuk, tidak dikirim sebagai tautan mati.
     */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return Password::tokenExists($notifiable, $this->token);
    }
}
