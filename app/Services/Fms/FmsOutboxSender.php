<?php

namespace App\Services\Fms;

use App\Models\FmsOutbox;
use App\Support\FmsConfig;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * L-2: pengirim outbox penjualan ke FMS. Dijalankan perintah `fms:send-outbox` lewat cron (tiap menit), TIDAK PERNAH dari jalur
 * checkout atau pelunasan: pembayaran tidak menyentuh jaringan FMS dan tidak terhambat bila FMS mati.
 *
 * Aturan (kontrak bagian 3 dan 5):
 *  - tidak ada permintaan keluar sama sekali bila saklar FMS_SYNC_ENABLED mati, target bukan target kirim (FMS_SYNC_SEND_TARGETS),
 *    atau kredensial target belum lengkap;
 *  - hanya baris 'sale' berstatus menunggu yang sudah jatuh tempo; entri 'review' dan baris perlu_ditinjau/gagal/terkirim tidak pernah dikirim;
 *  - KLAIM: tiap baris diklaim dengan SELECT ... FOR UPDATE + locked_until dalam transaksi pendek, jadi dua eksekusi yang tumpang tindih
 *    tidak mengirim baris yang sama;
 *  - pemeriksaan ulang sebelum kirim (FmsOutboxWriter::recheckBeforeSend): baris yang kini bertanda tinjauan dipindah ke perlu_ditinjau;
 *  - payload_json beku dikirim apa adanya; tiap percobaan memakai nonce dan tanda tangan baru (FmsClient);
 *  - hasil: 200/201 dengan nomor kwitansi terkirim (tanpa nomor yang terbaca: perlu_ditinjau FMS_NO_RECEIPT); 422 perlu_ditinjau tanpa
 *    retry; 400/401/403 gagal (kecuali 401 TIMESTAMP_SKEW / NONCE_REPLAYED: retry); 409/429/5xx/timeout/koneksi gagal retry dengan
 *    jadwal FmsRetryPolicy (Retry-After dihormati);
 *  - pemutus per target DALAM SATU eksekusi: 401/403 (kredensial salah) atau 3 gangguan beruntun menghentikan sisa baris target itu
 *    pada eksekusi itu saja. Baris yang sudah 'gagal' tidak diambil lagi, jadi kredensial salah yang dibiarkan menghanguskan satu baris
 *    per eksekusi (per menit bila cron tiap menit): periksa dengan --dry-run dan satu penjualan percobaan sebelum menyalakan saklar.
 */
class FmsOutboxSender
{
    /** Berapa gangguan beruntun (timeout, koneksi gagal, 5xx, 429) sebelum sisa baris target itu ditunda ke eksekusi berikutnya. */
    public const CIRCUIT_THRESHOLD = 3;

    /** Tambahan masa klaim di atas batas waktu permintaan (detik): klaim yang ditinggalkan proses mati lepas sendiri sesudahnya. */
    private const LEASE_MARGIN = 60;

    public function __construct(private FmsOutboxWriter $writer) {}

