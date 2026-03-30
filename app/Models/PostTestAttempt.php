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
}
