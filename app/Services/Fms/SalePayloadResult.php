<?php

namespace App\Services\Fms;

/**
 * L-1 (D5): hasil penyusunan payload penjualan FMS untuk satu transaksi LMS. Nilai tidak dapat diubah.
 *
 * $payload dan $json null bila payload tidak dapat disusun sama sekali (mis. kursus/bundle sudah terhapus atau penyusunan
 * gagal); baris outbox lalu dibuat perlu_ditinjau tanpa payload. $reasons berisi alasan perlu_ditinjau yang ditemukan SAAT
 * menyusun (alasan_kode => catatan singkat tanpa data pribadi); alasan berdasar keadaan transaksi (pembayaran ganda,
 * needs_review_at, pelunasan manual) ditambahkan oleh penulis outbox.
 */
final class SalePayloadResult
{
    /**
     * @param  array<string, mixed>|null  $payload
     * @param  array<string, string>  $reasons
     * @param  list<string>  $notes  L-7: perlakuan periode akses per kursus (backfill/pembangunan ulang); kalimat tetap tanpa data pembeli
     * @param  bool  $usedFallbackPeriod  L-7: ada item berperiode cadangan (tanggal bayar + 365 hari) yang perlu persetujuan finance
     */
    public function __construct(
        public readonly ?array $payload,
        public readonly ?string $json,
        public readonly string $orderId,
        public readonly ?string $midtransTransactionId,
        public readonly int $grossAmount,
        public readonly array $reasons,
        public readonly array $notes = [],
        public readonly bool $usedFallbackPeriod = false,
    ) {}

    /** SHA-256 dari byte payload beku (null bila tidak ada payload). */
    public function payloadSha256(): ?string
    {
        return $this->json === null ? null : hash('sha256', $this->json);
    }
}
