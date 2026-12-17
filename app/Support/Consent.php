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

    /**
     * Audit E2: selaraskan transaksi PENDING yang dipakai ulang dengan persetujuan cookie SAAT INI. Pembeli yang menarik
     * persetujuan (atau membuka tautan bayar di peramban lain tanpa persetujuan) tidak boleh terus membawa data pencocokan
     * yang disimpan sewaktu transaksi dibuat: marketing_consent jadi false dan atribusi bagian pelacakan (meta, google)
     * dibuang. Sebaliknya pembeli yang kini menyetujui mendapat data pencocokan dari permintaan ini. UTM tetap
     * (bukan data pribadi). Tidak menyentuh kolom uang; penulisan senyap.
     */
    public static function sync(\App\Models\Transaction $transaction, ?Request $request = null): void
    {
        if ($transaction->status !== 'pending') {
            return;
        }

        $request ??= request();
        $attribution = (array) ($transaction->attribution ?? []);

        if (self::granted($request)) {
            if ($transaction->marketing_consent === true && ! empty($attribution['meta'])) {
                return;
            }

            $meta = self::matchingData($request, $attribution);
            if ($meta !== []) {
                $attribution['meta'] = $meta;
            }

            $transaction->forceFill(['marketing_consent' => true, 'attribution' => $attribution !== [] ? $attribution : null])->saveQuietly();

            return;
        }

        if ($transaction->marketing_consent === false && ! array_intersect_key($attribution, array_flip(self::CONSENT_GATED))) {
            return;
        }

        $attribution = array_diff_key($attribution, array_flip(self::CONSENT_GATED));
        $transaction->forceFill(['marketing_consent' => false, 'attribution' => $attribution !== [] ? $attribution : null])->saveQuietly();
    }

    /** Bagian atribusi yang hanya boleh disimpan bila pembeli menyetujui cookie. */
    private const CONSENT_GATED = ['meta', 'google'];

    private static function clean(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[A-Za-z0-9._\-]{1,255}$/', $value) === 1 ? $value : null;
    }
}
