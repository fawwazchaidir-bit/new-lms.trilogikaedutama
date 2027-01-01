<?php

namespace App\Services\Fms;

/**
 * L-8 email: hasil keputusan kelayakan sebuah transaksi untuk jalur email kwitansi FMS (FmsReceiptEmailEligibility::forNewSale).
 * Nilai tidak berubah. $code hanya terisi bila tidak layak: token kapital tanpa awalan (mis. NOMINAL_NOL, TANDA_D3, OUTBOX_OVER_LIMIT);
 * yang disimpan di fms_receipt_emails.last_error adalah 'DILEWATI_'.$code (daftar tertutup: FmsReceiptEmailCodes).
 */
final class EligibilityDecision
{
    private function __construct(
        public readonly bool $eligible,
        public readonly ?string $code,
    ) {}

    public static function eligible(): self
    {
        return new self(true, null);
    }

    public static function not(string $code): self
    {
        return new self(false, $code);
    }

    /** Kode yang disimpan di last_error baris yang dilewati ('DILEWATI_<kode>'); null bila layak. */
    public function skipCode(): ?string
    {
        return $this->code === null ? null : FmsReceiptEmailCodes::skip($this->code);
    }
}
