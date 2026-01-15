<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Course extends Model
{
    use HasFactory;

    protected $fillable = [
        'category_id',
        'instructor_id',
        'title',
        'slug',
        'description',
        'price',
        'thumbnail',
        'status',
        'submission_enabled',
        'submission_deadline',
        'submission_instructions',
    ];

    protected $casts = [
        'submission_enabled' => 'boolean',
        'submission_deadline' => 'datetime',
    ];

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function instructor()
    {
        return $this->belongsTo(User::class, 'instructor_id');
    }

    public function modules()
    {
        return $this->hasMany(CourseModule::class)->orderBy('order');
    }

    public function enrollments()
    {
        return $this->hasMany(Enrollment::class);
    }

    public function certificates()
    {
        return $this->hasMany(Certificate::class);
    }

    public function lessons()
    {
        return $this->hasManyThrough(Lesson::class, CourseModule::class, 'course_id', 'module_id');
    }

    public function submissions()
    {
        return $this->hasMany(Submission::class);
    }

    /**
     * Check if submission deadline has passed.
     */
    public function isSubmissionDeadlinePassed()
    {
        if (!$this->submission_deadline) {
            return false;
        }
        return now()->isAfter($this->submission_deadline);
    }

    /**
     * Get submission for a specific user.
     */
    public function getSubmissionForUser($userId)
    {
        return $this->submissions()->where('user_id', $userId)->first();
    }
}
