<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Using DB statement for cleaner enum modification in MySQL/MariaDB
        DB::statement("ALTER TABLE lessons MODIFY COLUMN type ENUM('video', 'text', 'quiz', 'document') DEFAULT 'video'");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Revert back to original enum values
        // WARNING: This might cause data loss if there are 'document' types existing when rolling back.
        DB::statement("ALTER TABLE lessons MODIFY COLUMN type ENUM('video', 'text', 'quiz') DEFAULT 'video'");
    }
};
