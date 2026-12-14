<?php

namespace App\Notifications;

use App\Notifications\Concerns\LogsTransactionDeliveryFailure;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AdminPaymentReceivedNotification extends Notification implements ShouldQueue
{
    use Queueable;
    use LogsTransactionDeliveryFailure;

    protected $transaction;

    public function __construct($transaction)
    {
        $this->transaction = $transaction;
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $transaction = $this->transaction;

        return [
            'title' => '💰 Pembayaran Masuk',
            'message' => $transaction->user->name . ' — Rp ' . number_format($transaction->amount, 0, ',', '.') . ' (' . ($transaction->course?->title ?? $transaction->bundle?->title ?? 'Bundle') . ')',
            'url' => '/admin/dashboard',
            'type' => 'admin_payment_received',
            'transaction_id' => $transaction->id,
        ];
    }
}
