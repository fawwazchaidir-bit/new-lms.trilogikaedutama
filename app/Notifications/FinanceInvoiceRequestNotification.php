<?php

namespace App\Notifications;

use App\Models\Transaction;
use App\Notifications\Concerns\LogsTransactionDeliveryFailure;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Paket E (E7 butir 3): email terstruktur ke tim finance untuk pembeli yang meminta invoice resmi. Lewat ANTREAN (bukan email
 * waktu-kritis) dan hanya satu kali per transaksi (FinanceInvoiceMailer menjaga penanda finance_emailed_at). Berisi kode
 * transaksi, tanggal, nama, email, data perusahaan, nominal, promo, dan metode. LMS tidak menerbitkan invoice; finance yang menerbitkan.
 */
class FinanceInvoiceRequestNotification extends Notification implements ShouldQueue
{
    use Queueable;
    use LogsTransactionDeliveryFailure;

    public function __construct(protected Transaction $transaction) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $transaction = $this->transaction->loadMissing('user', 'course', 'bundle', 'promoCode');
        $item = $transaction->bundle_id ? $transaction->bundle : $transaction->course;

        return (new MailMessage)
            ->subject('Permintaan invoice resmi - '.$transaction->code.' - '.mb_substr((string) $transaction->company_name, 0, 60))
            ->view('emails.finance-invoice-request', [
                'transaction' => $transaction,
                'itemName' => (string) ($item?->title ?? 'E-Learning Mandiri'),
                'isBundle' => (bool) $transaction->bundle_id,
                'paymentLabel' => PaymentInvoiceNotification::labelFor($transaction->payment_type),
            ]);
    }
}
