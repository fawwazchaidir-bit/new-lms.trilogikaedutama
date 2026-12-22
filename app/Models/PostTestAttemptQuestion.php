<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Snapshot pivot: locks which questions appear in an attempt and in what order.
 * Once created, this record is immutable — guaranteeing BNSP exam integrity
 * even if the session expires or the user refreshes.
 */
class PostTestAttemptQuestion extends Model
{
    use HasFactory;

    protected $fillable = [
        'attempt_id',
        'question_id',
        'course_module_id',
        'module_title',
        'point',
        'display_order',
    ];

    public function attempt()
    {
        return $this->belongsTo(PostTestAttempt::class, 'attempt_id');
    }

    public function question()
    {
        return $this->belongsTo(PostTestQuestion::class, 'question_id');
    }
}
