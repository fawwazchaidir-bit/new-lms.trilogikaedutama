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

    /** Penanda 'mode' pada baris moduleQuotaPlan() bila jumlah total (random_questions_count) dibagi rata ke UK (L-11). */
    public const QUOTA_MODE_TOTAL = 'total';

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
     *
     * Dua mode, dipilih dari random_questions_count (N):
     *
     * 1. N KOSONG (perilaku lama, tidak berubah): kuota manual k (1 <= k <= pool) menggantikan kuota otomatis; k > pool dipotong ke
     *    pool. Baris hanya berisi empat kunci di atas.
     * 2. N TERISI dan ada soal aktif yang dipetakan ke UK (L-11, "total dibagi rata"): N adalah jumlah total soal yang diterima
     *    peserta. Soal yang belum dipetakan ikut semua dan dihitung di dalam N; sisanya dibagi rata ke semua UK yang punya soal
     *    aktif (splitTotalAcrossModules). Kuota manual TIDAK dibaca (datanya tetap di post_test_module_quotas dan berlaku lagi bila
     *    N dikosongkan), 'manual' selalu false, dan tiap baris diberi penanda 'mode' => 'total' supaya tampilan bisa membedakannya.
     *
     * Rencana ini dipakai bersama oleh pengundian (pickQuestionsPerModule), jumlah soal per percobaan (questionsPerAttempt), dan
     * tampilan admin, sehingga angka yang dilihat admin selalu sama dengan yang diterima peserta.
     *
     * @return array<int, array{module_id:int,pool:int,quota:int,manual:bool,mode?:string}>
     */
    public function moduleQuotaPlan(): array
    {
        $groups = $this->questions()->get(['id', 'course_module_id'])
            ->groupBy(fn ($q) => (int) ($q->course_module_id ?? 0));

        $moduleOrder = CourseModule::where('course_id', $this->course_id)
            ->orderBy('order')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();

        $ids = array_values(array_unique(array_merge(
            array_values(array_filter($moduleOrder, fn ($id) => $groups->has($id))),
            $groups->keys()->filter(fn ($id) => $id !== 0)->values()->all(),
        )));

        $total = (int) $this->random_questions_count;
        if ($total >= 1 && $ids !== []) {
            return $this->totalQuotaPlan($groups, $ids, $total);
        }

        $manual = $this->moduleQuotas()->pluck('questions_count', 'course_module_id')
            ->mapWithKeys(fn ($v, $k) => [(int) $k => (int) $v]);

        $allowRetry = $this->retryDrawsDiffer();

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

    /**
     * Rencana mode "total dibagi rata" (L-11): N = jumlah total soal per percobaan.
     *
     * Soal belum dipetakan (kelompok 0) ikut semua dan dihitung di dalam N; sisa N dibagi rata ke UK (splitTotalAcrossModules).
     *
     * @param  \Illuminate\Support\Collection  $groups  soal aktif per UK (kunci 0 = belum dipetakan)
     * @param  array<int,int>  $ids  id UK yang punya soal aktif, berurutan (urutan modul di kursus, lalu modul lain)
     * @return array<int, array{module_id:int,pool:int,quota:int,manual:bool,mode:string}>
     */
    protected function totalQuotaPlan($groups, array $ids, int $total): array
    {
        $unmapped = $groups->has(0) ? $groups[0]->count() : 0;

        $pools = [];
        foreach ($ids as $moduleId) {
            $pools[$moduleId] = $groups[$moduleId]->count();
        }

        $quotas = self::splitTotalAcrossModules($pools, $total - $unmapped);

        $plan = [];
        foreach ($ids as $moduleId) {
            $plan[] = [
                'module_id' => $moduleId,
                'pool' => $pools[$moduleId],
                'quota' => $quotas[$moduleId],
                'manual' => false,
                'mode' => self::QUOTA_MODE_TOTAL,
            ];
        }

        if ($unmapped > 0) {
            $plan[] = ['module_id' => 0, 'pool' => $unmapped, 'quota' => $unmapped, 'manual' => false, 'mode' => self::QUOTA_MODE_TOTAL];
        }

        return $plan;
    }

    /**
     * Bagi $total soal secara RATA ke UK, dibatasi jumlah soal aktif tiap UK (L-11). Murni dan deterministik (tanpa acak): hasil sama
     * di tiap panggilan, jadi angka di tampilan admin sama dengan yang diterima peserta.
     *
     * Cara kerja ("pengisian air"):
     *  1. dasar = floor(sisa / jumlah UK yang masih terbuka). UK yang jumlah soalnya <= dasar DIPENUHI (kuota = semua soalnya),
     *     lalu dibuang dari yang terbuka; kelebihannya otomatis ikut dibagi ke UK lain pada putaran berikutnya. Ulangi sampai tidak
     *     ada UK yang terpenuhi lagi.
     *  2. UK yang tersisa masing-masing mendapat dasar, dan sisa pembagian (sisa mod jumlah UK) diberikan +1 ke UK dengan bank
     *     TERBESAR lebih dulu; bila sama besar, UK yang lebih awal di urutan kursus. UK ini selalu punya soal lebih banyak dari
     *     dasar, jadi +1 selalu muat.
     *
     * Ketahanan (percobaan baru tidak boleh gagal bila bank berubah sesudah N disimpan): $total di bawah jumlah UK diangkat ke
     * satu soal per UK; $total di atas jumlah seluruh soal berarti semua UK dipenuhi (ambil semua).
     *
     * @param  array<int,int>  $pools  module_id => jumlah soal aktif UK itu (>= 1), berurutan menurut urutan UK di kursus
     * @param  int  $total  jumlah yang dibagikan ke UK (N dikurangi soal belum dipetakan)
     * @return array<int,int>  module_id => kuota (1 <= kuota <= pool)
     */
    public static function splitTotalAcrossModules(array $pools, int $total): array
    {
        if ($pools === []) {
            return [];
        }

        $position = array_flip(array_keys($pools));
        $quota = [];
        $open = $pools;
        $remaining = max($total, count($pools));

        while ($open !== []) {
            $base = intdiv($remaining, count($open));
            $full = array_filter($open, fn (int $pool) => $pool <= $base);

            if ($full === []) {
                break;
            }

            foreach ($full as $moduleId => $pool) {
                $quota[$moduleId] = $pool;
                $remaining -= $pool;
                unset($open[$moduleId]);
            }
        }

        if ($open !== []) {
            $base = intdiv($remaining, count($open));
            $extra = $remaining % count($open);

            $byPriority = array_keys($open);
            usort($byPriority, fn (int $a, int $b) => [$open[$b], $position[$a]] <=> [$open[$a], $position[$b]]);

            foreach ($byPriority as $rank => $moduleId) {
                $quota[$moduleId] = $base + ($rank < $extra ? 1 : 0);
            }
        }

        // Kembalikan menurut urutan UK yang diberikan (kunci diisi acak-urutan di atas).
        return array_replace(array_fill_keys(array_keys($pools), 0), $quota);
    }

    /**
     * Hitungan bank AKTIF untuk validasi mode total: seluruh soal aktif, yang belum dipetakan, dan UK yang punya soal aktif.
     * Satu kueri; soal arsip tidak ikut (relasi questions()).
     *
     * @return array{bank:int,unmapped:int,modules:int}
     */
    public function bankBreakdown(): array
    {
        $rows = $this->questions()->reorder()->toBase()
            ->selectRaw('post_test_questions.course_module_id as module_id, COUNT(*) as n')
            ->groupBy('post_test_questions.course_module_id')
            ->get();

        $unmapped = (int) $rows->whereNull('module_id')->sum('n');

        return [
            'bank' => (int) $rows->sum('n'),
            'unmapped' => $unmapped,
            'modules' => $rows->whereNotNull('module_id')->count(),
        ];
    }

    /**
     * Ringkasan mode "total dibagi rata" untuk tampilan admin, dihitung dari rencana yang SAMA dengan pengundian. null bila mode itu
     * tidak berlaku (N kosong, atau tidak ada soal aktif yang dipetakan ke UK).
     *
     * 'groups' = daftar [jumlah UK, soal per UK] menaik menurut soal per UK, mis. [[8, 3], [4, 4]] untuk "8 UK x 3 dan 4 UK x 4".
     * 'below_minimum' / 'above_bank': N tersimpan di luar batas karena bank berubah sesudah disimpan; peserta tetap bisa memulai
     * (minimum 1 soal per UK ditambah semua yang belum dipetakan; di atas bank = semua soal).
     * 'all_full': tiap UK mengambil semua soalnya (tidak ada variasi antar percobaan).
     *
     * @param  array<int, array{module_id:int,pool:int,quota:int,manual:bool,mode?:string}>|null  $plan  rencana yang sudah dihitung (opsional)
     * @return array{n:int,per_attempt:int,bank:int,modules:int,unmapped:int,minimum:int,groups:array<int,array{0:int,1:int}>,below_minimum:bool,above_bank:bool,all_full:bool}|null
     */
    public function totalQuotaSummary(?array $plan = null): ?array
    {
        $plan ??= $this->moduleQuotaPlan();

        if ($plan === [] || ($plan[0]['mode'] ?? null) !== self::QUOTA_MODE_TOTAL) {
            return null;
        }

        $rows = collect($plan);
        $modules = $rows->where('module_id', '!=', 0);
        $unmapped = (int) $rows->where('module_id', 0)->sum('pool');
        $bank = (int) $rows->sum('pool');
        $n = (int) $this->random_questions_count;
        $minimum = $modules->count() + $unmapped;

        return [
            'n' => $n,
            'per_attempt' => (int) $rows->sum('quota'),
            'bank' => $bank,
            'modules' => $modules->count(),
            'unmapped' => $unmapped,
            'minimum' => $minimum,
            'groups' => $modules->countBy('quota')->sortKeys()->map(fn ($count, $quota) => [(int) $count, (int) $quota])->values()->all(),
            'below_minimum' => $n < $minimum,
            'above_bank' => $n > $bank,
            'all_full' => $modules->every(fn ($row) => $row['quota'] === $row['pool']),
        ];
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
