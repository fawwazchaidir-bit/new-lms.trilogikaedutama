<?php

namespace App\Services;

use App\Models\UserPoint;
use Illuminate\Support\Facades\Log;

class PointService
{
    /**
     * Award points to a user (prevents duplicates via unique constraint)
     */
    public function awardPoints(int $userId, int $points, string $type, ?int $referenceId = null, ?string $referenceType = null, ?string $description = null): ?UserPoint
    {
        // Check if already awarded (prevent duplicates)
        $exists = UserPoint::where('user_id', $userId)
            ->where('type', $type)
            ->where('reference_id', $referenceId)
            ->where('reference_type', $referenceType)
            ->exists();

        if ($exists) {
            return null; // Already awarded
        }

        try {
            return UserPoint::create([
                'user_id' => $userId,
                'points' => $points,
                'type' => $type,
                'reference_id' => $referenceId,
                'reference_type' => $referenceType,
                'description' => $description,
            ]);
        } catch (\Illuminate\Database\QueryException $e) {
            // Unique constraint violation (race condition safety)
            Log::info("Duplicate point award prevented for user {$userId}, type {$type}, ref {$referenceId}");
            return null;
        }
    }

    /**
     * Award points for completing a lesson
     */
    public function awardLessonComplete(int $userId, int $lessonId): ?UserPoint
    {
        $lesson = \App\Models\Lesson::find($lessonId);
        $description = $lesson ? "Menyelesaikan materi: {$lesson->title}" : "Menyelesaikan materi";

        return $this->awardPoints(
            $userId,
            UserPoint::POINTS_LESSON_COMPLETE,
            UserPoint::TYPE_LESSON_COMPLETE,
            $lessonId,
            \App\Models\Lesson::class,
            $description
        );
    }

    /**
     * Award points for passing a quiz
     */
    public function awardQuizPass(int $userId, int $lessonId): ?UserPoint
    {
        $lesson = \App\Models\Lesson::find($lessonId);
        $description = $lesson ? "Lulus quiz: {$lesson->title}" : "Lulus quiz";

        return $this->awardPoints(
            $userId,
            UserPoint::POINTS_QUIZ_PASS,
            UserPoint::TYPE_QUIZ_PASS,
            $lessonId,
            \App\Models\Lesson::class,
            $description
        );
    }

    /**
     * Award points for passing a post-test
     */
    public function awardPostTestPass(int $userId, int $attemptId): ?UserPoint
    {
        $attempt = \App\Models\PostTestAttempt::with('postTest.course')->find($attemptId);
        $courseName = $attempt?->postTest?->course?->title ?? 'Post-Test';
        $description = "Lulus post-test: {$courseName}";

        return $this->awardPoints(
            $userId,
            UserPoint::POINTS_POST_TEST_PASS,
            UserPoint::TYPE_POST_TEST_PASS,
            $attemptId,
            \App\Models\PostTestAttempt::class,
            $description
        );
    }

    /**
     * Award points for receiving a certificate
     */
    public function awardCertificate(int $userId, int $certificateId): ?UserPoint
    {
        $certificate = \App\Models\Certificate::with('course')->find($certificateId);
        $courseName = $certificate?->course?->title ?? 'Sertifikat';
        $description = "Mendapatkan sertifikat: {$courseName}";

        return $this->awardPoints(
            $userId,
            UserPoint::POINTS_CERTIFICATE_ISSUED,
            UserPoint::TYPE_CERTIFICATE_ISSUED,
            $certificateId,
            \App\Models\Certificate::class,
            $description
        );
    }

    /**
     * Get user's total points
     */
    public function getUserTotalPoints(int $userId): int
    {
        return UserPoint::where('user_id', $userId)->sum('points');
    }

    /**
     * Get user's point history
     */
    public function getUserPointHistory(int $userId, int $limit = 20)
    {
        return UserPoint::where('user_id', $userId)
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }
}
