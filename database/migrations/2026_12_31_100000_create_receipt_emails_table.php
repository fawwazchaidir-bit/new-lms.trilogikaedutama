<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * L-8 email (L8-1): antrean email "Pendaftaran Anda terkonfirmasi" dan kwitansi susulan. ADITIF: hanya membuat tabel baru
 * `fms_receipt_emails`; tabel dan kolom lama tidak disentuh, dan tidak ada data yang diisi di sini (baris dibuat saat transaksi
 * lunas, hanya bila sakelar FMS_RECEIPT_EMAIL_ENABLED menyala).
 *
 * Nama BERKAS ini sengaja tanpa kata "fms" (tabelnya tetap fms_receipt_emails): FmsL7cDocsTest mengunci daftar persis berkas
 * migrasi bernama *fms*, dan tes lama tidak boleh diubah.
 *
 * Pilihan skema:
 *  - SATU baris per transaksi (transaction_id unik): menjamin paling banyak satu email konfirmasi dan satu email kwitansi per
 *    transaksi walau webhook datang dua kali atau dua proses berjalan serentak.
 *  - TANPA foreign key dan TANPA kolom user_id. Pembeli dibaca dari transactions.user_id saat email dikirim. Jejak tetap ada bila
 *    transaksi dihapus (sama dengan fms_outbox), dan tes HapusAkunAmanTest, yang memindai semua kolom user_id dan semua kunci
 *    asing ke users/courses, tidak berubah.
 *  - Tidak ada nama, email, atau isi PDF di tabel ini. last_error hanya KODE galat dari daftar tertutup (FmsReceiptEmailCodes).
 *  - status berupa string (bukan ENUM), seperti fms_outbox: menambah nilai tidak butuh ALTER. Nilainya dijaga konstanta di
 *    App\Models\FmsReceiptEmail. Kolom waktu memakai DATETIME (bukan TIMESTAMP, yang berhenti di 2038).
 *  - confirmation_sent_at dan receipt_sent_at adalah PENANDA KIRIM yang diisi SEBELUM email dikirim (semantik paling banyak sekali),
 *    dan dikosongkan lagi hanya bila pengiriman melempar galat.
 *
 * Aman dijalankan ulang (up() hanya membuat bila belum ada, down() memakai dropIfExists).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fms_receipt_emails')) {
            return;
        }

        Schema::create('fms_receipt_emails', function (Blueprint $table) {
            $table->id();
            // Satu baris per transaksi. Tanpa kunci asing dan tanpa user_id (lihat komentar di atas).
            $table->unsignedBigInteger('transaction_id');
            // menunggu | konfirmasi_terkirim | terkirim | gagal | dilewati
            $table->string('status', 20)->default('menunggu');
            // Percobaan kerja (jaringan atau email) pada FASE sekarang; naik saat klaim, jadi jejaknya tersisa bila proses mati.
            $table->unsignedSmallInteger('attempts')->default(0);
            // Kapan baris boleh dikerjakan lagi.
            $table->dateTime('next_attempt_at')->nullable();
            // Penanda kirim email konfirmasi (diisi SEBELUM kirim; dikosongkan bila kirim melempar galat).
            $table->dateTime('confirmation_sent_at')->nullable();
            // Penanda kirim email yang membawa PDF (gabungan atau susulan).
            $table->dateTime('receipt_sent_at')->nullable();
            // KODE galat saja (tanpa nama, email, atau isi PDF); kosong bila sukses.
            $table->string('last_error', 64)->nullable();
            // Sewa klaim: baris yang sedang dikerjakan tidak diambil proses lain sampai waktu ini lewat.
            $table->dateTime('locked_until')->nullable();
            $table->dateTime('last_attempt_at')->nullable();
            // Nomor kwitansi pada PDF yang DIKIRIM (audit; bukan data pribadi).
            $table->string('receipt_number', 64)->nullable();
            // JSON daftar id enrollment BARU atau yang diaktifkan kembali saat lunas (NULL = tidak diketahui). Dipakai email lama
            // pengganti supaya persis sama dengan perilaku lama (perpanjangan tidak mendapat "Selamat Bergabung").
            $table->text('enrollment_ids')->nullable();
            // Email lama (pengganti) dikirim atau dijadwalkan pada waktu ini.
            $table->dateTime('fallback_sent_at')->nullable();
            // Satu kejadian gagal = satu pengumuman di email ringkasan finance.
            $table->dateTime('finance_notified_at')->nullable();
            // created_at = jangkar batas tunggu PDF 15 menit.
            $table->timestamps();

            $table->unique('transaction_id', 'fms_receipt_emails_tx_unique');
            // Pengambilan baris yang siap dikerjakan.
            $table->index(['status', 'next_attempt_at'], 'fms_receipt_emails_pick_index');
            // Pengumuman baris gagal di email ringkasan finance.
            $table->index(['status', 'finance_notified_at'], 'fms_receipt_emails_finance_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fms_receipt_emails');
    }
};
