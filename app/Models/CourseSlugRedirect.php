<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Paket E (E0): slug lama sebuah kursus. Dibuat otomatis saat slug kursus berubah (lihat Course::booted()).
 */
class CourseSlugRedirect extends Model
{
    protected $fillable = ['old_slug', 'course_id'];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }
}
