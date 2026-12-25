<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paket E (E0): riwayat slug kursus. Setiap penggantian slug memutus tautan iklan, QR, dan postingan lama; tabel ini
 * menyimpan slug lama supaya GET /courses/{slug-lama} dialihkan 301 ke slug yang sekarang.
 *
 * ADITIF: tabel baru, tidak menyentuh tabel yang ada. Yang disimpan adalah ID kursus (bukan slug tujuan), sehingga
 * rantai A -> B -> C selalu mengarah ke slug terbaru tanpa mengikuti pengalihan berlapis.
 *
 * Satu data awal diisi di sini (hanya bila kursusnya ada): `professional-trainer-tot-level-4` -> kursus yang kini
 * bernama `professional-trainer` (404 sejak slug diganti). Di mesin lokal/CI kursus itu tidak ada, jadi dilewati.
 */
return new class extends Migration
{
    private const LEGACY_SLUG = 'professional-trainer-tot-level-4';

    private const CURRENT_SLUG = 'professional-trainer';

    public function up(): void
    {
        if (! Schema::hasTable('course_slug_redirects')) {
            Schema::create('course_slug_redirects', function (Blueprint $table) {
                $table->id();
                $table->string('old_slug')->unique();
                $table->foreignId('course_id')->constrained()->cascadeOnDelete();
                $table->timestamps();
            });
        }

        $this->seedKnownLegacySlug();
    }

    public function down(): void
    {
        Schema::dropIfExists('course_slug_redirects');
    }

    private function seedKnownLegacySlug(): void
    {
        $course = DB::table('courses')->where('slug', self::CURRENT_SLUG)->first();

        // Slug lama yang kini dipakai kursus lain tidak boleh dialihkan (kursus itu sendiri yang melayani).
        if (! $course || DB::table('courses')->where('slug', self::LEGACY_SLUG)->exists()) {
            return;
        }

        DB::table('course_slug_redirects')->insertOrIgnore([
            'old_slug' => self::LEGACY_SLUG,
            'course_id' => $course->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
};
