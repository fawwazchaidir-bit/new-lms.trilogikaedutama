<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->integer('quiz_weight')->default(30)->after('bnsp_certification_link');
            $table->integer('post_test_weight')->default(70)->after('quiz_weight');
            $table->integer('passing_grade')->default(60)->after('post_test_weight');
        });
    }

    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->dropColumn(['quiz_weight', 'post_test_weight', 'passing_grade']);
        });
    }
};
