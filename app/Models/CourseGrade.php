<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CourseGrade extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'course_id',
        'quiz_avg_score',
        'post_test_score',
        'final_score',
        'grade',
        'passed',
        'calculated_at',
    ];

    protected $casts = [
        'quiz_avg_score' => 'decimal:2',
        'post_test_score' => 'decimal:2',
        'final_score' => 'decimal:2',
        'passed' => 'boolean',
        'calculated_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * Determine grade label from score
     */
    public static function determineGrade($score)
    {
        if ($score >= 90) return 'Kompeten';
        if ($score >= 80) return 'Sangat Baik';
        if ($score >= 70) return 'Baik';
        if ($score >= 60) return 'Cukup';
        return 'Tidak Kompeten';
    }

    /**
     * Get grade badge color for UI
     */
    public function getGradeBadgeColorAttribute()
    {
        return match ($this->grade) {
            'Kompeten' => 'bg-green-500',
            'Sangat Baik' => 'bg-blue-500',
            'Baik' => 'bg-cyan-500',
            'Cukup' => 'bg-yellow-500',
            default => 'bg-red-500',
        };
    }
}
