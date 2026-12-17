<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Paket E (E5): satu pertanyaan umum halaman program. Jawaban teks biasa. */
class CourseFaq extends Model
{
    protected $fillable = ['course_id', 'question', 'answer', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'sort_order' => 'integer'];

    public function course()
    {
        return $this->belongsTo(Course::class);
    }
}
