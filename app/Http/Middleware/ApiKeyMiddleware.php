<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApiKeyMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $provided = (string) $request->header('X-API-KEY', '');
        $expected = (string) config('services.lms.api_key', '');

        if ($expected === '') {
            // Fail closed: kunci server belum dikonfigurasi -> tolak semua, dan beri jejak di log.
            \Log::error('LMS_API_KEY belum dikonfigurasi; semua request API ber-API-key ditolak.');
        }

        if ($expected === '' || $provided === '' || !hash_equals($expected, $provided)) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak diizinkan. API key tidak valid atau tidak ada.',
            ], 401);
        }

        return $next($request);
    }
}
