<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HelpArticle extends Model
{
    protected $fillable = ['category_id', 'title', 'slug', 'content', 'is_published', 'view_count'];

    public function category()
    {
        return $this->belongsTo(HelpCategory::class, 'category_id');
    }
}
