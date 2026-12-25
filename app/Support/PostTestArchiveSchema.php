<?php

namespace App\Support;

use Illuminate\Support\Facades\Schema;

/**
 * L-10: apakah migrasi kolom arsip soal Post-Test (post_test_questions.archived_at / archived_by) sudah dijalankan.
 *
 * Kode bisa terpasang SEBELUM `php artisan migrate` (SOP cPanel: pasang kode, uji manual, baru migrasi). Tanpa penjaga ini relasi
 * PostTest::questions() menyebut kolom yang belum ada dan halaman kelas peserta yang punya Pre/Post-Test menjadi 500. Dengan penjaga,
 * kode berperilaku persis seperti sebelum L-10 sampai migrasi dijalankan (relasi tanpa filter arsip, tombol arsip tersembunyi).
 *
 * Hanya hasil POSITIF yang diingat (satu kueri skema per proses). Hasil negatif tidak diingat: `migrate` berlaku seketika di proses
 * berikutnya dan tidak boleh ada status basi (termasuk pekerja antrean yang berumur panjang). Hasil positif hanya bisa basi bila
 * migrasi dibatalkan (rollback); tes memakai forget().
 */
final class PostTestArchiveSchema
{
    private const TABLE = 'post_test_questions';

    private static bool $ready = false;

    /** Kedua kolom arsip ada. */
    public static function ready(): bool
    {
        if (self::$ready) {
            return true;
        }

        $columns = array_map('strtolower', Schema::getColumnListing(self::TABLE));

        return self::$ready = in_array('archived_at', $columns, true) && in_array('archived_by', $columns, true);
    }

    /** Lupakan hasil positif yang diingat (dipakai tes yang menjatuhkan kolom sungguhan, dan setelah rollback). */
    public static function forget(): void
    {
        self::$ready = false;
    }
}
