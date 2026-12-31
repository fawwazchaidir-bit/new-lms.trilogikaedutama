<?php

namespace App\Services\Fms;

/**
 * L-8 email: hitungan satu eksekusi perintah fms:send-receipt-email. HANYA hitungan dan penanda: tidak pernah memuat id, nama, email,
 * nomor kwitansi, URL, atau isi PDF (keluaran perintah masuk ke berkas log cron).
 */
final class FmsReceiptEmailReport
{
    /** Tabel fms_receipt_emails atau fms_outbox belum ada (php artisan migrate belum dijalankan). */
    public bool $tableMissing = false;

    /** Eksekusi sebelumnya masih berjalan (kunci cache): tidak ada yang dikerjakan. */
    public bool $overlapped = false;

    public bool $dryRun = false;

    /** Alasan jalur kwitansi belum dapat dipakai (kode FmsReceiptEmailCodes::WHY_*), atau null bila siap. */
    public ?string $problem = null;

    /** Pemutus: tiga kegagalan transport atau izin beruntun menghentikan sisa baris eksekusi ini. */
    public bool $breakerTripped = false;

    /** Berhenti memulai baris baru karena batas waktu eksekusi terlewati. */
    public bool $timeBudgetReached = false;

    // ----------------------------------------------------------------------------------------------- hasil kerja

    /** Email gabungan (konfirmasi + PDF) terkirim. */
    public int $sentCombined = 0;

    /** Email konfirmasi TANPA lampiran terkirim (batas tunggu PDF terlewati). */
    public int $sentConfirmation = 0;

    /** Email kwitansi susulan terkirim. */
    public int $sentFollowUp = 0;

    /** Percobaan gagal yang dijadwalkan ulang dengan backoff. */
    public int $retryScheduled = 0;

    /** Baris menjadi gagal (percobaan habis atau data rusak). */
    public int $failed = 0;

    /** Baris dikeluarkan dari jalur kwitansi dan email lama pengganti diantrekan. */
    public int $legacyFallback = 0;

    /** Baris dilewati tanpa email apa pun (transaksi hilang atau tidak lunas). */
    public int $skippedSilently = 0;

    /** Baris yang penanda kirimnya terputus dimajukan tanpa kirim ulang (KIRIM_TIDAK_PASTI). */
    public int $recovered = 0;

    /** Baris yang diklaim proses lain, atau sewanya hilang di tengah jalan. */
    public int $skippedLocked = 0;

    /** Baris yang sewanya dilepas tanpa percobaan (outbox ternyata belum terkirim). */
    public int $released = 0;

    /** Baris yang dikerjakan lalu berhenti karena galat tak terduga (mis. deadlock basis data); eksekusi dan baris lain terus berjalan. */
    public int $errors = 0;

    // ----------------------------------------------------------------------------------------------- dry-run

    public int $wouldWork = 0;

    public int $wouldLegacy = 0;

    public int $wouldRecover = 0;

    public int $activeTotal = 0;

    public function sent(): int
    {
        return $this->sentCombined + $this->sentConfirmation + $this->sentFollowUp;
    }

    /** Apakah ada yang layak dicatat di log cron (eksekusi sehat tanpa pekerjaan tidak mencetak apa pun). */
    public function noteworthy(): bool
    {
        return $this->dryRun
            || $this->tableMissing
            || $this->sent() + $this->retryScheduled + $this->failed + $this->legacyFallback + $this->skippedSilently + $this->recovered + $this->released + $this->errors > 0
            || $this->breakerTripped
            || $this->timeBudgetReached;
    }
}
