<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Question extends Model
{
    use HasFactory;

    protected $fillable = [
        'lesson_id',
        'question_text',
        'order',
    ];

    /**
     * Get shuffled options for the question.
     * Uses a session-based seed for consistent shuffling per user session.
     */
    public function getShuffledOptionsAttribute()
    {
        // Use session ID + question ID as seed for consistent shuffle per user session
        $seed = crc32(session()->getId() . '_' . $this->id);
        
        $options = $this->options->toArray();
        mt_srand($seed);
        shuffle($options);
        mt_srand(); // Reset seed
        
        return collect($options)->map(function ($option) {
            return (object) $option;
        });
    }

    public function lesson()
    {
        return $this->belongsTo(Lesson::class);
    }

    public function options()
    {
        return $this->hasMany(QuestionOption::class)->orderBy('order');
    }

    public function correctOption()
    {
        return $this->hasOne(QuestionOption::class)->where('is_correct', true);
    }
}
