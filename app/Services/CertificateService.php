<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\CourseGrade;
use App\Support\CertificateSnapshot;
use App\Models\User;
use App\Models\Course;
use App\Models\LessonProgress;
use App\Models\Enrollment;
use App\Services\GradingService;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

/**
 * CertificateService for LMS
 * 
 * Generates certificates locally when a user completes a course.
 */
class CertificateService
{
    /**
     * Check if user has completed all lessons in a course
     */
    public function hasCompletedCourse(int $userId, int $courseId): bool
    {
        $course = Course::with(['lessons', 'postTest'])->findOrFail($courseId);

        // 1. Check lessons completion
        $totalLessons = $course->lessons->count();
        if ($totalLessons === 0) {
            return false;
        }

        $completedLessons = LessonProgress::where('user_id', $userId)
            ->whereIn('lesson_id', $course->lessons->pluck('id'))
            ->where('is_completed', true)
            ->count();

        if ($completedLessons < $totalLessons) {
            return false;
        }

        // 2. If course has active post test, must pass it
        if ($course->postTest && $course->postTest->is_active) {
            if (!$course->postTest->hasUserPassed($userId)) {
                return false;
            }
        }

        // 3. Check CourseGrade.passed (validates final score >= passing_grade)
        $grade = $course->getGradeForUser($userId);
        if (!$grade || !$grade->passed) {
            return false;
        }

        // E12: di bawah batas terendah tidak ada predikat kelulusan, jadi tidak ada sertifikat walau passing_grade kursus diatur lebih rendah.
        if ((float) $grade->final_score < CourseGrade::MIN_CERTIFICATE_SCORE) {
            return false;
        }

        return true;
    }

    /**
     * Get course completion percentage
     */
    public function getCourseProgress(int $userId, int $courseId): int
    {
        $course = Course::with('lessons')->findOrFail($courseId);
        $totalLessons = $course->lessons->count();

        if ($totalLessons === 0) {
            return 0;
        }

        $completedLessons = LessonProgress::where('user_id', $userId)
            ->whereIn('lesson_id', $course->lessons->pluck('id'))
            ->where('is_completed', true)
            ->count();

        return (int) round(($completedLessons / $totalLessons) * 100);
    }

    /**
     * Get detailed completion status for user
     */
    public function getCompletionStatus(int $userId, int $courseId): array
    {
        $course = Course::with(['lessons', 'postTest'])->findOrFail($courseId);

        // Check lessons
        $totalLessons = $course->lessons->count();
        $completedLessons = LessonProgress::where('user_id', $userId)
            ->whereIn('lesson_id', $course->lessons->pluck('id'))
            ->where('is_completed', true)
            ->count();
        $lessonsComplete = $totalLessons > 0 && $completedLessons >= $totalLessons;

        // Check post test
        $hasPostTest = $course->postTest && $course->postTest->is_active;
        $postTestPassed = $hasPostTest ? $course->postTest->hasUserPassed($userId) : true;
        $postTestScore = $hasPostTest ? $course->postTest->getUserBestScore($userId) : null;

        // Check grade
        $grade = $course->getGradeForUser($userId);
        $gradePassed = $grade && $grade->passed && (float) $grade->final_score >= CourseGrade::MIN_CERTIFICATE_SCORE;
        $finalScore = $grade ? $grade->final_score : 0;

        // Determine what's missing
        $missingRequirements = [];
        if (!$lessonsComplete) {
            $missingRequirements[] = "Selesaikan semua materi ($completedLessons/$totalLessons)";
        }
        if ($hasPostTest && !$postTestPassed) {
            $passingScore = $course->postTest->passing_score ?? 60;
            if ($postTestScore === 0) {
                $missingRequirements[] = "Kerjakan Post Test (nilai minimum: {$passingScore}%)";
            } else {
                $missingRequirements[] = "Lulus Post Test (nilai Anda: {$postTestScore}%, minimum: {$passingScore}%)";
            }
        }
        if (!$gradePassed) {
            $passingGrade = max((int) ($course->passing_grade ?? 60), CourseGrade::MIN_CERTIFICATE_SCORE);
            $missingRequirements[] = "Capai nilai akhir minimum (nilai Anda: {$finalScore}%, minimum: {$passingGrade}%)";
        }

        return [
            'lessons_completed' => $completedLessons,
            'lessons_total' => $totalLessons,
            'lessons_complete' => $lessonsComplete,
            'has_post_test' => $hasPostTest,
            'post_test_passed' => $postTestPassed,
            'post_test_score' => $postTestScore,
            'grade_passed' => $gradePassed,
            'final_score' => $finalScore,
            'can_get_certificate' => $lessonsComplete && $postTestPassed && $gradePassed,
            'missing_requirements' => $missingRequirements,
        ];
    }

