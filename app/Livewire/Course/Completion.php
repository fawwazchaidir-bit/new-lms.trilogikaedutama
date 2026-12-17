<?php

namespace App\Livewire\Course;

use App\Models\AlumniCode;
use App\Models\Course;
use App\Models\Certificate;
use App\Models\LeadRequest;
use App\Services\CertificateService;
use App\Services\LeadRequestService;
use App\Support\ProgramClaims;
use Livewire\Component;
use Livewire\Attributes\Layout;

#[Layout('layouts.user')]
class Completion extends Component
{
    public Course $course;
    public ?Certificate $certificate = null;

    // Paket E (E13): halaman jembatan ke program BNSP di web utama. Dihitung server-side; tidak bisa diubah dari browser.
    /** @var array{code: ?string, percent: int, status: string, valid_until: string}|null kode alumni (hanya bila boleh ditampilkan; kodenya sendiri hanya selagi berlaku) */
    #[\Livewire\Attributes\Locked]
    public ?array $alumniCode = null;
    #[\Livewire\Attributes\Locked]
    public ?string $certificationUrl = null;
    #[\Livewire\Attributes\Locked]
    public bool $canNotify = false;
    #[\Livewire\Attributes\Locked]
    public bool $notified = false;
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

        $isEnrolled = \App\Models\Enrollment::where('user_id', $userId)
            ->where('course_id', $this->course->id)
            ->grantsAccess()
            ->exists();

        if (!$isEnrolled) {
            session()->flash('error', 'Anda harus bergabung ke kursus ini terlebih dahulu.');
            return redirect()->route('courses.show', $this->course->slug);
        }


        $certService = app(CertificateService::class);
        $this->certificate = $certService->issueCertificateIfCompleted($userId, $this->course->id);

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
        $this->loadBridge($userId);
    }

    /**
     * E13: tombol ke program BNSP (UTM tetap), kode potongan alumni, dan "Kabari saya".
     *
     * Kode alumni DIBUAT saat sertifikat terbit (Certificate::booted), tidak pernah saat halaman ini dibuka. Aturan klaim 7.3:
     * kode hanya DITAMPILKAN bila program_pages.alumni_codes_redeemable menyala (kode sudah bisa ditukar), dan hanya kode milik
     * pengguna ini.
     */
    protected function loadBridge(int $userId): void
    {
        $this->certificationUrl = ProgramClaims::certificationUrl($this->course, 'completion');
        $this->canNotify = $this->certificationUrl !== null;
        $this->notified = $this->canNotify && LeadRequest::where([
            'type' => LeadRequest::TYPE_BATCH_NOTIFY, 'user_id' => $userId, 'course_id' => $this->course->id,
        ])->exists();

        if (! config('program_pages.alumni_codes_redeemable')) {
            return;
        }

        $code = AlumniCode::where('user_id', $userId)->where('course_id', $this->course->id)->first();

        if ($code) {
            // Properti publik ikut diserialisasi ke HTML (snapshot Livewire): kode yang sudah dipakai/kedaluwarsa tidak dikirim lagi.
            $this->alumniCode = [
                'code' => $code->status() === AlumniCode::STATUS_VALID ? $code->code : null,
                'percent' => $code->percent,
                'status' => $code->status(),
                'valid_until' => $code->expires_at->copy()->timezone('Asia/Jakarta')->translatedFormat('d F Y'),
            ];
        }
    }

    /** "Kabari saya": simpan satu permintaan per pengguna per kursus (idempoten), kirim ke sales, picu Lead. */
    public function notifyMe(): void
    {
        $user = auth()->user();

        abort_unless($user, 403);
        abort_unless(filled($this->course->related_certification_url), 404);
        // Hanya lulusan: yang bersertifikat untuk kursus ini.
        abort_unless(Certificate::where('user_id', $user->id)->where('course_id', $this->course->id)->exists(), 403);

        app(LeadRequestService::class)->requestBatchNotify($user, $this->course);

        $this->notified = true;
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
