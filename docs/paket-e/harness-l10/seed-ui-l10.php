<?php

/*
 * L-10: data contoh untuk pengujian UI Chromium (BUKAN db:seed dan BUKAN data nyata). Jalankan dari akar repo, terhadap DB SEMENTARA
 * milik sendiri yang sudah dimigrasi:  php docs/paket-e/harness-l10/seed-ui-l10.php
 *
 * Isi: admin (admin@example.test / password), 1 kursus 8 UK x 3 pelajaran, Post-Test dengan
 *   UK 1: 2 soal aktif (belum dikerjakan)        UK 3: 3 soal ARSIP (sudah dikerjakan, terkunci)
 *   UK 5: 4 soal aktif (2 sudah dikerjakan)      UK 6: 5 soal aktif (dipakai: modul tidak boleh dihapus)
 * dan satu percobaan peserta yang selesai (snapshot + jawaban) supaya "Terkunci" dan nilai lama dapat diamati.
 */

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\{Category, Course, CourseModule, Lesson, PostTest, PostTestAnswer, PostTestAttempt, PostTestAttemptQuestion, PostTestOption, PostTestQuestion, User};
use Spatie\Permission\Models\Role;

foreach (['admin', 'instructor', 'student'] as $r) {
    Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
}
$admin = User::factory()->create(['name' => 'Admin Contoh', 'email' => 'admin@example.test']);
$admin->assignRole('admin');
$peserta = User::factory()->create(['name' => 'Peserta Contoh', 'email' => 'peserta@example.test']);
$peserta->assignRole('student');

$course = Course::factory()->create(['category_id' => Category::factory()->create()->id, 'instructor_id' => $admin->id, 'status' => 'published', 'title' => 'Kursus Contoh L10']);
$test = PostTest::create(['course_id' => $course->id, 'type' => 'post_test', 'title' => 'Post-Test Contoh', 'allow_retry' => true, 'passing_score' => 60, 'shuffle_questions' => false, 'shuffle_options' => false, 'is_active' => true]);

$mods = [];
for ($i = 1; $i <= 8; $i++) {
    $m = CourseModule::factory()->create(['course_id' => $course->id, 'order' => $i, 'title' => 'UK '.$i.' Contoh']);
    for ($l = 1; $l <= 3; $l++) {
        Lesson::factory()->create(['module_id' => $m->id, 'order' => $l, 'type' => 'text', 'title' => "Pelajaran $i.$l"]);
    }
    $mods[$i] = $m;
}

$order = 0;
$soal = [];
foreach ([1 => 2, 3 => 3, 5 => 4, 6 => 5] as $uk => $n) {
    for ($i = 1; $i <= $n; $i++) {
        $q = PostTestQuestion::create(['post_test_id' => $test->id, 'course_module_id' => $mods[$uk]->id, 'question_text' => "Soal UK{$uk} nomor {$i}", 'order' => ++$order, 'point' => 1]);
        foreach ([true, false, false] as $k => $benar) {
            PostTestOption::create(['post_test_question_id' => $q->id, 'option_text' => "Opsi {$k}", 'is_correct' => $benar, 'order' => $k + 1]);
        }
        $soal[$uk][] = $q;
    }
}

// Percobaan peserta yang selesai: memuat semua soal UK 3 dan dua soal pertama UK 5.
$percobaan = PostTestAttempt::create(['user_id' => $peserta->id, 'post_test_id' => $test->id, 'started_at' => now()->subHour(), 'completed_at' => now()->subMinutes(50), 'score' => 100, 'passed' => true]);
$urut = 0;
foreach (array_merge($soal[3], array_slice($soal[5], 0, 2)) as $q) {
    PostTestAttemptQuestion::create(['attempt_id' => $percobaan->id, 'question_id' => $q->id, 'course_module_id' => $q->course_module_id, 'module_title' => CourseModule::find($q->course_module_id)?->title, 'point' => 1, 'display_order' => ++$urut]);
    PostTestAnswer::create(['attempt_id' => $percobaan->id, 'question_id' => $q->id, 'selected_option_id' => $q->options()->where('is_correct', true)->value('id'), 'is_correct' => true]);
}

// Soal UK 3 sudah diarsipkan (modul "semua soalnya arsip": boleh dihapus, nilai lama tetap utuh).
PostTestQuestion::whereIn('id', collect($soal[3])->pluck('id'))->update(['archived_at' => now(), 'archived_by' => $admin->id]);

echo "course={$course->id} test={$test->id} admin={$admin->id} percobaan={$percobaan->id}\n";
