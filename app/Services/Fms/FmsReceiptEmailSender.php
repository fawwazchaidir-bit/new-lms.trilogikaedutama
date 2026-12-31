<?php

namespace App\Services\Fms;

use App\Mail\KwitansiSusulanMail;
use App\Mail\PendaftaranTerkonfirmasiMail;
use App\Models\FmsOutbox;
use App\Models\FmsReceiptEmail;
use App\Models\Transaction;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;

/**
 * L-8 email: SATU tempat untuk semua transisi otomatis fms_receipt_emails, dijalankan perintah fms:send-receipt-email (cron tiap menit).
 * Tidak ada hook di outbox, observer, atau FmsOutboxTransitions (status outbox ditulis dari banyak tempat, sebagian lewat UPDATE mentah),
 * jadi keadaan baris outbox DIAMBIL (polling). Kelas ini hanya MEMBACA fms_outbox, transactions, dan enrollments; tidak pernah menulisnya
 * (kode uang D3 tidak disentuh) dan tidak pernah menyentuh akses kelas.
 *
 * Satu eksekusi:
 *  0. tabel belum ada -> selesai (laporan tableMissing);
 *  1. kunci cache 55 detik anti tumpang tindih (bukan flock: proses macet tidak membekukan tenggat email). Sewa baris tetap jaminan sebenarnya;
 *  2. sapuan D: baris yang penanda kirimnya terisi dan sewanya habis (proses mati di antara penanda dan hasil kirim) dimajukan statusnya TANPA
 *     kirim ulang (KIRIM_TIDAK_PASTI): nol atau satu email, tidak pernah dua;
 *  3. sapuan A: baris dikeluarkan dari jalur kwitansi + email lama pengganti sekali (sakelar mati atau jalur belum siap: SEMUA baris aktif;
 *     selain itu hanya yang outbox-nya tidak ada, perlu_ditinjau, atau ditutup). Tanpa jaringan;
 *  4. bila jalur belum siap: selesai (nol permintaan jaringan, email baru TIDAK dikirim);
 *  5. kerja (maks --limit baris, berhenti sesudah 45 detik atau tiga kegagalan transport/izin beruntun): klaim atomik; ambil PDF; kirim.
 *
 * Mode kirim: GABUNGAN (outbox terkirim dan PDF lolos verifikasi: konfirmasi + PDF), KONFIRMASI (tenggat PDF terlewati: konfirmasi tanpa
 * lampiran), SUSULAN (sesudah konfirmasi: kwitansi saja).
 *
 * Semantik kirim (paling banyak sekali): email dikirim SINKRON (Mail::to()->send(), tidak pernah antrean) dengan urutan klaim -> TANDAI dulu
 * (penanda bersyarat sewa) -> kirim -> finalisasi bersyarat sewa. Bila kirim melempar galat yang PASTI belum diterima server (gagal sebelum
 * isi pesan, atau balasan 4xx/5xx eksplisit sesudahnya), penanda dikembalikan dan baris dijadwalkan ulang. Bila galat datang SESUDAH akhir
 * data ("." pada baris sendiri) ditulis ke soket tanpa balasan negatif eksplisit (koneksi putus atau habis waktu sebelum balasan), server
 * MUNGKIN sudah menerima pesan: diperlakukan seperti proses mati (penanda dipertahankan, status maju, KIRIM_TIDAK_PASTI, tanpa kirim
 * ulang; admin dapat Kirim ulang). Pembeli paling banyak menerima satu email per jenis; yang hilang tampak di ringkasan finance. Klasifikasi
 * membaca log debug SMTP milik Symfony (TransportException::getDebug) dan hanya berlaku untuk transport SMTP; belum terverifikasi terhadap
 * SMTP produksi. Log dan keluaran hanya KODE dari daftar tertutup (FmsReceiptEmailCodes), tidak pernah nama, email, nomor kwitansi, URL,
 * atau isi PDF.
 */
final class FmsReceiptEmailSender
{
    public const LOCK_KEY = 'fms-receipt-email-run';

    /** Kunci kedaluwarsa sendiri (detik): sedikit di bawah selang cron satu menit. */
    public const LOCK_SECONDS = 55;

    /** Sewa klaim baris (detik): batas PDF 30 + SMTP + jeda. */
    public const LEASE_SECONDS = 180;

    public const DEFAULT_LIMIT = 10;

    /** Batas tunggu PDF sebelum email konfirmasi tanpa lampiran (15 menit). */
    public const DEFAULT_WAIT_SECONDS = 900;

