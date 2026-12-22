<?php

namespace App\Services\Fms;

use App\Models\Course;
use App\Models\FmsOutbox;
use App\Models\Transaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * L-7: kebijakan TUNGGAL membangun ulang payload sebuah baris 'sale' (tindakan Lepas ke antrean untuk payload yang belum lengkap,
 * dan Kirim ulang manual). HANYA MEMBACA database (tidak menulis, tidak mengunci, tanpa jaringan): hasilnya diterapkan oleh layanan
 * tindakan di dalam transaksinya.
 *
 * Aturan:
 *  1. Pembangun yang SAMA dengan observer (SalePayloadBuilder::buildUsing), dengan sumber periode: periode payload beku bila item itu
 *     sudah punya periode lengkap (periode yang dihitung SEBELUM akses diberikan adalah kebenarannya), selain itu
 *     PostPurchasePeriodResolver (aturan kontrak bagian 7). AccessPeriodCalculator TIDAK dipakai: sesudah akses diberikan ia
 *     menghasilkan periode perpanjangan yang salah.
 *  2. Penjaga identitas: order_id, gross_amount, dan midtrans_transaction_id hasil bangun ulang harus sama dengan kolom baris. Ini
 *     mencegah uang kedua (pembayaran ganda) menjadi kwitansi walau data transaksi berubah.
 *  3. Penjaga komposisi: himpunan kursus pada payload beku harus sama dengan hasil bangun ulang (bundle yang isinya berubah ditolak).
 *  4. paid_at payload beku dipertahankan. Kode produk, judul, nilai, pembeli, dan perusahaan diambil dari data sekarang (admin
 *     mungkin baru mengisi kode produk).
 *  5. Penghalang (ditolak): kursus atau bundle tidak ada, kode produk kosong, bagi bundle tidak sah, periode kosong. Yang dapat
 *     disetujui admin dan tidak menghalangi: OVER_LIMIT dan GROSS_AMOUNT_INVALID; periode cadangan butuh persetujuan eksplisit
 *     (RefreshResult::$usedFallbackPeriod).
 *
 * Galat DATABASE naik (transaksi tindakan batal); galat isi data menjadi hasil gagal 'galat_data' tanpa pesan galat aslinya.
 */
class FmsPayloadRefresher
{
    public function __construct(private SalePayloadBuilder $builder, private PostPurchasePeriodResolver $resolver) {}

