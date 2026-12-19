<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AlumniCodeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Paket E (E13): API kode alumni untuk checkout WEB UTAMA (server ke server, middleware `api.key` dan pembatas laju di rute).
 *
 * Respons tidak pernah memuat data pribadi (tanpa nama, email, atau ID pengguna): hanya status, persen, masa berlaku, dan nama
 * program asal. `redeem` idempoten: referensi pesanan yang sama boleh mengulang, referensi lain ditolak (409).
 */
class AlumniCodeApiController extends Controller
{
    public function __construct(private AlumniCodeService $codes) {}

    /** POST /api/v1/alumni-codes/validate  { code } */
    public function validateCode(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:40']]);

        // Kode yang tidak dikenal tetap 200 dengan valid=false: pemanggil menampilkannya sebagai "kode tidak berlaku".
        return response()->json(['success' => true] + $this->codes->validate($data['code']), 200, ['Cache-Control' => 'no-store']);
    }

    /** POST /api/v1/alumni-codes/redeem  { code, reference } */
    public function redeem(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40'],
            'reference' => ['required', 'string', 'min:3', 'max:120'],
        ]);

        $result = $this->codes->redeem($data['code'], $data['reference'], AlumniCodeService::REDEEMED_BY_API);

        $http = match ($result['status']) {
            'redeemed' => 200,
            'not_found' => 404,
            'expired' => 410,
            default => 409,   // already_redeemed: dipakai pesanan lain
        };

        return response()->json([
            'success' => $result['ok'],
            'status' => $result['status'],
            'repeated' => $result['repeated'],
            'percent' => $result['percent'],
            'expires_at' => $result['expires_at'],
            'program' => $result['program'],
        ], $http, ['Cache-Control' => 'no-store']);
    }
}