    /** Berhenti memulai baris baru sesudah sekian detik sejak eksekusi mulai. */
    public const TIME_BUDGET_SECONDS = 45;

    /** Maksimal baris per sapuan hanya-DB (D dan A). */
    public const SWEEP_LIMIT = 100;

    /** Kegagalan transport atau izin beruntun yang menghentikan sisa baris eksekusi itu. */
    public const BREAKER_THRESHOLD = 3;

    /** Pengaman putaran macet: klaim sebanyak ini tanpa hasil menjadikan baris gagal tanpa mengirim. */
    public const MAX_ATTEMPTS_GUARD = 10;

    private const MODE_COMBINED = 'gabungan';

    private const MODE_CONFIRMATION = 'konfirmasi';

    private const MODE_FOLLOW_UP = 'susulan';

    /** Pengambilan PDF sudah habis waktu pada eksekusi ini: baris lain yang lewat tenggat tidak menunggu 20 detik lagi (diatur ulang tiap run). */
    private bool $pdfTimedOut = false;

    public function __construct(
        private readonly FmsReceiptEmailLegacyFallback $fallback,
        private readonly KonfirmasiPendaftaranBuilder $builder,
        private readonly FmsReceiptPdfVerifier $verifier,
    ) {}

    /**
     * @param  int|null  $limit  maksimal baris yang dikerjakan (jaringan dan email) per eksekusi (bawaan 10)
     * @param  int|null  $waitSeconds  batas tunggu PDF sebelum email konfirmasi tanpa lampiran (bawaan 900)
     * @param  bool  $dryRun  hanya menghitung: tidak ada kunci, kirim, permintaan, atau perubahan baris
     * @param  int|null  $timeBudgetSeconds  hanya untuk tes (bawaan 45)
     */
    public function run(?int $limit = null, ?int $waitSeconds = null, bool $dryRun = false, ?int $timeBudgetSeconds = null): FmsReceiptEmailReport
    {
        $report = new FmsReceiptEmailReport;
        $report->dryRun = $dryRun;
        $this->pdfTimedOut = false;

        if (! FmsReceiptEmailSchema::ready()) {
            $report->tableMissing = true;

            return $report;
        }

        $limit = max(1, $limit ?? self::DEFAULT_LIMIT);
        $wait = max(0, $waitSeconds ?? self::DEFAULT_WAIT_SECONDS);

        if ($dryRun) {
            $this->sweep($report, $limit, $wait, true, self::TIME_BUDGET_SECONDS);

            return $report;
        }

        [$lock, $acquired] = $this->acquire();

        if (! $acquired) {
            $report->overlapped = true;

            return $report;
        }

        try {
            $this->sweep($report, $limit, $wait, false, $timeBudgetSeconds ?? self::TIME_BUDGET_SECONDS);
        } finally {
            $lock?->release();
        }

        return $report;
    }

    // -------------------------------------------------------------------------------------------------------- kunci

    /** @return array{0: Lock|null, 1: bool} kunci (null bila driver cache tidak mendukung) dan apakah eksekusi boleh lanjut */
    private function acquire(): array
    {
        try {
            $lock = Cache::lock(self::LOCK_KEY, self::LOCK_SECONDS);

            return $lock->get() ? [$lock, true] : [null, false];
        } catch (\Throwable) {
            // Driver cache tanpa dukungan kunci: lanjut tanpa kunci (sewa baris dan penanda bersyarat tetap melindungi).
            return [null, true];
        }
    }

    // -------------------------------------------------------------------------------------------------------- sapuan

    private function sweep(FmsReceiptEmailReport $report, int $limit, int $wait, bool $dryRun, int $budget): void
    {
        $problem = FmsReceiptEmailEligibility::globalProblem();
        $report->problem = $problem;

        if ($dryRun) {
            $report->activeTotal = FmsReceiptEmail::query()->active()->count();
        }

        $this->recoverInterrupted($report, $dryRun);
        $this->drainToLegacy($report, $problem, $dryRun);

        if ($problem !== null) {
            return;
        }

        $this->work($report, $limit, $wait, $dryRun, $budget);
    }

