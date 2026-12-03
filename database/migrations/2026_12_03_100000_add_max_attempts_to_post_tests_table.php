<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kebijakan ujian BNSP (keputusan Owner): Post-Test yang boleh diulang dibatasi
     * maksimal 2 percobaan. Kolom default 2, sehingga semua Post-Test yang sudah ada
     * otomatis mengikuti kebijakan ini.
     */
    public function up(): void
    {
        Schema::table('post_tests', function (Blueprint $table) {
            $table->unsignedTinyInteger('max_attempts')->default(2)->after('allow_retry');
        });
    }

    public function down(): void
    {
        Schema::table('post_tests', function (Blueprint $table) {
            $table->dropColumn('max_attempts');
        });
    }
};
