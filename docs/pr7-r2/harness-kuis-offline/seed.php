<?php
// Data SINTETIS untuk harness uji kuis offline (PR7-R2). Hanya untuk DB sandbox developer, BUKAN produksi.
// Jalankan dari akar repo dengan env DB_* sandbox sudah diekspor:  php docs/pr7-r2/harness-kuis-offline/seed.php
// Idempotent: aman dijalankan berulang. Mencetak JSON {"20":[kursus,pelajaran], "3":..., "1":..., "waktu":...}.

use App\Models\Category;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\User;
use Spatie\Permission\Models\Role;

require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (! in_array(config('app.env'), ['local', 'testing'], true)) {
    fwrite(STDERR, "Menolak berjalan: APP_ENV harus local/testing.\n");
    exit(1);
}

// Pengaman DB (sama dengan db.cjs): hanya DB sandbox. Seed membuat akun/kursus sintetis di DB yang ditunjuk env.
$namaDb = (string) config('database.connections.'.config('database.default').'.database');
if (! preg_match('/^lms_br_/i', $namaDb) && ! preg_match('/sandbox/i', $namaDb)) {
    fwrite(STDERR, "Menolak berjalan: DB \"{$namaDb}\" bukan DB sandbox (nama harus diawali lms_br_ atau mengandung sandbox).\n");
    exit(1);
}

foreach (['admin', 'instructor', 'student'] as $r) {
    Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
}

$inst = User::where('email', 'inst@example.test')->first() ?? User::factory()->create(['email' => 'inst@example.test']);
$inst->assignRole('instructor');
$stu = User::where('email', 'siswa@example.test')->first()
    ?? User::factory()->create(['email' => 'siswa@example.test', 'password' => bcrypt('rahasia-uji-123')]);
$stu->assignRole('student');

$out = [];
// [kunci, jumlah soal, batas waktu (menit)]
foreach ([['20', 20, null], ['3', 3, null], ['1', 1, null], ['waktu', 5, 10]] as [$kunci, $n, $limit]) {
    $slug = "kursus-r2-{$kunci}";
    $course = Course::where('slug', $slug)->first();
    if (! $course) {
        $course = Course::factory()->create(['category_id' => Category::factory()->create()->id, 'instructor_id' => $inst->id, 'status' => 'published', 'slug' => $slug]);
        $module = CourseModule::factory()->create(['course_id' => $course->id]);
        $lesson = Lesson::factory()->create([
            'module_id' => $module->id, 'title' => "Kuis {$kunci}", 'type' => 'quiz', 'passing_score' => 70,
            'quiz_retry_policy' => 'unlimited', 'quiz_max_attempts' => null, 'quiz_time_limit' => $limit,
            'quiz_complete_on' => 'pass', 'quiz_shuffle_questions' => false, 'quiz_show_answers' => 'show',
        ]);
        for ($i = 1; $i <= $n; $i++) {
            $q = Question::create(['lesson_id' => $lesson->id, 'question_text' => "Soal {$i}", 'order' => $i]);
            foreach ([true, false, false] as $k => $benar) { // "Opsi 0" selalu benar
                QuestionOption::create(['question_id' => $q->id, 'option_text' => "Opsi {$k}", 'is_correct' => $benar, 'order' => $k + 1]);
            }
        }
        Enrollment::create(['user_id' => $stu->id, 'course_id' => $course->id, 'enrolled_at' => now(), 'status' => 'active']);
    }
    $lesson = Lesson::whereHas('module', fn ($m) => $m->where('course_id', $course->id))->where('type', 'quiz')->first();
    $out[$kunci] = [$course->slug, $lesson->slug];
}

echo json_encode($out), "\n";
