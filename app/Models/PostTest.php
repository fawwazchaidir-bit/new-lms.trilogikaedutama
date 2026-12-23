<?php

namespace App\Models;

use App\Support\PostTestArchiveSchema;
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

    /**
     * Soal AKTIF (belum diarsipkan), berurutan. Inilah satu-satunya relasi yang dipakai pengundian: pool, kuota, jumlah soal per
     * percobaan, total poin, peringatan "belum dipetakan", dan pratinjau sebelum mulai. Soal arsip TIDAK ada di sini.
     *
     * L-10: relasi ini sengaja aman-secara-bawaan. Kegagalan terburuk adalah soal arsip ikut diundi atau terhitung (merusak
     * asesmen), bukan soal arsip yang tidak terlihat. Kode yang butuh SEMUA soal (daftar admin, riwayat nilai) memakai
     * allQuestions() atau membaca snapshot percobaan, dan harus memilihnya secara sadar.
     *
     * Sebelum migrasi kolom arsip dijalankan (kode terpasang lebih dulu) relasi ini tanpa filter, sama seperti sebelum L-10.
     * Kolom dikualifikasi dengan nama tabel supaya aman bila relasi ini di-join.
     */
    public function questions()
    {
        $relation = $this->hasMany(PostTestQuestion::class)->orderBy('order');

        return PostTestArchiveSchema::ready()
            ? $relation->whereNull('post_test_questions.archived_at')
            : $relation;
    }

    /**
     * SEMUA soal Post-Test ini, termasuk yang diarsipkan. Hanya untuk daftar admin dan riwayat (ulasan dan nilai percobaan lama);
     * JANGAN dipakai untuk pengundian atau penghitungan pool.
     */
    public function allQuestions()
    {
        return $this->hasMany(PostTestQuestion::class)->orderBy('order');
    }

    /**
     * Ada soal arsip tetapi TIDAK ada satu pun soal aktif. Percobaan baru tidak boleh dimulai (undian kosong = percobaan skor 0 yang
     * menghabiskan jatah peserta). Post-Test tanpa soal sama sekali sengaja TIDAK termasuk: perilakunya tidak berubah dari sebelum L-10.
     */
    public function hasOnlyArchivedQuestions(): bool
    {
        return PostTestArchiveSchema::ready()
            && ! $this->questions()->exists()
            && $this->allQuestions()->whereNotNull('archived_at')->exists();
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
     * Total poin soal AKTIF (bank saat ini). Nilai percobaan lama tidak bergantung padanya: skor tersimpan dan dihitung dari snapshot.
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

        // Batas percobaan (kebijakan BNSP): hanya attempt yang sudah selesai dihitung. null = tanpa batas (e-learning mandiri).
        $max = $this->maxAttempts();

        return $max === null || $this->completedAttemptsCount($userId) < $max;
    }

    /**
     * Total percobaan yang diizinkan untuk satu peserta; null = TANPA BATAS.
     *
     * Pre-Test & Post-Test tanpa opsi ulang = 1 (di semua kursus). Post-Test yang boleh diulang: kursus e-learning mandiri
     * (courses.is_self_paced, Paket E / E12) = tanpa batas; selain itu = max_attempts (default 2, standar asesmen BNSP).
     * Penjaga di server (ProtectsTestAttempt) memakai nilai ini juga, bukan hanya tampilan.
     */
    public function maxAttempts(): ?int
    {
        if ($this->isPreTest() || !$this->allow_retry) {
            return 1;
        }

        if ($this->isSelfPaced()) {
            return null;
        }

        return max(1, (int) ($this->max_attempts ?: self::DEFAULT_MAX_ATTEMPTS));
    }

    public function hasUnlimitedAttempts(): bool
    {
        return $this->maxAttempts() === null;
    }

    /** Kursus pemilik Post-Test ini ditandai e-learning mandiri. */
    public function isSelfPaced(): bool
    {
        return (bool) $this->course?->is_self_paced;
    }

    public function completedAttemptsCount($userId): int
    {
        return $this->attempts()
            ->where('user_id', $userId)
            ->whereNotNull('completed_at')
            ->count();
    }

    /** Sisa percobaan; null = tanpa batas. */
    public function remainingAttempts($userId): ?int
    {
        $max = $this->maxAttempts();

        return $max === null ? null : max(0, $max - $this->completedAttemptsCount($userId));
    }

    /** Bank Soal otomatis hanya bermakna bila peserta memang punya lebih dari satu percobaan. */
    protected function retryDrawsDiffer(): bool
    {
        $max = $this->maxAttempts();

        return !$this->isPreTest() && (bool) $this->allow_retry && ($max === null || $max > 1);
    }

    /**
     * Jumlah soal per percobaan untuk mode Bank Soal tanpa pemetaan UK.
     *
     * - random_questions_count diisi dan lebih kecil dari bank -> dipakai.
     * - Post-Test yang boleh diulang pada kursus TANPA modul/UK: bila belum diisi dan bank cukup besar,
     *   dipakai otomatis ~70% (selalu < bank) supaya tiap percobaan mendapat soal berbeda.
     * - Kursus yang punya UK TIDAK memakai acak otomatis lintas-UK (bisa membuat satu UK tidak teruji
     *   sama sekali): selama soal belum dipetakan, semua soal tampil; acak otomatis berjalan per UK
     *   (moduleQuotaPlan) setelah soal dipetakan.
     * - Selain itu null = semua soal.
     * (Mode per-UK memakai moduleQuotaPlan().)
     */
    public function effectiveBankCount(): ?int
    {
        $pool = $this->questions()->count();
        $configured = (int) $this->random_questions_count;

        if ($configured > 0 && $configured < $pool) {
            return $configured;
        }

        if ($this->retryDrawsDiffer()
            && $pool >= self::MIN_POOL_FOR_BANK
            && !CourseModule::where('course_id', $this->course_id)->exists()) {
            return min($pool - 1, (int) ceil($pool * 0.7));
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

        $allowRetry = $this->retryDrawsDiffer();

        $ids = array_values(array_unique(array_merge(
            array_values(array_filter($moduleOrder, fn ($id) => $groups->has($id))),
            $groups->keys()->filter(fn ($id) => $id !== 0)->values()->all(),
        )));

        $plan = [];
        foreach ($ids as $moduleId) {
            $pool = $groups[$moduleId]->count();
            $k = (int) ($manual[$moduleId] ?? 0);
            // Kuota manual yang tidak valid lagi (kosong, atau lebih besar dari jumlah soal UK karena soal
            // dihapus/dipindah) jatuh ke kuota otomatis, sesuai spek.
            $isManual = $k >= 1 && $k <= $pool;

            $plan[] = [
                'module_id' => $moduleId,
                'pool' => $pool,
                'quota' => $isManual ? $k : self::autoModuleQuota($pool, $allowRetry),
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
     * - Ada soal yang dipetakan ke UK: ambil sesuai kuota per UK (moduleQuotaPlan);
     *   soal yang belum dipetakan selalu ikut semua. Tanpa shuffle, urutan = urutan UK.
     * - Tidak ada pemetaan: mode lama (jumlah otomatis/manual, selain itu semua soal).
     * - Pemilihan memprioritaskan soal yang paling jarang/belum pernah muncul pada percobaan lain
     *   peserta yang sama, sehingga percobaan berikutnya berbeda selama bank (UK) lebih besar dari kuota.
     *
     * Hasilnya (soal, urutan, UK, poin) dikunci permanen di post_test_attempt_questions; penilaian dan
     * skor per UK selalu dari snapshot ini, sehingga mengubah UK/kuota/poin sesudahnya tidak mengubah
     * attempt yang sudah dibuat.
     *
     * @return \Illuminate\Database\Eloquent\Collection<PostTestQuestion>
     */
    public function generateQuestionsForAttempt(PostTestAttempt $attempt): \Illuminate\Database\Eloquent\Collection
    {
        $allQuestions = $this->questions()->with('options')->get();
        $seen = $this->seenCountsFor($attempt);

        if ($allQuestions->whereNotNull('course_module_id')->isNotEmpty()) {
            $selectedQuestions = $this->pickQuestionsPerModule($allQuestions, $seen);
        } else {
            $count = $this->effectiveBankCount();
            $selectedQuestions = ($count && $count > 0 && $count < $allQuestions->count())
                ? $this->drawPreferringUnseen($allQuestions, $count, $seen)->sortBy('order')->values()
                : $allQuestions;
        }

        if ($this->shuffle_questions) {
            $selectedQuestions = $selectedQuestions->shuffle();
        }

        $titles = CourseModule::where('course_id', $this->course_id)->pluck('title', 'id');

        $order = 1;
        foreach ($selectedQuestions as $question) {
            PostTestAttemptQuestion::create([
                'attempt_id'       => $attempt->id,
                'question_id'      => $question->id,
                'course_module_id' => $question->course_module_id,
                'module_title'     => $question->course_module_id ? ($titles[$question->course_module_id] ?? null) : null,
                'point'            => $question->point,
                'display_order'    => $order++,
            ]);
        }

        return $selectedQuestions->values();
    }

    /**
     * Berapa kali tiap soal sudah muncul pada percobaan lain peserta ini di Post-Test ini.
     *
     * @return array<int,int> question_id => jumlah kemunculan
     */
    protected function seenCountsFor(PostTestAttempt $attempt): array
    {
        if (!$attempt->user_id) {
            return [];
        }

        $previousIds = $this->attempts()
            ->where('user_id', $attempt->user_id)
            ->where('id', '!=', $attempt->id)
            ->pluck('id');

        if ($previousIds->isEmpty()) {
            return [];
        }

        return PostTestAttemptQuestion::whereIn('attempt_id', $previousIds)
            ->selectRaw('question_id, COUNT(*) as seen')
            ->groupBy('question_id')
            ->pluck('seen', 'question_id')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    /**
     * Ambil $k soal dari $group: yang paling jarang muncul lebih dulu, acak di antara yang sama.
     */
    protected function drawPreferringUnseen($group, int $k, array $seen)
    {
        if ($k >= $group->count()) {
            return $group;
        }

        return $group->shuffle()
            ->sortBy(fn ($q) => $seen[$q->id] ?? 0)   // sortBy stabil: urutan acak dipertahankan antar-seri
            ->take($k)
            ->values();
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Collection<PostTestQuestion>  $allQuestions
     * @param  array<int,int>  $seen
     */
    protected function pickQuestionsPerModule($allQuestions, array $seen = [])
    {
        $byModule = $allQuestions->groupBy(fn ($q) => (int) ($q->course_module_id ?? 0));
        $picked = $allQuestions->take(0);

        foreach ($this->moduleQuotaPlan() as $row) {
            $group = $byModule->get($row['module_id'], $allQuestions->take(0));
            $chosen = $this->drawPreferringUnseen($group, $row['quota'], $seen);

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
            // Fallback lama: percobaan tanpa snapshot (sebelum fitur snapshot) memakai seluruh soal, TERMASUK arsip, supaya ulasan dan
            // nilai lama tetap utuh. Hanya bila percobaan itu punya riwayat (selesai atau sudah ada jawaban): percobaan BARU yang
            // undiannya kosong (semua soal diarsipkan) tidak boleh membuka soal arsip lewat jalur ini.
            $hasHistory = $attempt->completed_at !== null
                || PostTestAnswer::where('attempt_id', $attempt->id)->exists();

            return ($hasHistory ? $this->allQuestions() : $this->questions())->with('options')->get();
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
