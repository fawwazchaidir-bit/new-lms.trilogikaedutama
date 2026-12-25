<?php

// use App\Http\Controllers\Api\CertificateApiController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Middleware\DeprecatedApiAuthGet;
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
    // 1. Public Routes (No Auth / User Login)
    // DEPRECATED: password di URL. DeprecatedApiAuthGet WAJIB berjalan sebelum throttle (prioritasnya diatur di bootstrap/app.php;
    // lihat penjelasan di kelasnya). Rute ini dihapus di PR lanjutan D7.
    Route::get('/auth', [AuthController::class, 'login'])->middleware([DeprecatedApiAuthGet::class, 'throttle:5,1']);
    Route::post('/auth', [AuthController::class, 'login'])->middleware('throttle:5,1');
    
    // Route::get('certificates/validate/{uuid}', [CertificateApiController::class, 'validate'])
    //    ->name('api.certificates.validate');
    
    // 2. Server-to-Server Integration (Protected by API Key)
    // Used for synchronization from Main Web to LMS
    Route::middleware('api.key')->group(function() {
        // Enroll User from Main Web
        Route::post('enroll', [App\Http\Controllers\Api\EnrollmentApiController::class, 'store'])
            ->name('api.enroll.store');
    
        // Paket E (E13): kode alumni untuk checkout web utama (tanpa data pribadi; dibatasi 60/menit per IP, satu penghitung untuk kedua rute).
        Route::post('alumni-codes/validate', [App\Http\Controllers\Api\AlumniCodeApiController::class, 'validateCode'])
            ->middleware('throttle:60,1,alumni-codes')->name('api.alumni-codes.validate');
        Route::post('alumni-codes/redeem', [App\Http\Controllers\Api\AlumniCodeApiController::class, 'redeem'])
            ->middleware('throttle:60,1,alumni-codes')->name('api.alumni-codes.redeem');

        // Reset Password from Main Web
        Route::post('reset-password', [App\Http\Controllers\Api\EnrollmentApiController::class, 'resetPassword'])
            ->name('api.reset-password');
            
        // Sync Courses to Main Web
        Route::get('courses', [App\Http\Controllers\Api\CourseApiController::class, 'index'])
            ->name('api.courses.index');
        Route::get('courses/{id}', [App\Http\Controllers\Api\CourseApiController::class, 'show'])
            ->name('api.courses.show');
    });

    // 3. Authenticated User Routes (Access Token / Sanctum)
    Route::middleware('auth:sanctum')->group(function () {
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