    public function refresh(FmsOutbox $row, Transaction $transaction): RefreshResult
    {
        $frozen = $this->frozenPayload($row);
        $frozenItems = $this->itemsByCourse($frozen);

        try {
            $fresh = $this->builder->buildUsing($transaction, $this->source($frozenItems));
        } catch (\Throwable $e) {
            if (FmsOutboxWriteException::isDatabaseFailure($e)) {
                throw $e;
            }

            // Hanya id dan kelas galat: pesan galat bisa memuat data pembeli.
            Log::warning('fms.refresh_failed', ['outbox_id' => $row->getKey(), 'exception' => $e::class]);

            return RefreshResult::failure('galat_data', 'Payload tidak dapat disusun karena galat data ('.class_basename($e).').');
        }

        // Penjaga identitas (pembayaran ganda): yang dikirim harus tetap pembayaran yang dibekukan baris ini.
        $midtrans = $fresh->midtransTransactionId === null ? null : Str::limit($fresh->midtransTransactionId, 100, '');

        if (Str::limit($fresh->orderId, 100, '') !== (string) $row->order_id
            || $fresh->grossAmount !== (int) $row->gross_amount
            || $midtrans !== ($row->midtrans_transaction_id === '' ? null : $row->midtrans_transaction_id)) {
            return RefreshResult::failure('identitas_berubah', 'Kode dibayar atau nominal pada transaksi berbeda dari baris ini; tidak dibangun ulang.');
        }

        if ($fresh->payload === null) {
            return RefreshResult::failure('payload_tidak_lengkap', 'Payload belum lengkap: kursus atau bundle transaksi tidak ditemukan (terhapus?).');
        }

        $payload = $fresh->payload;

        if ($frozenItems !== []) {
            $before = array_keys($frozenItems);
            $after = array_map(fn (array $item) => (int) ($item['lms_course_id'] ?? 0), $payload['items']);
            sort($before);
            sort($after);

            if ($before !== $after) {
                return RefreshResult::failure('komposisi_berubah', 'Daftar kursus pada bundle berbeda dari payload beku; tidak dibangun ulang.');
            }
        }

        $blockers = [];

        if (isset($fresh->reasons[FmsOutbox::REASON_PRODUCT_CODE_MISSING])) {
            $blockers[] = 'kode produk FMS belum diisi pada kursus';
        }
        if (isset($fresh->reasons[FmsOutbox::REASON_BUNDLE_SPLIT_INVALID])) {
            $blockers[] = 'pembagian harga bundle menghasilkan nilai negatif';
        }
        if (! $fresh->usedFallbackPeriod && isset($fresh->reasons[FmsOutbox::REASON_ACCESS_PERIOD_MISSING])) {
            $blockers[] = 'periode akses tidak dapat dihitung';
        }

        if ($blockers !== []) {
            return RefreshResult::failure('payload_tidak_lengkap', 'Payload belum lengkap: '.implode('; ', $blockers).'.');
        }

        // paid_at dibekukan saat pelunasan; perhitungan ulang dapat bergeser (paid_at baru terisi sesudah commit).
        $frozenPaidAt = is_array($frozen) ? trim((string) ($frozen['paid_at'] ?? '')) : '';

        if ($frozenPaidAt !== '') {
            $payload['paid_at'] = $frozenPaidAt;
        }

        $approvable = array_intersect_key($fresh->reasons, array_flip([FmsOutbox::REASON_OVER_LIMIT, FmsOutbox::REASON_GROSS_AMOUNT_INVALID]));

        return RefreshResult::success(SalePayloadBuilder::encode($payload), $approvable, $fresh->usedFallbackPeriod, $fresh->notes);
    }

    /** @return array<string, mixed>|null payload beku yang terbaca, atau null */
    private function frozenPayload(FmsOutbox $row): ?array
    {
        $json = (string) $row->payload_json;

        if ($json === '') {
            return null;
        }

        $payload = json_decode($json, true);

        return is_array($payload) ? $payload : null;
    }

    /**
     * Item payload beku per id kursus.
     *
     * @param  array<string, mixed>|null  $frozen
     * @return array<int, array<string, mixed>>
     */
    private function itemsByCourse(?array $frozen): array
    {
        $items = [];

        foreach ((is_array($frozen) && is_array($frozen['items'] ?? null)) ? $frozen['items'] : [] as $item) {
            if (is_array($item) && (int) ($item['lms_course_id'] ?? 0) > 0) {
                $items[(int) $item['lms_course_id']] = $item;
            }
        }

        return $items;
    }

    /**
     * Sumber periode: periode payload beku untuk kursus yang sudah punya periode lengkap, selain itu aturan pasca-pembelian.
     *
     * @param  array<int, array<string, mixed>>  $frozenItems
     */
    private function source(array $frozenItems): AccessPeriodSource
    {
        return new class($frozenItems, $this->resolver) implements AccessPeriodSource
        {
            /** @param  array<int, array<string, mixed>>  $frozenItems */
            public function __construct(private array $frozenItems, private PostPurchasePeriodResolver $resolver) {}

            public function periodFor(Transaction $transaction, Course $course): AccessPeriod
            {
                $item = $this->frozenItems[(int) $course->getKey()] ?? null;

                if ($item !== null) {
                    try {
                        $start = trim((string) ($item['access_start'] ?? ''));
                        $end = trim((string) ($item['access_end'] ?? ''));

                        if ($start !== '' && $end !== '') {
                            return AccessPeriod::of(Carbon::parse($start), Carbon::parse($end));
                        }
                    } catch (\Throwable) {
                        // format tanggal rusak: dianggap tidak punya periode, dihitung ulang di bawah
                    }
                }

                return $this->resolver->periodFor($transaction, $course);
            }
        };
    }
}
