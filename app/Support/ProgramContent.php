<?php

namespace App\Support;

use App\Models\Course;
use Illuminate\Support\Facades\Storage;

/**
 * Paket E (bagian 7.2): isi halaman program yang belum punya kolom admin (datang di E5), dikunci per slug kursus di
 * config/program_pages.php dengan cadangan `default`. Bagian yang isinya kosong disembunyikan oleh view, bukan
 * diisi placeholder.
 */
class ProgramContent
{
    /** Kunci isi yang disimpan sebagai kolom `courses` sendiri (nama kunci halaman => nama kolom). */
    public const COLUMN_KEYS = ['headline' => 'headline', 'persona' => 'target_audience'];

    /** Kunci isi yang disimpan di `courses.page_content` (JSON); namanya sama dengan kunci di config/program_pages.php. */
    public const CONTENT_KEYS = [
        'subtitle', 'learn_intro', 'learn_cards', 'persona_intro', 'persona_photo', 'persona_photo_alt',
        'class_bonus_text', 'class_screenshot', 'class_screenshot_alt', 'preview_poster', 'closing_title', 'certification_lines',
    ];

    /**
     * Isi halaman untuk kursus ini, urutan sumber (Paket E / E5):
     *  1. admin (database): `courses.<kolom>` atau `courses.page_content.<kunci>`. NULL/tidak ada = belum diisi, lanjut ke
     *     config. Nilai KOSONG ('' atau []) = admin sengaja mengosongkan: config tidak dipakai, hasilnya $fallback
     *     (bagian disembunyikan oleh view);
     *  2. config `program_pages.courses.<slug>.<kunci>`, lalu `...default.<kunci>` (cadangan);
     *  3. $fallback.
     */
    public static function get(Course $course, string $key, mixed $fallback = null): mixed
    {
        [$stored, $value] = self::stored($course, $key);

        if ($stored) {
            return self::isBlank($value) ? $fallback : $value;
        }

        $courses = (array) config('program_pages.courses', []);

        foreach ([(string) $course->slug, 'default'] as $scope) {
            $value = $courses[$scope][$key] ?? null;

            if (! self::isBlank($value)) {
                return $value;
            }
        }

        return $fallback;
    }

    /**
     * Apakah admin sudah menyimpan nilai untuk kunci ini (termasuk nilai kosong yang disengaja)?
     *
     * @return array{0: bool, 1: mixed} [tersimpan, nilai]
     */
    public static function stored(Course $course, string $key): array
    {
        if (isset(self::COLUMN_KEYS[$key])) {
            $value = $course->getAttribute(self::COLUMN_KEYS[$key]);

            return [$value !== null, $value];
        }

        if (in_array($key, self::CONTENT_KEYS, true)) {
            $content = is_array($course->page_content) ? $course->page_content : [];

            return [array_key_exists($key, $content), $content[$key] ?? null];
        }

        return [false, null];
    }

    private static function isBlank(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [];
    }

    /**
     * Nilai yang SEKARANG tampil untuk kunci ini bila tidak ada isian admin (config per slug, lalu default). Dipakai form
     * admin untuk mengisi awal formulir dan membedakan "tidak diubah" dari "diubah".
     */
    public static function configValue(Course $course, string $key): mixed
    {
        $courses = (array) config('program_pages.courses', []);

        foreach ([(string) $course->slug, 'default'] as $scope) {
            $value = $courses[$scope][$key] ?? null;

            if (! self::isBlank($value)) {
                return $value;
            }
        }

        return null;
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
     * Kursus ini punya isi halaman sendiri: entri config per slug ATAU isian admin (E5). Hanya kursus tanpa isi sendiri yang
     * memakai `long_description` sebagai cadangan "Tentang kelas ini".
     */
    public static function hasOwnContent(Course $course): bool
    {
        if (self::hasCourseConfig($course)) {
            return true;
        }

        foreach (['headline', 'target_audience', 'includes', 'requirements'] as $column) {
            if ($course->getAttribute($column) !== null) {
                return true;
            }
        }

        // Kunci flyer (E20) bukan isi halaman: salinan WebP thumbnail dibuat sistem, dan mengunggah flyer tidak boleh menyembunyikan
        // "Tentang kelas ini" dari long_description.
        $content = is_array($course->page_content) ? array_diff_key($course->page_content, array_flip(ProgramFlyer::KEYS)) : [];

        return $content !== [];
    }

    /**
     * Berkas gambar program (jalur relatif terhadap public/) hanya bila benar-benar ada. Dua sumber: aset berkas di
     * public/images/program/... (config) dan unggahan admin di disk publik (`storage/program/...`, E5). Bagian yang
     * asetnya belum ada disembunyikan oleh view, tidak diisi placeholder.
     */
    public static function image(mixed $path): ?string
    {
        if (! is_string($path) || $path === '' || str_contains($path, '..') || str_contains($path, '\\')) {
            return null;
        }

        if (str_starts_with($path, 'storage/')) {
            return Storage::disk('public')->exists(substr($path, 8)) ? asset($path) : null;
        }

        return is_file(public_path($path)) ? asset($path) : null;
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
