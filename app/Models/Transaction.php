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
        'needs_review_at',
        'needs_review_note',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'original_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'raw_response' => 'json',
        'needs_review_at' => 'datetime',
    ];

    /**
     * Paket D (D3): setiap kode yang dipakai transaksi (waktu dibuat dan tiap kali kode berganti) dicatat di
     * transaction_codes. Event model dijalankan di koneksi dan transaksi DB yang sama dengan penulisan transactions,
     * jadi kode baru dan perubahan transactions.code selalu commit atau batal bersama.
     */
    protected static function booted(): void
    {
        static::saved(function (Transaction $transaction) {
            if ($transaction->wasRecentlyCreated || $transaction->wasChanged('code')) {
                $transaction->rememberCode();
            }
        });
    }

    /** Catat kode aktif beserta nominal/potongan/promonya sekarang (tidak menimpa baris yang sudah ada). */
    public function rememberCode(): TransactionCode
    {
        return TransactionCode::firstOrCreate(
            ['code' => $this->code],
            [
                'transaction_id' => $this->getKey(),
                'amount' => $this->amount ?? 0,
                'discount_amount' => $this->discount_amount ?? 0,
                'promo_code_id' => $this->promo_code_id,
            ]
        );
    }

    public function codes()
    {
        return $this->hasMany(TransactionCode::class);
    }

    /**
     * Rute yang diikat lewat kode ({transaction:code}) juga menerima KODE LAMA (tab/halaman pembayaran yang dibuka
     * sebelum promo diganti): dikembalikan transaksi induknya. Otorisasi tetap lewat TransactionPolicy
     * (pemilik atau admin, selain itu 404), jadi tidak membuka akses baru.
     */
    public function resolveRouteBinding($value, $field = null)
    {
        $found = parent::resolveRouteBinding($value, $field);

        if ($found !== null || $field !== 'code') {
            return $found;
        }

        return TransactionCode::where('code', $value)->first()?->transaction;
    }

    /** Transaksi bertanda "perlu tinjauan": uang masuk tetapi pemilik harus memutuskan (lihat docs/paket-d/D3-NEEDS-REVIEW.md). */
    public function scopeNeedsReview($query)
    {
        return $query->whereNotNull('needs_review_at');
    }

    /**
     * Beri tanda perlu tinjauan dan tambahkan satu baris catatan (hanya kode transaksi dan nominal; tanpa data pribadi).
     * Status transaksi TIDAK diubah.
     */
    public function markNeedsReview(string $note): void
    {
        $line = '['.now()->format('Y-m-d H:i').'] '.$note;

        $this->forceFill([
            'needs_review_at' => $this->needs_review_at ?? now(),
            'needs_review_note' => trim(((string) $this->needs_review_note === '' ? '' : $this->needs_review_note."\n").$line),
        ])->save();
    }

    /** Rupiah/sen sebagai bilangan bulat dari angka atau string desimal ("10000.00", 10000, "10000"): bandingkan ini, bukan string. */
    public static function cents(mixed $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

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
