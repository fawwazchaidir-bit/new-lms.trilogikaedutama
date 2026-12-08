<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;

class Enrollment extends Model
{
    use HasFactory;

    /** Status enrollment yang memberi akses ke materi. 'cancelled' tidak. */
    public const ACCESS_STATUSES = ['active', 'completed'];

    protected $fillable = ['user_id', 'course_id', 'enrolled_at', 'status'];

    protected $casts = [
        'enrolled_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function scopeGrantsAccess(Builder $query): Builder
    {
        return $query->whereIn('status', self::ACCESS_STATUSES);
    }

    /**
     * Satu-satunya pintu untuk memberi akses ke kursus. Aman dipanggil berulang atau bersamaan.
     * Mengaktifkan kembali enrollment 'cancelled'; tidak pernah menurunkan 'completed'.
     * Pemanggil mengirim notifikasi hanya bila $e->wasRecentlyCreated || $e->wasChanged('status').
     */
    public static function grant(int $userId, int $courseId): self
    {
        try {
            $enrollment = static::firstOrCreate(
                ['user_id' => $userId, 'course_id' => $courseId],
                ['status' => 'active', 'enrolled_at' => now()]
            );
        } catch (UniqueConstraintViolationException) {
            // Request lain membuat baris yang sama sepersekian detik lebih dulu. Di dalam transaksi
            // (REPEATABLE READ) SELECT biasa membaca snapshot lama dan tidak melihat baris itu, jadi pakai
            // pembacaan terkunci (current read). sharedLock, BUKAN lockForUpdate: error duplicate-key sudah
            // menahan S-lock pada indeks unik, dan dua pemegang S-lock yang sama-sama meminta X-lock
            // saling menunggu (deadlock) saat ada tiga request atau lebih.
            $enrollment = static::where('user_id', $userId)->where('course_id', $courseId)->sharedLock()->firstOrFail();
        }

        if ($enrollment->status === 'cancelled') {
            // UPDATE bersyarat dan atomik: bila dua request mengaktifkan ulang baris yang sama bersamaan, hanya SATU yang
            // mengubahnya (yang lain membaca status 'active' dari current read dan memengaruhi 0 baris). Pemanggil memakai
            // wasChanged('status') untuk memutuskan kirim email, jadi hanya pemenang yang boleh tercatat berubah.
            $reactivated = static::where('id', $enrollment->id)->where('status', 'cancelled')->update(['status' => 'active', 'updated_at' => now()]);

            $enrollment->status = 'active';
            if ($reactivated === 1) {
                $enrollment->syncChanges();
            }
            $enrollment->syncOriginal();
        }

        return $enrollment;
    }
}
