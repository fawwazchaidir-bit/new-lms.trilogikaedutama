<?php

namespace App\Notifications;

use App\Models\Transaction;
use App\Notifications\Concerns\LogsTransactionDeliveryFailure;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email dan notifikasi "Bukti Pembayaran" (Paket E / E7). Nama kelas dan tipe notifikasi `payment_invoice` sengaja tidak diganti
 * (tes, data lama, dan ikon notifikasi merujuknya); yang berubah hanya istilah yang tampil: LMS tidak menerbitkan invoice.
 */
class PaymentInvoiceNotification extends Notification implements ShouldQueue
{
    use Queueable;
    use LogsTransactionDeliveryFailure;

    /**
     * Metode pembayaran Midtrans/internal -> label Indonesia. Tipe yang tidak ada di daftar ini memakai
     * FALLBACK_LABEL, bukan kodenya diubah jadi kata Inggris ("Bca klikpay"); tambahkan di sini bila Midtrans
     * mengaktifkan tipe baru.
     */
    private const PAYMENT_LABELS = [
        'bank_transfer' => 'Transfer Bank',
        'echannel' => 'Mandiri Bill Payment',
        'credit_card' => 'Kartu Kredit',
        'gopay' => 'GoPay',
        'shopeepay' => 'ShopeePay',
        'qris' => 'QRIS',
        'cstore' => 'Gerai Retail',
        'akulaku' => 'Akulaku',
        'kredivo' => 'Kredivo',
        'bca_klikpay' => 'BCA KlikPay',
        'bca_klikbca' => 'KlikBCA',
        'bri_epay' => 'e-Pay BRI',
        'cimb_clicks' => 'CIMB Clicks',
        'danamon_online' => 'Danamon Online Banking',
        'uob_ezpay' => 'UOB EZ Pay',
        'manual' => 'Manual',
        'free' => 'Gratis',
    ];

    private const FALLBACK_LABEL = 'Pembayaran Online';

    /** Label metode pembayaran (dipakai email dan layar sukses checkout). */
    public static function labelFor(?string $paymentType): string
    {
        return $paymentType ? (self::PAYMENT_LABELS[$paymentType] ?? self::FALLBACK_LABEL) : '-';
    }

    protected $transaction;

    /**
     * L-8 email: kanal pengiriman. Bawaan TETAP dua kanal (email dan notifikasi dalam aplikasi), jadi semua pemakai lama tidak berubah.
     * hanyaKanal() membatasinya: ['database'] untuk transaksi yang email pembelinya diurus jalur kwitansi FMS (notifikasi dalam aplikasi
     * tetap dibuat), ['mail'] untuk email lama pengganti sesudah jalur kwitansi dilewati (notifikasi dalam aplikasi sudah dibuat saat lunas).
     *
     * @var array<int, string>
     */
    public array $kanal = ['mail', 'database'];

    public function __construct(Transaction $transaction)
    {
        $this->transaction = $transaction;
    }

    /** L-8 email: batasi kanal pengiriman (lihat $kanal). Mengembalikan instans yang sama. */
    public function hanyaKanal(array $kanal): static
    {
        $this->kanal = array_values($kanal);

        return $this;
    }

    public function via(object $notifiable): array
    {
        return $this->kanal;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $transaction = $this->transaction;

        // Determine item name and CTA URL
        if ($transaction->bundle_id && $transaction->bundle) {
            $itemName = $transaction->bundle->title;
            $firstCourse = $transaction->bundle->courses->first();
            $ctaUrl = $firstCourse ? route('classroom.show', $firstCourse->slug) : url('/courses');
        } else {
            $itemName = $transaction->course->title ?? 'Kursus';
            $ctaUrl = $transaction->course ? route('classroom.show', $transaction->course->slug) : url('/courses');
        }

        $paymentType = $transaction->payment_type;
        $paymentLabel = $paymentType
            ? (self::PAYMENT_LABELS[$paymentType] ?? self::FALLBACK_LABEL)
            : '-';

        return (new MailMessage)
            ->subject('✅ Bukti Pembayaran - ' . $transaction->code)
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
            $url = $firstCourse ? route('classroom.show', $firstCourse->slug, false) : '/courses';
            $itemLabel = $transaction->bundle->title;
        } else {
            $url = $transaction->course ? route('classroom.show', $transaction->course->slug, false) : '/courses';
            $itemLabel = $transaction->course->title ?? 'Kursus';
        }

        $message = 'Bukti pembayaran ' . $transaction->code . ' — ' . $itemLabel . ' — Rp ' . number_format($transaction->amount, 0, ',', '.');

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
