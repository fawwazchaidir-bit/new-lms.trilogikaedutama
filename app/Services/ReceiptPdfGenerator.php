<?php

namespace App\Services;

use App\Models\Transaction;
use App\Notifications\PaymentInvoiceNotification;
use Spipu\Html2Pdf\Html2Pdf;

/**
 * Paket E (E7): satu-satunya tempat yang memanggil Html2Pdf untuk Bukti Pembayaran (seam yang bisa diganti pada tes). Dokumen
 * kecil, dibuat saat diminta tanpa cache. LMS tidak menerbitkan invoice atau nomor invoice.
 */
class ReceiptPdfGenerator
{
    /** @return string PDF mentah (byte) */
    public function render(Transaction $transaction): string
    {
        $transaction->loadMissing('user', 'course', 'bundle', 'promoCode');
        $item = $transaction->bundle_id ? $transaction->bundle : $transaction->course;

        $html = view('receipts.payment', [
            'transaction' => $transaction,
            'itemName' => (string) ($item?->title ?? 'E-Learning Mandiri'),
            'isBundle' => (bool) $transaction->bundle_id,
            'paymentLabel' => PaymentInvoiceNotification::labelFor($transaction->payment_type),
        ])->render();

        $pdf = new Html2Pdf('P', 'A4', 'en');
        $pdf->writeHTML($html);

        return $pdf->output('', 'S');
    }
}
