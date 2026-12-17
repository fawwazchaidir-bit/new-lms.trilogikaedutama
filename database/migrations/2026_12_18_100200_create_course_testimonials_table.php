<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paket E (E5): testimoni halaman program. Hanya tampil bila ada baris aktif (admin hanya mengisi testimoni asli dan
 * terverifikasi). Foto opsional, diunggah lewat admin ke disk publik. ADITIF: tabel baru.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('course_testimonials')) {
            Schema::create('course_testimonials', function (Blueprint $table) {
                $table->id();
                $table->foreignId('course_id')->constrained()->cascadeOnDelete();
                $table->string('name', 120);
                $table->string('role_org', 160)->nullable();
                $table->text('quote');
                $table->string('photo_path', 255)->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['course_id', 'sort_order']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('course_testimonials');
    }
};
