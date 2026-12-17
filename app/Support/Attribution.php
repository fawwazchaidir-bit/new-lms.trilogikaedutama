<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Paket E (E1 butir 6): atribusi iklan. Parameter UTM, fbclid, dan gclid ditangkap ke session saat halaman program
 * (atau checkout) dibuka, lalu disalin ke transaksi saat dibuat (transactions.attribution), supaya pembelian yang
 * selesai lewat beberapa halaman (login, magic link, layar 3) tetap bisa dikaitkan ke iklannya. Dipakai laporan,
 * E2 (Meta) dan E3 (Google).
 *
 * Hanya kunci di daftar putih dan hanya string pendek; isi lain di query string diabaikan.
 */
final class Attribution
{
    public const KEYS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'fbclid', 'gclid'];

    private const SESSION_KEY = 'program.attribution';

    /** Tangkap dari query string. Parameter baru menimpa yang lama (klik iklan terakhir yang dihitung). */
    public static function capture(Request $request): void
    {
        $found = [];

        foreach (self::KEYS as $key) {
            $value = $request->query($key);

            if (is_string($value) && $value !== '') {
                $found[$key] = mb_substr(trim($value), 0, 255);
            }
        }

        if ($found !== [] && $request->hasSession()) {
            $request->session()->put(self::SESSION_KEY, $found);
        }
    }

    /** @return array<string, string>|null null bila tidak ada atribusi */
    public static function current(?Request $request = null): ?array
    {
        $request ??= request();
        $data = $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null;

        return is_array($data) && $data !== [] ? $data : null;
    }
}
