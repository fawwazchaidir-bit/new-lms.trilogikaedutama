<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paket E (E13, audit): jejak audit penukaran kode alumni. ADITIF dan nullable.
 *
 *  - alumni_codes.redeemed_by: siapa yang menandai kode dipakai: "api" (checkout web utama) atau "admin:{id pengguna LMS}" (halaman
 *    admin "Cek kode alumni"). NULL untuk kode yang belum dipakai dan untuk penukaran sebelum kolom ini ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('alumni_codes') && ! Schema::hasColumn('alumni_codes', 'redeemed_by')) {
            Schema::table('alumni_codes', function (Blueprint $table) {
                $table->string('redeemed_by', 60)->nullable()->after('redeemed_ref');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('alumni_codes', 'redeemed_by')) {
            Schema::table('alumni_codes', function (Blueprint $table) {
                $table->dropColumn('redeemed_by');
            });
        }
    }
};
