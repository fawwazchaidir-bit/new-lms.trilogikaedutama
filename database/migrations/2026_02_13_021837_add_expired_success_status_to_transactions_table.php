<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Menambahkan status 'expired' dan 'success' ke kolom ENUM transactions.status.
     * Midtrans mengirim status 'expire' yang di-map ke 'expired',
     * dan 'capture'/'settlement' yang di-map ke 'success'.
     */
    public function up(): void
    {
        DB::statement("ALTER TABLE transactions MODIFY COLUMN status ENUM('pending', 'paid', 'failed', 'cancelled', 'expired', 'success') DEFAULT 'pending'");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement("ALTER TABLE transactions MODIFY COLUMN status ENUM('pending', 'paid', 'failed', 'cancelled') DEFAULT 'pending'");
    }
};
