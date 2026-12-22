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

    /**
     * @param  ?string  $note  L-7: perlakuan periode (diturunkan dari enrollment, atau cadangan); kalimat tetap tanpa data pembeli
     * @param  bool  $fallback  L-7: periode cadangan (tanggal bayar + 365 hari) yang MEMBUTUHKAN persetujuan finance
     */
    private function __construct(
        public readonly ?CarbonInterface $start,
        public readonly ?CarbonInterface $end,
        public readonly ?string $problem,
        public readonly ?string $note = null,
        public readonly bool $fallback = false,
    ) {}

    public static function of(CarbonInterface $start, CarbonInterface $end, ?string $note = null): self
    {
        return new self($start, $end, null, $note);
    }

    /** L-7: periode cadangan backfill (K§7): bisa dihitung, tetapi baris outbox wajib perlu_ditinjau sampai finance menyetujuinya. */
    public static function fallback(CarbonInterface $start, CarbonInterface $end, string $note): self
    {
        return new self($start, $end, null, $note, true);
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
