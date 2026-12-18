<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Certificate extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'course_id',
        'certificate_code',
        'uuid',
        'qr_code_path',
        'status',
        'final_score',
        'grade',
        'issued_at',
        'content_snapshot',
    ];

    protected $casts = [
        'issued_at' => 'datetime',
        'pdf_generated_at' => 'datetime',
        'content_snapshot' => 'array',
    ];

    /**
     * Get the validation URL for this certificate.
     */
    public function getValidationUrlAttribute(): string
    {
        return route('certificate.validate', $this->uuid);
    }

    /**
     * Get the QR code URL for this certificate.
     */
    public function getQrCodeUrlAttribute(): ?string
    {
        if (!$this->qr_code_path) {
            return null;
        }
        return asset('storage/' . $this->qr_code_path);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * Paket E (E12): sertifikat memakai templat 2 halaman "Course Content" hanya bila isinya dibekukan saat terbit
     * (content_snapshot). NULL = format lama (1 halaman), yang tetap sah dan tidak berubah.
     */
    public function hasContentSnapshot(): bool
    {
        return is_array($this->content_snapshot);
    }
}
