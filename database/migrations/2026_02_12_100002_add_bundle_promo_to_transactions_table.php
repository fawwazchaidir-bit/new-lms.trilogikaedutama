<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('bundle_id')->nullable()->after('course_id')->constrained()->nullOnDelete();
            $table->foreignId('promo_code_id')->nullable()->after('bundle_id')->constrained()->nullOnDelete();
            $table->decimal('discount_amount', 12, 2)->default(0)->after('amount');
            $table->decimal('original_amount', 12, 2)->nullable()->after('amount');
        });

        // Make course_id nullable (bundles don't have a single course)
        Schema::table('transactions', function (Blueprint $table) {
            $table->unsignedBigInteger('course_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropForeign(['bundle_id']);
            $table->dropForeign(['promo_code_id']);
            $table->dropColumn(['bundle_id', 'promo_code_id', 'discount_amount', 'original_amount']);
        });
    }
};
