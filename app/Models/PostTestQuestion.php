<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PostTestQuestion extends Model
{
    use HasFactory;

    protected $fillable = [
        'post_test_id',
        'course_module_id',
        'question_text',
        'order',
        'point',
    ];

    public function postTest()
    {
        return $this->belongsTo(PostTest::class);
    }

    public function module()
    {
        return $this->belongsTo(CourseModule::class, 'course_module_id');
    }

    public function options()
    {
        return $this->hasMany(PostTestOption::class)->orderBy('order');
    }

    public function correctOption()
    {
        return $this->hasOne(PostTestOption::class)->where('is_correct', true);
    }

    /**
     * Get shuffled options for the question
     * Uses session-based seed for consistent shuffling per user session
     */
    public function getShuffledOptionsAttribute()
    {
        $postTest = $this->postTest;
        
        // If shuffle not enabled, return as-is
        if (!$postTest || !$postTest->shuffle_options) {
            return $this->options;
        }
        
        // Use session ID + question ID as seed
        $seed = crc32(session()->getId() . '_pt_' . $this->id);
        
        $options = $this->options->toArray();
        mt_srand($seed);
        shuffle($options);
        mt_srand();
        
        return collect($options)->map(function ($option) {
            return (object) $option;
        });
    }
}
