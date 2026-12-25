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
 *    pada eksekusi itu;
 *  - L-7b (L7-1): 401 AUTH_FAILED dan 403 juga MENAHAN target lintas eksekusi (FmsTargetHold). Baris pertama yang ditolak tetap 'gagal'
 *    (kontrak bagian 3) dan menyimpan sidik jari konfigurasi target (sidik_kredensial); selama ada baris 'gagal' bersidik sama dengan
 *    konfigurasi sekarang, target itu tidak dikirimi apa pun dan barisnya tetap 'menunggu' (bukan lagi satu baris hangus per menit).
 *    Lepas sendiri bila URL, Key ID, atau rahasia berubah, atau lewat "Coba lagi" pada baris penanda. 401 TIMESTAMP_SKEW dan
 *    NONCE_REPLAYED bukan kredensial salah dan tetap dicoba lagi. Tanpa kolom sidik_kredensial (migrasi L-7b belum jalan) perilakunya
 *    persis seperti sebelum L-7b.
 *  - L-7b, tindak lanjut tinjauan: (1) penanda BASI (kredensial sudah berubah sejak ditolak) dikembalikan ke antrean oleh pengirim
 *    sendiri, jadi penjualan yang menjadi penanda tidak tertinggal 'gagal' diam-diam sesudah perbaikan (RT-KEP-2); (2) probe OPSIONAL
 *    (FMS_HOLD_PROBE_MINUTES, bawaan mati): target yang ditahan lebih dari N menit dicoba ulang dengan SATU permintaan, hanya ke baris
 *    penanda; diterima = penahanan lepas, ditolak lagi = tetap ditahan dan tidak ada baris lain yang hangus (R1).
 *  - L-7c (U-38 = YA): URL target yang salah (404, 405, 3xx; FmsSendResult::isTargetConfigProblem) MENAHAN target dengan mekanisme yang
 *    sama persis dengan kredensial salah (pemicu = isAuthProblem() || isTargetConfigProblem()): satu baris penanda 'gagal', sisa baris
 *    tetap 'menunggu', sidik konfigurasi yang sama, lepas otomatis saat URL/Key ID/rahasia berubah, Coba lagi/Tutup, probe. Sebabnya
 *    (kredensial atau URL) diturunkan dari last_http_status baris penanda (FmsTargetHold::causeFor); tanpa migrasi. Pelepasan otomatis
 *    gagal -> menunggu menulis jejak aktor sistem di fms_tindakan_admin dan menyimpan catatan penolakan sebelumnya (FmsSystemTrail).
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

        // L-7b: penahanan target. Saklar mati = tidak ada kueri tambahan dan tidak ada permintaan. Tanpa kolom sidik (migrasi L-7b belum
        // jalan) $fingerprints null: pengirim berperilaku persis seperti sebelum L-7b.
        $fingerprints = null;

        if (! $report->disabled && FmsOutboxSchema::hasL7b()) {
            $fingerprints = [];

            foreach ($report->targets as $target) {
                $fingerprints[$target] = FmsConfig::credentialFingerprint($target);
            }

            // Penanda BASI (kredensial target sudah berubah sejak ditolak) kembali ke antrean SEBELUM penahanan dihitung: isi dan kunci
            // Idempotency sama, jadi aman; tanpa ini penjualan itu tertinggal 'gagal' tanpa banner atau pemberitahuan (RT-KEP-2).
            $report->staleRequeued = $this->requeueStaleMarkers($report->targets, $fingerprints, $dryRun);
            $report->suspended = FmsTargetHold::activeFor($report->targets, $fingerprints);
        }

        if ($dryRun) {
            return $this->dryRun($report, $limit);
        }

        if ($report->disabled || $clients === []) {
            return $report;
        }

        /** @var array<string, int> $streak gangguan beruntun per target */
        $streak = [];

        // L-7b (R1): probe opsional. Bawaan mati; saklar mati, dry-run, dan target yang tidak diminta sudah keluar di atas.
        if ($fingerprints !== null && $report->suspended !== [] && FmsConfig::holdProbeMinutes() > 0) {
            $this->probeHeldTargets($report, $clients, $streak, $fingerprints);
        }

        $active = $report->activeTargets();

        if ($active === []) {
            return $report;
        }

        foreach ($this->dueRows($active, $limit) as $candidate) {
            $target = (string) $candidate->target;

            if (isset($report->halted[$target])) {
                $report->deferred++;

                continue;
            }

            try {
                $this->process((int) $candidate->id, $clients[$target], $report, $streak, $fingerprints);
            } catch (\Throwable $e) {
                // Hanya id dan kelas galat. Klaim baris lepas sendiri sesudah masa klaim; FMS idempoten bila terlanjur menerima.
                $report->errors++;
                Log::warning('fms.send_row_error', ['outbox_id' => $candidate->id, 'exception' => $e::class]);
            }
        }

        return $report;
    }

    // ------------------------------------------------------------------------------------------ penahanan (L-7b, tindak lanjut)

    /**
     * Kembalikan penanda BASI ke antrean: baris 'sale' 'gagal' bersidik yang BERBEDA dari konfigurasi target sekarang (URL, Key ID, atau
     * rahasia sudah berubah sejak FMS menolaknya). Isi payload dan kunci Idempotency tidak berubah, dan FMS belum pernah memprosesnya
     * (ditolak di tahap tanda tangan), jadi mengirimnya lagi aman. Bila kredensial baru juga salah, baris yang SAMA ditolak lagi dan
     * menjadi penanda bersidik baru: tidak ada baris lain yang hangus. Hanya target kirim yang siap (kredensial lengkap). Dry-run hanya
     * menghitung.
     *
     * @param  list<string>  $targets
     * @param  array<string, string|null>  $fingerprints
     */
    private function requeueStaleMarkers(array $targets, array $fingerprints, bool $dryRun): int
    {
        $total = 0;

        foreach ($targets as $target) {
            $fingerprint = $fingerprints[$target] ?? null;

            if ($fingerprint === null || $fingerprint === '') {
                continue;
            }

            $stale = FmsOutbox::sales()
                ->withStatus(FmsOutbox::STATUS_FAILED)
                ->where('target', $target)
                ->whereNotNull(FmsOutboxSchema::FINGERPRINT_COLUMN)
                ->where(FmsOutboxSchema::FINGERPRINT_COLUMN, '!=', $fingerprint);

            if ($dryRun) {
                $total += $stale->count();

                continue;
            }

            $moved = 0;

            // L-7c: baris dibaca dulu (tanpa payload_json) supaya catatan penolakan sebelumnya tidak tertimpa dan jejak sistem dapat ditulis.
            foreach ($stale->orderBy('id')->get(FmsSystemTrail::COLUMNS) as $before) {
                $moved += $this->requeueStaleMarker($before, $fingerprint);
            }

            if ($moved > 0) {
                // Hanya target dan jumlah: tanpa id baris, sidik, atau data pembeli.
                Log::info('fms.stale_markers_requeued', ['target' => $target, 'count' => $moved]);
            }

            $total += $moved;
        }

        return $total;
    }

    /**
     * Kembalikan SATU penanda basi ke antrean: UPDATE bersyarat (hanya bila baris masih 'gagal' dan sidiknya masih basi: tindakan admin atau
     * eksekusi lain dapat mendahului; yang kalah tidak mengubah baris dan tidak menulis jejak, jadi idempoten) dan, bila baris benar-benar
     * pindah, jejak aktor sistem di riwayat (L-7c) dalam transaksi pendek yang sama. Catatan penolakan sebelumnya disimpan di catatan
     * baris dan di riwayat, tidak ditimpa. Mengembalikan 1 bila pindah, selain itu 0.
     */
    private function requeueStaleMarker(FmsOutbox $before, string $fingerprint): int
    {
        return DB::transaction(function () use ($before, $fingerprint) {
            $moved = FmsOutbox::whereKey($before->getKey())
                ->where('status', FmsOutbox::STATUS_FAILED)
                ->whereNotNull(FmsOutboxSchema::FINGERPRINT_COLUMN)
                ->where(FmsOutboxSchema::FINGERPRINT_COLUMN, '!=', $fingerprint)
                ->update([
                    'status' => FmsOutbox::STATUS_PENDING,
                    'next_attempt_at' => now(),
                    'locked_until' => null,
                    FmsOutboxSchema::FINGERPRINT_COLUMN => null,
                    'alasan_catatan' => FmsSystemTrail::rowNote(FmsSystemTrail::TRIGGER_CONFIG, $before),
                ]);

            if ($moved > 0) {
                FmsSystemTrail::record($before, FmsOutbox::STATUS_PENDING, FmsSystemTrail::TRIGGER_CONFIG);
            }

            return $moved;
        });
    }

    /**
     * R1: probe opsional target yang ditahan. Untuk tiap target yang ditahan lebih dari FMS_HOLD_PROBE_MINUTES (dihitung dari percobaan
     * terakhir baris penanda), HANYA baris penanda dikembalikan ke antrean dan dikirim lewat jalur biasa (satu permintaan; klaim,
     * pemeriksaan ulang, dan pencatatan hasil sama dengan baris lain):
     *  - ditolak kredensial lagi: baris yang SAMA menjadi 'gagal' bersidik sama, target tetap ditahan, percobaan berikut sesudah N menit;
     *  - diterima, ditolak karena isi, atau gangguan (5xx, timeout): bukan penolakan kredensial lagi, jadi penanda aktif lain target ini
     *    ikut dikembalikan dan penahanan lepas (gangguan biasa ditangani jadwal retry dan pemutus seperti biasa).
     * Tidak ada baris lain yang dikorbankan.
     *
     * @param  array<string, FmsClient>  $clients
     * @param  array<string, int>  $streak
     * @param  array<string, string|null>  $fingerprints
     */
    private function probeHeldTargets(FmsSendReport $report, array $clients, array &$streak, array $fingerprints): void
    {
        $threshold = now()->subMinutes(FmsConfig::holdProbeMinutes());

        foreach ($report->suspended as $target => $hold) {
            $fingerprint = $fingerprints[$target] ?? null;

            if ($fingerprint === null || ! isset($clients[$target])) {
                continue;
            }

            if ($hold->since !== null && $hold->since->greaterThan($threshold)) {
                continue;
            }

            // L-7c: keadaan baris penanda SEBELUM probe (catatan penolakan dan status HTTP akan tertimpa percobaan ini); dibaca tanpa payload_json.
            $before = FmsOutbox::sales()->whereKey($hold->outboxId)->first(FmsSystemTrail::COLUMNS);

            // UPDATE bersyarat: dua eksekusi yang tumpang tindih tidak memprobe dua kali (yang kalah tidak mengubah baris dan tidak mengirim).
            $moved = FmsOutbox::sales()
                ->whereKey($hold->outboxId)
                ->withStatus(FmsOutbox::STATUS_FAILED)
                ->where(FmsOutboxSchema::FINGERPRINT_COLUMN, $fingerprint)
                ->where(fn ($query) => $query->whereNull('locked_until')->orWhere('locked_until', '<', now()))
                ->update([
                    'status' => FmsOutbox::STATUS_PENDING,
                    'next_attempt_at' => now(),
                    'alasan_catatan' => $before === null
                        ? 'Probe penahanan (FMS_HOLD_PROBE_MINUTES): baris penanda dicoba ulang otomatis.'
                        : FmsSystemTrail::rowNote(FmsSystemTrail::TRIGGER_PROBE, $before),
                ]);

            if ($moved < 1) {
                continue;
            }

            $report->probed++;

            try {
                $this->process($hold->outboxId, $clients[$target], $report, $streak, $fingerprints);
            } catch (\Throwable $e) {
                $report->errors++;
                Log::warning('fms.send_row_error', ['outbox_id' => $hold->outboxId, 'exception' => $e::class]);
            }

            $stillMarker = FmsOutbox::sales()
                ->whereKey($hold->outboxId)
                ->withStatus(FmsOutbox::STATUS_FAILED)
                ->where(FmsOutboxSchema::FINGERPRINT_COLUMN, $fingerprint)
                ->exists();

            if ($stillMarker) {
                // Ditolak lagi: baris yang SAMA menjadi penanda baru dengan catatan barunya; tidak ada perpindahan bersih, jadi tidak ada jejak
                // (probe tiap 30 menit akan menulis puluhan baris riwayat per hari per penanda tanpa informasi baru).
                continue;
            }

            // Penahanan berakhir: baris penanda yang diprobe sudah berpindah dari 'gagal' (terkirim, perlu_ditinjau, menunggu lagi, atau gagal
            // biasa), dan penanda aktif LAIN target ini ikut dikembalikan. Jejak sistem untuk keduanya (L-7c).
            if ($before !== null) {
                FmsSystemTrail::record($before, (string) FmsOutbox::whereKey($before->getKey())->value('status'), FmsSystemTrail::TRIGGER_PROBE);
            }

            $siblings = FmsOutbox::sales()
                ->withStatus(FmsOutbox::STATUS_FAILED)
                ->where('target', $target)
                ->where(FmsOutboxSchema::FINGERPRINT_COLUMN, $fingerprint)
                ->orderBy('id')
                ->get(FmsSystemTrail::COLUMNS);

            foreach ($siblings as $sibling) {
                $this->releaseSibling($sibling, $fingerprint);
            }
        }

        $report->suspended = FmsTargetHold::activeFor($report->targets, $fingerprints);
    }

    /**
     * L-7c: kembalikan SATU penanda saudara sesudah probe berhasil (UPDATE bersyarat + jejak sistem dalam satu transaksi pendek). Catatan
     * penolakan sebelumnya disimpan, tidak ditimpa. Yang kalah dari eksekusi lain atau tindakan admin tidak mengubah baris dan tidak menulis jejak.
     */
    private function releaseSibling(FmsOutbox $sibling, string $fingerprint): void
    {
        DB::transaction(function () use ($sibling, $fingerprint) {
            $moved = FmsOutbox::sales()
                ->whereKey($sibling->getKey())
                ->withStatus(FmsOutbox::STATUS_FAILED)
                ->where(FmsOutboxSchema::FINGERPRINT_COLUMN, $fingerprint)
                ->update([
                    'status' => FmsOutbox::STATUS_PENDING,
                    'next_attempt_at' => now(),
                    'locked_until' => null,
                    FmsOutboxSchema::FINGERPRINT_COLUMN => null,
                    'alasan_catatan' => FmsSystemTrail::rowNote(FmsSystemTrail::TRIGGER_SIBLING, $sibling),
                ]);

            if ($moved > 0) {
                FmsSystemTrail::record($sibling, FmsOutbox::STATUS_PENDING, FmsSystemTrail::TRIGGER_SIBLING);
            }
        });
    }

    // ------------------------------------------------------------------------------------------------------------- dry-run

    private function dryRun(FmsSendReport $report, int $limit): FmsSendReport
    {
        $report->pendingByTarget = FmsOutbox::sales()->withStatus(FmsOutbox::STATUS_PENDING)
            ->selectRaw('target, count(*) as total')->groupBy('target')->orderBy('target')
            ->pluck('total', 'target')->map(fn ($total) => (int) $total)->all();

        // L-7b: target yang ditahan tidak ikut dihitung "akan dikirim" (tidak ada permintaan ke target itu).
        $active = $report->activeTargets();

        if ($report->disabled || $active === []) {
            return $report;
        }

        foreach ($this->dueRows($active, $limit) as $candidate) {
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

    /**
     * @param  array<string, int>  $streak
     * @param  array<string, string|null>|null  $fingerprints  sidik konfigurasi per target; null = kolom sidik belum ada (sebelum L-7b)
     */
    private function process(int $id, FmsClient $client, FmsSendReport $report, array &$streak, ?array $fingerprints = null): void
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
        $this->record($row, $result, $report, $fingerprints);

        $target = (string) $row->target;

        if ($result->isHoldTrigger()) {
            // Awalan teks sebab kredensial dikunci tes lama dan keluaran perintah; keterangan penahanan hanya ditambahkan SESUDAHNYA (L-7b).
            // L-7c: URL salah (404, 405, 3xx) memakai pemicu dan mekanisme yang sama dengan teks sebab URL buatan LMS.
            $report->halted[$target] = FmsTargetHold::haltedText(FmsTargetHold::causeFor($result->httpStatus), $result->httpStatus, $fingerprints !== null);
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

    /**
     * Simpan hasil percobaan. Hasil gagal/retry/tolak tidak menimpa baris yang sementara itu ditahan pemeriksaan lain.
     *
     * @param  array<string, string|null>|null  $fingerprints  sidik konfigurasi per target; null = kolom sidik belum ada (sebelum L-7b)
     */
    private function record(FmsOutbox $row, FmsSendResult $result, FmsSendReport $report, ?array $fingerprints = null): void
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

        // L-7c (U-51): jawaban dari URL target yang salah paling mungkin bukan dari FMS, jadi kode galat di dalamnya tidak disimpan dan tidak
        // dicatat (status HTTP saja; token tersaring pun dapat berbentuk host). Penolakan kredensial (401/403) menyimpan kode FMS yang sah
        // (AUTH_FAILED, FORBIDDEN) tetapi tidak token berbentuk host (tinjauan F2/R-3). Penolakan lain tetap menyimpan kode yang sudah disaring.
        $reason = match (true) {
            $result->isTargetConfigProblem() => null,
            $result->isAuthProblem() => FmsTargetHold::safeReason($result->reason),
            default => $result->reason,
        };
        $values = $released + ['last_reason' => $reason, 'last_error' => $result->error];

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
            $cause = FmsTargetHold::causeFor($result->httpStatus);
            $marker = null;

            $values += [
                'status' => FmsOutbox::STATUS_FAILED,
                'next_attempt_at' => null,
            ];

            if ($fingerprints !== null) {
                // L-7b: hanya penolakan kredensial (401 AUTH_FAILED/401 tanpa kode/403) menjadi penanda penahanan; sidik 16 heksa, bukan
                // rahasia. L-7c (U-38): URL target salah (404, 405, 3xx) juga. Penolakan lain (400, 410, 413, ...) mengosongkan sidik lama
                // supaya baris itu tidak dianggap penanda.
                $marker = $result->isHoldTrigger() ? ($fingerprints[(string) $row->target] ?? null) : null;
                $values[FmsOutboxSchema::FINGERPRINT_COLUMN] = $marker;

                if ($marker !== null && $this->isNewAnnouncement($row, $marker, $cause)) {
                    // L-7c: penanda BARU (sidik berbeda dari yang dibawa baris, atau sebab berganti) belum diumumkan ke finance; pengulangan
                    // probe (sidik dan sebab sama) tidak mengosongkannya, jadi tidak ada email tiap interval probe untuk keadaan yang sama.
                    $values['finance_notified_at'] = null;
                }
            }

            $values['alasan_catatan'] = FmsTargetHold::failureNote($cause, $result->httpStatus, $reason, $marker !== null);
            $report->failed++;
        }

        $written = FmsOutbox::whereKey($row->id)->where('status', FmsOutbox::STATUS_PENDING)->update($values);

        if (! $result->isRetry()) {
            // Hanya id, target, status HTTP, dan reason yang sudah disaring (tanpa isi respons, rahasia, atau data pembeli).
            Log::warning('fms.send_not_accepted', ['outbox_id' => $row->id, 'target' => $row->target, 'http' => $result->httpStatus, 'reason' => $reason]);
        }

        if ($fingerprints !== null && $result->isHoldTrigger() && $written > 0) {
            // Satu baris log per kejadian penahanan (bukan per menit: target yang ditahan tidak dikirimi lagi). Hanya bila penanda benar-benar
            // tertulis: baris yang sementara itu dipindah D3 ke perlu_ditinjau tidak menjadi penanda (tinjauan R7). Tanpa sidik, URL, Key ID, rahasia.
            // L-7c: ditambah sebab; sebab URL tidak mencatat kode reason (jawaban dari URL yang salah paling mungkin bukan dari FMS).
            $cause = FmsTargetHold::causeFor($result->httpStatus);
            Log::warning('fms.target_held', [
                'target' => $row->target,
                'http' => $result->httpStatus,
                'reason' => $reason,
                'cause' => $cause,
                'outbox_id' => $row->id,
            ]);
        }
    }

    /**
     * L-7c: apakah penanda yang baru tertulis harus diumumkan ke finance (finance_notified_at dikosongkan): penanda BARU (baris tidak
     * membawa sidik yang sama, mis. baris yang baru pertama ditolak atau yang dikembalikan penanda basi) atau sebabnya berganti
     * (jawaban baris yang sama berubah dari 401 menjadi 404 atau sebaliknya). Hanya bila kolom itu ada pada baris yang dimuat.
     */
    private function isNewAnnouncement(FmsOutbox $row, string $marker, string $cause): bool
    {
        $columns = $row->getAttributes();

        if (! array_key_exists('finance_notified_at', $columns)) {
            return false;
        }

        if (($columns[FmsOutboxSchema::FINGERPRINT_COLUMN] ?? null) !== $marker) {
            return true;
        }

        return ($columns['last_http_status'] ?? null) !== null && FmsTargetHold::causeFor((int) $columns['last_http_status']) !== $cause;
    }
}
