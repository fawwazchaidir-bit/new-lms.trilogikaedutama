<?php

namespace App\Notifications;

use App\Models\InhouseRequest;
use App\Services\InhouseRequestService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

/**
 * Paket E (E8): email ke tim sales untuk satu permintaan penawaran In-House. Lewat ANTREAN (bukan email waktu-kritis); pengunjung
 * tidak menunggunya. Balasan (reply-to) langsung ke pengirim permintaan.
 */
class InhouseRequestNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Antrean sendiri (audit E8-1): form publik tidak boleh bisa menunda email transaksi pembeli (invoice, pendaftaran, sertifikat, atur
     * kata sandi) yang memakai antrean `default`. Worker produksi memproses 1 job per menit, jadi banjir permintaan di antrean yang sama
     * akan mengantre di depan email pembeli. Crontab diubah menjadi `--queue=default,sales` (default didahulukan) saat rilis.
     */
    public const QUEUE = 'sales';

    public function __construct(protected InhouseRequest $request)
    {
        $this->onQueue(self::QUEUE);
    }

    /**
     * Job antrean gagal PERMANEN: lepas penanda supaya admin bisa mengirim ulang. Isi email dan alamat tidak dicatat (pesan galat
     * SMTP sering memuat alamat penerima).
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('Email permintaan in-house gagal terkirim', [
            'inhouse_request_id' => $this->request->getKey(),
            'exception' => get_class($exception),
        ]);

        InhouseRequestService::release($this->request->getKey());
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $request = $this->request->fresh() ?? $this->request;

        return (new MailMessage)
            ->subject('Permintaan penawaran in-house - '.mb_substr((string) $request->organization, 0, 60).' ('.(int) $request->participants.' peserta)')
            ->replyTo($request->email, mb_substr(str_replace(["\r", "\n"], ' ', (string) $request->name), 0, 100))
            ->view('emails.inhouse-request', ['inhouseRequest' => $request]);
    }
}
