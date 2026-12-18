<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paket E (E12): sertifikat e-learning. ADITIF dan nullable/berbawaan aman; tidak ada data yang diubah.
 *
 *  - courses.is_self_paced (bawaan false): kursus e-learning mandiri; Post-Test-nya tanpa batas percobaan. Admin menyalakannya per kursus;
 *    bawaan false supaya tidak ada kursus yang berubah perilaku tanpa disengaja.
 *  - courses.material_basis: "Dasar Materi (Based on)" di halaman 2 sertifikat; kosong = barisnya disembunyikan.
 *  - course_modules.title_en: judul modul bahasa Inggris untuk halaman 2 sertifikat; kosong = baris keduanya disembunyikan.
 *  - certificates.content_snapshot: daftar modul (judul, judul EN) dan dasar materi yang DIBEKUKAN saat sertifikat terbit, supaya PDF
 *    dan halaman validasi tidak berubah bila kurikulum diedit kemudian. NULL = sertifikat format lama (semua sertifikat yang sudah ada).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('courses')) {
            Schema::table('courses', function (Blueprint $table) {
                if (! Schema::hasColumn('courses', 'is_self_paced')) {
                    $table->boolean('is_self_paced')->default(false);
                }

                if (! Schema::hasColumn('courses', 'material_basis')) {
                    $table->text('material_basis')->nullable();
                }
            });
        }

        if (Schema::hasTable('course_modules') && ! Schema::hasColumn('course_modules', 'title_en')) {
            Schema::table('course_modules', function (Blueprint $table) {
                $table->string('title_en', 255)->nullable();
            });
        }

        if (Schema::hasTable('certificates') && ! Schema::hasColumn('certificates', 'content_snapshot')) {
            Schema::table('certificates', function (Blueprint $table) {
                $table->json('content_snapshot')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('certificates', 'content_snapshot')) {
            Schema::table('certificates', fn (Blueprint $table) => $table->dropColumn('content_snapshot'));
        }

        if (Schema::hasColumn('course_modules', 'title_en')) {
            Schema::table('course_modules', fn (Blueprint $table) => $table->dropColumn('title_en'));
        }

        if (Schema::hasColumn('courses', 'is_self_paced')) {
            Schema::table('courses', fn (Blueprint $table) => $table->dropColumn(['is_self_paced', 'material_basis']));
        }
    }
};
