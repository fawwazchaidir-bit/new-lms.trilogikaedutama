<?php
// Balapan: webhook kode aktif (C1) vs pembeli menekan "Terapkan promo" pada saat yang sama.
$ROOT = dirname(__DIR__, 3);
require $ROOT.'/vendor/autoload.php';
$app = require $ROOT.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class); $kernel->bootstrap();
if (!preg_match('/^lms_(br|test)_/', (string) env('DB_DATABASE'))) { fwrite(STDERR, "Berhenti: skrip ini hanya untuk DB latihan (lms_br_*/lms_test_*), bukan DB lain.\n"); exit(1); }
use Illuminate\Support\Facades\DB; use App\Models\{Transaction, TransactionCode, User, Course, Enrollment}; use App\Services\CheckoutService;
config(['services.midtrans.server_key' => 'SB-Mid-server-uji', 'services.midtrans.is_production' => false]);
class FakeCheckout4 extends CheckoutService { public function requestSnapToken(array $p): string { return 'snap-q-'.uniqid(); } }
$svc = new FakeCheckout4(); $course = Course::where('title','Kursus Uji 3')->first();
$dir=__DIR__.'/';
$rounds=(int)($argv[1]??20); $viol=[]; $dist=[]; $e5=0;
for ($r=1;$r<=$rounds;$r++) {
  $buyer = User::factory()->create(['name'=>"Peserta Promo $r",'email'=>"promo$r.".uniqid()."@example.test"]); $buyer->assignRole('student');
  $trx = $svc->findOrCreateCourseTransaction($buyer, $course)['transaction']; $c1=$trx->code; $start = microtime(true)+1.2;
  $a = proc_open(['php',$dir.'worker.php',$c1,'150000.00',$c1,'150000.00',(string)$start],[1=>['pipe','w'],2=>['pipe','w']],$pa,$ROOT,getenv());
  $b = proc_open(['php',$dir.'worker-promo.php',(string)$trx->id,(string)$start],[1=>['pipe','w'],2=>['pipe','w']],$pb,$ROOT,getenv());
  $oa = stream_get_contents($pa[1]); proc_close($a); $ob = stream_get_contents($pb[1]); proc_close($b);
  $ja = json_decode($oa,true); if (($ja['status']??0)>=500) $e5++;
  $f = $trx->fresh(); $key = ($ja['body']['result']??'?').' | '.$ob.' | kode_akhir='.($f->code===$c1?'C1':'C2'); $dist[$key]=($dist[$key]??0)+1;
  $enr = Enrollment::where('user_id',$buyer->id)->where('course_id',$course->id)->count();
  $inv = DB::table('notifications')->where('notifiable_id',$buyer->id)->where('type','App\\Notifications\\PaymentInvoiceNotification')->count();
  $use = DB::table('promo_code_usage')->where('transaction_id',$trx->id)->count();
  if ($f->status!=='paid' || (int)$f->amount!==150000 || $f->promo_code_id!==null || $enr!==1 || $inv!==1 || $use!==0) $viol[]="putaran $r: status={$f->status} amount={$f->amount} promo=".($f->promo_code_id??'NULL')." enrollment=$enr invoice=$inv usage=$use :: $key";
}
echo "Putaran: $rounds | pelanggaran: ".count($viol)." | 5xx: $e5\n"; foreach ($dist as $k=>$v) echo "  $v x  $k\n"; foreach ($viol as $v) echo "PELANGGARAN: $v\n";
