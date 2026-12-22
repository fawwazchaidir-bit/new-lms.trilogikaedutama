<?php

namespace App\Services\Fms;

use App\Models\FmsOutbox;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * L-7 (butir f, keputusan pemilik K-U2): retensi data pembeli di outbox. Untuk baris 'sale' berstatus terkirim atau ditutup yang
 * berumur LEBIH DARI N hari (bawaan 90, FMS_RETENTION_DAYS), TEPAT empat bidang di payload_json dikosongkan (diganti null): nama
 * pembeli, email pembeli, nama perusahaan, dan NPWP perusahaan (pembeli perorangan tanpa perusahaan: dua bidang). Waktunya dicatat di
 * pii_purged_at.
 *
 * L-7b (keputusan pemilik 22 Des 2026, menutup U-12): nama perusahaan IKUT dikosongkan. Pembeli perorangan memakai nama usahanya
 * sendiri sebagai nama perusahaan, jadi itu data pribadi.
 *
 * Yang TETAP: identitas penjualan (lms_transaction_id, order_id, midtrans_transaction_id, nominal, kode produk, periode akses,
 * voucher) di payload, dan seluruh kolom lain baris (order_id, gross_amount, receipt_number, payload_sha256, ...).
 * payload_sha256 dipertahankan sebagai bukti byte yang dulu dikirim; sesudah prune ia tidak lagi sama dengan hash payload_json
 * tersimpan, dan itu sah karena pii_purged_at menjelaskannya dan baris final tidak pernah lagi diperiksa ulang sebelum kirim (hanya
 * baris menunggu). Risikonya dicatat di dokumen (bukti isi yang dikirim tidak dapat lagi dicocokkan byte demi byte dengan payload
 * tersimpan); tidak diubah.
 *
 * Umur: terkirim dari sent_at, ditutup dari ditutup_at (cadangan updated_at bila kosong). Baris menunggu, gagal, perlu_ditinjau, dan
 * entri 'review' TIDAK pernah disentuh (belum final: finance masih membutuhkan datanya). Baris yang sudah dibersihkan final: tidak
 * ada tindakan admin yang berlaku (FmsOutboxTransitions menolak 'sudah_dibersihkan').
 *
 * Idempoten (pii_purged_at terisi = lewati), dibatasi --limit per eksekusi supaya cron cPanel tidak berjalan lama, bongkahan
 * (chunkById), satu transaksi DB per baris dengan kunci baris dan pemeriksaan ulang syarat. JSON ditulis ulang dengan bendera yang
 * SAMA dengan pembangun payload (SalePayloadBuilder::encode). TIDAK memakai jaringan dan tidak bergantung pada FMS_SYNC_ENABLED
 * (retensi bukan pengiriman).
 */
class FmsOutboxPruner
{
    public const DEFAULT_LIMIT = 1000;

    public const DEFAULT_CHUNK = 200;

    /**
     * L-7b (tinjauan R4): umur terbesar yang dihitung (hari, 100 tahun). Umur yang lebih besar dipotong ke sini SEBELUM batas dihitung:
     * tanpa ini nilai yang meluap (mis. PHP_INT_MAX) membuat batas umur melompat ke masa depan dan membersihkan SEMUA baris final.
     * Pembaca pengaturan (FmsConfig::retentionDays()) sudah memakai batas yang jauh lebih ketat; ini sabuk pengaman kedua.
     */
    public const MAX_DAYS = 36500;

    /**
     * Bidang pribadi pembeli di payload: [induk, kunci]. SATU-SATUNYA daftar bidang yang dikosongkan. company.name ikut sejak L-7b
     * (keputusan pemilik 22 Des 2026, U-12).
     */
    public const PII_PATHS = [
        ['buyer', 'name'],
        ['buyer', 'email'],
        ['company', 'name'],
        ['company', 'npwp'],
    ];

    /**
     * @param  int  $days  umur (hari) di atas mana baris dibersihkan (>= 1; di atas MAX_DAYS dipotong ke MAX_DAYS)
     * @param  bool  $dryRun  hanya menghitung, tidak menulis dan tidak mengunci
     * @param  int  $limit  maksimal baris dibersihkan pada eksekusi ini
     * @param  int  $chunk  baris per bongkahan
     */
    public function run(int $days, bool $dryRun = false, int $limit = self::DEFAULT_LIMIT, int $chunk = self::DEFAULT_CHUNK): FmsPruneReport
    {
        $days = min(self::MAX_DAYS, max(1, $days));
        $limit = max(1, $limit);
        $cutoff = now()->subDays($days);
        $report = new FmsPruneReport($days, $limit, $dryRun, $cutoff);

        // Kolom pii_purged_at dan ditutup_at ada pada migrasi L-7: tanpa migrasi tidak ada yang bisa dibersihkan.
        if (! FmsOutboxSchema::hasL7()) {
            $report->schemaMissing = true;

            return $report;
        }

        $this->candidates($cutoff)->chunkById(max(1, $chunk), function (Collection $rows) use ($report, $cutoff, $dryRun, $limit) {
            foreach ($rows as $candidate) {
                if ($report->purged >= $limit) {
                    $report->limitReached = true;

                    return false;
                }

                $this->purgeRow((int) $candidate->getKey(), $cutoff, $dryRun, $report);
            }

            return true;
        });

        return $report;
    }