    /** Sapuan D (hanya DB): penanda kirim terisi, sewa habis: majukan status TANPA kirim ulang. */
    private function recoverInterrupted(FmsReceiptEmailReport $report, bool $dryRun): void
    {
        $now = now();
        $base = fn () => FmsReceiptEmail::query()->active()->terputus()->sewaBebas($now);

        if ($dryRun) {
            $report->wouldRecover = $base()->count();

            return;
        }

        foreach ($base()->orderBy('id')->limit(self::SWEEP_LIMIT)->get() as $row) {
            try {
                $won = $base()->whereKey($row->getKey())->where('status', $row->status)->update($this->uncertainFields($row->receipt_sent_at !== null, $now));
            } catch (\Throwable $e) {
                $report->errors++;
                Log::error('fms.receipt_email_row_error', ['id' => $row->getKey(), 'exception' => $e::class]);

                continue;
            }

            if ($won === 1) {
                $report->recovered++;
                Log::warning('fms.receipt_email_failed', ['id' => $row->getKey(), 'code' => FmsReceiptEmailCodes::MAIL_UNCERTAIN, 'attempts' => (int) $row->attempts]);
            }
        }
    }

    /**
     * Sapuan A (hanya DB): keluarkan baris dari jalur kwitansi dan masukkan email lama pengganti sekali. Jalur belum siap (sakelar mati,
     * sync mati, target tidak jelas, kredensial belum siap): SEMUA baris aktif yang belum dikirim, supaya pembeli tidak pernah dibiarkan
     * tanpa email apa pun. Jalur siap: hanya baris yang outbox targetnya tidak ada, perlu_ditinjau, atau ditutup.
     */
    private function drainToLegacy(FmsReceiptEmailReport $report, ?string $problem, bool $dryRun): void
    {
        $now = now();
        $query = $this->candidates($now, withOutbox: $problem === null)->select('e.id');

        if ($problem === null) {
            $query->where(fn (QueryBuilder $w) => $w->whereNull('o.id')->orWhereIn('o.status', [FmsOutbox::STATUS_NEEDS_REVIEW, FmsOutbox::STATUS_CLOSED]));
        }

        if ($dryRun) {
            $report->wouldLegacy = (clone $query)->count();

            return;
        }

        foreach ($query->orderBy('e.id')->limit(self::SWEEP_LIMIT)->pluck('e.id') as $id) {
            try {
                $row = FmsReceiptEmail::query()->find($id);

                if ($row === null) {
                    continue;
                }

                if ($problem !== null) {
                    $why = $problem;
                } else {
                    // Baca ulang dan putuskan lewat predikat yang sama (admin dapat melepas baris outbox di antara dua kueri).
                    $verdict = FmsReceiptEmailEligibility::verdictForRow($row, FmsReceiptEmailEligibility::saleRow((int) $row->transaction_id));

                    if (! str_starts_with($verdict, FmsReceiptEmailEligibility::VERDICT_SKIP_PREFIX)) {
                        continue;
                    }

                    $why = substr($verdict, strlen(FmsReceiptEmailEligibility::VERDICT_SKIP_PREFIX));
                }

                $code = FmsReceiptEmailCodes::skip($why);

                if ($this->fallback->skip($row, $code, true)) {
                    $report->legacyFallback++;
                    Log::info('fms.receipt_email_skipped', ['id' => $row->getKey(), 'code' => $code]);
                }
            } catch (\Throwable $e) {
                $report->errors++;
                Log::error('fms.receipt_email_row_error', ['id' => (int) $id, 'exception' => $e::class]);
            }
        }
    }

    // -------------------------------------------------------------------------------------------------------- kerja

    private function work(FmsReceiptEmailReport $report, int $limit, int $wait, bool $dryRun, int $budget): void
    {
        $now = now();
        $target = (string) FmsReceiptEmailEligibility::receiptTarget();
        $deadlineCutoff = $now->copy()->subSeconds($wait);

        $query = $this->candidates($now, withOutbox: true)
            ->select('e.id')
            ->where(fn (QueryBuilder $w) => $w->whereNull('e.next_attempt_at')->orWhere('e.next_attempt_at', '<=', $now))
            ->where(function (QueryBuilder $w) use ($deadlineCutoff) {
                // B: outbox terkirim dan bernomor kwitansi (siap diambil PDF-nya).
                $w->where(fn (QueryBuilder $b) => $b->where('o.status', FmsOutbox::STATUS_SENT)->whereNotNull('o.receipt_number')->where('o.receipt_number', '<>', ''))
                    // C: tenggat tunggu PDF terlewati dan email konfirmasi belum terkirim (outbox belum terkirim atau terkirim tanpa nomor).
                    ->orWhere(fn (QueryBuilder $c) => $c->where('e.status', FmsReceiptEmail::STATUS_PENDING)
                        ->where('e.created_at', '<=', $deadlineCutoff)
                        ->whereIn('o.status', [FmsOutbox::STATUS_PENDING, FmsOutbox::STATUS_FAILED, FmsOutbox::STATUS_SENT]));
            });

        if ($dryRun) {
            $report->wouldWork = min($limit, (clone $query)->count());

            return;
        }

        $end = microtime(true) + $budget;
        $consecutiveProblems = 0;

        foreach ($query->orderBy('e.id')->limit($limit)->pluck('e.id') as $id) {
            if (microtime(true) >= $end) {
                $report->timeBudgetReached = true;
                break;
            }

            if ($consecutiveProblems >= self::BREAKER_THRESHOLD) {
                $report->breakerTripped = true;
                break;
            }

            try {
                $consecutiveProblems = $this->process((int) $id, $wait, $target, $report) ? $consecutiveProblems + 1 : 0;
            } catch (\Throwable $e) {
                // Galat tak terduga (mis. deadlock basis data) pada SATU baris tidak boleh menghentikan baris lain. Sewa baris tetap berlaku
                // sampai habis; bila penanda sudah ditulis, sapuan pemulihan memajukannya tanpa kirim ulang. Hanya kelas galat yang dicatat.
                $report->errors++;
                Log::error('fms.receipt_email_row_error', ['id' => (int) $id, 'exception' => $e::class]);
            }
        }
    }

