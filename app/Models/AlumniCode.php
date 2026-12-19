<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Paket E (E13): kode potongan alumni e-learning untuk program BNSP di web utama. Tidak pernah ditebak (acak, dibuat server),
 * tidak memuat data pribadi di dirinya; pemilik hanya lewat user_id.
 */
class AlumniCode extends Model
{
    protected $fillable = ['user_id', 'course_id', 'code', 'percent', 'expires_at', 'redeemed_at', 'redeemed_ref', 'redeemed_by'];

    protected $casts = [
        'percent' => 'integer',
        'expires_at' => 'datetime',
        'redeemed_at' => 'datetime',
    ];

    public const STATUS_VALID = 'valid';
    public const STATUS_REDEEMED = 'redeemed';
    public const STATUS_EXPIRED = 'expired';

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    /** valid | redeemed | expired (dipakai lebih dulu daripada kedaluwarsa: kode yang sudah dipakai tetap "dipakai"). */
    public function status(): string
    {
        if ($this->redeemed_at !== null) {
            return self::STATUS_REDEEMED;
        }

        return $this->expires_at->lte(now()) ? self::STATUS_EXPIRED : self::STATUS_VALID;
    }
}
