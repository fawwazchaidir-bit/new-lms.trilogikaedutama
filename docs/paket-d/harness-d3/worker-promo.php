<?php
// worker-promo.php <transaction_id> <start_epoch_float>  : pasang promo (CheckoutService::applyPromoCode) tepat pada waktu mulai
$ROOT = dirname(__DIR__, 3);
require $ROOT.'/vendor/autoload.php';
$app = require $ROOT.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class); $kernel->bootstrap();
if (!preg_match('/^lms_(br|test)_/', (string) env('DB_DATABASE'))) { fwrite(STDERR, "Berhenti: skrip ini hanya untuk DB latihan (lms_br_*/lms_test_*), bukan DB lain.\n"); exit(1); }
use Illuminate\Support\Facades\Http;
use App\Services\CheckoutService; use App\Models\Transaction;
config(['services.midtrans.server_key' => 'SB-Mid-server-uji', 'services.midtrans.is_production' => false, 'services.midtrans.cancel_superseded' => false]);
class FakeCheckout3 extends CheckoutService { public function requestSnapToken(array $p): string { return 'snap-p-'.uniqid(); } public function cancelGatewayOrder(string $c): void {} }
Http::fake(fn () => Http::response(['status_code'=>'404'], 404));
[$_, $id, $start] = $argv;
$svc = new FakeCheckout3(); $trx = Transaction::find($id);
$start = (float) $start + (mt_rand(0, 120) / 1000); // jitter 0-120 ms: menjelajahi urutan tiba yang berbeda
while (microtime(true) < $start) usleep(200);
try { $svc->applyPromoCode($trx, 'HEMAT10'); echo 'promo_ok'; } catch (App\Exceptions\CheckoutException $e) { echo 'promo_ditolak: '.$e->getMessage(); } catch (\Throwable $e) { echo 'promo_galat: '.get_class($e); }
