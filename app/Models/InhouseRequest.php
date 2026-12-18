<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Paket E (E8): permintaan penawaran In-House dari halaman program. Berisi data pribadi (nama, WhatsApp, email): hanya admin
 * yang melihatnya (daftar dan ekspor CSV), dan email ke tim sales lewat antrean.
 */
class InhouseRequest extends Model
{
    public const TIMEZONE = 'Asia/Jakarta';

    /** Panjang maksimal kata pencarian di admin dan ekspor CSV (kelebihannya dipotong). */
    public const SEARCH_MAX_LENGTH = 100;

    protected $fillable = [
        'course_id', 'course_title', 'name', 'organization', 'participants', 'phone', 'email', 'notes', 'attribution',
    ];

    protected $casts = [
        'participants' => 'integer',
        'attribution' => 'array',
        'sales_notified_at' => 'datetime',
        'contacted_at' => 'datetime',
    ];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * Permintaan yang dibuat pada rentang hari WIB ([from, to] inklusif, format Y-m-d), dikonversi ke zona waktu penyimpanan.
     * Sama dengan Transaction::scopeCreatedBetweenDays (ekspor E7).
     */
    public function scopeCreatedBetweenDays(Builder $query, ?string $from, ?string $to): Builder
    {
        $storage = (string) config('app.timezone');
        $day = function (?string $value) {
            try {
                return filled($value) ? Carbon::createFromFormat('!Y-m-d', (string) $value, self::TIMEZONE) : null;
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

    public function scopeNotContacted(Builder $query): Builder
    {
        return $query->whereNull('contacted_at');
    }

    public function scopeContacted(Builder $query): Builder
    {
        return $query->whereNotNull('contacted_at');
    }

    /** Pencarian bebas: nama, instansi, email, WhatsApp, judul kursus. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = mb_substr(trim((string) $term), 0, self::SEARCH_MAX_LENGTH);

        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        return $query->where(function (Builder $q) use ($like) {
            $q->where('name', 'like', $like)
                ->orWhere('organization', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->orWhere('phone', 'like', $like)
                ->orWhere('course_title', 'like', $like);
        });
    }
}
