<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bank Soal + Attempt-level question snapshot for BNSP integrity.
     *
     * - post_tests.random_questions_count: when set, only N random questions are
     *   drawn from the bank for each attempt.
     * - post_test_attempt_questions: locks the exact set of questions (and their
     *   display order) for each attempt so that refreshing / session expiry does
     *   not change the exam.
     * - post_test_attempts.question_order_seed: deterministic seed used to
     *   shuffle options within questions for this specific attempt.
     */
    public function up(): void
    {
        // Add random_questions_count to post_tests (Bank Soal control)
        Schema::table('post_tests', function (Blueprint $table) {
            $table->unsignedInteger('random_questions_count')
                  ->nullable()
                  ->after('shuffle_options')
                  ->comment('If set, randomly pick N questions from bank per attempt');
        });

        // Snapshot table: locks which questions appear in each attempt and in what order
        Schema::create('post_test_attempt_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attempt_id')
                  ->constrained('post_test_attempts')
                  ->onDelete('cascade');
            $table->foreignId('question_id')
                  ->constrained('post_test_questions')
                  ->onDelete('cascade');
            $table->unsignedInteger('display_order')->default(0);
            $table->timestamps();

            $table->unique(['attempt_id', 'question_id'], 'atq_attempt_question_uniq');
            $table->index(['attempt_id', 'display_order'], 'atq_attempt_order_idx');
        });

        // Add a seed column to attempts for deterministic option shuffling
        Schema::table('post_test_attempts', function (Blueprint $table) {
            $table->unsignedInteger('question_order_seed')
                  ->nullable()
                  ->after('completed_at')
                  ->comment('Seed for deterministic option shuffling per attempt');
        });
    }

    public function down(): void
    {
        Schema::table('post_test_attempts', function (Blueprint $table) {
            $table->dropColumn('question_order_seed');
        });

        Schema::dropIfExists('post_test_attempt_questions');

        Schema::table('post_tests', function (Blueprint $table) {
            $table->dropColumn('random_questions_count');
        });
    }
};
