<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paket E (E17): masa akses kursus. ADITIF dan nullable; tidak ada data yang diisi di sini.
 *
 *  - enrollments.expires_at: batas akses peserta; NULL = tanpa batas (semua enrollment yang sudah ada tetap NULL). Bertipe DATETIME,
 *    bukan TIMESTAMP (maksimal 2038: tanggal di atasnya membuat galat SQL, termasuk di dalam transaksi webhook pembayaran);
 *  - enrollments.expiry_reminded_for: nilai expires_at yang SUDAH dikirimi pengingat 30 hari (idempoten per enrollment per
 *    masa akses; perpanjangan mengubah expires_at sehingga pengingat berikutnya boleh terkirim lagi);
 *  - courses.access_duration_days: lama akses sekali beli; NULL = tanpa batas. Admin mengisi 365 untuk kursus e-learning
 *    SETELAH deploy dan QA, bukan lewat migrasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('enrollments')) {
            Schema::table('enrollments', function (Blueprint $table) {
                if (! Schema::hasColumn('enrollments', 'expires_at')) {
                    $table->dateTime('expires_at')->nullable()->after('status');
                    $table->index('expires_at');
                }

                if (! Schema::hasColumn('enrollments', 'expiry_reminded_for')) {
                    $table->dateTime('expiry_reminded_for')->nullable()->after('expires_at');
                }
            });
        }

        if (Schema::hasTable('courses') && ! Schema::hasColumn('courses', 'access_duration_days')) {
            Schema::table('courses', function (Blueprint $table) {
                $table->unsignedSmallInteger('access_duration_days')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('enrollments', 'expires_at')) {
            Schema::table('enrollments', function (Blueprint $table) {
                $table->dropIndex(['expires_at']);
                $table->dropColumn(['expires_at', 'expiry_reminded_for']);
            });
        }

        if (Schema::hasColumn('courses', 'access_duration_days')) {
            Schema::table('courses', function (Blueprint $table) {
                $table->dropColumn('access_duration_days');
            });
        }
    }
};
