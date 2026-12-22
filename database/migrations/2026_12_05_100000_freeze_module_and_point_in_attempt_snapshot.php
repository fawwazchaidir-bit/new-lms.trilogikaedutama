<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Snapshot soal per percobaan ikut membekukan UK (id + judul) dan poin soal saat percobaan dibuat,
     * supaya skor per UK tidak berubah surut bila admin memindahkan/menyunting soal atau menghapus modul.
     * Sengaja tanpa FK: nilai historis harus tetap ada walau modul dihapus.
     * Baris lama = NULL (rincian per UK untuk percobaan lama tidak ditampilkan).
     */
    public function up(): void
    {
        Schema::table('post_test_attempt_questions', function (Blueprint $table) {
            if (!Schema::hasColumn('post_test_attempt_questions', 'course_module_id')) {
                $table->unsignedBigInteger('course_module_id')->nullable()->after('question_id');
            }
            if (!Schema::hasColumn('post_test_attempt_questions', 'module_title')) {
                $table->string('module_title')->nullable()->after('course_module_id');
            }
            if (!Schema::hasColumn('post_test_attempt_questions', 'point')) {
                $table->unsignedInteger('point')->nullable()->after('course_module_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('post_test_attempt_questions', function (Blueprint $table) {
            foreach (['course_module_id', 'module_title', 'point'] as $col) {
                if (Schema::hasColumn('post_test_attempt_questions', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
