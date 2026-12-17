<?php

namespace App\Models;

use App\Support\ProgramContent;
use Illuminate\Database\Eloquent\Model;

/** Paket E (E5): profil fasilitator yang tampil publik di halaman program. */
class InstructorProfile extends Model
{
    protected $fillable = ['user_id', 'title', 'bio', 'photo_path'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function photoUrl(): ?string
    {
        return ProgramContent::image($this->photo_path);
    }

    /** Ada sesuatu yang layak ditampilkan (nama saja tidak cukup untuk satu bagian "Fasilitator"). */
    public function hasContent(): bool
    {
        return filled($this->title) || filled($this->bio) || filled($this->photo_path);
    }
}
