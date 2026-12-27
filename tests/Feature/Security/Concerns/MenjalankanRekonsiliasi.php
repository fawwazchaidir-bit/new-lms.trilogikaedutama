<?php

namespace Tests\Feature\Security\Concerns;

use App\Models\Transaction;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * L-17: perkakas bersama tes `transactions:reconcile --ringkas`: Midtrans palsu (API status), pembuat transaksi pending,
 * pemanggil perintah, dan pembaca baris ringkasan. Dipakai bersama BuildsLmsFixtures (makeUser, makeCourse).
 */
trait MenjalankanRekonsiliasi
{
    private const SERVER_KEY = 'SB-Mid-server-test';

    /** order_id => ['http' => int, 'body' => array] atau ['throw' => true]. Tidak terdaftar = 404. */
    private array $behaviors = [];

    /** order_id yang ditanyakan ke Midtrans palsu, berurutan. */
    private array $calls = [];

    /** order_id => dipanggil saat order itu ditanyakan (mis. untuk meniru webhook yang mendahului). */
    private array $onAsk = [];

    private function fakeMidtransStatusApi(): void
    {
        config(['services.midtrans.server_key' => self::SERVER_KEY, 'services.midtrans.is_production' => false]);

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
}
