<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bank Soal per Unit Kompetensi (UK = modul kursus).
     * - post_test_questions.course_module_id : soal dipetakan ke UK (nullable = belum dipetakan)
     * - post_test_module_quotas              : kuota manual soal per UK per percobaan (opsional)
     */
    public function up(): void
    {
        if (!Schema::hasColumn('post_test_questions', 'course_module_id')) {
            Schema::table('post_test_questions', function (Blueprint $table) {
                $table->foreignId('course_module_id')->nullable()->after('post_test_id')
                    ->constrained('course_modules')->nullOnDelete();
                $table->index(['post_test_id', 'course_module_id'], 'ptq_test_module_idx');
            });
        }

        if (!Schema::hasTable('post_test_module_quotas')) {
            Schema::create('post_test_module_quotas', function (Blueprint $table) {
                $table->id();
                $table->foreignId('post_test_id')->constrained('post_tests')->cascadeOnDelete();
                $table->foreignId('course_module_id')->constrained('course_modules')->cascadeOnDelete();
                $table->unsignedInteger('questions_count');
                $table->timestamps();

                $table->unique(['post_test_id', 'course_module_id'], 'ptmq_test_module_uniq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('post_test_module_quotas');

        if (Schema::hasColumn('post_test_questions', 'course_module_id')) {
            Schema::table('post_test_questions', function (Blueprint $table) {
                $table->dropForeign(['course_module_id']);
                $table->dropIndex('ptq_test_module_idx');
                $table->dropColumn('course_module_id');
            });
        }
    }
};
