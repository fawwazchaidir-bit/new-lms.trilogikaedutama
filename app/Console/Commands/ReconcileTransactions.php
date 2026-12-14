<?php

namespace App\Console\Commands;

use App\Models\Transaction;
use App\Models\TransactionCode;
use App\Services\CheckoutService;
use Illuminate\Console\Command;

/**
 * Paket D (D3): rekonsiliasi transaksi `pending` LMS dengan Midtrans. DIJALANKAN PEMILIK (dry-run dulu).
 *
 * Bawaan = DRY-RUN: hanya membaca. Untuk tiap transaksi pending (dibuat <= --days hari terakhir, nominal > 0) bertanya
 * ke API status Midtrans (sumber otoritatif; sama dengan yang dipakai webhook) lalu mencetak tabel: kode transaksi,
 * nominal LMS, status Midtrans, nominal Midtrans, selisih. Tidak ada INSERT/UPDATE/DELETE, dan keluaran TIDAK memuat
 * email, nama, ataupun user_id peserta.
 *
 * Hanya dengan --execute --yes (keduanya wajib): baris berkategori `lunas-cocok` (settlement, atau capture dengan
 * fraud accept, DAN nominal Midtrans sama persis dengan nominal LMS) diterapkan lewat CheckoutService::applyGatewayStatus,
 * jalur idempoten yang sama dengan webhook. Selain itu hanya dilaporkan: nominal berbeda, pembayaran ganda, dsb.
 * diputuskan pemilik.
 *
 * Kode LAMA (token Snap yang sudah diganti pasang/lepas promo) yang tercatat di transaction_codes dan belum diproses
 * IKUT diperiksa secara bawaan (pembeli bisa membayar lewat token itu), karena pertanyaan perintah ini adalah apakah
 * transaksi pending benar-benar belum dibayar. --active-only mematikannya; keluaran lalu menyebut berapa kode lama
 * yang tidak diperiksa.
 *
 * Batas: hanya kode yang tercatat sejak migrasi transaction_codes yang bisa diperiksa; kode yang sudah terganti
 * SEBELUM migrasi tidak tersimpan di mana pun (cek di dasbor Midtrans); keluaran selalu mengingatkan hal ini.
 */
class ReconcileTransactions extends Command
{
    protected $signature = 'transactions:reconcile
        {--execute : Terapkan hasil `lunas-cocok` lewat jalur idempoten (bawaan: hanya membaca). Wajib disertai --yes}
        {--yes : Konfirmasi untuk --execute}
        {--days=60 : Hanya transaksi pending yang dibuat dalam sekian hari terakhir}
        {--limit=100 : Maksimal transaksi yang diperiksa per jalankan (sisanya: ulangi dengan --after-id)}
        {--after-id=0 : Lanjutkan setelah id transaksi ini (untuk batch berikutnya; dicetak di akhir bila masih ada sisa)}
        {--delay-ms=250 : Jeda antar panggilan ke Midtrans (hindari rate limit)}
        {--timeout=10 : Batas waktu tiap panggilan ke Midtrans (detik)}
        {--max-errors=5 : Berhenti bila sekian panggilan gagal berturut-turut (biasanya kunci server/jaringan bermasalah)}
        {--active-only : Periksa HANYA kode aktif (bawaan: kode lama yang tercatat di transaction_codes dan belum diproses ikut diperiksa)}';

    protected $description = 'Bandingkan transaksi pending LMS dengan Midtrans (dry-run bawaan; --execute --yes menerapkan yang lunas dan cocok)';

    public const COCOK = 'lunas-cocok';
    public const SELISIH = 'lunas-selisih';
    public const GANDA = 'lunas-ganda';
    public const MASIH_PENDING = 'masih-pending';
    public const DITUTUP = 'ditutup';
    public const TIDAK_DITEMUKAN = 'tidak-ditemukan';
    public const GALAT = 'galat';
    public const LAINNYA = 'lainnya';

    /** Urutan tampil di ringkasan, dengan penjelasan singkat. */
    private const CATEGORIES = [
        self::COCOK => 'lunas di Midtrans, nominal sama',
        self::SELISIH => 'lunas di Midtrans, nominal BEDA: tinjau manual',
        self::GANDA => 'beberapa kode satu transaksi lunas (uang masuk dua kali): tinjau manual',
        self::MASIH_PENDING => 'order ada, belum dibayar',
        self::DITUTUP => 'expire/cancel/deny di Midtrans',
        self::TIDAK_DITEMUKAN => 'Midtrans tidak mengenal kode ini: tidak ada pembayaran untuk kode ini',
        self::GALAT => 'gagal ditanyakan ke Midtrans (periksa lagi nanti)',
        self::LAINNYA => 'status lain (refund, chargeback, dll.)',
    ];

