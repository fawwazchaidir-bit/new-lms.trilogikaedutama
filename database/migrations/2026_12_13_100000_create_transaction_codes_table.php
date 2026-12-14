<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paket D (D3): buku kode transaksi. Setiap kali pembeli memasang/melepas promo, transactions.code diganti dengan
 * kode baru, tetapi token Snap lama tetap bisa dibayar sampai kedaluwarsa. Tabel ini menyimpan SETIAP kode yang pernah
 * dipakai sebuah transaksi (termasuk yang aktif) beserta nominalnya SAAT kode itu terbit, supaya webhook Midtrans
 * untuk kode lama tetap bisa dicocokkan dengan transaksinya dan dengan nominal yang benar.
 *
 * ADITIF: hanya membuat tabel baru dan mengisinya dari transactions.code; tabel/kolom lama tidak disentuh.
 *
 * transaction_id memakai ON DELETE CASCADE (bukan RESTRICT): transaksi dihapus oleh admin (hapus transaksi pending)
 * dan oleh penghapusan pengguna (transactions.user_id juga cascade). RESTRICT akan membuat kedua alur itu gagal dengan
 * galat FK; buku kode tanpa transaksinya induknya tidak berguna karena tidak ada yang bisa dilunasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Aman dijalankan ulang (mis. migrasi terhenti setelah tabel dibuat tetapi sebelum backfill selesai).
        if (! Schema::hasTable('transaction_codes')) {
            Schema::create('transaction_codes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('transaction_id')->constrained('transactions')->cascadeOnDelete();
                // Panjang & jenis sama dengan transactions.code (string 255, unik).
                $table->string('code')->unique();
                // Nominal transaksi SAAT kode ini terbit: jenis/presisi sama dengan transactions.amount.
                $table->decimal('amount', 10, 2);
                // Potongan dan promo yang berlaku untuk kode ini; dipulihkan ke transaksi bila kode ini yang dibayar.
                $table->decimal('discount_amount', 12, 2)->default(0);
                $table->foreignId('promo_code_id')->nullable()->constrained('promo_codes')->nullOnDelete();
                // Saat pembayaran (settlement/capture accept) kode ini pertama kali diproses LMS, dan hasilnya:
                // 'applied' (melunasi transaksi), 'duplicate' (transaksi sudah lunas lewat kode lain), 'mismatch'
                // (nominal Midtrans tidak sama dengan amount). Membedakan webhook ulang dari pembayaran ganda.
                $table->timestamp('settled_at')->nullable();
                $table->string('settled_outcome', 20)->nullable();
                $table->timestamp('created_at')->useCurrent();
            });
        }

        $this->backfill();
    }

    /**
     * Isi buku kode dari kode aktif tiap transaksi (nominal = nominal transaksi saat ini). Aman diulang: hanya
     * menambah kode yang belum ada dan tidak pernah menimpa baris yang sudah ada.
     *
     * Keterbatasan: kode yang sudah terlanjur diganti SEBELUM migrasi ini tidak tersimpan di mana pun, jadi tidak bisa
     * diisi ulang. created_at hasil backfill adalah perkiraan (updated_at transaksi).
     */
    public function backfill(): void
    {
        DB::table('transaction_codes')->insertOrIgnoreUsing(
            ['transaction_id', 'code', 'amount', 'discount_amount', 'promo_code_id', 'created_at'],
            DB::table('transactions')->select([
                'id',
                'code',
                'amount',
                DB::raw('COALESCE(discount_amount, 0)'),
                'promo_code_id',
                DB::raw('COALESCE(updated_at, created_at, CURRENT_TIMESTAMP)'),
            ])
        );
    }

    public function down(): void
    {
        // Hanya tabel baru: data buku kode (termasuk settled_*) hilang pada rollback, tabel lama tidak berubah.
        Schema::dropIfExists('transaction_codes');
    }
};
