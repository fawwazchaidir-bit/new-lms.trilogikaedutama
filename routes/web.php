<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PromoController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $featuredCourses = \Illuminate\Support\Facades\Cache::remember('featured_courses', 1800, function () {
        return \App\Models\Course::with('category')
            ->where('status', 'published')
            ->latest()
            ->take(6)
            ->get();
    });
    return view('welcome', compact('featuredCourses'));
});

Route::get('/about', function () {
    return view('about');
})->name('about');

// Help Center public route
Route::get('/help-center', \App\Livewire\HelpCenter\Index::class)->name('help-center.index');

// Public Course Routes
Route::get('/courses', [App\Http\Controllers\CourseController::class, 'index'])->name('courses.index');
Route::get('/courses/{slug}', [App\Http\Controllers\CourseController::class, 'show'])->name('courses.show');
Route::get('/promos/{slug}', [PromoController::class, 'show'])->name('promos.show');

Route::get('/dashboard', function () {
    return view('dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware(['auth', 'verified'])->group(function () {
    // Classroom Route
    Route::get('/courses/{course:slug}/learn/{lesson?}', \App\Livewire\Classroom\Show::class)->name('classroom.show');

    // Lesson Document (serve PDF from private storage)
    Route::get('/lesson-document/{lesson}', [App\Http\Controllers\LessonDocumentController::class, 'show'])->name('lesson.document');

    // Lesson Task Download (serve task files securely from private storage)
    Route::get('/lesson-task-download/{lesson}', [App\Http\Controllers\LessonTaskDownloadController::class, 'download'])->name('lesson.task.download');

    // Final Submission Download (private storage, owner/admin/course instructor only)
    Route::get('/submissions/{submission}/download', \App\Http\Controllers\SubmissionDownloadController::class)->name('submission.download');

    // Course Completion Page
    Route::get('/courses/{course:slug}/completed', \App\Livewire\Course\Completion::class)->name('course.completed');

    // Admin & Instructor Dashboard
    Route::get('/admin/dashboard', \App\Livewire\Admin\Dashboard::class)->name('admin.dashboard')->middleware(['role:admin|instructor']);

    // Routes accessible by both Admin and Instructor
    Route::prefix('admin')->name('admin.')->middleware(['role:admin|instructor'])->group(function () {
        // Categories Management (Livewire)
        Route::get('categories', \App\Livewire\Admin\CategoryManager::class)->name('categories.index');

        // Courses Management
        Route::get('courses', \App\Livewire\Admin\CourseManager::class)->name('courses.index');
        Route::get('courses/{course}/curriculum', \App\Livewire\Admin\CourseCurriculum::class)->name('courses.curriculum');
        // Courses Management (Legacy Controllers - Replaced by Livewire)
        // Route::get('courses', \App\Livewire\Admin\CourseManager::class)->name('courses.index'); // Already Defined above
        Route::get('courses/{course}/edit', [App\Http\Controllers\Admin\CourseController::class, 'edit'])->name('courses.edit');
        /*
        Route::get('courses/create', [App\Http\Controllers\Admin\CourseController::class, 'create'])->name('courses.create');
        Route::post('courses', [App\Http\Controllers\Admin\CourseController::class, 'store'])->name('courses.store');
        Route::put('courses/{course}', [App\Http\Controllers\Admin\CourseController::class, 'update'])->name('courses.update');
        Route::delete('courses/{course}', [App\Http\Controllers\Admin\CourseController::class, 'destroy'])->name('courses.destroy');
        */

        // Module routes (nested under courses)
        /*
        Route::post('courses/{course}/modules', [App\Http\Controllers\Admin\ModuleController::class, 'store'])->name('modules.store');
        Route::put('courses/{course}/modules/{module}', [App\Http\Controllers\Admin\ModuleController::class, 'update'])->name('modules.update');
        Route::delete('courses/{course}/modules/{module}', [App\Http\Controllers\Admin\ModuleController::class, 'destroy'])->name('modules.destroy');
        */

        // Lesson routes (nested under modules)
        /*
        Route::get('courses/{course}/modules/{module}/lessons/create', [App\Http\Controllers\Admin\LessonController::class, 'create'])->name('lessons.create');
        Route::post('courses/{course}/modules/{module}/lessons', [App\Http\Controllers\Admin\LessonController::class, 'store'])->name('lessons.store');
        Route::get('courses/{course}/modules/{module}/lessons/{lesson}/edit', [App\Http\Controllers\Admin\LessonController::class, 'edit'])->name('lessons.edit');
        Route::put('courses/{course}/modules/{module}/lessons/{lesson}', [App\Http\Controllers\Admin\LessonController::class, 'update'])->name('lessons.update');
        Route::delete('courses/{course}/modules/{module}/lessons/{lesson}', [App\Http\Controllers\Admin\LessonController::class, 'destroy'])->name('lessons.destroy');
        */

        // Lesson Quiz Questions
        Route::get('lessons/{lesson}/questions', \App\Livewire\Admin\QuestionManager::class)->name('lessons.questions');

        // Course Submissions Management
        Route::get('courses/{course}/submissions', \App\Livewire\Admin\SubmissionManager::class)->name('courses.submissions');

        // Post-Test Management
        Route::get('courses/{course}/post-test', \App\Livewire\Admin\PostTestManager::class)->name('courses.post-test');

        // Pre-Test Management
        Route::get('courses/{course}/pre-test', \App\Livewire\Admin\PreTestManager::class)->name('courses.pre-test');

        // Course Grades Viewer
        // Course Grades Viewer
        Route::get('courses/{course}/grades', \App\Livewire\Admin\CourseGradeViewer::class)->name('courses.grades');

        // Help Center Management
        Route::get('help-center/categories', \App\Livewire\Admin\HelpCenter\CategoryManager::class)->name('help.categories');
        Route::get('help-center/articles', \App\Livewire\Admin\HelpCenter\ArticleManager::class)->name('help.articles');

        // Bundle Management (disabled - belum diminta atasan)
        // Route::get('bundles', \App\Livewire\Admin\BundleManager::class)->name('bundles.index');

        // Promo Code Management (disabled - belum diminta atasan)
        Route::get('promo-codes', \App\Livewire\Admin\PromoCodeManager::class)->name('promo-codes.index');

        // Transaction / Payment Management
        Route::get('transactions', \App\Livewire\Admin\TransactionManager::class)->name('transactions.index');
    });

    // Routes only accessible by Admin
    Route::prefix('admin')->name('admin.')->middleware(['role:admin'])->group(function () {
        // User Management (Admin only)
        Route::get('users', \App\Livewire\Admin\UserManager::class)->name('users.index');

        // Manual Enrollment (Admin only)
        Route::get('enrollments', \App\Livewire\Admin\ManualEnrollment::class)->name('enrollments.index');
        Route::get('users/create', function () {
            return redirect()->route('admin.users.index');
        })->name('users.create');
        Route::get('users/{user}/edit', function () {
            return redirect()->route('admin.users.index');
        })->name('users.edit');

        // Notification Settings (disabled - belum diminta atasan)
        // Route::get('notification-settings', function () {
        //     return view('admin.notification-settings');
        // })->name('notification-settings');
    });


});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Checkout Routes
    Route::get('/checkout/{course:slug}', [App\Http\Controllers\CheckoutController::class, 'show'])->name('checkout.show');
    Route::get('/checkout/bundle/{bundle:slug}', [App\Http\Controllers\CheckoutController::class, 'showBundle'])->name('checkout.bundle');
    Route::get('/checkout/success/{transaction:code}', [App\Http\Controllers\CheckoutController::class, 'success'])->name('checkout.success');

    // Promo Code AJAX
    Route::post('/promo/validate', [App\Http\Controllers\CheckoutController::class, 'validatePromo'])->name('promo.validate');
    Route::post('/promo/remove', [App\Http\Controllers\CheckoutController::class, 'removePromo'])->name('promo.remove');

    // Payment (New)
    Route::get('/payment/{transaction:code}', \App\Livewire\Payment\Show::class)->name('payment.show');
});

