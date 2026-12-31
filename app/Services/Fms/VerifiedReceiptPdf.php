<?php

namespace App\Services\Fms;

use LogicException;

/**
 * L-8 email: hasil FmsReceiptPdfVerifier::verify. ok = true membawa byte PDF mentah (sudah di-decode, <= 2 MB, diawali %PDF-) yang
 * HANYA hidup di memori proses pengirim (lampiran Attachment::fromData); ok = false membawa kode galat dari FmsReceiptEmailCodes.
 * Seperti FmsReceiptPdfResult: tidak boleh dicatat atau diserialkan (dump menyembunyikan byte; serialisasi ditolak).
 */
final class VerifiedReceiptPdf
{
    private function __construct(
        public readonly bool $ok,
        public readonly ?string $code,
        public readonly ?string $bytes,
        public readonly ?string $invoiceNumber,
    ) {}

    public static function ok(string $bytes, string $invoiceNumber): self
    {
        return new self(true, null, $bytes, $invoiceNumber);
    }

    public static function failed(string $code): self
    {
        return new self(false, $code, null, null);
    }

    public function size(): int
    {
        return $this->bytes === null ? 0 : strlen($this->bytes);
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return [
            'ok' => $this->ok,
            'code' => $this->code,
            'bytes' => $this->bytes === null ? null : '[disembunyikan, '.strlen($this->bytes).' byte]',
            'invoiceNumber' => $this->invoiceNumber,
        ];
    }

    /** @return array<string, mixed> */
    public function __serialize(): array
    {
        throw new LogicException('VerifiedReceiptPdf memuat PDF dan tidak boleh diserialkan (antrean, cache, atau sesi).');
    }
}