    /**
     * Hitung ulang nilai akhir peserta yang SUDAH menyelesaikan semua materi tetapi BELUM punya sertifikat (audit E12-1).
     *
     * Nilai akhir sebelumnya hanya dihitung saat Post-Test dikumpulkan. Peserta yang lulus Post-Test tetapi rata-rata kuisnya rendah lalu
     * memperbaiki kuis tidak pernah mendapat nilai baru, jadi sertifikat tidak terbit sampai admin menekan "Hitung ulang". Cukup memanggil
     * ini sebelum memeriksa kelayakan. Pemegang sertifikat dilewati: baris nilai dan predikat sertifikat yang sudah terbit tidak disentuh.
     * Yang materinya belum selesai juga dilewati (tidak ada yang dihitung; tidak membuat baris nilai kosong).
     */
    public function refreshGradeBeforeIssue(int $userId, int $courseId): void
    {
        if (Certificate::where('user_id', $userId)->where('course_id', $courseId)->exists()) {
            return;
        }

        $lessonIds = Course::findOrFail($courseId)->lessons()->pluck('lessons.id');

        if ($lessonIds->isEmpty()) {
            return;
        }

        $completed = LessonProgress::where('user_id', $userId)->whereIn('lesson_id', $lessonIds)->where('is_completed', true)->count();
        if ($completed < $lessonIds->count()) {
            return;
        }

        app(GradingService::class)->updateCourseGrade($userId, $courseId);
    }

    /**
     * Issue certificate if user has completed the course
     */
    public function issueCertificateIfCompleted(int $userId, int $courseId): ?Certificate
    {
        // E12-1: nilai akhir peserta yang belum bersertifikat dihitung ulang dulu, supaya kuis yang sudah diperbaiki terhitung.
        $this->refreshGradeBeforeIssue($userId, $courseId);

        if (!$this->hasCompletedCourse($userId, $courseId)) {
            return null;
        }

        // Check if certificate already exists
        $existing = Certificate::where('user_id', $userId)
            ->where('course_id', $courseId)
            ->first();

        if ($existing) {
            return $existing;
        }

        // Generate new certificate
        return $this->generateCertificate($userId, $courseId);
    }

    /**
     * Generate a new certificate
     */
    public function generateCertificate(int $userId, int $courseId): Certificate
    {
        return DB::transaction(function () use ($userId, $courseId) {
            $user = User::findOrFail($userId);
            $course = Course::findOrFail($courseId);

            // Generate unique certificate code: LMS-YYYY-NNNNN
            $certificateCode = $this->generateCertificateCode();

            // Generate UUID for validation
            $uuid = Str::uuid()->toString();

            // Calculate grade using GradingService
            $gradingService = app(GradingService::class);
            $gradeData = $gradingService->updateCourseGrade($userId, $courseId);

            $finalScore = $gradeData['final_score'] ?? 0;
            $grade = $gradeData['grade'] ?? CourseGrade::GRADE_NOT_MET;

            $certificate = Certificate::create([
                'user_id' => $userId,
                'course_id' => $courseId,
                'certificate_code' => $certificateCode,
                'uuid' => $uuid,
                'status' => 'published',
                'issued_at' => Carbon::now(),
                'final_score' => $finalScore,
                'grade' => $grade,
                // E12: daftar modul dibekukan saat terbit (halaman 2 "Course Content" dan halaman validasi).
                'content_snapshot' => CertificateSnapshot::forCourse($course),
            ]);

            Log::info('Certificate generated', [
                'certificate_id' => $certificate->id,
                'user_id' => $userId,
                'course_id' => $courseId,
                'code' => $certificateCode,
                'final_score' => $finalScore,
                'grade' => $grade,
            ]);

            // Award points for receiving certificate
            app(\App\Services\PointService::class)->awardCertificate($userId, $certificate->id);

            // Update enrollment status to completed
            Enrollment::where('user_id', $userId)
                ->where('course_id', $courseId)
                ->update(['status' => 'completed']);

            // Send Notification (outside critical path, but within transaction for consistency)
            try {
                $user->notify(new \App\Notifications\CourseCompletedNotification($course, $certificate));
            } catch (\Exception $e) {
                Log::error('Failed to send course completion notification: ' . $e->getMessage());
            }

            return $certificate;
        });
    }

    /**
     * Generate unique certificate code
     * Format: LMS-YYYY-NNNNN
     */
    protected function generateCertificateCode(): string
    {
        $year = date('Y');
        $prefix = "LMS-{$year}-";

        // Get the last certificate number for this year
        $lastCert = Certificate::where('certificate_code', 'like', $prefix . '%')
            ->lockForUpdate()
            ->orderBy('certificate_code', 'desc')
            ->first();

        if ($lastCert) {
            // Extract number and increment
            $lastNumber = (int) substr($lastCert->certificate_code, -5);
            $newNumber = $lastNumber + 1;
        } else {
            $newNumber = 1;
        }

        return $prefix . str_pad($newNumber, 5, '0', STR_PAD_LEFT);
    }

    /**
     * Validate certificate by UUID
     */
    public function validateCertificate(string $uuid): ?Certificate
    {
        return Certificate::where('uuid', $uuid)
            ->where('status', 'published')
            ->with(['user', 'course'])
            ->first();
    }

    /**
     * Get user's certificates
     */
    public function getUserCertificates(int $userId): \Illuminate\Database\Eloquent\Collection
    {
        return Certificate::where('user_id', $userId)
            ->where('status', 'published')
            ->with('course')
            ->orderBy('issued_at', 'desc')
            ->get();
    }

    /**
     * Get certificate by ID
     */
    public function getCertificate(int $certificateId): ?Certificate
    {
        return Certificate::with(['user', 'course'])->find($certificateId);
    }
}
