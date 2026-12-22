<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paket D (D3): tanda "perlu tinjauan" untuk transaksi yang uangnya masuk tetapi tidak boleh langsung diberi akses
 * (pembayaran lewat kode lama dengan nominal berbeda, atau pembayaran ganda).
 *
 * ADITIF dan sengaja TIDAK menambah nilai ke ENUM transactions.status: status tetap 'pending'/'paid', sehingga alur
 * yang memeriksa status (transaksi baru per pengguna+kursus, discardIfStale, filter admin) tidak berubah arti.
 * Tanda disimpan di dua kolom nullable ini; NULL = tidak perlu ditinjau.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('transactions', 'needs_review_at')) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->timestamp('needs_review_at')->nullable()->after('raw_response');
            });
        }

        if (! Schema::hasColumn('transactions', 'needs_review_note')) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->text('needs_review_note')->nullable()->after('needs_review_at');
            });
        }
    }

    public function down(): void
    {
        $columns = array_values(array_filter(
            ['needs_review_at', 'needs_review_note'],
            fn (string $column) => Schema::hasColumn('transactions', $column)
        ));

        if ($columns !== []) {
            Schema::table('transactions', function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }
    }
};
