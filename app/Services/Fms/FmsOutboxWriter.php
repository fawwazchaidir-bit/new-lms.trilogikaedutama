<?php

namespace App\Services\Fms;

use App\Models\FmsOutbox;
use App\Models\Transaction;
use App\Models\TransactionCode;
use App\Support\FmsConfig;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * L-1: satu-satunya penulis baris outbox (tabel fms_outbox). HANYA menulis ke database: tidak ada jaringan, tidak ada job.
 * Dipanggil observer Transaction (di dalam transaksi DB pembayaran) dan pengirim (pemeriksaan ulang sebelum kirim).
 *
 *  - recordSale()        : transaksi baru lunas -> satu baris 'sale' per target (idempoten: tidak pernah baris kedua);
 *  - onReviewFlagged()   : D3 menandai transaksi lunas (needs_review_at / needs_review_note): baris yang belum terkirim pindah
 *                          ke perlu_ditinjau, dan untuk penjualan yang SUDAH terkirim dibuat entri tinjauan 'review' (A1-b);
 *  - recheckBeforeSend() : pemeriksaan ulang sebelum kirim; baris yang kini memenuhi alasan perlu_ditinjau tidak dikirim.
 *
 * Alasan (alasan_kode) bila lebih dari satu berlaku: yang berprioritas tertinggi (FmsOutbox::REASON_PRIORITY) menjadi
 * alasan_kode; SEMUA alasan dicatat di alasan_catatan. Catatan tidak pernah memuat data pribadi pembeli.
 */
class FmsOutboxWriter
{
    /** Panjang kolom: nilai yang lebih panjang dipotong supaya tidak pernah menjadi galat penulisan yang menggagalkan pelunasan. */
    private const MAX_TARGET = 20;

    private const MAX_ORDER_ID = 100;

    private const MAX_NOTE = 1000;

    public function __construct(private SalePayloadBuilder $builder) {}

    /** Tabel fms_outbox ada? (kode terpasang sebelum migrasi: pelunasan tetap jalan tanpa baris outbox). */
    public static function tableExists(): bool
    {
        return Schema::hasTable('fms_outbox');
    }

    // ------------------------------------------------------------------------------------------------------------------ (a)

    /**
     * Transaksi baru berpindah ke lunas: tulis baris 'sale' untuk SETIAP target yang barisnya dibuat (FmsConfig::targets()).
     * Yang sudah punya baris dilewati (transisi lunas kedua sesudah admin menurunkan status tidak membuat baris kedua).
     *
     * @return int jumlah baris yang dibuat
     */
    public function recordSale(Transaction $transaction): int
    {
        $targets = array_values(array_filter(FmsConfig::targets(), fn (string $target) => $target !== '' && strlen($target) <= self::MAX_TARGET));

        if ($targets === []) {
            return 0;
        }

        $existing = FmsOutbox::sales()->where('transaction_id', $transaction->getKey())->whereIn('target', $targets)->pluck('target')->all();
        $missing = array_values(array_diff($targets, $existing));

        if ($missing === []) {
            return 0;
        }

        $result = $this->safeBuild($transaction);
        $reasons = $result->reasons;
        $duplicates = $this->duplicateCodes($transaction);

        foreach ($this->stateReasons($transaction, $duplicates, true) as $code => $note) {
            $reasons[$code] = $note;
        }

        $code = $reasons === [] ? null : FmsOutbox::highestPriorityReason(array_keys($reasons));
        $hold = $reasons !== [];
        $created = 0;

        foreach ($missing as $target) {
            $row = $this->createOnce(
                ['transaction_id' => $transaction->getKey(), 'target' => $target, 'dedupe_key' => FmsOutbox::DEDUPE_SALE],
                [
                    'kind' => FmsOutbox::KIND_SALE,
                    'status' => $hold ? FmsOutbox::STATUS_NEEDS_REVIEW : FmsOutbox::STATUS_PENDING,
                    'alasan_kode' => $code,
                    'alasan_catatan' => $hold ? $this->describe($reasons) : null,
                    'order_id' => Str::limit($result->orderId, self::MAX_ORDER_ID, ''),
                    'midtrans_transaction_id' => $result->midtransTransactionId === null ? null : Str::limit($result->midtransTransactionId, 100, ''),
                    'gross_amount' => max(0, $result->grossAmount),
                    'payload_json' => $result->json,
                    'payload_sha256' => $result->payloadSha256(),
                    'attempts' => 0,
                    'next_attempt_at' => $hold ? null : now(),
                ]
            );

            if ($row !== null && $row->wasRecentlyCreated) {
                $created++;
            }
        }

        return $created;
    }

