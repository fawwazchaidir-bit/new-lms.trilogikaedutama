<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Paket D6: header keamanan untuk SEMUA respons yang dilihat browser: halaman, unduhan PDF, Livewire, redirect,
 * dan galat (404 untuk URL yang tidak cocok rute, 405, 419 CSRF, 503 pemeliharaan, 413), juga /up.
 *
 * Didaftarkan sebagai middleware GLOBAL PERTAMA (bootstrap/app.php), bukan di grup `web`: 404 untuk URL yang tidak
 * cocok rute dan respons middleware global (pemeliharaan, batas ukuran POST) tidak pernah melewati grup `web`.
 * Pipeline kernel mengubah galat menjadi respons di setiap lapisan, jadi lapisan terluar ini melihat semuanya.
 * Urutannya dikunci oleh SecurityHeadersTest.
 *
 * Tidak dipasang di `api/*` (termasuk 404-nya): API hanya JSON server-ke-server, tidak pernah dirender atau
 * dibingkai browser.
 *
 * Catatan nilai (jangan diubah tanpa menguji ulang embed YouTube dan Midtrans Snap):
 * - Referrer-Policy sengaja BUKAN `no-referrer`: embed YouTube Unlisted membutuhkan referer berupa
 *   asal-usul (origin); `no-referrer` memicu galat pemutar (kode 153).
 * - X-Frame-Options hanya mengatur siapa yang boleh membingkai halaman LMS. Pop-up Midtrans Snap dan
 *   iframe YouTube adalah halaman milik mereka yang dibingkai DI DALAM LMS, jadi tidak terpengaruh.
 * - Permissions-Policy hanya mematikan fitur yang tidak dipakai LMS. Jangan menambahkan `fullscreen`,
 *   `autoplay`, `encrypted-media`, atau `picture-in-picture`: iframe YouTube memintanya lewat atribut `allow`.
 * - Content-Security-Policy sengaja tidak ada (Livewire/Alpine inline, Midtrans Snap, YouTube): butuh
 *   rancangan terpisah.
 */
class SecurityHeaders
{
    /** @var array<string, string> */
    public const HEADERS = [
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'SAMEORIGIN',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->is('api/*')) {
            return $response;
        }

        foreach (self::HEADERS as $name => $value) {
            // Header yang sudah dikirim controller (mis. nosniff pada PDF/unduhan) dibiarkan, supaya
            // tidak ganda dan controller tetap bisa memperketat nilainya.
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}
