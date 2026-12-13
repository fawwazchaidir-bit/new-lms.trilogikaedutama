<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Paket D (D3): satu baris per kode (order_id Midtrans) yang pernah dipakai sebuah transaksi, dengan nominal SAAT
 * kode itu terbit. Dipakai webhook untuk mengenali pembayaran lewat token Snap lama.
 */
class TransactionCode extends Model
{
    /** Hasil pemrosesan pembayaran kode ini (kolom settled_outcome). */
    public const OUTCOME_APPLIED = 'applied';
    public const OUTCOME_DUPLICATE = 'duplicate';
    public const OUTCOME_MISMATCH = 'mismatch';

    /** Tabel hanya punya created_at. */
    public const UPDATED_AT = null;

    protected $fillable = [
        'transaction_id',
        'code',
        'amount',
        'discount_amount',
        'promo_code_id',
        'settled_at',
        'settled_outcome',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'settled_at' => 'datetime',
    ];

    public function transaction()
    {
        return $this->belongsTo(Transaction::class);
    }

    public function promoCode()
    {
        return $this->belongsTo(PromoCode::class);
    }
}
