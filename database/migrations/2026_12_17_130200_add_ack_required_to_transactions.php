<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit E1-3: penanda transaksi yang dibuat oleh alur aplikasi sesudah rilis E1 (checkout tamu, pengguna login, bundle).
 * Hanya transaksi bertanda ini yang WAJIB punya persetujuan e-learning (elearning_ack_at) sebelum bisa dilunasi tanpa
 * pembayaran (Rp 0). Baris lama dan fixture D3 tidak bertanda, jadi perilaku D3 tidak berubah.
 *
 * ADITIF: boolean berdefault false.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('transactions', 'elearning_ack_required')) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->boolean('elearning_ack_required')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('transactions', 'elearning_ack_required')) {
            Schema::table('transactions', fn (Blueprint $table) => $table->dropColumn('elearning_ack_required'));
        }
    }
};
