<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('post_test_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('post_test_id')->constrained()->onDelete('cascade');
            $table->decimal('score', 5, 2)->default(0);
            $table->boolean('passed')->default(false);
            $table->datetime('started_at');
            $table->datetime('completed_at')->nullable();
            $table->timestamps();
            
            $table->index(['user_id', 'post_test_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_test_attempts');
    }
};
