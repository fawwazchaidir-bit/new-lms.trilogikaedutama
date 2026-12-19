<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Lesson extends Model
{
    use HasFactory;

    protected $fillable = [
        'module_id',
        'title',
        'slug',
        'type',
        'content',
        'duration',
        'order',
        'is_preview',
        'is_bonus',
        'passing_score',
        'quiz_retry_policy',
        'quiz_max_attempts',
        'quiz_time_limit',
        'quiz_complete_on',
        'quiz_shuffle_questions',
        'quiz_questions_per_attempt',
        'quiz_show_answers',
    ];

    protected $casts = [
        'is_preview' => 'boolean',
        'is_bonus' => 'boolean',
        'quiz_shuffle_questions' => 'boolean',
        'quiz_questions_per_attempt' => 'integer',
    ];

    public function module()
    {
        return $this->belongsTo(CourseModule::class, 'module_id');
    }

    public function progress()
    {
        return $this->hasMany(LessonProgress::class);
    }

    public function questions()
    {
        return $this->hasMany(Question::class)->orderBy('order');
    }

    public function quizQuestionCount(int $bankSize): int
    {
        return min($bankSize, $this->quiz_questions_per_attempt ?? $bankSize);
    }

    public function quizAttempts()
    {
        return $this->hasMany(QuizAttempt::class);
    }

    /**
     * Check if user can retry the quiz
     */
    public function userCanRetry($userId): bool
    {
        $retryPolicy = $this->quiz_retry_policy ?? 'unlimited';
        
        if ($retryPolicy === 'unlimited') {
            return true;
        }
        
        $attemptCount = $this->quizAttempts()
            ->where('user_id', $userId)
            ->whereNotNull('completed_at')
            ->count();
        
        if ($retryPolicy === 'no_retry') {
            return $attemptCount === 0;
        }
        
        // limited
        return $attemptCount < ($this->quiz_max_attempts ?? 1);
    }

    /**
     * Get remaining attempts for user
     */
    public function getRemainingAttempts($userId): ?int
    {
        $retryPolicy = $this->quiz_retry_policy ?? 'unlimited';
        
        if ($retryPolicy === 'unlimited') {
            return null; // unlimited
        }
        
        $attemptCount = $this->quizAttempts()
            ->where('user_id', $userId)
            ->whereNotNull('completed_at')
            ->count();
        
        $maxAttempts = $retryPolicy === 'no_retry' 
            ? 1 
            : ($this->quiz_max_attempts ?? 1);
        
        return max(0, $maxAttempts - $attemptCount);
    }

    /**
     * Kuis ini syarat kelulusan (materi baru dianggap selesai bila lulus)?
     */
    public function quizRequiresPass(): bool
    {
        return $this->type === 'quiz' && ($this->quiz_complete_on ?? 'pass') === 'pass';
    }

    /**
     * Soal kuis diacak? Kuis syarat kelulusan SELALU diacak (kebijakan Owner),
     * apa pun nilai quiz_shuffle_questions.
     */
    public function shouldShuffleQuestions(): bool
    {
        return (bool) $this->quiz_shuffle_questions || $this->quizRequiresPass();
    }

    /**
     * Kebijakan tampilan jawaban benar yang berlaku.
     * Kuis syarat kelulusan yang boleh diulang tidak boleh memakai 'show':
     * dipaksa menjadi 'hide_until_pass' agar jawaban tidak bisa disalin di percobaan berikutnya.
     */
    public function effectiveShowAnswersPolicy(): string
    {
        $policy = $this->quiz_show_answers ?? 'hide_until_pass';

        if ($policy === 'show' && $this->quizRequiresPass() && ($this->quiz_retry_policy ?? 'unlimited') !== 'no_retry') {
            return 'hide_until_pass';
        }

        return $policy;
    }

    /**
     * Check if correct answers should be shown to user
     */
    public function shouldShowAnswers($passed): bool
    {
        $showAnswers = $this->effectiveShowAnswersPolicy();

        if ($showAnswers === 'show') {
            return true;
        }

        if ($showAnswers === 'hide') {
            return false;
        }

        // hide_until_pass
        return (bool) $passed;
    }

    public function taskSubmissions()
    {
        return $this->hasMany(LessonTaskSubmission::class);
    }

    public function userSubmission($userId = null)
    {
        return $this->taskSubmissions()->where('user_id', $userId ?? auth()->id())->first();
    }
}

