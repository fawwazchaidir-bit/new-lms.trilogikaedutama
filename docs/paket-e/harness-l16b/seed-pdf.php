<?php
/*
 * Data uji harness L-16b bagian A (viewer PDF di HP). HANYA untuk database LOKAL khusus uji.
 *
 * Pemakaian (setelah `php artisan migrate` dan `php artisan db:seed` oleh pemanggil, dengan SEED_USER_PASSWORD = SANDI_UJI):
 *   SANDI_UJI=<sandi> php docs/paket-e/harness-l16b/seed-pdf.php . --urls=/tmp/l16b-pdf-urls.json
 *
 * Argumen pertama = direktori aplikasi. Membuat (idempoten): kursus `kursus-uji-l16b-pdf` dengan satu modul berisi
 *   1. PDF 30 halaman A4 (nomor halaman besar; dibuat make-pdf.php, tanpa pustaka) dan
 *   2. PDF 1 halaman,
 * lalu dua peserta: `uji-b16a-pdf30@trilogika.id` (membuka pelajaran 1) dan `uji-b16a-pdf1@trilogika.id` (pelajaran 1 selesai, membuka 2).
 * Pelajaran dikunci berurutan, jadi tiap peserta dibuat berprogres pas. Kata sandi kedua akun = SANDI_UJI (tidak ditulis di berkas mana pun).
 * Alamat halaman ditulis ke --urls (format sama dengan harness-l16a: halaman -> {siapa, path}) dan dibaca e2e-pdf.cjs.
 *
 * Penolakan: APP_ENV bukan local, DB bukan 127.0.0.1/localhost, atau SANDI_UJI kosong/pendek. Skrip hanya MENAMBAH/memperbarui data uji miliknya sendiri
 * (kursus, pelajaran, dua akun); tidak menyentuh akun lain.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$dir = realpath($argv[1] ?? '');
if (! $dir || ! is_file("$dir/artisan")) {
    fwrite(STDERR, "Pakai: php seed-pdf.php <direktori-aplikasi> [--urls=<berkas>]\n");
    exit(1);
}
$urlsOut = sys_get_temp_dir().'/l16b-pdf-urls.json';
foreach (array_slice($argv, 2) as $a) {
    if (str_starts_with($a, '--urls=')) {
        $urlsOut = substr($a, 7);
    }
}
$sandi = getenv('SANDI_UJI');
if (! $sandi || strlen($sandi) < 12) {
    fwrite(STDERR, "SANDI_UJI wajib diisi (minimal 12 karakter).\n");
    exit(1);
}

chdir($dir);
require "$dir/vendor/autoload.php";
$app = require "$dir/bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

if (! app()->environment('local') || config('app.env') !== 'local') {
    fwrite(STDERR, "Ditolak: APP_ENV harus local.\n");
    exit(1);
}
$host = (string) config('database.connections.'.config('database.default').'.host');
if (! in_array($host, ['127.0.0.1', 'localhost'], true)) {
    fwrite(STDERR, "Ditolak: DB_HOST harus 127.0.0.1/localhost (bukan $host).\n");
    exit(1);
}

// --- Berkas PDF (disk privat, jalur yang sama dengan unggahan instruktur) ---
$tmp = sys_get_temp_dir().'/l16b-pdf-'.getmypid();
@mkdir($tmp, 0700, true);
$gen = __DIR__.'/make-pdf.php';
foreach ([['uji-b16a-30-halaman.pdf', 30, 'PDF Uji 30 Halaman'], ['uji-b16a-1-halaman.pdf', 1, 'PDF Uji 1 Halaman']] as [$nama, $n, $judul]) {
    exec('php '.escapeshellarg($gen).' '.escapeshellarg("$tmp/$nama").' '.(int) $n.' '.escapeshellarg($judul).' 2>&1', $keluaran, $kode);
    if ($kode !== 0) {
        fwrite(STDERR, "Gagal membuat $nama: ".implode("\n", $keluaran)."\n");
        exit(1);
    }
    Storage::disk('local')->put("lesson_documents/$nama", file_get_contents("$tmp/$nama"));
    @unlink("$tmp/$nama");
}
@rmdir($tmp);

// --- Kursus, modul, pelajaran ---
$instruktur = User::role('instructor')->orderBy('id')->first();
$course = Course::where('slug', 'kursus-uji-l16b-pdf')->first() ?? new Course;
$course->forceFill([
    'category_id' => (int) (DB::table('categories')->value('id') ?? 1),
    'instructor_id' => $instruktur?->id ?? 2,
    'title' => 'Kursus Uji L-16b (PDF)',
    'slug' => 'kursus-uji-l16b-pdf',
    'description' => 'Kursus uji untuk harness viewer PDF di HP.',
    'price' => 0,
    'status' => 'published',
])->save();
$modul = CourseModule::firstOrCreate(['course_id' => $course->id, 'title' => 'Modul Uji PDF'], ['order' => 1]);
$L = [];
foreach ([
    1 => ['uji-b16a-pdf-30-halaman', 'PDF Uji 30 Halaman', 'lesson_documents/uji-b16a-30-halaman.pdf'],
    2 => ['uji-b16a-pdf-1-halaman', 'PDF Uji 1 Halaman', 'lesson_documents/uji-b16a-1-halaman.pdf'],
] as $urut => [$slug, $judul, $berkas]) {
    $L[$urut] = Lesson::updateOrCreate(['slug' => $slug], ['module_id' => $modul->id, 'title' => $judul, 'type' => 'document', 'content' => $berkas, 'duration' => 5, 'order' => $urut]);
}

// --- Dua peserta (keadaan awal dipulihkan tiap kali skrip dijalankan) ---
$akun = [];
foreach (['pdf30' => ['PDF 30', 0], 'pdf1' => ['PDF 1', 1]] as $kunci => [$nama, $selesai]) {
    $email = "uji-b16a-$kunci@trilogika.id";
    $u = User::where('email', $email)->first() ?? new User;
    $u->forceFill(['name' => "Peserta Uji $nama", 'email' => $email, 'password' => $sandi, 'email_verified_at' => now()])->save();
    if (! $u->hasRole('student')) {
        $u->assignRole('student');
    }
    LessonProgress::where('user_id', $u->id)->whereIn('lesson_id', collect($L)->pluck('id'))->delete();
    Enrollment::updateOrCreate(['user_id' => $u->id, 'course_id' => $course->id], ['status' => 'active', 'enrolled_at' => now()->subDays(20), 'expires_at' => null]);
    for ($o = 1; $o <= $selesai; $o++) {
        LessonProgress::updateOrCreate(['user_id' => $u->id, 'lesson_id' => $L[$o]->id], ['is_completed' => true, 'completed_at' => now()->subDays(5)]);
    }
    $akun[$kunci] = $email;
}

$urls = ['halaman' => [
    'pdf30' => ['siapa' => $akun['pdf30'], 'path' => '/courses/'.$course->slug.'/learn/'.$L[1]->slug, 'ket' => 'PDF 30 halaman'],
    'pdf1' => ['siapa' => $akun['pdf1'], 'path' => '/courses/'.$course->slug.'/learn/'.$L[2]->slug, 'ket' => 'PDF 1 halaman'],
]];
file_put_contents($urlsOut, json_encode($urls, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
echo "Kursus {$course->slug} (id {$course->id}), 2 pelajaran PDF, akun: ".implode(', ', $akun)."\nAlamat halaman: $urlsOut\n";
