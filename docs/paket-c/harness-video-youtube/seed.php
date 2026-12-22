<?php
// Seed data uji lokal untuk C7 (DB lms_c7, BUKAN produksi). Jalankan dari root worktree dengan DB_* mengarah ke DB uji.
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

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
echo "seed ok\n";
