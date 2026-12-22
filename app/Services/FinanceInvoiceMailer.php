<?php

namespace App\Services;

use App\Models\Transaction;
use App\Notifications\FinanceInvoiceRequestNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Paket E (E7 butir 3): satu-satunya pintu pengiriman permintaan invoice ke tim finance. Dipanggil CheckoutService setelah
 * transaksi lunas (di luar transaksi DB, bersama notifikasi lain) dan oleh `finance:send-pending`. Tidak pernah mengubah
 * hasil pembayaran: galat apa pun hanya dicatat.
 *
 * Syarat kirim: invoice diminta, lunas, nominal > 0, tidak sedang perlu tinjauan (uangnya belum tentu sah), FINANCE_EMAIL
 * terisi, dan belum pernah dikirim. Penandaan finance_emailed_at adalah UPDATE bersyarat (atomik): webhook ulang atau dua proses
 * serentak hanya satu yang berhasil mengirim.
 */
class FinanceInvoiceMailer
{
    public function recipient(): ?string
    {
        $email = trim((string) config('checkout.finance_email'));

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    /**
     * Apakah permintaan invoice transaksi ini AKAN diteruskan ke finance (sekarang atau setelah tinjauan selesai)? Dipakai
     * layar berhasil agar kalimat "invoice dikirim tim finance" tidak tampil untuk transaksi Rp 0, yang bertanda tinjauan,
     * atau saat FINANCE_EMAIL kosong (audit E7-1). Tidak melihat status lunas/penanda terkirim.
     */
    public function expectsInvoice(Transaction $transaction): bool
    {
        return $transaction->invoice_requested
            && (int) round((float) $transaction->amount) > 0
            && $transaction->needs_review_at === null
            && $this->recipient() !== null;
    }

    public function eligible(Transaction $transaction): bool
    {
        return $transaction->invoice_requested
            && $transaction->isPaid()
            && (int) round((float) $transaction->amount) > 0
            && $transaction->needs_review_at === null
            && $transaction->finance_emailed_at === null;
    }

    /**
     * Kirim bila layak. Mengembalikan true bila email diantrekan oleh panggilan ini.
     *
     * finance_emailed_at dipasang SEBELUM pengiriman (klaim atomik). Bila pengantrean/pengiriman gagal, penanda itu dilepas
     * lagi supaya `finance:send-pending` tidak melewati transaksinya (audit E7-3); kegagalan job antrean yang terjadi
     * belakangan ditangani FinanceInvoiceRequestNotification::failed().
     */
    public function send(Transaction $transaction): bool
    {
        $claimedId = null;

        try {
            $transaction = $transaction->fresh() ?? $transaction;

            if (! $this->eligible($transaction)) {
                return false;
            }

            $recipient = $this->recipient();

            if ($recipient === null) {
                Log::warning('finance.email_not_configured', ['code' => $transaction->code]);

                return false; // tidak ditandai: dikirim nanti lewat finance:send-pending setelah FINANCE_EMAIL diisi
            }

            $claimed = Transaction::whereKey($transaction->getKey())->whereNull('finance_emailed_at')->update(['finance_emailed_at' => now()]);

            if ($claimed !== 1) {
                return false;
            }

            $claimedId = $transaction->getKey();

            Notification::route('mail', $recipient)->notify(new FinanceInvoiceRequestNotification($transaction));

            return true;
        } catch (\Throwable $e) {
            Log::error('finance.email_failed', ['code' => $transaction->code ?? null, 'exception' => $e::class]);

            if ($claimedId !== null) {
                self::release($claimedId);
            }

            return false;
        }
    }

    /** Lepas penanda "sudah dikirim" (pengiriman gagal): transaksi kembali layak dikirim lewat finance:send-pending. */
    public static function release(int|string $transactionId): void
    {
        try {
            Transaction::whereKey($transactionId)->update(['finance_emailed_at' => null]);
        } catch (\Throwable $e) {
            Log::error('finance.email_release_failed', ['transaction_id' => $transactionId, 'exception' => $e::class]);
        }
    }
}
