<?php

namespace App\Services\Fms;

/**
 * L-7: rencana baris 'sale' untuk sebuah transaksi (FmsOutboxWriter::planSale): payload, alasan, dan status awal yang AKAN ditulis.
 * Hanya hasil pembacaan, tidak menulis apa pun: mode laporan backfill memakainya tanpa menyentuh tabel.
 */
final class SalePlan
{
    /**
     * @param  array<string, string>  $reasons  alasan_kode => catatan (gabungan alasan penyusun dan alasan keadaan)
     */
    public function __construct(
        public readonly SalePayloadResult $result,
        public readonly array $reasons,
        public readonly ?string $reasonCode,
        public readonly bool $hold,
        public readonly string $status,
        public readonly ?string $note,
    ) {}
}
