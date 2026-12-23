<?php

namespace App\Support;

use App\Models\Course;
use App\Models\Enrollment;
use Carbon\CarbonInterface;

/**
 * L-9: teks dan tautan bersama untuk peserta yang aksesnya habis atau tinggal <= jendela perpanjangan pada kursus yang TIDAK
 * dapat diperpanjang di LMS (Course::renewableInLms()). Dipakai halaman program, kelas, dasbor, checkout, dan email pengingat.
 */
final class AccessRenewal
{
    public const OFFER_RENEW = 'renew';

    public const OFFER_ADMIN = 'admin';

    public static function offer(?Enrollment $enrollment, Course $course): ?string
    {
        if (! $enrollment || ! $enrollment->canRenew()) {
            return null;
        }

        return $course->renewableInLms() ? self::OFFER_RENEW : self::OFFER_ADMIN;
    }

    public static function adminMessage(CarbonInterface $endsAt): string
    {
        return 'Masa akses Anda berakhir '.$endsAt->copy()->timezone(Enrollment::REPORT_TIMEZONE)->translatedFormat('d F Y').'. Hubungi admin untuk perpanjangan.';
    }

    public static function adminUrl(Course $course): ?string
    {
        return ProgramContent::whatsappUrl('Halo Admin, saya ingin memperpanjang akses kelas '.$course->title);
    }

    public static function landingUrl(Course $course): string
    {
        return $course->status === 'published' ? route('courses.show', $course->slug) : route('dashboard');
    }
}
