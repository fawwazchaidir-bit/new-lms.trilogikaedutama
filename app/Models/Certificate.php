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
     * Paket E (E13): kode alumni dibuat SEKALI saat sertifikat terbit (bukan saat halaman dibuka). Lewat kait model supaya
     * penerbitan sertifikat (CertificateService) tidak perlu diubah.
     *
     * SESUDAH COMMIT (audit E13): penerbitan sertifikat berjalan di dalam transaksi DB. Pembuatan kode di dalam transaksi itu bisa
     * ikut membatalkan sertifikat: deadlock/duplicate-key pada tabel kode membuat InnoDB membatalkan SELURUH transaksi, dan menangkap
     * galatnya di PHP tidak menyelamatkan transaksi yang sudah dibatalkan. Dengan DB::afterCommit, sertifikat sudah tersimpan lebih dulu
     * dan kegagalan membuat kode hanya dicatat di log (kode bisa dibuat ulang: issueFor idempoten). Di luar transaksi callback berjalan
     * langsung.
     */
    protected static function booted(): void
    {
        static::created(function (Certificate $certificate) {
            \Illuminate\Support\Facades\DB::afterCommit(function () use ($certificate) {
                try {
                    app(\App\Services\AlumniCodeService::class)->issueFor($certificate);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('alumni_code.issue_failed', ['certificate_id' => $certificate->id, 'exception' => $e::class]);
                }
            });
        });
    }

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
