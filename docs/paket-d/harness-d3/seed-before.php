<?php
// Data sintetis (tanpa data nyata) untuk latihan migrasi D3: keadaan SEBELUM rilis (tidak ada transaction_codes).
$ROOT = dirname(__DIR__, 3);
require $ROOT.'/vendor/autoload.php';
$app = require $ROOT.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class); $kernel->bootstrap();
if (!preg_match('/^lms_(br|test)_/', (string) env('DB_DATABASE'))) { fwrite(STDERR, "Berhenti: skrip ini hanya untuk DB latihan (lms_br_*/lms_test_*), bukan DB lain.\n"); exit(1); }

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

foreach (['admin','instructor','student'] as $r) { Spatie\Permission\Models\Role::firstOrCreate(['name'=>$r,'guard_name'=>'web']); }
$admin = App\Models\User::factory()->create(['name'=>'Admin Uji','email'=>'admin.uji@example.test']); $admin->assignRole('admin');
$ins = App\Models\User::factory()->create(['name'=>'Instruktur Uji','email'=>'instruktur.uji@example.test']); $ins->assignRole('instructor');
$buyers = [];
for ($i=1;$i<=4;$i++) { $u = App\Models\User::factory()->create(['name'=>"Peserta Uji $i",'email'=>"peserta$i.uji@example.test"]); $u->assignRole('student'); $buyers[$i]=$u; }
$cat = App\Models\Category::factory()->create();
$courses = [];
for ($i=1;$i<=3;$i++) { $courses[$i] = App\Models\Course::factory()->create(['category_id'=>$cat->id,'instructor_id'=>$ins->id,'status'=>'published','price'=>150000,'title'=>"Kursus Uji $i"]); }
$promo = App\Models\PromoCode::create(['code'=>'HEMAT10','slug'=>'hemat10','name'=>'Hemat 10','value'=>10,'is_percentage'=>true,'is_active'=>true,'used_count'=>1,'start_date'=>now()->subMonth(),'end_date'=>now()->addMonth()]);
$free = App\Models\PromoCode::create(['code'=>'GRATIS','slug'=>'gratis','name'=>'Gratis','value'=>100,'is_percentage'=>true,'is_active'=>true,'used_count'=>0,'start_date'=>now()->subMonth(),'end_date'=>now()->addMonth()]);
$bundle = App\Models\Bundle::create(['title'=>'Paket Uji','slug'=>'paket-uji','price'=>250000,'is_active'=>true]);
$bundle->courses()->attach([$courses[1]->id,$courses[2]->id]);

$base = ['original_amount'=>150000,'amount'=>150000,'discount_amount'=>0,'status'=>'pending','snap_token'=>'tok-uji','created_at'=>now()->subDays(3),'updated_at'=>now()->subDays(2)];
$ins = fn(array $a) => DB::table('transactions')->insertGetId($a + $base);
$ids = [];
$ids['plain']    = $ins(['user_id'=>$buyers[1]->id,'course_id'=>$courses[1]->id,'code'=>'TRX-'.strtoupper((string) Str::ulid())]);
$ids['promo']    = $ins(['user_id'=>$buyers[2]->id,'course_id'=>$courses[1]->id,'code'=>'TRX-'.strtoupper((string) Str::ulid()),'promo_code_id'=>$promo->id,'amount'=>135000,'discount_amount'=>15000]);
$ids['removed']  = $ins(['user_id'=>$buyers[3]->id,'course_id'=>$courses[2]->id,'code'=>'TRX-'.strtoupper((string) Str::ulid())]);
$ids['free']     = $ins(['user_id'=>$buyers[4]->id,'course_id'=>$courses[3]->id,'code'=>'TRX-'.strtoupper((string) Str::ulid()),'promo_code_id'=>$free->id,'amount'=>0,'discount_amount'=>150000,'snap_token'=>null]);
$ids['paid']     = $ins(['user_id'=>$buyers[1]->id,'course_id'=>$courses[3]->id,'code'=>'TRX-'.strtoupper((string) Str::ulid()),'status'=>'paid','amount'=>0,'original_amount'=>0,'payment_type'=>'free','snap_token'=>null]);
$ids['expired']  = $ins(['user_id'=>$buyers[2]->id,'course_id'=>$courses[2]->id,'code'=>'TRX-'.strtoupper((string) Str::ulid()),'status'=>'expired']);
$ids['bundle']   = $ins(['user_id'=>$buyers[3]->id,'course_id'=>null,'bundle_id'=>$bundle->id,'code'=>'BDL-'.strtoupper((string) Str::ulid()),'original_amount'=>250000,'amount'=>250000]);
DB::table('promo_code_usage')->insert(['user_id'=>$buyers[1]->id,'promo_code_id'=>$promo->id,'transaction_id'=>$ids['paid'],'discount_amount'=>0,'used_at'=>now()->subDays(2)]);
DB::table('enrollments')->insert(['user_id'=>$buyers[1]->id,'course_id'=>$courses[3]->id,'enrolled_at'=>now()->subDays(2),'status'=>'active','created_at'=>now(),'updated_at'=>now()]);
echo json_encode($ids), "\n";
