<?php

namespace App\Services\Fms;

use App\Models\Transaction;
use App\Support\FmsConfig;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * L-7 (butir d): backfill outbox. Membuat baris 'sale' untuk transaksi yang SUDAH lunas pada atau sesudah tanggal mulai tetapi belum
 * punya baris (observer belum terpasang saat itu). Dijalankan sekali setelah L-1 live dan SEBELUM pengiriman dinyalakan (kontrak
 * final bagian 5 L-1h dan bagian 7).
 *
 * Tidak ada logika baru di sini; semuanya dari bagian yang sama dengan observer:
 *  - kandidat   : FmsOutboxWriter::inScope() (aturan cakupan satu tempat) dan FmsOutboxWriter::missingTargets();
 *  - isi/alasan : FmsOutboxWriter::planSale() (pembangun payload, alasan keadaan, status awal); mode lapor HANYA memakai ini;
 *  - penulisan  : FmsOutboxWriter::recordBackfill() (penyisipan idempoten createOnce, kunci unik transaksi-target-dedupe) dengan
 *                 PostPurchasePeriodResolver sebagai sumber periode (keadaan SESUDAH akses diberikan, dua cabang kontrak bagian 7).
 *
 * Idempoten: transaksi yang sudah punya baris untuk semua target dilewati dan tidak diubah, jadi eksekusi kedua membuat nol baris.
 * Bongkahan (chunkById) dan satu transaksi DB per transaksi LMS: galat database pada satu transaksi dicatat dan dilewati, sisanya
 * tetap diproses (perintah menutup dengan status gagal bila ada galat). TIDAK memakai jaringan dan tidak membaca kredensial FMS.
 */
class FmsOutboxBackfill
{
    public const DEFAULT_CHUNK = 200;

    public const MAX_CHUNK = 1000;

    public function __construct(private FmsOutboxWriter $writer, private PostPurchasePeriodResolver $periods) {}

    /**
     * @param  bool  $apply  true = tulis baris; false = lapor saja (tidak ada penulisan)
     * @param  CarbonInterface|null  $from  --from: hanya dapat MEMAJUKAN batas FMS_SYNC_START_AT
     * @param  int  $chunk  jumlah transaksi per bongkahan (1 sampai 1000)
     */
    public function run(bool $apply, ?CarbonInterface $from = null, int $chunk = self::DEFAULT_CHUNK): FmsBackfillReport
    {
        $report = new FmsBackfillReport;
        $report->apply = $apply;
        $report->syncEnabled = FmsConfig::syncEnabled();

        // Kolom penanda dan tabel riwayat L-7 dipakai penulis backfill (catatan_backfill): tanpa migrasi tidak ada yang ditulis.
        if (! FmsOutboxSchema::hasL7()) {
            $report->schemaMissing = true;

            return $report;
        }

        $report->targets = FmsConfig::targets();

        if ($report->targets === []) {
            $report->noTargets = true;

            return $report;
        }

        $start = FmsConfig::startAt();

        if ($from !== null && $from->greaterThan($start)) {
            $start = $from;
        }

        $report->effectiveFrom = $start;
        $chunk = max(1, min(self::MAX_CHUNK, $chunk));

        $this->window($start)
            ->with(['user', 'course', 'bundle', 'promoCode'])
            ->chunkById($chunk, function (Collection $transactions) use ($report, $apply, $from) {
                foreach ($transactions as $transaction) {
                    $this->handle($transaction, $report, $apply, $from);
                }
            });

        return $report;
    }

    /**
     * Prasaring SQL yang LONGGAR (tidak boleh membuang kandidat sah): lunas, nominal bulat >= 1, dan lunas pada/sesudah batas.
     * paidMoment() memakai paid_at; bila kosong, settlement_time pada raw_response atau updated_at, sehingga untuk paid_at kosong
     * dipakai updated_at dengan kelonggaran satu hari. Penyaringan yang PASTI (inScope, paidMoment) dilakukan di PHP.
     *
     * @return Builder<Transaction>
     */
    private function window(CarbonInterface $start): Builder
    {
        $boundary = $start->copy()->setTimezone((string) config('app.timezone'));
        $slack = $boundary->copy()->subDay();

        return Transaction::query()
            ->whereIn('status', Transaction::PAID_STATUSES)
            ->where('amount', '>=', 1)
            ->where(function (Builder $query) use ($boundary, $slack) {
                $query->where('paid_at', '>=', $boundary)
                    ->orWhere(fn (Builder $inner) => $inner->whereNull('paid_at')->where('updated_at', '>=', $slack));
            });
    }

    private function handle(Transaction $transaction, FmsBackfillReport $report, bool $apply, ?CarbonInterface $from): void
    {
        $report->examined++;

        try {
            if (! FmsOutboxWriter::inScope($transaction, $from)) {
                $report->outOfScope++;

                return;
            }

            $missing = $this->writer->missingTargets($transaction);

            if ($missing === []) {
                $report->alreadyHaveRows++;

                return;
            }

            $report->candidates++;

            // Rencana yang SAMA dengan yang ditulis recordBackfill (mode lapor hanya sampai di sini).
            $plan = $this->writer->planSale($transaction, $this->periods);
            $rows = count($missing);

            if ($apply) {
                $created = DB::transaction(fn () => $this->writer->recordBackfill($transaction, $this->periods));
                $report->createdMeanwhile += max(0, $rows - $created);
                $rows = $created;
            }

            $this->tally($report, $plan, $rows);
        } catch (\Throwable $e) {
            // Hanya kelas galat: pesan galat database memuat SQL dengan payload beku (nama, email, NPWP pembeli). Transaksi ini
            // dilewati (DB::transaction sudah membatalkan penulisannya); transaksi lain tetap diproses.
            $report->errors++;
            Log::warning('fms.backfill_failed', ['transaction_id' => $transaction->getKey(), 'exception' => $e::class]);
        }
    }

    private function tally(FmsBackfillReport $report, SalePlan $plan, int $rows): void
    {
        $report->rows += $rows;

        if ($plan->result->payload === null) {
            $report->periodNone++;
        } elseif ($plan->result->usedFallbackPeriod) {
            $report->periodFallback++;
        } else {
            $report->periodFromEnrollment++;
        }

        if ($rows <= 0) {
            return;
        }

        $reason = $plan->reasonCode ?? '-';
        $report->byStatus[$plan->status] = ($report->byStatus[$plan->status] ?? 0) + $rows;
        $report->byReason[$reason] = ($report->byReason[$reason] ?? 0) + $rows;
    }
}
