<?php

use App\Http\Controllers\Api\CertificateApiController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application.
|
*/

Route::prefix('v1')->group(function () {
    // Public endpoints (no auth required)
    Route::get('certificates/validate/{uuid}', [CertificateApiController::class, 'validate'])
        ->name('api.certificates.validate');

    // Protected endpoints (requires Sanctum token)
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('certificates', [CertificateApiController::class, 'index'])
            ->name('api.certificates.index');
        
        Route::get('certificates/user/{userId}', [CertificateApiController::class, 'byUser'])
            ->name('api.certificates.byUser');
        
        Route::get('certificates/{id}', [CertificateApiController::class, 'show'])
            ->name('api.certificates.show');
        
        Route::get('certificates/{id}/download', [CertificateApiController::class, 'download'])
            ->name('api.certificates.download');
        
        Route::post('certificates', [CertificateApiController::class, 'store'])
            ->name('api.certificates.store');
        
        Route::post('certificates/issue', [CertificateApiController::class, 'issue'])
            ->name('api.certificates.issue');
    });
});
