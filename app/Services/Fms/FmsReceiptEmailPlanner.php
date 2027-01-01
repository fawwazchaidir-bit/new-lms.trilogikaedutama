<?php

namespace App\Services\Fms;

use App\Models\FmsReceiptEmail;
use App\Models\Transaction;
use App\Support\FmsConfig;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;

/**
 * L-8 email: keputusan SAAT transaksi lunas, "email pembeli diurus jalur kwitansi FMS atau jalur lama?". Dipanggil HANYA dari dua metode
 * privat notifikasi di CheckoutService (sesudah commit pelunasan, di luar transaksi database), bukan dari alur uang itu sendiri: kode
 * uang D3 tidak disentuh dan akses kelas tidak pernah ditunda.
 *
 * plan() menulis SATU baris fms_receipt_emails per transaksi (kunci unik transaction_id, jadi webhook ganda atau dua proses serentak
 * tidak dapat menggandakan baris) dan mengembalikan true bila kanal EMAIL dua notifikasi lama harus dilewati (notifikasi dalam aplikasi
 * tetap dibuat). Aturannya:
 *
 *  1. sakelar FMS_RECEIPT_EMAIL_ENABLED mati  -> false, NOL kueri dan nol tulisan (perilaku persis seperti sebelum paket ini);
 *  2. jalur belum siap (sync mati, tabel belum ada, target tidak jelas, kredensial belum siap) -> false, tanpa baris;
 *  3. baris sudah ada (webhook kedua, pelunasan ulang) -> true, kecuali barisnya dilewati (jalur lama, seperti pada pelunasan pertama);
 *  4. kelayakan (FmsReceiptEmailEligibility::forNewSale): layak -> baris `menunggu`, true; tidak layak -> baris `dilewati` dengan kode
 *     alasan (jejak "mengapa pembeli ini mendapat email lama"), false.
 *
 * Tidak pernah melempar: semua Throwable -> false (jalur lama) dan satu baris log berisi id transaksi dan kelas galat saja.
 * Hanya MENULIS tabel fms_receipt_emails; membaca outbox dan transaksi lewat FmsReceiptEmailEligibility.
 */
final class FmsReceiptEmailPlanner
{
    /** @return bool true = kanal email dua notifikasi lama dilewati (email pembeli diurus jalur kwitansi) */
    public function plan(Transaction $transaction): bool
    {
        try {
            return $this->decide($transaction);
        } catch (\Throwable $e) {
            // Hanya id dan kelas galat: pesan galat basis data bisa memuat nilai kolom, dan pelunasan tidak boleh gagal karena email.
            Log::warning('fms.receipt_email_plan_failed', ['transaction_id' => (int) $transaction->getKey(), 'exception' => $e::class]);

            return false;
        }
    }

    /**
     * Catat id enrollment yang BARU dibuat atau diaktifkan kembali saat lunas, supaya email lama pengganti persis sama dengan yang akan
     * dikirim jalur lama (perpanjangan akses aktif tidak mendapat "Selamat Bergabung"). Hanya mengisi sekali (kolom masih kosong);
     * [] berarti "tidak ada" (perpanjangan), kolom kosong berarti "tidak diketahui" (email lama memakai seluruh kursus transaksi).
     * Best-effort: tidak pernah melempar.
     *
     * @param  array<int, \App\Models\Enrollment>  $enrollments
     */
    public function recordNewEnrollments(Transaction $transaction, array $enrollments): void
    {
        try {
            if (! FmsConfig::receiptEmailEnabled()) {
                return;
            }

            $ids = array_values(array_map(fn ($enrollment) => (int) $enrollment->getKey(), $enrollments));

            FmsReceiptEmail::query()
                ->where('transaction_id', $transaction->getKey())
                ->whereNull('enrollment_ids')
                ->update(['enrollment_ids' => json_encode($ids)]);
        } catch (\Throwable $e) {
            Log::warning('fms.receipt_email_plan_failed', ['transaction_id' => (int) $transaction->getKey(), 'exception' => $e::class]);
        }
    }

    private function decide(Transaction $transaction): bool
    {
        // Sakelar mati: tidak ada kueri apa pun (jaminan "perilaku persis seperti sebelum paket ini").
        if (! FmsConfig::receiptEmailEnabled()) {
            return false;
        }

        $problem = FmsReceiptEmailEligibility::globalProblem();

        if ($problem !== null) {
            // Sakelar menyala tetapi jalur belum siap: pembeli mendapat email lama. Satu baris log (kode saja) supaya terlihat mengapa.
            Log::info('fms.receipt_email_not_ready', ['code' => $problem]);

            return false;
        }

        $existing = $this->existing((int) $transaction->getKey());

        if ($existing !== null) {
            return $existing;
        }

        $decision = FmsReceiptEmailEligibility::forNewSale($transaction);

        $attributes = $decision->eligible
            ? ['transaction_id' => $transaction->getKey(), 'status' => FmsReceiptEmail::STATUS_PENDING, 'next_attempt_at' => now()]
            : [
                'transaction_id' => $transaction->getKey(),
                'status' => FmsReceiptEmail::STATUS_SKIPPED,
                'last_error' => $decision->skipCode(),
                // Email lama dikirim jalur lama pada saat ini juga.
                'fallback_sent_at' => now(),
            ];

        try {
            $row = FmsReceiptEmail::query()->create($attributes);
        } catch (UniqueConstraintViolationException) {
            // Proses lain (webhook serentak) menulis baris lebih dulu: ikuti baris itu.
            return $this->existing((int) $transaction->getKey()) ?? false;
        }

        if (! $decision->eligible) {
            Log::info('fms.receipt_email_skipped', ['id' => $row->getKey(), 'code' => $decision->skipCode()]);
        }

        return $decision->eligible;
    }

    /** null = belum ada baris; selain itu true bila barisnya milik jalur kwitansi (bukan dilewati). */
    private function existing(int $transactionId): ?bool
    {
        $row = FmsReceiptEmail::query()->where('transaction_id', $transactionId)->first(['id', 'status']);

        return $row === null ? null : $row->status !== FmsReceiptEmail::STATUS_SKIPPED;
    }
}
