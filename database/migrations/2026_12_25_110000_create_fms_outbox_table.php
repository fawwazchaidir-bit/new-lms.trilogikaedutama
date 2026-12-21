<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * L-1 (integrasi LMS-FMS v1): antrean keluar (outbox) penjualan ke FMS. ADITIF: hanya membuat tabel baru; tabel dan kolom
 * lama tidak disentuh, dan tidak ada data yang diisi di sini (baris dibuat oleh observer Transaction saat transaksi lunas).
 *
 * Satu baris per (transaksi LMS, target, dedupe_key). Baris 'sale' dikirim ke FMS; baris 'review' adalah entri tinjauan
 * internal (mis. pembayaran ganda yang datang sesudah penjualan terkirim) dan TIDAK PERNAH dikirim.
 *
 * Pilihan skema:
 *  - transaction_id TANPA foreign key (bukan cascade, bukan restrict). Outbox adalah jejak uang yang dikirim ke pembukuan:
 *    cascade akan menghapusnya diam-diam ketika pengguna atau transaksinya dihapus (transactions.user_id sendiri cascade),
 *    sedangkan restrict akan menggagalkan penghapusan pengguna/transaksi yang sudah berjalan hari ini. Baris outbox berdiri
 *    sendiri (order_id, nominal, dan payload beku ada di dalamnya) sehingga tetap bisa dikirim dan ditinjau tanpa transaksinya.
 *  - payload_json bertipe LONGTEXT, BUKAN JSON: tipe JSON MySQL menata ulang kunci dan spasi, padahal yang dikirim ke FMS dan
 *    ditandatangani adalah byte persis yang dibekukan (payload_sha256 membuktikannya).
 *  - status dan alasan_kode berupa string (bukan ENUM) supaya menambah nilai tidak membutuhkan ALTER; nilainya dijaga
 *    konstanta di App\Models\FmsOutbox.
 *  - kolom waktu memakai DATETIME (bukan TIMESTAMP, yang berhenti di 2038), seperti kolom masa akses E17.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Aman dijalankan ulang (migrasi yang terhenti setelah tabel dibuat).
        if (Schema::hasTable('fms_outbox')) {
            return;
        }

        Schema::create('fms_outbox', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('transaction_id');
            // 'staging' | 'produksi' untuk baris sale; '*' (konstan) untuk entri tinjauan karena tidak dikirim ke target mana pun.
            $table->string('target', 20);
            // 'sale' = dikirim ke FMS; 'review' = entri tinjauan internal yang tidak pernah dikirim.
            $table->string('kind', 10)->default('sale');
            // 'sale' untuk baris penjualan; 'dup:<kode yang dibayar>' atau 'review:<sha1 catatan>' untuk entri tinjauan.
            $table->string('dedupe_key', 100)->default('sale');
            // menunggu | terkirim | gagal | perlu_ditinjau
            $table->string('status', 20)->default('menunggu');
            // NEEDS_REVIEW, DUPLICATE_PAYMENT, MANUAL_PAYMENT, OVER_LIMIT, PRODUCT_CODE_MISSING, ... (lihat FmsOutbox::REASONS)
            $table->string('alasan_kode', 40)->nullable();
            // Catatan pendek tanpa data pribadi (tidak ada nama, email, NPWP, atau isi payload).
            $table->text('alasan_catatan')->nullable();
            // Kode yang BENAR-BENAR dibayar (raw_response.order_id; cadangan transactions.code). Midtrans maksimal 50 karakter.
            $table->string('order_id', 100);
            $table->string('midtrans_transaction_id', 100)->nullable();
            // Rupiah bulat yang ditagih Midtrans untuk kode itu.
            $table->unsignedBigInteger('gross_amount')->default(0);
            // Byte persis yang dikirim (kosong untuk kind 'review' dan bila payload tidak dapat disusun).
            $table->longText('payload_json')->nullable();
            $table->char('payload_sha256', 64)->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->dateTime('next_attempt_at')->nullable();
            $table->dateTime('last_attempt_at')->nullable();
            // Klaim pengirim: baris yang sedang dikirim tidak diambil eksekusi lain sampai waktu ini lewat.
            $table->dateTime('locked_until')->nullable();
            $table->unsignedSmallInteger('last_http_status')->nullable();
            // reason dari FMS pada 422 (mis. PERIOD_CLOSED); kode galat singkat, bukan isi respons.
            $table->string('last_reason', 100)->nullable();
            $table->string('last_error', 255)->nullable();
            $table->string('receipt_number', 64)->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->timestamps();

            // Idempoten: satu baris per (transaksi, target, kunci). transaction_id ada di kolom pertama, jadi indeks ini juga
            // melayani pencarian per transaksi.
            $table->unique(['transaction_id', 'target', 'dedupe_key'], 'fms_outbox_tx_target_dedupe_unique');
            // Pengambilan baris yang siap dikirim.
            $table->index(['kind', 'target', 'status', 'next_attempt_at'], 'fms_outbox_pick_index');
            $table->index('order_id', 'fms_outbox_order_id_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fms_outbox');
    }
};
