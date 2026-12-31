<?php

namespace App\Services\Fms;

use Carbon\CarbonInterface;

/**
 * L-8 email: jadwal coba ulang email kwitansi. MURNI. Percobaan ke-1 yang gagal menunggu 1 menit, ke-2 5 menit, ke-3 30 menit, ke-4 2 jam,
 * ke-5 12 jam; percobaan ke-6 yang gagal menjadikan baris `gagal`. Total sebelum gagal sekitar 876 menit sejak percobaan pertama.
 *
 * `attempts` dihitung PER FASE (naik saat klaim): sukses email konfirmasi tanpa lampiran mengatur ulang ke 0 supaya kwitansi susulan
 * memulai jadwalnya sendiri, dan "Kirim ulang email" admin juga mengatur ulang. Selama email konfirmasi belum terkirim, jadwal DIJEPIT ke
 * tenggat (created_at + batas tunggu PDF): backoff 30 menit tidak boleh melompati menit ke-15.
 */
final class FmsReceiptEmailBackoff
{
    /** Jeda (detik) sesudah percobaan ke-1 sampai ke-5 yang gagal: 1 menit, 5 menit, 30 menit, 2 jam, 12 jam. */
    public const DELAYS = [60, 300, 1800, 7200, 43200];

    /** Percobaan ke-6 yang gagal menjadikan baris gagal. */
    public const MAX_ATTEMPTS = 6;

    /** Jeda sebelum kwitansi susulan mulai dicoba sesudah email konfirmasi tanpa lampiran terkirim. */
    public const FOLLOWUP_DELAY_SECONDS = 60;

    /** Jeda detik sesudah $attempts percobaan yang gagal (>= 1), atau null bila percobaan sudah habis (baris menjadi gagal). */
    public static function delaySeconds(int $attempts): ?int
    {
        if ($attempts >= self::MAX_ATTEMPTS) {
            return null;
        }

        return self::DELAYS[max(1, $attempts) - 1];
    }

    /**
     * Waktu percobaan berikutnya, atau null bila percobaan habis. $deadline (hanya selama email konfirmasi belum terkirim dan belum
     * lewat) menjepit jadwal supaya baris dikerjakan tepat saat tenggat tiba.
     */
    public static function nextAttemptAt(int $attempts, CarbonInterface $now, ?CarbonInterface $deadline = null): ?CarbonInterface
    {
        $delay = self::delaySeconds($attempts);

        if ($delay === null) {
            return null;
        }

        $next = $now->copy()->addSeconds($delay);

        return $deadline !== null && $deadline->greaterThan($now) && $deadline->lessThan($next) ? $deadline->copy() : $next;
    }
}
