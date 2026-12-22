<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit E2: waktu transaksi menjadi lunas (untuk event_time Purchase di Meta/Google). Sebelumnya dipakai updated_at, yang
 * berubah oleh penulisan lain (mis. penanda CAPI, edit admin). ADITIF: kolom nullable; baris lama tetap NULL dan memakai
 * cadangan (settlement_time dari gateway, lalu updated_at). Diisi oleh ConversionTracker saat Purchase dikirim.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('transactions', 'paid_at')) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->timestamp('paid_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('transactions', 'paid_at')) {
            Schema::table('transactions', fn (Blueprint $table) => $table->dropColumn('paid_at'));
        }
    }
};