    // ------------------------------------------------------------------------------------------------------------------ (b)

    /**
     * D3 menandai transaksi LUNAS perlu tinjauan (needs_review_at terisi atau catatannya bertambah):
     *
     *  (b1) baris 'sale' yang belum terkirim (menunggu, gagal) dipindah ke perlu_ditinjau (DUPLICATE_PAYMENT bila ada kode
     *       berstatus duplikat di transaction_codes, selain itu NEEDS_REVIEW); baris yang sudah perlu_ditinjau karena alasan
     *       kita sendiri (belum pernah dikirim) digabung alasannya;
     *  (b2) A1-b: bila ada penjualan yang SUDAH terkirim (atau sedang dikirim), dibuat entri 'review' yang tidak pernah
     *       dikirim: satu per kode duplikat (dedupe_key 'dup:<kode>', alasan DUPLICATE_PAYMENT, berisi kode yang dibayar dan
     *       nominalnya) dan satu per BARIS catatan perlu tinjauan lain (dedupe_key 'review:<sha1 baris>', NEEDS_REVIEW).
     *
     * Baris 'sale' yang sudah terkirim TIDAK ditarik atau diubah. Idempoten: dipanggil berulang untuk keadaan yang sama tidak
     * mengubah apa pun.
     */
    public function onReviewFlagged(Transaction $transaction): void
    {
        $sales = FmsOutbox::sales()->where('transaction_id', $transaction->getKey())->orderBy('id')->lockForUpdate()->get();

        if ($sales->isEmpty()) {
            return;
        }

        $duplicates = $this->duplicateCodes($transaction);
        $reasons = $this->stateReasons($transaction, $duplicates, false);
        $delivered = false;

        foreach ($sales as $row) {
            if (in_array($row->status, [FmsOutbox::STATUS_PENDING, FmsOutbox::STATUS_FAILED], true)) {
                // Sedang dikirim pengirim saat ini (klaim masih berlaku): bisa saja sudah sampai ke FMS, jadi entri tinjauan
                // tetap dibuat di bawah supaya pembayaran ganda itu tidak luput.
                $delivered = $delivered || ($row->locked_until !== null && $row->locked_until->isFuture());
                $this->hold($row, $reasons);
            } elseif ($row->status === FmsOutbox::STATUS_NEEDS_REVIEW && (int) $row->attempts === 0) {
                $this->mergeReasons($row, $reasons);
            } else {
                // terkirim, atau ditolak FMS (422): sudah diterima/diproses FMS, tidak diubah.
                $delivered = true;
            }
        }

        if ($delivered) {
            $this->recordReviewEntries($transaction, $sales->first(fn (FmsOutbox $row) => $row->status === FmsOutbox::STATUS_SENT) ?? $sales->first(), $duplicates);
        }
    }

