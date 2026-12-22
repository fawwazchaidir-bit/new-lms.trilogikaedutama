<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;

/**
 * Aturan masa akses peserta yang didaftarkan website utama lewat POST /api/v1/enroll (L-8).
 *
 * Satu-satunya tempat yang mengurai env WEB_ENROLL_ACCESS_DAYS (lewat config('services.lms.web_enroll_access_days'), supaya
 * tetap jalan setelah `php artisan config:cache`).
 *
 *  - null  = MODE MATI (bawaan): perilaku E17, peserta dari web utama tanpa batas waktu.
 *  - bilangan 1..MAX_DAYS = MODE AKTIF: enrollment BARU dari web utama berlaku sekian hari sejak pendaftaran.
 *
 * Penguraian sengaja ketat dan GAGAL-TERBUKA: nilai kosong, "0", atau yang tidak valid (negatif, pecahan, teks, di atas batas) berarti
 * MODE MATI, bukan galat, supaya salah ketik di .env tidak memutus pendaftaran peserta yang sudah membayar. Nilai yang terisi tetapi
 * tidak valid dicatat sebagai peringatan (tanpa nilainya dan tanpa data pribadi) agar kesalahan tidak diam-diam tak terlihat.
 * Penulisan log itu sendiri juga gagal-terbuka (catat()): log yang tidak bisa ditulis tidak memutus pendaftaran.
 */
final class WebEnrollAccess
{
    /** Batas atas wajar (10 tahun). Di atasnya dianggap salah ketik: mode mati. */
    public const MAX_DAYS = 3650;

    public const REASON_NOT_POSITIVE_INTEGER = 'bukan_bilangan_bulat_positif';

    public const REASON_ABOVE_LIMIT = 'di_atas_batas';

    /**
     * Masa akses (hari) yang berlaku sekarang, atau null bila aturan tidak aktif. Dipakai controller; membaca config() dan, untuk
     * nilai terisi yang tidak valid, mencatat satu peringatan tanpa nilai dan tanpa data pribadi (tidak pernah melempar, lihat catat()).
     */
    public static function days(): ?int
    {
        $raw = config('services.lms.web_enroll_access_days');
        $reason = self::problem($raw);

        if ($reason !== null) {
            self::catat('warning', 'WEB_ENROLL_ACCESS_DAYS terisi tetapi tidak valid; aturan akses web utama tidak aktif (pendaftaran dari web utama tanpa batas).', [
                'alasan' => $reason,
            ]);

            return null;
        }

        return self::parse($raw);
    }

    /**
     * Catat ke log TANPA PERNAH melempar. Catatan aturan ini ditulis di tengah pendaftaran peserta yang sudah membayar (di dalam
     * transaksi /enroll): saluran log yang gagal (storage/logs tidak bisa ditulis, disk penuh) tidak boleh menggagalkan pendaftaran,
     * sama seperti salah ketik di .env tidak boleh menggagalkannya. Pemanggil tidak boleh memasukkan nama, email, atau nilai env.
     *
     * @param  array<string, mixed>  $context
     */
    public static function catat(string $level, string $message, array $context = []): void
    {
        try {
            Log::log($level, $message, $context);
        } catch (\Throwable) {
            // Sengaja diabaikan: log adalah sarana bantu, bukan bagian dari keputusan akses.
        }
    }

    /**
     * Urai nilai mentah env/config. Murni (tidak membaca config, tidak mencatat log).
     *
     * Valid: bilangan bulat 1..MAX_DAYS, sebagai int atau string angka tanpa tanda dan tanpa nol di depan (spasi di tepi dibuang).
     * Selain itu null: kosong, "0", false, null, serta semua yang tidak valid.
     */
    public static function parse(mixed $raw): ?int
    {
        if (is_int($raw)) {
            return $raw >= 1 && $raw <= self::MAX_DAYS ? $raw : null;
        }

        if (is_string($raw)) {
            $text = trim($raw);

            if (preg_match('/\A[1-9][0-9]{0,3}\z/', $text) === 1) {
                $days = (int) $text;

                return $days <= self::MAX_DAYS ? $days : null;
            }
        }

        return null;
    }

    /**
     * Alasan (kode singkat, tanpa nilai) bila nilai TERISI tetapi tidak valid; null bila valid atau sengaja mati (tidak ada, kosong,
     * "0", false). Murni.
     */
    public static function problem(mixed $raw): ?string
    {
        if ($raw === null || $raw === false || $raw === 0) {
            return null;
        }

        if (is_string($raw)) {
            $text = trim($raw);

            if ($text === '' || $text === '0') {
                return null;
            }

            // Semua angka tanpa nol di depan tetapi tidak lolos parse(): kepanjangan atau di atas batas.
            if (preg_match('/\A[1-9][0-9]*\z/', $text) === 1 && self::parse($text) === null) {
                return self::REASON_ABOVE_LIMIT;
            }
        }

        if (is_int($raw) && $raw > self::MAX_DAYS) {
            return self::REASON_ABOVE_LIMIT;
        }

        return self::parse($raw) === null ? self::REASON_NOT_POSITIVE_INTEGER : null;
    }

    /** Terisi tetapi tidak valid (aturan tidak aktif karena salah isi, bukan karena sengaja dikosongkan). */
    public static function isMisconfigured(mixed $raw): bool
    {
        return self::problem($raw) !== null;
    }
}
