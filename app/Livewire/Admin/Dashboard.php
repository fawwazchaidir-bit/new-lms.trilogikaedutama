<?php

namespace App\Livewire\Admin;

use Livewire\Component;
use App\Models\Course;
use App\Models\User;
use App\Models\Enrollment;
use App\Models\Category;

use App\Models\Transaction;

class Dashboard extends Component
{
    public function render()
    {
        $stats = [
            'courses' => Course::count(),
            'students' => User::where('role', 'student')->count(),
            'enrollments' => Enrollment::count(),
            'revenue' => Transaction::where('status', 'paid')->sum('amount'),
            'published_courses' => Course::where('status', 'published')->count(),
            'draft_courses' => Course::where('status', 'draft')->count(),
        ];

        $recentCourses = Course::with('category')
            ->withCount('enrollments')
            ->latest()
            ->take(5)
            ->get();

        $recentEnrollments = Enrollment::with(['user', 'course'])
            ->latest()
            ->take(5)
            ->get();

        $topCategories = Category::withCount('courses')
            ->orderByDesc('courses_count')
            ->take(5)
            ->get();

        return view('livewire.admin.dashboard', compact('stats', 'recentCourses', 'recentEnrollments', 'topCategories'))
            ->layout('layouts.admin');
    }
}
