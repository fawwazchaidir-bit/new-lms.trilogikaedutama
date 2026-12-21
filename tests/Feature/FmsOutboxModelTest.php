<?php

namespace Tests\Feature;

use App\Models\FmsOutbox;
use App\Models\Transaction;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-1 (D2): skema dan model fms_outbox. Observer, pengirim, dan halaman admin dibangun di atasnya pada langkah lain;
 * di sini yang dijaga hanya bentuk datanya: kolom, keunikan (transaksi, target, dedupe_key), konstanta, byte payload yang
 * tidak berubah, dan baris yang selamat dari penghapusan transaksi.
 */
class FmsOutboxModelTest extends TestCase
{
    use BuildsLmsFixtures;
    use RefreshDatabase;

    private function row(int $transactionId, array $attributes = []): FmsOutbox
    {
        return FmsOutbox::create(array_merge([
            'transaction_id' => $transactionId,
            'target' => 'staging',
            'order_id' => 'TRX-ORDER-'.$transactionId,
            'gross_amount' => 299000,
        ], $attributes));
    }

    public function test_tabel_memiliki_semua_kolom_yang_dirancang(): void
    {
        $this->assertSame('fms_outbox', (new FmsOutbox)->getTable());
        $this->assertTrue(Schema::hasColumns('fms_outbox', [
            'id', 'transaction_id', 'target', 'kind', 'dedupe_key', 'status', 'alasan_kode', 'alasan_catatan', 'order_id',
            'midtrans_transaction_id', 'gross_amount', 'payload_json', 'payload_sha256', 'attempts', 'next_attempt_at',
            'last_attempt_at', 'locked_until', 'last_http_status', 'last_reason', 'last_error', 'receipt_number', 'sent_at',
            'created_at', 'updated_at',
        ]));
    }

    public function test_bawaan_baris_baru_adalah_penjualan_menunggu_tanpa_percobaan(): void
    {
        $row = $this->row(1)->fresh();

        $this->assertSame(FmsOutbox::KIND_SALE, $row->kind);
        $this->assertSame('sale', $row->dedupe_key);
        $this->assertSame(FmsOutbox::STATUS_PENDING, $row->status);
        $this->assertSame(0, $row->attempts);
        $this->assertNull($row->alasan_kode);
        $this->assertNull($row->payload_json);
        $this->assertNull($row->next_attempt_at);
        $this->assertNull($row->locked_until);
        $this->assertNull($row->sent_at);
        $this->assertTrue($row->isSale());
        $this->assertFalse($row->isReview());
    }

    public function test_unik_per_transaksi_target_dan_dedupe_key(): void
    {
        $this->row(10);

        // Kunci yang sama persis ditolak database (bukan hanya oleh kode).
        try {
            $this->row(10);
            $this->fail('baris kedua dengan kunci sama harus ditolak');
        } catch (UniqueConstraintViolationException) {
            $this->assertSame(1, FmsOutbox::count());
        }

        // Target lain, kunci lain, atau transaksi lain sah.
        $this->row(10, ['target' => 'produksi']);
        $this->row(10, ['kind' => FmsOutbox::KIND_REVIEW, 'target' => FmsOutbox::TARGET_REVIEW, 'dedupe_key' => 'dup:TRX-KEDUA', 'status' => FmsOutbox::STATUS_NEEDS_REVIEW]);
        $this->row(10, ['kind' => FmsOutbox::KIND_REVIEW, 'target' => FmsOutbox::TARGET_REVIEW, 'dedupe_key' => 'dup:TRX-KETIGA', 'status' => FmsOutbox::STATUS_NEEDS_REVIEW]);
        $this->row(11);

        $this->assertSame(5, FmsOutbox::count());

        // Entri tinjauan dengan kunci yang sama juga unik.
        $this->expectException(UniqueConstraintViolationException::class);
        $this->row(10, ['kind' => FmsOutbox::KIND_REVIEW, 'target' => FmsOutbox::TARGET_REVIEW, 'dedupe_key' => 'dup:TRX-KEDUA']);
    }

