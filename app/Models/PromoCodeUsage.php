<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PromoCodeUsage extends Model
{
    public $timestamps = false;

    protected $table = 'promo_code_usage';

    protected $fillable = [
        'user_id',
        'promo_code_id',
        'transaction_id',
        'discount_amount',
        'used_at',
    ];

    protected $casts = [
        'discount_amount' => 'decimal:2',
        'used_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function promoCode()
    {
        return $this->belongsTo(PromoCode::class);
    }

    public function transaction()
    {
        return $this->belongsTo(Transaction::class);
    }
}
