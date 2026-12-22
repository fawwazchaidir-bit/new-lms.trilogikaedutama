<?php

namespace App\Services\Fms;

use App\Models\Course;
use App\Models\FmsOutbox;
use App\Models\Transaction;
use App\Support\BundleSplitter;
use App\Support\FmsConfig;
use Illuminate\Support\Collection;

/**
 * L-1 (D5): menyusun payload penjualan FMS (kontrak docs/KONTRAK-INTEGRASI-LMS-FMS-v1.md bagian 3) dari sebuah transaksi LMS
 * yang baru lunas. HANYA MEMBACA database: tidak menulis, tidak memakai jaringan, tidak memberi akses.
 *
 * Aturan isi (kontrak bagian 3):
 *  - order_id            : raw_response.order_id = kode yang BENAR-BENAR dibayar (kode lama atau aktif); cadangan transactions.code
 *                          (pelunasan manual tidak punya order Midtrans);
 *  - midtrans_transaction_id : raw_response.transaction_id (null bila tidak ada, termasuk pelunasan manual);
 *  - gross_amount        : rupiah bulat dari raw_response.gross_amount (teks desimal "299000.00") = yang DITAGIH Midtrans untuk
 *                          kode itu, BUKAN transactions.amount mentah (harga 99.999,50 ditagih 99.999). Pelunasan manual:
 *                          (int) transactions.amount;
 *  - paid_at             : Transaction::paidMoment() (saat observer berjalan kolom paid_at belum terisi) dalam WIB (+07:00);
 *  - payment_method      : transactions.payment_type apa adanya;
 *  - items               : satu per kursus. Kursus tunggal: satu item. Bundle: BundleSplitter (fungsi yang sama dengan item_details
 *                          Midtrans) membagi list_total = gross_amount + discount_amount untuk list_price dan discount_amount untuk
 *                          discount; net_amount = list_price - discount, sehingga jumlah net_amount SELALU = gross_amount.
 *                          Periode akses dari AccessPeriodCalculator (sama dengan expires_at hasil grantByPurchase).
 *
 * Hal yang membuat baris outbox perlu_ditinjau dan ditemukan di sini (hasilnya di SalePayloadResult::$reasons):
 * OVER_LIMIT, PRODUCT_CODE_MISSING, ACCESS_PERIOD_MISSING, BUNDLE_SPLIT_INVALID, dan GROSS_AMOUNT_INVALID. Payload tetap disusun
 * bila bisa supaya admin melihat apa yang akan dikirim; tanpa kursus/bundle (terhapus) payload null.
 *
 * Catatan alasan tidak pernah memuat data pribadi (hanya id kursus, nominal, dan kode tetap).
 */
class SalePayloadBuilder
{
    public const TIMEZONE = 'Asia/Jakarta';

    /** Batas wajar nominal (rupiah): nilai di atas ini dianggap rusak dan tidak ditulis ke kolom bigint. */
    private const MAX_AMOUNT = 1_000_000_000_000_000;

    public function __construct(private AccessPeriodCalculator $periods) {}

    /**
     * Payload untuk transaksi yang BARU lunas (observer): periode akses dari keadaan enrollment SEBELUM pemberian akses
     * (AccessPeriodCalculator). Tanda tangan ini TIDAK berubah: tes lama membuat subkelas yang menimpanya, dan menambah parameter
     * pada induk akan menjadi galat fatal "must be compatible". Perilaku baru ada di buildUsing().
     */
    public function build(Transaction $transaction): SalePayloadResult
    {
        return $this->buildUsing($transaction, $this->periods);
    }

