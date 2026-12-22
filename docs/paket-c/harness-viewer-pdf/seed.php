<?php
// Seed data uji lokal (DB lms_test, BUKAN produksi). Dijalankan dari root worktree.
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\{Category, Course, CourseModule, Enrollment, Lesson, User};
use Illuminate\Support\Facades\{DB, Hash, Storage};
use Spatie\Permission\Models\Role;

DB::table('enrollments')->delete(); DB::table('lessons')->delete(); DB::table('course_modules')->delete(); DB::table('courses')->delete();
DB::table('model_has_roles')->delete(); DB::table('users')->delete(); DB::table('categories')->delete();
foreach (['admin','instructor','student'] as $r) Role::firstOrCreate(['name'=>$r,'guard_name'=>'web']);

$student = User::factory()->create(['email'=>'siswa@example.test','password'=>Hash::make('password123'),'email_verified_at'=>now()]);
$student->assignRole('student');
$cat = Category::factory()->create();
$inst = User::factory()->create(['email_verified_at'=>now()]); $inst->assignRole('instructor');
$course = Course::factory()->create(['category_id'=>$cat->id,'instructor_id'=>$inst->id,'status'=>'published','slug'=>'kursus-uji','title'=>'Kursus Uji Viewer','price'=>0]);
$mod = CourseModule::factory()->create(['course_id'=>$course->id,'title'=>'Modul 1','order'=>1]);
Enrollment::create(['user_id'=>$student->id,'course_id'=>$course->id,'enrolled_at'=>now(),'status'=>'active']);
Storage::disk('local')->makeDirectory('lesson_documents');
$base = rtrim(getenv('HARNESS_DIR') ?: getcwd(), '/').'/';  // folder berisi sample.pdf, multi.pdf, big.pdf
foreach (['sample','multi','big'] as $i => $n) {
    Storage::disk('local')->put("lesson_documents/$n.pdf", file_get_contents($base."$n.pdf"));
    Lesson::factory()->create(['module_id'=>$mod->id,'title'=>"Dokumen $n",'slug'=>"dokumen-$n",'type'=>'document','content'=>"lesson_documents/$n.pdf",'order'=>$i+1,'is_preview'=>false,'duration'=>60]);
}
Lesson::factory()->create(['module_id'=>$mod->id,'title'=>'Teks biasa','slug'=>'teks-biasa','type'=>'text','content'=>'<p>Halo</p>','order'=>9,'duration'=>60]);
echo "seed ok\n";
