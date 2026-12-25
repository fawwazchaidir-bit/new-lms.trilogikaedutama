<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\MewajibkanGate;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use App\Models\Course;
use App\Models\User;
use App\Models\Enrollment;
use App\Models\Category;
use App\Models\Transaction;

class Dashboard extends Component
{
    use MewajibkanGate;

    /**
     * L-13a: Gate `panel.masuk` (admin atau instruktur) di SETIAP permintaan. Sebelumnya hanya middleware rute, yang tidak berlaku
     * di /livewire/update: peserta yang memegang snapshot dasbor admin mendapat tampilan admin, termasuk angka pendapatan.
     */
    protected function gateWajib(): string
    {
        return 'panel.masuk';
    }

    public function render()
    {
        $user = auth()->user();
        // Cakupan data: admin melihat semua kursus, instruktur hanya miliknya. Pendapatan hanya bagi pemegang `keuangan.lihat`.
        $isInstructor = ! Gate::allows('kursus.lihat-semua');
        $lihatKeuangan = Gate::allows('keuangan.lihat');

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
                'revenue' => $lihatKeuangan ? Transaction::whereIn('status', Transaction::PAID_STATUSES)->sum('amount') : null,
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
