<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Kewenangan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        // Paket D (D7): rute GET lama (kata sandi di URL) diukur dulu sebelum dihapus. Catat HANYA IP dan user_agent:
        // jangan pernah email, kata sandi, query string, atau URL penuh (semuanya bisa memuat kredensial).
        // Header Deprecation dan penolakan 405 (API_AUTH_ALLOW_GET=false) ada di middleware DeprecatedApiAuthGet.
        if (! $request->isMethod('POST')) {
            Log::warning('api.auth.get_used', [
                'ip' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 200, ''),
            ]);
        }

        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $user = User::where('email', $credentials['email'])->first();

        // Selalu jalankan Hash::check (hash dummy bila user tidak ada) agar waktu respons seragam.
        $dummyHash = '$2y$12$j0ZUS1GSKbBf11TgxIEMoe167t.DTJtJpbmsKC.gRlCPneJ1MC6/a';
        $passwordOk = Hash::check($credentials['password'], $user?->password ?? $dummyHash);

        // Satu pesan generik untuk SEMUA kegagalan: email tak terdaftar, password salah, bukan admin, akun nonaktif.
        // L-13b: Kewenangan::admin() false bagi akun nonaktif; superadmin memegang peran admin sehingga tetap lolos.
        if (!$user || !$passwordOk || !Kewenangan::admin($user)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Invalid credentials',
            ], 401);
        }

        $token = $user->createToken('api_token')->plainTextToken;

        return response()->json([
            'status' => 'success',
            'message' => 'Login successfully',
            'token' => $token,
        ], 200);
    }
}
