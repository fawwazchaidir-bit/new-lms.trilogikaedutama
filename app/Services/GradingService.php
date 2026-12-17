<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseGrade;
use App\Models\QuizAttempt;
use App\Models\PostTestAttempt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class GradingService
{
    /**
     * Calculate quiz average score for a user in a course
     */
    public function calculateQuizAverage($userId, $courseId): float
    {
        $course = Course::with('lessons.quizAttempts')->find($courseId);
        
        if (!$course) {
            return 0;
        }

        $quizLessons = $course->lessons()->where('type', 'quiz')->get();
        
        if ($quizLessons->isEmpty()) {
            return 0;
        }

        $totalScore = 0;
        $quizCount = 0;

        foreach ($quizLessons as $lesson) {
            // Get user's best passed attempt for this lesson
            $bestAttempt = QuizAttempt::where('user_id', $userId)
                ->where('lesson_id', $lesson->id)
                ->where('passed', true)
                ->orderBy('score', 'desc')
                ->first();

            if ($bestAttempt) {
                $totalScore += $bestAttempt->score;
                $quizCount++;
            }
        }

        return $quizCount > 0 ? round($totalScore / $quizCount, 2) : 0;
    }

    /**
     * Get post-test best score for user in a course
     */
    public function getPostTestScore($userId, $courseId): float
    {
        $course = Course::with('postTest')->find($courseId);
        
        if (!$course || !$course->postTest) {
            return 0;
        }

        return $course->postTest->getUserBestScore($userId);
    }

    /**
     * Calculate final weighted score
     */
    public function calculateFinalScore($userId, $courseId): float
    {
        $course = Course::find($courseId);
        
        if (!$course) {
            return 0;
        }

        $quizWeight = $course->quiz_weight ?? 30;
        $postTestWeight = $course->post_test_weight ?? 70;

        // Ensure weights sum to 100
        $totalWeight = $quizWeight + $postTestWeight;
        if ($totalWeight == 0) {
            return 0;
        }

        $quizAvg = $this->calculateQuizAverage($userId, $courseId);
        $postTestScore = $this->getPostTestScore($userId, $courseId);

        // If no post-test exists, use only quiz
        if (!$course->postTest) {
            return $quizAvg;
        }

        // If no quizzes exist, use only post-test
        $quizLessons = $course->lessons()->where('type', 'quiz')->count();
        if ($quizLessons == 0) {
            return $postTestScore;
        }

        // Calculate weighted score
        $finalScore = (($quizAvg * $quizWeight) + ($postTestScore * $postTestWeight)) / $totalWeight;

        return round($finalScore, 2);
    }

    /**
     * Determine grade from score
     */
    public function determineGrade($score): string
    {
        return CourseGrade::determineGrade($score);
    }

    /**
     * Check if score passes
     */
    public function isPassing($score, $passingGrade = 60): bool
    {
        return $score >= $passingGrade;
    }

    /**
     * Update or create course grade for user
     */
    public function updateCourseGrade($userId, $courseId): CourseGrade
    {
        $course = Course::find($courseId);
        
        if (!$course) {
            throw new \Exception('Course not found');
        }

        $quizAvg = $this->calculateQuizAverage($userId, $courseId);
        $postTestScore = $this->getPostTestScore($userId, $courseId);
        $finalScore = $this->calculateFinalScore($userId, $courseId);
        $grade = $this->determineGrade($finalScore);
        $passed = $this->isPassing($finalScore, $course->passing_grade ?? 60);

        $courseGrade = CourseGrade::updateOrCreate(
            [
                'user_id' => $userId,
                'course_id' => $courseId,
            ],
            [
                'quiz_avg_score' => $quizAvg,
                'post_test_score' => $postTestScore,
                'final_score' => $finalScore,
                'grade' => $grade,
                'passed' => $passed,
                'calculated_at' => now(),
            ]
        );
        
        // Clear cache after update
        $this->clearGradeCache($userId, $courseId);
        
        return $courseGrade;
    }

    /**
     * Recalculate grades for all users in a course.
     *
     * Paket E (E12): peserta yang SUDAH punya sertifikat untuk kursus ini dilewati. Predikat di baris nilai mereka (mis. predikat
     * lama sebelum E12) dipakai sertifikat yang sudah terbit, dan hitung ulang massal menulis ulang predikat dengan skala baru
     * tanpa sengaja. Yang dikembalikan hanya jumlah yang benar-benar dihitung ulang; lihat recalculateCourseGradesReport().
     */
    public function recalculateCourseGrades($courseId): int
    {
        return $this->recalculateCourseGradesReport($courseId)['updated'];
    }

    /** @return array{updated: int, skipped: int} skipped = peserta bersertifikat yang sengaja tidak disentuh */
    public function recalculateCourseGradesReport($courseId): array
    {
        $course = Course::with('enrollments')->find($courseId);

        if (!$course) {
            return ['updated' => 0, 'skipped' => 0];
        }

        $certified = \App\Models\Certificate::where('course_id', $courseId)->pluck('user_id')->flip();

        $updated = 0;
        $skipped = 0;
        foreach ($course->enrollments as $enrollment) {
            if ($certified->has($enrollment->user_id)) {
                $skipped++;
                continue;
            }

            $this->updateCourseGrade($enrollment->user_id, $courseId);
            $updated++;
        }

        return ['updated' => $updated, 'skipped' => $skipped];
    }
    
    /**
     * Get cache key for course grade
     */
    protected function getCacheKey($userId, $courseId): string
    {
        return "course_grade_{$userId}_{$courseId}";
    }
    
    /**
     * Clear grade cache for user
     */
    public function clearGradeCache($userId, $courseId): void
    {
        Cache::forget($this->getCacheKey($userId, $courseId));
    }
    
    /**
     * Get cached course grade or calculate
     */
    public function getCachedCourseGrade($userId, $courseId): ?CourseGrade
    {
        return Cache::remember(
            $this->getCacheKey($userId, $courseId),
            3600, // 1 hour
            function() use ($userId, $courseId) {
                return CourseGrade::where('user_id', $userId)
                    ->where('course_id', $courseId)
                    ->first();
            }
        );
    }
}
