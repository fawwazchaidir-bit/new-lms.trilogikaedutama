<?php

namespace App\Notifications;

use App\Models\Transaction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AbandonedCheckoutReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    private ?Transaction $transaction = null;

    public function __construct(public int $transactionId, public int $afterHours) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        $this->transaction = Transaction::with(['course', 'bundle'])->find($this->transactionId);
        $transaction = $this->transaction;

        return $transaction
            && (int) $transaction->user_id === (int) $notifiable->getKey()
            && filled($notifiable->email)
            && $transaction->status === 'pending'
            && $transaction->paid_at === null
            && $transaction->needs_review_at === null
            && ($transaction->getAttributes()['payment_channel'] ?? null) !== 'corporate_invoice'
            && ($transaction->bundle_id !== null ? $transaction->bundle?->is_active : $transaction->course?->status === 'published')
            && ($this->afterHours === 24 || $transaction->created_at->greaterThan(now()->subDay()));
    }

    public function toMail(object $notifiable): MailMessage
    {
        $transaction = $this->transaction ?? Transaction::with(['course', 'bundle'])->findOrFail($this->transactionId);
        $title = $transaction->bundle?->title ?? $transaction->course->title;

        $checkoutUrl = match (true) {
            $this->afterHours === 1 => route('payment.show', $transaction->code),
            $transaction->bundle_id !== null => route('checkout.bundle', $transaction->bundle->slug),
            default => route('checkout.show', $transaction->course->slug),
        };

        return (new MailMessage)
            ->subject('Pengingat pembayaran untuk '.$title)
            ->greeting('Halo '.$notifiable->name.',')
            ->line('Pembayaran untuk '.$title.' belum selesai. Jika masih ingin mengikuti kelas, silakan lanjutkan checkout.')
            ->action('Lanjutkan Checkout', $checkoutUrl)
            ->line('Jika Anda sudah membayar, abaikan email ini.')
            ->salutation('Tim Trilogika Edutama');
    }
}
