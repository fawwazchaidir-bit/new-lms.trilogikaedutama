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
            $enrollment = static::where('user_id', $userId)->where('course_id', $courseId)->firstOrFail();
        }

        if ($enrollment->status === 'cancelled') {
            $enrollment->update(['status' => 'active']);
        }

        return $enrollment;
    }
}
