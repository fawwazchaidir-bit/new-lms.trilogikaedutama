<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Composite indexes for faster ordered relationship loading.
     * These target the exact query patterns used by:
     *   - CourseModule::hasMany(Lesson)->orderBy('order')
     *   - Course::hasMany(CourseModule)->orderBy('order')
     *   - PostTest::hasMany(PostTestQuestion)->orderBy('order')
     *   - PostTestQuestion::hasMany(PostTestOption)->orderBy('order')
     *   - Lesson::hasMany(Question)->orderBy('order')
     *   - Question::hasMany(QuestionOption)->orderBy('order')
     *   - Course::hasMany(Enrollment)->where('user_id', ...)
     *   - PostTestAttempt lookups by (user_id, post_test_id, completed_at)
     */
    public function up(): void
    {
        // course_modules: optimise Course->modules()->orderBy('order')
        Schema::table('course_modules', function (Blueprint $table) {
            $table->index(['course_id', 'order'], 'cm_course_order_idx');
        });

        // lessons: optimise CourseModule->lessons()->orderBy('order')
        Schema::table('lessons', function (Blueprint $table) {
            $table->index(['module_id', 'order'], 'les_module_order_idx');
        });

        // post_test_questions: optimise PostTest->questions()->orderBy('order')
        Schema::table('post_test_questions', function (Blueprint $table) {
            $table->index(['post_test_id', 'order'], 'ptq_posttest_order_idx');
        });

        // post_test_options: optimise PostTestQuestion->options()->orderBy('order')
        Schema::table('post_test_options', function (Blueprint $table) {
            $table->index(['post_test_question_id', 'order'], 'pto_question_order_idx');
        });

        // questions (quiz): optimise Lesson->questions()->orderBy('order')
        Schema::table('questions', function (Blueprint $table) {
            $table->index(['lesson_id', 'order'], 'q_lesson_order_idx');
        });

        // post_test_answers: optimise lookups by attempt_id + question_id (updateOrCreate)
        Schema::table('post_test_answers', function (Blueprint $table) {
            $table->unique(['attempt_id', 'question_id'], 'pta_attempt_question_uniq');
        });

        // enrollments: optimise Course->enrollments()->where('user_id', ...)
        Schema::table('enrollments', function (Blueprint $table) {
            $table->index(['course_id', 'user_id'], 'enr_course_user_idx');
        });

        // lesson_progress: optimise progress lookups by lesson + user
        Schema::table('lesson_progress', function (Blueprint $table) {
            $table->index(['lesson_id', 'user_id'], 'lp_lesson_user_idx');
        });
    }

    public function down(): void
    {
        Schema::table('course_modules', fn (Blueprint $t) => $t->dropIndex('cm_course_order_idx'));
        Schema::table('lessons', fn (Blueprint $t) => $t->dropIndex('les_module_order_idx'));
        Schema::table('post_test_questions', fn (Blueprint $t) => $t->dropIndex('ptq_posttest_order_idx'));
        Schema::table('post_test_options', fn (Blueprint $t) => $t->dropIndex('pto_question_order_idx'));
        Schema::table('questions', fn (Blueprint $t) => $t->dropIndex('q_lesson_order_idx'));
        Schema::table('post_test_answers', fn (Blueprint $t) => $t->dropIndex('pta_attempt_question_uniq'));
        Schema::table('enrollments', fn (Blueprint $t) => $t->dropIndex('enr_course_user_idx'));
        Schema::table('lesson_progress', fn (Blueprint $t) => $t->dropIndex('lp_lesson_user_idx'));
    }
};
