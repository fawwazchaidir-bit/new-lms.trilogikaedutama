<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\User;
use App\Models\Course;
use App\Models\LessonProgress;
use App\Services\GradingService;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;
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
        $course = Course::with('lessons')->findOrFail($courseId);
        $totalLessons = $course->lessons->count();

        if ($totalLessons === 0) {
            return false;
        }

        $completedLessons = LessonProgress::where('user_id', $userId)
            ->whereIn('lesson_id', $course->lessons->pluck('id'))
            ->where('is_completed', true)
            ->count();

        return $completedLessons >= $totalLessons;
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
     * Issue certificate if user has completed the course
     */
    public function issueCertificateIfCompleted(int $userId, int $courseId): ?Certificate
    {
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
        $grade = $gradeData['grade'] ?? 'Tidak Kompeten';

        $certificate = Certificate::create([
            'user_id' => $userId,
            'course_id' => $courseId,
            'certificate_code' => $certificateCode,
            'uuid' => $uuid,
            'status' => 'published',
            'issued_at' => Carbon::now(),
            'final_score' => $finalScore,
            'grade' => $grade,
        ]);

        Log::info('Certificate generated', [
            'certificate_id' => $certificate->id,
            'user_id' => $userId,
            'course_id' => $courseId,
            'code' => $certificateCode,
            'final_score' => $finalScore,
            'grade' => $grade,
        ]);

        // Send Notification
        try {
            $user->notify(new \App\Notifications\CourseCompletedNotification($course, $certificate));
        } catch (\Exception $e) {
            Log::error('Failed to send course completion notification: ' . $e->getMessage());
        }

        return $certificate;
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
