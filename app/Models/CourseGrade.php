<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CourseGrade extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'course_id',
        'quiz_avg_score',
        'post_test_score',
        'final_score',
        'grade',
        'passed',
        'calculated_at',
    ];

    protected $casts = [
        'quiz_avg_score' => 'decimal:2',
        'post_test_score' => 'decimal:2',
        'final_score' => 'decimal:2',
        'passed' => 'boolean',
        'calculated_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    /** Predikat kelulusan e-learning (Paket E / E12). Di bawah batas terendah tidak ada predikat kelulusan. */
    public const GRADE_VERY_GOOD = 'Very Good';
    public const GRADE_GOOD = 'Good';
    public const GRADE_SUFFICIENT = 'Sufficient';
    public const GRADE_NOT_MET = 'Belum memenuhi';

    /** Nilai akhir terendah yang boleh menghasilkan sertifikat, berapa pun `courses.passing_grade`. */
    public const MIN_CERTIFICATE_SCORE = 60;

    /**
     * Predikat lama (sebelum E12). Sertifikat dan baris nilai yang sudah ada tetap memakainya dan TIDAK ditulis ulang; daftar ini
     * hanya agar tampilan data lama (warna lencana) tetap benar. Predikat baru tidak pernah memakai nama-nama ini.
     */
    private const LEGACY_TONES = [
        'Kompeten' => 'green',
        'Sangat Baik' => 'blue',
        'Baik' => 'cyan',
        'Cukup' => 'yellow',
    ];

    /** Predikat lama (sebelum E12), untuk penyaring admin dan pemetaan data lama. */
    public static function legacyGrades(): array
    {
        return array_keys(self::LEGACY_TONES);
    }

    /** Predikat lama "Kompeten": bisa disangka sertifikat kompetensi BNSP, jadi halaman validasi memberi catatan. */
    public static function isLegacyCompetent(string $grade): bool
    {
        return $grade === 'Kompeten';
    }

    /**
     * Nilai untuk ditampilkan/dicetak: sampai 2 desimal, tanpa nol di belakang ("85", "84.99", "69.5"). Pembulatan ke 1 atau 0 desimal
     * dulu pernah mencetak 84,99 sebagai "85,0" berdampingan dengan predikat "Good" (sama untuk 69,99 dan 59,96).
     */
    public static function formatScore(float|int|string|null $score): string
    {
        if ($score === null || $score === '') {
            return '-';
        }

        return rtrim(rtrim(number_format((float) $score, 2, '.', ''), '0'), '.');
    }

    /** Warna lencana predikat (nama warna Tailwind); predikat tidak dikenal = merah. */
    public function badgeTone(): string
    {
        return match ($this->grade) {
            self::GRADE_VERY_GOOD => 'blue',
            self::GRADE_GOOD => 'cyan',
            self::GRADE_SUFFICIENT => 'yellow',
            default => self::LEGACY_TONES[$this->grade] ?? 'red',
        };
    }

    /**
     * Predikat dari nilai akhir: Very Good 85-100, Good 70-84, Sufficient 60-69, di bawah 60 "Belum memenuhi"
     * (bukan predikat kelulusan). Rentang pada sertifikat ditulis dengan tanda hubung (Html2Pdf tidak bisa mencetak "≥").
     */
    public static function determineGrade($score)
    {
        if ($score >= 85) return self::GRADE_VERY_GOOD;
        if ($score >= 70) return self::GRADE_GOOD;
        if ($score >= self::MIN_CERTIFICATE_SCORE) return self::GRADE_SUFFICIENT;
        return self::GRADE_NOT_MET;
    }

    /** Skala predikat untuk keterangan di sertifikat: [predikat, rentang]. */
    public static function scale(): array
    {
        return [
            [self::GRADE_VERY_GOOD, '85–100'],
            [self::GRADE_GOOD, '70–84'],
            [self::GRADE_SUFFICIENT, '60–69'],
        ];
    }

    /**
     * Get grade badge color for UI
     */
    public function getGradeBadgeColorAttribute()
    {
        return 'bg-'.$this->badgeTone().'-500';
    }
}
