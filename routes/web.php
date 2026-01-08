<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $featuredCourses = \App\Models\Course::with('category')
        ->where('status', 'published')
        ->latest()
        ->take(6)
        ->get();
    return view('welcome', compact('featuredCourses'));
});

// Public Course Routes
Route::get('/courses', [App\Http\Controllers\CourseController::class, 'index'])->name('courses.index');
Route::get('/courses/{slug}', [App\Http\Controllers\CourseController::class, 'show'])->name('courses.show');

Route::get('/dashboard', function () {
    $user = auth()->user();

    // Get enrolled courses with progress calculation
    $enrolledCourses = \App\Models\Enrollment::with(['course.category', 'course.lessons'])
        ->where('user_id', $user->id)
        ->latest()
        ->get();

    // Calculate progress for each enrollment
    foreach ($enrolledCourses as $enrollment) {
        $totalLessons = $enrollment->course->lessons->count();
        $completedLessons = \App\Models\LessonProgress::where('user_id', $user->id)
            ->whereIn('lesson_id', $enrollment->course->lessons->pluck('id'))
            ->count();
        $enrollment->progress = $totalLessons > 0 ? round(($completedLessons / $totalLessons) * 100) : 0;
    }

    // Calculate real stats
    $totalMinutesLearned = \App\Models\LessonProgress::where('user_id', $user->id)
        ->join('lessons', 'lesson_progress.lesson_id', '=', 'lessons.id')
        ->sum('lessons.duration');
    $hoursLearned = round($totalMinutesLearned / 60);

    $stats = [
        'enrolled' => $enrolledCourses->count(),
        'hours' => $hoursLearned,
        'certificates' => \App\Models\Certificate::where('user_id', $user->id)->count(),
        'streak' => 0, // Placeholder for future gamification
        'points' => 0, // Placeholder for future gamification
    ];

    return view('dashboard', compact('enrolledCourses', 'stats'));
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware(['auth', 'verified'])->group(function () {
    // Classroom Route
    Route::get('/courses/{course:slug}/learn/{lesson?}', \App\Livewire\Classroom\Show::class)->name('classroom.show');

    Route::get('/admin/dashboard', \App\Livewire\Admin\Dashboard::class)->name('admin.dashboard');

    Route::prefix('admin')->name('admin.')->group(function () {
        // Categories Management (Livewire)
        Route::get('categories', \App\Livewire\Admin\CategoryManager::class)->name('categories.index');

        // Courses Management (Livewire for list, Controller for edit with curriculum)
        Route::get('courses', \App\Livewire\Admin\CourseManager::class)->name('courses.index');
        Route::get('courses/create', [App\Http\Controllers\Admin\CourseController::class, 'create'])->name('courses.create');
        Route::post('courses', [App\Http\Controllers\Admin\CourseController::class, 'store'])->name('courses.store');
        Route::get('courses/{course}/edit', [App\Http\Controllers\Admin\CourseController::class, 'edit'])->name('courses.edit');
        Route::put('courses/{course}', [App\Http\Controllers\Admin\CourseController::class, 'update'])->name('courses.update');
        Route::delete('courses/{course}', [App\Http\Controllers\Admin\CourseController::class, 'destroy'])->name('courses.destroy');

    // User Management (Livewire)
    Route::get('users', \App\Livewire\Admin\UserManager::class)->name('users.index');
    Route::get('users/create', function() {
        return redirect()->route('admin.users.index');
    })->name('users.create');
    Route::get('users/{user}/edit', function() {
        return redirect()->route('admin.users.index');
    })->name('users.edit');

        // Module routes (nested under courses)
        Route::post('courses/{course}/modules', [App\Http\Controllers\Admin\ModuleController::class, 'store'])->name('modules.store');
        Route::put('courses/{course}/modules/{module}', [App\Http\Controllers\Admin\ModuleController::class, 'update'])->name('modules.update');
        Route::delete('courses/{course}/modules/{module}', [App\Http\Controllers\Admin\ModuleController::class, 'destroy'])->name('modules.destroy');

        // Lesson routes (nested under modules)
        Route::get('courses/{course}/modules/{module}/lessons/create', [App\Http\Controllers\Admin\LessonController::class, 'create'])->name('lessons.create');
        Route::post('courses/{course}/modules/{module}/lessons', [App\Http\Controllers\Admin\LessonController::class, 'store'])->name('lessons.store');
        Route::get('courses/{course}/modules/{module}/lessons/{lesson}/edit', [App\Http\Controllers\Admin\LessonController::class, 'edit'])->name('lessons.edit');
        Route::put('courses/{course}/modules/{module}/lessons/{lesson}', [App\Http\Controllers\Admin\LessonController::class, 'update'])->name('lessons.update');
        Route::delete('courses/{course}/modules/{module}/lessons/{lesson}', [App\Http\Controllers\Admin\LessonController::class, 'destroy'])->name('lessons.destroy');
    });
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Checkout Routes
    Route::get('/checkout/{course:slug}', [App\Http\Controllers\CheckoutController::class, 'show'])->name('checkout.show');
    Route::get('/checkout/success/{transaction}', [App\Http\Controllers\CheckoutController::class, 'success'])->name('checkout.success');
});

// Midtrans Webhook (no auth required, uses signature verification)
Route::post('/api/midtrans/callback', [App\Http\Controllers\Api\MidtransWebhookController::class, 'handle'])->name('midtrans.callback');

require __DIR__.'/auth.php';
