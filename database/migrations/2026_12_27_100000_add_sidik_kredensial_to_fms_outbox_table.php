<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * L-7b (L7-1): sidik jari konfigurasi target pada baris outbox yang gagal karena kredensial ditolak FMS (401 AUTH_FAILED atau 403).
 * ADITIF: satu kolom baru yang nullable; tidak ada kolom lama yang diubah atau dihapus, dan tidak ada data yang diisi atau diubah di
 * sini (baris lama tetap utuh dan sah; kolom itu kosong sampai ada penolakan kredensial berikutnya).
 *
 *  - sidik_kredensial: 16 karakter heksa, HMAC-SHA256 (berkunci APP_KEY) atas nama target, URL, Key ID, dan rahasia target saat
 *    baris itu ditolak (FmsConfig::credentialFingerprint). BUKAN rahasia dan tidak dapat dibalik menjadi rahasia. Selama ada baris
 *    'gagal' yang sidiknya sama dengan konfigurasi target SEKARANG, pengirim menahan target itu (baris lain tetap menunggu); begitu
 *    URL, Key ID, atau rahasia berubah sidiknya tidak lagi cocok dan penahanan lepas sendiri.
 *
 * Tanpa indeks baru: kueri penahanan memakai awalan fms_outbox_pick_index (kind, target, status) yang membatasi pindaian pada baris
 * 'gagal' satu target (jumlahnya kecil: satu per kejadian penolakan kredensial).
 *
 * Aman dijalankan ulang: up() menambah kolom hanya bila belum ada; down() membuang hanya bila ada, dan tidak menyentuh kolom lain.
 * down() membuang sidik (penahanan lepas; perilaku kembali seperti sebelum L-7b); data lain tidak berubah.
 *
 * Urutan deploy: kode L-7b yang terpasang SEBELUM migrasi ini tetap aman (pengirim memeriksa kolomnya dan berperilaku seperti
 * sebelum L-7b), tetapi perlindungan penahanan baru aktif sesudah `php artisan migrate`: jalankan migrasi sebelum FMS_SYNC_ENABLED=true.
 */
return new class extends Migration
{
    private const TABLE = 'fms_outbox';

    private const COLUMN = 'sidik_kredensial';

    public function up(): void
    {
        // Migrasi fms_outbox belum jalan (urutan tidak lazim): tidak ada yang ditambah.
        if (! Schema::hasTable(self::TABLE) || Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        Schema::table(self::TABLE, fn (Blueprint $table) => $table->string(self::COLUMN, 16)->nullable());
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE) || ! Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropColumn(self::COLUMN));
    }
};
