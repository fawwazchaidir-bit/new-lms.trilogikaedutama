<?php

namespace App\Notifications\Concerns;

use Illuminate\Support\Facades\Log;

/**
 * Paket D (D1): notifikasi transaksi yang di-queue gagal terkirim secara PERMANEN (percobaan --tries habis).
 *
 * Laravel memanggil `failed()` pada notifikasi lewat SendQueuedNotifications::failed() tepat sekali per job yang
 * gagal permanen (bukan tiap percobaan). Yang dilakukan di sini hanya mencatat log `error` dengan KODE TRANSAKSI;
 * status transaksi tidak disentuh (uang sudah masuk, akses sudah diberikan). Isi email dan alamat email tidak
 * dicatat: pesan galat dari server SMTP sering memuat alamat penerima, jadi pesan galat tidak dicetak.
 *
 * Syarat kelas pemakai: punya properti `$transaction` (Transaction).
 */
trait LogsTransactionDeliveryFailure
{
    public function failed(\Throwable $exception): void
    {
        Log::error('Notifikasi transaksi gagal terkirim', [
            'notification' => class_basename($this),
            'transaction_code' => $this->transaction->code ?? null,
            'exception' => get_class($exception),
        ]);
    }
}
