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

        // Paket D (D7): Laravel mengurutkan ulang middleware rute menurut daftar prioritas, dan ThrottleRequests ada di daftar itu
        // sedangkan middleware kita tidak, sehingga throttle bisa melompati penjaga GET /api/v1/auth. Daftarkan penjaga tepat
        // sebelum throttle supaya GET yang sudah dimatikan (API_AUTH_ALLOW_GET=false) tidak menghabiskan anggaran throttle.
        $middleware->prependToPriorityList(
            before: \Illuminate\Routing\Middleware\ThrottleRequests::class,
            prepend: \App\Http\Middleware\DeprecatedApiAuthGet::class,
        );

        $middleware->validateCsrfTokens(except: [
            'api/*',
            'api/midtrans/callback',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
