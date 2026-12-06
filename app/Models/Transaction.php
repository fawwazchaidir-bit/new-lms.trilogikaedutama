<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Transaction extends Model
{
    use HasFactory;

    /** Data lama memakai 'success'; tulisan baru selalu 'paid'. */
    public const PAID_STATUSES = ['paid', 'success'];

    protected $fillable = [
        'user_id',
        'course_id',
        'bundle_id',
        'promo_code_id',
        'code',
        'original_amount',
        'amount',
        'discount_amount',
        'status',
        'snap_token',
        'payment_type',
        'raw_response',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'original_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'raw_response' => 'json',
    ];

    public function isPaid(): bool
    {
        return in_array($this->status, self::PAID_STATUSES, true);
    }

    /** null = jangan ubah status (mis. refund/chargeback). */
    public static function statusFromGateway(string $status, string $fraud = 'accept'): ?string
    {
        return match ($status) {
            'settlement' => 'paid',
            'capture' => $fraud === 'accept' ? 'paid' : 'pending',
            'pending', 'authorize' => 'pending',
            'deny', 'failure' => 'failed',
            'cancel' => 'cancelled',
            'expire' => 'expired',
            default => null,
        };
    }

    /** order_id Midtrans maks. 50 karakter. ULID = 26 karakter, 80 bit acak, terurut waktu. */
    public static function generateCode(string $prefix = 'TRX'): string
    {
        return $prefix . '-' . strtoupper((string) \Illuminate\Support\Str::ulid());
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function bundle()
    {
        return $this->belongsTo(Bundle::class);
    }

    public function promoCode()
    {
        return $this->belongsTo(PromoCode::class);
    }

    /**
     * Get the item name (course or bundle title).
     */
    public function getItemNameAttribute()
    {
        if ($this->bundle_id) {
            return $this->bundle?->title ?? 'Bundle';
        }
        return $this->course?->title ?? 'Course';
    }
}
