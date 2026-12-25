<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Paket E (E1, 2.4): tautan masuk lewat email. Hanya hash token yang disimpan. */
class LoginLink extends Model
{
    protected $fillable = ['user_id', 'token_hash', 'redirect_to', 'expires_at', 'used_at', 'ip'];

    protected $casts = ['expires_at' => 'datetime', 'used_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
