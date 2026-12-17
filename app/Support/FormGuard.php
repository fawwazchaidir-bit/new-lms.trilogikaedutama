<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

/**
 * Paket E (E8): penjaga anti-bot formulir publik, pola yang sama dengan checkout tamu (E1): penanda waktu terenkripsi dan
 * honeypot "website". Permintaan yang tampak bot ditolak DIAM-DIAM (tanpa pesan) oleh pemanggil supaya bot tidak belajar apa
 * yang gagal. Dipakai formulir In-House; checkout tamu memiliki salinannya sendiri (tidak diubah).
 */
final class FormGuard
{
    public const MIN_FILL_SECONDS = 2;

    /**
     * Penanda waktu mulai isi. Setelah galat validasi formulir dimuat ulang: pertahankan penanda PERTAMA (bila sah) supaya pengisi
     * yang langsung memperbaiki isian tidak ditolak diam-diam.
     */
    public static function mark(Request $request): string
    {
        $old = $request->old('_started');

        if (is_string($old) && $old !== '') {
            try {
                $at = (int) Crypt::decryptString($old);

                if ($at > 0 && $at <= now()->timestamp) {
                    return $old;
                }
            } catch (\Throwable) {
                // penanda rusak: terbitkan yang baru
            }
        }

        return Crypt::encryptString((string) now()->timestamp);
    }

    /** Bot: honeypot terisi, atau penanda waktu hilang/rusak/terlalu baru. */
    public static function looksLikeBot(Request $request): bool
    {
        if (filled($request->input('website'))) {
            return true;
        }

        try {
            $started = (int) Crypt::decryptString((string) $request->input('_started'));
        } catch (\Throwable) {
            return true; // tanpa penanda waktu yang sah = bukan dari formulir kita
        }

        return now()->timestamp - $started < self::MIN_FILL_SECONDS;
    }
}
