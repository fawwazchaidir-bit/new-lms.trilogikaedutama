<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class PromoCode extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'slug',
        'name',
        'description',
        'terms_conditions',
        'image',
        'value',
        'is_percentage',
        'is_active',
        'start_date',
        'end_date',
        'max_uses',
        'used_count',
        'min_purchase_amount',
        'created_by',
    ];

    protected $casts = [
        'value' => 'decimal:2',
        'is_percentage' => 'boolean',
        'is_active' => 'boolean',
        'used_count' => 'integer',
        'max_uses' => 'integer',
        'min_purchase_amount' => 'decimal:2',
        'start_date' => 'datetime',
        'end_date' => 'datetime',
    ];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function usages()
    {
        return $this->hasMany(PromoCodeUsage::class);
    }
    
    public function courses()
    {
        return $this->belongsToMany(Course::class, 'course_promo_code');
    }

    /**
     * Calculate discount amount for a given price.
     */
    public function calculateDiscount($price)
    {
        if ($this->is_percentage) {
            return round($price * ($this->value / 100), 2);
        }
        return min($this->value, $price);
    }

    /**
     * Increment usage count.
     */
    public function incrementUsage()
    {
        $this->increment('used_count');
    }

    /**
     * Check if promo code has started.
     */
    public function hasStarted()
    {
        if (!$this->start_date) return true;
        return Carbon::now()->greaterThanOrEqualTo($this->start_date);
    }

    /**
     * Check if promo code is expired.
     */
    public function isExpired()
    {
        if (!$this->end_date) return false;
        return Carbon::now()->greaterThan($this->end_date);
    }

    /**
     * Check if usage limit is reached.
     */
    public function isUsageLimitReached($excludeTransactionId = null)
    {
        if (!$this->max_uses) return false;
        
        $query = \App\Models\Transaction::where('promo_code_id', $this->id)
            ->where('status', 'pending');
            
        if ($excludeTransactionId) {
            $query->where('id', '!=', $excludeTransactionId);
        }
        
        $pendingUsages = $query->count();
        
        return ($this->used_count + $pendingUsages) >= $this->max_uses;
    }

    /**
     * Check if amount meets minimum purchase requirement.
     */
    public function meetsMinimumPurchase($amount)
    {
        if (!$this->min_purchase_amount) return true;
        return $amount >= $this->min_purchase_amount;
    }

    /**
     * Check if promo code is valid for use.
     */
    public function isValid($amount = null, $excludeTransactionId = null)
    {
        if (!$this->is_active) return false;
        if (!$this->hasStarted()) return false;
        if ($this->isExpired()) return false;
        if ($this->isUsageLimitReached($excludeTransactionId)) return false;
        if ($amount !== null && !$this->meetsMinimumPurchase($amount)) return false;
        return true;
    }

    /**
     * Get validation error message.
     */
    public function getValidationError($amount = null, $excludeTransactionId = null)
    {
        if (!$this->is_active) return 'Kode promo tidak aktif.';
        if (!$this->hasStarted()) return 'Kode promo belum berlaku.';
        if ($this->isExpired()) return 'Kode promo sudah kadaluarsa.';
        if ($this->isUsageLimitReached($excludeTransactionId)) return 'Kuota pemakaian kode promo sudah habis.';
        if ($amount !== null && !$this->meetsMinimumPurchase($amount)) {
            return 'Minimum pembelian Rp ' . number_format($this->min_purchase_amount, 0, ',', '.') . '.';
        }
        return null;
    }

    /**
     * Get formatted discount label.
     */
    public function getDiscountLabelAttribute()
    {
        if ($this->is_percentage) {
            return $this->value . '%';
        }
        return 'Rp ' . number_format($this->value, 0, ',', '.');
    }
}
