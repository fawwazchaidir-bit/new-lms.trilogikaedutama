<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Paket E (E2, 3.1): persetujuan cookie pembeli. Cookie pihak pertama `te_consent` ("granted" atau "denied") dipasang oleh
 * banner (resources/js/tracking.js) dan dibaca server saat transaksi dibuat, untuk memutuskan apakah CAPI boleh membawa
 * data pencocokan. Cookie ini dikecualikan dari enkripsi (bootstrap/app.php) karena dipasang oleh JavaScript.
 */
final class Consent
{
    public static function granted(?Request $request = null): bool
    {
        $request ??= request();

        return $request->cookie((string) config('tracking.consent.cookie')) === 'granted';
    }

    /**
     * Data pencocokan Meta untuk transaksi baru (disimpan di transactions.attribution.meta), HANYA bila ada persetujuan:
     * fbp/fbc dari cookie (fbc dirakit dari fbclid bila cookie belum ada), IP, dan user agent permintaan pembuatan transaksi.
     *
     * @return array<string, string>
     */
    public static function matchingData(?Request $request = null, ?array $attribution = null): array
    {
        $request ??= request();

        if (! self::granted($request)) {
            return [];
        }

        $fbc = $request->cookie('_fbc');
        if (! is_string($fbc) || $fbc === '') {
            $fbclid = $attribution['fbclid'] ?? null;
            $fbc = is_string($fbclid) && $fbclid !== '' ? 'fb.1.'.(int) (microtime(true) * 1000).'.'.$fbclid : null;
        }

        return array_filter([
            'fbp' => self::clean($request->cookie('_fbp')),
            'fbc' => self::clean($fbc),
            'ip' => $request->ip(),
            'ua' => mb_substr((string) $request->userAgent(), 0, 400) ?: null,
        ], fn ($v) => is_string($v) && $v !== '');
    }

    private static function clean(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[A-Za-z0-9._\-]{1,255}$/', $value) === 1 ? $value : null;
    }

    /**
     * client_id GA4 dari cookie `_ga` ("GA1.1.123456789.1700000000" -> "123456789.1700000000"), HANYA bila ada persetujuan.
     * Disimpan di transactions.attribution.google.client_id supaya `purchase` sisi server (Measurement Protocol) bisa
     * dikaitkan ke sesi iklan pembeli walau ia tidak kembali ke halaman sukses.
     */
    public static function googleClientId(?Request $request = null): ?string
    {
        $request ??= request();

        if (! self::granted($request)) {
            return null;
        }

        $ga = $request->cookie('_ga');

        return is_string($ga) && preg_match('/^GA\d\.\d+\.(\d{1,12}\.\d{1,12})$/', $ga, $m) === 1 ? $m[1] : null;
    }
}
