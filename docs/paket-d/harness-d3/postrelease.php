<?php
// Alur pasca-rilis di MariaDB sungguhan (bukan RefreshDatabase): Snap dan Midtrans DIPALSUKAN, tidak ada koneksi keluar.
$ROOT = dirname(__DIR__, 3);
require $ROOT.'/vendor/autoload.php';
$app = require $ROOT.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class); $kernel->bootstrap();
if (!preg_match('/^lms_(br|test)_/', (string) env('DB_DATABASE'))) { fwrite(STDERR, "Berhenti: skrip ini hanya untuk DB latihan (lms_br_*/lms_test_*), bukan DB lain.\n"); exit(1); }
use Illuminate\Support\Facades\{DB, Http, Artisan};
use App\Models\{Transaction, TransactionCode, User, Course, PromoCode, Enrollment};
use App\Services\CheckoutService;
config(['services.midtrans.server_key' => 'SB-Mid-server-uji', 'services.midtrans.is_production' => false, 'services.midtrans.cancel_superseded' => true]);
class FakeCheckout extends CheckoutService { public static int $n = 0; public static array $cancelled = [];
  public function requestSnapToken(array $p): string { return 'snap-uji-'.(++self::$n); }
  public function cancelGatewayOrder(string $c): void { self::$cancelled[] = $c; } }
$app->instance(CheckoutService::class, new FakeCheckout());
$orders = [];
Http::fake(function ($req) use (&$orders) {
  if (preg_match('#/v2/(.+)/status$#', $req->url(), $m) && isset($orders[$m[1]])) return Http::response($orders[$m[1]], 200);
  return Http::response(['status_code'=>'404','status_message'=>"Transaction doesn't exist."], 404);
});
$midtrans = function (string $id, string $status, string $gross) use (&$orders) { $orders[$id] = ['status_code'=>'200','order_id'=>$id,'gross_amount'=>$gross,'payment_type'=>'bank_transfer','transaction_status'=>$status,'fraud_status'=>'accept']; };
$http = $app->make(Illuminate\Contracts\Http\Kernel::class);
$webhook = function (string $id, string $gross, string $status="settlement") use ($http) {
  $sig = hash('sha512', $id.'200'.$gross.'SB-Mid-server-uji');
  $req = Illuminate\Http\Request::create('/api/midtrans/callback','POST',['order_id'=>$id,'status_code'=>'200','gross_amount'=>$gross,'transaction_status'=>$status,'signature_key'=>$sig]);
  $res = $http->handle($req)->getContent(); return $res; };

$buyer = User::where('email','peserta1.uji@example.test')->first();
$course = Course::where('title','Kursus Uji 2')->first();
$svc = app(CheckoutService::class);
echo "--- 1. checkout lalu pasang/lepas/pasang promo (4 kode) ---\n";
$trx = $svc->findOrCreateCourseTransaction($buyer, $course)['transaction']; $c1 = $trx->code;
$r = $svc->applyPromoCode($trx, 'HEMAT10'); $c2 = $r['new_transaction_code'];
$r = $svc->removePromoCode($trx->fresh()); $c3 = $r['new_transaction_code'];
$r = $svc->applyPromoCode($trx->fresh(), 'HEMAT10'); $c4 = $r['new_transaction_code'];
foreach (TransactionCode::where('transaction_id',$trx->id)->orderBy('id')->get() as $i=>$c) printf("kode %d: %s  nominal=%s potongan=%s promo=%s %s\n", $i+1, $c->code, $c->amount, $c->discount_amount, $c->promo_code_id ?? '-', $c->code===$trx->fresh()->code ? '(AKTIF)' : '');
echo "\n--- 2. webhook untuk kode PERTAMA (token lama, nominal lama 150000) diulang 3x, sekaligus webhook kode aktif ---\n";
$midtrans($c1,'settlement','150000.00'); $midtrans($c4,'settlement','135000.00');
for ($i=1;$i<=3;$i++) echo "webhook kode lama #$i => ", $webhook($c1,'150000.00'), "\n";
echo "webhook kode aktif   => ", $webhook($c4,'135000.00'), "\n";
$f = $trx->fresh();
printf("\ntransaksi: status=%s amount=%s promo_code_id=%s needs_review_at=%s\n", $f->status, $f->amount, $f->promo_code_id ?? 'NULL', $f->needs_review_at ?? 'NULL');
echo "catatan tinjauan: ", $f->needs_review_note, "\n";
printf("enrollment user/kursus: %d | notifikasi invoice (database): %d | used_count HEMAT10: %d | promo_code_usage trx: %d\n", Enrollment::where('user_id',$buyer->id)->where('course_id',$course->id)->count(), DB::table('notifications')->where('notifiable_id',$buyer->id)->where('type','App\\Notifications\\PaymentInvoiceNotification')->count(), PromoCode::where('code','HEMAT10')->value('used_count'), DB::table('promo_code_usage')->where('transaction_id',$trx->id)->count());
echo "\n--- 3. nominal tidak cocok: kode lama dibayar Rp 100.000 ---\n";
$buyer2 = User::where('email','peserta3.uji@example.test')->first(); $course3 = Course::where('title','Kursus Uji 1')->first();
$t2 = $svc->findOrCreateCourseTransaction($buyer2, $course3)['transaction']; $o1 = $t2->code;
$svc->applyPromoCode($t2, 'HEMAT10');
$midtrans($o1,'settlement','100000.00');
echo "webhook => ", $webhook($o1,'100000.00'), "\n";
$f2 = $t2->fresh(); printf("status=%s needs_review_at=%s enrollment=%d\ncatatan: %s\n", $f2->status, $f2->needs_review_at ? 'TERISI':'NULL', Enrollment::where('user_id',$buyer2->id)->where('course_id',$course3->id)->count(), $f2->needs_review_note);
echo "\n--- 4. order lama dibatalkan (pending di Midtrans) ---\n";
$buyer4 = User::where('email','peserta4.uji@example.test')->first(); $course1 = Course::where('title','Kursus Uji 1')->first();
$t4 = $svc->findOrCreateCourseTransaction($buyer4, $course1)['transaction']; $p1 = $t4->code; $midtrans($p1,'pending','150000.00');
$svc->applyPromoCode($t4,'HEMAT10'); echo "dibatalkan: ", json_encode(FakeCheckout::$cancelled), " (harus berisi $p1)\n";
