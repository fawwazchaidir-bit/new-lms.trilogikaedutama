<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

/**
 * Paket E (E8, audit E8-1): penjaga anti-bot formulir publik. Pola awal dari checkout tamu (E1), sekarang satu-satunya implementasi
 * dan dipakai juga oleh form tamu E1: honeypot "website" + penanda waktu terenkripsi "_started".
 *
 * Penanda waktu punya DUA batas: minimal 2 detik sejak form dimuat (lebih cepat = bot), dan maksimal 2 jam (audit E8-1: dulu satu
 * penanda sah bisa dipakai ulang tanpa batas umur untuk mengirim ribuan permintaan). Hasil pemeriksaan:
 *
 *  - BOT: honeypot terisi, atau penanda hilang/rusak/terlalu baru. Ditolak DIAM-DIAM (tanpa pesan) supaya bot tidak belajar apa yang gagal.
 *  - EXPIRED: penanda sah tetapi lebih tua dari 2 jam. Ini hampir pasti orang sungguhan yang membiarkan tab terbuka, jadi pemanggil
 *    mengembalikannya ke form dengan isian utuh dan pesan ramah (EXPIRED_MESSAGE), bukan membuang isiannya diam-diam.
 */
final class FormGuard
{
    public const OK = 'ok';
    public const BOT = 'bot';
    public const EXPIRED = 'expired';

    public const MIN_FILL_SECONDS = 2;

    /** Umur maksimal penanda waktu: 2 jam. */
    public const MAX_AGE_SECONDS = 7200;

    public const EXPIRED_MESSAGE = 'Formulir ini sudah terlalu lama terbuka, jadi perlu dikirim ulang demi keamanan. Isian Anda tetap tersimpan: periksa, lalu kirim sekali lagi.';

    /**
     * Penanda waktu mulai isi. Setelah galat validasi formulir dimuat ulang: pertahankan penanda PERTAMA bila masih sah (tidak rusak,
     * tidak di masa depan, belum kedaluwarsa), supaya pengisi yang langsung memperbaiki isian tidak ditolak diam-diam. Selain itu
     * terbitkan yang baru.
     */
    public static function mark(Request $request): string
    {
        $old = $request->old('_started');

        if (is_string($old) && $old !== '') {
            $at = self::decode($old);

            if ($at !== null && $at > 0 && $at <= now()->timestamp && now()->timestamp - $at <= self::MAX_AGE_SECONDS) {
                return $old;
            }
        }

        return Crypt::encryptString((string) now()->timestamp);
    }

    /** @return self::OK|self::BOT|self::EXPIRED */
    public static function check(Request $request): string
    {
        if (filled($request->input('website'))) {
            return self::BOT;
        }

        $started = self::decode((string) $request->input('_started'));

        if ($started === null) {
            return self::BOT; // tanpa penanda waktu yang sah = bukan dari formulir kita
        }

        $age = now()->timestamp - $started;

        if ($age < self::MIN_FILL_SECONDS) {
            return self::BOT;
        }

        return $age > self::MAX_AGE_SECONDS ? self::EXPIRED : self::OK;
    }

    /** Bot (honeypot terisi, penanda hilang/rusak/terlalu baru). Penanda kedaluwarsa BUKAN bot: lihat check(). */
    public static function looksLikeBot(Request $request): bool
    {
        return self::check($request) === self::BOT;
    }

    private static function decode(string $token): ?int
    {
        try {
            return (int) Crypt::decryptString($token);
        } catch (\Throwable) {
            return null;
        }
    }
}
