<?php
// worker.php <order_id> <gross> <order_id2> <gross2> <start_epoch_float>
$ROOT = dirname(__DIR__, 3);
require $ROOT.'/vendor/autoload.php';
$app = require $ROOT.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class); $kernel->bootstrap();
if (!preg_match('/^lms_(br|test)_/', (string) env('DB_DATABASE'))) { fwrite(STDERR, "Berhenti: skrip ini hanya untuk DB latihan (lms_br_*/lms_test_*), bukan DB lain.\n"); exit(1); }
use Illuminate\Support\Facades\Http;
config(['services.midtrans.server_key' => 'SB-Mid-server-uji', 'services.midtrans.is_production' => false]);
[$_, $id, $gross, $id2, $gross2, $start] = $argv;
$orders = [];
foreach ([[$id,$gross],[$id2,$gross2]] as [$i,$g]) $orders[$i] = ['status_code'=>'200','order_id'=>$i,'gross_amount'=>$g,'payment_type'=>'bank_transfer','transaction_status'=>'settlement','fraud_status'=>'accept'];
Http::fake(function ($req) use ($orders) { if (preg_match('#/v2/(.+)/status$#', $req->url(), $m) && isset($orders[$m[1]])) return Http::response($orders[$m[1]], 200); return Http::response(['status_code'=>'404'], 404); });
$http = $app->make(Illuminate\Contracts\Http\Kernel::class);
$sig = hash('sha512', $id.'200'.$gross.'SB-Mid-server-uji');
$req = Illuminate\Http\Request::create('/api/midtrans/callback','POST',['order_id'=>$id,'status_code'=>'200','gross_amount'=>$gross,'transaction_status'=>'settlement','signature_key'=>$sig]);
while (microtime(true) < (float) $start) usleep(200);
$t0 = microtime(true);
$res = $http->handle($req);
echo json_encode(['status'=>$res->getStatusCode(),'body'=>json_decode($res->getContent(),true),'ms'=>round((microtime(true)-$t0)*1000)]);
