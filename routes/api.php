<?php

// use App\Http\Controllers\Api\CertificateApiController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application.
|
*/

Route::prefix('v1')->middleware('api.key')->group(function () {
    // Public endpoints (no auth required)
    // Route::get('certificates/validate/{uuid}', [CertificateApiController::class, 'validate'])
    //    ->name('api.certificates.validate')
    //    ->withoutMiddleware('api.key'); // Contoh jika ingin mengecualikan
    
    // TEMPORARY: Debugging 404
    Route::post('enroll', [App\Http\Controllers\Api\EnrollmentApiController::class, 'store'])
        ->name('api.enroll.store');

    // Reset Password for enrolled users
    Route::post('reset-password', [App\Http\Controllers\Api\EnrollmentApiController::class, 'resetPassword'])
        ->name('api.reset-password');


    // Course Routes
    Route::get('courses', [App\Http\Controllers\Api\CourseApiController::class, 'index'])
        ->name('api.courses.index');
    Route::get('courses/{id}', [App\Http\Controllers\Api\CourseApiController::class, 'show'])
        ->name('api.courses.show');

    // Protected endpoints (requires Sanctum token)
    Route::middleware('auth:sanctum')->group(function () {
        // ... routes requiring user authentication ...
    });
});