    /**
     * @param  int|null  $limit  jumlah baris maksimal pada eksekusi ini (bawaan FMS_SEND_BATCH)
     * @param  list<string>  $onlyTargets  batasi ke target ini (kosong = semua target kirim)
     * @param  bool  $dryRun  hanya menghitung: tidak ada permintaan, tidak ada perubahan baris
     */
    public function run(?int $limit = null, array $onlyTargets = [], bool $dryRun = false): FmsSendReport
    {
        $limit = max(1, $limit ?? FmsConfig::batchSize());
        $report = new FmsSendReport;
        $report->disabled = ! FmsConfig::syncEnabled();

        if (! FmsOutboxWriter::tableExists()) {
            $report->tableMissing = true;

            return $report;
        }

        $targets = FmsConfig::sendTargets();

        if ($onlyTargets !== []) {
            $report->ignoredTargets = array_values(array_diff($onlyTargets, $targets));
            $targets = array_values(array_intersect($targets, $onlyTargets));
        }

        $clients = [];

        foreach ($targets as $target) {
            $problem = FmsClient::problem($target);

            if ($problem !== null) {
                $report->unusable[$target] = $problem;

                continue;
            }

            $client = FmsClient::forTarget($target);

            if ($client !== null) {
                $clients[$target] = $client;
                $report->targets[] = $target;
            }
        }

        if ($dryRun) {
            return $this->dryRun($report, $limit);
        }

        if ($report->disabled || $clients === []) {
            return $report;
        }

        /** @var array<string, int> $streak gangguan beruntun per target */
        $streak = [];

        foreach ($this->dueRows($report->targets, $limit) as $candidate) {
            $target = (string) $candidate->target;

            if (isset($report->halted[$target])) {
                $report->deferred++;

                continue;
            }

            try {
                $this->process((int) $candidate->id, $clients[$target], $report, $streak);
            } catch (\Throwable $e) {
                // Hanya id dan kelas galat. Klaim baris lepas sendiri sesudah masa klaim; FMS idempoten bila terlanjur menerima.
                $report->errors++;
                Log::warning('fms.send_row_error', ['outbox_id' => $candidate->id, 'exception' => $e::class]);
            }
        }

        return $report;
    }

    // ------------------------------------------------------------------------------------------------------------- dry-run

    private function dryRun(FmsSendReport $report, int $limit): FmsSendReport
    {
        $report->pendingByTarget = FmsOutbox::sales()->withStatus(FmsOutbox::STATUS_PENDING)
            ->selectRaw('target, count(*) as total')->groupBy('target')->orderBy('target')
            ->pluck('total', 'target')->map(fn ($total) => (int) $total)->all();

        if ($report->disabled || $report->targets === []) {
            return $report;
        }

        foreach ($this->dueRows($report->targets, $limit) as $candidate) {
            $row = FmsOutbox::find($candidate->id);

            if ($row === null) {
                continue;
            }

            $this->writer->reasonsBeforeSend($row) === [] ? $report->wouldSend++ : $report->wouldHold++;
        }

        return $report;
    }

    // ----------------------------------------------------------------------------------------------------------- pemrosesan

