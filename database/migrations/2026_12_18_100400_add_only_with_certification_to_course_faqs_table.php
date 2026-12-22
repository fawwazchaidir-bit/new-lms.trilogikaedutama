<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paket E (E5, audit E5-1): penanda "hanya tampil bila kursus punya tautan program BNSP" untuk FAQ buatan admin,
 * sama dengan `only_with_certification` pada FAQ bawaan (config). Dengan penanda ini FAQ yang menjelaskan program BNSP
 * terpisah tetap bisa disimpan dari admin (dikecualikan dari aturan frasa terlarang) dan tidak tampil di kursus tanpa
 * program BNSP. ADITIF: satu kolom baru, bawaan false (baris lama tidak berubah perilaku).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('course_faqs') && ! Schema::hasColumn('course_faqs', 'only_with_certification')) {
            Schema::table('course_faqs', function (Blueprint $table) {
                $table->boolean('only_with_certification')->default(false)->after('is_active');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('course_faqs', 'only_with_certification')) {
            Schema::table('course_faqs', function (Blueprint $table) {
                $table->dropColumn('only_with_certification');
            });
        }
    }
};
