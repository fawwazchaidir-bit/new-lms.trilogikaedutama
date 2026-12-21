<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * L-7: riwayat tindakan admin pada baris outbox FMS (Lepas ke antrean, Tutup tanpa kwitansi, Coba lagi, Kirim ulang manual).
 * ADITIF: hanya membuat tabel baru. HANYA TAMBAH (tidak ada pembaruan; model tanpa updated_at).
 *
 * Pilihan skema:
 *  - TANPA foreign key ke fms_outbox maupun users. down() migrasi fms_outbox menjatuhkan tabel itu dan akan gagal bila ada kunci
 *    asing yang menunjuknya; admin yang dihapus tidak boleh menghapus jejak tindakannya (tampilan menyebut "(admin dihapus)").
 *  - Tanpa data pembeli: hanya id, status, kode alasan, catatan admin yang SUDAH dibersihkan (email dan NPWP disamarkan), kunci
 *    Idempotency, dan sidik jari payload (sha256, bukan isinya).
 *
 * Aman dijalankan ulang (up hanya membuat bila belum ada, down memakai dropIfExists).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fms_tindakan_admin')) {
            return;
        }

        Schema::create('fms_tindakan_admin', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('outbox_id');
            $table->unsignedBigInteger('transaction_id')->nullable();
            // Admin pelaku. Tanpa kunci asing: baris tetap ada bila admin dihapus.
            $table->unsignedBigInteger('user_id')->nullable();
            // lepas | tutup | coba_lagi | kirim_ulang
            $table->string('aksi', 20);
            $table->string('dari_status', 20);
            $table->string('ke_status', 20);
            // Cuplikan alasan_kode baris saat tindakan dijalankan.
            $table->string('alasan_sebelum', 40)->nullable();
            // Catatan admin (wajib), sudah dibersihkan dari email dan pola NPWP.
            $table->text('catatan');
            // Hanya kirim_ulang: kunci Idempotency 'lms-tx:<id>:r<n>' dan nomor percobaan manual.
            $table->string('kunci_idempotensi', 100)->nullable();
            $table->unsignedInteger('percobaan_manual')->nullable();
            // Admin mencentang persetujuan finance untuk periode akses cadangan (tanggal bayar + 365 hari).
            $table->boolean('persetujuan_periode')->default(false);
            $table->char('payload_sha256_sebelum', 64)->nullable();
            $table->char('payload_sha256_sesudah', 64)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['outbox_id', 'id'], 'fms_tindakan_outbox_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fms_tindakan_admin');
    }
};
