<?php

namespace App\Console\Commands;

use App\Models\Course;
use App\Models\CourseSlugRedirect;
use Illuminate\Console\Command;

/**
 * Paket E (E0): isi manual satu slug lama ke kursus yang sekarang. Dipakai sekali untuk
 * `professional-trainer-tot-level-4` bila migrasi tidak mengisinya (mis. slug kursus di produksi berbeda dari
 * dugaan), dan untuk slug lama lain yang ditemukan di materi promosi.
 *
 * Penggantian slug lewat admin sudah mencatat riwayat otomatis (Course::booted()); perintah ini hanya untuk slug
 * yang diganti sebelum fitur ada.
 */
class AddCourseSlugRedirect extends Command
{
    protected $signature = 'courses:slug-redirect
        {old_slug : Slug lama yang akan dialihkan}
        {course_slug : Slug kursus yang sekarang}
        {--dry-run : Hanya laporkan, jangan menyimpan}';

    protected $description = 'Tambahkan pengalihan 301 dari slug kursus lama ke kursus yang sekarang';

    public function handle(): int
    {
        $old = trim((string) $this->argument('old_slug'));
        $current = trim((string) $this->argument('course_slug'));

        if ($old === '' || $old === $current) {
            $this->error('Slug lama kosong atau sama dengan slug sekarang.');

            return self::FAILURE;
        }

        $course = Course::where('slug', $current)->first();
        if (! $course) {
            $this->error("Tidak ada kursus dengan slug \"{$current}\".");

            return self::FAILURE;
        }

        if (Course::where('slug', $old)->exists()) {
            $this->error("Slug \"{$old}\" sedang dipakai kursus lain: kursus itu yang melayani URL-nya, tidak bisa dialihkan.");

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $this->line("[dry-run] /courses/{$old} -> /courses/{$current} (kursus #{$course->id})");

            return self::SUCCESS;
        }

        CourseSlugRedirect::updateOrCreate(['old_slug' => $old], ['course_id' => $course->id]);
        $this->info("Tersimpan: /courses/{$old} -> /courses/{$current} (301).");

        return self::SUCCESS;
    }
}
