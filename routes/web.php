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
    
    // Get enrolled courses
    $enrolledCourses = \App\Models\Enrollment::with(['course.category'])
        ->where('user_id', $user->id)
        ->latest()
        ->get();
    
    // Calculate stats
    $stats = [
        'enrolled' => $enrolledCourses->count(),
        'hours' => rand(10, 100), // Placeholder - calculate from lesson progress
        'certificates' => \App\Models\Certificate::where('user_id', $user->id)->count(),
        'streak' => rand(1, 30), // Placeholder - calculate from login history
        'points' => rand(100, 2000), // Placeholder
    ];
    
    return view('dashboard', compact('enrolledCourses', 'stats'));
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/admin/dashboard', function () {
        $stats = [
            'courses' => \App\Models\Course::count(),
            'students' => \App\Models\User::where('role', 'student')->count(),
            'enrollments' => \App\Models\Enrollment::count(),
            'revenue' => \App\Models\Enrollment::join('courses', 'enrollments.course_id', '=', 'courses.id')
                ->sum('courses.price'),
            'published_courses' => \App\Models\Course::where('status', 'published')->count(),
            'draft_courses' => \App\Models\Course::where('status', 'draft')->count(),
        ];
        
        $recentCourses = \App\Models\Course::with('category')
            ->withCount('enrollments')
            ->latest()
            ->take(5)
            ->get();
            
        $recentEnrollments = \App\Models\Enrollment::with(['user', 'course'])
            ->latest()
            ->take(5)
            ->get();
            
        $topCategories = \App\Models\Category::withCount('courses')
            ->orderByDesc('courses_count')
            ->take(5)
            ->get();
        
        return view('admin.dashboard', compact('stats', 'recentCourses', 'recentEnrollments', 'topCategories'));
    })->name('admin.dashboard');

    Route::prefix('admin')->name('admin.')->group(function () {
        // Categories Management (Livewire)
        Route::get('categories', \App\Livewire\Admin\CategoryManager::class)->name('categories.index');
        
        // Courses Management (Livewire for list, Controller for edit with curriculum)
        Route::get('courses', \App\Livewire\Admin\CourseManager::class)->name('courses.index');
        Route::get('courses/{course}/edit', [App\Http\Controllers\Admin\CourseController::class, 'edit'])->name('courses.edit');
        Route::put('courses/{course}', [App\Http\Controllers\Admin\CourseController::class, 'update'])->name('courses.update');
        
        Route::resource('users', App\Http\Controllers\Admin\UserController::class);
        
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
});

require __DIR__.'/auth.php';
