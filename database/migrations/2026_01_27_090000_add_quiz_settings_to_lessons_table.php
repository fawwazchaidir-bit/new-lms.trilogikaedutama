<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            // Retry settings
            $table->enum('quiz_retry_policy', ['unlimited', 'limited', 'no_retry'])
                ->default('unlimited')->after('passing_score');
            $table->integer('quiz_max_attempts')->nullable()->after('quiz_retry_policy');
            
            // Time limit settings (in minutes)
            $table->integer('quiz_time_limit')->nullable()->after('quiz_max_attempts');
            
            // Completion mode
            $table->enum('quiz_complete_on', ['submission', 'pass'])
                ->default('pass')->after('quiz_time_limit');
            
            // Shuffle questions
            $table->boolean('quiz_shuffle_questions')->default(false)->after('quiz_complete_on');
            
            // Show correct answers
            $table->enum('quiz_show_answers', ['show', 'hide', 'hide_until_pass'])
                ->default('show')->after('quiz_shuffle_questions');
        });
    }

    public function down(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            $table->dropColumn([
                'quiz_retry_policy',
                'quiz_max_attempts',
                'quiz_time_limit',
                'quiz_complete_on',
                'quiz_shuffle_questions',
                'quiz_show_answers',
            ]);
        });
    }
};
