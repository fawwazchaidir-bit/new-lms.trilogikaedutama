<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Paket D (D7): penjaga rute lama GET /api/v1/auth, yang menerima email dan kata sandi lewat URL (tercatat di log akses server).
 *
 * Dipasang HANYA pada rute GET dan HARUS berjalan SEBELUM `throttle:5,1`, karena:
 *  1. Saat API_AUTH_ALLOW_GET=false, kredensial di URL tidak boleh diproses sama sekali (tanpa validasi, tanpa pencarian user,
 *     tanpa Hash::check, tanpa token). Gerbang di sini menolak lebih dulu dengan 405.
 *  2. Kunci throttle `throttle:5,1` bersifat per IP (tanpa awalan rute), jadi GET yang sudah dimatikan tidak boleh menghabiskan
 *     anggaran POST dari IP yang sama (mis. server web utama di belakang NAT yang sama).
 *  3. Header `Deprecation: true` harus ikut pada SEMUA respons GET, termasuk 405, 422 (dibuat exception handler), dan 429 (throttle),
 *     yang tidak terjangkau bila header hanya dipasang di controller.
 *
 * Urutan: menaruhnya di depan `throttle:5,1` pada ->middleware([...]) saja TIDAK cukup. Laravel mengurutkan ulang middleware rute
 * menurut daftar prioritas, ThrottleRequests ada di daftar itu sedangkan kelas ini tidak, sehingga throttle melompat ke depan.
 * Karena itu kelas ini didaftarkan lewat prependToPriorityList() di bootstrap/app.php (dijaga oleh tes urutan middleware).
 *
 * Pencatatan `api.auth.get_used` sengaja ada di AuthController (setelah throttle), sehingga jumlah barisnya dibatasi throttle
 * dan tidak bisa dipakai membanjiri log.
 */
class DeprecatedApiAuthGet
{
    /**
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Nilai config bisa berupa string ("false", "0", kosong) bila diisi tidak lewat config/services.php; baca sebagai boolean ketat.
        if (! filter_var(config('services.api_auth.allow_get', true), FILTER_VALIDATE_BOOLEAN)) {
            $response = response()->json([
                'status' => 'error',
                'message' => 'Gunakan POST',
            ], 405, ['Allow' => 'POST']);
        } else {
            $response = $next($request);
        }

        $response->headers->set('Deprecation', 'true');

        return $response;
    }
}
