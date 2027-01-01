<?php

namespace App\Services\Fms;

use App\Models\Enrollment;
use App\Models\FmsReceiptEmail;
use App\Models\Transaction;
use App\Notifications\NewEnrollmentNotification;
use App\Notifications\PaymentInvoiceNotification;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * L-8 email: mengeluarkan baris dari jalur kwitansi FMS dan memasukkan EMAIL LAMA sebagai pengganti. Dipicu HANYA oleh perintah
 * (sapuan dan jalur kerja), bukan observer: tidak ada tempat tunggal transisi status outbox (status ditulis dari banyak tempat, sebagian
 * lewat UPDATE mentah) dan observer berjalan di dalam transaksi pelunasan (tidak boleh mengirim email).
 *
 * SEKALI SAJA: hanya pemenang UPDATE atomik (status aktif menjadi `dilewati`, hasil tepat 1 baris) yang berhak memasukkan email lama ke
 * antrean; perintah kedua yang serentak mendapat 0 dan tidak berbuat apa-apa. Kebijakan paling-banyak-sekali: bila proses mati sesudah
 * UPDATE dan sebelum notify(), email lama tidak pernah dibuat (baris tampak `dilewati` dengan fallback_sent_at terisi tanpa job).
 * Jendelanya milidetik dan setara jalur lama, yang juga mengirim notifikasi sesudah commit.
 *
 * Isi: kanal EMAIL saja (notifikasi dalam aplikasi sudah dibuat saat lunas; jangan digandakan), lewat $user->notify() ke antrean
 * seperti jalur lama (payload hanya merujuk model, tanpa PDF):
 *  - dari status `menunggu`: Bukti Pembayaran + "Selamat Bergabung" untuk tiap id di enrollment_ids (null = semua kursus transaksi,
 *    [] = tidak ada, seperti perpanjangan akses aktif);
 *  - dari status `konfirmasi_terkirim` (pembeli SUDAH menerima konfirmasi): hanya Bukti Pembayaran, tanpa "Selamat Bergabung" kedua.
 */
final class FmsReceiptEmailLegacyFallback
{
    /**
     * Pindahkan baris ke `dilewati` dengan $code (last_error). $withLegacy = ikut memasukkan email lama. $lease (sewa milik pemanggil)
     * dipakai bila pemanggil sudah mengklaim baris; tanpa itu baris harus bersewa bebas. Mengembalikan true bila pemanggil ini yang
     * memenangkan transisi.
     */
    public function skip(FmsReceiptEmail $row, string $code, bool $withLegacy, ?CarbonInterface $lease = null): bool
    {
        $now = now();
        $query = FmsReceiptEmail::query()
            ->whereKey($row->getKey())
            ->where('status', $row->status)
            ->active()
            ->belumDikirim();

        $lease === null ? $query->sewaBebas($now) : $query->where('locked_until', $lease);

        $fields = ['status' => FmsReceiptEmail::STATUS_SKIPPED, 'last_error' => $code, 'locked_until' => null, 'next_attempt_at' => null];

        if ($withLegacy) {
            $fields['fallback_sent_at'] = $now;
        }

        if ($query->update($fields) !== 1) {
            return false;
        }

        if ($withLegacy) {
            $this->dispatch($row, $row->status === FmsReceiptEmail::STATUS_PENDING);
        }

        return true;
    }

    /** Masukkan email lama ke antrean (hanya dipanggil oleh pemenang skip()). Tidak pernah melempar. */
    public function dispatch(FmsReceiptEmail $row, bool $withWelcome): void
    {
        try {
            $transaction = Transaction::with(['user', 'course', 'bundle.courses'])->find($row->transaction_id);

            if ($transaction === null || $transaction->user === null || ! $transaction->isPaid()) {
                return;
            }

            $this->notify($row, fn () => $transaction->user->notify((new PaymentInvoiceNotification($transaction))->hanyaKanal(['mail'])));

            if (! $withWelcome) {
                return;
            }

            foreach ($this->enrollments($row, $transaction) as $enrollment) {
                $this->notify($row, fn () => $transaction->user->notify((new NewEnrollmentNotification($enrollment))->hanyaKanal(['mail'])));
            }
        } catch (\Throwable $e) {
            Log::error('fms.receipt_email_fallback_failed', ['id' => $row->getKey(), 'exception' => $e::class]);
        }
    }

    private function notify(FmsReceiptEmail $row, callable $send): void
    {
        try {
            $send();
        } catch (\Throwable $e) {
            // Hanya id baris dan kelas galat: pesan galat bisa memuat data penerima. Status baris sudah dilewati.
            Log::error('fms.receipt_email_fallback_failed', ['id' => $row->getKey(), 'exception' => $e::class]);
        }
    }

    /** @return Collection<int, Enrollment> */
    private function enrollments(FmsReceiptEmail $row, Transaction $transaction): Collection
    {
        $ids = $row->enrollmentIds();

        if ($ids === []) {
            return collect();
        }

        $query = Enrollment::query()->with('course')->where('user_id', $transaction->user_id);

        if ($ids !== null) {
            return $query->whereIn('id', $ids)->orderBy('id')->get();
        }

        $courseIds = $transaction->bundle_id && $transaction->bundle
            ? $transaction->bundle->courses->pluck('id')->all()
            : array_filter([$transaction->course_id]);

        return $courseIds === [] ? collect() : $query->whereIn('course_id', $courseIds)->whereIn('status', Enrollment::ACCESS_STATUSES)->orderBy('id')->get();
    }
}
