<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Paket D6: header keamanan untuk semua respons grup `web` (halaman, unduhan PDF, Livewire).
 *
 * Tidak dipasang di `api/*`: API hanya JSON server-ke-server, tidak pernah dirender atau dibingkai browser.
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