    /**
     * Satu baris. Mengembalikan true bila hasilnya masalah transport atau izin FMS (dihitung pemutus).
     */
    private function process(int $id, int $wait, string $target, FmsReceiptEmailReport $report): bool
    {
        $now = now();
        $lease = $now->copy()->addSeconds(self::LEASE_SECONDS);

        if (! $this->claim($id, $now, $lease)) {
            $report->skippedLocked++;

            return false;
        }

        $row = FmsReceiptEmail::query()->find($id);

        if ($row === null) {
            return false;
        }

        if ((int) $row->attempts > self::MAX_ATTEMPTS_GUARD) {
            $this->failFinal($row, $lease, FmsReceiptEmailCodes::ATTEMPTS_EXHAUSTED, $report);

            return false;
        }

        $transaction = Transaction::query()->with(['user', 'course', 'bundle.courses'])->find($row->transaction_id);

        if ($transaction === null) {
            $this->skipSilently($row, $lease, FmsReceiptEmailCodes::TRANSACTION_MISSING, $report);

            return false;
        }

        if (! $transaction->isPaid()) {
            $this->skipSilently($row, $lease, FmsReceiptEmailCodes::TRANSACTION_NOT_PAID, $report);

            return false;
        }

        $sale = FmsReceiptEmailEligibility::saleRow((int) $row->transaction_id);
        $verdict = FmsReceiptEmailEligibility::verdictForRow($row, $sale);

        // Outbox berubah sejak kueri kandidat (perlu_ditinjau, ditutup, hilang): jalur lama sekali, dengan sewa milik sendiri.
        if (str_starts_with($verdict, FmsReceiptEmailEligibility::VERDICT_SKIP_PREFIX)) {
            $code = FmsReceiptEmailCodes::skip(substr($verdict, strlen(FmsReceiptEmailEligibility::VERDICT_SKIP_PREFIX)));

            if ($this->fallback->skip($row, $code, true, $lease)) {
                $report->legacyFallback++;
                Log::info('fms.receipt_email_skipped', ['id' => $row->getKey(), 'code' => $code]);
            }

            return false;
        }

        $deadline = $row->created_at->copy()->addSeconds($wait);
        $pastDeadline = $now->greaterThanOrEqualTo($deadline);

        if ($row->status === FmsReceiptEmail::STATUS_CONFIRMED) {
            return $this->followUp($row, $lease, $transaction, $sale, $verdict, $target, $report);
        }

        if ($verdict === FmsReceiptEmailEligibility::VERDICT_PROCEED) {
            // Endpoint PDF sudah habis waktu pada eksekusi ini dan tenggat baris ini terlewati: pembeli tidak menunggu 20 detik per baris
            // lagi (eksekusi macet di endpoint lambat hanya mengirim sekitar tiga email per menit). Konfirmasi keluar tanpa lampiran dan
            // kwitansi menyusul sebagai email terpisah, sama seperti tenggat yang terlewati biasa.
            if ($pastDeadline && $this->pdfTimedOut) {
                $this->deliver($row, $lease, self::MODE_CONFIRMATION, $transaction, $sale, null, FmsReceiptEmailCodes::FMS_TIMEOUT, $report, $deadline);

                return false;
            }

            [$pdf, $code, $transport] = $this->fetchPdf($target, $row, $sale);

            if ($pdf !== null) {
                $this->deliver($row, $lease, self::MODE_COMBINED, $transaction, $sale, $pdf, null, $report, $deadline);

                return false;
            }

            if (! $pastDeadline) {
                $this->failAttempt($row, $lease, (string) $code, $report, [], $deadline);

                return $transport;
            }

            // Tenggat terlewati dan PDF belum didapat: email konfirmasi tanpa lampiran; kode galat PDF dipertahankan sebagai keterangan.
            $this->deliver($row, $lease, self::MODE_CONFIRMATION, $transaction, $sale, null, $code, $report, $deadline);

            return $transport;
        }

        // Outbox belum terkirim (menunggu atau gagal): sebelum tenggat tidak ada pekerjaan, sesudahnya konfirmasi tanpa lampiran.
        if (! $pastDeadline) {
            $this->release($row, $lease, $report);

            return false;
        }

        $this->deliver($row, $lease, self::MODE_CONFIRMATION, $transaction, $sale, null, null, $report, $deadline);

        return false;
    }