    /**
     * A1-b: entri tinjauan internal (kind 'review', target '*', tidak pernah dikirim) untuk uang yang masuk SESUDAH penjualan
     * terkirim. Nominal pembayaran ganda: lihat duplicateAmount().
     *
     * @param  Collection<int, TransactionCode>  $duplicates
     */
    private function recordReviewEntries(Transaction $transaction, FmsOutbox $sale, Collection $duplicates): void
    {
        foreach ($duplicates as $code) {
            $amount = $this->duplicateAmount($transaction, $code);

            $this->createOnce(
                ['transaction_id' => $transaction->getKey(), 'target' => FmsOutbox::TARGET_REVIEW, 'dedupe_key' => 'dup:'.Str::limit((string) $code->code, 90, '')],
                [
                    'kind' => FmsOutbox::KIND_REVIEW,
                    'status' => FmsOutbox::STATUS_NEEDS_REVIEW,
                    'alasan_kode' => FmsOutbox::REASON_DUPLICATE_PAYMENT,
                    'alasan_catatan' => sprintf(
                        'Pembayaran ganda: kode %s (Rp %s) juga lunas di Midtrans sesudah transaksi dilunasi lewat kode %s. Tidak dikirim ke FMS; refund lewat Midtrans oleh finance.',
                        $code->code, number_format($amount, 0, ',', '.'), $sale->order_id
                    ),
                    'order_id' => Str::limit((string) $code->code, self::MAX_ORDER_ID, ''),
                    'gross_amount' => $amount,
                    'attempts' => 0,
                ]
            );
        }

        // Satu entri per BARIS catatan: needs_review_note bertambah terus (tiap penandaan D3 menambah satu baris), jadi kunci yang
        // dihitung dari gabungan seluruh sisa catatan berubah pada tiap penandaan baru dan mengulang kejadian lama sebagai entri baru.
        foreach ($this->residualNoteLines($transaction, $duplicates) as $line) {
            $this->createOnce(
                ['transaction_id' => $transaction->getKey(), 'target' => FmsOutbox::TARGET_REVIEW, 'dedupe_key' => 'review:'.sha1($line)],
                [
                    'kind' => FmsOutbox::KIND_REVIEW,
                    'status' => FmsOutbox::STATUS_NEEDS_REVIEW,
                    'alasan_kode' => FmsOutbox::REASON_NEEDS_REVIEW,
                    'alasan_catatan' => Str::limit('Transaksi bertanda perlu tinjauan sesudah penjualan terkirim: '.self::safeNote($line), self::MAX_NOTE, ''),
                    'order_id' => Str::limit((string) $sale->order_id, self::MAX_ORDER_ID, ''),
                    'gross_amount' => (int) $sale->gross_amount,
                    'attempts' => 0,
                ]
            );
        }
    }

    // ------------------------------------------------------------------------------------------------------ pemeriksaan ulang

    /**
     * Pemeriksaan ulang SEBELUM kirim (dipanggil pengirim untuk baris 'sale' berstatus menunggu). Baris yang kini memenuhi
     * alasan perlu_ditinjau (transaksi ditandai D3 sesudah baris dibuat, pembayaran ganda, pelunasan manual, di atas batas,
     * atau transaksi tidak lagi lunas) TIDAK dikirim melainkan dipindah ke perlu_ditinjau.
     *
     * Transaksi yang sudah tidak ada tidak menghalangi: payload beku adalah penjualan yang memang terjadi.
     *
     * @return bool true bila baris boleh dikirim
     */
    public function recheckBeforeSend(FmsOutbox $row): bool
    {
        if (! $row->isSale() || $row->status !== FmsOutbox::STATUS_PENDING) {
            return false;
        }

        $reasons = $this->reasonsBeforeSend($row);

        if ($reasons === []) {
            return true;
        }

        $this->hold($row, $reasons);

        return false;
    }

    /**
     * Alasan yang kini menahan baris 'sale' (kosong = boleh dikirim). HANYA MEMBACA: dipakai recheckBeforeSend() dan perintah
     * fms:send-outbox --dry-run, yang tidak boleh mengubah baris apa pun.
     *
     * @return array<string, string> alasan_kode => catatan
     */
    public function reasonsBeforeSend(FmsOutbox $row): array
    {
        $transaction = Transaction::find($row->transaction_id);
        $reasons = [];

        if ($transaction !== null) {
            $duplicates = $this->duplicateCodes($transaction);
            $reasons = $this->stateReasons($transaction, $duplicates, true);

            if (! $transaction->isPaid()) {
                $reasons += [FmsOutbox::REASON_NEEDS_REVIEW => 'transaksi tidak lagi berstatus lunas saat akan dikirim'];
            }
        }

        if ((int) $row->gross_amount > FmsConfig::orderLimit()) {
            $reasons[FmsOutbox::REASON_OVER_LIMIT] = sprintf('nominal Rp %s di atas batas Rp %s', number_format((int) $row->gross_amount, 0, ',', '.'), number_format(FmsConfig::orderLimit(), 0, ',', '.'));
        }

        // Payload beku hilang atau berubah sejak dibekukan: yang dikirim harus byte yang sama dengan yang diperiksa admin.
        if ((string) $row->payload_json === '' || ! hash_equals((string) $row->payload_sha256, hash('sha256', (string) $row->payload_json))) {
            $note = 'payload beku tidak ada atau tidak cocok dengan payload_sha256; tidak dikirim';
            $reasons[FmsOutbox::REASON_NEEDS_REVIEW] = isset($reasons[FmsOutbox::REASON_NEEDS_REVIEW]) ? $reasons[FmsOutbox::REASON_NEEDS_REVIEW].'; '.$note : $note;
        }

        return $reasons;
    }

