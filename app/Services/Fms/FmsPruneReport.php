<?php

namespace App\Services\Fms;

use Carbon\CarbonInterface;

/**
 * L-7 (butir f, K-U2): ringkasan satu eksekusi fms:outbox-prune. HANYA hitungan: tidak pernah memuat id baris, order_id, payload,
 * atau data pembeli, supaya aman dicetak ke log cron.
 */
final class FmsPruneReport
{
    public function __construct(
        /** Umur (hari) di atas mana baris final dibersihkan. */
        public readonly int $days,
        /** Maksimal baris dibersihkan per eksekusi. */
        public readonly int $limit,
        /** Dry-run: hanya menghitung, tidak ada yang ditulis. */
        public readonly bool $dryRun,
        /** Baris yang berstatus final dan lebih tua dari ini memenuhi syarat. */
        public readonly ?CarbonInterface $cutoff = null,
    ) {}

    /** Migrasi L-7 belum dijalankan (kolom pii_purged_at dan sejenisnya belum ada): tidak ada yang dilakukan. */
    public bool $schemaMissing = false;

    /** Baris yang dibersihkan (dry-run: yang AKAN dibersihkan). */
    public int $purged = 0;

    /** @var array<string, int> status => baris yang dibersihkan */
    public array $byStatus = [];

    /** Jumlah bidang (nama pembeli, email pembeli, nama perusahaan, NPWP) yang berisi nilai dan dikosongkan. */
    public int $fieldsBlanked = 0;

    /** payload_json bukan JSON yang terbaca: dibiarkan apa adanya dan TIDAK ditandai; dilaporkan tiap eksekusi. */
    public int $unreadable = 0;

    /** Tinjauan SEC-2: buyer atau company bukan objek (bentuk tak terduga): dibiarkan, TIDAK ditandai, dilaporkan tiap eksekusi. */
    public int $unexpectedShape = 0;

    /** Sudah tidak memenuhi syarat saat dikunci (berubah sejak dipilih): dilewati. */
    public int $changedMeanwhile = 0;

    /** Galat database pada satu baris (baris itu dilewati, sisanya tetap diproses). */
    public int $errors = 0;

    /** Berhenti karena batas --limit tercapai; sisanya dikerjakan eksekusi berikutnya. */
    public bool $limitReached = false;
}