    private function followUp(FmsReceiptEmail $row, CarbonInterface $lease, Transaction $transaction, ?FmsOutbox $sale, string $verdict, string $target, FmsReceiptEmailReport $report): bool
    {
        if ($sale === null || $verdict !== FmsReceiptEmailEligibility::VERDICT_PROCEED) {
            // Outbox ternyata belum bernomor kwitansi: menunggu tanpa percobaan (menyembuhkan diri; outbox macet terlihat di halaman Outbox FMS).
            $this->release($row, $lease, $report);

            return false;
        }

        [$pdf, $code, $transport] = $this->fetchPdf($target, $row, $sale);

        if ($pdf === null) {
            $this->failAttempt($row, $lease, (string) $code, $report);

            return $transport;
        }

        $this->deliver($row, $lease, self::MODE_FOLLOW_UP, $transaction, $sale, $pdf, null, $report, null);

        return false;
    }

    // -------------------------------------------------------------------------------------------------------- PDF

    /** @return array{0: VerifiedReceiptPdf|null, 1: string|null, 2: bool} PDF terverifikasi (atau null), kode galat, dan apakah itu masalah transport */
    private function fetchPdf(string $target, FmsReceiptEmail $row, FmsOutbox $sale): array
    {
        $client = FmsClient::forTarget($target);

        if ($client === null) {
            return [null, FmsReceiptEmailCodes::FMS_CLIENT_ERROR, false];
        }

        $result = $client->receiptPdf((int) $row->transaction_id);

        if (! $result->isOk()) {
            $this->pdfTimedOut = $this->pdfTimedOut || $result->code === FmsReceiptEmailCodes::FMS_TIMEOUT;

            return [null, $result->code ?? FmsReceiptEmailCodes::FMS_CLIENT_ERROR, $result->isTransportProblem()];
        }

        $verified = $this->verifier->verify($result, (string) $sale->receipt_number);

        return $verified->ok ? [$verified, null, false] : [null, $verified->code, false];
    }

    // -------------------------------------------------------------------------------------------------------- kirim