    /** Tahan sebuah baris 'sale' yang belum terkirim di perlu_ditinjau dengan alasan yang diberikan pengirim (mis. payload rusak). */
    public function holdPending(FmsOutbox $row, string $code, string $note): void
    {
        $this->hold($row, [$code => $note]);
    }

    // ------------------------------------------------------------------------------------------------------------- pembantu

    /**
     * Susun payload; galat ISI DATA (cacat, kursus terhapus, format aneh) menjadi baris perlu_ditinjau tanpa payload, bukan
     * pelunasan yang gagal (D4). Galat DATABASE tidak termasuk: penyusun payload membaca dan mengunci enrollment di dalam
     * transaksi pembayaran, dan bila galat itu deadlock (SQLSTATE 40001) InnoDB sudah membatalkan SELURUH transaksi. Menelannya
     * membuat sisa pelunasan (akses, kuota promo, tanda settled) berjalan permanen di luar transaksi sementara statusnya tetap
     * pending. Maka galat database naik (observer membungkusnya bersih, FmsOutboxWriteException) dan pelunasan batal.
     */
    private function safeBuild(Transaction $transaction): SalePayloadResult
    {
        try {
            return $this->builder->build($transaction);
        } catch (\Throwable $e) {
            if (FmsOutboxWriteException::isDatabaseFailure($e)) {
                throw $e;
            }

            // Hanya kelas galat: pesannya bisa memuat data pembeli atau potongan SQL.
            Log::warning('fms.payload_failed', ['transaction_id' => $transaction->getKey(), 'exception' => $e::class]);

            return new SalePayloadResult(
                null,
                null,
                (string) $transaction->code,
                null,
                max(0, (int) $transaction->amount),
                [FmsOutbox::REASON_NEEDS_REVIEW => 'payload tidak dapat disusun karena galat data ('.class_basename($e).')'],
            );
        }
    }

    /**
     * Alasan yang berasal dari KEADAAN transaksi (bukan dari isi payload).
     *
     * @param  Collection<int, TransactionCode>  $duplicates
     * @return array<string, string> alasan_kode => catatan
     */
    private function stateReasons(Transaction $transaction, Collection $duplicates, bool $withManual): array
    {
        $reasons = [];

        if ($duplicates->isNotEmpty()) {
            $reasons[FmsOutbox::REASON_DUPLICATE_PAYMENT] = 'pembayaran ganda lewat kode '.$duplicates->pluck('code')->implode(', ');
        }

        if ($transaction->needs_review_at !== null) {
            $note = $duplicates->isEmpty() ? ': '.self::safeNote((string) $transaction->needs_review_note) : '';
            $reasons[FmsOutbox::REASON_NEEDS_REVIEW] = 'transaksi bertanda perlu tinjauan (D3)'.$note;
        }

        if ($withManual && $transaction->payment_type === 'manual') {
            $reasons[FmsOutbox::REASON_MANUAL_PAYMENT] = 'pelunasan manual oleh admin (tanpa settlement Midtrans); menunggu keputusan finance';
        }

        return $reasons;
    }

    /**
     * Nominal (rupiah bulat) uang yang masuk lewat kode duplikat. D3 hanya menuliskan nominal yang DILAPORKAN Midtrans ke teks
     * catatan ("kode X juga lunas di Midtrans Rp N"), bukan ke kolom, jadi angka itu dibaca dari catatan (uang yang sungguh
     * masuk, yang harus dikembalikan finance). Bila catatan tidak bisa dibaca, dipakai nominal yang ditagih untuk kode itu:
     * transaction_codes.amount saat kode terbit (rupiah bulat, seperti yang ditagih Snap). Keduanya hanya DIBACA.
     */
    private function duplicateAmount(Transaction $transaction, TransactionCode $code): int
    {
        $pattern = '/kode '.preg_quote((string) $code->code, '/').' juga lunas di Midtrans Rp ([0-9]+(?:\.[0-9]{3})*(?:,[0-9]{1,2})?)/u';

        if (preg_match($pattern, (string) $transaction->needs_review_note, $match) === 1) {
            $reported = (int) round((float) str_replace(',', '.', str_replace('.', '', $match[1])));

            if ($reported > 0) {
                return $reported;
            }
        }

        return intdiv(max(0, Transaction::snapCents($code->amount)), 100);
    }

