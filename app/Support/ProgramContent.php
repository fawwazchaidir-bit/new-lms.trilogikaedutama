<?php

namespace App\Support;

use App\Models\Course;

/**
 * Paket E (bagian 7.2): isi halaman program yang belum punya kolom admin (datang di E5), dikunci per slug kursus di
 * config/program_pages.php dengan cadangan `default`. Bagian yang isinya kosong disembunyikan oleh view, bukan
 * diisi placeholder.
 */
class ProgramContent
{
    /**
     * Nilai config untuk kursus ini: `program_pages.courses.<slug>.<key>` lebih dulu, lalu `...default.<key>`,
     * lalu $fallback.
     */
    public static function get(Course $course, string $key, mixed $fallback = null): mixed
    {
        $courses = (array) config('program_pages.courses', []);

        foreach ([(string) $course->slug, 'default'] as $scope) {
            $value = $courses[$scope][$key] ?? null;

            if ($value !== null && $value !== '' && $value !== []) {
                return $value;
            }
        }

        return $fallback;
    }

    /**
     * Apakah kursus ini punya entri config sendiri (bukan hanya `default`)? Kursus yang punya (mis. professional-trainer)
     * isinya ditulis dan disetujui pemilik; kursus yang tidak punya memakai isi yang diisi admin di kursusnya sendiri.
     */
    public static function hasCourseConfig(Course $course): bool
    {
        $slug = (string) $course->slug;
        $courses = (array) config('program_pages.courses', []);

        return $slug !== '' && $slug !== 'default' && isset($courses[$slug]);
    }

    /**
     * Berkas gambar program (jalur relatif terhadap public/) hanya bila benar-benar ada. Bagian yang asetnya belum
     * ada disembunyikan oleh view, tidak diisi placeholder.
     */
    public static function image(mixed $path): ?string
    {
        if (! is_string($path) || $path === '' || str_contains($path, '..') || ! is_file(public_path($path))) {
            return null;
        }

        return asset($path);
    }

    /**
     * Tautan WhatsApp admin dengan pesan terisi, atau null bila ADMIN_WHATSAPP belum diisi (tautan disembunyikan,
     * tidak diganti nomor tiruan).
     */
    public static function whatsappUrl(string $message = ''): ?string
    {
        $number = preg_replace('/\D+/', '', (string) config('program_pages.admin_whatsapp'));

        if ($number === '' || $number === null) {
            return null;
        }

        return 'https://wa.me/'.$number.($message !== '' ? '?text='.rawurlencode($message) : '');
    }
}
