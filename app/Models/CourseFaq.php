<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Paket E (E5): satu pertanyaan umum halaman program. Jawaban teks biasa. `only_with_certification`: baris hanya tampil
 * bila kursus punya tautan program BNSP (courses.related_certification_url), sama dengan FAQ bawaan di config.
 */
class CourseFaq extends Model
{
    protected $fillable = ['course_id', 'question', 'answer', 'sort_order', 'is_active', 'only_with_certification'];

    protected $casts = ['is_active' => 'boolean', 'only_with_certification' => 'boolean', 'sort_order' => 'integer'];

    public function course()
    {
        return $this->belongsTo(Course::class);
    }
}
