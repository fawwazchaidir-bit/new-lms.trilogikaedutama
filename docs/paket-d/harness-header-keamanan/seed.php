<?php
// Seed data uji lokal untuk harness header keamanan D6 (DB uji lokal, BUKAN produksi). Menghapus isi tabel utama dulu: jangan diarahkan ke DB lain.
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (! in_array(config('app.env'), ['local', 'testing'], true)) {
    fwrite(STDERR, "Menolak berjalan: APP_ENV harus local/testing.\n");
    exit(1);
}

// Pengaman DB (pola sama dengan docs/pr7-r2): seed MENGHAPUS isi tabel utama, jadi hanya DB sandbox yang boleh.
$namaDb = (string) config('database.connections.'.config('database.default').'.database');
if (! preg_match('/^lms_(br_|c7|test)/i', $namaDb) && ! preg_match('/sandbox/i', $namaDb)) {
    fwrite(STDERR, "Menolak berjalan: DB \"{$namaDb}\" bukan DB sandbox (nama harus diawali lms_br_, lms_c7, lms_test atau mengandung sandbox).\n");
    exit(1);
}

use App\Models\{Category, Course, CourseModule, Enrollment, Lesson, User};
use Illuminate\Support\Facades\{DB, Hash};
use Spatie\Permission\Models\Role;

foreach (['enrollments','lessons','course_modules','courses','model_has_roles','users','categories'] as $t) DB::table($t)->delete();
foreach (['admin','instructor','student'] as $r) Role::firstOrCreate(['name'=>$r,'guard_name'=>'web']);

$student = User::factory()->create(['email'=>'siswa@example.test','password'=>Hash::make('password123'),'email_verified_at'=>now()]);
$student->assignRole('student');
$cat = Category::factory()->create();
$inst = User::factory()->create(['email_verified_at'=>now()]); $inst->assignRole('instructor');

// Satu kursus per lesson supaya aturan urutan lesson tidak menghalangi.
$cases = [
    'yt'     => ['https://youtu.be/dQw4w9WgXcQ?si=abcDEF123&t=10s', 'Video YouTube'],
    'legacy' => ['https://vimeo.com/123456789',                     'Video Vimeo lama'],
    'mp4'    => ['lesson_videos/contoh.mp4',                        'Video unggahan'],
];
foreach ($cases as $key => [$content, $title]) {
    $course = Course::factory()->create(['category_id'=>$cat->id,'instructor_id'=>$inst->id,'status'=>'published','slug'=>"kursus-$key",'title'=>"Kursus $key",'price'=>0]);
    $mod = CourseModule::factory()->create(['course_id'=>$course->id,'title'=>'Modul 1','order'=>1]);
    Enrollment::create(['user_id'=>$student->id,'course_id'=>$course->id,'enrolled_at'=>now(),'status'=>'active']);
    Lesson::factory()->create(['module_id'=>$mod->id,'title'=>$title,'slug'=>"video-$key",'type'=>'video','content'=>$content,'order'=>1,'is_preview'=>false,'duration'=>60]);
}

// ---- tambahan D6: materi PDF, transaksi pending untuk halaman bayar, sertifikat terbit ----
use Illuminate\Support\Facades\Storage;
use App\Models\{Transaction, Certificate};
Storage::disk('local')->put('lesson_documents/d6-contoh.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n");
$cd = Course::factory()->create(['category_id'=>$cat->id,'instructor_id'=>$inst->id,'status'=>'published','slug'=>'kursus-pdf','title'=>'Kursus pdf','price'=>0]);
$md = CourseModule::factory()->create(['course_id'=>$cd->id,'title'=>'Modul 1','order'=>1]);
Enrollment::create(['user_id'=>$student->id,'course_id'=>$cd->id,'enrolled_at'=>now(),'status'=>'active']);
Lesson::factory()->create(['module_id'=>$md->id,'title'=>'Materi PDF','slug'=>'materi-pdf','type'=>'document','content'=>'lesson_documents/d6-contoh.pdf','order'=>1,'is_preview'=>false,'duration'=>60]);
$cp = Course::factory()->create(['category_id'=>$cat->id,'instructor_id'=>$inst->id,'status'=>'published','slug'=>'kursus-bayar','title'=>'Kursus bayar','price'=>150000]);
Transaction::create(['user_id'=>$student->id,'course_id'=>$cp->id,'code'=>'TRX-D6-0001','original_amount'=>150000,'amount'=>150000,'discount_amount'=>0,'status'=>'pending','snap_token'=>'stub-token-d6']);
Certificate::create(['user_id'=>$student->id,'course_id'=>$cd->id,'certificate_code'=>'LMS-2026-90001','uuid'=>'11111111-2222-4333-8444-555555555555','status'=>'published','issued_at'=>now()]);
echo "seed ok\n";
