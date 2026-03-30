<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Category extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'slug', 'description'];

    protected static function booted(): void
    {
        static::saved(fn() => Cache::forget('categories'));
        static::deleted(fn() => Cache::forget('categories'));
    }

    public function courses()
    {
        return $this->hasMany(Course::class);
    }
}
