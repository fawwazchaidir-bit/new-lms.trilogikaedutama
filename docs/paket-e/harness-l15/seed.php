<?php

// Seed harness L-15 (admin tahu video mana yang tayang sebagai pratinjau di halaman program). Hanya untuk DB uji lokal, BUKAN produksi.
// Jalankan dari root repo dengan DB_* mengarah ke DB uji yang sudah di-migrate dan SANDI_UJI diisi (kata sandi uji BARU, bukan kata
// sandi nyata; tidak ada kata sandi di repo):
//
//     SANDI_UJI='<sandi-acak-minimal-12-karakter>' php docs/paket-e/harness-l15/seed.php
//
// Idempoten: pengguna dicari lewat email, kursus lewat slug, modul dan pelajarannya dibuat ulang (jalankan ulang untuk mengembalikan
// kursus yang diubah e2e.cjs, mis. h15-rp). Menolak jalan bila APP_ENV=production atau nama DB tidak memuat "l15" atau "test".
// Menulis peta kursus (kode -> id, slug, pelajaran) ke $PETA (bawaan: <tmp>/harness-l15-courses.json) yang dibaca e2e.cjs.
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Category;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

$db = (string) config('database.connections.'.config('database.default').'.database');
if (app()->environment('production') || ! preg_match('/l15|test/i', $db)) {
    fwrite(STDERR, "ditolak: APP_ENV=production atau nama DB '{$db}' tidak memuat 'l15'/'test'.\n");
    exit(1);
}

$sandi = (string) getenv('SANDI_UJI');
if (strlen($sandi) < 12) {
    fwrite(STDERR, "SANDI_UJI kosong atau kurang dari 12 karakter (kata sandi uji acak, isi lewat lingkungan).\n");
    exit(1);
}

app(PermissionRegistrar::class)->forgetCachedPermissions();
foreach (['admin', 'instructor', 'student'] as $role) {
    Role::findOrCreate($role, 'web');
}

$akun = function (string $email, string $nama, string $peran) use ($sandi): User {
    $user = User::firstOrNew(['email' => $email]);
    $user->forceFill(['name' => $nama, 'password' => Hash::make($sandi), 'email_verified_at' => now()])->save();
    $user->syncRoles([$peran]);

    return $user;
};

$admin = $akun('admin@l15.test', 'Admin L15', 'admin');
$pemilik = $akun('pemilik@l15.test', 'Instruktur Pemilik L15', 'instructor'); // pemilik semua kursus h15-* kecuali kx
$lain = $akun('lain@l15.test', 'Instruktur Lain L15', 'instructor');         // pemilik h15-kx saja
$peserta = $akun('peserta@l15.test', 'Peserta L15', 'student');

$kategori = Category::firstOrCreate(['slug' => 'harness-l15'], ['name' => 'Harness L-15']);

$yt = fn (string $id) => 'https://www.youtube.com/watch?v='.$id;

/**
 * Pelajaran: [judul, tipe, isi, pratinjau, nomor modul]. Isi video = tautan YouTube; document = jalur PDF (berkas tidak perlu ada).
 * Kursus: kode => [slug, judul, perkenalan, status, pemilik, pelajaran[]].
 */
