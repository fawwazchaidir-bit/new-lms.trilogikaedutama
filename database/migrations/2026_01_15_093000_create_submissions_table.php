<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('course_id')->constrained()->onDelete('cascade');
            $table->string('file_path');               // Path ke file yang diupload
            $table->string('file_name');               // Nama file asli
            $table->string('file_type')->nullable();   // MIME type
            $table->unsignedInteger('file_size')->nullable(); // File size in bytes
            $table->text('notes')->nullable();         // Catatan dari siswa
            $table->enum('status', ['pending', 'graded', 'revision'])->default('pending');
            $table->boolean('is_late')->default(false); // Late submission flag
            $table->decimal('score', 5, 2)->nullable(); // Nilai 0-100
            $table->text('feedback')->nullable();       // Feedback dari admin
            $table->timestamp('graded_at')->nullable(); // Kapan dinilai
            $table->foreignId('graded_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamps();
            
            // One submission per user per course (will be updated on resubmit)
            $table->unique(['user_id', 'course_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('submissions');
    }
};
