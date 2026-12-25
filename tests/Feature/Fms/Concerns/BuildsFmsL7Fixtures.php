<?php

namespace Tests\Feature\Fms\Concerns;

use App\Models\FmsOutbox;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Pembantu tes L-7: baris outbox langsung dengan atribut bebas, admin, dan FMS tiruan BERSTATE yang meniru perilaku yang dijanjikan
 * kontrak bagian 3 (kunci Idempotency dan unik lms_transaction_id). Dipakai bersama FakesFmsServer dan EnsuresFmsL7Schema.
 *
 * Semua nilai jelas palsu (host .example.test, pembeli @example.test).
 */
trait BuildsFmsL7Fixtures
{
    /** Kwitansi yang "ada di FMS tiruan": lms_transaction_id => nomor kwitansi. */
    protected array $fmsReceipts = [];

    /** Jawaban kunci Idempotency yang sudah dikenal FMS tiruan: kunci => ['sha' => ..., 'status' => ..., 'body' => ...]. */
    protected array $fmsKeys = [];

    /** Bila terisi, penjualan BARU (kunci baru, belum ada kwitansi) ditolak 422 dengan reason ini. */
    protected ?string $fmsRejectReason = null;

    protected function adminUser(): User
    {
        return $this->makeUser('admin');
    }

    /** Baris 'sale' langsung (tanpa transaksi nyata). Atribut bebas ditimpa lewat $attributes. */
    protected function outboxRow(array $attributes = []): FmsOutbox
    {
        $transactionId = $attributes['transaction_id'] ?? random_int(100000, 900000);
        $payload = $this->fixturePayload((int) $transactionId, (string) ($attributes['order_id'] ?? 'TRX-UJI-'.$transactionId));
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return FmsOutbox::create(array_merge([
            'transaction_id' => $transactionId,
            'target' => 'staging',
            'kind' => FmsOutbox::KIND_SALE,
            'dedupe_key' => FmsOutbox::DEDUPE_SALE,
            'status' => FmsOutbox::STATUS_NEEDS_REVIEW,
            'alasan_kode' => FmsOutbox::REASON_OVER_LIMIT,
            'alasan_catatan' => 'OVER_LIMIT: uji',
            'order_id' => 'TRX-UJI-'.$transactionId,
            'gross_amount' => 150000,
            'payload_json' => $json,
            'payload_sha256' => hash('sha256', $json),
            'attempts' => 0,
        ], $attributes))->fresh();
    }

    /** Payload penjualan LENGKAP untuk satu kursus (nilai palsu). */
    protected function fixturePayload(int $transactionId, string $orderId, int $gross = 150000, array $overrides = []): array
    {
        return array_replace_recursive([
            'event' => 'sale.paid',
            'source' => 'lms_checkout',
            'lms_transaction_id' => $transactionId,
            'order_id' => $orderId,
            'midtrans_transaction_id' => null,
            'paid_at' => '2027-01-12T14:03:22+07:00',
            'payment_method' => 'qris',
            'gross_amount' => $gross,
            'voucher_code' => null,
            'buyer' => ['name' => 'Pembeli Uji', 'email' => 'pembeli.uji@example.test'],
            'company' => null,
            'items' => [[
                'product_code' => 'EL-UJI-1',
                'lms_course_id' => 1,
                'title' => 'Kursus Uji',
                'list_price' => $gross,
                'discount' => 0,
                'net_amount' => $gross,
                'access_start' => '2027-01-12T14:03:22+07:00',
                'access_end' => '2028-01-12T14:03:22+07:00',
            ]],
        ], $overrides);
    }

    /** Ganti payload beku sebuah baris dengan array ini (sha dihitung ulang). */
    protected function freeze(FmsOutbox $row, array $payload): FmsOutbox
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $row->forceFill(['payload_json' => $json, 'payload_sha256' => hash('sha256', $json)])->save();

