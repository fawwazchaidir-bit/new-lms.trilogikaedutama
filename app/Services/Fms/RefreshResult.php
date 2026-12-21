<?php

namespace App\Services\Fms;

/**
 * L-7: hasil pembangunan ulang payload (FmsPayloadRefresher::refresh). Sukses membawa byte payload baru dan sha256-nya; gagal
 * membawa kode penolakan (kode yang sama dengan ActionResult) dan pesan tanpa data pembeli.
 */
final class RefreshResult
{
    /**
     * @param  array<string, string>  $approvable  alasan yang boleh disetujui admin dan tidak menghalangi (OVER_LIMIT, GROSS_AMOUNT_INVALID)
     * @param  list<string>  $notes  perlakuan periode akses per kursus
     */
    private function __construct(
        public readonly bool $ok,
        public readonly ?string $json,
        public readonly ?string $sha256,
        public readonly ?string $code,
        public readonly ?string $message,
        public readonly array $approvable,
        public readonly bool $usedFallbackPeriod,
        public readonly array $notes,
    ) {}

    /**
     * @param  array<string, string>  $approvable
     * @param  list<string>  $notes
     */
    public static function success(string $json, array $approvable, bool $usedFallbackPeriod, array $notes): self
    {
        return new self(true, $json, hash('sha256', $json), null, null, $approvable, $usedFallbackPeriod, $notes);
    }

    public static function failure(string $code, string $message): self
    {
        return new self(false, null, null, $code, $message, [], false, []);
    }
}
