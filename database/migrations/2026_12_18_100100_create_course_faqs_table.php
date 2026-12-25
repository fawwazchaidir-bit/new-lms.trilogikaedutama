<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paket E (E5): FAQ halaman program yang diisi admin. Bila sebuah kursus punya baris di sini, daftar inilah yang dipakai
 * (baris tidak aktif disembunyikan); bila tidak punya baris sama sekali, halaman memakai FAQ dari config/program_pages.php.
 * Jawaban teks biasa (di-escape saat tampil). ADITIF: tabel baru.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('course_faqs')) {
            Schema::create('course_faqs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('course_id')->constrained()->cascadeOnDelete();
                $table->string('question', 255);
                $table->text('answer');
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['course_id', 'sort_order']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('course_faqs');
    }
};
