<?php

namespace App\Services\Fms;

use Illuminate\Support\Facades\Schema;

/**
 * L-7: apakah migrasi L-7 sudah dijalankan. Dipakai halaman admin, layanan tindakan, dan perintah artisan yang membutuhkan kolom
 * dan tabel baru (kode bisa terpasang sebelum `php artisan migrate`, urutan deploy cPanel).
 *
 * TIDAK dipakai di jalur observer/pelunasan: jalur itu memeriksa keberadaan kolom lewat atribut baris yang dimuat, supaya
 * pelunasan tidak menambah kueri skema dan tidak pernah gagal karena kolom L-7 belum ada. Tanpa memo: tes (dan DDL manual) dapat
 * menjatuhkan atau membuat ulang tabel di tengah proses, dan hasil yang diingat akan basi.
 */
final class FmsOutboxSchema
{
    /** Kolom penanda: ada bila migrasi kolom L-7 sudah jalan. */
    public const MARKER_COLUMN = 'ditandai_setelah_kirim_at';

    public const HISTORY_TABLE = 'fms_tindakan_admin';

    /** L-7b: kolom sidik jari konfigurasi target pada baris yang gagal karena kredensial ditolak (penahanan target). */
    public const FINGERPRINT_COLUMN = 'sidik_kredensial';

    /** Tabel fms_outbox, kolom L-7, dan tabel riwayat tindakan semuanya ada. */
    public static function hasL7(): bool
    {
        return Schema::hasTable('fms_outbox')
            && Schema::hasColumn('fms_outbox', self::MARKER_COLUMN)
            && Schema::hasTable(self::HISTORY_TABLE);
    }

    /**
     * L-7b: tabel fms_outbox dan kolom sidik_kredensial ada (migrasi L-7b sudah dijalankan). Tanpa kolom itu pengirim berperilaku
     * persis seperti sebelum L-7b (kredensial ditolak hanya menghentikan target pada eksekusi itu) dan tidak pernah menyebut kolomnya,
     * jadi kode yang terpasang sebelum `php artisan migrate` tetap aman. Tanpa memo, alasannya sama dengan hasL7().
     */
    public static function hasL7b(): bool
    {
        return Schema::hasTable('fms_outbox') && Schema::hasColumn('fms_outbox', self::FINGERPRINT_COLUMN);
    }
}
