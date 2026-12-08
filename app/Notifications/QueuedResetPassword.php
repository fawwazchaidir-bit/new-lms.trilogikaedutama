<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Email tautan atur/reset password yang diantrekan. Isi dan tampilan email sama dengan bawaan Laravel
 * (ResetPassword); bedanya hanya pengiriman SMTP tidak terjadi di dalam request.
 *
 * Catatan: tautan memakai config('app.url') saat dikirim dari worker (CLI), jadi APP_URL produksi harus
 * https://<domain-lms>.
 */
class QueuedResetPassword extends ResetPassword implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;
}
