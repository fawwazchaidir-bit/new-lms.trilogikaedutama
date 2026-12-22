<?php

namespace App\Services\Fms;

use Carbon\CarbonInterface;

/**
 * L-7 (butir d): ringkasan satu eksekusi fms:outbox-backfill. HANYA hitungan dan nama target: tidak pernah memuat id transaksi,
 * order_id, nominal per transaksi, atau data pembeli, supaya aman dicetak ke log cron.
 *
 * Mode lapor (bawaan) dan mode --apply mengisi kolom yang SAMA: pada mode lapor $rows = baris yang AKAN dibuat, pada --apply
 * $rows = baris yang SUNGGUH dibuat. Perintah yang sama dijalankan dengan --apply membuat tepat yang dilaporkan sebelumnya.
 */
final class FmsBackfillReport
{
    /** true = --apply (menulis); false = lapor saja. */
    public bool $apply = false;

    /** Tabel fms_outbox atau kolom/tabel L-7 belum ada (migrasi belum dijalankan): tidak ada yang dilakukan. */
    public bool $schemaMissing = false;

    /** FmsConfig::targets() kosong: tidak ada target yang barisnya dibuat. */
    public bool $noTargets = false;

    /** FMS_SYNC_ENABLED menyala: baris 'menunggu' yang dibuat langsung masuk antrean kirim (kontrak: jalankan sebelum dinyalakan). */
    public bool $syncEnabled = false;

    /** Batas awal yang berlaku (yang lebih akhir antara FMS_SYNC_START_AT dan --from). */
    public ?CarbonInterface $effectiveFrom = null;

    /** @var list<string> */
    public array $targets = [];

    /** Transaksi lunas bernominal > 0 pada jendela waktu yang diperiksa. */
    public int $examined = 0;

    /** Sudah punya baris 'sale' untuk SEMUA target: dilewati, tidak diubah. */
    public int $alreadyHaveRows = 0;

    /** Jatuh di luar cakupan sesudah pemeriksaan waktu lunas yang pasti (paidMoment) atau nominal bulat 0. */
    public int $outOfScope = 0;

    /** Kurang baris untuk setidaknya satu target. */
    public int $candidates = 0;

    /** Baris yang akan dibuat (lapor) atau yang dibuat (--apply). */
    public int $rows = 0;

    /** --apply: baris yang sudah dibuat proses lain (observer) di sela-sela; tidak dihitung galat. */
    public int $createdMeanwhile = 0;

    /** @var array<string, int> status => baris */
    public array $byStatus = [];

    /** @var array<string, int> alasan_kode ('-' = tanpa alasan) => baris */
    public array $byReason = [];

    /** Kandidat yang periodenya diturunkan dari enrollments.expires_at. */
    public int $periodFromEnrollment = 0;

    /** Kandidat berperiode cadangan (tanggal bayar + 365 hari): perlu persetujuan finance. */
    public int $periodFallback = 0;

    /** Kandidat tanpa payload sama sekali (kursus atau bundle terhapus, galat data). */
    public int $periodNone = 0;

    /** Galat database atau galat tak terduga pada satu transaksi (transaksi itu dilewati, sisanya tetap diproses). */
    public int $errors = 0;
}
