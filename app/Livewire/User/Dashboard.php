<?php

namespace App\Livewire\User;

use Livewire\Component;
use App\Models\Enrollment;
use App\Models\LessonProgress;
use App\Models\Certificate;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;

#[Layout('layouts.app')]
class Dashboard extends Component
{
    public function render()
    {
        $user = Auth::user();

        // Get enrolled courses with progress calculation and eager load relationships
        $enrolledCourses = Enrollment::with(['course.category', 'course.lessons', 'course.postTest', 'course.grades'])
            ->where('user_id', $user->id)
            ->whereDoesntHave('course.certificates', function ($query) use ($user) {
                $query->where('user_id', $user->id);
            })
            ->latest()
            ->get();

        // Get completed courses (with certificates)
        $completedCourses = Enrollment::with(['course.category', 'course.lessons', 'course.postTest', 'course.grades'])
            ->where('user_id', $user->id)
            ->whereHas('course.certificates', function ($query) use ($user) {
                $query->where('user_id', $user->id);
            })
            ->latest()
            ->get();

        // Calculate progress for each enrollment
        foreach ($enrolledCourses as $enrollment) {
            $totalLessons = $enrollment->course->lessons->count();
            $completedLessons = LessonProgress::where('user_id', $user->id)
                ->whereIn('lesson_id', $enrollment->course->lessons->pluck('id'))
                ->count();
            $enrollment->progress = $totalLessons > 0 ? round(($completedLessons / $totalLessons) * 100) : 0;
            $enrollment->completedLessonsCount = $completedLessons;
            $enrollment->totalLessonsCount = $totalLessons;
        }

        // Calculate real stats
        $totalMinutesLearned = LessonProgress::where('user_id', $user->id)
            ->join('lessons', 'lesson_progress.lesson_id', '=', 'lessons.id')
            ->sum('lessons.duration');
        $hoursLearned = round($totalMinutesLearned / 60);

        $stats = [
            'enrolled' => $enrolledCourses->count(),
            'hours' => $hoursLearned,
            'certificates' => Certificate::where('user_id', $user->id)->count(),
            'streak' => 0, // Placeholder for future gamification
            'points' => \App\Models\UserPoint::where('user_id', $user->id)->sum('points'),
        ];

        return view('livewire.user.dashboard', compact('enrolledCourses', 'completedCourses', 'stats'));
    }
}
