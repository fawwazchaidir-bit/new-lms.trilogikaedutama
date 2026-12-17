<?php

namespace App\Models;

use App\Support\ProgramContent;
use Illuminate\Database\Eloquent\Model;

/** Paket E (E5): satu testimoni halaman program. */
class CourseTestimonial extends Model
{
    protected $fillable = ['course_id', 'name', 'role_org', 'quote', 'photo_path', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'sort_order' => 'integer'];

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    /** URL foto bila berkasnya benar-benar ada di disk publik; null bila tidak ada (tanpa gambar patah). */
    public function photoUrl(): ?string
    {
        return ProgramContent::image($this->photo_path);
    }
}
