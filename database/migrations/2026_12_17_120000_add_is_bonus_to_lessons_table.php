<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paket E (E6, aturan klaim 7.3): penanda pelajaran bonus (mis. paket template dokumen).
 *
 * Klaim "Bonus paket template dokumen" di halaman program hanya tampil bila kursus itu punya pelajaran bonus yang
 * sudah terbit. ADITIF: boolean berdefault false, jadi semua pelajaran yang ada tidak berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('lessons', 'is_bonus')) {
            Schema::table('lessons', function (Blueprint $table) {
                $table->boolean('is_bonus')->default(false)->after('is_preview');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('lessons', 'is_bonus')) {
            Schema::table('lessons', function (Blueprint $table) {
                $table->dropColumn('is_bonus');
            });
        }
    }
};