    /**
     * Susun email dan kirim sinkron dengan urutan klaim (sudah) -> TANDAI -> kirim -> finalisasi. Penanda dan finalisasi bersyarat sewa:
     * proses yang sewanya hilang tidak mengirim dan tidak menimpa hasil proses lain.
     */
    private function deliver(FmsReceiptEmail $row, CarbonInterface $lease, string $mode, Transaction $transaction, FmsOutbox $sale, ?VerifiedReceiptPdf $pdf, ?string $note, FmsReceiptEmailReport $report, ?CarbonInterface $deadline): void
    {
        // Gagal kirim PERTAMA sesudah fase PDF: hitungan percobaan email mulai dari satu, bukan mewarisi percobaan PDF (satu gangguan SMTP
        // sesaat tepat di tenggat tidak boleh membuat pembeli menunggu 2 jam). Kode galat terakhir menandai fase: kode email = sudah di fase kirim.
        $restart = ! in_array($row->last_error, [FmsReceiptEmailCodes::MAIL_TRANSPORT, FmsReceiptEmailCodes::MAIL_ERROR], true);

        try {
            $number = $mode === self::MODE_CONFIRMATION ? null : (string) $sale->receipt_number;
            $data = $this->builder->dariTransaksi($transaction, $sale, $number);
            $mailable = $this->mailable($mode, $data, $pdf);
        } catch (FmsReceiptEmailDataException $e) {
            $this->failFinal($row, $lease, $e->errorCode, $report);

            return;
        } catch (\Throwable) {
            $this->failAttempt($row, $lease, FmsReceiptEmailCodes::MAIL_ERROR, $report, [], null, $restart);

            return;
        }

        $now = now();
        $query = FmsReceiptEmail::query()->whereKey($row->getKey())->where('locked_until', $lease);

        if ($mode === self::MODE_FOLLOW_UP) {
            $query->where('status', FmsReceiptEmail::STATUS_CONFIRMED)->whereNull('receipt_sent_at');
            $marks = ['receipt_sent_at' => $now, 'receipt_number' => $number];
        } elseif ($mode === self::MODE_COMBINED) {
            $query->where('status', FmsReceiptEmail::STATUS_PENDING)->whereNull('confirmation_sent_at')->whereNull('receipt_sent_at');
            $marks = ['confirmation_sent_at' => $now, 'receipt_sent_at' => $now, 'receipt_number' => $number];
        } else {
            $query->where('status', FmsReceiptEmail::STATUS_PENDING)->whereNull('confirmation_sent_at');
            $marks = ['confirmation_sent_at' => $now];
        }

        // TANDAI dulu: gagal (sewa hilang atau baris sudah berubah) = batal tanpa kirim.
        if ($query->update($marks) !== 1) {
            $report->skippedLocked++;

            return;
        }

        try {
            Mail::to($data->email)->send($mailable);
        } catch (\Throwable $e) {
            // Server MUNGKIN sudah menerima pesan (galat sesudah data terkirim, tanpa penolakan eksplisit): jangan kirim ulang. Penanda
            // dipertahankan dan status maju seperti sapuan pemulihan (KIRIM_TIDAK_PASTI); pembeli paling banyak menerima satu email.
            if ($this->mayHaveBeenAccepted($e)) {
                $this->settleUncertain($row, $lease, $mode !== self::MODE_CONFIRMATION, $report);

                return;
            }

            // Pasti belum diterima: kembalikan penanda lalu jadwalkan ulang. Pesan galat SMTP bisa memuat alamat penerima: hanya
            // golongannya yang disimpan.
            $code = $e instanceof TransportExceptionInterface ? FmsReceiptEmailCodes::MAIL_TRANSPORT : FmsReceiptEmailCodes::MAIL_ERROR;
            $this->failAttempt($row, $lease, $code, $report, array_fill_keys(array_keys($marks), null), $deadline, $restart);

            return;
        }

        $finish = match ($mode) {
            self::MODE_CONFIRMATION => [
                'status' => FmsReceiptEmail::STATUS_CONFIRMED,
                'attempts' => 0,
                // Susulan memulai jadwalnya sendiri; kode galat PDF (bila ada) dipertahankan sebagai keterangan mengapa tanpa lampiran.
                'next_attempt_at' => now()->addSeconds(FmsReceiptEmailBackoff::FOLLOWUP_DELAY_SECONDS),
                'last_error' => $note,
            ],
            default => ['status' => FmsReceiptEmail::STATUS_SENT, 'next_attempt_at' => null, 'last_error' => null],
        };

        // Bersyarat sewa: bila sewa hilang di tengah kirim, sapuan D yang menyelesaikan status (tanpa kirim ulang).
        FmsReceiptEmail::query()->whereKey($row->getKey())->where('locked_until', $lease)->update($finish + ['locked_until' => null]);

        match ($mode) {
            self::MODE_COMBINED => $report->sentCombined++,
            self::MODE_CONFIRMATION => $report->sentConfirmation++,
            default => $report->sentFollowUp++,
        };

        Log::info('fms.receipt_email_sent', ['id' => $row->getKey(), 'mode' => $mode]);
    }

    private function mailable(string $mode, KonfirmasiPendaftaran $data, ?VerifiedReceiptPdf $pdf): Mailable
    {
        return match ($mode) {
            self::MODE_FOLLOW_UP => new KwitansiSusulanMail($data, (string) $pdf?->bytes),
            self::MODE_COMBINED => new PendaftaranTerkonfirmasiMail($data, (string) $pdf?->bytes),
            default => new PendaftaranTerkonfirmasiMail($data, null),
        };
    }

    // -------------------------------------------------------------------------------------------------------- status

