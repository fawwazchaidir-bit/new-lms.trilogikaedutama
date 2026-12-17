<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paket E (E1): kolom ADITIF untuk checkout tamu Desain D. Kolom ENUM transactions.status TIDAK disentuh.
 *
 * transactions
 *   - elearning_ack_at : waktu pembeli mencentang "Saya paham ini e-learning mandiri tanpa sesi live" (bukti bila ada
 *                        sengketa). Terisi pada transaksi baru; transaksi lama NULL.
 *   - attribution      : JSON nullable: utm_*, fbclid, gclid yang tersimpan di session saat halaman program dibuka.
 *                        Dipakai laporan, E2 (Meta) dan E3 (Google).
 *   - selected_method  : metode yang dipilih di layar 3 (qris|va|card), untuk event AddPaymentInfo dan laporan.
 *
 * users
 *   - created_via      : 'guest_checkout' untuk akun yang dibuat otomatis oleh checkout tamu (dipakai
 *                        users:prune-guest), NULL untuk akun lain.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('transactions', 'elearning_ack_at')) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->timestamp('elearning_ack_at')->nullable();
            });
        }

        if (! Schema::hasColumn('transactions', 'attribution')) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->json('attribution')->nullable();
            });
        }

        if (! Schema::hasColumn('transactions', 'selected_method')) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->string('selected_method', 20)->nullable();
            });
        }

        if (! Schema::hasColumn('users', 'created_via')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('created_via', 30)->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        foreach (['elearning_ack_at', 'attribution', 'selected_method'] as $column) {
            if (Schema::hasColumn('transactions', $column)) {
                Schema::table('transactions', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }

        if (Schema::hasColumn('users', 'created_via')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropIndex(['created_via']);
                $table->dropColumn('created_via');
            });
        }
    }
};
