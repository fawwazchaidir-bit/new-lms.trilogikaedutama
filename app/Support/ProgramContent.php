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
}
