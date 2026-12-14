<?php
// Balapan webhook: kode lama dan kode baru (dan kode lama ganda) dikirim BERSAMAAN dari proses PHP terpisah ke MariaDB sungguhan.
$ROOT = dirname(__DIR__, 3);
require $ROOT.'/vendor/autoload.php';
$app = require $ROOT.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class); $kernel->bootstrap();
if (!preg_match('/^lms_(br|test)_/', (string) env('DB_DATABASE'))) { fwrite(STDERR, "Berhenti: skrip ini hanya untuk DB latihan (lms_br_*/lms_test_*), bukan DB lain.\n"); exit(1); }
use Illuminate\Support\Facades\DB;
use App\Models\{Transaction, TransactionCode, User, Course, Enrollment, PromoCode};
use App\Services\CheckoutService;
config(['services.midtrans.server_key' => 'SB-Mid-server-uji', 'services.midtrans.is_production' => false, 'services.midtrans.cancel_superseded' => false]);
class FakeCheckout2 extends CheckoutService { public static int $n = 0; public function requestSnapToken(array $p): string { return 'snap-r-'.(++self::$n); } public function cancelGatewayOrder(string $c): void {} }
$app->instance(CheckoutService::class, new FakeCheckout2());
$rounds = (int) ($argv[1] ?? 20);
$svc = app(CheckoutService::class);
$course = Course::where('title','Kursus Uji 3')->first();
$summary = []; $violations = []; $errors500 = 0; $maxMs = 0;
for ($r = 1; $r <= $rounds; $r++) {
  $mode = $r % 2 ? 'lama+baru' : 'lama+lama+baru';
  $buyer = User::factory()->create(['name'=>"Peserta Balapan $r",'email'=>"balapan$r.".uniqid()."@example.test"]); $buyer->assignRole('student');
  $trx = $svc->findOrCreateCourseTransaction($buyer, $course)['transaction']; $c1 = $trx->code;
  $svc->applyPromoCode($trx, 'HEMAT10'); $c2 = $trx->fresh()->code;
  $start = microtime(true) + 1.2;
  $jobs = $mode === 'lama+baru' ? [[$c1,'150000.00'],[$c2,'135000.00']] : [[$c1,'150000.00'],[$c1,'150000.00'],[$c2,'135000.00']];
  $procs = [];
  foreach ($jobs as [$id,$g]) {
    $cmd = ['php',__DIR__.'/worker.php',$id,$g,$c1,'150000.00',(string)$start];
    // worker menjawab status untuk kedua order (order_id2 = c1 hanya pengisi; order lain dijawab 404 -> kita beri keduanya):
    $cmd = ['php',__DIR__.'/worker.php',$id,$g,$id === $c1 ? $c2 : $c1,$id === $c1 ? '135000.00' : '150000.00',(string)$start];
    $p = proc_open($cmd, [1=>['pipe','w'],2=>['pipe','w']], $pipes, $ROOT, getenv()); $procs[] = [$p,$pipes,$id];
  }
  $results = [];
  foreach ($procs as [$p,$pipes,$id]) { $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]); proc_close($p); $j = json_decode($out,true); $results[] = $j ? ($j['body']['result'] ?? ('HTTP'.$j['status'])) : 'GAGAL:'.substr($err.$out,0,120); if ($j) { $maxMs = max($maxMs, $j['ms']); if ($j['status'] >= 500) $errors500++; } }
  sort($results); $key = $mode.' => '.implode(',', $results); $summary[$key] = ($summary[$key] ?? 0) + 1;
  $f = $trx->fresh();
  $enr = Enrollment::where('user_id',$buyer->id)->where('course_id',$course->id)->count();
  $inv = DB::table('notifications')->where('notifiable_id',$buyer->id)->where('type','App\\Notifications\\PaymentInvoiceNotification')->count();
  $use = DB::table('promo_code_usage')->where('transaction_id',$trx->id)->count();
  $applied = TransactionCode::where('transaction_id',$trx->id)->where('settled_outcome','applied')->count();
  $dup = TransactionCode::where('transaction_id',$trx->id)->where('settled_outcome','duplicate')->count();
  if ($f->status !== 'paid' || $enr !== 1 || $inv !== 1 || $use > 1 || $applied !== 1 || $dup < 1 || !$f->needs_review_at) $violations[] = "putaran $r ($mode): status={$f->status} enrollment=$enr invoice=$inv promo_usage=$use applied=$applied duplicate=$dup flagged=".($f->needs_review_at?'ya':'tidak')." hasil=".implode(',',$results);
}
echo "Putaran: $rounds | pelanggaran invarian: ", count($violations), " | respons 5xx: $errors500 | waktu respons terlama: {$maxMs} ms\n";
echo "Ragam hasil (urut abjad per putaran):\n"; foreach ($summary as $k=>$v) echo "  $v x  $k\n";
foreach ($violations as $v) echo "PELANGGARAN: $v\n";
