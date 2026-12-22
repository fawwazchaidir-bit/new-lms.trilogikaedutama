<?php

namespace App\Support;

/**
 * Paket E (E1): nomor WhatsApp pembeli dinormalkan ke format 62… (tanpa +, spasi, atau tanda hubung).
 * Menerima 08…, +62…, 62…, dan 8… (yang diketik setelah awalan "+62" di formulir). 10–15 digit setelah normalisasi.
 */
final class PhoneNumber
{
    /** Nomor ber-format 62…, atau null bila bukan nomor telepon yang masuk akal. */
    public static function normalize(?string $input): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $input);

        if ($digits === null || $digits === '') {
            return null;
        }

        if (str_starts_with($digits, '62')) {
            // sudah 62…; "620812…" (0 salah ketik setelah kode negara) dirapikan
            $digits = '62'.ltrim(substr($digits, 2), '0');
        } elseif (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        } else {
            return null;
        }

        $length = strlen($digits);

        return $length >= 10 && $length <= 15 ? $digits : null;
    }

    /** "+62 812 3456 7890" untuk ditampilkan (dari bentuk 62…). */
    public static function display(?string $normalized): string
    {
        $n = (string) $normalized;

        if (! str_starts_with($n, '62')) {
            return $n;
        }

        // 812 3456 7890: tiga digit pertama, lalu kelompok 4 digit.
        $local = substr($n, 2);

        return '+62 '.substr($local, 0, 3).' '.trim(chunk_split(substr($local, 3), 4, ' '));
    }
}
