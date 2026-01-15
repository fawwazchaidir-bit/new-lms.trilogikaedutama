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
        Schema::table('courses', function (Blueprint $table) {
            // Drop the existing foreign key
            $table->dropForeign(['category_id']);
            
            // Make column nullable
            $table->foreignId('category_id')->nullable()->change();
            
            // Add new foreign key with SET NULL on delete
            $table->foreign('category_id')
                  ->references('id')
                  ->on('categories')
                  ->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            // Drop the new foreign key
            $table->dropForeign(['category_id']);
            
            // Make column not nullable again
            $table->foreignId('category_id')->nullable(false)->change();
            
            // Restore original foreign key with CASCADE
            $table->foreign('category_id')
                  ->references('id')
                  ->on('categories')
                  ->onDelete('cascade');
        });
    }
};
