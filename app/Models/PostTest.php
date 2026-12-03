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

    public function moduleQuotas()
    {
        return $this->hasMany(PostTestModuleQuota::class);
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
     * Jumlah soal per percobaan untuk mode Bank Soal lama (tanpa pemetaan UK).
     *
     * Hanya berlaku bila admin mengisi random_questions_count DAN nilainya lebih kecil dari bank.
     * Selain itu null = semua soal. (Mode per-UK memakai moduleQuotaPlan(), lihat di bawah.)
     */
    public function effectiveBankCount(): ?int
    {
        $pool = $this->questions()->count();
        $configured = (int) $this->random_questions_count;

        if ($configured > 0 && $configured < $pool) {
            return $configured;
        }

        return null;
    }

    /** Apakah ada soal yang sudah dipetakan ke Unit Kompetensi (mode Bank Soal per UK)? */
    public function usesModuleBank(): bool
    {
        return $this->questions()->whereNotNull('course_module_id')->exists();
    }

    /**
     * Kuota otomatis per UK: bila boleh diulang & UK punya >= 2 soal, ambil ~70% (selalu < jumlah soal UK,
     * minimal 1) supaya percobaan kedua bisa berbeda. UK 1 soal selalu muncul. Selain itu semua soal UK.
     */
    public static function autoModuleQuota(int $pool, bool $allowRetry): int
    {
        if ($pool <= 1 || !$allowRetry) {
            return max(0, $pool);
        }

        return max(1, min($pool - 1, (int) ceil($pool * 0.7)));
    }

    /**
     * Rencana pengambilan soal per UK untuk satu percobaan.
     *
     * Tiap baris: ['module_id' => int (0 = belum dipetakan), 'pool' => int, 'quota' => int, 'manual' => bool].
     * Urutan: modul sesuai urutan kursus, lalu modul lain, lalu soal yang belum dipetakan (selalu masuk semua).
     * Kuota manual k (1 <= k <= pool) menggantikan kuota otomatis; k > pool dipotong ke pool.
     *
     * @return array<int, array{module_id:int,pool:int,quota:int,manual:bool}>
     */
    public function moduleQuotaPlan(): array
    {
        $groups = $this->questions()->get(['id', 'course_module_id'])
            ->groupBy(fn ($q) => (int) ($q->course_module_id ?? 0));

        $moduleOrder = CourseModule::where('course_id', $this->course_id)
            ->orderBy('order')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();

        $manual = $this->moduleQuotas()->pluck('questions_count', 'course_module_id')
            ->mapWithKeys(fn ($v, $k) => [(int) $k => (int) $v]);

        $allowRetry = !$this->isPreTest() && (bool) $this->allow_retry;

        $ids = array_values(array_unique(array_merge(
            array_values(array_filter($moduleOrder, fn ($id) => $groups->has($id))),
            $groups->keys()->filter(fn ($id) => $id !== 0)->values()->all(),
        )));

        $plan = [];
        foreach ($ids as $moduleId) {
            $pool = $groups[$moduleId]->count();
            $k = (int) ($manual[$moduleId] ?? 0);
            $isManual = $k >= 1;

            $plan[] = [
                'module_id' => $moduleId,
                'pool' => $pool,
                'quota' => $isManual ? min($k, $pool) : self::autoModuleQuota($pool, $allowRetry),
                'manual' => $isManual,
            ];
        }

        if ($groups->has(0)) {
            $pool = $groups[0]->count();
            $plan[] = ['module_id' => 0, 'pool' => $pool, 'quota' => $pool, 'manual' => false];
        }

        return $plan;
    }

    /** Total soal yang diterima peserta pada satu percobaan. */
    public function questionsPerAttempt(): int
    {
        if ($this->usesModuleBank()) {
            return (int) collect($this->moduleQuotaPlan())->sum('quota');
        }

        return $this->effectiveBankCount() ?? $this->questions()->count();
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
     * - Ada soal yang dipetakan ke UK: ambil acak sesuai kuota per UK (moduleQuotaPlan);
     *   soal yang belum dipetakan selalu ikut semua. Tanpa shuffle, urutan = urutan UK.
     * - Tidak ada pemetaan: mode lama (random_questions_count manual, selain itu semua soal).
     *
     * Hasilnya dikunci permanen di post_test_attempt_questions; penilaian selalu dari snapshot ini,
     * sehingga mengubah UK/kuota setelah percobaan dimulai tidak mengubah soal attempt yang berjalan.
     *
     * @return \Illuminate\Database\Eloquent\Collection<PostTestQuestion>
     */
    public function generateQuestionsForAttempt(PostTestAttempt $attempt): \Illuminate\Database\Eloquent\Collection
    {
        $allQuestions = $this->questions()->with('options')->get();

        if ($allQuestions->whereNotNull('course_module_id')->isNotEmpty()) {
            $selectedQuestions = $this->pickQuestionsPerModule($allQuestions);
        } else {
            $count = $this->effectiveBankCount();
            $selectedQuestions = ($count && $count > 0 && $count < $allQuestions->count())
                ? $allQuestions->shuffle()->take($count)->sortBy('order')->values()
                : $allQuestions;
        }

        if ($this->shuffle_questions) {
            $selectedQuestions = $selectedQuestions->shuffle();
        }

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
     * @param  \Illuminate\Database\Eloquent\Collection<PostTestQuestion>  $allQuestions
     */
    protected function pickQuestionsPerModule($allQuestions)
    {
        $byModule = $allQuestions->groupBy(fn ($q) => (int) ($q->course_module_id ?? 0));
        $picked = $allQuestions->take(0);

        foreach ($this->moduleQuotaPlan() as $row) {
            $group = $byModule->get($row['module_id'], $allQuestions->take(0));
            $chosen = $row['quota'] >= $group->count()
                ? $group
                : $group->shuffle()->take($row['quota']);

            $picked = $picked->concat($chosen->sortBy('order')->values());
        }

        return $picked->values();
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
