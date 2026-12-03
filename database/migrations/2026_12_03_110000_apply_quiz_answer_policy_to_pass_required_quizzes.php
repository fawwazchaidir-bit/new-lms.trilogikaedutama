<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Kebijakan kuis (keputusan Owner): kuis yang menjadi syarat kelulusan (quiz_complete_on = 'pass')
     * tidak boleh membuka jawaban benar sebelum peserta lulus, dan soalnya selalu diacak.
     *
     * - Data lama: 'show' -> 'hide_until_pass' (pengaturan yang lebih ketat, mis. 'hide', tidak diubah);
     *   acak soal diaktifkan.
     * - Default kolom untuk kuis baru mengikuti kebijakan yang sama (hanya MySQL/MariaDB).
     */
    public function up(): void
    {
        DB::table('lessons')
            ->where('type', 'quiz')
            ->where('quiz_complete_on', 'pass')
            ->where('quiz_show_answers', 'show')
            ->update(['quiz_show_answers' => 'hide_until_pass']);

        DB::table('lessons')
            ->where('type', 'quiz')
            ->where('quiz_complete_on', 'pass')
            ->update(['quiz_shuffle_questions' => true]);

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE lessons ALTER COLUMN quiz_show_answers SET DEFAULT 'hide_until_pass'");
            DB::statement('ALTER TABLE lessons ALTER COLUMN quiz_shuffle_questions SET DEFAULT 1');
        }
    }

    public function down(): void
    {
        // Data tidak dikembalikan (tidak diketahui mana yang semula 'show'); hanya default kolom.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE lessons ALTER COLUMN quiz_show_answers SET DEFAULT 'show'");
            DB::statement('ALTER TABLE lessons ALTER COLUMN quiz_shuffle_questions SET DEFAULT 0');
        }
    }
};
