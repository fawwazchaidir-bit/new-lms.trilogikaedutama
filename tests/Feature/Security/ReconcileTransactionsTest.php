<?php

namespace Tests\Feature\Security;

use App\Models\Enrollment;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\PaymentInvoiceNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Paket D (D3, tes f): `php artisan transactions:reconcile`. Baca-saja secara bawaan; hanya dengan --execute --yes
 * menerapkan settlement/capture yang nominalnya cocok. Midtrans dipalsukan; tidak pernah menghubungi Midtrans nyata.
 */
class ReconcileTransactionsTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const SERVER_KEY = 'SB-Mid-server-test';

    /** order_id => ['http' => int, 'body' => array] atau ['throw' => true]. Tidak terdaftar = 404. */
    private array $behaviors = [];

    /** order_id yang ditanyakan ke Midtrans palsu, berurutan. */
    private array $calls = [];

    private array $urls = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.midtrans.server_key' => self::SERVER_KEY, 'services.midtrans.is_production' => false]);
        Notification::fake();

        Http::fake(function (Request $request) {
            if (! preg_match('#/v2/(.+)/status$#', $request->url(), $m)) {
                return Http::response([], 200);
            }
            $orderId = urldecode($m[1]);
            $this->calls[] = $orderId;
            $this->urls[] = $request->url();

            $behavior = $this->behaviors[$orderId] ?? ['http' => 404, 'body' => ['status_code' => '404', 'status_message' => "Transaction doesn't exist."]];
            if ($behavior['throw'] ?? false) {
                throw new ConnectionException('cURL error 28: Operation timed out');
            }

            return Http::response($behavior['body'], $behavior['http']);
        });
    }

    // ------------------------------------------------------------------ Helper

    private function pending(User $buyer, int $amount, ?string $code = null, array $extra = []): Transaction
    {
        return Transaction::create(array_merge([
            'user_id' => $buyer->id,
            'course_id' => $this->makeCourse(null, ['price' => 150000])->id,
            'code' => $code ?? Transaction::generateCode('TRX'),
            'original_amount' => $amount,
            'amount' => $amount,
            'discount_amount' => 0,
            'status' => 'pending',
            'snap_token' => $amount > 0 ? 'tok' : null,
        ], $extra));
    }

    private function midtrans(string $orderId, string $status, string $gross, array $extra = []): void
    {
        $this->behaviors[$orderId] = ['http' => 200, 'body' => array_merge([
            'status_code' => '200', 'order_id' => $orderId, 'gross_amount' => $gross, 'payment_type' => 'bank_transfer',
            'transaction_status' => $status, 'fraud_status' => 'accept',
        ], $extra)];
    }

    /** Foto isi tabel-tabel yang tidak boleh berubah. */
    private function snapshot(): array
    {
        $tables = ['transactions', 'transaction_codes', 'enrollments', 'promo_codes', 'promo_code_usage', 'users', 'notifications', 'jobs'];
        $snap = [];
        foreach ($tables as $table) {
            $snap[$table] = md5(DB::table($table)->orderBy('id')->get()->toJson());
        }

        return $snap;
    }

    private function reconcile(array $options = []): array
    {
        $options += ['--delay-ms' => 0];
        $code = Artisan::call('transactions:reconcile', $options);

        return [$code, Artisan::output()];
    }

    /** Skenario lengkap: satu transaksi untuk tiap kemungkinan hasil. */
    private function scenario(): array
    {
        $buyer = $this->makeUser('student');
        $buyer->forceFill(['name' => 'Peserta Rahasia Tujuh', 'email' => 'rahasia.peserta7@example.test'])->save();
        $this->makeUser('admin');

        $t = [];
        $t['cocok'] = $this->pending($buyer, 150000);
        $this->midtrans($t['cocok']->code, 'settlement', '150000.00');

        $t['selisih'] = $this->pending($buyer, 150000);
        $this->midtrans($t['selisih']->code, 'settlement', '100000.00');

        $t['lebih'] = $this->pending($buyer, 150000);       // dibayar LEBIH: tetap tidak diterapkan otomatis
        $this->midtrans($t['lebih']->code, 'settlement', '160000.00');

        $t['tidak_ada'] = $this->pending($buyer, 90000);   // Midtrans: 404

        $t['masih'] = $this->pending($buyer, 200000);
        $this->midtrans($t['masih']->code, 'pending', '200000.00');

        $t['expire'] = $this->pending($buyer, 120000);
        $this->midtrans($t['expire']->code, 'expire', '120000.00');

        $t['galat'] = $this->pending($buyer, 80000);
        $this->behaviors[$t['galat']->code] = ['http' => 500, 'body' => ['message' => 'internal error']];

        $t['capture'] = $this->pending($buyer, 60000);
        $this->midtrans($t['capture']->code, 'capture', '60000.00');

        $t['challenge'] = $this->pending($buyer, 70000);
        $this->midtrans($t['challenge']->code, 'capture', '70000.00', ['fraud_status' => 'challenge']);

        $t['gratis'] = $this->pending($buyer, 0);                         // tanpa Midtrans
        $t['lama'] = $this->pending($buyer, 150000);                      // > 60 hari
        Transaction::whereKey($t['lama']->id)->update(['created_at' => now()->subDays(61)]);
        $this->midtrans($t['lama']->code, 'settlement', '150000.00');
        $t['lunas'] = $this->pending($buyer, 150000, null, ['status' => 'paid']);   // bukan pending

        return [$buyer, $t];
    }

    // ------------------------------------------------------------------ (f) tanpa --execute

    public function test_f_dry_run_prints_the_table_changes_nothing_and_shows_no_personal_data(): void
    {
        [$buyer, $t] = $this->scenario();
        $before = $this->snapshot();
        $writes = [];
        DB::listen(function ($query) use (&$writes) {
            if (preg_match('/^\s*(insert|update|delete|replace|alter|drop|create|truncate)\b/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });

        [$exit, $out] = $this->reconcile();

        $this->assertSame(0, $exit);
        $this->assertSame([], $writes, 'dry-run tidak boleh menulis apa pun ke database');
        $this->assertSame($before, $this->snapshot());
        Notification::assertNothingSent();

        foreach (['cocok', 'selisih', 'lebih', 'tidak_ada', 'masih', 'expire', 'galat', 'capture', 'challenge'] as $key) {
            $this->assertStringContainsString($t[$key]->code, $out, "kode transaksi '{$key}' harus tercetak");
        }
        foreach (['gratis', 'lama', 'lunas'] as $key) {
            $this->assertStringNotContainsString($t[$key]->code, $out, "'{$key}' tidak termasuk daftar periksa");
        }
        $this->assertEqualsCanonicalizing(
            [$t['cocok']->code, $t['selisih']->code, $t['lebih']->code, $t['tidak_ada']->code, $t['masih']->code, $t['expire']->code, $t['galat']->code, $t['capture']->code, $t['challenge']->code],
            $this->calls,
            'hanya transaksi pending <= 60 hari dan bernominal > 0 yang ditanyakan'
        );

        // Tanpa data pribadi.
        foreach ([$buyer->email, $buyer->name, 'Peserta Rahasia', 'rahasia.peserta7'] as $secret) {
            $this->assertStringNotContainsString($secret, $out);
        }
        $this->assertStringNotContainsString((string) config('services.midtrans.server_key'), $out);

        // Kolom yang diminta + hasil tiap kategori.
        foreach (['Kode transaksi', 'Nominal LMS', 'Status Midtrans', 'Nominal Midtrans', 'Selisih'] as $header) {
            $this->assertStringContainsString($header, $out);
        }
        $this->assertStringContainsString('tidak ditemukan di Midtrans', $out);
        $this->assertStringContainsString('lunas-cocok', $out);
        $this->assertStringContainsString('lunas-selisih', $out);
        $this->assertStringContainsString('masih-pending', $out);
        $this->assertStringContainsString('galat', $out);
        $this->assertStringContainsString('DRY-RUN', $out);
        $this->assertStringContainsString('-50.000', $out, 'selisih nominal Midtrans - LMS untuk yang lunas tetapi beda');
        $this->assertStringContainsString('+10.000', $out);
        $this->assertStringContainsString('api.sandbox.midtrans.com', $this->urls[0], 'mengikuti mode di config');
    }

    public function test_f_summary_counts_each_category_and_totals_the_amounts(): void
    {
        [, $t] = $this->scenario();

        [, $out] = $this->reconcile();

        $this->assertMatchesRegularExpression('/Diperiksa\D+9\b/', $out);
        $this->assertMatchesRegularExpression('/lunas-cocok\s*:\s*2 transaksi\s*,?\s*Rp 210\.000/', $out);   // 150.000 + capture 60.000
        $this->assertMatchesRegularExpression('/lunas-selisih\s*:\s*2 transaksi\s*,?\s*Rp 300\.000/', $out);
        $this->assertMatchesRegularExpression('/tidak-ditemukan\s*:\s*1 transaksi\s*,?\s*Rp 90\.000/', $out);
        $this->assertMatchesRegularExpression('/masih-pending\s*:\s*2 transaksi/', $out); // pending + capture challenge
        $this->assertMatchesRegularExpression('/galat\s*:\s*1 transaksi/', $out);
        $this->assertStringContainsString('--execute --yes', $out, 'petunjuk langkah berikutnya');
    }

    public function test_f_yes_without_execute_is_still_a_dry_run(): void
    {
        [$buyer, $t] = $this->scenario();
        $before = $this->snapshot();

        [$exit, $out] = $this->reconcile(['--yes' => true]);

        $this->assertSame(0, $exit);
        $this->assertSame($before, $this->snapshot());
        $this->assertStringContainsString('DRY-RUN', $out);
        $this->assertSame('pending', $t['cocok']->fresh()->status);
    }

    // ------------------------------------------------------------------ (f) dengan --execute

    public function test_f_execute_without_yes_is_refused_and_does_nothing(): void
    {
        $this->scenario();
        $before = $this->snapshot();

        [$exit, $out] = $this->reconcile(['--execute' => true]);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('--yes', $out);
        $this->assertSame($before, $this->snapshot());
        $this->assertSame([], $this->calls, 'ditolak sebelum menghubungi Midtrans');
    }

    public function test_f_execute_applies_only_settlements_whose_amount_matches_and_is_idempotent(): void
    {
        [$buyer, $t] = $this->scenario();

        [$exit, $out] = $this->reconcile(['--execute' => true, '--yes' => true]);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('EXECUTE', $out);

        // Hanya dua yang cocok (settlement 150.000 dan capture-accept 60.000) menjadi lunas, lewat jalur biasa.
        foreach (['cocok', 'capture'] as $key) {
            $fresh = $t[$key]->fresh();
            $this->assertSame('paid', $fresh->status, $key);
            $this->assertSame($t[$key]->course_id, Enrollment::where('user_id', $buyer->id)->where('course_id', $t[$key]->course_id)->value('course_id'));
        }
        $this->assertSame(2, Enrollment::where('user_id', $buyer->id)->count());
        Notification::assertSentToTimes($buyer, PaymentInvoiceNotification::class, 2);

        // Sisanya hanya dilaporkan: tidak ada perubahan status, tanda, maupun akses.
        foreach (['selisih', 'lebih', 'tidak_ada', 'masih', 'expire', 'galat', 'challenge', 'gratis'] as $key) {
            $fresh = $t[$key]->fresh();
            $this->assertSame('pending', $fresh->status, $key);
            $this->assertNull($fresh->needs_review_at, $key);
        }
        $this->assertSame('pending', $t['lama']->fresh()->status);

        // Jalankan lagi: yang sudah lunas tidak lagi pending, jadi tidak diperiksa ulang dan tidak ada efek ganda.
        $this->calls = [];
        [, $second] = $this->reconcile(['--execute' => true, '--yes' => true]);

        $this->assertNotContains($t['cocok']->code, $this->calls);
        $this->assertSame(2, Enrollment::where('user_id', $buyer->id)->count());
        Notification::assertSentToTimes($buyer, PaymentInvoiceNotification::class, 2);
    }

    // ------------------------------------------------------------------ Batas, kegagalan, rate limit

    public function test_limit_is_respected_and_a_cursor_is_offered_for_the_rest(): void
    {
        $buyer = $this->makeUser('student');
        $txs = [];
        for ($i = 0; $i < 5; $i++) {
            $txs[] = $this->pending($buyer, 100000 + $i);
        }

        [, $out] = $this->reconcile(['--limit' => 2]);

        $this->assertSame([$txs[0]->code, $txs[1]->code], $this->calls, 'urutan deterministik (id naik)');
        $this->assertStringContainsString('--after-id='.$txs[1]->id, $out);

        $this->calls = [];
        [, $out2] = $this->reconcile(['--limit' => 10, '--after-id' => $txs[1]->id]);
        $this->assertSame([$txs[2]->code, $txs[3]->code, $txs[4]->code], $this->calls);
        $this->assertStringNotContainsString('--after-id=', $out2);
    }

    public function test_connection_error_for_one_transaction_does_not_stop_the_others(): void
    {
        $buyer = $this->makeUser('student');
        $a = $this->pending($buyer, 100000);
        $b = $this->pending($buyer, 110000);
        $c = $this->pending($buyer, 120000);
        $this->midtrans($a->code, 'settlement', '100000.00');
        $this->behaviors[$b->code] = ['throw' => true];
        $this->midtrans($c->code, 'settlement', '120000.00');

        [$exit, $out] = $this->reconcile();

        $this->assertSame(0, $exit);
        $this->assertSame([$a->code, $b->code, $c->code], $this->calls);
        $this->assertMatchesRegularExpression('/lunas-cocok\s*:\s*2 transaksi/', $out);
        $this->assertMatchesRegularExpression('/galat\s*:\s*1 transaksi/', $out);
        $this->assertStringNotContainsString('cURL error', $out, 'pesan galat mentah tidak dicetak');
    }

    public function test_rate_limit_stops_the_run_cleanly_and_says_where_to_continue(): void
    {
        $buyer = $this->makeUser('student');
        $a = $this->pending($buyer, 100000);
        $b = $this->pending($buyer, 110000);
        $c = $this->pending($buyer, 120000);
        $this->midtrans($a->code, 'settlement', '100000.00');
        $this->behaviors[$b->code] = ['http' => 429, 'body' => ['message' => 'Too many requests']];
        $before = $this->snapshot();

        [$exit, $out] = $this->reconcile(['--execute' => true, '--yes' => true]);

        $this->assertSame(1, $exit, 'tidak tuntas');
        $this->assertSame([$a->code, $b->code], $this->calls, 'berhenti di 429; yang ketiga tidak ditanyakan');
        $this->assertStringContainsString('dibatasi', $out);
        $this->assertStringContainsString('--after-id='.$a->id, $out);
        $this->assertSame('paid', $a->fresh()->status, 'yang sudah dikonfirmasi sebelum berhenti tetap diterapkan');
        $this->assertSame('pending', $c->fresh()->status);
    }

    public function test_too_many_consecutive_errors_abort_the_run(): void
    {
        $buyer = $this->makeUser('student');
        for ($i = 0; $i < 8; $i++) {
            $tx = $this->pending($buyer, 100000 + $i);
            $this->behaviors[$tx->code] = ['http' => 401, 'body' => ['status_message' => 'Access denied']];
        }

        [$exit, $out] = $this->reconcile(['--max-errors' => 3]);

        $this->assertSame(1, $exit);
        $this->assertCount(3, $this->calls);
        $this->assertStringContainsString('kunci server', $out);
    }

    public function test_refuses_to_run_without_a_server_key(): void
    {
        config(['services.midtrans.server_key' => '']);
        $this->pending($this->makeUser('student'), 100000);

        [$exit, $out] = $this->reconcile();

        $this->assertSame(1, $exit);
        $this->assertSame([], $this->calls);
        $this->assertStringContainsString('MIDTRANS_SERVER_KEY', $out);
    }

    // ------------------------------------------------------------------ Kode lama

    public function test_old_codes_are_not_checked_by_default_but_can_be_with_the_option(): void
    {
        $buyer = $this->makeUser('student');
        $this->makeUser('admin');
        $trx = $this->pending($buyer, 150000);
        $oldCode = $trx->code;
        $trx->update(['code' => Transaction::generateCode('TRX'), 'amount' => 135000]);   // kode berganti: yang lama masuk buku kode
        $activeCode = $trx->code;
        $this->midtrans($oldCode, 'settlement', '150000.00');

        [, $out] = $this->reconcile();
        $this->assertSame([$activeCode], $this->calls, 'bawaan: hanya kode aktif');
        $this->assertStringNotContainsString($oldCode, $out);

        $this->calls = [];
        [, $out] = $this->reconcile(['--include-old-codes' => true]);
        $this->assertEqualsCanonicalizing([$activeCode, $oldCode], $this->calls);
        $this->assertStringContainsString($oldCode, $out);
        $this->assertStringContainsString('lunas-cocok', $out);
        $this->assertSame('pending', $trx->fresh()->status, 'tanpa --execute tidak ada perubahan');

        [, $out] = $this->reconcile(['--include-old-codes' => true, '--execute' => true, '--yes' => true]);
        $fresh = $trx->fresh();
        $this->assertSame('paid', $fresh->status);
        $this->assertSame(150000, (int) $fresh->amount, 'dilunasi lewat kode lama dengan nominalnya sendiri');
        $this->assertSame(1, Enrollment::where('user_id', $buyer->id)->count());
    }

    public function test_two_settled_codes_of_one_transaction_are_reported_as_double_and_not_applied(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->pending($buyer, 150000);
        $oldCode = $trx->code;
        $trx->update(['code' => Transaction::generateCode('TRX'), 'amount' => 135000]);
        $this->midtrans($oldCode, 'settlement', '150000.00');
        $this->midtrans($trx->code, 'settlement', '135000.00');

        [, $out] = $this->reconcile(['--include-old-codes' => true, '--execute' => true, '--yes' => true]);

        $this->assertStringContainsString('lunas-ganda', $out);
        $this->assertSame('pending', $trx->fresh()->status, 'uang masuk dua kali: tidak diterapkan otomatis, pemilik memutuskan');
        $this->assertSame(0, Enrollment::count());
    }
}
