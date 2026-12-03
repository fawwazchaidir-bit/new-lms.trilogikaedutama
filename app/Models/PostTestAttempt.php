<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PostTestAttempt extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'post_test_id',
        'score',
        'passed',
        'started_at',
        'completed_at',
        'question_order_seed',
    ];

    protected $casts = [
        'passed' => 'boolean',
        'score' => 'decimal:2',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'question_order_seed' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function postTest()
    {
        return $this->belongsTo(PostTest::class);
    }

    public function answers()
    {
        return $this->hasMany(PostTestAnswer::class, 'attempt_id');
    }

    /**
     * Snapshot of which questions are locked to this attempt.
     */
    public function snapshotQuestions()
    {
        return $this->hasMany(PostTestAttemptQuestion::class, 'attempt_id')
                    ->orderBy('display_order');
    }

    /**
     * Check if attempt is still in progress
     */
    public function isInProgress()
    {
        return is_null($this->completed_at);
    }

    /**
     * Check if attempt has expired (if time limit exists)
     */
    public function isExpired()
    {
        if (!$this->postTest->duration_minutes) {
            return false;
        }
        
        $deadline = $this->started_at->addMinutes($this->postTest->duration_minutes);
        return now()->isAfter($deadline);
    }

    /**
     * Get remaining time in seconds (null if no limit)
     */
    public function getRemainingSeconds()
    {
        if (!$this->postTest->duration_minutes) {
            return null;
        }
        
        $deadline = $this->started_at->addMinutes($this->postTest->duration_minutes);
        $remaining = now()->diffInSeconds($deadline, false);
        
        return max(0, (int) $remaining);
    }

    /**
     * Skor per Unit Kompetensi, dihitung dari snapshot soal (UK + poin dibekukan saat percobaan dibuat)
     * dan jawaban attempt. Tidak membuka kunci jawaban: hanya poin diperoleh / total per UK.
     * Percobaan lama (snapshot tanpa UK) jatuh ke satu kelompok 'Lainnya' sehingga rincian disembunyikan.
     *
     * @param  array<int,int>  $attemptIds
     * @return array<int, list<array{module_id:int,title:string,earned:int,total:int,percent:float}>>  keyed by attempt id
     */
    public static function moduleScoresFor(array $attemptIds): array
    {
        $attemptIds = array_values(array_unique(array_map('intval', $attemptIds)));
        if (!$attemptIds) {
            return [];
        }

        $snap = (new PostTestAttemptQuestion)->getTable();
        $question = (new PostTestQuestion)->getTable();
        $answer = (new PostTestAnswer)->getTable();

        $rows = \Illuminate\Support\Facades\DB::table("{$snap} as s")
            ->join("{$question} as q", 'q.id', '=', 's.question_id')
            ->leftJoin("{$answer} as a", function ($join) {
                $join->on('a.attempt_id', '=', 's.attempt_id')->on('a.question_id', '=', 's.question_id');
            })
            ->whereIn('s.attempt_id', $attemptIds)
            ->groupBy('s.attempt_id', 's.course_module_id', 's.module_title')
            ->selectRaw('s.attempt_id, s.course_module_id as module_id, s.module_title as module_title, SUM(COALESCE(s.point, q.point)) as total, SUM(CASE WHEN a.is_correct = 1 THEN COALESCE(s.point, q.point) ELSE 0 END) as earned')
            ->get();

        $titles = CourseModule::whereIn('id', $rows->pluck('module_id')->filter()->unique())->pluck('title', 'id');
        $order = CourseModule::whereIn('id', $rows->pluck('module_id')->filter()->unique())->pluck('order', 'id');

        $result = [];
        foreach ($rows->sortBy(fn ($r) => $r->module_id ? ($order[$r->module_id] ?? PHP_INT_MAX - 1) : PHP_INT_MAX) as $r) {
            $total = (int) $r->total;
            $result[(int) $r->attempt_id][] = [
                'module_id' => (int) ($r->module_id ?? 0),
                'title' => $r->module_id ? ($r->module_title ?: ($titles[$r->module_id] ?? 'Unit Kompetensi')) : 'Lainnya',
                'earned' => (int) $r->earned,
                'total' => $total,
                'percent' => $total > 0 ? round(((int) $r->earned / $total) * 100, 1) : 0.0,
            ];
        }

        return $result;
    }
}
