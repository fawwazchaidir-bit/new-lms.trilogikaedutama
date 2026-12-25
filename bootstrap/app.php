<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
            'api.key' => \App\Http\Middleware\ApiKeyMiddleware::class,
        ]);

        // Paket D6: header keamanan di middleware global PERTAMA (terluar), bukan di grup web: 404 untuk URL yang tidak
        // cocok rute, /up, serta galat middleware global (503 pemeliharaan, 413) tidak melewati grup web. 419 CSRF
        // (middleware grup web) tetap membawanya karena SecurityHeaders membungkus semuanya. Pengecualian api/*
        // ada di dalam middleware. Urutan dijaga SecurityHeadersTest.
        $middleware->prepend(\App\Http\Middleware\SecurityHeaders::class);
        // Paket D (D7): Laravel mengurutkan ulang middleware rute menurut daftar prioritas, dan ThrottleRequests ada di daftar itu
        // sedangkan middleware kita tidak, sehingga throttle bisa melompati penjaga GET /api/v1/auth. Daftarkan penjaga tepat
        // sebelum throttle supaya GET yang sudah dimatikan (API_AUTH_ALLOW_GET=false) tidak menghabiskan anggaran throttle.
        $middleware->prependToPriorityList(
            before: \Illuminate\Routing\Middleware\ThrottleRequests::class,
            prepend: \App\Http\Middleware\DeprecatedApiAuthGet::class,
        );

        // Paket E (E2): cookie yang dipasang JavaScript/Pixel (persetujuan, fbp/fbc, _ga) bukan cookie terenkripsi Laravel;
        // tanpa pengecualian ini EncryptCookies membuangnya dan server tidak bisa membaca persetujuan pembeli.
        $middleware->encryptCookies(except: ['te_consent', '_fbp', '_fbc', '_ga']);
        // Audit E3-1: `_ga_<ID-STREAM>` (session GA4) juga tidak terenkripsi; wildcard ditangani middleware turunan.
        $middleware->replaceInGroup('web', \Illuminate\Cookie\Middleware\EncryptCookies::class, \App\Http\Middleware\EncryptCookies::class);

        // L-13b: akun yang dinonaktifkan diputus pada permintaan web berikutnya (termasuk /livewire/update), apa pun driver sesinya.
        $middleware->web(append: [\App\Http\Middleware\TolakAkunNonaktif::class]);

        $middleware->validateCsrfTokens(except: [
            'api/*',
            'api/midtrans/callback',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Paket E (E1, audit E1-4): batas percobaan checkout tamu dan tautan masuk tampil sebagai pesan ramah di halaman
        // (isian tetap terisi), bukan halaman 429 polos yang membuat pembeli kehilangan arah.
        $exceptions->render(function (\Illuminate\Http\Exceptions\ThrottleRequestsException $e, \Illuminate\Http\Request $request) {
            $route = $request->route();

            if ($request->expectsJson() || ! $route || ! in_array($route->getName(), ['checkout.guest', 'login.link', 'inhouse.store'], true)) {
                return null;
            }

            $wait = \App\Support\EmailThrottle::waitText((int) ($e->getHeaders()['Retry-After'] ?? 60));
            $message = 'Terlalu banyak percobaan. Coba lagi dalam '.$wait.'.';

            if ($route->getName() === 'checkout.guest') {
                $course = $route->parameter('course');
                $slug = $course instanceof \App\Models\Course ? $course->slug : (string) $course;

                return redirect()->route('checkout.show', $slug)->withInput($request->except(['_token', 'website']))->withErrors(['throttle' => $message]);
            }

            if ($route->getName() === 'inhouse.store') {
                $course = $route->parameter('course');
                $slug = $course instanceof \App\Models\Course ? $course->slug : (string) $course;

                return redirect()->route('inhouse.create', $slug)->withInput($request->except(['_token', 'website']))->withErrors(['throttle' => $message]);
            }

            return back()->withInput($request->except(['_token']))->withErrors(['throttle' => $message]);
        });
    })->create();