        return $row->fresh();
    }

    /**
     * FMS tiruan BERSTATE (menggantikan fakeFms): meniru yang dijanjikan kontrak bagian 3.
     *  - kunci Idempotency 'lms-tx:<id>[:r<n>]' harus berawalan 'lms-tx:<lms_transaction_id di body>' (selain itu 400);
     *  - kunci SAMA dengan isi sama memutar ulang jawaban lama (termasuk 422: kunci tidak berguna sesudah 422); isi beda: 400;
     *  - unik lms_transaction_id: kwitansi sudah ada + isi sama menjawab 200 dengan nomor yang sama (kunci baru ':r<n>'),
     *    dan isi berbeda menjawab 409 LMS_TRANSACTION_CONFLICT; kwitansi TIDAK PERNAH ganda;
     *  - penjualan baru: 422 bila $fmsRejectReason diisi, selain itu 201 dengan nomor kwitansi baru.
     */
    protected function fakeStatefulFms(): void
    {
        $this->fakeFms(function (Request $request, string $target, int $nth) {
            $body = json_decode($request->body(), true) ?: [];
            $key = $this->headerOf($request, 'Idempotency-Key');
            $id = (int) ($body['lms_transaction_id'] ?? 0);
            $sha = hash('sha256', $request->body());

            if (! str_starts_with($key, 'lms-tx:'.$id) || ! preg_match('/^lms-tx:\d+(:r\d+)?$/', $key)) {
                return Http::response(['error' => ['code' => 'IDEMPOTENCY_KEY_MISMATCH']], 400);
            }

            $known = $this->fmsKeys[$target.'|'.$key] ?? null;

            if ($known !== null) {
                if ($known['sha'] !== $sha) {
                    return Http::response(['error' => ['code' => 'IDEMPOTENCY_KEY_REUSED']], 400);
                }

                return Http::response($known['body'], $known['status'], ['Idempotent-Replay' => 'true']);
            }

            [$status, $responseBody] = $this->decideStatefulAnswer($target, $id, $sha);
            $this->fmsKeys[$target.'|'.$key] = ['sha' => $sha, 'status' => $status, 'body' => $responseBody];

            return Http::response($responseBody, $status);
        });
    }

    /** @return array{0: int, 1: array} */
    private function decideStatefulAnswer(string $target, int $lmsTransactionId, string $sha): array
    {
        $slot = $target.'|'.$lmsTransactionId;

        if (isset($this->fmsReceipts[$slot])) {
            $receipt = $this->fmsReceipts[$slot];

            // Kwitansi untuk lms_transaction_id ini sudah ada: isi sama -> 200 nomor yang sama; isi beda -> 409.
            return $receipt['sha'] === $sha
                ? [200, ['data' => ['receipt_number' => $receipt['number']]]]
                : [409, ['error' => ['code' => 'LMS_TRANSACTION_CONFLICT']]];
        }

        if ($this->fmsRejectReason !== null) {
            return [422, ['error' => ['code' => 'VALIDATION_FAILED', 'reason' => $this->fmsRejectReason]]];
        }

        $number = sprintf('LMS-2027-%06d', count($this->fmsReceipts) + 1);
        $this->fmsReceipts[$slot] = ['number' => $number, 'sha' => $sha];

        return [201, ['data' => ['receipt_number' => $number]]];
    }

    /** Jumlah kwitansi yang ada di FMS tiruan untuk sebuah target. */
    protected function fmsReceiptCount(string $target = 'staging'): int
    {
        return count(array_filter(array_keys($this->fmsReceipts), fn (string $slot) => str_starts_with($slot, $target.'|')));
    }

    /** Kunci Idempotency semua permintaan yang sampai ke sebuah target, berurutan. */
    protected function fmsKeysSentTo(string $target = 'staging'): array
    {
        return array_values(array_map(
            fn (array $entry) => $this->headerOf($entry['request'], 'Idempotency-Key'),
            array_filter($this->fmsRequests, fn (array $entry) => $entry['target'] === $target),
        ));
    }
}
