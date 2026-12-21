<?php

namespace App\Services\Fms;

use Carbon\CarbonInterface;

/**
 * L-1 (D7): hasil perhitungan periode akses yang dibeli satu transaksi untuk satu kursus. Nilai tidak dapat diubah.
 * Bila periode tidak dapat dihitung, start dan end null dan $problem berisi penyebabnya (kode tetap, tanpa data pribadi).
 */
final class AccessPeriod
{
    /** courses.access_duration_days kosong/0 (kursus tanpa batas waktu) atau kursusnya sudah tidak ada. */
    public const PROBLEM_NO_DURATION = 'DURASI_KOSONG';

    /** Enrollment lama tanpa batas (expires_at NULL): grantByPurchase membiarkannya tanpa batas, tidak ada periode baru. */
    public const PROBLEM_UNLIMITED_ENROLLMENT = 'ENROLLMENT_TANPA_BATAS';

    private function __construct(
        public readonly ?CarbonInterface $start,
        public readonly ?CarbonInterface $end,
        public readonly ?string $problem,
    ) {}

    public static function of(CarbonInterface $start, CarbonInterface $end): self
    {
        return new self($start, $end, null);
    }

    public static function missing(string $problem): self
    {
        return new self(null, null, $problem);
    }

    public function isComputable(): bool
    {
        return $this->start !== null && $this->end !== null;
    }
}
