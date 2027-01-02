<?php
/*
 * Data uji harness L-16a (kelas dan tes di HP). HANYA untuk database LOKAL khusus uji.
 *
 * Pemakaian (setelah `php artisan migrate:fresh` dan `php artisan db:seed` oleh pemanggil, dengan SEED_USER_PASSWORD = SANDI_UJI):
 *   SANDI_UJI=<sandi> php docs/paket-e/harness-l16a/seed-l16a.php .                       # seluruh data uji + daftar alamat halaman
 *   SANDI_UJI=<sandi> php docs/paket-e/harness-l16a/seed-l16a.php . --urls=/tmp/l16a-urls.json
 *   SANDI_UJI=<sandi> php docs/paket-e/harness-l16a/seed-l16a.php . --reset=<email>       # kembalikan SATU peserta ke keadaan awal
 *
 * Argumen pertama = direktori aplikasi. Daftar alamat halaman ditulis ke --urls (bawaan: <dir sementara>/l16a-urls.json) dan dibaca e2e.cjs.
 * Penolakan: APP_ENV bukan local, DB bukan 127.0.0.1/localhost, SANDI_UJI kosong/pendek, atau tabel users berisi akun non-demo (SeedGuard).
 * Aman dijalankan berulang (idempoten). Skrip ini mengganti kata sandi SEMUA akun di DB uji dengan SANDI_UJI; tidak ada kata sandi
 * yang ditulis di berkas mana pun.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$dir = realpath($argv[1] ?? '');
if (! $dir || ! is_file("$dir/artisan")) {
    fwrite(STDERR, "Pakai: php seed-l16a.php <direktori-aplikasi> [--urls=<berkas>] [--reset=<email>]\n");
    exit(1);
}
$resetEmail = null;
$urlsOut = sys_get_temp_dir().'/l16a-urls.json';
foreach (array_slice($argv, 2) as $a) {
    if (str_starts_with($a, '--reset=')) {
        $resetEmail = substr($a, 8);
    }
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

use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseGrade;
use App\Models\CourseModule;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\LessonTaskSubmission;
use App\Models\PostTest;
use App\Models\PostTestAnswer;
use App\Models\PostTestAttempt;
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
Database\Seeders\Support\SeedGuard::pastikan(); // menolak DB yang berisi akun non-demo

$now = now();

// ---------------------------------------------------------------------------------------------------------------------
// Pembantu
// ---------------------------------------------------------------------------------------------------------------------

function u(string $email): User
{
    return User::where('email', $email)->firstOrFail();
}

/** Hapus semua keadaan dinamis milik satu peserta (percobaan tes, progres, kiriman tugas, sertifikat, nilai, enrollment). */
function bersihkan(User $user): void
{
    $attemptIds = PostTestAttempt::where('user_id', $user->id)->pluck('id');
    if ($attemptIds->isNotEmpty()) {
        DB::table('post_test_answers')->whereIn('attempt_id', $attemptIds)->delete();
        DB::table('post_test_attempt_questions')->whereIn('attempt_id', $attemptIds)->delete();
        DB::table('post_test_attempts')->whereIn('id', $attemptIds)->delete();
    }
    $quizIds = DB::table('quiz_attempts')->where('user_id', $user->id)->pluck('id');
    if ($quizIds->isNotEmpty()) {
        DB::table('quiz_answers')->whereIn('attempt_id', $quizIds)->delete();
        DB::table('quiz_attempts')->whereIn('id', $quizIds)->delete();
    }
    foreach (['lesson_progress', 'lesson_task_submissions', 'submissions', 'certificates', 'course_grades', 'enrollments'] as $t) {
        DB::table($t)->where('user_id', $user->id)->delete();
    }
}

function daftar(User $user, Course $c, ?Carbon\Carbon $kedaluwarsa = null): void
{
    Enrollment::updateOrCreate(
        ['user_id' => $user->id, 'course_id' => $c->id],
        ['status' => 'active', 'enrolled_at' => now()->subDays(20), 'expires_at' => $kedaluwarsa]
    );
}

/** Tandai selesai semua pelajaran kursus (atau hanya $idLesson bila diberikan). */
function selesaikan(User $user, Course $c, ?array $idLesson = null): void
{
    $ids = $idLesson ?? Lesson::whereIn('module_id', $c->modules()->pluck('id'))->pluck('id')->all();
    foreach ($ids as $id) {
        LessonProgress::updateOrCreate(
            ['user_id' => $user->id, 'lesson_id' => $id],
            ['is_completed' => true, 'completed_at' => now()->subDays(5)]
        );
    }
}

