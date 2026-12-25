<?php

namespace App\Notifications;

use App\Models\Transaction;
use App\Support\CheckoutReminderEligibility;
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
        $query = CheckoutReminderEligibility::transactions()
            ->with(['course', 'bundle'])
            ->whereKey($this->transactionId)
            ->where('transactions.user_id', $notifiable->getKey());

        $this->transaction = CheckoutReminderEligibility::withinWindow($query, $this->afterHours, now())->first();

        return $this->transaction !== null && filled($notifiable->email);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $transaction = $this->transaction ?? Transaction::with(['course', 'bundle'])->findOrFail($this->transactionId);
        $title = $transaction->bundle?->title ?? $transaction->course->title;

        $checkoutUrl = match (true) {
            $this->afterHours === CheckoutReminderEligibility::FIRST_HOUR => route('payment.show', $transaction->code),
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