    public function handle(CheckoutService $checkout): int
    {
        $execute = (bool) $this->option('execute');

        if ($execute && ! $this->option('yes')) {
            $this->error('--execute wajib disertai --yes (konfirmasi). Tidak ada yang dijalankan dan tidak ada data yang diubah.');
            $this->line('Jalankan dulu tanpa --execute untuk melihat hasilnya, periksa tabelnya, baru ulangi dengan: --execute --yes');

            return self::FAILURE;
        }

        $days = max(1, (int) $this->option('days'));
        $limit = max(1, min(500, (int) $this->option('limit')));
        $afterId = max(0, (int) $this->option('after-id'));
        $delayMs = max(0, (int) $this->option('delay-ms'));
        $timeout = max(1, min(30, (int) $this->option('timeout')));
        $maxErrors = max(1, (int) $this->option('max-errors'));
        $includeOld = ! $this->option('active-only');

        if (trim((string) config('services.midtrans.server_key')) === '') {
            $this->error('MIDTRANS_SERVER_KEY kosong di konfigurasi: tidak bisa bertanya ke Midtrans. Isi di .env lalu bersihkan cache konfigurasi.');

            return self::FAILURE;
        }

        $production = (bool) config('services.midtrans.is_production');

        $this->info('Rekonsiliasi transaksi pending LMS dengan Midtrans');
        $this->line('Mode Midtrans : '.($production ? 'PRODUCTION (api.midtrans.com)' : 'SANDBOX (api.sandbox.midtrans.com)'));
        $this->line('Mode jalankan : '.($execute
            ? 'EXECUTE (menerapkan hanya baris lunas-cocok lewat jalur idempoten)'
            : 'DRY-RUN (hanya membaca; tidak ada perubahan data)'));
        $this->line("Cakupan       : pending dibuat <= {$days} hari terakhir, nominal > 0, maksimal {$limit} transaksi per jalankan");
        $this->line('Kode lama     : '.($includeOld
            ? 'IKUT diperiksa (kode yang pernah dipakai transaksi dan belum diproses; ditandai "(lama)")'
            : 'TIDAK diperiksa (--active-only): hanya kode aktif'));
        $this->newLine();

        $base = Transaction::query()->where('status', 'pending')->where('created_at', '>=', now()->subDays($days));
        $skippedFree = (clone $base)->where('amount', '<=', 0)->count();

        // Hanya kolom yang perlu: tidak memuat user, email, ataupun nama.
        $batch = (clone $base)->where('amount', '>', 0)->where('id', '>', $afterId)
            ->orderBy('id')->limit($limit + 1)->get(['id', 'code', 'amount']);

        $truncated = $batch->count() > $limit;
        $batch = $batch->take($limit);

        $rows = [];
        $consecutiveErrors = 0;
        $abort = null;
        $lastDoneId = $afterId;
        $calls = 0;

        foreach ($batch as $tx) {
            $targets = [['code' => $tx->code, 'amount' => $tx->amount, 'old' => false]];
            if ($includeOld) {
                foreach (TransactionCode::where('transaction_id', $tx->id)->where('code', '!=', $tx->code)->whereNull('settled_at')->orderBy('id')->get(['code', 'amount']) as $old) {
                    $targets[] = ['code' => $old->code, 'amount' => $old->amount, 'old' => true];
                }
            }

            $txRows = [];
            foreach ($targets as $target) {
                if ($calls > 0 && $delayMs > 0) {
                    usleep($delayMs * 1000);
                }
                $calls++;

                $result = $this->inspect($checkout, $target['code'], $timeout);

                if ($result['kind'] === 'rate_limited') {
                    $abort = 'Permintaan ke Midtrans dibatasi (HTTP 429, rate limit). Pemeriksaan dihentikan; tunggu beberapa menit atau naikkan --delay-ms, lalu lanjutkan.';
                    break 2;
                }

                $consecutiveErrors = $result['kind'] === 'error' ? $consecutiveErrors + 1 : 0;
                $txRows[] = $this->classify($tx->id, $target, $result);

                if ($consecutiveErrors >= $maxErrors) {
                    $abort = "Berhenti: {$maxErrors} panggilan gagal berturut-turut. Periksa kunci server Midtrans (MIDTRANS_SERVER_KEY, mode production/sandbox) dan koneksi internet server, lalu ulangi.";
                    $rows = array_merge($rows, $txRows);
                    break 2;
                }
            }

            $this->markDoubles($txRows);
            $rows = array_merge($rows, $txRows);
            if (collect($txRows)->contains(fn ($r) => $r['category'] !== self::GALAT)) {
                $lastDoneId = $tx->id;
            }
        }

        // Hanya dihitung bila dilewati: kode lama tercatat yang belum diproses dan bukan kode aktif.
        $uncheckedOld = $includeOld || $batch->isEmpty() ? 0 : TransactionCode::whereIn('transaction_id', $batch->pluck('id'))
            ->whereNull('settled_at')->whereNotIn('code', $batch->pluck('code'))->count();

        $this->renderTable($rows);
        $applied = $execute ? $this->applyMatching($checkout, $rows) : null;
        $this->renderSummary($rows, $skippedFree, $batch->count(), $applied);
        $this->renderNotes($uncheckedOld);

        if ($abort !== null) {
            $this->newLine();
            $this->error($abort);
            $this->line($lastDoneId > 0
                ? "Lanjutkan dengan: php artisan transactions:reconcile --after-id={$lastDoneId}"
                : 'Ulangi dari awal setelah masalah di atas teratasi.');

            return self::FAILURE;
        }

        if ($truncated) {
            $this->newLine();
            $this->line("Masih ada transaksi pending lain di luar batas {$limit}. Lanjutkan dengan: php artisan transactions:reconcile --after-id=".$batch->last()->id);
        }

        if (! $execute && collect($rows)->contains(fn ($r) => $r['category'] === self::COCOK)) {
            $this->newLine();
            $this->line('Ada transaksi yang lunas di Midtrans dengan nominal sama. Setelah tabel di atas diperiksa, terapkan HANYA baris itu dengan: php artisan transactions:reconcile --execute --yes');
        }

        return self::SUCCESS;
    }