    /**
     * Baris final yang berumur di atas batas dan belum dibersihkan. Hanya kolom id yang dibaca di sini: payload dibaca per baris
     * (dengan kunci) saat dibersihkan, jadi bongkahan tidak memuat ratusan payload sekaligus.
     */
    private function candidates(CarbonInterface $cutoff): Builder
    {
        return FmsOutbox::query()
            ->select('id')
            ->where('kind', FmsOutbox::KIND_SALE)
            ->whereNull('pii_purged_at')
            ->whereNotNull('payload_json')
            ->where('payload_json', '<>', '')
            ->where(function ($query) use ($cutoff) {
                $query->where(fn ($sent) => $sent->where('status', FmsOutbox::STATUS_SENT)->whereRaw('COALESCE(sent_at, updated_at) < ?', [$cutoff]))
                    ->orWhere(fn ($closed) => $closed->where('status', FmsOutbox::STATUS_CLOSED)->whereRaw('COALESCE(ditutup_at, updated_at) < ?', [$cutoff]));
            });
    }

    /** Memenuhi syarat retensi SEKARANG? Dipakai ulang di dalam kunci baris (data bisa berubah sejak dipilih). Tanpa database. */
    public static function isDue(FmsOutbox $row, CarbonInterface $cutoff): bool
    {
        if (! $row->isSale() || $row->isPurged() || (string) $row->payload_json === '') {
            return false;
        }

        $base = match ($row->status) {
            FmsOutbox::STATUS_SENT => $row->sent_at ?? $row->updated_at,
            FmsOutbox::STATUS_CLOSED => $row->getAttribute('ditutup_at') ?? $row->updated_at,
            default => null,
        };

        return $base !== null && $base->lessThan($cutoff);
    }

    private function purgeRow(int $id, CarbonInterface $cutoff, bool $dryRun, FmsPruneReport $report): void
    {
        try {
            if ($dryRun) {
                // Hanya membaca: tanpa transaksi dan tanpa kunci.
                $this->consider(FmsOutbox::query()->whereKey($id)->first(), $cutoff, true, $report);

                return;
            }

            DB::transaction(function () use ($id, $cutoff, $report) {
                $this->consider(FmsOutbox::query()->whereKey($id)->lockForUpdate()->first(), $cutoff, false, $report);
            });
        } catch (\Throwable $e) {
            // Hanya id dan kelas galat: pesan galat database memuat SQL dengan payload (nama, email, NPWP pembeli).
            $report->errors++;
            Log::warning('fms.prune_failed', ['outbox_id' => $id, 'exception' => $e::class]);
        }
    }

    private function consider(?FmsOutbox $row, CarbonInterface $cutoff, bool $dryRun, FmsPruneReport $report): void
    {
        if ($row === null || ! self::isDue($row, $cutoff)) {
            $report->changedMeanwhile++;

            return;
        }

        $redacted = self::redact((string) $row->payload_json);

        if ($redacted === null) {
            // Bukan JSON yang terbaca: tidak bisa dikosongkan dengan aman. Dibiarkan dan dilaporkan (jangan ditandai: ia belum bersih).
            $report->unreadable++;

            return;
        }

        if (self::hasUnexpectedShape((string) $row->payload_json)) {
            // Tinjauan SEC-2: buyer atau company bukan objek (teks, angka, daftar): data pembeli bisa masih ada di tempat yang tidak
            // dikenal pembersih. Dibiarkan dan dilaporkan; menandainya "dibersihkan" menyembunyikan kebocoran retensi dan membuat baris final.
            $report->unexpectedShape++;

            return;
        }

        if (! $dryRun) {
            $row->forceFill(['payload_json' => $redacted['json'], 'pii_purged_at' => now()])->save();
        }

        $report->purged++;
        $report->fieldsBlanked += $redacted['fields'];
        $report->byStatus[$row->status] = ($report->byStatus[$row->status] ?? 0) + 1;
    }

    /**
     * Payload JSON yang bagian pembeli atau perusahaannya berbentuk TAK TERDUGA: `buyer` atau `company` ada tetapi bukan objek (teks,
     * angka, atau daftar berisi nilai). Pembangun payload selalu menulis objek (company boleh null), jadi bentuk lain berarti payload
     * yang tidak dikenal pembersih. Tanpa bagian itu sama sekali, atau objek (boleh kosong), atau null: bentuk yang sah. Bukan JSON
     * bukan urusan di sini (redact() mengembalikan null untuknya).
     */
    public static function hasUnexpectedShape(string $json): bool
    {
        try {
            $payload = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return false;
        }

        if (! is_array($payload)) {
            return false;
        }

        foreach (['buyer', 'company'] as $part) {
            if (! array_key_exists($part, $payload) || $payload[$part] === null) {
                continue;
            }

            if (! is_array($payload[$part]) || ($payload[$part] !== [] && array_is_list($payload[$part]))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Kosongkan bidang pribadi pada satu payload JSON. Hanya bidang yang ADA dan berisi yang diubah (menjadi null); bidang lain dan
     * urutan kunci tidak berubah. Tanpa bidang berisi, JSON dikembalikan apa adanya (byte yang sama).
     *
     * @return array{json: string, fields: int}|null null bila payload bukan JSON objek/daftar yang terbaca atau hasilnya tidak lolos
     *                                               pemeriksaan ulang (baris dibiarkan)
     */
    public static function redact(string $json): ?array
    {
        try {
            $payload = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        if (! is_array($payload)) {
            return null;
        }

        $fields = 0;

        foreach (self::PII_PATHS as [$parent, $key]) {
            if (is_array($payload[$parent] ?? null) && array_key_exists($key, $payload[$parent]) && $payload[$parent][$key] !== null) {
                $payload[$parent][$key] = null;
                $fields++;
            }
        }

        if ($fields === 0) {
            return ['json' => $json, 'fields' => 0];
        }

        try {
            $written = SalePayloadBuilder::encode($payload);
            $reread = json_decode($written, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        // Sabuk pengaman: hasil tulis ulang harus persis struktur yang dimaksud (hanya bidang pribadi yang berbeda).
        return $reread === $payload ? ['json' => $written, 'fields' => $fields] : null;
    }
}
