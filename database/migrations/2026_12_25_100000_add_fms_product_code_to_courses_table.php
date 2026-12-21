<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * L-3 (integrasi LMS-FMS v1): kode produk FMS per kursus (format EL-[program]-[level], mis. EL-PTOT-L4). ADITIF dan nullable:
 * tidak ada data yang diisi di sini (admin mengisi lewat halaman edit kursus) dan kursus tanpa kode tetap bisa dibeli;
 * transaksinya hanya ditandai perlu ditinjau di outbox FMS (PRODUCT_CODE_MISSING).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('courses') && ! Schema::hasColumn('courses', 'fms_product_code')) {
            Schema::table('courses', function (Blueprint $table) {
                $table->string('fms_product_code', 64)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('courses', 'fms_product_code')) {
            Schema::table('courses', function (Blueprint $table) {
                $table->dropColumn('fms_product_code');
            });
        }
    }
};