    public function test_updateOrCreate_pada_kunci_unik_idempoten(): void
    {
        $first = FmsOutbox::updateOrCreate(
            ['transaction_id' => 5, 'target' => 'staging', 'dedupe_key' => 'sale'],
            ['order_id' => 'TRX-A', 'gross_amount' => 100000]
        );
        $second = FmsOutbox::updateOrCreate(
            ['transaction_id' => 5, 'target' => 'staging', 'dedupe_key' => 'sale'],
            ['order_id' => 'TRX-A', 'gross_amount' => 100000]
        );

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, FmsOutbox::count());
    }

    public function test_payload_beku_tersimpan_byte_demi_byte_tanpa_ditata_ulang(): void
    {
        // Kunci tidak berurutan, spasi ganjil, unicode mentah, garis miring, dan bilangan besar: tipe JSON MySQL akan menata ulang
        // semuanya, padahal yang ditandatangani dan dikirim adalah byte ini.
        $payload = "{\"z\":1,  \"a\": \"Rina Kusuma \u{00e9} / \u{4e2d}\",\"gross_amount\":5000000,\"items\":[ {\"b\":2,\"a\":1} ]}";
        $row = $this->row(20, ['payload_json' => $payload, 'payload_sha256' => hash('sha256', $payload)]);

        $stored = DB::table('fms_outbox')->where('id', $row->id)->value('payload_json');

        $this->assertSame($payload, $stored);
        $this->assertSame(hash('sha256', $payload), FmsOutbox::find($row->id)->payload_sha256);
        $this->assertSame(64, strlen(FmsOutbox::find($row->id)->payload_sha256));
    }

    public function test_nominal_besar_dan_negatif(): void
    {
        $this->assertSame(9000000000, $this->row(30, ['gross_amount' => 9000000000])->fresh()->gross_amount);

        $this->expectException(QueryException::class);
        $this->row(31, ['gross_amount' => -1]);
    }

    public function test_baris_selamat_dari_penghapusan_transaksi_dan_pengguna(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse();
        $transaction = Transaction::create([
            'user_id' => $buyer->id, 'course_id' => $course->id, 'code' => Transaction::generateCode('TRX'),
            'original_amount' => 150000, 'amount' => 150000, 'discount_amount' => 0, 'status' => 'pending',
        ]);
        $row = $this->row($transaction->id, ['order_id' => $transaction->code]);

        $this->assertSame($transaction->id, $row->transaction->id);

        // Menghapus pengguna menghapus transaksinya (cascade yang sudah ada); jejak outbox tidak ikut hilang dan tidak menggagalkan.
        $buyer->delete();

        $this->assertNull(Transaction::find($transaction->id));
        $this->assertNotNull(FmsOutbox::find($row->id), 'jejak uang tidak boleh hilang diam-diam');
        $this->assertNull(FmsOutbox::find($row->id)->transaction);
    }

    public function test_tidak_ada_foreign_key_pada_transaction_id(): void
    {
        $foreign = DB::select(
            'SELECT COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL',
            ['fms_outbox']
        );

        $this->assertSame([], $foreign);
    }

    public function test_indeks_yang_dirancang_ada(): void
    {
        $indexes = collect(Schema::getIndexes('fms_outbox'));

        $this->assertTrue($indexes->contains(fn ($i) => $i['unique'] && $i['columns'] === ['transaction_id', 'target', 'dedupe_key']));
        $this->assertTrue($indexes->contains(fn ($i) => $i['columns'] === ['kind', 'target', 'status', 'next_attempt_at']));
        $this->assertTrue($indexes->contains(fn ($i) => $i['columns'] === ['order_id']));
    }

    public function test_konstanta_status_dan_alasan(): void
    {
        $this->assertSame(['menunggu', 'terkirim', 'gagal', 'perlu_ditinjau'], FmsOutbox::STATUSES);
        $this->assertSame('sale', FmsOutbox::KIND_SALE);
        $this->assertSame('review', FmsOutbox::KIND_REVIEW);
        $this->assertSame('*', FmsOutbox::TARGET_REVIEW);

        $this->assertSame('NEEDS_REVIEW', FmsOutbox::REASON_NEEDS_REVIEW);
        $this->assertSame('DUPLICATE_PAYMENT', FmsOutbox::REASON_DUPLICATE_PAYMENT);
        $this->assertSame('MANUAL_PAYMENT', FmsOutbox::REASON_MANUAL_PAYMENT);
        $this->assertSame('OVER_LIMIT', FmsOutbox::REASON_OVER_LIMIT);
        $this->assertSame('PRODUCT_CODE_MISSING', FmsOutbox::REASON_PRODUCT_CODE_MISSING);
        $this->assertSame('ACCESS_PERIOD_MISSING', FmsOutbox::REASON_ACCESS_PERIOD_MISSING);
        $this->assertSame('BUNDLE_SPLIT_INVALID', FmsOutbox::REASON_BUNDLE_SPLIT_INVALID);
        $this->assertSame('FMS_REJECTED', FmsOutbox::REASON_FMS_REJECTED);
        $this->assertSame(
            ['PERIOD_CLOSED', 'PRODUCT_CODE_UNKNOWN', 'AMOUNT_MISMATCH', 'AMOUNT_OVER_LIMIT', 'ACCESS_PERIOD_INVALID', 'BEFORE_START_DATE'],
            FmsOutbox::FMS_REASONS
        );

        // Semua nilai muat di kolom (string 40) dan tidak ada yang kembar.
        $reasons = array_merge(FmsOutbox::REASON_PRIORITY, [FmsOutbox::REASON_FMS_REJECTED], FmsOutbox::FMS_REASONS);
        $this->assertSame($reasons, array_values(array_unique($reasons)));
        foreach ($reasons as $reason) {
            $this->assertLessThanOrEqual(40, strlen($reason));
        }
    }

    public function test_prioritas_alasan_sesuai_rancangan(): void
    {
        $this->assertSame([
            'DUPLICATE_PAYMENT', 'NEEDS_REVIEW', 'MANUAL_PAYMENT', 'PRODUCT_CODE_MISSING', 'OVER_LIMIT',
            'ACCESS_PERIOD_MISSING', 'BUNDLE_SPLIT_INVALID', 'GROSS_AMOUNT_INVALID',
        ], FmsOutbox::REASON_PRIORITY);

        $this->assertSame('DUPLICATE_PAYMENT', FmsOutbox::highestPriorityReason(['OVER_LIMIT', 'NEEDS_REVIEW', 'DUPLICATE_PAYMENT']));
        $this->assertSame('NEEDS_REVIEW', FmsOutbox::highestPriorityReason(['OVER_LIMIT', 'NEEDS_REVIEW', 'PRODUCT_CODE_MISSING']));
        $this->assertSame('MANUAL_PAYMENT', FmsOutbox::highestPriorityReason(['OVER_LIMIT', 'PRODUCT_CODE_MISSING', 'MANUAL_PAYMENT']));
        $this->assertSame('PRODUCT_CODE_MISSING', FmsOutbox::highestPriorityReason(['BUNDLE_SPLIT_INVALID', 'OVER_LIMIT', 'PRODUCT_CODE_MISSING']));
        $this->assertSame('OVER_LIMIT', FmsOutbox::highestPriorityReason(['BUNDLE_SPLIT_INVALID', 'ACCESS_PERIOD_MISSING', 'OVER_LIMIT']));
        $this->assertSame('ACCESS_PERIOD_MISSING', FmsOutbox::highestPriorityReason(['BUNDLE_SPLIT_INVALID', 'ACCESS_PERIOD_MISSING']));
        $this->assertSame('BUNDLE_SPLIT_INVALID', FmsOutbox::highestPriorityReason(['BUNDLE_SPLIT_INVALID']));
        $this->assertNull(FmsOutbox::highestPriorityReason([]));
        $this->assertNull(FmsOutbox::highestPriorityReason(['TIDAK_DIKENAL']));
    }

    public function test_scope_jenis_dan_status(): void
    {
        $this->row(40);
        $this->row(41, ['status' => FmsOutbox::STATUS_SENT]);
        $this->row(42, ['kind' => FmsOutbox::KIND_REVIEW, 'target' => FmsOutbox::TARGET_REVIEW, 'dedupe_key' => 'dup:X', 'status' => FmsOutbox::STATUS_NEEDS_REVIEW]);

        $this->assertSame(2, FmsOutbox::sales()->count());
        $this->assertSame(1, FmsOutbox::reviews()->count());
        $this->assertSame(1, FmsOutbox::sales()->withStatus(FmsOutbox::STATUS_SENT)->count());
        $this->assertSame(1, FmsOutbox::withStatus(FmsOutbox::STATUS_NEEDS_REVIEW)->count());
    }
}
