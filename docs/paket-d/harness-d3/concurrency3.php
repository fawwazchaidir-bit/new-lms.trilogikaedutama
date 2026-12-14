<?php
// Balapan webhook KODE LAMA berpromo sama: K pembeli berbeda memasang lalu melepas promo P yang SAMA (kode lama B membawa
// promo P), lalu K webhook settlement untuk kode B masing-masing dikirim BERSAMAAN dari proses PHP terpisah ke MariaDB
// sungguhan. Sebelum perbaikan: tiap webhook menulis transactions.promo_code_id (kunci S pada baris promo lewat cek FK)
// lalu meminta kunci X (recordPromoUsage) pada baris yang sama; beberapa proses saling menunggu -> deadlock -> HTTP 500.
// Sesudah perbaikan baris promo dikunci SEBELUM penulisan itu: 0 respons 5xx.
// Pakai: php docs/paket-d/harness-d3/concurrency3.php [putaran=10] [pembeli per putaran=4]
$ROOT = dirname(__DIR__, 3);
require $ROOT.'/vendor/autoload.php';
$app = require $ROOT.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class); $kernel->bootstrap();
if (!preg_match('/^lms_(br|test)_/', (string) env('DB_DATABASE'))) { fwrite(STDERR, "Berhenti: skrip ini hanya untuk DB latihan (lms_br_*/lms_test_*), bukan DB lain.\n"); exit(1); }
use Illuminate\Support\Facades\DB;
use App\Models\{Transaction, User, Course, Category, Enrollment, PromoCode};
use App\Services\CheckoutService;
use Spatie\Permission\Models\Role;
config(['services.midtrans.server_key' => 'SB-Mid-server-uji', 'services.midtrans.is_production' => false, 'services.midtrans.cancel_superseded' => false]);
class FakeCheckout5 extends CheckoutService { public static int $n = 0; public function requestSnapToken(array $p): string { return 'snap-d-'.(++self::$n); } public function cancelGatewayOrder(string $c): void {} }
$app->instance(CheckoutService::class, new FakeCheckout5());
$svc = app(CheckoutService::class);

$rounds = (int) ($argv[1] ?? 10);
$K = max(2, (int) ($argv[2] ?? 4));
foreach (['admin', 'instructor', 'student'] as $r) { Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']); }
$instr = User::factory()->create(['name' => 'Instruktur Balapan 3', 'email' => 'instruktur.b3.'.uniqid().'@example.test']); $instr->assignRole('instructor');
$cat = Category::factory()->create();

$total5xx = 0; $bad = []; $dist = [];
for ($r = 1; $r <= $rounds; $r++) {
  $promo = PromoCode::create(['code' => 'Q'.strtoupper(bin2hex(random_bytes(3))), 'slug' => 'q'.bin2hex(random_bytes(3)), 'name' => 'Promo balapan', 'value' => 10, 'is_percentage' => true, 'is_active' => true, 'start_date' => now()->subDay(), 'end_date' => now()->addDay()]);
  $txs = [];
  for ($k = 0; $k < $K; $k++) {
    $buyer = User::factory()->create(['name' => "Peserta Balapan3 $r.$k", 'email' => "b3.$r.$k.".uniqid().'@example.test']); $buyer->assignRole('student');
    $course = Course::factory()->create(['category_id' => $cat->id, 'instructor_id' => $instr->id, 'status' => 'published', 'price' => 150000]);
    $trx = $svc->findOrCreateCourseTransaction($buyer, $course)['transaction'];
    $B = $svc->applyPromoCode($trx, $promo->code)['new_transaction_code'];   // kode B membawa promo P
    $svc->removePromoCode($trx->fresh());                                      // kode aktif sekarang tanpa promo
    $txs[] = [$trx->id, $B, $buyer->id];
  }
  $start = microtime(true) + 1.2; $procs = [];
  foreach ($txs as [$id, $B, $uid]) {
    $p = proc_open(['php', __DIR__.'/worker.php', $B, '135000.00', $B, '135000.00', (string) $start], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $ROOT, getenv());
    $procs[] = [$p, $pipes, $B];
  }
  $res = [];
  foreach ($procs as [$p, $pipes, $B]) { $res[$B] = json_decode(stream_get_contents($pipes[1]), true); stream_get_contents($pipes[2]); proc_close($p); }
  $n5 = 0; foreach ($res as $x) { if (($x['status'] ?? 0) >= 500 || !isset($x['status'])) $n5++; }
  $total5xx += $n5;
  $key = implode(',', array_map(fn ($x) => (string) ($x['body']['result'] ?? ($x['status'] ?? '?')), array_values($res))); $dist[$key] = ($dist[$key] ?? 0) + 1;
  $paid = Transaction::whereIn('id', array_column($txs, 0))->where('status', 'paid')->count();
  $enr = Enrollment::whereIn('user_id', array_column($txs, 2))->count();
  $usage = DB::table('promo_code_usage')->whereIn('transaction_id', array_column($txs, 0))->count();
  $used = (int) PromoCode::find($promo->id)->used_count;
  if ($n5 > 0 || $paid !== $K || $enr !== $K || $usage !== $K || $used !== $K) $bad[] = "putaran $r: 5xx=$n5 paid=$paid enrollment=$enr usage=$usage used_count=$used (K=$K) :: $key";
}
echo "Putaran: $rounds | pembeli serentak per putaran: $K | respons 5xx: $total5xx | putaran melanggar: ".count($bad)."\n";
foreach ($dist as $k => $v) echo "  $v x  $k\n";
foreach ($bad as $b) echo "PELANGGARAN: $b\n";
