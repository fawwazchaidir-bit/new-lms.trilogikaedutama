<?php

namespace App\Notifications;

use App\Models\Transaction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PaymentInvoiceNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** Metode pembayaran Midtrans/internal -> label Indonesia (selain ini: kode diubah jadi kata, mis. "Bank transfer"). */
    private const PAYMENT_LABELS = [
        'bank_transfer' => 'Transfer Bank',
        'echannel' => 'Mandiri Bill Payment',
        'credit_card' => 'Kartu Kredit',
        'gopay' => 'GoPay',
        'shopeepay' => 'ShopeePay',
        'qris' => 'QRIS',
        'cstore' => 'Gerai Retail',
        'akulaku' => 'Akulaku',
        'manual' => 'Manual',
        'free' => 'Gratis',
    ];

    protected $transaction;

    public function __construct(Transaction $transaction)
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

        // Determine item name and CTA URL
        if ($transaction->bundle_id && $transaction->bundle) {
            $itemName = $transaction->bundle->title;
            $firstCourse = $transaction->bundle->courses->first();
            $ctaUrl = $firstCourse ? url('/classroom/' . $firstCourse->slug) : url('/courses');
        } else {
            $itemName = $transaction->course->title ?? 'Kursus';
            $ctaUrl = $transaction->course ? url('/classroom/' . $transaction->course->slug) : url('/courses');
        }

        $paymentType = $transaction->payment_type;
        $paymentLabel = $paymentType
            ? (self::PAYMENT_LABELS[$paymentType] ?? ucfirst(str_replace('_', ' ', $paymentType)))
            : '-';

        return (new MailMessage)
            ->subject('✅ Invoice Pembayaran - ' . $transaction->code)
            ->view('emails.invoice', [
                'transaction' => $transaction,
                'itemName' => $itemName,
                'ctaUrl' => $ctaUrl,
                'paymentLabel' => $paymentLabel,
            ]);
    }

    public function toArray(object $notifiable): array
    {
        $transaction = $this->transaction;

        // Build the notification URL
        if ($transaction->bundle_id && $transaction->bundle) {
            $firstCourse = $transaction->bundle->courses->first();
            $url = $firstCourse ? '/classroom/' . $firstCourse->slug : '/courses';
            $itemLabel = $transaction->bundle->title;
        } else {
            $url = $transaction->course ? '/classroom/' . $transaction->course->slug : '/courses';
            $itemLabel = $transaction->course->title ?? 'Kursus';
        }

        $message = 'Invoice ' . $transaction->code . ' — ' . $itemLabel . ' — Rp ' . number_format($transaction->amount, 0, ',', '.');

        if ($transaction->discount_amount > 0 && $transaction->promoCode) {
            $message .= ' (Diskon ' . $transaction->promoCode->discount_label . ')';
        }

        return [
            'title' => 'Pembayaran Berhasil',
            'message' => $message,
            'url' => $url,
            'type' => 'payment_invoice',
            'transaction_id' => $transaction->id,
        ];
    }
}