    /**
     * L-7: pembangun yang SAMA untuk semua jalur (observer, backfill, pembangunan ulang saat Lepas/Kirim ulang), dengan sumber
     * periode akses yang berbeda. Isi payload, urutan kunci, pembagian bundle, dan alasan perlu_ditinjau satu-satunya sumber.
     *
     * Item berperiode cadangan (AccessPeriod::fallback, hanya dari PostPurchasePeriodResolver) membuat hasilnya membawa alasan
     * ACCESS_PERIOD_MISSING dan usedFallbackPeriod: finance harus menyetujuinya sebelum baris dikirim (kontrak bagian 7).
     */
    public function buildUsing(Transaction $transaction, AccessPeriodSource $periods): SalePayloadResult
    {
        $reasons = [];
        $notes = [];
        $usedFallback = false;
        $raw = is_array($transaction->raw_response) ? $transaction->raw_response : [];
        $manual = $transaction->payment_type === 'manual';
        $billed = max(0, (int) $transaction->amount); // yang ditagih transaksi: Snap menagih rupiah bulat (terpotong)

        // --- order_id, midtrans_transaction_id, gross_amount ---------------------------------------------------------------
        $orderId = $manual ? (string) $transaction->code : (self::text($raw['order_id'] ?? null) ?? (string) $transaction->code);
        $midtransId = $manual ? null : self::text($raw['transaction_id'] ?? null);

        if ($manual) {
            $gross = $billed;
        } else {
            $rawGross = self::rupiah($raw['gross_amount'] ?? null);

            if ($rawGross === null) {
                $gross = $billed;
                $reasons[FmsOutbox::REASON_GROSS_AMOUNT_INVALID] = 'nominal Midtrans tidak ada atau tidak terbaca di data pembayaran; dipakai nominal ditagih transaksi';
            } else {
                $gross = $rawGross;

                if (Transaction::cents($raw['gross_amount']) !== Transaction::snapCents($transaction->amount)) {
                    $reasons[FmsOutbox::REASON_GROSS_AMOUNT_INVALID] = sprintf(
                        'nominal Midtrans Rp %s berbeda dari nominal ditagih transaksi Rp %s',
                        self::format($rawGross), self::format($billed)
                    );
                }
            }
        }

        // L-5: di atas batas e-meterai TIDAK menolak pembeli; hanya menandai baris outbox.
        if ($gross > FmsConfig::orderLimit()) {
            $reasons[FmsOutbox::REASON_OVER_LIMIT] = sprintf(
                'nominal Rp %s di atas batas Rp %s (e-meterai ditangani finance)',
                self::format($gross), self::format(FmsConfig::orderLimit())
            );
        }

        // --- item (kursus) --------------------------------------------------------------------------------------------------
        $courses = $this->courses($transaction);

        if ($courses->isEmpty()) {
            $reasons[FmsOutbox::REASON_PRODUCT_CODE_MISSING] = 'kursus atau bundle transaksi tidak ditemukan (terhapus?); payload tidak dapat disusun';

            return new SalePayloadResult(null, null, $orderId, $midtransId, $gross, $reasons, $notes, $usedFallback);
        }

        $discount = max(0, (int) round((float) $transaction->discount_amount));
        $count = $courses->count();
        $listPrices = BundleSplitter::split($gross + $discount, $count);
        $discounts = BundleSplitter::split($discount, $count);

        $items = [];
        $missingCodes = [];
        $missingPeriods = [];
        $negative = false;

        foreach ($courses->values() as $index => $course) {
            $productCode = trim((string) $course->fms_product_code);
            $period = $periods->periodFor($transaction, $course);
            $net = $listPrices[$index] - $discounts[$index];

            if ($productCode === '') {
                $missingCodes[] = '#'.$course->getKey();
            }
            if (! $period->isComputable()) {
                $missingPeriods[] = '#'.$course->getKey().' ('.$period->problem.')';
            }
            if ($period->note !== null) {
                $notes[] = 'kursus #'.$course->getKey().': '.$period->note;
            }
            $usedFallback = $usedFallback || $period->fallback;
            if ($net < 0) {
                $negative = true;
            }

            $items[] = [
                'product_code' => $productCode === '' ? null : $productCode,
                'lms_course_id' => (int) $course->getKey(),
                'title' => (string) $course->title,
                'list_price' => $listPrices[$index],
                'discount' => $discounts[$index],
                'net_amount' => $net,
                'access_start' => $period->start === null ? null : self::iso($period->start),
                'access_end' => $period->end === null ? null : self::iso($period->end),
            ];
        }

        if ($missingCodes !== []) {
            $reasons[FmsOutbox::REASON_PRODUCT_CODE_MISSING] = 'kursus '.implode(', ', $missingCodes).' belum punya kode produk FMS';
        }
        if ($missingPeriods !== []) {
            $reasons[FmsOutbox::REASON_ACCESS_PERIOD_MISSING] = 'periode akses tidak dapat dihitung untuk kursus '.implode(', ', $missingPeriods);
        }
        if ($usedFallback) {
            $note = 'periode akses memakai aturan cadangan (tanggal bayar sampai tanggal bayar + 365 hari); perlu persetujuan finance';
            $reasons[FmsOutbox::REASON_ACCESS_PERIOD_MISSING] = isset($reasons[FmsOutbox::REASON_ACCESS_PERIOD_MISSING])
                ? $reasons[FmsOutbox::REASON_ACCESS_PERIOD_MISSING].'; '.$note
                : $note;
        }
        if ($negative) {
            $reasons[FmsOutbox::REASON_BUNDLE_SPLIT_INVALID] = 'pembagian harga bundle menghasilkan nilai negatif pada satu item';
        }

        $payload = [
            'event' => 'sale.paid',
            'source' => 'lms_checkout',
            'lms_transaction_id' => (int) $transaction->getKey(),
            'order_id' => $orderId,
            'midtrans_transaction_id' => $midtransId,
            'paid_at' => self::iso($transaction->paidMoment()),
            'payment_method' => self::text($transaction->payment_type),
            'gross_amount' => $gross,
            'voucher_code' => $transaction->promo_code_id ? self::text($transaction->promoCode?->code) : null,
            'buyer' => [
                'name' => (string) $transaction->user->name,
                'email' => (string) $transaction->user->email,
            ],
            'company' => $transaction->invoice_requested ? [
                'is_company_paid' => true,
                'name' => $transaction->company_name,
                'npwp' => $transaction->company_npwp,
            ] : null,
            'items' => $items,
        ];

        // Byte persis yang dibekukan di outbox dan dikirim ke FMS (payload_sha256 membuktikannya). Urutan kunci = contoh kontrak.
        $json = self::encode($payload);

        return new SalePayloadResult($payload, $json, $orderId, $midtransId, $gross, $reasons, $notes, $usedFallback);
    }

