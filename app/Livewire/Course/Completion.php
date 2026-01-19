<?php

namespace App\Livewire\Course;

use App\Models\Course;
use App\Models\Certificate;
use App\Services\CertificateService;
use Livewire\Component;
use Livewire\Attributes\Layout;

#[Layout('layouts.user')]
class Completion extends Component
{
    public Course $course;
    public ?Certificate $certificate = null;
    public array $recommendedCourses = [];

    public function mount(Course $course)
    {
        $this->course = $course;
        $userId = auth()->id();

        if (!$userId) {
            session()->flash('error', 'Anda harus login untuk melihat halaman ini.');
            return redirect()->route('courses.show', $this->course->slug);
        }

        // Check if user is enrolled
        $isEnrolled = \App\Models\Enrollment::where('user_id', $userId)
            ->where('course_id', $this->course->id)
            ->exists();

        if (!$isEnrolled) {
            session()->flash('error', 'Anda harus bergabung ke kursus ini terlebih dahulu.');
            return redirect()->route('courses.show', $this->course->slug);
        }

        // Issue certificate if completed
        $certService = app(CertificateService::class);
        $this->certificate = $certService->issueCertificateIfCompleted($userId, $this->course->id);

        if (!$this->certificate) {
            session()->flash('error', 'Anda belum menyelesaikan semua pelajaran dalam kursus ini.');
            return redirect()->route('classroom.show', $this->course->slug);
        }

        // Load recommended courses
        $this->loadRecommendedCourses();
    }

    protected function loadRecommendedCourses()
    {
        $userId = auth()->id();

        // Get courses from same category that user hasn't enrolled in
        $enrolledCourseIds = \App\Models\Enrollment::where('user_id', $userId)
            ->pluck('course_id')
            ->toArray();

        $this->recommendedCourses = Course::where('category_id', $this->course->category_id)
            ->whereNotIn('id', $enrolledCourseIds)
            ->where('status', 'published')
            ->take(3)
            ->get()
            ->toArray();
        
        // If not enough from same category, fill with popular courses
        if (count($this->recommendedCourses) < 3) {
            $needed = 3 - count($this->recommendedCourses);
            $existingIds = array_merge($enrolledCourseIds, array_column($this->recommendedCourses, 'id'));
            
            $popular = Course::whereNotIn('id', $existingIds)
                ->where('status', 'published')
                ->withCount('enrollments')
                ->orderBy('enrollments_count', 'desc')
                ->take($needed)
                ->get()
                ->toArray();
            
            $this->recommendedCourses = array_merge($this->recommendedCourses, $popular);
        }
    }

    public function render()
    {
        return view('livewire.course.completion');
    }
}
