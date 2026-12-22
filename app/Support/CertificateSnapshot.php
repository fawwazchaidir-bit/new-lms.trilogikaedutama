<?php

namespace App\Support;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseGrade;

/**
 * Paket E (E12): isi halaman 2 "Course Content" sertifikat e-learning, DIBEKUKAN saat sertifikat terbit (certificates.content_snapshot).
 * Mengedit kurikulum, judul modul, atau "Dasar Materi" sesudahnya tidak mengubah PDF maupun halaman validasi sertifikat yang sudah terbit
 * (pola sama dengan snapshot Unit Kompetensi dan poin di bank soal).
 *
 * Hanya modul yang punya pelajaran yang dimuat: sertifikat terbit setelah SEMUA pelajaran selesai, jadi modul itulah yang berstatus Completed.
 */
final class CertificateSnapshot
{
    public const VERSION = 2;

    /** Format pembelajaran yang tercetak dan tampil di halaman validasi. */
    public const FORMAT = 'Self-paced e-learning';

    /** Catatan di halaman validasi sertifikat lama (predikat sebelum E12). */
    public const LEGACY_NOTE = 'Sertifikat e-learning mandiri (bukan sertifikat kompetensi BNSP)';

    /**
     * @return array{version: int, material_basis: ?string, modules: list<array{title: string, title_en: ?string}>}
     */
    public static function forCourse(Course $course): array
    {
        $modules = $course->modules()->has('lessons')->orderBy('order')->orderBy('id')->get(['id', 'title', 'title_en']);

        return [
            'version' => self::VERSION,
            'material_basis' => self::clean($course->material_basis),
            'modules' => $modules->map(fn ($module) => [
                'title' => trim((string) $module->title),
                'title_en' => self::clean($module->title_en),
            ])->values()->all(),
        ];
    }

    /** Isi halaman 2 yang aman dipakai tampilan; null untuk sertifikat format lama (tanpa snapshot). */
    public static function forCertificate(Certificate $certificate): ?array
    {
        if (! $certificate->hasContentSnapshot()) {
            return null;
        }

        $snapshot = $certificate->content_snapshot;

        return [
            'material_basis' => self::clean($snapshot['material_basis'] ?? null),
            'modules' => array_values(array_map(fn ($m) => [
                'title' => trim((string) ($m['title'] ?? '')),
                'title_en' => self::clean($m['title_en'] ?? null),
            ], (array) ($snapshot['modules'] ?? []))),
            'format' => self::FORMAT,
        ];
    }

    /**
     * Catatan untuk sertifikat berpredikat LAMA "Kompeten": kata itu bisa disangka sertifikat kompetensi BNSP. Predikat di sertifikat
     * tidak diubah; halaman validasi yang menjelaskan. Catatan mengikuti PREDIKAT, bukan ada/tidaknya snapshot, jadi tetap ada setelah
     * sertifikat lama dibangun ulang (`certificates:reissue`) dengan templat dua halaman.
     */
    public static function legacyNote(Certificate $certificate): ?string
    {
        return CourseGrade::isLegacyCompetent((string) $certificate->grade) ? self::LEGACY_NOTE : null;
    }

    private static function clean(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
