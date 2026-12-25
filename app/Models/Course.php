<?php

namespace App\Models;

use App\Observers\CourseObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

// DISABLED: Webhook sync now moved to manual linking via Main Site Admin
// #[ObservedBy([CourseObserver::class])]
class Course extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::saved(fn() => Cache::forget('featured_courses'));
        static::deleted(fn() => Cache::forget('featured_courses'));

        // Paket E (E0): riwayat slug. Ganti slug tanpa jejak memutus tautan iklan, QR, dan postingan lama.
        // Slug yang kini dipakai sebuah kursus tidak boleh lagi dialihkan ke tempat lain: kursus itu yang melayani URL-nya.
        static::created(fn (Course $course) => CourseSlugRedirect::where('old_slug', $course->slug)->delete());

        static::updated(function (Course $course) {
            if (! $course->wasChanged('slug')) {
                return;
            }

            // Saat `updated`, getOriginal() masih berisi slug sebelum diganti.
            $oldSlug = (string) $course->getOriginal('slug');

            // Ganti A -> B -> A: A kembali jadi slug asli, jangan tersisa pengalihan A -> A.
            CourseSlugRedirect::where('old_slug', $course->slug)->delete();

            if ($oldSlug !== '' && $oldSlug !== $course->slug) {
                CourseSlugRedirect::updateOrCreate(['old_slug' => $oldSlug], ['course_id' => $course->id]);
            }
        });
    }

    /** L-3: format kode produk FMS (EL-[program]-[level]); sama dengan validasi admin dan FMS. */
    public const FMS_PRODUCT_CODE_PATTERN = '/^EL-[A-Z0-9]+(-[A-Z0-9]+)*$/';

    protected $fillable = [
        'category_id',
        'instructor_id',
        'title',
        'slug',
        'description',
        'long_description',
        'price',
        'thumbnail',
        'status',
        'submission_enabled',
        'submission_deadline',
        'submission_validity_days',
        'submission_instructions',
        'bnsp_certification_link',
        'related_certification_url',
        'certification_price_label',
        'certification_requirements',
        'alumni_discount_percent',
        'quiz_weight',
        'post_test_weight',
        'passing_grade',
        'is_self_paced',
        'material_basis',
        'key_takeaways',
        'headline',
        'target_audience',
        'requirements',
        'includes',
        'price_compare',
        'price_note',
        'intro_video_url',
        'next_batch_at',
        'seats_left',
        'page_content',
        'access_duration_days',
        'fms_product_code',
    ];

    protected $casts = [
        'submission_enabled' => 'boolean',
        'submission_deadline' => 'datetime',
        'submission_validity_days' => 'integer',
        'alumni_discount_percent' => 'integer',
        'is_self_paced' => 'boolean',
        'key_takeaways' => 'array',
        'target_audience' => 'array',
        'requirements' => 'array',
        'includes' => 'array',
        'price_compare' => 'decimal:2',
        'next_batch_at' => 'datetime',
        'seats_left' => 'integer',
        'page_content' => 'array',
        'access_duration_days' => 'integer',
    ];

    /**
     * L-9: SATU syarat "dapat diperpanjang di LMS" (tombol Perpanjang Akses, tautan email pengingat, checkout perpanjangan):
     * kursus terbit, berbayar, dan punya lama akses. Kursus draf tidak bisa dibeli; kursus gratis tidak menjual perpanjangan; kursus tanpa
     * lama akses membuat pembelian menjadikan akses tanpa batas (grantByPurchase), jadi peserta berbatas tidak boleh diperpanjang lewat sini.
     */
    public function renewableInLms(): bool
    {
        return $this->status === 'published'
            && (float) $this->price > 0
            && (int) $this->access_duration_days > 0;
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function instructor()
    {
        return $this->belongsTo(User::class, 'instructor_id');
    }

    public function modules()
    {
        return $this->hasMany(CourseModule::class)->orderBy('order');
    }

    public function enrollments()
    {
        return $this->hasMany(Enrollment::class);
    }

    /** Paket E (E5): FAQ halaman program, berurutan. */
    public function faqs()
    {
        return $this->hasMany(CourseFaq::class)->orderBy('sort_order')->orderBy('id');
    }

    /** Paket E (E5): testimoni halaman program, berurutan. */
    public function testimonials()
    {
        return $this->hasMany(CourseTestimonial::class)->orderBy('sort_order')->orderBy('id');
    }

    public function promos()
    {
        return $this->belongsToMany(PromoCode::class, 'course_promo_code');
    }

    public function certificates()
    {
        return $this->hasMany(Certificate::class);
    }

    public function lessons()
    {
        return $this->hasManyThrough(Lesson::class, CourseModule::class, 'course_id', 'module_id');
    }

    public function submissions()
    {
        return $this->hasMany(Submission::class);
    }

    public function postTest()
    {
        return $this->hasOne(PostTest::class)->where('type', 'post_test');
    }

    public function preTest()
    {
        return $this->hasOne(PostTest::class)->where('type', 'pre_test');
    }

    public function grades()
    {
        return $this->hasMany(CourseGrade::class);
    }

    /**
     * Get grade for a specific user
     */
    public function getGradeForUser($userId)
    {
        return $this->grades()->where('user_id', $userId)->first();
    }

    /**
     * Check if user has passed the course
     */
    public function hasUserPassed($userId)
    {
        $grade = $this->getGradeForUser($userId);
        return $grade && $grade->passed;
    }

    /**
     * Check if submission deadline has passed for the course (global fixed date).
     */
    public function isSubmissionDeadlinePassed()
    {
        if (!$this->submission_deadline) {
            return false;
        }
        return now()->isAfter($this->submission_deadline);
    }

    /**
     * Get the effective submission deadline for a specific user.
     * Takes into account both global deadline and relative enrollment-based deadline.
     */
    public function getUserSubmissionDeadline($userId)
    {
        // 1. Check global deadline first
        $globalDeadline = $this->submission_deadline;

        // 2. Check relative deadline based on enrollment
        $relativeDeadline = null;
        if ($this->submission_validity_days) {
            $enrollment = $this->enrollments()->where('user_id', $userId)->first();
            if ($enrollment) {
                $relativeDeadline = $enrollment->enrolled_at->copy()->addDays((int) $this->submission_validity_days);
            }
        }

        // Return the earliest deadline if both exist, or whichever exists
        if ($globalDeadline && $relativeDeadline) {
            return $globalDeadline->min($relativeDeadline);
        }

        return $relativeDeadline ?? $globalDeadline;
    }

    /**
     * Check if submission is expired for a specific user.
     */
    public function isSubmissionExpiredForUser($userId)
    {
        $deadline = $this->getUserSubmissionDeadline($userId);
        
        if (!$deadline) {
            return false;
        }

        return now()->isAfter($deadline);
    }

    /**
     * Get submission for a specific user.
     */
    public function getSubmissionForUser($userId)
    {
        return $this->submissions()->where('user_id', $userId)->first();
    }
}
