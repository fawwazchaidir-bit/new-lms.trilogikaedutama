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
        'elearning_ack_at',
        'elearning_ack_required',
        'attribution',
        'selected_method',
        'invoice_requested',
        'company_name',
        'company_npwp',
        'company_address',
        'billing_email',
        'finance_emailed_at',
        'marketing_consent',
        'paid_at',
        'capi_purchase_sent_at',
        'capi_purchase_failed_at',
        'ga4_purchase_sent_at',
        'ga4_purchase_failed_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'original_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'raw_response' => 'json',
        'needs_review_at' => 'datetime',
        'elearning_ack_at' => 'datetime',
        'elearning_ack_required' => 'boolean',
        'attribution' => 'array',
        'invoice_requested' => 'boolean',
        'finance_emailed_at' => 'datetime',
        'marketing_consent' => 'boolean',
        'paid_at' => 'datetime',
        'capi_purchase_sent_at' => 'datetime',
        'capi_purchase_failed_at' => 'datetime',
        'ga4_purchase_sent_at' => 'datetime',
        'ga4_purchase_failed_at' => 'datetime',
    ];

    /**
     * Paket D (D3): setiap kode yang dipakai transaksi (waktu dibuat dan tiap kali kode berganti) dicatat di
     * transaction_codes. Event model dijalankan di koneksi dan transaksi DB yang sama dengan penulisan transactions,
     * jadi kode baru dan perubahan transactions.code selalu commit atau batal bersama.
     */
    protected static function booted(): void
    {
        static::saved(function (Transaction $transaction) {
            // Pada event saved nilai LAMA masih ada di getOriginal(): kode yang sedang digantikan dijamin tercatat
            // (dengan nominal/potongan/promonya SAAT itu) walau belum pernah ada di buku (baris tanpa event model,
            // atau dibuat sebelum migrasi). Tanpa itu token lamanya dijawab 404 dan pembeli membayar tanpa akses.
            // wasRecentlyCreated tidak dipakai di sini: nilainya tetap true pada instans yang baru dibuat.
            if ($transaction->wasChanged('code')) {
                $transaction->rememberPreviousCode();
            }

            if ($transaction->wasRecentlyCreated || $transaction->wasChanged('code')) {
                $transaction->rememberCode();
            }
        });
    }

    /**
     * Saat transaksi menjadi lunas: paid_at bila tercatat, lalu settlement_time dari gateway (Midtrans memakai WIB), lalu
     * updated_at. Dipakai sebagai event_time Purchase (audit E2).
     */
    public function paidMoment(): \Illuminate\Support\Carbon
    {
        if ($this->paid_at) {
            return $this->paid_at;
        }

        $settled = is_array($this->raw_response) ? ($this->raw_response['settlement_time'] ?? null) : null;

        if (is_string($settled) && $settled !== '') {
            try {
                return \Illuminate\Support\Carbon::parse($settled, 'Asia/Jakarta')->utc();
            } catch (\Throwable) {
                // format tak dikenal: pakai cadangan berikutnya
            }
        }

        return $this->updated_at ?? now();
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

    /**
     * Catat kode yang BARU SAJA digantikan, dengan nilai transaksi sebelum perubahan (getOriginal). Hanya bermakna
     * di dalam event saved sesudah code berubah; tidak menimpa baris yang sudah ada.
     */
    public function rememberPreviousCode(): ?TransactionCode
    {
        $previous = $this->getOriginal('code');

        if (! is_string($previous) || $previous === '') {
            return null;
        }

        return TransactionCode::firstOrCreate(
            ['code' => $previous],
            [
                'transaction_id' => $this->getKey(),
                'amount' => $this->getOriginal('amount') ?? 0,
                'discount_amount' => $this->getOriginal('discount_amount') ?? 0,
                'promo_code_id' => $this->getOriginal('promo_code_id'),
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

    /** Zona waktu laporan/admin: batas "hari" pada filter tanggal (tampilan admin dan ekspor CSV memakai WIB). */
    public const REPORT_TIMEZONE = 'Asia/Jakarta';

    /**
     * Filter tanggal dibuat menurut hari WIB (awal hari sampai akhir hari), dikonversi ke zona waktu penyimpanan
     * (config app.timezone), bukan ke UTC tetap. Satu-satunya pintu untuk tabel admin dan ekspor CSV, supaya jumlah barisnya
     * sama (audit E7). Tanggal yang bukan Y-m-d diabaikan.
     */
    public function scopeCreatedBetweenDays($query, ?string $from, ?string $to)
    {
        $storage = (string) config('app.timezone');
        $day = function (?string $value) {
            try {
                return filled($value) ? \Illuminate\Support\Carbon::createFromFormat('!Y-m-d', (string) $value, self::REPORT_TIMEZONE) : null;
            } catch (\Throwable) {
                return null;
            }
        };

        if ($start = $day($from)) {
            $query->where('created_at', '>=', $start->startOfDay()->timezone($storage));
        }
        if ($end = $day($to)) {
            $query->where('created_at', '<=', $end->endOfDay()->timezone($storage));
        }

        return $query;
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

    /**
     * Nominal (sen) yang BENAR-BENAR ditagihkan ke Snap untuk sebuah nominal transaksi: Snap hanya menerima rupiah
     * bulat. Kode awal dikirim sebagai (int) amount (terpotong; harga pecahan 99999.50 ditagih 99999), kode sesudah
     * promo sudah bilangan bulat. Bandingkan nominal Midtrans dengan ini, bukan dengan amount mentah.
     */
    public static function snapCents(mixed $amount): int
    {
        return self::cents((int) $amount);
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

    /**
     * Pola kode milik LMS (L-17), SATU-SATUNYA tempat pola ini ditulis: awalan TRX- atau BDL- lalu 1 sampai 46 huruf besar,
     * angka, atau tanda hubung (total maks. 50 karakter = batas order_id Midtrans).
     *
     * Sengaja lebih lebar daripada "ULID atau format lama" supaya SEMUA bentuk yang pernah dihasilkan atau tersimpan ikut:
     *  - ULID sejak Paket B2: TRX-01M9QFJ5ASCG3R8N36B96AF6DP (generateCode di bawah);
     *  - format lama: TRX-1793278988-474 dan BDL-1793278988-101 (time() + rand(100, 999));
     *  - kode lama yang diberi akhiran promo: TRX-1793278988-474-P1793279000, bisa berantai (CheckoutService lama
     *    memasang "-P" . time() pada kode yang sudah ada). Pola "ULID atau format lama" saja melewatkannya, dan notifikasi
     *    susulan (settlement terlambat, refund) untuk transaksi itu akan diabaikan: itu kerugian uang;
     *  - kode sintetis di tes lama (TRX-TANPA-BUKU-1).
     * Salahnya sengaja ke arah aman: kode yang meragukan tetap dianggap milik LMS dan jatuh ke jalur lama (cari di
     * transactions lalu transaction_codes, tidak ada = 404), tidak pernah diabaikan. Yang bukan milik LMS (payment_notif_test_,
     * ORD-, UUID, huruf kecil, spasi) tidak berawalan TRX-/BDL- huruf besar.
     *
     * \z, bukan $: $ ikut menerima satu newline di ujung.
     */
    public const LMS_CODE_PATTERN = '/^(?:TRX|BDL)-[A-Z0-9][A-Z0-9-]{0,45}\z/';

    /** True bila $code berbentuk kode transaksi LMS (lihat LMS_CODE_PATTERN). Murni string: tanpa kueri. */
    public static function isLmsCode(string $code): bool
    {
        return preg_match(self::LMS_CODE_PATTERN, $code) === 1;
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
