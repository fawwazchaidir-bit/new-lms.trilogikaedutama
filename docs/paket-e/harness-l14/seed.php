<?php

// Seed harness L-14 (video pratinjau di hero halaman program). Hanya untuk DB uji lokal, BUKAN produksi.
// Jalankan dari root repo dengan DB_* mengarah ke DB uji yang sudah di-migrate:  php docs/paket-e/harness-l14/seed.php
// Idempoten: kursus dicari lewat slug, modul dan pelajarannya dibuat ulang. Menolak jalan bila APP_ENV=production atau nama DB
// tidak memuat "l14" atau "test" (pengaman agar tidak pernah mengubah DB nyata).
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Category;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

$db = (string) config('database.connections.'.config('database.default').'.database');
if (app()->environment('production') || ! preg_match('/l14|test/i', $db)) {
    fwrite(STDERR, "ditolak: APP_ENV=production atau nama DB '{$db}' tidak memuat 'l14'/'test'.\n");
    exit(1);
}

foreach (['admin', 'instructor', 'student'] as $role) {
    Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
}

$instructor = User::firstOrCreate(['email' => 'pengajar-l14@example.test'], ['name' => 'Pengajar L14', 'password' => bcrypt('password'), 'email_verified_at' => now()]);
$instructor->assignRole('instructor');
$category = Category::firstOrCreate(['slug' => 'harness-l14'], ['name' => 'Harness L-14']);

// Flyer persegi dari thumbnail kursus (GD, tanpa berkas luar). Disajikan lewat `php artisan storage:link` atau router yang menyajikan /storage.
Storage::disk('public')->makeDirectory('thumbnails');
$gd = imagecreatetruecolor(800, 800);
imagefilledrectangle($gd, 0, 0, 800, 800, imagecolorallocate($gd, 140, 28, 28));
imagefilledrectangle($gd, 80, 560, 720, 700, imagecolorallocate($gd, 255, 192, 0));
ob_start();
imagejpeg($gd, null, 85);
Storage::disk('public')->put('thumbnails/harness-l14.jpg', (string) ob_get_clean());

$kursus = [
    // slug => [judul pelajaran pratinjau atau null, ID video atau null]
    'professional-trainer' => ['Pengantar Instruktur Profesional (pratinjau)', 'AbCdEfGhIjK'],
    'kelas-tanpa-video' => [null, null],
];

foreach ($kursus as $slug => [$judulPratinjau, $videoId]) {
    $course = Course::firstOrNew(['slug' => $slug]);
    $course->fill([
        'title' => $slug === 'professional-trainer' ? 'Professional Trainer' : 'Kelas Tanpa Video',
        'description' => 'Kuasai cara menyusun program, memandu kelas, dan mengevaluasi pelatihan.',
        'price' => 299000, 'status' => 'published', 'submission_enabled' => true, 'thumbnail' => 'thumbnails/harness-l14.jpg',
        'category_id' => $category->id, 'instructor_id' => $instructor->id,
    ])->save();

    CourseModule::where('course_id', $course->id)->get()->each(function ($module) {
        $module->lessons()->delete();
        $module->delete();
    });
    $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
    Lesson::create(['module_id' => $module->id, 'title' => 'Video 1', 'slug' => "v1-{$course->id}", 'type' => 'video', 'content' => 'x', 'duration' => 60, 'order' => 1]);

    if ($videoId !== null) {
        Lesson::create(['module_id' => $module->id, 'title' => $judulPratinjau, 'slug' => "pratinjau-{$course->id}", 'type' => 'video',
            'content' => 'https://youtu.be/'.$videoId, 'duration' => 60, 'order' => 2, 'is_preview' => true]);
    }
}

echo "seed harness L-14 ok (db={$db}): professional-trainer (video pratinjau + flyer), kelas-tanpa-video\n";
