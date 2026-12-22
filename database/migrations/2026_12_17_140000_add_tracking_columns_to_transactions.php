<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paket E (E2): kolom ADITIF untuk persetujuan cookie dan pengiriman Conversions API. ENUM status tidak disentuh.
 *
 *  - marketing_consent        : persetujuan cookie pembeli saat transaksi dibuat (true/false); NULL = tidak diketahui
 *                               (transaksi lama). CAPI hanya mengirim data pencocokan bila true.
 *  - capi_purchase_sent_at    : Purchase terkirim ke Meta (berhasil).
 *  - capi_purchase_failed_at  : percobaan kirim gagal (penanda untuk `meta:capi-resend`).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['marketing_consent' => fn (Blueprint $t) => $t->boolean('marketing_consent')->nullable(),
            'capi_purchase_sent_at' => fn (Blueprint $t) => $t->timestamp('capi_purchase_sent_at')->nullable(),
            'capi_purchase_failed_at' => fn (Blueprint $t) => $t->timestamp('capi_purchase_failed_at')->nullable()] as $column => $add) {
            if (! Schema::hasColumn('transactions', $column)) {
                Schema::table('transactions', fn (Blueprint $table) => $add($table));
            }
        }
    }

    public function down(): void
    {
        foreach (['marketing_consent', 'capi_purchase_sent_at', 'capi_purchase_failed_at'] as $column) {
            if (Schema::hasColumn('transactions', $column)) {
                Schema::table('transactions', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