    /**
     * Serialisasi payload beku: SATU-SATUNYA tempat bendera JSON ditentukan (pembangun, pembangunan ulang, dan retensi K-U2 yang
     * menulis ulang payload memakai bendera yang sama, supaya byte tidak berubah selain yang sengaja diubah).
     *
     * @param  array<string, mixed>  $payload
     */
    public static function encode(array $payload): string
    {
        return json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }

    /**
     * Kursus yang dibeli, dalam urutan yang sama dengan item_details bundle di CheckoutService (relasi bundle->courses).
     *
     * @return Collection<int, Course>
     */
    private function courses(Transaction $transaction): Collection
    {
        if ($transaction->bundle_id) {
            return $transaction->bundle ? $transaction->bundle->courses()->get() : new Collection;
        }

        if ($transaction->course_id) {
            $course = $transaction->course;

            return $course ? new Collection([$course]) : new Collection;
        }

        return new Collection;
    }

    /** ISO 8601 dalam WIB ("2027-01-12T14:03:22+07:00"). */
    private static function iso(\DateTimeInterface $moment): string
    {
        return \Illuminate\Support\Carbon::instance($moment)->setTimezone(self::TIMEZONE)->format('c');
    }

    /** Teks tak kosong atau null. */
    private static function text(mixed $value): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /** Rupiah bulat dari angka atau teks desimal ("299000.00"); null bila bukan angka, negatif, atau tidak wajar besarnya. */
    private static function rupiah(mixed $value): ?int
    {
        if (! is_numeric($value)) {
            return null;
        }

        $number = (float) $value;

        if ($number < 0 || $number > self::MAX_AMOUNT) {
            return null;
        }

        return (int) round($number);
    }

    private static function format(int $amount): string
    {
        return number_format($amount, 0, ',', '.');
    }
}
