<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kunci unik untuk menutup duplikat akibat balapan dua request:
 * - enrollments (user_id, course_id): satu baris per peserta per kursus.
 * - promo_code_usage (transaction_id): satu pencatatan pemakaian promo per transaksi.
 *
 * Sengaja GAGAL dengan pesan jelas bila sudah ada duplikat, alih-alih menghapus data diam-diam.
 */
return new class extends Migration
{
    public function up(): void
    {
        $dupEnrollments = DB::table('enrollments')->select('user_id', 'course_id')
            ->groupBy('user_id', 'course_id')->havingRaw('COUNT(*) > 1')->get()->count();
        $dupUsage = DB::table('promo_code_usage')->select('transaction_id')
            ->groupBy('transaction_id')->havingRaw('COUNT(*) > 1')->get()->count();

        if ($dupEnrollments > 0 || $dupUsage > 0) {
            throw new RuntimeException(
                "Duplikat ditemukan (enrollments: {$dupEnrollments} grup, promo_code_usage: {$dupUsage} grup). "
                . 'Tinjau dan rapikan manual, lalu jalankan ulang migrasi.'
            );
        }

        Schema::table('enrollments', fn (Blueprint $t) => $t->unique(['user_id', 'course_id'], 'enr_user_course_uniq'));
        Schema::table('promo_code_usage', fn (Blueprint $t) => $t->unique('transaction_id', 'pcu_transaction_uniq'));
    }

    public function down(): void
    {
        // Kunci asing user_id / transaction_id kini bertumpu pada indeks unik di atas (MySQL membuang
        // indeks implisitnya). Pulihkan indeks biasa dengan nama aslinya dulu, baru lepas yang unik.
        Schema::table('enrollments', fn (Blueprint $t) => $t->index('user_id', 'enrollments_user_id_foreign'));
        Schema::table('enrollments', fn (Blueprint $t) => $t->dropUnique('enr_user_course_uniq'));

        Schema::table('promo_code_usage', fn (Blueprint $t) => $t->index('transaction_id', 'promo_code_usage_transaction_id_foreign'));
        Schema::table('promo_code_usage', fn (Blueprint $t) => $t->dropUnique('pcu_transaction_uniq'));
    }
};
