<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HelpCategory extends Model
{
    protected $fillable = ['name', 'slug', 'icon', 'order', 'is_admin_only'];

    public function articles()
    {
        return $this->hasMany(HelpArticle::class, 'category_id');
    }
}
