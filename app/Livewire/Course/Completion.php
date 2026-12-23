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
    /** E19: tautan blok jembatan berasal dari kolom lama `bnsp_certification_link` (cadangan), bukan `related_certification_url`. */
    #[\Livewire\Attributes\Locked]
    public bool $legacyLink = false;
    public array $recommendedCourses = [];

    /** E12: materi selesai tetapi syarat nilai belum terpenuhi (tampilan "belum lulus", tanpa sertifikat). */
    #[\Livewire\Attributes\Locked]
    public bool $notPassed = false;

    /** @var array<string, mixed> ringkasan nilai peserta ini sendiri untuk tampilan "belum lulus" */
    #[\Livewire\Attributes\Locked]
    public array $summary = [];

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
                session()->flash('error', $this->course->renewableInLms()
                    ? 'Masa akses kelas berakhir pada '.$enrollment->expires_at->copy()->timezone('Asia/Jakarta')->translatedFormat('d F Y').'. Perpanjang akses untuk melanjutkan belajar.'
                    : \App\Support\AccessRenewal::adminMessage($enrollment->expires_at));
                return redirect()->to(\App\Support\AccessRenewal::landingUrl($this->course));
            }
        }

        if (!$this->certificate) {
            // Get detailed completion status
            $status = $certService->getCompletionStatus($userId, $this->course->id);

            // E12: semua materi sudah selesai tetapi nilai belum cukup: tampilkan nilai, bagian yang perlu diulang, dan tombol mengulang
            // (bukan pesan "hubungi admin"). Selama materi belum selesai, tetap diarahkan ke kelas seperti sebelumnya.
            if (!empty($status['lessons_complete'])) {
                $this->notPassed = true;
                $this->summary = $this->buildNotPassedSummary($userId, $status);

                return;
            }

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

        $this->loadBridge($userId);
    }

    /**
     * E13: tombol ke program BNSP (UTM tetap), kode potongan alumni, dan "Kabari saya".
     *
     * Kode alumni DIBUAT saat sertifikat terbit (Certificate::booted, sesudah commit), tidak pernah saat halaman ini dibuka. Keputusan
     * pemilik 18 Des 2026 (audit E13-1): kode TAMPIL sejak sertifikat terbit, TIDAK menunggu saklar `alumni_codes_redeemable`. Masa
     * berlakunya sudah berjalan sejak terbit, jadi menyembunyikannya membuat alumni tidak pernah melihat kodenya sebelum kedaluwarsa.
     * Sebelum checkout web utama memanggil API, admin menukarnya lewat "Cek kode alumni" (alumni menyebutkan kodenya). Saklar itu kini
     * hanya mengatur JANJI di halaman program ("Lulus e-learning? Dapatkan potongan ...", ProgramClaims::alumniDiscount). Hanya kode
     * milik pengguna ini; kursus tanpa potongan alumni tidak punya kode, jadi tidak ada yang tampil.
     */
    protected function loadBridge(int $userId): void
    {
        // E19: SATU ajakan BNSP, yaitu blok jembatan ini. Tautan utamanya `related_certification_url` (web utama; "Kabari saya" aktif).
        // Hanya bila kosong, kolom lama `bnsp_certification_link` dipakai sebagai CADANGAN (syarat kelayakan lama; "Kabari saya" tidak aktif).
        $this->certificationUrl = ProgramClaims::certificationUrl($this->course, 'completion');
        $this->legacyLink = false;

        if ($this->certificationUrl === null && ($legacy = $this->legacyBnspLink($userId)) !== null) {
            $this->certificationUrl = ProgramClaims::withUtm($legacy, $this->course, 'completion');
            $this->legacyLink = true;
        }

        $this->canNotify = ! $this->legacyLink && $this->certificationUrl !== null;
        $this->notified = $this->canNotify && LeadRequest::where([
            'type' => LeadRequest::TYPE_BATCH_NOTIFY, 'user_id' => $userId, 'course_id' => $this->course->id,
        ])->exists();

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

    /**
     * Ringkasan untuk peserta yang materinya selesai tetapi belum lulus: nilai terbaik, bagian yang skornya rendah, dan cara mengulang.
     * Hanya data peserta ini sendiri; tidak membuka kunci jawaban.
     *
     * @return array<string, mixed>
     */
    protected function buildNotPassedSummary(int $userId, array $status): array
    {
        $course = $this->course->loadMissing('postTest');
        $postTest = $course->postTest && $course->postTest->is_active ? $course->postTest : null;
        $grade = $course->getGradeForUser($userId);
        $minimum = max((int) ($course->passing_grade ?? 60), \App\Models\CourseGrade::MIN_CERTIFICATE_SCORE);

        // Unit (modul) pada percobaan Post-Test terbaik yang skornya di bawah nilai lulus Post-Test.
        $units = [];
        $best = $postTest
            ? \App\Models\PostTestAttempt::where('user_id', $userId)->where('post_test_id', $postTest->id)->whereNotNull('completed_at')->orderByDesc('score')->first()
            : null;
        if ($best) {
            foreach (\App\Models\PostTestAttempt::moduleScoresFor([$best->id])[$best->id] ?? [] as $unit) {
                if ($unit['module_id'] !== 0 && $unit['percent'] < (int) $postTest->passing_score) {
                    $units[] = ['title' => $unit['title'], 'percent' => $unit['percent']];
                }
            }
        }

        // Kuis pelajaran yang belum lulus beserta skor terbaiknya.
        $quizzes = [];
        foreach ($course->lessons()->where('lessons.type', 'quiz')->get(['lessons.id', 'lessons.title']) as $quiz) {
            $attempts = \App\Models\QuizAttempt::where('user_id', $userId)->where('lesson_id', $quiz->id)->whereNotNull('completed_at');
            if (!(clone $attempts)->where('passed', true)->exists()) {
                $score = (clone $attempts)->max('score');
                $quizzes[] = ['title' => $quiz->title, 'best' => $score !== null ? (float) $score : null];
            }
        }

        $canRetry = $postTest ? $postTest->canUserRetry($userId) : false;

        return [
            'final_score' => $grade ? (float) $grade->final_score : 0.0,
            'minimum' => $minimum,
            'post_test_best' => $best ? (float) $best->score : null,
            'post_test_passing' => $postTest ? (int) $postTest->passing_score : null,
            'post_test_passed' => $postTest ? $postTest->hasUserPassed($userId) : true,
            'units' => $units,
            'quizzes' => $quizzes,
            'can_retry' => $canRetry,
            'unlimited' => $postTest ? $postTest->hasUserPassed($userId) === false && $postTest->hasUnlimitedAttempts() : false,
            'retry_url' => route('classroom.show', [$course->slug, 'post-test']),
            'learn_url' => route('classroom.show', $course->slug),
        ];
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

    /**
     * Tautan cadangan dari kolom lama `courses.bnsp_certification_link` (E19), atau null bila kosong, bukan http/https, atau peserta belum
     * memenuhi syarat lama: kursus tanpa tugas akhir langsung layak; kursus dengan tugas akhir hanya bila tugas akhir peserta sudah
     * DISETUJUI, yaitu berstatus `graded` (sudah dinilai admin; `revision` = diminta memperbaiki, `pending` = belum diperiksa). Kode
     * lama memeriksa status `approved`, yang TIDAK ADA di kolom `submissions.status` (enum pending/graded/revision), sehingga untuk
     * kursus bertugas akhir kartu lama tidak pernah tampil. Kini yang dipakai `graded`. Tidak divalidasi sebagai URL web utama (bisa domain LSP); hanya skema http/https yang boleh (pertahanan berlapis di atas
     * validasi `url` admin).
     */
    protected function legacyBnspLink(int $userId): ?string
    {
        $link = trim((string) $this->course->bnsp_certification_link);

        if ($link === '' || preg_match('#^https?://#i', $link) !== 1) {
            return null;
        }

        if (! $this->course->submission_enabled) {
            return $link;
        }

        $approved = $this->course->submissions()
            ->where('user_id', $userId)
            ->where('status', 'graded')
            ->exists();

        return $approved ? $link : null;
    }

    public function render()
    {
        return view($this->notPassed ? 'livewire.course.completion-not-passed' : 'livewire.course.completion');
    }
}
