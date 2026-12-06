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
        $user = auth()->user();
        $isInstructor = $user->hasRole('instructor') && !$user->hasRole('admin');
        
        // Base query for courses
        $coursesQuery = Course::query();
        if ($isInstructor) {
            $coursesQuery->where('instructor_id', $user->id);
        }
        
        // Get course IDs for filtering related data
        $courseIds = $coursesQuery->pluck('id')->toArray();
        
        // Stats - filtered for instructor
        if ($isInstructor) {
            $stats = [
                'courses' => Course::where('instructor_id', $user->id)->count(),
                'students' => Enrollment::whereIn('course_id', $courseIds)
                    ->distinct('user_id')
                    ->count('user_id'),
                'enrollments' => Enrollment::whereIn('course_id', $courseIds)->count(),
                'revenue' => null, // Hidden for instructor
                'published_courses' => Course::where('instructor_id', $user->id)
                    ->where('status', 'published')->count(),
                'draft_courses' => Course::where('instructor_id', $user->id)
                    ->where('status', 'draft')->count(),
            ];
        } else {
            // Admin sees all
            $stats = [
                'courses' => Course::count(),
                'students' => User::role('student')->count(),
                'enrollments' => Enrollment::count(),
                'revenue' => Transaction::whereIn('status', Transaction::PAID_STATUSES)->sum('amount'),
                'published_courses' => Course::where('status', 'published')->count(),
                'draft_courses' => Course::where('status', 'draft')->count(),
            ];
        }

        // Recent Courses - filtered for instructor
        $recentCoursesQuery = Course::with('category')->withCount('enrollments');
        if ($isInstructor) {
            $recentCoursesQuery->where('instructor_id', $user->id);
        }
        $recentCourses = $recentCoursesQuery->latest()->take(5)->get();

        // Recent Enrollments - filtered for instructor
        $recentEnrollmentsQuery = Enrollment::with(['user', 'course']);
        if ($isInstructor) {
            $recentEnrollmentsQuery->whereIn('course_id', $courseIds);
        }
        $recentEnrollments = $recentEnrollmentsQuery->latest()->take(5)->get();

        // Top Categories (same for both)
        $topCategories = Category::withCount('courses')
            ->orderByDesc('courses_count')
            ->take(5)
            ->get();

        return view('livewire.admin.dashboard', compact(
            'stats', 
            'recentCourses', 
            'recentEnrollments', 
            'topCategories',
            'isInstructor'
        ))->layout('layouts.admin');
    }
}
