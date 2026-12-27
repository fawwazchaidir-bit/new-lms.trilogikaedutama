<?php
/*
 * Data uji harness L-16b bagian B (materi teks dan tugas di HP). HANYA untuk database LOKAL khusus uji.
 *
 * Pemakaian (setelah `php artisan migrate` dan `php artisan db:seed` oleh pemanggil, dengan SEED_USER_PASSWORD = SANDI_UJI):
 *   SANDI_UJI=<sandi> php docs/paket-e/harness-l16b/seed-l16b.php . --urls=/tmp/l16b-urls.json
 *
 * Argumen pertama = direktori aplikasi. Membuat (idempoten) kursus `kursus-uji-l16b` dengan satu modul berisi
 *   1. materi teks lebar: tabel 12 kolom, dua tautan sangat panjang, kata panjang tanpa spasi, blok kode lebar, gambar 1600x500, iframe (dibuang
 *      RichText saat tampil), contoh kode berisi teks "<table>" dan "<pre>" (tidak boleh dibungkus), daftar, kutipan; dan
 *   2. tugas harian (soal PDF),
 * lalu sebuah kursus kedua `kursus-uji-l16b-struktur` (satu materi teks berisi tabel yang bersebelahan dengan h2/h3/h4/hr, tabel pertama dan terakhir
 * artikel, serta tabel di dalam blockquote dan butir daftar: struktur yang menguji margin desktop dan sel yang mewarisi `overflow-wrap`), dan
 * sembilan peserta dengan progres dan pengumpulan yang pas (kunci -> keadaan awal):
 *   teks (membuka pelajaran 1) | tugas (tugas harian kosong) | tugas-pending | tugas-graded | akhir (Tugas Akhir kosong) | akhir-pending | akhir-graded
 * Pelajaran dikunci berurutan, jadi tiap peserta dibuat berprogres pas. Kata sandi semua akun = SANDI_UJI (tidak ditulis di berkas mana pun).
 * MENJALANKAN ULANG skrip ini MENGEMBALIKAN semua peserta uji ke keadaan awal (menghapus pengumpulan, progres, dan berkas hasil uji lalu membuat ulang);
 * e2e.cjs memakainya di antara adegan yang mengubah data.
 * Tanggal pengumpulan/nilai TETAP (20-21 Des 2026) supaya tangkapan layar deterministik.
 *
 * Penolakan: APP_ENV bukan local, DB bukan 127.0.0.1/localhost, atau SANDI_UJI kosong/pendek. Skrip hanya menyentuh data uji miliknya sendiri
 * (kursus uji, akun uji-b16-*, folder lesson_submissions dan submissions/<id kursus uji>).
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$dir = realpath($argv[1] ?? '');
if (! $dir || ! is_file("$dir/artisan")) {
    fwrite(STDERR, "Pakai: php seed-l16b.php <direktori-aplikasi> [--urls=<berkas>]\n");
    exit(1);
}
$urlsOut = sys_get_temp_dir().'/l16b-urls.json';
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
use App\Models\LessonTaskSubmission;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

if (! app()->environment('local') || config('app.env') !== 'local') {
    fwrite(STDERR, "Ditolak: APP_ENV harus local.\n");
    exit(1);
}
$host = (string) config('database.connections.'.config('database.default').'.host');
if (! in_array($host, ['127.0.0.1', 'localhost'], true)) {
    fwrite(STDERR, "Ditolak: DB_HOST harus 127.0.0.1/localhost (bukan $host).\n");
    exit(1);
}

$local = Storage::disk('local');
$public = Storage::disk('public');

// --- Berkas PDF kecil (soal tugas dan contoh jawaban) dan gambar lebar untuk materi teks ---
$tmp = sys_get_temp_dir().'/l16b-seed-'.getmypid();
@mkdir($tmp, 0700, true);
$gen = __DIR__.'/make-pdf.php';
foreach (['soal-tugas-uji-b16.pdf' => 'Soal Tugas Uji', 'jawaban-contoh-b16.pdf' => 'Jawaban Contoh'] as $nama => $judul) {
    exec('php '.escapeshellarg($gen).' '.escapeshellarg("$tmp/$nama").' 1 '.escapeshellarg($judul).' 2>&1', $keluaran, $kode);
    if ($kode !== 0) {
        fwrite(STDERR, "Gagal membuat $nama: ".implode("\n", $keluaran)."\n");
        exit(1);
    }
}
$soal = file_get_contents("$tmp/soal-tugas-uji-b16.pdf");
$jawaban = file_get_contents("$tmp/jawaban-contoh-b16.pdf");
array_map('unlink', glob("$tmp/*.pdf"));
@rmdir($tmp);
$local->put('lesson_tasks/soal-tugas-uji-b16.pdf', $soal);

$gambar = imagecreatetruecolor(1600, 500);
imagefill($gambar, 0, 0, imagecolorallocate($gambar, 79, 70, 229));
imagestring($gambar, 5, 40, 40, 'Gambar lebar 1600x500 (materi teks uji)', imagecolorallocate($gambar, 255, 255, 255));
ob_start();
imagepng($gambar);
$public->put('uji-l16b/lebar-1600x500.png', ob_get_clean());

// --- Kursus, modul, pelajaran ---
$instruktur = User::role('instructor')->orderBy('id')->first();
$lain = User::role('instructor')->where('id', '!=', $instruktur?->id)->orderBy('id')->first();
$course = Course::where('slug', 'kursus-uji-l16b')->first() ?? new Course;
$course->forceFill([
    'category_id' => (int) (DB::table('categories')->value('id') ?? 1),
    'instructor_id' => $instruktur?->id ?? 2,
    'title' => 'Kursus Uji L-16b',
    'slug' => 'kursus-uji-l16b',
    'description' => 'Kursus uji untuk harness materi teks dan tugas di HP.',
    'price' => 0,
    'status' => 'published',
    'submission_enabled' => true,
    'submission_instructions' => 'Unggah laporan akhir Anda (satu berkas).',
])->save();
$modul = CourseModule::firstOrCreate(['course_id' => $course->id, 'title' => 'Modul Uji L-16b'], ['order' => 1]);

// Materi teks: elemen yang melebihi lebar HP, dan contoh kode yang memuat teks mirip tag (sanitizer menyimpannya sebagai &lt;table&gt;).
$kolom = ['Kode Unit', 'Judul Unit Kompetensi', 'Elemen Kompetensi', 'Kriteria Unjuk Kerja', 'Durasi (menit)', 'Metode', 'Asesor', 'Tempat Uji',
    'Bukti Kompetensi', 'Status', 'Catatan', 'Tanggal Uji'];
$th = '<tr>'.implode('', array_map(fn ($c) => "<th>$c</th>", $kolom)).'</tr>';
$baris = '';
foreach (range(1, 4) as $i) {
    $baris .= '<tr>'.implode('', array_map(fn ($c) => '<td>'.$c.' baris '.$i.' dengan isi cukup panjang</td>', $kolom)).'</tr>';
}
$urlPanjang = 'https://contoh.trilogikaedutama.id/materi/pelatihan/berbasis/kompetensi/dokumen-panjang-sekali-tanpa-spasi/'.str_repeat('segmen-url-panjang-', 8).'akhir?token='.str_repeat('abcdef0123456789', 6);
$teks = '<h2>Materi teks uji: elemen lebar</h2>'
    .'<p>Paragraf pembuka materi pelatihan. Tabel berikut sengaja memiliki 12 kolom supaya lebih lebar daripada layar HP.</p>'
    ."<table><thead>$th</thead><tbody>$baris</tbody></table>"
    .'<h3>Tautan dan kata panjang</h3>'
    ."<p>Tautan bertulis panjang: <a href=\"$urlPanjang\">$urlPanjang</a></p>"
    ."<p>Tautan polos tanpa anchor: $urlPanjang</p>"
    .'<p>Kata panjang tanpa spasi: '.str_repeat('Kompetensi', 14).'</p>'
    .'<h3>Blok kode lebar</h3>'
    .'<pre><code>$hasil = $peserta->map(fn ($p) =&gt; $p-&gt;nilai)-&gt;filter()-&gt;average(); // '.str_repeat('baris kode panjang sekali ', 9).'</code></pre>'
    .'<h3>Contoh kode berisi teks tag (tidak boleh dibungkus)</h3>'
    .'<pre><code>&lt;table&gt;&lt;tr&gt;&lt;td&gt;sel&lt;/td&gt;&lt;/tr&gt;&lt;/table&gt; dan &lt;pre&gt;</code></pre>'
    .'<h3>Gambar lebar</h3>'
    .'<figure><img src="/storage/uji-l16b/lebar-1600x500.png" width="1600" height="500" alt="Gambar lebar uji"><figcaption>Gambar 1600x500 dengan atribut width/height</figcaption></figure>'
    .'<h3>Iframe (dibuang saat tampil)</h3>'
    .'<iframe src="https://www.youtube.com/embed/dQw4w9WgXcQ" width="800" height="450" title="video"></iframe>'
    .'<ul><li>Butir daftar satu</li><li>Butir daftar dua dengan teks yang cukup panjang agar membungkus di layar sempit seperti HP 320 piksel.</li></ul>'
    .'<blockquote>Kutipan uji untuk memeriksa tampilan blockquote pada layar sempit.</blockquote>';

$L = [];
foreach ([
    1 => ['uji-b16-materi-teks', 'Materi Teks Lebar (uji)', 'text', $teks],
    2 => ['uji-b16-tugas-harian', 'Tugas Harian (uji)', 'task', 'lesson_tasks/soal-tugas-uji-b16.pdf'],
] as $urut => [$slug, $judul, $tipe, $isi]) {
    $L[$urut] = Lesson::updateOrCreate(['slug' => $slug], ['module_id' => $modul->id, 'title' => $judul, 'type' => $tipe, 'content' => $isi, 'duration' => 5, 'order' => $urut]);
}

// --- Kursus kedua: struktur HTML di sekitar tabel (margin desktop dan pewarisan overflow-wrap di HP) ---
$sel = fn (string $isi, int $kolom) => '<tr>'.implode('', array_map(fn ($i) => "<td>$isi kolom $i dengan isi cukup panjang</td>", range(1, $kolom))).'</tr>';
$tabel = fn (string $nama, int $kolom = 3) => '<table><thead><tr>'.implode('', array_map(fn ($i) => "<th>$nama $i</th>", range(1, $kolom))).'</tr></thead><tbody>'.$sel($nama, $kolom).$sel($nama, $kolom).'</tbody></table>';
$struktur = $tabel('Tabel pertama artikel')
    .'<p>Paragraf pemisah.</p>'.$tabel('Sesudah paragraf')
    .'<h2>Judul h2</h2>'.$tabel('Sesudah h2')
    .'<h3>Judul h3</h3>'.$tabel('Sesudah h3')
    .'<h4>Judul h4</h4>'.$tabel('Sesudah h4')
    .'<hr>'.$tabel('Sesudah hr')
    .'<blockquote>'.$tabel('Dalam blockquote', 8).'</blockquote>'
    .'<ul><li>'.$tabel('Dalam butir daftar', 8).'</li></ul>'
    .'<p>Paragraf penutup sebelum tabel terakhir.</p>'.$tabel('Tabel terakhir artikel');
$course2 = Course::where('slug', 'kursus-uji-l16b-struktur')->first() ?? new Course;
$course2->forceFill([
    'category_id' => (int) (DB::table('categories')->value('id') ?? 1),
    'instructor_id' => $instruktur?->id ?? 2,
    'title' => 'Kursus Uji L-16b Struktur',
    'slug' => 'kursus-uji-l16b-struktur',
    'description' => 'Kursus uji untuk struktur tabel pada materi teks.',
    'price' => 0,
    'status' => 'published',
    'submission_enabled' => false,
])->save();
$modul2 = CourseModule::firstOrCreate(['course_id' => $course2->id, 'title' => 'Modul Uji Struktur'], ['order' => 1]);
$pelajaranStruktur = Lesson::updateOrCreate(['slug' => 'uji-b16-struktur-tabel'], ['module_id' => $modul2->id, 'title' => 'Struktur Tabel (uji)', 'type' => 'text', 'content' => $struktur, 'duration' => 5, 'order' => 1]);
$uStruktur = User::where('email', 'uji-b16-struktur@trilogika.id')->first() ?? new User;
$uStruktur->forceFill(['name' => 'Peserta Uji Struktur', 'email' => 'uji-b16-struktur@trilogika.id', 'password' => $sandi, 'email_verified_at' => now()])->save();
if (! $uStruktur->hasRole('student')) {
    $uStruktur->assignRole('student');
}
Enrollment::updateOrCreate(['user_id' => $uStruktur->id, 'course_id' => $course2->id], ['status' => 'active', 'enrolled_at' => '2026-12-01 08:00:00', 'expires_at' => null]);

// --- Bersihkan hasil uji sebelumnya (hanya milik kursus uji dan folder pengumpulan harian) ---
foreach ($local->allFiles('lesson_submissions') as $f) {
    $local->delete($f);
}
foreach ($local->allFiles('submissions/'.$course->id) as $f) {
    $local->delete($f);
}
foreach ($local->allFiles('livewire-tmp') as $f) {
    $local->delete($f);
}
LessonTaskSubmission::whereIn('lesson_id', collect($L)->pluck('id'))->delete();
Submission::where('course_id', $course->id)->delete();
LessonProgress::whereIn('lesson_id', collect($L)->pluck('id'))->delete();

// --- Peserta: kunci => [nama, jumlah pelajaran selesai awal, status tugas harian, status Tugas Akhir] ---
$peserta = [
    'teks' => ['Teks', 0, null, null],
    'tugas' => ['Tugas Kosong', 1, null, null],
    'tugas-pending' => ['Tugas Menunggu', 2, 'pending', null],
    'tugas-graded' => ['Tugas Dinilai', 2, 'graded', null],
    'akhir' => ['Akhir Kosong', 2, null, null],
    'akhir-pending' => ['Akhir Menunggu', 2, null, 'pending'],
    'akhir-graded' => ['Akhir Dinilai', 2, null, 'graded'],
];
$akun = [];
foreach ($peserta as $kunci => [$nama, $selesai, $harian, $akhir]) {
    $email = "uji-b16-$kunci@trilogika.id";
    $u = User::where('email', $email)->first() ?? new User;
    $u->forceFill(['name' => "Peserta Uji $nama", 'email' => $email, 'password' => $sandi, 'email_verified_at' => now()])->save();
    if (! $u->hasRole('student')) {
        $u->assignRole('student');
    }
    Enrollment::updateOrCreate(['user_id' => $u->id, 'course_id' => $course->id], ['status' => 'active', 'enrolled_at' => '2026-12-01 08:00:00', 'expires_at' => null]);
    for ($o = 1; $o <= $selesai; $o++) {
        LessonProgress::updateOrCreate(['user_id' => $u->id, 'lesson_id' => $L[$o]->id], ['is_completed' => true, 'completed_at' => '2026-12-02 08:00:00']);
    }
    if ($harian) {
        $jalur = "lesson_submissions/uji-b16-$kunci.pdf";
        $local->put($jalur, $jawaban);
        LessonTaskSubmission::create([
            'user_id' => $u->id, 'lesson_id' => $L[2]->id, 'file_path' => $jalur, 'file_name' => 'jawaban-tugas-harian.pdf', 'file_type' => 'application/pdf',
            'file_size' => $local->size($jalur), 'notes' => 'Catatan peserta uji.', 'status' => $harian,
            'score' => $harian === 'graded' ? 85 : null,
            'feedback' => $harian === 'graded' ? "Bagus, struktur rencana sudah jelas.\nPerbaiki bagian evaluasi." : null,
            'graded_at' => $harian === 'graded' ? '2026-12-21 09:30:00' : null,
            'graded_by' => $harian === 'graded' ? $course->instructor_id : null,
        ]);
        DB::table('lesson_task_submissions')->where('user_id', $u->id)->where('lesson_id', $L[2]->id)->update(['created_at' => '2026-12-20 10:00:00', 'updated_at' => '2026-12-20 10:00:00']);
    }
    if ($akhir) {
        $jalur = 'submissions/'.$course->id.'/'.Str::uuid().'.pdf';
        $local->put($jalur, $jawaban);
        Submission::create([
            'user_id' => $u->id, 'course_id' => $course->id, 'file_path' => $jalur, 'file_name' => 'laporan-akhir.pdf', 'file_type' => 'application/pdf',
            'file_size' => $local->size($jalur), 'notes' => 'Catatan peserta uji.', 'status' => $akhir, 'is_late' => false,
            'score' => $akhir === 'graded' ? 90 : null, 'feedback' => $akhir === 'graded' ? 'Laporan lengkap dan rapi.' : null,
            'graded_at' => $akhir === 'graded' ? '2026-12-21 09:30:00' : null,
            'graded_by' => $akhir === 'graded' ? $course->instructor_id : null,
        ]);
        DB::table('submissions')->where('user_id', $u->id)->where('course_id', $course->id)->update(['created_at' => '2026-12-20 10:00:00', 'updated_at' => '2026-12-20 10:00:00']);
    }
    $akun[$kunci] = $email;
}

$dasar = '/courses/'.$course->slug.'/learn/';
$halaman = [
    'teks' => ['siapa' => $akun['teks'], 'path' => $dasar.$L[1]->slug, 'ket' => 'materi teks lebar'],
    'tugas' => ['siapa' => $akun['tugas'], 'path' => $dasar.$L[2]->slug, 'ket' => 'tugas harian kosong'],
    'tugas_pending' => ['siapa' => $akun['tugas-pending'], 'path' => $dasar.$L[2]->slug, 'ket' => 'tugas harian menunggu nilai'],
    'tugas_graded' => ['siapa' => $akun['tugas-graded'], 'path' => $dasar.$L[2]->slug, 'ket' => 'tugas harian dinilai'],
    'akhir' => ['siapa' => $akun['akhir'], 'path' => $dasar.'final-assignment', 'ket' => 'Tugas Akhir kosong'],
    'akhir_pending' => ['siapa' => $akun['akhir-pending'], 'path' => $dasar.'final-assignment', 'ket' => 'Tugas Akhir menunggu nilai'],
    'akhir_graded' => ['siapa' => $akun['akhir-graded'], 'path' => $dasar.'final-assignment', 'ket' => 'Tugas Akhir dinilai'],
    'teks_struktur' => ['siapa' => 'uji-b16-struktur@trilogika.id', 'path' => '/courses/'.$course2->slug.'/learn/'.$pelajaranStruktur->slug, 'ket' => 'materi teks: struktur di sekitar tabel'],
    // Halaman instruktur (kewenangan unduh foto): pemilik, instruktur lain, admin.
    'owner_tugas' => ['siapa' => $instruktur?->email, 'path' => "/admin/courses/{$course->id}/edit?tab=lesson-submissions", 'ket' => 'tugas masuk (pemilik)'],
    'owner_akhir' => ['siapa' => $instruktur?->email, 'path' => "/admin/courses/{$course->id}/submissions", 'ket' => 'Tugas Akhir masuk (pemilik)'],
];
file_put_contents($urlsOut, json_encode([
    'halaman' => $halaman,
    'kursus' => ['id' => $course->id, 'slug' => $course->slug],
    'pelajaran' => ['teks' => $L[1]->slug, 'tugas' => $L[2]->slug, 'id_tugas' => $L[2]->id],
    'akun' => $akun + ['owner' => $instruktur?->email, 'other' => $lain?->email],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
echo "Kursus {$course->slug} (id {$course->id}), 2 pelajaran, kursus {$course2->slug}, ".count($akun)." peserta; pemilik {$instruktur?->email}, instruktur lain {$lain?->email}\nAlamat halaman: $urlsOut\n";
