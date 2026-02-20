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
        'passing_score',
        'shuffle_questions',
        'shuffle_options',
        'is_active',
    ];

    protected $casts = [
        'allow_retry' => 'boolean',
        'shuffle_questions' => 'boolean',
        'shuffle_options' => 'boolean',
        'is_active' => 'boolean',
    ];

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
        
        // If allow retry and already passed, no need to retry
        if ($this->hasUserPassed($userId)) {
            return false;
        }
        
        return true;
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
}
