<?php

namespace App\Support;

use Illuminate\Support\Facades\RateLimiter;

/**
 * Paket E (E1, audit E1-4): batas percobaan per email (bukan per permintaan mentah). Dihitung HANYA setelah permintaan
 * lolos validasi, supaya salah ketik email atau isian wajib yang kosong tidak menghabiskan jatah pembeli yang sah, dan
 * hasilnya berupa pesan ramah di halaman (bukan galat 429 polos).
 */
final class EmailThrottle
{
    public const MAX_PER_HOUR = 3;

    public static function key(string $prefix, string $email): string
    {
        return $prefix.'-em:'.sha1(mb_strtolower(trim($email)));
    }

    /**
     * Catat satu percobaan untuk email ini. Mengembalikan null bila masih dalam batas, atau jumlah detik tunggu bila
     * batas terlampaui (percobaan yang ditolak tidak menambah hitungan).
     */
    public static function hit(string $prefix, string $email): ?int
    {
        $key = self::key($prefix, $email);

        if (RateLimiter::tooManyAttempts($key, self::MAX_PER_HOUR)) {
            return max(1, (int) RateLimiter::availableIn($key));
        }

        RateLimiter::hit($key, 3600);

        return null;
    }

    /** Kalimat tunggu yang ramah ("sekitar 12 menit"). */
    public static function waitText(int $seconds): string
    {
        return $seconds >= 90 ? 'sekitar '.(int) ceil($seconds / 60).' menit' : max(1, $seconds).' detik';
    }
}
