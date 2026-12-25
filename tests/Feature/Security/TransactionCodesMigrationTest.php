<?php

namespace Tests\Feature\Security;

use App\Models\PromoCode;
use App\Models\Transaction;
use App\Models\TransactionCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Paket D (D3): migrasi transaction_codes (aditif) dan isi ulang (backfill) dari transactions.code.
 * Yang diuji: logika backfill-nya (dipanggil langsung), bentuk skema hasil migrasi, dan down() (dijalankan sungguhan
 * oleh SATU tes khusus, tanpa baris data karena DDL meng-commit transaksi tes MySQL, dengan skema dipulihkan di
 * finally). Latihan penuh dengan data (pretend/migrate/rollback) ada di docs/paket-d/D3-LATIHAN-MIGRASI.md.
 */
class TransactionCodesMigrationTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private function migration(): object
    {
        return require base_path('database/migrations/2026_12_13_100000_create_transaction_codes_table.php');
    }

    /** Sisipkan transaksi TANPA lewat Eloquent (meniru baris yang sudah ada sebelum rilis: tidak ada buku kode). */
    private function rawTransaction(int $userId, ?int $courseId, array $attributes = []): int
    {
        return DB::table('transactions')->insertGetId(array_merge([
            'user_id' => $userId,
            'course_id' => $courseId,
            'code' => Transaction::generateCode('TRX'),
            'original_amount' => 150000,
            'amount' => 150000,
            'discount_amount' => 0,
            'status' => 'pending',
            'created_at' => now()->subDays(5),
            'updated_at' => now()->subDays(2),
        ], $attributes));
    }

    public function test_schema_has_the_columns_and_the_unique_index(): void
    {
        $this->assertTrue(Schema::hasTable('transaction_codes'));
        $this->assertTrue(Schema::hasColumns('transaction_codes', [
            'id', 'transaction_id', 'code', 'amount', 'discount_amount', 'promo_code_id', 'settled_at', 'settled_outcome', 'created_at',
        ]));
        $this->assertTrue(Schema::hasColumns('transactions', ['needs_review_at', 'needs_review_note']));
        $this->assertFalse(Schema::hasColumn('transaction_codes', 'updated_at'));

        $indexes = collect(Schema::getIndexes('transaction_codes'));
        $this->assertTrue($indexes->contains(fn ($i) => $i['unique'] && $i['columns'] === ['code']), 'code harus unik');
    }

    public function test_new_columns_are_nullable_so_old_rows_and_old_code_keep_working(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse();

        // INSERT gaya lama (tanpa kolom baru) tetap sah.
        $id = $this->rawTransaction($buyer->id, $course->id);

        $row = DB::table('transactions')->find($id);
        $this->assertNull($row->needs_review_at);
        $this->assertNull($row->needs_review_note);
        $this->assertSame('pending', $row->status, 'ENUM status tidak diubah');
    }

    public function test_backfill_copies_the_active_code_amount_discount_and_promo_of_every_transaction(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse();
        $promo = PromoCode::create([
            'code' => 'HEMAT10', 'slug' => 'hemat10', 'name' => 'Hemat', 'value' => 10, 'is_percentage' => true,
            'is_active' => true, 'start_date' => now()->subDay(), 'end_date' => now()->addDay(),
        ]);
        $plain = $this->rawTransaction($buyer->id, $course->id);
        $discounted = $this->rawTransaction($buyer->id, $course->id, ['amount' => 135000, 'discount_amount' => 15000, 'promo_code_id' => $promo->id]);
        $free = $this->rawTransaction($buyer->id, $course->id, ['amount' => 0, 'discount_amount' => 150000, 'status' => 'paid']);
        DB::table('transaction_codes')->delete();   // keadaan sebelum migrasi: buku kode kosong

        $this->migration()->backfill();

        $this->assertSame(3, TransactionCode::count());
        foreach ([$plain, $discounted, $free] as $id) {
            $tx = DB::table('transactions')->find($id);
            $row = TransactionCode::where('code', $tx->code)->firstOrFail();
            $this->assertSame($id, $row->transaction_id);
            $this->assertSame((int) $tx->amount, (int) $row->amount);
            $this->assertSame((int) $tx->discount_amount, (int) $row->discount_amount);
            $this->assertSame($tx->promo_code_id, $row->promo_code_id);
            $this->assertNull($row->settled_at);
            $this->assertNotNull($row->created_at);
        }
    }

    public function test_backfill_is_safe_to_run_again_and_never_duplicates_or_overwrites(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse();
        $id = $this->rawTransaction($buyer->id, $course->id);
        DB::table('transaction_codes')->delete();

        $this->migration()->backfill();
        $row = TransactionCode::firstOrFail();
        $row->update(['settled_at' => now(), 'settled_outcome' => 'applied']);   // catatan yang dibuat setelah rilis

        $this->migration()->backfill();
        $this->migration()->backfill();

        $this->assertSame(1, TransactionCode::count());
        $this->assertSame('applied', $row->fresh()->settled_outcome, 'backfill ulang tidak boleh menimpa catatan');
        $this->assertSame($id, $row->fresh()->transaction_id);
    }

    public function test_backfill_adds_only_the_missing_codes(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse();
        $a = $this->rawTransaction($buyer->id, $course->id);
        $b = $this->rawTransaction($buyer->id, $course->id);
        DB::table('transaction_codes')->where('transaction_id', $b)->delete();
        $this->assertSame(0, TransactionCode::count(), 'prasyarat: INSERT mentah tidak mengisi buku kode');

        // Kode lama dari transaksi $a (sudah diganti sebelum rilis) tidak ada jejaknya; transaksi baru mengisi buku kode lewat model.
        $c = Transaction::create([
            'user_id' => $buyer->id, 'course_id' => $course->id, 'code' => Transaction::generateCode('TRX'),
            'original_amount' => 1000, 'amount' => 1000, 'discount_amount' => 0, 'status' => 'pending',
        ]);
        $this->assertSame(1, TransactionCode::count());

        $this->migration()->backfill();

        $this->assertSame(3, TransactionCode::count());
        $this->assertSame([$a, $b, $c->id], TransactionCode::orderBy('transaction_id')->pluck('transaction_id')->all());
    }

    public function test_rollback_really_drops_only_the_new_structures_and_migrating_again_restores_them(): void
    {
        // down() DIJALANKAN (bukan membaca teks sumbernya). DDL meng-commit transaksi tes di MySQL, jadi tes ini tidak
        // menyisipkan baris apa pun (tidak ada yang bisa tertinggal) dan selalu memulihkan skema di finally. Urutannya
        // sama dengan `php artisan migrate:rollback --step=2`: migrasi tanda tinjauan dulu, lalu buku kode.
        $codes = $this->migration();
        $review = require base_path('database/migrations/2026_12_13_100100_add_needs_review_to_transactions_table.php');

        $columnsBefore = Schema::getColumnListing('transactions');
        $oldColumns = array_values(array_diff($columnsBefore, ['needs_review_at', 'needs_review_note']));
        $this->assertContains('payment_type', $oldColumns, 'prasyarat: kolom lama ada');
        $this->assertTrue(Schema::hasTable('promo_codes') && Schema::hasTable('promo_code_usage'));

        try {
            $review->down();
            $codes->down();

            $this->assertFalse(Schema::hasTable('transaction_codes'), 'buku kode dibuang');
            $this->assertFalse(Schema::hasColumn('transactions', 'needs_review_at'));
            $this->assertFalse(Schema::hasColumn('transactions', 'needs_review_note'));
            $this->assertSame($oldColumns, Schema::getColumnListing('transactions'), 'hanya dua kolom baru yang hilang; semua kolom lama utuh');
            $this->assertTrue(Schema::hasTable('transactions') && Schema::hasTable('promo_codes') && Schema::hasTable('promo_code_usage'), 'tabel lama utuh');

            // Aman diulang (rollback yang terhenti di tengah lalu dijalankan lagi tidak boleh galat).
            $review->down();
            $codes->down();
        } finally {
            $codes->up();
            $review->up();
        }

        $this->assertTrue(Schema::hasTable('transaction_codes'));
        $this->assertEqualsCanonicalizing($columnsBefore, Schema::getColumnListing('transactions'));
        $this->assertTrue(Schema::hasColumns('transaction_codes', [
            'id', 'transaction_id', 'code', 'amount', 'discount_amount', 'promo_code_id', 'settled_at', 'settled_outcome', 'created_at',
        ]));
    }
}
