<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PaymentInvoiceNotification extends Notification implements ShouldQueue
{
    use Queueable;

    protected $transaction;

    public function __construct($transaction)
    {
        $this->transaction = $transaction;
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $transaction = $this->transaction;
        $course = $transaction->course;

        return (new MailMessage)
            ->subject('Invoice Pembayaran - ' . $transaction->code)
            ->greeting('Halo, ' . $notifiable->name . '!')
            ->line('Terima kasih atas pembayaran Anda. Berikut adalah detail invoice:')
            ->line('---')
            ->line('**No. Invoice:** ' . $transaction->code)
            ->line('**Kursus:** ' . $course->title)
            ->line('**Jumlah:** Rp ' . number_format($transaction->amount, 0, ',', '.'))
            ->line('**Metode Pembayaran:** ' . ucfirst(str_replace('_', ' ', $transaction->payment_type ?? 'N/A')))
            ->line('**Status:** ✅ Lunas')
            ->line('**Tanggal:** ' . $transaction->updated_at->format('d M Y, H:i') . ' WIB')
            ->line('---')
            ->action('Mulai Belajar', url('/classroom/' . $course->slug))
            ->line('Selamat belajar dan semoga sukses!');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Pembayaran Berhasil',
            'message' => 'Invoice ' . $this->transaction->code . ' - Rp ' . number_format($this->transaction->amount, 0, ',', '.'),
            'url' => '/classroom/' . $this->transaction->course->slug,
            'type' => 'payment_invoice',
            'transaction_id' => $this->transaction->id,
        ];
    }
}
