<?php

namespace App\Notifications;

use App\Models\LeadRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Paket E (E13): email ke tim sales untuk permintaan "Kabari saya" (jadwal batch berikutnya). Lewat antrean, satu kali per
 * permintaan. Isinya data yang diberikan peserta sendiri; semuanya di-escape di view.
 */
class BatchNotifyRequestNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(protected LeadRequest $lead) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $lead = $this->lead->loadMissing('course');
        $title = (string) ($lead->course?->title ?? 'kursus');

        return (new MailMessage)
            ->subject('Permintaan kabar jadwal batch - '.mb_substr($title, 0, 80))
            ->view('emails.batch-notify-request', ['lead' => $lead, 'courseTitle' => $title]);
    }
}