    /** Klaim atomik: hasil 1 = pemenang. Mengubah kolom (sewa, percobaan terakhir, attempts + 1) supaya hitungan baris dapat dipercaya. */
    private function claim(int $id, CarbonInterface $now, CarbonInterface $lease): bool
    {
        return FmsReceiptEmail::query()
            ->whereKey($id)
            ->active()
            ->belumDikirim()
            ->sewaBebas($now)
            ->where(fn ($w) => $w->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', $now))
            ->update(['locked_until' => $lease, 'last_attempt_at' => $now, 'attempts' => DB::raw('attempts + 1')]) === 1;
    }

    /**
     * Percobaan gagal: kembalikan penanda ($revert), lalu jadwalkan ulang dengan backoff (dijepit ke $deadline selama email konfirmasi
     * belum terkirim) atau, bila enam percobaan habis, jadikan baris gagal. Bersyarat sewa.
     *
     * @param  array<string, null>  $revert
     * @param  bool  $restartAttempts  gagal kirim email pertama sesudah fase PDF: hitungan percobaan mulai dari satu (jeda 1 menit, bukan jeda percobaan PDF)
     */
    private function failAttempt(FmsReceiptEmail $row, CarbonInterface $lease, string $code, FmsReceiptEmailReport $report, array $revert = [], ?CarbonInterface $deadline = null, bool $restartAttempts = false): void
    {
        $now = now();
        // $row dimuat SESUDAH klaim, jadi attempts sudah termasuk percobaan ini.
        $attempts = $restartAttempts ? 1 : (int) $row->attempts;
        $next = FmsReceiptEmailBackoff::nextAttemptAt($attempts, $now, $deadline);

        if ($next === null) {
            $fields = $revert + ['status' => FmsReceiptEmail::STATUS_FAILED, 'last_error' => $code, 'locked_until' => null, 'next_attempt_at' => null, 'finance_notified_at' => null];
            $report->failed++;
            Log::warning('fms.receipt_email_failed', ['id' => $row->getKey(), 'code' => $code, 'attempts' => $attempts]);
        } else {
            $fields = $revert + ($restartAttempts ? ['attempts' => 1] : []) + ['last_error' => $code, 'locked_until' => null, 'next_attempt_at' => $next];
            $report->retryScheduled++;
            // 404 = kwitansi belum terbit di FMS: keadaan normal beberapa menit pertama, tidak layak peringatan.
            Log::log($code === FmsReceiptEmailCodes::FMS_NOT_FOUND ? 'info' : 'warning', 'fms.receipt_email_failed', ['id' => $row->getKey(), 'code' => $code, 'attempts' => $attempts]);
        }

        FmsReceiptEmail::query()->whereKey($row->getKey())->where('locked_until', $lease)->update($fields);
    }

    /**
     * Apakah server MUNGKIN sudah menerima pesan walau kirim melempar galat? Hanya galat transport SMTP yang datang SESUDAH akhir data
     * (baris "." sendiri) ditulis ke soket, kecuali server membalas kode 4xx atau 5xx (penolakan eksplisit: pesan tidak diterima). Koneksi
     * putus, habis waktu, atau balasan kosong sesudah itu = tidak pasti. Galat sebelum isi pesan (koneksi, TLS, autentikasi, MAIL FROM,
     * RCPT TO, DATA ditolak) dan galat non-transport (render, alamat tidak sah) selalu pasti belum terkirim. Penanda tahap dibaca dari log
     * debug Symfony; isinya memuat alamat penerima, jadi hanya dicocokkan dengan pola dan TIDAK PERNAH disimpan atau dicatat. Tidak ditutup:
     * galat dari pendengar MessageSent yang melempar sesudah transport menerima (aplikasi ini tidak punya pendengar semacam itu).
     */
    private function mayHaveBeenAccepted(\Throwable $e): bool
    {
        if (! $e instanceof TransportException) {
            return false;
        }

        if ($e instanceof UnexpectedResponseException && $e->getCode() >= 400 && $e->getCode() <= 599) {
            return false;
        }

        return preg_match('/^\[[^\]\n]*\] > \.\s*$/m', $e->getDebug()) === 1;
    }

    /** Kolom baris yang hasil kirimnya tidak pasti: status maju TANPA kirim ulang, KIRIM_TIDAK_PASTI, satu pengumuman di ringkasan finance. */
    private function uncertainFields(bool $receiptMarked, CarbonInterface $now): array
    {
        return [
            'status' => $receiptMarked ? FmsReceiptEmail::STATUS_SENT : FmsReceiptEmail::STATUS_CONFIRMED,
            'last_error' => FmsReceiptEmailCodes::MAIL_UNCERTAIN,
            'locked_until' => null,
            'attempts' => 0,
            // Konfirmasi tanpa lampiran yang tidak pasti: kwitansi susulan tetap dijadwalkan (email terpisah).
            'next_attempt_at' => $receiptMarked ? null : $now->copy()->addSeconds(FmsReceiptEmailBackoff::FOLLOWUP_DELAY_SECONDS),
            // Satu kejadian = satu pengumuman di email ringkasan finance.
            'finance_notified_at' => null,
        ];
    }

    /** Hasil kirim tidak pasti (lihat mayHaveBeenAccepted): majukan baris tanpa kirim ulang. Bersyarat sewa. */
    private function settleUncertain(FmsReceiptEmail $row, CarbonInterface $lease, bool $receiptMarked, FmsReceiptEmailReport $report): void
    {
        $won = FmsReceiptEmail::query()->whereKey($row->getKey())->where('locked_until', $lease)->update($this->uncertainFields($receiptMarked, now()));

        if ($won === 1) {
            $report->recovered++;
            Log::warning('fms.receipt_email_failed', ['id' => $row->getKey(), 'code' => FmsReceiptEmailCodes::MAIL_UNCERTAIN, 'attempts' => (int) $row->attempts]);
        }
    }

    /** Baris yang tidak dapat dikerjakan lagi (data rusak atau percobaan habis): gagal, tanpa backoff. */
    private function failFinal(FmsReceiptEmail $row, CarbonInterface $lease, string $code, FmsReceiptEmailReport $report): void
    {
        $won = FmsReceiptEmail::query()->whereKey($row->getKey())->where('locked_until', $lease)->update([
            'status' => FmsReceiptEmail::STATUS_FAILED, 'last_error' => $code, 'locked_until' => null, 'next_attempt_at' => null, 'finance_notified_at' => null,
        ]);

        if ($won === 1) {
            $report->failed++;
            Log::warning('fms.receipt_email_failed', ['id' => $row->getKey(), 'code' => $code, 'attempts' => (int) $row->attempts]);
        }
    }

    /** Transaksi hilang atau tidak lunas: dilewati tanpa email apa pun (tidak ada penerima yang sah). */
    private function skipSilently(FmsReceiptEmail $row, CarbonInterface $lease, string $code, FmsReceiptEmailReport $report): void
    {
        $won = FmsReceiptEmail::query()->whereKey($row->getKey())->where('locked_until', $lease)->update([
            'status' => FmsReceiptEmail::STATUS_SKIPPED, 'last_error' => $code, 'locked_until' => null, 'next_attempt_at' => null,
        ]);

        if ($won === 1) {
            $report->skippedSilently++;
            Log::info('fms.receipt_email_skipped', ['id' => $row->getKey(), 'code' => $code]);
        }
    }

    /** Lepas sewa TANPA percobaan (outbox ternyata belum terkirim): percobaan yang dinaikkan klaim dikembalikan. */
    private function release(FmsReceiptEmail $row, CarbonInterface $lease, FmsReceiptEmailReport $report): void
    {
        $won = FmsReceiptEmail::query()->whereKey($row->getKey())->where('locked_until', $lease)->update([
            'locked_until' => null, 'attempts' => DB::raw('CASE WHEN attempts > 0 THEN attempts - 1 ELSE 0 END'),
        ]);

        if ($won === 1) {
            $report->released++;
        }
    }

    // -------------------------------------------------------------------------------------------------------- kueri

    /**
     * Kandidat bersama (alias e): status aktif, belum ditandai kirim, sewa bebas. $withOutbox menggabung baris outbox 'sale' target
     * kwitansi sebagai alias o (LEFT JOIN: baris outbox yang tidak ada tetap terlihat).
     */
    private function candidates(CarbonInterface $now, bool $withOutbox): QueryBuilder
    {
        $query = DB::table('fms_receipt_emails as e')
            ->whereIn('e.status', FmsReceiptEmail::ACTIVE)
            ->where(function (QueryBuilder $w) {
                $w->where(fn (QueryBuilder $a) => $a->where('e.status', FmsReceiptEmail::STATUS_PENDING)->whereNull('e.confirmation_sent_at'))
                    ->orWhere(fn (QueryBuilder $b) => $b->where('e.status', FmsReceiptEmail::STATUS_CONFIRMED)->whereNull('e.receipt_sent_at'));
            })
            ->where(fn (QueryBuilder $w) => $w->whereNull('e.locked_until')->orWhere('e.locked_until', '<', $now));

        if ($withOutbox) {
            $target = (string) FmsReceiptEmailEligibility::receiptTarget();

            $query->leftJoin('fms_outbox as o', function ($join) use ($target) {
                $join->on('o.transaction_id', '=', 'e.transaction_id')
                    ->where('o.target', '=', $target)
                    ->where('o.kind', '=', FmsOutbox::KIND_SALE)
                    ->where('o.dedupe_key', '=', FmsOutbox::DEDUPE_SALE);
            });
        }

        return $query;
    }
}
