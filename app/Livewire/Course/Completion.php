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
    public bool $showBnspRecommendation = false;
    public ?string $bnspLink = null;

    public function mount(Course $course)
    {
        $this->course = $course;
        $userId = auth()->id();

        if (!$userId) {
            session()->flash('error', 'Anda harus login untuk melihat halaman ini.');
            return redirect()->route('courses.show', $this->course->slug);
        }

        // E17: terdaftar (walau masa aksesnya habis) boleh melihat SERTIFIKAT yang sudah terbit; penerbitan baru hanya saat akses berlaku.
        $enrollment = \App\Models\Enrollment::where('user_id', $userId)
            ->where('course_id', $this->course->id)
            ->enrolled()
            ->first();

        if (!$enrollment) {
            session()->flash('error', 'Anda harus bergabung ke kursus ini terlebih dahulu.');
            return redirect()->route('courses.show', $this->course->slug);
        }

        $certService = app(CertificateService::class);

        if ($enrollment->hasAccess()) {
            $this->certificate = $certService->issueCertificateIfCompleted($userId, $this->course->id);
        } else {
            $this->certificate = Certificate::where('user_id', $userId)->where('course_id', $this->course->id)->first();

            if (!$this->certificate) {
                session()->flash('error', 'Masa akses kelas berakhir pada '.$enrollment->expires_at->copy()->timezone('Asia/Jakarta')->translatedFormat('d F Y').'. Perpanjang akses untuk melanjutkan belajar.');
                return redirect()->route('courses.show', $this->course->slug);
            }
        }

        if (!$this->certificate) {
            // Get detailed completion status
            $status = $certService->getCompletionStatus($userId, $this->course->id);
            
            if (!empty($status['missing_requirements'])) {
                $errorMessage = 'Anda belum memenuhi syarat kelulusan:<br>' . 
                    implode('<br>', array_map(fn($req) => '• ' . $req, $status['missing_requirements']));
                session()->flash('error', $errorMessage);
            } else {
                session()->flash('error', 'Anda belum menyelesaikan semua pelajaran dalam kursus ini.');
            }
            
            return redirect()->route('classroom.show', $this->course->slug);
        }

        $this->loadRecommendedCourses();

        $this->checkBnspEligibility($userId);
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

    protected function checkBnspEligibility($userId)
    {
        // Check if course has BNSP link
        if (empty($this->course->bnsp_certification_link)) {
            return;
        }

        // Check if submission is enabled for this course
        if (!$this->course->submission_enabled) {
            // If no submission required, show BNSP recommendation directly
            $this->showBnspRecommendation = true;
            $this->bnspLink = $this->course->bnsp_certification_link;
            return;
        }

        // Check if user has an approved submission
        $submission = $this->course->submissions()
            ->where('user_id', $userId)
            ->where('status', 'approved')
            ->first();

        if ($submission) {
            $this->showBnspRecommendation = true;
            $this->bnspLink = $this->course->bnsp_certification_link;
        }
    }

    public function render()
    {
        return view('livewire.course.completion');
    }
}
