<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UserPoint extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'points',
        'type',
        'reference_id',
        'reference_type',
        'description',
    ];

    /**
     * Point types
     */
    const TYPE_LESSON_COMPLETE = 'lesson_complete';
    const TYPE_QUIZ_PASS = 'quiz_pass';
    const TYPE_POST_TEST_PASS = 'post_test_pass';
    const TYPE_CERTIFICATE_ISSUED = 'certificate_issued';

    /**
     * Point values
     */
    const POINTS_LESSON_COMPLETE = 10;
    const POINTS_QUIZ_PASS = 25;
    const POINTS_POST_TEST_PASS = 50;
    const POINTS_CERTIFICATE_ISSUED = 100;

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Polymorphic reference to the source model
     */
    public function reference()
    {
        return $this->morphTo();
    }
}
