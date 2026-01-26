<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('post_test_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attempt_id')->constrained('post_test_attempts')->onDelete('cascade');
            $table->foreignId('question_id')->constrained('post_test_questions')->onDelete('cascade');
            $table->foreignId('selected_option_id')->nullable()->constrained('post_test_options')->onDelete('set null');
            $table->boolean('is_correct')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_test_answers');
    }
};