    /**
     * Tanya Midtrans untuk satu order_id.
     *
     * @return array{kind: string, gateway?: array}  kind: ok | not_found | rate_limited | error
     */
    private function inspect(CheckoutService $checkout, string $orderId, int $timeout): array
    {
        try {
            $response = $checkout->requestMidtransStatus($orderId, $timeout);
        } catch (\Throwable) {
            return ['kind' => 'error', 'note' => 'jaringan/timeout'];
        }

        $http = $response->status();

        if ($http === 429) {
            return ['kind' => 'rate_limited'];
        }

        // Midtrans menjawab "Transaction doesn't exist" dengan HTTP 404 atau HTTP 200 + status_code 404 di isi.
        if ($http === 404 || ($response->successful() && (string) $response->json('status_code') === '404')) {
            return ['kind' => 'not_found'];
        }

        if (! $response->successful()) {
            return ['kind' => 'error', 'note' => "HTTP {$http}"];
        }

        $data = $response->json();
        if (! is_array($data) || ! isset($data['transaction_status'])) {
            return ['kind' => 'error', 'note' => 'respons tidak dikenali'];
        }

        return ['kind' => 'ok', 'gateway' => $data];
    }

    /** @return array<string, mixed> baris tabel + data untuk --execute */
    private function classify(int $transactionId, array $target, array $result): array
    {
        // Nominal yang DITAGIH Snap (rupiah bulat; harga pecahan 99999.50 ditagih 99999), bukan amount mentah.
        $lms = Transaction::snapCents($target['amount']);
        $row = [
            'tx_id' => $transactionId,
            'code' => $target['code'].($target['old'] ? ' (lama)' : ''),
            'order_id' => $target['code'],
            'lms' => $lms,
            'midtrans_status' => '-',
            'midtrans' => null,
            'category' => self::GALAT,
            'gateway' => null,
        ];

        switch ($result['kind']) {
            case 'not_found':
                $row['midtrans_status'] = 'tidak ditemukan di Midtrans';
                $row['category'] = self::TIDAK_DITEMUKAN;

                return $row;
            case 'error':
                $row['midtrans_status'] = 'GALAT ('.($result['note'] ?? '?').')';

                return $row;
        }

        $gateway = $result['gateway'];
        $status = (string) $gateway['transaction_status'];
        $fraud = (string) ($gateway['fraud_status'] ?? 'accept');
        $mapped = Transaction::statusFromGateway($status, $fraud);
        $mid = array_key_exists('gross_amount', $gateway) ? Transaction::cents($gateway['gross_amount']) : null;

        $row['midtrans_status'] = $status.($fraud !== 'accept' ? " (fraud: {$fraud})" : '');
        $row['midtrans'] = $mid;
        $row['gateway'] = $gateway;
        $row['category'] = match (true) {
            $mapped === 'paid' => $mid === $lms ? self::COCOK : self::SELISIH,
            $mapped === 'pending' => self::MASIH_PENDING,
            in_array($mapped, ['failed', 'cancelled', 'expired'], true) => self::DITUTUP,
            default => self::LAINNYA,
        };

        return $row;
    }