$kursus = [
    'K1' => ['h15-k1-perkenalan-kosong', 'K1 perkenalan kosong, satu pratinjau', null, 'published', $pemilik, [
        ['Pratinjau K1', 'video', $yt('K1PreviewVd'), true, 1],
        ['Materi PDF K1', 'document', 'lesson_documents/materi-k1.pdf', false, 1],
        ['Video biasa K1', 'video', $yt('K1BiasaVid1'), false, 2],
    ]],
    'K2' => ['h15-k2-perkenalan-terisi', 'K2 perkenalan terisi', $yt('K2IntroVid1'), 'published', $pemilik, [
        ['Pratinjau K2 (kalah dari perkenalan)', 'video', $yt('K2PreviewVd'), true, 1],
        ['Materi PDF K2', 'document', 'lesson_documents/materi-k2.pdf', false, 1],
    ]],
    'K3' => ['h15-k3-dua-pratinjau', 'K3 dua pratinjau', null, 'published', $pemilik, [
        ['Pratinjau pertama K3', 'video', $yt('K3PreviewA1'), true, 1],
        ['Pratinjau kedua K3', 'video', $yt('K3PreviewB2'), true, 2],
    ]],
    'K4' => ['h15-k4-pratinjau-pdf-saja', 'K4 pratinjau PDF saja', null, 'published', $pemilik, [
        ['Panduan PDF K4', 'document', 'lesson_documents/panduan-k4.pdf', true, 1],
        ['Video biasa K4', 'video', $yt('K4BiasaVid1'), false, 1],
    ]],
    'K5' => ['h15-k5-perkenalan-tidak-sah', 'K5 perkenalan tidak sah', 'https://vimeo.com/123456789', 'published', $pemilik, [
        ['Pratinjau K5 (tayang karena perkenalan tak sah)', 'video', $yt('K5PreviewVd'), true, 1],
    ]],
    // RP: dua pelajaran video TANPA pratinjau dan tanpa perkenalan; e2e.cjs mengubahnya (skenario laporan pemilik). Jalankan ulang seed.
    'RP' => ['h15-rp-laporan-pemilik', 'RP laporan pemilik', null, 'published', $pemilik, [
        ['Pelajaran A', 'video', $yt('RPvideoA001'), false, 1],
        ['Pelajaran B', 'video', $yt('RPvideoB002'), false, 1],
    ]],
    'KD' => ['h15-kd-draf', 'KD kursus draf', null, 'draft', $pemilik, [
        ['Pratinjau KD', 'video', $yt('KDPreviewVd'), true, 1],
    ]],
    'KX' => ['h15-kx-milik-lain', 'KX milik instruktur lain', null, 'published', $lain, [
        ['Pratinjau KX', 'video', $yt('KXPreviewVd'), true, 1],
    ]],
];

$peta = ['db' => $db, 'kursus' => []];

foreach ($kursus as $kode => [$slug, $judul, $perkenalan, $status, $pengajar, $pelajaran]) {
    $course = Course::firstOrNew(['slug' => $slug]);
    $course->forceFill([
        'title' => $judul, 'description' => 'Kelas uji L-15: '.$judul.'.', 'price' => 299000, 'status' => $status, 'submission_enabled' => true,
        'category_id' => $kategori->id, 'instructor_id' => $pengajar->id, 'intro_video_url' => $perkenalan, 'page_content' => null,
    ])->save();

    CourseModule::where('course_id', $course->id)->get()->each(function ($module) {
        $module->lessons()->delete();
        $module->delete();
    });

    $modul = [];
    $urutan = [];
    $daftar = [];
    foreach ($pelajaran as $n => [$judulPelajaran, $tipe, $isi, $pratinjau, $nomorModul]) {
        $modul[$nomorModul] ??= CourseModule::create(['course_id' => $course->id, 'title' => 'Modul '.$nomorModul, 'order' => $nomorModul]);
        $urutan[$nomorModul] = ($urutan[$nomorModul] ?? 0) + 1;
        $lesson = Lesson::create([
            'module_id' => $modul[$nomorModul]->id, 'title' => $judulPelajaran, 'slug' => "h15-{$course->id}-".($n + 1), 'type' => $tipe,
            'content' => $isi, 'duration' => 60, 'order' => $urutan[$nomorModul], 'is_preview' => $pratinjau,
        ]);
        $daftar[] = ['id' => $lesson->id, 'judul' => $judulPelajaran, 'tipe' => $tipe, 'pratinjau' => $pratinjau];
    }

    $peta['kursus'][$kode] = ['id' => $course->id, 'slug' => $slug, 'judul' => $judul, 'status' => $status, 'perkenalan' => $perkenalan, 'pelajaran' => $daftar];
}

$berkas = getenv('PETA') ?: sys_get_temp_dir().'/harness-l15-courses.json';
file_put_contents($berkas, json_encode($peta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

echo "seed harness L-15 ok (db={$db}): ".implode(', ', array_keys($kursus))." | peta: {$berkas}\n";
echo "akun: admin@l15.test, pemilik@l15.test, lain@l15.test, peserta@l15.test (kata sandi = SANDI_UJI)\n";
