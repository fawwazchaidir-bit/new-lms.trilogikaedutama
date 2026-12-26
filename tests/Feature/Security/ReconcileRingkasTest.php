<?php

namespace Tests\Feature\Security;

use App\Models\Enrollment;
use App\Models\Transaction;
use App\Models\TransactionCode;
use App\Models\User;
use App\Notifications\PaymentInvoiceNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * L-17 (2.2): `transactions:reconcile --ringkas`, satu baris untuk log cron per jam.
 *
 * Yang dikunci: tepat SATU baris tanpa tabel dan tanpa data pribadi; bentuknya persis contoh pemilik; --execute --yes
 * --ringkas memakai jalur idempoten yang sama dengan webhook; tanpa --execute tidak ada perubahan data; galat
 * validasi tetap tercetak; keluaran bawaan (tanpa --ringkas) tidak berubah (dikunci ReconcileTransactionsTest).
 * Midtrans dipalsukan seluruhnya.
 */
class ReconcileRingkasTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const SERVER_KEY = 'SB-Mid-server-test';

    /** order_id => ['http' => int, 'body' => array] atau ['throw' => true]. Tidak terdaftar = 404. */
    private array $behaviors = [];

    /** order_id yang ditanyakan ke Midtrans palsu, berurutan. */
    private array $calls = [];

    /** order_id => dipanggil saat order itu ditanyakan (mis. untuk meniru webhook yang mendahului). */
    private array $onAsk = [];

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

            if (isset($this->onAsk[$orderId])) {
                ($this->onAsk[$orderId])();
            }

            $behavior = $this->behaviors[$orderId] ?? ['http' => 404, 'body' => ['status_code' => '404', 'status_message' => "Transaction doesn't exist."]];
            if ($behavior['throw'] ?? false) {
                throw new ConnectionException('cURL error 28: Operation timed out');
            }

            return Http::response($behavior['body'], $behavior['http']);
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    // ------------------------------------------------------------------ Helper

    private function pending(User $buyer, int $amount, array $extra = []): Transaction
    {
        return Transaction::create(array_merge([
            'user_id' => $buyer->id,
            'course_id' => $this->makeCourse(null, ['price' => 150000])->id,
            'code' => Transaction::generateCode('TRX'),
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

    private function snapshot(): array
    {
        $snap = [];
        foreach (['transactions', 'transaction_codes', 'enrollments', 'promo_codes', 'users', 'notifications', 'jobs'] as $table) {
            $snap[$table] = md5(DB::table($table)->orderBy('id')->get()->toJson());
        }

        return $snap;
    }

    /** @return array{0: int, 1: string} kode keluar dan keluaran mentah */
    private function reconcile(array $options = []): array
    {
        $options += ['--delay-ms' => 0];
        $code = Artisan::call('transactions:reconcile', $options);

        return [$code, Artisan::output()];
    }

    private function ringkas(array $options = []): array
    {
        return $this->reconcile($options + ['--ringkas' => true]);
    }

    /** Jalan seperti cron: --execute --yes --days=3 --limit=100 --ringkas (opsi tambahan menimpa bawaan). */
    private function cron(array $options = []): array
    {
        return $this->ringkas($options + ['--execute' => true, '--yes' => true, '--days' => 3, '--limit' => 100]);
    }

    /** Skenario lengkap (sama dengan ReconcileTransactionsTest): sembilan kode, tiap hasil ada. */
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
        $t['lebih'] = $this->pending($buyer, 150000);
        $this->midtrans($t['lebih']->code, 'settlement', '160000.00');
        $t['tidak_ada'] = $this->pending($buyer, 90000);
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
        $t['gratis'] = $this->pending($buyer, 0);
        $t['lama'] = $this->pending($buyer, 150000);
        Transaction::whereKey($t['lama']->id)->update(['created_at' => now()->subDays(61)]);
        $this->midtrans($t['lama']->code, 'settlement', '150000.00');
        $t['lunas'] = $this->pending($buyer, 150000, ['status' => 'paid']);

        return [$buyer, $t];
    }

    /** Ambil angka tiap token `nama=nilai` dari baris ringkasan. */
    private function tokens(string $line): array
    {
        preg_match('/WIB reconcile: (.+)$/', trim($line), $m);
        $out = [];
        foreach (explode(' ', $m[1] ?? '') as $pair) {
            [$k, $v] = explode('=', $pair, 2) + [1 => null];
            $out[$k] = $v;
        }

        return $out;
    }

    // ------------------------------------------------------------------ Bentuk baris

    public function test_ringkas_mencetak_tepat_satu_baris_tanpa_tabel_dan_tanpa_data_pribadi(): void
    {
        [$buyer, $t] = $this->scenario();

        [$exit, $out] = $this->ringkas();

        $this->assertSame(0, $exit);
        $this->assertSame(1, substr_count($out, "\n"), 'tepat satu baris, diakhiri satu newline');
        $this->assertStringEndsWith("\n", $out);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2} WIB reconcile: diperiksa=\d+ lunas-cocok-diterapkan=\d+ lunas-selisih=\d+ lunas-ganda=\d+ pending=\d+ ditutup=\d+ tidak-ditemukan=\d+ galat=\d+/', $out);

        // Tanpa tabel, kepala, catatan, atau petunjuk bawaan.
        foreach (['+--', '|', 'Kode transaksi', 'Ringkasan', 'Catatan', 'Rekonsiliasi transaksi pending', 'Mode Midtrans', 'DRY-RUN', 'EXECUTE', 'Rp '] as $needle) {
            $this->assertStringNotContainsString($needle, $out, $needle);
        }

        // Tanpa data pribadi, kode transaksi, maupun kunci server.
        foreach ([$buyer->email, $buyer->name, 'Peserta Rahasia', 'rahasia.peserta7', self::SERVER_KEY] as $secret) {
            $this->assertStringNotContainsString($secret, $out);
        }
        foreach ($t as $trx) {
            $this->assertStringNotContainsString($trx->code, $out);
        }
        $this->assertDoesNotMatchRegularExpression('/user_id|user-id/i', $out);
    }

    public function test_baris_cron_normal_persis_seperti_contoh_pemilik(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-26 03:23:00', 'UTC')); // 10:23 WIB
        $buyer = $this->makeUser('student');
        $expire = $this->pending($buyer, 120000);
        $this->midtrans($expire->code, 'expire', '120000.00');
        for ($i = 0; $i < 4; $i++) {
            $this->pending($buyer, 90000 + $i); // Midtrans tidak mengenal: tidak-ditemukan
        }

        [$exit, $out] = $this->cron();

        $this->assertSame(0, $exit);
        $this->assertSame(
            "2026-12-26 10:23 WIB reconcile: diperiksa=5 lunas-cocok-diterapkan=0 lunas-selisih=0 lunas-ganda=0 pending=0 ditutup=1 tidak-ditemukan=4 galat=0\n",
            $out,
        );
    }

    public function test_waktu_dalam_baris_memakai_wib_walau_zona_aplikasi_utc(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-25 20:30:00', 'UTC')); // melewati tengah malam WIB

        [, $out] = $this->ringkas();

        $this->assertStringStartsWith('2026-12-26 03:30 WIB reconcile: ', $out);
    }

    public function test_tanpa_data_baris_tetap_satu_dan_semua_nol(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-26 03:23:00', 'UTC'));

        [$exit, $out] = $this->cron();

        $this->assertSame(0, $exit);
        $this->assertSame(
            "2026-12-26 10:23 WIB reconcile: diperiksa=0 lunas-cocok-diterapkan=0 lunas-selisih=0 lunas-ganda=0 pending=0 ditutup=0 tidak-ditemukan=0 galat=0\n",
            $out,
        );
    }

    // ------------------------------------------------------------------ Hitungan

    public function test_hitungan_setiap_kategori_pada_skenario_lengkap_dengan_execute(): void
    {
        [, $t] = $this->scenario();

        [, $out] = $this->cron();

        $tokens = $this->tokens($out);
        $this->assertSame('9', $tokens['diperiksa'], 'sama dengan "Diperiksa" di ringkasan bawaan; gratis, > 3 hari, dan yang sudah lunas tidak ikut');
        $this->assertSame('2', $tokens['lunas-cocok-diterapkan']);
        $this->assertSame('2', $tokens['lunas-selisih']);
        $this->assertSame('0', $tokens['lunas-ganda']);
        $this->assertSame('2', $tokens['pending']);
        $this->assertSame('1', $tokens['ditutup']);
        $this->assertSame('1', $tokens['tidak-ditemukan']);
        $this->assertSame('1', $tokens['galat']);
        $this->assertSame(
            ['diperiksa', 'lunas-cocok-diterapkan', 'lunas-selisih', 'lunas-ganda', 'pending', 'ditutup', 'tidak-ditemukan', 'galat'],
            array_keys($tokens),
            'keadaan normal: hanya delapan hitungan, urutannya tetap'
        );
        $this->assertSame('paid', $t['cocok']->fresh()->status);
    }

    public function test_dry_run_menandai_mode_dan_lunas_cocok_belum_diterapkan(): void
    {
        $this->scenario();

        [$exit, $out] = $this->ringkas(['--days' => 3]);

        $this->assertSame(0, $exit);
        $tokens = $this->tokens($out);
        $this->assertSame('0', $tokens['lunas-cocok-diterapkan']);
        $this->assertSame('2', $tokens['lunas-cocok-belum-diterapkan'], 'dry-run tidak boleh tampak seperti "semua baik"');
        $this->assertSame('dry-run', $tokens['mode']);
    }

    public function test_pembayaran_ganda_dihitung_per_baris_kode_dan_tidak_diterapkan(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->pending($buyer, 150000);
        $kodeLama = $trx->code;
        $trx->update(['code' => Transaction::generateCode('TRX')]); // kode lama tercatat di transaction_codes
        $this->midtrans($kodeLama, 'settlement', '150000.00');
        $this->midtrans($trx->code, 'settlement', '150000.00');

        [, $out] = $this->cron();

        $tokens = $this->tokens($out);
        $this->assertSame('2', $tokens['diperiksa']);
        $this->assertSame('2', $tokens['lunas-ganda'], 'dua baris kode untuk satu transaksi');
        $this->assertSame('0', $tokens['lunas-cocok-diterapkan']);
        $this->assertArrayNotHasKey('lunas-cocok-belum-diterapkan', $tokens);
        $this->assertSame('pending', $trx->fresh()->status, 'uang masuk dua kali: tidak diterapkan otomatis');
    }

    public function test_status_lain_dihitung_sebagai_lainnya(): void
    {
        $buyer = $this->makeUser('student');
        $refund = $this->pending($buyer, 150000);
        $this->midtrans($refund->code, 'refund', '150000.00');

        [, $out] = $this->cron();

        $this->assertSame('1', $this->tokens($out)['lainnya']);
    }

    public function test_webhook_yang_mendahului_dihitung_sudah_lunas_bukan_diterapkan(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->pending($buyer, 150000);
        $this->midtrans($trx->code, 'settlement', '150000.00');
        // Selagi cron menunggu jawaban Midtrans, webhook melunasi transaksi yang sama.
        $this->onAsk[$trx->code] = function () use ($trx) {
            Transaction::whereKey($trx->id)->update(['status' => 'paid', 'payment_type' => 'bank_transfer']);
            TransactionCode::where('code', $trx->code)->update(['settled_at' => now(), 'settled_outcome' => TransactionCode::OUTCOME_APPLIED]);
        };

        [$exit, $out] = $this->cron();

        $this->assertSame(0, $exit);
        $tokens = $this->tokens($out);
        $this->assertSame('0', $tokens['lunas-cocok-diterapkan']);
        $this->assertSame('1', $tokens['lunas-cocok-sudah-lunas']);
        $this->assertArrayNotHasKey('lunas-cocok-belum-diterapkan', $tokens);
        Notification::assertNothingSentTo($buyer);
    }

    public function test_batas_limit_ditandai_terpotong(): void
    {
        $buyer = $this->makeUser('student');
        for ($i = 0; $i < 5; $i++) {
            $this->pending($buyer, 100000 + $i);
        }

        [, $out] = $this->cron(['--limit' => 2]);

        $tokens = $this->tokens($out);
        $this->assertSame('2', $tokens['diperiksa']);
        $this->assertSame('ya', $tokens['terpotong'], 'pending 3 hari melebihi batas: sisanya tidak diperiksa jam ini');
    }

    public function test_rate_limit_menghentikan_dengan_kode_keluar_1_dan_tetap_satu_baris(): void
    {
        $buyer = $this->makeUser('student');
        $a = $this->pending($buyer, 100000);
        $b = $this->pending($buyer, 110000);
        $this->midtrans($a->code, 'settlement', '100000.00');
        $this->behaviors[$b->code] = ['http' => 429, 'body' => ['message' => 'Too many requests']];

        [$exit, $out] = $this->cron();

        $this->assertSame(1, $exit, 'kode keluar sama dengan keluaran bawaan: cron/ops bisa melihat kegagalan');
        $this->assertSame(1, substr_count($out, "\n"));
        $this->assertSame('rate-limit', $this->tokens($out)['dihentikan']);
        $this->assertStringNotContainsString('429', $out);
    }

    public function test_galat_beruntun_menghentikan_dengan_kode_keluar_1(): void
    {
        $buyer = $this->makeUser('student');
        foreach ([1, 2, 3] as $i) {
            $trx = $this->pending($buyer, 100000 + $i);
            $this->behaviors[$trx->code] = ['throw' => true];
        }

        [$exit, $out] = $this->ringkas(['--max-errors' => 2, '--days' => 3]);

        $this->assertSame(1, $exit);
        $tokens = $this->tokens($out);
        $this->assertSame('galat-beruntun', $tokens['dihentikan']);
        $this->assertSame('2', $tokens['galat']);
        $this->assertStringNotContainsString('cURL', $out, 'pesan galat mentah tidak dicetak');
    }

    // ------------------------------------------------------------------ Tanpa --execute: tidak ada perubahan

    public function test_tanpa_execute_tidak_ada_perubahan_data_dan_tidak_ada_penulisan(): void
    {
        $this->scenario();
        $before = $this->snapshot();
        $writes = [];
        DB::listen(function ($query) use (&$writes) {
            if (preg_match('/^\s*(insert|update|delete|replace|alter|drop|create|truncate)\b/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });

        [$exit, $out] = $this->ringkas(['--days' => 3]);

        $this->assertSame(0, $exit);
        $this->assertSame([], $writes);
        $this->assertSame($before, $this->snapshot());
        Notification::assertNothingSent();
        $this->assertStringContainsString('mode=dry-run', $out);
    }

    public function test_yes_tanpa_execute_tetap_dry_run(): void
    {
        [, $t] = $this->scenario();

        [, $out] = $this->ringkas(['--yes' => true]);

        $this->assertStringContainsString('mode=dry-run', $out);
        $this->assertSame('pending', $t['cocok']->fresh()->status);
    }

    // ------------------------------------------------------------------ --execute --yes: jalur idempoten yang sama dengan webhook

    public function test_execute_yes_ringkas_menerapkan_lunas_cocok_sekali_dan_run_kedua_tidak_mengulang(): void
    {
        [$buyer, $t] = $this->scenario();

        [$exit] = $this->cron();

        $this->assertSame(0, $exit);
        foreach (['cocok', 'capture'] as $key) {
            $this->assertSame('paid', $t[$key]->fresh()->status, $key);
        }
        $this->assertSame(2, Enrollment::where('user_id', $buyer->id)->count());
        Notification::assertSentToTimes($buyer, PaymentInvoiceNotification::class, 2);

        // Sisanya hanya dilaporkan.
        foreach (['selisih', 'lebih', 'tidak_ada', 'masih', 'expire', 'galat', 'challenge'] as $key) {
            $this->assertSame('pending', $t[$key]->fresh()->status, $key);
        }

        $this->calls = [];
        [, $second] = $this->cron();

        $this->assertNotContains($t['cocok']->code, $this->calls, 'yang sudah lunas tidak lagi pending');
        $this->assertSame('0', $this->tokens($second)['lunas-cocok-diterapkan']);
        $this->assertSame(2, Enrollment::where('user_id', $buyer->id)->count());
        Notification::assertSentToTimes($buyer, PaymentInvoiceNotification::class, 2);
    }

    public function test_tanpa_ringkas_tidak_ada_baris_ringkasan_dan_keluaran_lengkap_tetap_ada(): void
    {
        $this->scenario();

        [, $out] = $this->reconcile(['--execute' => true, '--yes' => true]);

        $this->assertStringContainsString('Ringkasan', $out);
        $this->assertStringContainsString('Kode transaksi', $out);
        $this->assertStringNotContainsString(' WIB reconcile: ', $out);
    }

    // ------------------------------------------------------------------ Galat validasi tetap tercetak

    public function test_execute_tanpa_yes_ditolak_dan_pesannya_tetap_tercetak_walau_ringkas(): void
    {
        $this->scenario();
        $before = $this->snapshot();

        [$exit, $out] = $this->ringkas(['--execute' => true]);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('--yes', $out);
        $this->assertSame($before, $this->snapshot());
        $this->assertSame([], $this->calls);
    }

    public function test_kunci_server_kosong_pesannya_tetap_tercetak_walau_ringkas(): void
    {
        config(['services.midtrans.server_key' => '']);

        [$exit, $out] = $this->ringkas();

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('MIDTRANS_SERVER_KEY kosong', $out);
    }

    // ------------------------------------------------------------------ Keluaran bawaan tidak berubah

    public function test_keluaran_senyap_tidak_bocor_ke_pemanggilan_berikutnya_pada_proses_yang_sama(): void
    {
        $this->scenario();

        [, $ringkas] = $this->ringkas(['--days' => 3]);
        [, $lengkap] = $this->reconcile(['--days' => 3]);

        $this->assertSame(1, substr_count($ringkas, "\n"));
        foreach (['Rekonsiliasi transaksi pending LMS dengan Midtrans', 'Kode transaksi', 'Ringkasan', 'Catatan', 'DRY-RUN'] as $needle) {
            $this->assertStringContainsString($needle, $lengkap, 'panggilan tanpa --ringkas setelah panggilan --ringkas harus tetap lengkap');
        }
    }

    public function test_opsi_ringkas_terdaftar_dengan_deskripsi(): void
    {
        $definition = Artisan::all()['transactions:reconcile']->getDefinition();

        $this->assertTrue($definition->hasOption('ringkas'));
        $this->assertFalse($definition->getOption('ringkas')->acceptValue());
        $this->assertNotSame('', $definition->getOption('ringkas')->getDescription());
    }
}
