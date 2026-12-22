<?php

namespace App\Services\Fms;

use App\Mail\FmsReviewSummaryMail;
use App\Models\FmsOutbox;
use App\Support\FmsConfig;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * L-7 (butir e): email ringkasan ke alamat finance bila ada baris outbox perlu_ditinjau yang BARU. Saluran belum dikonfirmasi
 * (pertanyaan 0-B belum terjawab), jadi bawaannya paling konservatif: alamat dari FMS_REVIEW_NOTIFY_EMAIL, KOSONG = MATI (tidak ada
 * email, tidak ada penanda yang ditulis).
 *
 * Dijalankan HANYA oleh perintah terjadwal fms:notify-review (cron tersendiri tiap jam), tidak pernah dari observer atau dari
 * dalam transaksi database pelunasan: pelunasan tidak boleh menunggu SMTP dan tidak boleh gagal karena email. Tidak memakai Http
 * dan tidak membaca kredensial FMS, jadi tidak ada permintaan ke FMS; tidak bergantung pada FMS_SYNC_ENABLED (yang dilaporkan
 * adalah keadaan antrean internal, yang terisi walau pengiriman mati).
 *
 * "Baru" = status perlu_ditinjau dan finance_notified_at kosong (termasuk entri tinjauan internal kind=review). Penanda dikosongkan
 * oleh hold() (baris ditahan lagi) dan oleh tindakan admin Lepas, Coba lagi, dan Kirim ulang (baris keluar dari perlu_ditinjau),
 * sehingga baris yang ditahan lagi diberi tahu lagi.
 *
 * Aman dijalankan tumpang tindih: baris diklaim dengan UPDATE bersyarat (status dan penanda kosong) memakai satu cap waktu per
 * eksekusi, jadi satu baris masuk paling banyak ke satu email. Bila pengiriman email gagal, klaim dilepas (berdasarkan cap yang
 * sama) dan baris dicoba lagi pada eksekusi berikutnya; kegagalan itu tidak pernah naik ke pemanggil (hanya kelas galat yang
 * dicatat, tanpa pesan galat yang dapat memuat alamat).
 *
 * Anti-banjir: paling sering satu email per FMS_REVIEW_NOTIFY_INTERVAL menit (bawaan 60), dihitung dari penanda terbaru di tabel.
 * Baris baru yang datang dalam jeda tetap "baru" dan masuk email berikutnya. Jeda dikurangi toleransi GRACE_SECONDS supaya cron
 * tiap jam yang bergeser beberapa detik tidak melewatkan satu putaran penuh.
 *
 * Isi email hanya hitungan per alasan dan target, tanggal baris tertua, dan tautan ke halaman admin: tidak ada kode transaksi,
 * order_id, nominal, catatan, nama, email, atau NPWP pembeli.
 */
class FmsReviewNotifier
{
    /** Baris maksimal yang diklaim per eksekusi; sisanya masuk email berikutnya (sesudah jeda). */
    public const MAX_PER_RUN = 5000;

    public const CHUNK = 500;

    /** Toleransi (detik) pada jeda anti-banjir untuk cron per jam yang tidak persis tepat waktu. */
    public const GRACE_SECONDS = 90;

    public function run(bool $dryRun = false, int $chunk = self::CHUNK, int $max = self::MAX_PER_RUN): FmsNotifyReport
    {
        $chunk = max(1, $chunk);
        $max = max(1, $max);
        $report = new FmsNotifyReport($dryRun);

        // Kolom finance_notified_at ada pada migrasi L-7: tanpa migrasi tidak ada penanda untuk ditulis.
        if (! FmsOutboxSchema::hasL7()) {
            $report->schemaMissing = true;

            return $report;
        }

        $recipient = FmsConfig::reviewNotifyEmail();

        if ($recipient === null) {
            $report->disabled = true;

            return $report;
        }

        $report->pending = $this->fresh()->count();

        if ($report->pending === 0) {
            return $report;
        }

        $until = $this->deferredUntil();

        if ($until !== null) {
            $report->deferred = true;
            $report->deferredUntil = $until;

            return $report;
        }

        if ($dryRun) {
            $this->summarize($this->fresh(), $report);

            return $report;
        }

        // Cap waktu SATU eksekusi: pengenal klaim ini (dilepas lagi berdasarkan cap yang sama bila email gagal).
        $stamp = now()->format('Y-m-d H:i:s');
        $report->notified = $this->claim($stamp, $chunk, $max);
        $report->limitReached = $report->notified >= $max && $this->fresh()->exists();

        if ($report->notified === 0) {
            // Proses lain sudah mengambil semuanya (atau baris berpindah status sejak dihitung): tidak ada yang dikirim.
            return $report;
        }

        $this->summarize($this->claimed($stamp), $report);

        try {
            Mail::to($recipient)->send(new FmsReviewSummaryMail(
                byReason: $report->byReason,
                byTarget: $report->byTarget,
                internalReviews: $report->internalReviews,
                total: array_sum($report->byReason) + $report->internalReviews,
                oldest: $report->oldest,
                url: route('admin.fms-outbox.index'),
            ));
            $report->mailSent = true;
        } catch (\Throwable $e) {
            // Hanya kelas galat: pesan galat transport dapat memuat alamat penerima atau host SMTP.
            $report->mailFailed = true;
            Log::warning('fms.notify_failed', ['exception' => $e::class]);
            $this->release($stamp, $report);
        }

        return $report;
    }

