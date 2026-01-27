<?php

// use App\Http\Controllers\Api\CertificateApiController;
use App\Http\Controllers\Api\AuthController;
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
    Route::get('/auth', [AuthController::class, 'login']);
    // Public endpoints (no auth required)
    // Route::get('certificates/validate/{uuid}', [CertificateApiController::class, 'validate'])
    //    ->name('api.certificates.validate');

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
        // Enrollment (Moved to public for debugging)
        // Route::post('enroll', [App\Http\Controllers\Api\EnrollmentApiController::class, 'store'])
        //     ->name('api.enroll.store');

        // Certificate Routes (Temporarily disabled - Controller missing)
        /*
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
        */
    });
});