    /**
     * Baris 'sale' menunggu yang sudah jatuh tempo, belum diklaim, pada target yang dikirimi; yang paling lama dulu.
     *
     * @param  list<string>  $targets
     * @return \Illuminate\Support\Collection<int, FmsOutbox>
     */
    private function dueRows(array $targets, int $limit)
    {
        $now = now();

        return FmsOutbox::sales()
            ->withStatus(FmsOutbox::STATUS_PENDING)
            ->whereIn('target', $targets)
            ->where(fn ($query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', $now))
            ->where(fn ($query) => $query->whereNull('locked_until')->orWhere('locked_until', '<', $now))
            ->orderBy('id')
            ->limit($limit)
            ->get(['id', 'target']);
    }

    /** @param  array<string, int>  $streak */
    private function process(int $id, FmsClient $client, FmsSendReport $report, array &$streak): void
    {
        $row = $this->claim($id);

        if ($row === null) {
            $report->skippedLocked++;

            return;
        }

        // Pemeriksaan ulang SEBELUM kirim: bertanda tinjauan (D3), pembayaran ganda, manual, di atas batas, payload rusak.
        if (! $this->writer->recheckBeforeSend($row)) {
            $report->held++;

            return;
        }

        // Percobaan dicatat SEBELUM permintaan: proses yang mati di tengah jalan tetap meninggalkan jejak percobaan.
        FmsOutbox::whereKey($row->id)->update(['attempts' => DB::raw('attempts + 1'), 'last_attempt_at' => now()]);
        $row->attempts = (int) $row->attempts + 1;

        $result = $client->send($row);
        $this->record($row, $result, $report);

        $target = (string) $row->target;

        if ($result->isAuthProblem()) {
            $report->halted[$target] = 'kredensial ditolak FMS (HTTP '.$result->httpStatus.'): sisa baris target ini tidak dikirim pada eksekusi ini';
        }

        $streak[$target] = $result->isTransportProblem() ? ($streak[$target] ?? 0) + 1 : 0;

        if ($streak[$target] >= self::CIRCUIT_THRESHOLD) {
            $report->halted[$target] = 'gangguan beruntun ('.$streak[$target].' kali): sisa baris target ini ditunda ke eksekusi berikutnya';
        }
    }

    /**
     * Klaim satu baris: dalam transaksi pendek baris dikunci (SELECT ... FOR UPDATE), diperiksa masih menunggu, sudah jatuh tempo,
     * dan tidak sedang diklaim eksekusi lain, lalu locked_until diisi. Eksekusi yang tumpang tindih menunggu kunci baris itu,
     * membaca locked_until yang baru, dan kalah (null). Tidak bergantung pada jumlah baris terdampak UPDATE, yang berbeda
     * antar konfigurasi MySQL/MariaDB.
     */
    private function claim(int $id): ?FmsOutbox
    {
        return DB::transaction(function () use ($id) {
            $now = now();
            $row = FmsOutbox::sales()->whereKey($id)->lockForUpdate()->first();

            if ($row === null
                || $row->status !== FmsOutbox::STATUS_PENDING
                || ($row->next_attempt_at !== null && $row->next_attempt_at->greaterThan($now))
                || ($row->locked_until !== null && $row->locked_until->greaterThanOrEqualTo($now))) {
                return null;
            }

            $row->forceFill(['locked_until' => $now->copy()->addSeconds(FmsConfig::httpTimeout() + self::LEASE_MARGIN)])->save();

            return $row;
        });
    }

    /** Simpan hasil percobaan. Hasil gagal/retry/tolak tidak menimpa baris yang sementara itu ditahan pemeriksaan lain. */
    private function record(FmsOutbox $row, FmsSendResult $result, FmsSendReport $report): void
    {
        $released = ['locked_until' => null, 'last_http_status' => $result->httpStatus];

        if ($result->isSent()) {
            // Terkirim berlaku walau baris sempat ditahan (D3 menandai transaksi selagi permintaan berjalan) atau ditutup admin
            // (hold() melepas klaim, jadi baris yang sedang dikirim bisa ditutup sebelum jawaban tiba): FMS sudah memegang kwitansinya,
            // dan kwitansi yang ada tanpa baris terkirim di LMS tidak akan terlihat siapa pun.
            $current = FmsOutbox::find($row->id);
            $held = $current !== null && $current->status === FmsOutbox::STATUS_NEEDS_REVIEW;
            $closed = $current !== null && $current->status === FmsOutbox::STATUS_CLOSED;

            $values = $released + [
                'status' => FmsOutbox::STATUS_SENT,
                'sent_at' => now(),
                'receipt_number' => $result->receiptNumber,
                'next_attempt_at' => null,
                'last_reason' => null,
                'last_error' => null,
                'alasan_catatan' => match (true) {
                    $held => Str::limit('Terkirim ke FMS bersamaan dengan penandaan tinjauan; lihat entri tinjauan terkait. '.$current->alasan_catatan, 1000, ''),
                    $closed => Str::limit('Terkirim ke FMS selagi baris ditutup admin; kwitansi tercatat. '.$current->alasan_catatan, 1000, ''),
                    default => null,
                },
                'alasan_kode' => ($held || $closed) ? $current->alasan_kode : null,
            ];

            // L-7 (butir c): tanda D3 yang jatuh selagi permintaan berjalan juga dicatat sebagai "ditandai sesudah kirim". Tiap kolom
            // hanya bila ada (kode terpasang sebelum migrasi L-7, atau migrasi kolom yang terhenti di tengah: tinjauan RV-D3-1).
            if ($held) {
                $columns = $current->getAttributes();

                if (array_key_exists('ditandai_setelah_kirim_at', $columns)) {
                    $values['ditandai_setelah_kirim_at'] = now();
                }

                if (array_key_exists('ditandai_setelah_kirim_catatan', $columns)) {
                    $values['ditandai_setelah_kirim_catatan'] = Str::limit((string) $current->alasan_catatan, 1000, '');
                }
            }

            FmsOutbox::whereKey($row->id)
                ->whereIn('status', [FmsOutbox::STATUS_PENDING, FmsOutbox::STATUS_NEEDS_REVIEW, FmsOutbox::STATUS_FAILED, FmsOutbox::STATUS_CLOSED])
                ->update($values);

            $result->replay ? $report->replayed++ : $report->sent++;
            Log::info('fms.sent', ['outbox_id' => $row->id, 'target' => $row->target, 'http' => $result->httpStatus]);

            return;
        }

        $values = $released + ['last_reason' => $result->reason, 'last_error' => $result->error];

        if ($result->isRetry()) {
            $delay = FmsRetryPolicy::delaySeconds((int) $row->attempts, $result->retryAfter);
            $values += ['next_attempt_at' => now()->addSeconds($delay)];
            $report->retry++;
        } elseif ($result->isUnconfirmed()) {
            // FMS menjawab 200/201 tanpa nomor kwitansi yang terbaca: bukan 'terkirim' (tidak ada nomor untuk dicocokkan finance)
            // dan tidak diulang (jawaban idempoten yang sama). Terlihat di halaman admin sebagai perlu_ditinjau.
            $values += [
                'status' => FmsOutbox::STATUS_NEEDS_REVIEW,
                'alasan_kode' => FmsOutbox::REASON_FMS_NO_RECEIPT,
                'alasan_catatan' => 'FMS menjawab HTTP '.$result->httpStatus.' tetapi nomor kwitansi tidak terbaca di respons. Penjualan kemungkinan sudah tercatat di FMS; cocokkan dengan Admin FMS. Tidak dikirim ulang.',
                'next_attempt_at' => null,
            ];
            $report->unconfirmed++;
        } elseif ($result->kind === FmsSendResult::REJECTED) {
            if ($result->httpStatus === 409 && $result->reason === FmsOutbox::REASON_FMS_CONFLICT) {
                // L-7 (tinjauan F1): kwitansi untuk transaksi ini sudah ada di FMS dengan isi berbeda. Alasan 422 lama (basi) diganti.
                $values += [
                    'status' => FmsOutbox::STATUS_NEEDS_REVIEW,
                    'alasan_kode' => FmsOutbox::REASON_FMS_CONFLICT,
                    'alasan_catatan' => 'FMS menjawab 409 '.FmsOutbox::REASON_FMS_CONFLICT.': kwitansi untuk transaksi ini sudah ada di FMS dengan isi berbeda. Tidak dikirim ulang; cocokkan di Admin FMS, lalu Tutup tanpa kwitansi.',
                    'next_attempt_at' => null,
                ];
                $report->rejected++;
            } else {
                $code = in_array($result->reason, FmsOutbox::FMS_REASONS, true) ? $result->reason : FmsOutbox::REASON_FMS_REJECTED;
                $values += [
                    'status' => FmsOutbox::STATUS_NEEDS_REVIEW,
                    'alasan_kode' => $code,
                    'alasan_catatan' => 'Ditolak FMS (HTTP 422'.($result->reason !== null ? ', '.$result->reason : '').'). Tidak dikirim ulang; diselesaikan admin dan finance.',
                    'next_attempt_at' => null,
                ];
                $report->rejected++;
            }
        } else {
            $values += [
                'status' => FmsOutbox::STATUS_FAILED,
                'alasan_catatan' => 'FMS menolak permintaan (HTTP '.$result->httpStatus.($result->reason !== null ? ', '.$result->reason : '').'). Berhenti sampai diperbaiki: periksa URL, Key ID, dan rahasia target di .env.',
                'next_attempt_at' => null,
            ];
            $report->failed++;
        }

        FmsOutbox::whereKey($row->id)->where('status', FmsOutbox::STATUS_PENDING)->update($values);

        if (! $result->isRetry()) {
            // Hanya id, target, status HTTP, dan reason yang sudah disaring (tanpa isi respons, rahasia, atau data pembeli).
            Log::warning('fms.send_not_accepted', ['outbox_id' => $row->id, 'target' => $row->target, 'http' => $result->httpStatus, 'reason' => $result->reason]);
        }
    }
}
