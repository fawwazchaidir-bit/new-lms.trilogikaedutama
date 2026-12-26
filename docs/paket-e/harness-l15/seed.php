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
// Bagian sampul dan pemutar (KS, KP, KL, KR, KQ) memakai disk publik (storage/app/public): jalankan `php artisan storage:link` sekali.
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Category;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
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

// Gambar uji buatan GD (tanpa berkas dari luar repo, deterministik). Sampul berat: 1280x720 JPG +-200 KB, seperti sampul yang membuat LCP L-14 memburuk.
$gambar = function (int $lebar, int $tinggi, int $bentuk, int $kualitas): string {
    mt_srand(20261226);
    $img = imagecreatetruecolor($lebar, $tinggi);
    for ($y = 0; $y < $tinggi; $y += 2) {
        imagefilledrectangle($img, 0, $y, $lebar, $y + 2, imagecolorallocate($img, 140 + ($y % 100), 30 + ($y % 60), 40));
    }
    for ($i = 0; $i < $bentuk; $i++) {
        imagefilledellipse($img, mt_rand(0, $lebar), mt_rand(0, $tinggi), mt_rand(8, 60), mt_rand(8, 60),
            imagecolorallocatealpha($img, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255), mt_rand(40, 100)));
    }
    ob_start();
    imagejpeg($img, null, $kualitas);

    return (string) ob_get_clean();
};
$berkasSampul = sys_get_temp_dir().'/harness-l15-sampul-berat.jpg';
file_put_contents($berkasSampul, $gambar(1280, 720, 300, 90));
Storage::disk('public')->put('thumbnails/harness-l15-flyer.jpg', $gambar(1080, 1080, 600, 85));
$judulPanjang = trim(substr(str_repeat('Pelatihan instruktur profesional dari nol hingga mahir ', 4), 0, 150));
$kartuPadat = ['thumbnail' => 'thumbnails/harness-l15-flyer.jpg', 'next_batch_at' => now()->addDays(21), 'seats_left' => 18];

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
    // Bagian publik L-15 (sampul yang dikecilkan, pemutar tanpa judul bertumpuk, tinggi flyer). Elemen ke-7 = atribut kursus tambahan.
    // KS: sampul diunggah e2e lewat formulir admin (berkas berat dari $berkasSampul). KP: sampul LAMA (diunggah sebelum L-15, tanpa
    // salinan) untuk perintah program:posters. KL: judul pratinjau 150 karakter. KR/KQ: kartu padat (batch + kuota) dengan flyer persegi,
    // dengan dan tanpa pemutar di hero: tinggi flyer harus sama dan harga + tombol Beli terlihat.
    'KS' => ['h15-ks-unggah-sampul', 'KS unggah sampul berat', null, 'published', $pemilik, [
        ['Pratinjau KS', 'video', $yt('KSPreviewVd'), true, 1],
    ]],
    'KP' => ['h15-kp-sampul-lama', 'KP sampul lama sebelum L-15', null, 'published', $pemilik, [
        ['Pratinjau KP', 'video', $yt('KPPreviewVd'), true, 1],
    ]],
    'KL' => ['h15-kl-judul-panjang', 'KL judul pratinjau panjang', null, 'published', $pemilik, [
        [$judulPanjang, 'video', $yt('KLPreviewVd'), true, 1],
    ]],
    'KR' => ['h15-kr-flyer-dengan-pratinjau', 'KR flyer dengan pratinjau', null, 'published', $pemilik, [
        ['Pratinjau KR', 'video', $yt('KRPreviewVd'), true, 1],
    ], $kartuPadat],
    'KQ' => ['h15-kq-flyer-tanpa-pratinjau', 'KQ flyer tanpa pratinjau', null, 'published', $pemilik, [
        ['Video biasa KQ', 'video', $yt('KQBiasaVid1'), false, 1],
    ], $kartuPadat],
];

$peta = ['db' => $db, 'kursus' => []];

foreach ($kursus as $kode => $definisi) {
    [$slug, $judul, $perkenalan, $status, $pengajar, $pelajaran] = $definisi;
    $course = Course::firstOrNew(['slug' => $slug]);
    $course->forceFill(array_merge([
        'title' => $judul, 'description' => 'Kelas uji L-15: '.$judul.'.', 'price' => 299000, 'status' => $status, 'submission_enabled' => true,
        'category_id' => $kategori->id, 'instructor_id' => $pengajar->id, 'intro_video_url' => $perkenalan, 'page_content' => null,
        'thumbnail' => null, 'next_batch_at' => null, 'seats_left' => null,
    ], $definisi[6] ?? []))->save();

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

    if ($kode === 'KP') {
        // Sampul LAMA: diunggah sebelum L-15 (tanpa catatan salinan), jadi page_content hanya memuat jalurnya. Ditulis lewat ProgramUploads,
        // seperti kode produksi (nama berkas acak di program/{id}/).
        Storage::disk('public')->deleteDirectory('program/'.$course->id);
        $jalur = 'program/'.$course->id.'/'.substr(sha1($slug), 0, 24).'.jpg';
        Storage::disk('public')->put($jalur, file_get_contents($berkasSampul));
        $course->forceFill(['page_content' => ['preview_poster' => 'storage/'.$jalur]])->save();
    }

    if ($kode === 'KS') {
        Storage::disk('public')->deleteDirectory('program/'.$course->id); // unggahan e2e sebelumnya dibersihkan
    }
}
$peta['berkas'] = ['sampul' => $berkasSampul, 'bytes' => filesize($berkasSampul)];

$berkas = getenv('PETA') ?: sys_get_temp_dir().'/harness-l15-courses.json';
file_put_contents($berkas, json_encode($peta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

echo "seed harness L-15 ok (db={$db}): ".implode(', ', array_keys($kursus))." | peta: {$berkas}\n";
echo "akun: admin@l15.test, pemilik@l15.test, lain@l15.test, peserta@l15.test (kata sandi = SANDI_UJI)\n";