// Midtrans Webhook (no auth required, uses signature verification)
Route::post('/api/midtrans/callback', [App\Http\Controllers\Api\MidtransWebhookController::class, 'handle'])->name('midtrans.callback');

// Certificate Validation (public - no auth required)
Route::get('/certificate/validate/{uuid?}', \App\Livewire\Certificate\Validate::class)->name('certificate.validate');
Route::get('/certificate/{certificate:uuid}/pdf', [App\Http\Controllers\CertificatePdfController::class, 'download'])->name('certificate.pdf');
Route::get('/certificate/{certificate:uuid}', [App\Http\Controllers\CertificatePdfController::class, 'download'])->name('certificate.show');

// ===== TEMPORARY: Test Notification Route (HAPUS setelah testing) =====
Route::get('/test-notification', function () {
    $user = auth()->user();
    if (!$user)
        return redirect('/login');

    $results = [];

    // 1. Simulasi enrollment notification
    $enrollment = \App\Models\Enrollment::where('user_id', $user->id)->with('course')->first();
    if ($enrollment) {
        try {
            // Gunakan sendNow untuk bypass queue (testing langsung)
            \Illuminate\Support\Facades\Notification::sendNow($user, new \App\Notifications\NewEnrollmentNotification($enrollment));
            $results[] = '✅ Enrollment notification berhasil dikirim untuk kursus: ' . $enrollment->course->title;
        } catch (\Exception $e) {
            $results[] = '❌ Enrollment notification GAGAL: ' . $e->getMessage();
        }
    } else {
        $results[] = '⚠️ User ini tidak punya enrollment.';
    }

    // Jeda 3 detik untuk menghindari rate limit Mailtrap
    sleep(3);

    // 2. Simulasi notification sertifikat (jika ada)
    $certificate = \App\Models\Certificate::where('user_id', $user->id)->with('course')->first();
    if ($certificate) {
        try {
            \Illuminate\Support\Facades\Notification::sendNow($user, new \App\Notifications\CourseCompletedNotification($certificate->course, $certificate));
            $results[] = '✅ Certificate notification berhasil dikirim untuk kursus: ' . $certificate->course->title;
        } catch (\Exception $e) {
            $results[] = '❌ Certificate notification GAGAL: ' . $e->getMessage();
        }
    } else {
        $results[] = '⚠️ User ini belum punya sertifikat.';
    }

    // Jeda 3 detik
    sleep(3);

    // 3. Simulasi invoice notification (jika ada transaksi)
    $transaction = \App\Models\Transaction::where('user_id', $user->id)->where('status', 'paid')->with('course')->first();
    if ($transaction) {
        try {
            \Illuminate\Support\Facades\Notification::sendNow($user, new \App\Notifications\PaymentInvoiceNotification($transaction));
            $results[] = '✅ Invoice notification berhasil dikirim untuk transaksi: ' . $transaction->code;
        } catch (\Exception $e) {
            $results[] = '❌ Invoice notification GAGAL: ' . $e->getMessage();
        }
    } else {
        $results[] = '⚠️ User ini belum punya transaksi yang sudah dibayar.';
    }

    // 3. Cek jumlah notifikasi di database
    $notifCount = $user->unreadNotifications()->count();
    $results[] = '📊 Total notifikasi unread di database: ' . $notifCount;

    return '<pre>' . implode("\n", $results) . '</pre>';
})->middleware('auth');
// ===== END TEMPORARY =====

require __DIR__ . '/auth.php';
