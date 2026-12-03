<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PostTest extends Model
{
    use HasFactory;

    protected $fillable = [
        'course_id',
        'type',
        'title',
        'description',
        'duration_minutes',
        'allow_retry',
        'max_attempts',
        'passing_score',
        'shuffle_questions',
        'shuffle_options',
        'random_questions_count',
        'is_active',
    ];

    protected $casts = [
        'duration_minutes' => 'integer',
        'passing_score' => 'integer',
        'allow_retry' => 'boolean',
        'max_attempts' => 'integer',
        'shuffle_questions' => 'boolean',
        'shuffle_options' => 'boolean',
        'random_questions_count' => 'integer',
        'is_active' => 'boolean',
    ];

    /** Kebijakan BNSP: maksimal percobaan Post-Test yang boleh diulang. */
    public const DEFAULT_MAX_ATTEMPTS = 2;

    /** Bank Soal baru efektif bila ada cukup soal untuk membuat tiap percobaan berbeda. */
    public const MIN_POOL_FOR_BANK = 3;

    // Query Scopes
    public function scopePreTest($query)
    {
        return $query->where('type', 'pre_test');
    }

    public function scopePostTest($query)
    {
        return $query->where('type', 'post_test');
    }

    public function isPreTest(): bool
    {
        return $this->type === 'pre_test';
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function questions()
    {
        return $this->hasMany(PostTestQuestion::class)->orderBy('order');
    }

    public function attempts()
    {
        return $this->hasMany(PostTestAttempt::class);
    }

    /**
     * Get total points from all questions
     */
    public function getTotalPointsAttribute()
    {
        return $this->questions->sum('point');
    }

    /**
     * Check if user has passed this post-test
     */
    public function hasUserPassed($userId)
    {
        return $this->attempts()
            ->where('user_id', $userId)
            ->where('passed', true)
            ->exists();
    }

    /**
     * Check if user can retry the post-test
     */
    public function canUserRetry($userId)
    {
        // Pre-test: only 1 attempt allowed, no retry
        if ($this->isPreTest()) {
            $hasCompleted = $this->attempts()
                ->where('user_id', $userId)
                ->whereNotNull('completed_at')
                ->exists();
            return !$hasCompleted;
        }

        // If retry not allowed and user has completed attempt, cannot retry
        if (!$this->allow_retry) {
            $hasCompleted = $this->attempts()
                ->where('user_id', $userId)
                ->whereNotNull('completed_at')
                ->exists();
            
            return !$hasCompleted;
        }
        
        // Sudah lulus -> tidak perlu mengulang
        if ($this->hasUserPassed($userId)) {
            return false;
        }

        // Batas percobaan (kebijakan BNSP): hanya attempt yang sudah selesai dihitung
        return $this->completedAttemptsCount($userId) < $this->maxAttempts();
    }

    /**
     * Total percobaan yang diizinkan untuk satu peserta.
     * Pre-Test & Post-Test tanpa opsi ulang = 1; selain itu = max_attempts (default 2).
     */
    public function maxAttempts(): int
    {
        if ($this->isPreTest() || !$this->allow_retry) {
            return 1;
        }

        return max(1, (int) ($this->max_attempts ?: self::DEFAULT_MAX_ATTEMPTS));
    }

    public function completedAttemptsCount($userId): int
    {
        return $this->attempts()
            ->where('user_id', $userId)
            ->whereNotNull('completed_at')
            ->count();
    }

    public function remainingAttempts($userId): int
    {
        return max(0, $this->maxAttempts() - $this->completedAttemptsCount($userId));
    }

    /**
     * Jumlah soal per percobaan (Bank Soal).
     *
     * - Bila random_questions_count diisi dan lebih kecil dari bank -> dipakai.
     * - Post-Test yang boleh diulang WAJIB memakai Bank Soal (kebijakan BNSP): bila belum diisi
     *   dan bank cukup besar, dipakai otomatis ~70% dari bank (selalu lebih kecil dari bank)
     *   supaya tiap percobaan mendapat soal yang berbeda.
     * - Selain itu null = semua soal.
     */
    public function effectiveBankCount(): ?int
    {
        $pool = $this->questions()->count();
        $configured = (int) $this->random_questions_count;

        if ($configured > 0 && $configured < $pool) {
            return $configured;
        }

        if (!$this->isPreTest() && $this->allow_retry && $pool >= self::MIN_POOL_FOR_BANK) {
            return min($pool - 1, (int) ceil($pool * 0.7));
        }

        return null;
    }

    /**
     * Get user's best score
     */
    public function getUserBestScore($userId)
    {
        return $this->attempts()
            ->where('user_id', $userId)
            ->whereNotNull('completed_at')
            ->max('score') ?? 0;
    }

    /**
     * Get user's latest attempt
     */
    public function getUserLatestAttempt($userId)
    {
        return $this->attempts()
            ->where('user_id', $userId)
            ->latest()
            ->first();
    }

    /**
     * Generate and lock questions for a specific attempt (Bank Soal).
     *
     * If random_questions_count is set, randomly pick N questions from the pool.
     * Otherwise, use all questions. The selected questions and their display
     * order are permanently stored in post_test_attempt_questions.
     *
     * @return \Illuminate\Database\Eloquent\Collection<PostTestQuestion>
     */
    public function generateQuestionsForAttempt(PostTestAttempt $attempt): \Illuminate\Database\Eloquent\Collection
    {
        $allQuestions = $this->questions()->with('options')->get();

        // Determine which questions to use
        $count = $this->effectiveBankCount();
        if ($count && $count > 0 && $count < $allQuestions->count()) {
            $selectedQuestions = $allQuestions->random($count);
        } else {
            $selectedQuestions = $allQuestions;
        }

        // Shuffle question order if enabled
        if ($this->shuffle_questions) {
            $selectedQuestions = $selectedQuestions->shuffle();
        }

        // Lock snapshot into post_test_attempt_questions
        $order = 1;
        foreach ($selectedQuestions as $question) {
            PostTestAttemptQuestion::create([
                'attempt_id'    => $attempt->id,
                'question_id'   => $question->id,
                'display_order' => $order++,
            ]);
        }

        return $selectedQuestions->values();
    }

    /**
     * Load the locked question set for an existing attempt.
     *
     * @return \Illuminate\Database\Eloquent\Collection<PostTestQuestion>
     */
    public function getLockedQuestionsForAttempt(PostTestAttempt $attempt): \Illuminate\Database\Eloquent\Collection
    {
        $snapshotIds = PostTestAttemptQuestion::where('attempt_id', $attempt->id)
            ->orderBy('display_order')
            ->pluck('question_id');

        if ($snapshotIds->isEmpty()) {
            // Legacy fallback: no snapshot exists (old attempts), load all
            return $this->questions()->with('options')->get();
        }

        // Load questions in the locked display order
        $questions = PostTestQuestion::with('options')
            ->whereIn('id', $snapshotIds)
            ->get()
            ->sortBy(function ($q) use ($snapshotIds) {
                return $snapshotIds->search($q->id);
            })
            ->values();

        return $questions;
    }
}