    /** Kode transaksi ini yang ditandai D3 sebagai pembayaran ganda (hanya dibaca). */
    private function duplicateCodes(Transaction $transaction): Collection
    {
        return TransactionCode::where('transaction_id', $transaction->getKey())
            ->where('settled_outcome', TransactionCode::OUTCOME_DUPLICATE)
            ->orderBy('id')
            ->get();
    }

    /**
     * Baris catatan needs_review_note yang TIDAK menjelaskan kode duplikat mana pun (mis. nominal tidak cocok, kuota promo):
     * itulah yang masuk entri 'review:<sha1 baris>', satu per baris (baris identik, mis. penandaan yang sama dua kali pada menit
     * yang sama, hanya sekali). Baris "Selesai ditinjau" bukan penandaan.
     *
     * @param  Collection<int, TransactionCode>  $duplicates
     * @return list<string>
     */
    private function residualNoteLines(Transaction $transaction, Collection $duplicates): array
    {
        $codes = $duplicates->pluck('code')->filter()->all();
        $lines = preg_split('/\R/', (string) $transaction->needs_review_note) ?: [];
        $residual = [];

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '' || Str::contains($line, 'Selesai ditinjau oleh admin') || ($codes !== [] && Str::contains($line, $codes))) {
                continue;
            }

            $residual[] = $line;
        }

        return array_values(array_unique($residual));
    }

    /** @param  array<string, string>  $reasons */
    private function hold(FmsOutbox $row, array $reasons): void
    {
        $row->forceFill([
            'status' => FmsOutbox::STATUS_NEEDS_REVIEW,
            'alasan_kode' => FmsOutbox::highestPriorityReason(array_keys($reasons)) ?? FmsOutbox::REASON_NEEDS_REVIEW,
            'alasan_catatan' => $this->describe($reasons),
            'next_attempt_at' => null,
            'locked_until' => null,
        ])->save();
    }

    /** Gabungkan alasan baru ke baris perlu_ditinjau buatan kita (belum pernah dikirim) tanpa menggandakan catatan. */
    private function mergeReasons(FmsOutbox $row, array $reasons): void
    {
        $codes = array_values(array_unique(array_merge($row->alasan_kode ? [$row->alasan_kode] : [], array_keys($reasons))));
        $newCode = FmsOutbox::highestPriorityReason($codes) ?? $row->alasan_kode;

        $note = (string) $row->alasan_catatan;
        foreach ($reasons as $code => $text) {
            $line = $code.': '.$text;

            if (! Str::contains($note, $line)) {
                $note = $note === '' ? $line : $note.'; '.$line;
            }
        }
        $note = Str::limit($note, self::MAX_NOTE, '');

        if ($newCode !== $row->alasan_kode || $note !== (string) $row->alasan_catatan) {
            $row->forceFill(['alasan_kode' => $newCode, 'alasan_catatan' => $note])->save();
        }
    }

    /** @param  array<string, string>  $reasons  alasan_kode => catatan; urutan catatan mengikuti prioritas */
    private function describe(array $reasons): string
    {
        $parts = [];

        foreach (array_merge(FmsOutbox::REASON_PRIORITY, array_diff(array_keys($reasons), FmsOutbox::REASON_PRIORITY)) as $code) {
            if (isset($reasons[$code])) {
                $parts[] = $code.': '.$reasons[$code];
            }
        }

        return Str::limit(implode('; ', $parts), self::MAX_NOTE, '');
    }

    /**
     * Sisipkan baris bila kuncinya belum ada; kunci yang sudah ada tidak diubah dan tidak pernah memicu galat unik (dua
     * penulis serentak: yang kalah membaca baris pemenang).
     *
     * @param  array<string, mixed>  $keys
     * @param  array<string, mixed>  $values
     */
    private function createOnce(array $keys, array $values): ?FmsOutbox
    {
        $found = FmsOutbox::where($keys)->first();

        if ($found !== null) {
            return $found;
        }

        try {
            return FmsOutbox::create($keys + $values);
        } catch (UniqueConstraintViolationException) {
            return FmsOutbox::where($keys)->first();
        }
    }

    /** Salinan catatan yang aman: satu baris, tanpa alamat email, dipotong. */
    private static function safeNote(string $note): string
    {
        $note = preg_replace('/[\w.+\-]+@[\w\-]+(\.[\w\-]+)+/u', '[email]', $note) ?? '';
        $note = trim((string) preg_replace('/\s+/u', ' ', $note));

        return Str::limit($note, 500, '');
    }
}