function buatTes(Course $c, string $tipe, string $judul, bool $petakanUK): PostTest
{
    $t = PostTest::withoutGlobalScopes()->firstOrCreate(
        ['course_id' => $c->id, 'type' => $tipe],
        ['title' => $judul, 'duration_minutes' => 30, 'is_active' => 1, 'passing_score' => 60, 'allow_retry' => $tipe === 'post_test', 'max_attempts' => 3]
    );
    // Soal dipetakan ke UK: mode "total dibagi rata" dengan N=12 supaya peserta tetap menerima SEMUA 12 soal (4 per UK).
    $t->update(['random_questions_count' => $petakanUK ? 12 : null]);
    if (DB::table('post_test_questions')->where('post_test_id', $t->id)->count() > 0) {
        return $t;
    }
    $mods = $c->modules()->orderBy('order')->pluck('id')->take(3)->values();
    for ($i = 1; $i <= 12; $i++) {
        $q = DB::table('post_test_questions')->insertGetId([
            'post_test_id' => $t->id,
            'course_module_id' => $petakanUK ? $mods[intdiv($i - 1, 4)] : null,
            'question_text' => "Soal $i: Langkah pertama dalam menyusun rencana pelatihan berbasis kompetensi adalah melakukan analisis kebutuhan. Manakah pernyataan yang paling tepat?",
            'order' => $i,
            'point' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        foreach (range(0, 3) as $k) {
            DB::table('post_test_options')->insert([
                'post_test_question_id' => $q,
                'option_text' => 'Pilihan '.chr(65 + $k).' dengan uraian jawaban yang cukup panjang untuk dua baris',
                'is_correct' => $k === 0,
                'order' => $k,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    return $t;
}

/** Percobaan SELESAI untuk $user: $benar dari 12 soal dijawab benar (opsi pertama = benar). */
function percobaanSelesai(User $user, PostTest $t, int $benar): PostTestAttempt
{
    $start = now()->subDays(3);
    $a = PostTestAttempt::create([
        'user_id' => $user->id,
        'post_test_id' => $t->id,
        'score' => 0,
        'passed' => false,
        'started_at' => $start,
        'question_order_seed' => random_int(100000, 999999),
    ]);
    $qs = $t->generateQuestionsForAttempt($a);
    $n = $qs->count();
    foreach ($qs as $idx => $q) {
        $opts = $q->options->sortBy('order')->values();
        $pilih = $idx < $benar ? $opts->firstWhere('is_correct', true) : $opts->firstWhere('is_correct', false);
        PostTestAnswer::create(['attempt_id' => $a->id, 'question_id' => $q->id, 'selected_option_id' => $pilih->id, 'is_correct' => (bool) $pilih->is_correct]);
    }
    $skor = round($benar / max(1, $n) * 100, 2);
    $a->update(['score' => $skor, 'passed' => $skor >= $t->passing_score, 'completed_at' => $start->copy()->addMinutes(18)]);

    return $a->fresh();
}

/** Percobaan BERJALAN (belum selesai) dengan urutan soal tetap 1..12 dan benih acak pilihan tetap; $dijawab soal pertama sudah terjawab. */
function percobaanBerjalan(User $user, PostTest $t, int $dijawab, int $menitLalu = 1): PostTestAttempt
{
    $a = PostTestAttempt::create([
        'user_id' => $user->id, 'post_test_id' => $t->id, 'score' => 0, 'passed' => false,
        'started_at' => now()->subMinutes($menitLalu), 'question_order_seed' => 123456,
    ]);
    $qs = $t->questions()->with('options')->orderBy('order')->get();
    foreach ($qs as $i => $q) {
        DB::table('post_test_attempt_questions')->insert([
            'attempt_id' => $a->id, 'question_id' => $q->id, 'course_module_id' => $q->course_module_id,
            'module_title' => null, 'point' => $q->point, 'display_order' => $i + 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($i < $dijawab) {
            $pilih = $q->options->sortBy('order')->values()[$i % 4];
            PostTestAnswer::create(['attempt_id' => $a->id, 'question_id' => $q->id, 'selected_option_id' => $pilih->id, 'is_correct' => (bool) $pilih->is_correct]);
        }
    }

    return $a;
}

function nilaiAkhir(User $user, Course $c, float $skor): void
{
    CourseGrade::updateOrCreate(
        ['user_id' => $user->id, 'course_id' => $c->id],
        ['quiz_avg_score' => $skor, 'post_test_score' => $skor, 'final_score' => $skor, 'grade' => CourseGrade::GRADE_VERY_GOOD, 'passed' => true, 'calculated_at' => now()]
    );
}

function sertifikat(User $user, Course $c, string $kode): Certificate
{
    // UUID deterministik (sama di tiap DB uji), supaya alamat validasi sertifikat sama antara salinan SEBELUM dan SESUDAH.
    $uuid = sprintf('5f0d916a-0000-4000-8000-%012d', (int) substr($kode, -5));

    return Certificate::updateOrCreate(
        ['user_id' => $user->id, 'course_id' => $c->id],
        ['certificate_code' => $kode, 'uuid' => $uuid, 'status' => 'published', 'final_score' => 90, 'grade' => 'Very Good', 'issued_at' => now()->subDays(2)]
    );
}

// ---------------------------------------------------------------------------------------------------------------------
// Berkas (PDF, soal tugas, video mp4)
// ---------------------------------------------------------------------------------------------------------------------

function buatBerkas(): array
{
    $local = Storage::disk('local');
    $public = Storage::disk('public');
    $hasil = [];

    $pdf30 = 'lesson_documents/uji-l16-30-halaman.pdf';
    if (! $local->exists($pdf30)) {
        $pdf = new Spipu\Html2Pdf\Html2Pdf('P', 'A4', 'en');
        $h = '';
        for ($i = 1; $i <= 30; $i++) {
            $h .= '<page><h1>Unit Kompetensi '.$i.'</h1><p>'.str_repeat('Menyusun rencana pelatihan berbasis kompetensi sesuai SKKNI. ', 40).'</p></page>';
        }
        $pdf->writeHTML($h);
        $local->put($pdf30, $pdf->output('', 'S'));
    }
    $hasil['pdf'] = $pdf30;

    $tugas = 'lesson_tasks/soal-tugas-uji-l16.pdf';
    if (! $local->exists($tugas)) {
        $pdf = new Spipu\Html2Pdf\Html2Pdf('P', 'A4', 'en');
        $pdf->writeHTML('<page><h1>Soal Tugas Praktik</h1><p>Susunlah rencana pelatihan berbasis kompetensi untuk satu unit kompetensi.</p></page>');
        $local->put($tugas, $pdf->output('', 'S'));
    }
    $hasil['tugas'] = $tugas;

    $kirim = 'lesson_submissions/jawaban-uji-l16.pdf';
    if (! $local->exists($kirim)) {
        $local->put($kirim, $local->get($tugas));
    }
    $hasil['kirim'] = $kirim;

    $akhir = 'submissions/tugas-akhir-uji-l16.pdf';
    if (! $local->exists($akhir)) {
        $local->put($akhir, $local->get($tugas));
    }
    $hasil['akhir'] = $akhir;

    $mp4 = 'lesson_videos/uji-l16.mp4';
    if (! $public->exists($mp4)) {
        $public->makeDirectory('lesson_videos');
        $tmp = $public->path($mp4);
        $cmd = 'ffmpeg -y -loglevel error -f lavfi -i testsrc=duration=8:size=640x360:rate=15 -f lavfi -i sine=frequency=440:duration=8 '
            .'-c:v libx264 -pix_fmt yuv420p -c:a aac -shortest -movflags +faststart '.escapeshellarg($tmp).' 2>&1';
        exec($cmd, $out, $rc);
        if ($rc !== 0 || ! is_file($tmp) || filesize($tmp) < 1000) {
            // cadangan: mpeg4 bila libx264 tidak ada
            exec('ffmpeg -y -loglevel error -f lavfi -i testsrc=duration=8:size=640x360:rate=15 -c:v mpeg4 -pix_fmt yuv420p -movflags +faststart '.escapeshellarg($tmp).' 2>&1', $out2, $rc2);
        }
    }
    $hasil['mp4'] = $mp4;

    // tautan /storage -> storage/app/public
    $link = public_path('storage');
    if (! file_exists($link) && ! is_link($link)) {
        @symlink(storage_path('app/public'), $link);
    }

    return $hasil;
}

// ---------------------------------------------------------------------------------------------------------------------
// Konten bersama (kursus, pelajaran, soal)
// ---------------------------------------------------------------------------------------------------------------------

function konten(array $berkas): array
{
    $c1 = Course::where('slug', 'full-stack-web-dev-react-node')->firstOrFail();
    $c2 = Course::where('slug', 'python-data-science-bootcamp')->firstOrFail();
    $c3 = Course::where('slug', 'digital-marketing-fundamentals-2026')->firstOrFail();
    $c4 = Course::where('slug', 'mobile-app-dev-flutter')->firstOrFail();

    $c1->update(['submission_enabled' => 1]);
    $c4->update(['submission_enabled' => 1, 'access_duration_days' => 365]);

    // Materi teks bertabel lebar (isi sama dengan harness pemilik, supaya angka sebanding: 734 > 326 px di 360 px)
    $tabel = '<h2>Tabel kompetensi</h2><p>Paragraf pembuka materi pelatihan.</p><table><thead><tr><th>Kode Unit</th><th>Judul Unit Kompetensi</th><th>Elemen</th><th>Kriteria Unjuk Kerja</th><th>Durasi</th></tr></thead><tbody><tr><td>N.78SPS02.001.1</td><td>Merancang Program Pelatihan</td><td>Mengidentifikasi kebutuhan</td><td>Kebutuhan pelatihan dianalisis sesuai prosedur</td><td>120 menit</td></tr></tbody></table><p>https://contoh.trilogikaedutama.id/materi/pelatihan/berbasis/kompetensi/dokumen-panjang-sekali-tanpa-spasi</p><pre><code>$hasil = $peserta->map(fn ($p) =&gt; $p->nilai)->filter()->average(); // baris kode panjang</code></pre>';
    Lesson::where('module_id', $c1->modules()->orderBy('order')->value('id'))->where('type', 'text')->orderBy('order')->first()?->update(['content' => $tabel]);

    // Modul tambahan C1: aneka tipe pelajaran
    $m4 = CourseModule::firstOrCreate(['course_id' => $c1->id, 'title' => 'Materi Uji Tampilan HP'], ['order' => 4]);
    $n = 0;
    $tambah = function (string $slug, string $judul, string $tipe, string $isi, int $durasi = 10, array $extra = []) use ($m4, &$n) {
        return Lesson::updateOrCreate(
            ['slug' => $slug],
            array_merge(['module_id' => $m4->id, 'title' => $judul, 'type' => $tipe, 'content' => $isi, 'duration' => $durasi * 60, 'order' => ++$n], $extra)
        );
    };
    $long = '<h2>Ikhtisar</h2>'.str_repeat('<p>Perencanaan pelatihan berbasis kompetensi memerlukan analisis kebutuhan, perumusan tujuan, pemilihan metode, dan evaluasi hasil belajar secara berkelanjutan sesuai SKKNI.</p>', 6)
        .'<h3>Matriks perencanaan</h3><table><thead><tr><th>Kode Unit</th><th>Judul Unit Kompetensi</th><th>Elemen Kompetensi</th><th>Kriteria Unjuk Kerja</th><th>Bukti</th><th>Durasi</th><th>Asesor</th></tr></thead><tbody>'
        .str_repeat('<tr><td>N.78SPS02.001.1</td><td>Merancang Program Pelatihan</td><td>Mengidentifikasi kebutuhan pelatihan peserta</td><td>Kebutuhan pelatihan dianalisis sesuai prosedur perusahaan</td><td>Portofolio</td><td>120 menit</td><td>Asesor Kompetensi</td></tr>', 5)
        .'</tbody></table><blockquote>Kompetensi dibangun dari praktik yang terukur.</blockquote><ul><li>Analisis kebutuhan</li><li>Perancangan</li><li>Pelaksanaan</li></ul>'
        .'<p>https://contoh.trilogikaedutama.id/materi/pelatihan/berbasis/kompetensi/dokumen-panjang-sekali-tanpa-spasi-dan-tanpa-pemisah-apa-pun</p>'
        .'<pre><code>$hasil = $peserta->map(fn ($p) =&gt; $p->nilai)->filter()->average(); // baris kode yang sangat panjang untuk menguji gulir mendatar</code></pre>'
        .str_repeat('<p>Paragraf tambahan agar halaman cukup panjang untuk diuji gulirnya pada layar kecil dan bar navigasi bawah yang menempel.</p>', 8);

    $tambah('l16-video-mp4', 'Video unggahan (mp4)', 'video', $berkas['mp4'], 8);
    $tambah('l16-pdf-30-halaman', 'Materi PDF uji (30 halaman)', 'document', $berkas['pdf'], 20);
    $tambah('l16-tugas-praktik', 'Tugas praktik uji', 'task', $berkas['tugas'], 30);
    $tambah('l16-teks-tabel-panjang', 'Materi teks dengan tabel panjang', 'text', $long, 15);
    $tambah('l16-bonus', 'Pelajaran bonus: templat rencana pelatihan', 'text', '<p>Templat tambahan untuk peserta. Bukan syarat kelulusan.</p>', 5, ['is_bonus' => 1]);
    $tambah('l16-judul-panjang', 'Judul pelajaran yang sangat panjang untuk menguji pemotongan teks di header HP dan di daftar menu materi: Menyusun rencana pelatihan berbasis kompetensi SKKNI sektor jasa pendidikan dan pelatihan', 'video', 'https://www.youtube.com/watch?v=nu_pCVPKzTk', 12);

    // Kuis: 5 soal x 4 pilihan. Pelajaran 'Intro Quiz' berbatas waktu 10 menit (timer terlihat), 'React Basics Quiz' tanpa batas waktu.
    $kuis = Lesson::whereIn('module_id', $c1->modules()->pluck('id'))->where('type', 'quiz')->orderBy('module_id')->orderBy('order')->get();
    foreach ($kuis->take(2) as $i => $q) {
        $q->update(['quiz_time_limit' => $i === 0 ? 10 : null, 'passing_score' => 60]);
        if (DB::table('questions')->where('lesson_id', $q->id)->count() !== 5) {
            $ids = DB::table('questions')->where('lesson_id', $q->id)->pluck('id');
            DB::table('question_options')->whereIn('question_id', $ids)->delete();
            DB::table('questions')->where('lesson_id', $q->id)->delete();
            for ($k = 1; $k <= 5; $k++) {
                $qid = DB::table('questions')->insertGetId([
                    'lesson_id' => $q->id,
                    'question_text' => "Pertanyaan $k: Manakah pernyataan yang paling tepat tentang arsitektur klien-server pada aplikasi web modern?",
                    'order' => $k, 'created_at' => now(), 'updated_at' => now(),
                ]);
                foreach (range(0, 3) as $o) {
                    DB::table('question_options')->insert([
                        'question_id' => $qid,
                        'option_text' => 'Pilihan '.chr(65 + $o).': uraian jawaban yang cukup panjang untuk membungkus dua baris di layar kecil',
                        'is_correct' => $o === 0, 'order' => $o, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    // Tes: Post-Test C1 (soal dipetakan ke UK), Pre-Test C2, Pre-Test + Post-Test C4 (lengkap, dipakai perbandingan hasil)
    buatTes($c1, 'post_test', 'Post-Test Uji Kompetensi', true);
    buatTes($c2, 'pre_test', 'Pre-Test', false);
    buatTes($c4, 'pre_test', 'Pre-Test', false);
    buatTes($c4, 'post_test', 'Post-Test Uji Kompetensi', true);

    return compact('c1', 'c2', 'c3', 'c4');
}

// ---------------------------------------------------------------------------------------------------------------------
// Keadaan awal tiap peserta (persona)
// ---------------------------------------------------------------------------------------------------------------------

function persona(string $email, array $k, array $berkas): void
{
    $user = u($email);
    bersihkan($user);
    ['c1' => $c1, 'c2' => $c2, 'c3' => $c3, 'c4' => $c4] = $k;

    switch ($email) {
        case 'student1@trilogika.id': // progres PENUH di C1 (belum ada percobaan Post-Test), Pre-Test C2 belum dikerjakan, C3 tamat bersertifikat
            foreach ([$c1, $c2, $c3] as $c) {
                daftar($user, $c);
            }
            selesaikan($user, $c1);
            selesaikan($user, $c3);
            nilaiAkhir($user, $c3, 90);
            sertifikat($user, $c3, 'LMS-2026-00001');
            break;

        case 'student2@trilogika.id': // progres KOSONG di C1, C2, C3
            foreach ([$c1, $c2, $c3] as $c) {
                daftar($user, $c);
            }
            break;

        case 'student3@trilogika.id': // C1: baru menyelesaikan pelajaran pertama; pelajaran 2 (teks) terbuka dan belum selesai
            daftar($user, $c1);
            selesaikan($user, $c1, [Lesson::whereIn('module_id', $c1->modules()->pluck('id'))->orderBy('module_id')->orderBy('order')->value('id')]);
            break;

        case 'student4@trilogika.id': // C4 LENGKAP: semua selesai, Pre-Test selesai, Post-Test lulus, Tugas Akhir dinilai, sertifikat, akses hampir habis
            daftar($user, $c4, now()->addDays(12));
            selesaikan($user, $c4);
            percobaanSelesai($user, $c4->preTest()->first(), 5);
            percobaanSelesai($user, $c4->postTest()->first(), 11);
            nilaiAkhir($user, $c4, 91.67);
            sertifikat($user, $c4, 'LMS-2026-00002');
            Submission::create([
                'user_id' => $user->id, 'course_id' => $c4->id, 'file_path' => $berkas['akhir'], 'file_name' => 'tugas-akhir.pdf',
                'file_type' => 'application/pdf', 'file_size' => 52000, 'notes' => 'Terlampir tugas akhir saya.', 'status' => 'graded',
                'is_late' => 0, 'score' => 88, 'feedback' => 'Bagus. Rencana pelatihan sudah runtut dan terukur.', 'graded_at' => now()->subDay(),
            ]);
            break;

        case 'student5@trilogika.id': // C1: progres penuh; Post-Test GAGAL (hasil "Belum Lulus", boleh coba lagi); tugas harian terkirim (menunggu nilai)
            daftar($user, $c1);
            selesaikan($user, $c1);
            percobaanSelesai($user, $c1->postTest()->first(), 3);
            $tugas = Lesson::where('slug', 'l16-tugas-praktik')->first();
            LessonTaskSubmission::create([
                'user_id' => $user->id, 'lesson_id' => $tugas->id, 'file_path' => $berkas['kirim'], 'file_name' => 'jawaban-tugas-praktik.pdf',
                'file_type' => 'application/pdf', 'file_size' => 48000, 'notes' => 'Jawaban saya.', 'status' => 'pending',
            ]);
            break;

        case 'alice@trilogika.id': // C1: pelajaran 1-3 selesai, kuis berbatas waktu (pelajaran 4) terbuka dan segar
            daftar($user, $c1);
            $ids = Lesson::whereIn('module_id', $c1->modules()->pluck('id'))->orderBy('module_id')->orderBy('order')->pluck('id')->take(3)->all();
            selesaikan($user, $c1, $ids);
            break;

        case 'bob@trilogika.id': // C2: Pre-Test SELESAI (layar hasil); materi terbuka, progres kosong
            daftar($user, $c2);
            percobaanSelesai($user, $c2->preTest()->first(), 6);
            break;

        case 'david@trilogika.id': // C1: progres penuh; Post-Test SEDANG DIKERJAKAN (3 soal terjawab, mulai 1 menit lalu). Atur ulang sebelum dipakai.
            daftar($user, $c1);
            selesaikan($user, $c1);
            percobaanBerjalan($user, $c1->postTest()->first(), 3);
            break;

        case 'eve@trilogika.id': // C2: Pre-Test SEDANG DIKERJAKAN (2 soal terjawab, mulai 1 menit lalu). Atur ulang sebelum dipakai.
            daftar($user, $c2);
            percobaanBerjalan($user, $c2->preTest()->first(), 2);
            break;

        case 'charlie@trilogika.id': // C1 masa akses sudah HABIS (kelas terkunci, pesan perpanjang)
            Enrollment::updateOrCreate(
                ['user_id' => $user->id, 'course_id' => $c1->id],
                ['status' => 'active', 'enrolled_at' => now()->subDays(60), 'expires_at' => now()->subDays(3)]
            );
            break;
    }
}

const PERSONA = [
    'student1@trilogika.id', 'student2@trilogika.id', 'student3@trilogika.id', 'student4@trilogika.id',
    'student5@trilogika.id', 'alice@trilogika.id', 'bob@trilogika.id', 'charlie@trilogika.id', 'david@trilogika.id', 'eve@trilogika.id',
];

// ---------------------------------------------------------------------------------------------------------------------
// Jalankan
// ---------------------------------------------------------------------------------------------------------------------

if ($resetEmail !== null) {
    $k = [
        'c1' => Course::where('slug', 'full-stack-web-dev-react-node')->firstOrFail(),
        'c2' => Course::where('slug', 'python-data-science-bootcamp')->firstOrFail(),
        'c3' => Course::where('slug', 'digital-marketing-fundamentals-2026')->firstOrFail(),
        'c4' => Course::where('slug', 'mobile-app-dev-flutter')->firstOrFail(),
    ];
    $berkas = ['akhir' => 'submissions/tugas-akhir-uji-l16.pdf', 'kirim' => 'lesson_submissions/jawaban-uji-l16.pdf'];
    persona($resetEmail, $k, $berkas);
    echo "reset $resetEmail\n";
    exit(0);
}

// 1. kata sandi uji semua akun + surel terverifikasi
foreach (User::all() as $user) {
    $user->password = $sandi;
    $user->email_verified_at = $now;
    $user->saveQuietly();
}

// 2. berkas, konten, persona
$berkas = buatBerkas();
$k = konten($berkas);
// Slug pelajaran bawaan seeder berakhiran acak: dibuat deterministik (judul-id) supaya alamat sama di semua DB uji.
foreach (Lesson::all() as $l) {
    if (! str_starts_with($l->slug, 'l16-')) {
        $baru = Str::slug(Str::limit($l->title, 60, '')).'-'.$l->id;
        if ($baru !== $l->slug) {
            DB::table('lessons')->where('id', $l->id)->update(['slug' => $baru]);
        }
    }
}
foreach (PERSONA as $email) {
    persona($email, $k, $berkas);
}

// 3. daftar alamat halaman per peserta (dibaca e2e.cjs)
$c1 = $k['c1']; $c2 = $k['c2']; $c3 = $k['c3']; $c4 = $k['c4'];
$les = fn (string $slug) => Lesson::where('slug', $slug)->firstOrFail()->slug;
$urut = fn (Course $c) => Lesson::query()->select('lessons.*')->join('course_modules', 'course_modules.id', '=', 'lessons.module_id')
    ->where('course_modules.course_id', $c->id)->orderBy('course_modules.order')->orderBy('lessons.order')->orderBy('lessons.id')->get();
$l1 = $urut($c1);
$l4 = $urut($c4);
$kuisC1 = $l1->where('type', 'quiz')->values();
$lh = fn (Course $c, string $slug) => "/courses/{$c->slug}/learn/$slug";

$cert3 = Certificate::where('user_id', u('student1@trilogika.id')->id)->where('course_id', $c3->id)->first();
$halaman = [
    // --- kelas: pelajaran ---
    'video_yt_terkunci' => ['student2@trilogika.id', $lh($c1, $l1[0]->slug), 'Video YouTube, progres kosong: tombol "Tonton sampai Selesai" terkunci; pelajaran lain terkunci urutan'],
    'video_yt_selesai' => ['student1@trilogika.id', $lh($c1, $l1[0]->slug), 'Video YouTube, sudah selesai ("Selesai"), tombol Materi Berikutnya aktif'],
    'video_mp4' => ['student1@trilogika.id', $lh($c1, $les('l16-video-mp4')), 'Video unggahan (<video controls>)'],
    'teks_tabel' => ['student3@trilogika.id', $lh($c1, $l1[1]->slug), 'Materi teks (tabel lebar, tautan panjang, kode), tombol "Tandai Selesai" AKTIF (belum selesai)'],
    'teks_panjang' => ['student1@trilogika.id', $lh($c1, $les('l16-teks-tabel-panjang')), 'Materi teks panjang, tabel 7 kolom'],
    'pdf' => ['student1@trilogika.id', $lh($c1, $les('l16-pdf-30-halaman')), 'PDF 30 halaman'],
    'tugas' => ['student1@trilogika.id', $lh($c1, $les('l16-tugas-praktik')), 'Tugas harian, form unggah (belum mengirim)'],
    'tugas_terkirim' => ['student5@trilogika.id', $lh($c1, $les('l16-tugas-praktik')), 'Tugas harian, sudah terkirim (menunggu penilaian)'],
    'bonus' => ['student1@trilogika.id', $lh($c1, $les('l16-bonus')), 'Pelajaran bonus'],
    'judul_panjang' => ['student1@trilogika.id', $lh($c1, $les('l16-judul-panjang')), 'Judul pelajaran sangat panjang (header HP dipotong rapi); pelajaran TERAKHIR (tanpa Berikutnya, ada tautan Post-Test)'],
    'kuis_awal' => ['alice@trilogika.id', $lh($c1, $kuisC1[0]->slug), 'Kuis berbatas waktu 10 menit, layar awal (klik "Mulai Quiz" untuk mengerjakan: timer tampil)'],
    'kuis_tanpa_batas' => ['student1@trilogika.id', $lh($c1, $kuisC1[1]->slug), 'Kuis tanpa batas waktu, layar awal'],
    'admin_preview' => ['superadmin@trilogika.id', $lh($c1, $l1[0]->slug), 'Mode Preview admin (banner)'],
    'instruktur_preview' => ['instructor@trilogika.id', $lh($c1, $l1[1]->slug), 'Mode Preview instruktur'],
    // --- kelas: tes ---
    'pretest_awal' => ['student2@trilogika.id', "/courses/{$c2->slug}/learn/pre-test", 'Pre-Test C2 layar awal (klik "Mulai Pre-Test")'],
    'pretest_hasil' => ['bob@trilogika.id', "/courses/{$c2->slug}/learn/pre-test", 'Pre-Test C2 sudah selesai: layar hasil'],
    'posttest_awal' => ['student1@trilogika.id', "/courses/{$c1->slug}/learn/post-test", 'Post-Test C1 layar awal (klik "Mulai Post-Test")'],
    'posttest_gagal' => ['student5@trilogika.id', "/courses/{$c1->slug}/learn/post-test", 'Post-Test C1: hasil "Belum Lulus" + Coba Lagi + hasil per Unit Kompetensi'],
    'posttest_lulus' => ['student4@trilogika.id', "/courses/{$c4->slug}/learn/post-test", 'Post-Test C4: hasil lulus + Perbandingan Hasil (grid 3 kolom) + Review Jawaban'],
    'posttest_jalan' => ['david@trilogika.id', "/courses/{$c1->slug}/learn/post-test", 'Post-Test C1 SEDANG DIKERJAKAN (12 soal tetap, 3 terjawab). Atur ulang dengan seed-l16a.php --reset=david@trilogika.id sebelum dipakai (batas 30 menit)'],
    'pretest_jalan' => ['eve@trilogika.id', "/courses/{$c2->slug}/learn/pre-test", 'Pre-Test C2 SEDANG DIKERJAKAN (12 soal tetap, 2 terjawab). Atur ulang dengan seed-l16a.php --reset=eve@trilogika.id'],
    'tugas_akhir' => ['student1@trilogika.id', "/courses/{$c1->slug}/learn/final-assignment", 'Tugas Akhir C1: form kirim'],
    'tugas_akhir_dinilai' => ['student4@trilogika.id', "/courses/{$c4->slug}/learn/final-assignment", 'Tugas Akhir C4: sudah dinilai'],
    // --- menu materi ---
    'menu_lengkap' => ['student4@trilogika.id', $lh($c4, $l4->last()->slug), 'C4, pelajaran TERAKHIR aktif: menu memuat Pre-Test, 3 modul, Post-Test, Tugas Akhir, tombol sertifikat, Syarat Kelulusan, masa akses + Perpanjang Akses'],
    'menu_c1_tengah' => ['student1@trilogika.id', $lh($c1, $les('l16-pdf-30-halaman')), 'C1, pelajaran aktif di bagian bawah daftar (uji gulir otomatis ke pelajaran aktif)'],
    'kelas_akses_habis' => ['charlie@trilogika.id', $lh($c1, $l1[0]->slug), 'Masa akses habis: dialihkan'],
    // --- lain ---
    'dashboard' => ['student1@trilogika.id', '/dashboard', 'Dasbor peserta'],
    'kelas_selesai' => ['student1@trilogika.id', "/courses/{$c3->slug}/completed", 'Halaman kursus selesai'],
    'sertifikat' => [null, '/certificate/validate/'.($cert3?->uuid ?? ''), 'Validasi sertifikat (tamu)'],
];

$out = [
    'dibuat' => $now->toIso8601String(),
    'db' => config('database.connections.'.config('database.default').'.database'),
    'kursus' => [
        'c1' => ['slug' => $c1->slug, 'isi' => 'Post-Test 12 soal/30 mnt, Tugas Akhir, 22 pelajaran (video YT, mp4, teks, PDF 30 hal., tugas, kuis, bonus, judul panjang)'],
        'c2' => ['slug' => $c2->slug, 'isi' => 'Pre-Test 12 soal/30 mnt'],
        'c3' => ['slug' => $c3->slug, 'isi' => 'tamat + sertifikat untuk student1'],
        'c4' => ['slug' => $c4->slug, 'isi' => 'LENGKAP: Pre-Test, Post-Test, Tugas Akhir, sertifikat, akses hampir habis (student4)'],
    ],
    'peserta' => [
        'student1@trilogika.id' => 'progres PENUH C1; Post-Test C1 belum dikerjakan (bisa mulai); Pre-Test C2 belum; C3 tamat + sertifikat',
        'student2@trilogika.id' => 'progres KOSONG C1/C2/C3',
        'student3@trilogika.id' => 'C1: pelajaran 1 selesai; pelajaran 2 (teks) terbuka & belum selesai',
        'student4@trilogika.id' => 'C4 LENGKAP (lihat kursus c4), akses hampir habis (+12 hari)',
        'student5@trilogika.id' => 'C1 penuh; Post-Test GAGAL (3/12); tugas harian terkirim (pending)',
        'alice@trilogika.id' => 'C1: pelajaran 1-3 selesai; kuis berbatas waktu terbuka',
        'bob@trilogika.id' => 'C2: Pre-Test selesai',
        'charlie@trilogika.id' => 'C1: masa akses sudah habis',
        'david@trilogika.id' => 'C1 penuh; Post-Test SEDANG dikerjakan (atur ulang sebelum dipakai)',
        'eve@trilogika.id' => 'C2: Pre-Test SEDANG dikerjakan (atur ulang sebelum dipakai)',
        'superadmin@trilogika.id' => 'admin',
        'instructor@trilogika.id' => 'instruktur',
    ],
    'halaman' => collect($halaman)->map(fn ($v) => ['siapa' => $v[0], 'path' => $v[1], 'ket' => $v[2]])->all(),
];
file_put_contents($urlsOut, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
echo "SELESAI. DB={$out['db']} halaman=".count($halaman)." -> {$urlsOut}\n";
