<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Paket E (E1, 2.4): email tautan masuk. SENGAJA bukan ShouldQueue: dikirim langsung (Mail::send sinkron). Worker produksi
 * hanya memproses 1 job per menit, jadi tautan berlaku 15 menit yang lewat antrean bisa kedaluwarsa sebelum terkirim.
 */
class LoginLinkMail extends Mailable
{
    public function __construct(public User $user, public string $url, public int $minutes) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Tautan masuk LMS Trilogika (berlaku {$this->minutes} menit)");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.login-link', with: [
            'name' => trim((string) preg_replace('/\s+/u', ' ', (string) $this->user->name)),
            'url' => $this->url,
            'minutes' => $this->minutes,
        ]);
    }
}
