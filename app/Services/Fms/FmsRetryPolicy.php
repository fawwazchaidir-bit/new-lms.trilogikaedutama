<?php

namespace App\Services\Fms;

/**
 * L-2: jadwal percobaan ulang (kontrak bagian 3): 1 menit, 5 menit, 30 menit, 2 jam, 6 jam, lalu harian. MURNI.
 *
 * $attempts = jumlah percobaan yang SUDAH dilakukan termasuk yang baru saja gagal (>= 1): gagal pertama menunggu 1 menit,
 * kedua 5 menit, ketiga 30 menit, keempat 2 jam, kelima 6 jam, keenam dan seterusnya 24 jam. Bila FMS mengirim Retry-After
 * (409 IDEMPOTENCY_IN_PROGRESS, 429, 503), jeda mengikutinya persis (dibatasi 1 detik sampai 24 jam).
 */
final class FmsRetryPolicy
{
    /** Detik: 1 mnt, 5 mnt, 30 mnt, 2 jam, 6 jam. */
    public const SCHEDULE = [60, 300, 1800, 7200, 21600];

    /** Sesudah jadwal di atas habis: harian. */
    public const DAILY = 86400;

    public const MIN_RETRY_AFTER = 1;

    public const MAX_RETRY_AFTER = 86400;

    public static function delaySeconds(int $attempts, ?int $retryAfter = null): int
    {
        if ($retryAfter !== null) {
            return max(self::MIN_RETRY_AFTER, min(self::MAX_RETRY_AFTER, $retryAfter));
        }

        $index = max(1, $attempts) - 1;

        return self::SCHEDULE[$index] ?? self::DAILY;
    }
}
