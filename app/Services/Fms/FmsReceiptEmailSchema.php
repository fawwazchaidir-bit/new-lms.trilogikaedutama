<?php

namespace App\Services\Fms;

use Illuminate\Support\Facades\Schema;

/**
 * L-8 email: apakah tabel email kwitansi (fms_receipt_emails) dan outbox (fms_outbox) sudah ada. Kode bisa terpasang sebelum
 * `php artisan migrate` (urutan deploy cPanel), dan jalur pelunasan serta perintah tidak boleh gagal karenanya.
 *
 * Tanpa memo, alasannya sama dengan FmsOutboxSchema: tes (dan DDL manual) dapat menjatuhkan atau membuat ulang tabel di tengah
 * proses, dan hasil yang diingat akan basi.
 */
final class FmsReceiptEmailSchema
{
    public const TABLE = 'fms_receipt_emails';

    public static function ready(): bool
    {
        return Schema::hasTable(self::TABLE) && FmsOutboxWriter::tableExists();
    }
}