    /** Dua kode atau lebih dari satu transaksi sama-sama lunas: uang masuk dua kali; jangan diterapkan otomatis. */
    private function markDoubles(array &$txRows): void
    {
        $paid = array_keys(array_filter($txRows, fn ($r) => in_array($r['category'], [self::COCOK, self::SELISIH], true)));

        if (count($paid) > 1) {
            foreach ($paid as $i) {
                $txRows[$i]['category'] = self::GANDA;
            }
        }
    }

    private function renderTable(array $rows): void
    {
        if ($rows === []) {
            $this->line('Tidak ada transaksi pending yang perlu diperiksa pada cakupan ini.');

            return;
        }

        $this->table(
            ['Kode transaksi', 'Nominal LMS', 'Status Midtrans', 'Nominal Midtrans', 'Selisih', 'Hasil'],
            array_map(fn ($r) => [
                $r['code'],
                $this->rupiah($r['lms']),
                $r['midtrans_status'],
                $r['midtrans'] === null ? '-' : $this->rupiah($r['midtrans']),
                $r['midtrans'] === null ? '-' : $this->signed($r['midtrans'] - $r['lms']),
                $r['category'],
            ], $rows)
        );
    }

    private function renderSummary(array $rows, int $skippedFree, int $transactions, ?array $applied): void
    {
        $this->newLine();
        $this->info('Ringkasan');
        $this->line(sprintf('  %-16s: %d (dari %d transaksi pending)', 'Diperiksa', count($rows), $transactions));

        foreach (self::CATEGORIES as $category => $meaning) {
            $subset = array_filter($rows, fn ($r) => $r['category'] === $category);
            if ($subset === []) {
                continue;
            }
            $total = array_sum(array_column($subset, 'lms'));
            $this->line(sprintf('  %-16s: %d transaksi, Rp %s  (%s)', $category, count($subset), $this->rupiah($total), $meaning));
        }

        if ($skippedFree > 0) {
            $this->line("  Dilewati        : {$skippedFree} transaksi gratis (nominal 0: tidak ada order di Midtrans)");
        }

        if ($applied !== null) {
            $this->newLine();
            $this->info('Hasil --execute');
            $this->line(sprintf('  Diterapkan lunas : %d', $applied['paid']));
            $this->line(sprintf('  Sudah lunas      : %d (tidak ada efek ganda)', $applied['already']));
            $this->line(sprintf('  Hasil lain/gagal : %d', $applied['other']));
        }
    }

    /** Keterbatasan yang tidak boleh terlewat saat membaca `tidak-ditemukan`. */
    private function renderNotes(int $uncheckedOld): void
    {
        $this->newLine();
        $this->info('Catatan');

        if ($uncheckedOld > 0) {
            $this->line("  - {$uncheckedOld} kode lama yang tercatat TIDAK diperiksa pada jalankan ini (--active-only): `tidak-ditemukan` hanya berarti kode AKTIF tidak dibayar. Jalankan tanpa --active-only untuk memeriksanya juga.");
        }

        $this->line('  - Kode yang sudah diganti (pasang/lepas promo) SEBELUM migrasi transaction_codes tidak tersimpan di mana pun, jadi tidak bisa ditanyakan di sini. Untuk transaksi pending yang pernah memakai promo, periksa juga dasbor Midtrans (Transactions, saring Settlement) bila hasilnya `tidak-ditemukan`.');
    }

    /** @return array{paid: int, already: int, other: int} */
    private function applyMatching(CheckoutService $checkout, array $rows): array
    {
        $tally = ['paid' => 0, 'already' => 0, 'other' => 0];

        foreach ($rows as $row) {
            if ($row['category'] !== self::COCOK) {
                continue;
            }

            try {
                $transaction = Transaction::find($row['tx_id']);
                $outcome = $transaction
                    ? $checkout->applyGatewayStatus($transaction, ['order_id' => $row['order_id']] + $row['gateway'])
                    : 'hilang';
            } catch (\Throwable $e) {
                report($e);
                $outcome = 'galat';
            }

            match ($outcome) {
                'paid' => $tally['paid']++,
                'already_paid' => $tally['already']++,
                default => $tally['other']++,
            };
        }

        return $tally;
    }

    /** Sen -> "150.000" (rupiah tanpa sen; sen hanya tampil bila ada). */
    private function rupiah(int $cents): string
    {
        return number_format($cents / 100, $cents % 100 === 0 ? 0 : 2, ',', '.');
    }

    private function signed(int $cents): string
    {
        return $cents === 0 ? '0' : ($cents > 0 ? '+' : '-').$this->rupiah(abs($cents));
    }
}