    /** Baris perlu_ditinjau yang belum diberi tahu (penjualan dan entri tinjauan internal). */
    private function fresh(): Builder
    {
        return FmsOutbox::query()
            ->where('status', FmsOutbox::STATUS_NEEDS_REVIEW)
            ->whereNull('finance_notified_at');
    }

    /** Baris yang diklaim eksekusi dengan cap ini dan masih perlu_ditinjau. */
    private function claimed(string $stamp): Builder
    {
        return FmsOutbox::query()
            ->where('status', FmsOutbox::STATUS_NEEDS_REVIEW)
            ->where('finance_notified_at', $stamp);
    }

    /** Akhir jeda anti-banjir bila email terakhir masih terlalu baru, selain itu null. */
    private function deferredUntil(): ?CarbonInterface
    {
        $last = FmsOutbox::query()->max('finance_notified_at');

        if ($last === null || $last === '') {
            return null;
        }

        $until = Carbon::parse((string) $last)
            ->addMinutes(FmsConfig::reviewNotifyIntervalMinutes())
            ->subSeconds(self::GRACE_SECONDS);

        return $until->greaterThan(now()) ? $until : null;
    }

    /**
     * Klaim atomik: tiap bongkahan diberi cap lewat UPDATE bersyarat (status dan penanda masih kosong). Memakai query builder
     * polos supaya updated_at baris TIDAK ikut berubah (penanda ini metadata, bukan perubahan isi baris).
     */
    private function claim(string $stamp, int $chunk, int $max): int
    {
        $claimed = 0;
        // Pagar putaran: tiap putaran tanpa hasil berarti baris berpindah ke proses lain, dan pemilihan berikutnya tidak memuatnya.
        $rounds = (int) ceil($max / $chunk) + 5;

        while ($claimed < $max && $rounds-- > 0) {
            $ids = $this->fresh()->orderBy('id')->limit(min($chunk, $max - $claimed))->pluck('id');

            if ($ids->isEmpty()) {
                break;
            }

            $claimed += DB::table('fms_outbox')
                ->whereIn('id', $ids->all())
                ->where('status', FmsOutbox::STATUS_NEEDS_REVIEW)
                ->whereNull('finance_notified_at')
                ->update(['finance_notified_at' => $stamp]);
        }

        return $claimed;
    }

    /** Lepas klaim eksekusi ini (email gagal): baris kembali "baru" dan dicoba lagi pada eksekusi berikutnya. */
    private function release(string $stamp, FmsNotifyReport $report): void
    {
        try {
            DB::table('fms_outbox')->where('finance_notified_at', $stamp)->update(['finance_notified_at' => null]);
        } catch (\Throwable $e) {
            // Galat ganda (email lalu database): tidak ada yang bisa dilakukan di sini selain melaporkannya dengan jelas.
            $report->releaseFailed = true;
            Log::error('fms.notify_release_failed', ['exception' => $e::class]);
        }
    }

    /** Hitungan per alasan (penjualan) dan per target, jumlah entri tinjauan internal, dan baris tertua. Tanpa data pembeli. */
    private function summarize(Builder $rows, FmsNotifyReport $report): void
    {
        $groups = $rows
            ->select(['kind', 'target', 'alasan_kode'])
            ->selectRaw('COUNT(*) AS total, MIN(created_at) AS oldest')
            ->groupBy('kind', 'target', 'alasan_kode')
            ->get();

        $oldest = null;

        foreach ($groups as $group) {
            $count = (int) $group->getAttribute('total');

            if ($group->kind === FmsOutbox::KIND_REVIEW) {
                $report->internalReviews += $count;
            } else {
                $reason = (string) ($group->alasan_kode ?: 'TANPA_ALASAN');
                $report->byReason[$reason] = ($report->byReason[$reason] ?? 0) + $count;
                $report->byTarget[(string) $group->target] = ($report->byTarget[(string) $group->target] ?? 0) + $count;
            }

            $created = $group->getAttribute('oldest');

            if ($created !== null && ($oldest === null || (string) $created < $oldest)) {
                $oldest = (string) $created;
            }
        }

        ksort($report->byReason);
        ksort($report->byTarget);
        $report->oldest = $oldest === null ? null : Carbon::parse($oldest);
    }
}
