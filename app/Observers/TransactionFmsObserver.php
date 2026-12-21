<?php

namespace App\Observers;

use App\Models\Transaction;
use App\Services\Fms\FmsOutboxWriteException;
use App\Services\Fms\FmsOutboxWriter;
use App\Support\FmsConfig;
use Illuminate\Support\Facades\Log;

/**
 * L-1 (A2): SATU titik yang menulis outbox penjualan FMS, dipasang di service provider (Transaction::observe), BUKAN di
 * Transaction::booted() milik D3. Event `updated` berjalan sinkron di dalam save(), di koneksi dan transaksi DB pemanggil
 * (CheckoutService::applyGatewayStatus: webhook, kode lama, sinkron admin, halaman tunggu/sukses, transactions:reconcile,
 * dan pelunasan manual admin), jadi baris outbox dan status lunas commit atau batal BERSAMA.
 *
 *  (a) status berpindah dari bukan-lunas ke lunas (PAID_STATUSES), nominal ditagih > 0, dan lunas pada/sesudah
 *      FMS_SYNC_START_AT: tulis baris 'sale' per target. Transisi lunas kedua (admin menurunkan lalu melunasi lagi) tidak
 *      menghasilkan baris kedua.
 *  (b) needs_review_at atau needs_review_note berubah pada transaksi lunas yang terisi: pindahkan baris yang belum terkirim ke
 *      perlu_ditinjau dan, untuk penjualan yang sudah terkirim, buat entri tinjauan (A1-b). Lihat FmsOutboxWriter.
 *
 * Syarat keras (galat di sini membatalkan pelunasan dan membuat webhook dijawab 500 padahal uang sudah masuk):
 *  - TANPA jaringan, TANPA job, TANPA ShouldHandleEventsAfterCommit;
 *  - isi data yang cacat (kursus/bundle terhapus, durasi kosong, raw_response aneh, produk tanpa kode) TIDAK melempar galat:
 *    baris perlu_ditinjau atau dilewati dengan peringatan log yang aman (hanya id dan kelas galat);
 *  - hanya galat DATABASE (QueryException, deadlock, koneksi putus) yang naik, di mana pun asalnya (penulisan baris, atau
 *    pembacaan terkunci penyusun payload): tanpa baris outbox, penjualan tidak boleh lunas, dan deadlock sudah membatalkan
 *    transaksi di server sehingga tidak boleh ditelan. Dibungkus FmsOutboxWriteException tanpa SQL/bindings (tanpa data pembeli);
 *  - tabel fms_outbox belum ada (kode terpasang sebelum migrasi): dilewati dengan peringatan SEKALI per proses.
 */
class TransactionFmsObserver
{
    /** Peringatan "tabel belum ada" dicatat sekali per proses (bukan tiap pelunasan). */
    private static bool $warnedMissingTable = false;

    public function __construct(private FmsOutboxWriter $writer) {}

    public function updated(Transaction $transaction): void
    {
        try {
            $this->handle($transaction);
        } catch (\Throwable $e) {
            if (FmsOutboxWriteException::isDatabaseFailure($e)) {
                // Galat database (deadlock, lock wait, koneksi putus, galat tulis) HARUS naik: transaksi pembayaran batal bersama
                // barisnya dan webhook dijawab 500 (Midtrans mengulang). Dibungkus tanpa SQL/bindings: pesan QueryException memuat
                // seluruh payload beku (nama, email, NPWP pembeli) dan dicatat apa adanya oleh pemanggil.
                throw FmsOutboxWriteException::from($e);
            }

            // Hanya id dan kelas galat: pesan galat bisa memuat data pembeli.
            Log::warning('fms.observer_skipped', ['transaction_id' => $transaction->getKey(), 'exception' => $e::class]);
        }
    }

    private function handle(Transaction $transaction): void
    {
        if (! in_array($transaction->status, Transaction::PAID_STATUSES, true)) {
            return;
        }

        // (a) baru berpindah dari bukan-lunas ke lunas (paid <-> success antar status lunas bukan transisi) dan masuk cakupan.
        $sale = $transaction->wasChanged('status')
            && ! in_array((string) $transaction->getOriginal('status'), Transaction::PAID_STATUSES, true)
            && $this->inScope($transaction);

        // (b) D3 menandai (atau menambah catatan) transaksi lunas ini. Dilepas (needs_review_at null) bukan penandaan.
        $review = $transaction->needs_review_at !== null
            && ($transaction->wasChanged('needs_review_at') || $transaction->wasChanged('needs_review_note'));

        if (! ($sale || $review) || ! $this->outboxAvailable()) {
            return;
        }

        if ($sale) {
            $this->writer->recordSale($transaction);
        }

        if ($review) {
            $this->writer->onReviewFlagged($transaction);
        }
    }

    /** Kontrak bagian 2: nominal ditagih > 0 (Rp 0 tidak dikirim) dan lunas pada/sesudah FMS_SYNC_START_AT. */
    private function inScope(Transaction $transaction): bool
    {
        if ((int) $transaction->amount <= 0) {
            return false;
        }

        return $transaction->paidMoment()->greaterThanOrEqualTo(FmsConfig::startAt());
    }

    private function outboxAvailable(): bool
    {
        if (FmsOutboxWriter::tableExists()) {
            return true;
        }

        if (! self::$warnedMissingTable) {
            self::$warnedMissingTable = true;
            Log::warning('fms.outbox_table_missing', ['hint' => 'jalankan php artisan migrate; penjualan lunas dari sekarang tidak tercatat di outbox']);
        }

        return false;
    }

    /** Untuk tes: lupakan peringatan "tabel belum ada" yang sudah dicatat dalam proses ini. */
    public static function forgetWarnings(): void
    {
        self::$warnedMissingTable = false;
    }
}
