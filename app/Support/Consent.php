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
            $updated = $attribution;

            if (empty($updated['meta']) && ($meta = self::matchingData($request, $attribution)) !== []) {
                $updated['meta'] = $meta;
            }

            // client_id / session_id GA4 yang belum tersimpan (cookie GA baru ada setelah persetujuan) dilengkapi.
            foreach (self::googleIds($request) as $key => $value) {
                if (empty($updated['google'][$key])) {
                    $updated['google'][$key] = $value;
                }
            }

            if ($transaction->marketing_consent === true && $updated === $attribution) {
                return;
            }

            $transaction->forceFill(['marketing_consent' => true, 'attribution' => $updated !== [] ? $updated : null])->saveQuietly();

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

    /**
     * client_id dan session_id GA4 untuk `purchase` sisi server (Measurement Protocol), HANYA bila ada persetujuan.
     *
     *  - client_id dari cookie `_ga` ("GA1.1.123456789.1700000000" -> "123456789.1700000000");
     *  - session_id dari cookie `_ga_<ID-STREAM>` (ID-STREAM = Measurement ID tanpa "G-"): format lama
     *    "GS1.1.<waktu-mulai-sesi>.<n>.…" -> segmen ketiga; format baru "GS2.1.s<waktu-mulai-sesi>$o1$g1…" -> angka setelah "s".
     *
     * Tanpa session_id pembelian server cenderung tercatat "direct/unassigned" dan tidak dikreditkan ke klik iklan
     * (audit E3-1). Disimpan di transactions.attribution.google.
     *
     * @return array{client_id?: string, session_id?: string}
     */
    public static function googleIds(?Request $request = null): array
    {
        $request ??= request();

        if (! self::granted($request)) {
            return [];
        }

        $ids = [];
        $ga = $request->cookie('_ga');

        if (is_string($ga) && preg_match('/^GA\d\.\d+\.(\d{1,12}\.\d{1,12})$/', $ga, $m) === 1) {
            $ids['client_id'] = $m[1];
        }

        $measurementId = (string) config('tracking.google.ga4_measurement_id');
        $stream = str_starts_with($measurementId, 'G-') ? substr($measurementId, 2) : $measurementId;

        if ($stream !== '' && preg_match('/^[A-Za-z0-9]{4,20}$/', $stream) === 1) {
            $session = $request->cookie('_ga_'.$stream);

            if (is_string($session) && (preg_match('/^GS1\.\d\.(\d{9,12})\./', $session, $m) === 1 || preg_match('/^GS2\.\d\.s(\d{9,12})(?:\$|$)/', $session, $m) === 1)) {
                $ids['session_id'] = $m[1];
            }
        }

        return $ids;
    }

    /** client_id GA4 (kompatibel dengan pemanggil lama). */
    public static function googleClientId(?Request $request = null): ?string
    {
        return self::googleIds($request)['client_id'] ?? null;
    }
}
