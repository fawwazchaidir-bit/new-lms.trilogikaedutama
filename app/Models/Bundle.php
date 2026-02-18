<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Bundle extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'slug',
        'description',
        'price',
        'thumbnail',
        'is_active',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function courses()
    {
        return $this->belongsToMany(Course::class, 'bundle_course');
    }

    public function transactions()
    {
        return $this->hasMany(Transaction::class);
    }

    /**
     * Get the total price of all individual courses in the bundle.
     */
    public function getTotalCoursePriceAttribute()
    {
        return $this->courses->sum('price');
    }

    /**
     * Get the discount percentage compared to buying individually.
     */
    public function getSavingsPercentAttribute()
    {
        $total = $this->total_course_price;
        if ($total <= 0) return 0;
        return round((($total - $this->price) / $total) * 100);
    }
}
