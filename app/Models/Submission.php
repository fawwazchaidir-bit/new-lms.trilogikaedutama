<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Submission extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'course_id',
        'file_path',
        'file_name',
        'file_type',
        'file_size',
        'notes',
        'status',
        'is_late',
        'score',
        'feedback',
        'graded_at',
        'graded_by',
    ];

    protected $casts = [
        'graded_at' => 'datetime',
        'is_late' => 'boolean',
        'score' => 'decimal:2',
    ];

    /**
     * Get the user who submitted.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the course this submission belongs to.
     */
    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * Get the admin who graded this submission.
     */
    public function grader()
    {
        return $this->belongsTo(User::class, 'graded_by');
    }

    /**
     * Get the file URL for download.
     */
    public function getFileUrlAttribute()
    {
        return Storage::disk('public')->url($this->file_path);
    }

    /**
     * Get human readable file size.
     */
    public function getFileSizeFormattedAttribute()
    {
        $bytes = $this->file_size;
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        } elseif ($bytes >= 1024) {
            return number_format($bytes / 1024, 2) . ' KB';
        }
        return $bytes . ' bytes';
    }

    /**
     * Check if submission is pending.
     */
    public function isPending()
    {
        return $this->status === 'pending';
    }

    /**
     * Check if submission needs revision.
     */
    public function needsRevision()
    {
        return $this->status === 'revision';
    }

    /**
     * Check if submission is graded.
     */
    public function isGraded()
    {
        return $this->status === 'graded';
    }
}
