<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit E3: penanda pengiriman `purchase` GA4 (Measurement Protocol), setara penanda CAPI Meta.
 *  - ga4_purchase_sent_at   : purchase terkirim (HTTP 2xx).
 *  - ga4_purchase_failed_at : percobaan kirim gagal (penanda untuk `ga4:purchase-resend`).
 * ADITIF: dua kolom nullable; baris lama tetap NULL.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['ga4_purchase_sent_at', 'ga4_purchase_failed_at'] as $column) {
            if (! Schema::hasColumn('transactions', $column)) {
                Schema::table('transactions', fn (Blueprint $table) => $table->timestamp($column)->nullable());
            }
        }
    }

    public function down(): void
    {
        foreach (['ga4_purchase_sent_at', 'ga4_purchase_failed_at'] as $column) {
            if (Schema::hasColumn('transactions', $column)) {
                Schema::table('transactions', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
