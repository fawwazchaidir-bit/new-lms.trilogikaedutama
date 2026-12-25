<?php

namespace Tests\Feature\Kewenangan;

use App\Models\Category;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportRedirects\SupportRedirects;
use Livewire\Mechanisms\HandleComponents\HandleComponents;

/**
 * N5 (L-13b): dunia uji untuk isi KELAS kursus: sebelas aktor dan empat kursus yang LENGKAP isinya (pelajaran teks, pratinjau,
 * dokumen, berkas tugas, kuis, Pre-Test, Post-Test, tugas akhir, dan satu kiriman tugas akhir milik peserta terdaftar).
 *
 * Aktor (kunci => peran dan keadaan):
 *  - tamu                      : belum masuk (null).
 *  - peserta_tak_terdaftar     : peserta tanpa enrollment.
 *  - peserta_terdaftar         : peserta dengan enrollment aktif; pemilik kiriman tugas akhir di setiap kursus.
 *  - peserta_kedaluwarsa       : peserta yang masa aksesnya sudah habis.
 *  - pemilik                   : instruktur pemilik kursus 'draf' dan 'tayang'.
 *  - instruktur_lain           : instruktur yang BUKAN pemilik dan tidak terdaftar di kursus mana pun (B pada instruksi).
 *  - instruktur_lain_terdaftar : instruktur lain yang membeli (terdaftar sebagai peserta di) setiap kursus (B2).
 *  - mantan_pemilik            : peran instruktur sudah dicabut (peserta), instructor_id kursus 'draf_mantan' masih dia.
 *  - admin                     : admin aktif.
 *  - admin_nonaktif            : admin yang dinonaktifkan.
 *  - pemilik_nonaktif          : instruktur nonaktif, pemilik kursus 'draf_nonaktif'.
 *
 * Kursus (kunci): 'draf' dan 'tayang' milik 'pemilik'; 'draf_mantan' milik 'mantan_pemilik'; 'draf_nonaktif' milik 'pemilik_nonaktif'.
 * Setiap isi kursus memuat penanda RAHASIA-... supaya kebocoran isi terlihat di respons.
 */
trait BangunDataKelas
{
    use BangunDataKewenangan;

    /** @var array<string, ?User> */
    protected array $pelaku = [];

    /** @var array<string, array{kursus: Course, teks: Lesson, pratinjau: Lesson, dokumen: Lesson, dokumenPratinjau: Lesson, tugas: Lesson, kuis: Lesson, kiriman: Submission}> */
    protected array $dunia = [];

    protected const PELAKU_KELAS = [
        'tamu', 'peserta_tak_terdaftar', 'peserta_terdaftar', 'peserta_kedaluwarsa', 'pemilik', 'instruktur_lain',
        'instruktur_lain_terdaftar', 'mantan_pemilik', 'admin', 'admin_nonaktif', 'pemilik_nonaktif',
    ];

    protected function bangunDuniaKelas(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $this->pelaku = [
            'tamu' => null,
            'peserta_tak_terdaftar' => $this->makeUser('student'),
            'peserta_terdaftar' => $this->makeUser('student'),
            'peserta_kedaluwarsa' => $this->makeUser('student'),
            'pemilik' => $this->makeUser('instructor'),
            'instruktur_lain' => $this->makeUser('instructor'),
            'instruktur_lain_terdaftar' => $this->makeUser('instructor'),
            'mantan_pemilik' => $this->makeUser('student'),
            'admin' => $this->makeUser('admin'),
            'admin_nonaktif' => $this->makeUser('admin'),
            'pemilik_nonaktif' => $this->makeUser('instructor'),
        ];
        $this->nonaktifkanLangsungKelas($this->pelaku['admin_nonaktif']);
        $this->nonaktifkanLangsungKelas($this->pelaku['pemilik_nonaktif']);

        $this->dunia = [
            'draf' => $this->bangunKursusKelas('draf', $this->pelaku['pemilik'], 'draft'),
            'tayang' => $this->bangunKursusKelas('tayang', $this->pelaku['pemilik'], 'published'),
            'draf_mantan' => $this->bangunKursusKelas('mantan', $this->pelaku['mantan_pemilik'], 'draft'),
            'draf_nonaktif' => $this->bangunKursusKelas('nonaktif', $this->pelaku['pemilik_nonaktif'], 'draft'),
        ];

        foreach ($this->dunia as $isi) {
            $this->enroll($this->pelaku['peserta_terdaftar'], $isi['kursus']);
            $this->enroll($this->pelaku['instruktur_lain_terdaftar'], $isi['kursus']);
            $this->enroll($this->pelaku['peserta_kedaluwarsa'], $isi['kursus'])->forceFill(['expires_at' => now()->subDay()])->save();
        }
    }

    private function nonaktifkanLangsungKelas(User $user): void
    {
        $user->forceFill(['deactivated_at' => now()])->save();
    }

    /** Satu kursus lengkap beserta isinya dan kiriman tugas akhir milik peserta terdaftar. */
    protected function bangunKursusKelas(string $kunci, User $pemilik, string $status): array
    {
        $kursus = Course::factory()->create([
            'category_id' => Category::factory()->create()->id,
            'instructor_id' => $pemilik->id,
            'status' => $status,
            'submission_enabled' => true,
            'slug' => 'kelas-'.$kunci,
            'title' => 'Kursus Kelas '.$kunci,
        ]);
        $modul = CourseModule::factory()->create(['course_id' => $kursus->id, 'order' => 1]);

        $teks = Lesson::factory()->create(['module_id' => $modul->id, 'type' => 'text', 'content' => 'RAHASIA-teks-'.$kunci, 'slug' => 'teks-'.$kunci, 'order' => 1, 'is_preview' => false]);
        $pratinjau = Lesson::factory()->create(['module_id' => $modul->id, 'type' => 'text', 'content' => 'RAHASIA-pratinjau-'.$kunci, 'slug' => 'pratinjau-'.$kunci, 'order' => 2, 'is_preview' => true]);

        Storage::disk('local')->put("lesson_documents/{$kunci}.pdf", '%PDF-1.4 RAHASIA-dokumen-'.$kunci);
        $dokumen = Lesson::factory()->create(['module_id' => $modul->id, 'type' => 'document', 'content' => "lesson_documents/{$kunci}.pdf", 'slug' => 'dokumen-'.$kunci, 'order' => 3, 'is_preview' => false]);
        $dokumenPratinjau = Lesson::factory()->create(['module_id' => $modul->id, 'type' => 'document', 'content' => "lesson_documents/{$kunci}.pdf", 'slug' => 'dokumen-pratinjau-'.$kunci, 'order' => 4, 'is_preview' => true]);

        Storage::disk('local')->put("lesson_tasks/{$kunci}.pdf", '%PDF-1.4 RAHASIA-tugas-'.$kunci);
        $tugas = Lesson::factory()->create(['module_id' => $modul->id, 'type' => 'task', 'content' => "lesson_tasks/{$kunci}.pdf", 'slug' => 'tugas-'.$kunci, 'order' => 5, 'is_preview' => false]);

        $kuis = Lesson::factory()->create([
            'module_id' => $modul->id, 'type' => 'quiz', 'slug' => 'kuis-'.$kunci, 'order' => 6, 'is_preview' => false, 'content' => null,
            'passing_score' => 70, 'quiz_retry_policy' => 'unlimited', 'quiz_max_attempts' => null, 'quiz_time_limit' => null,
            'quiz_complete_on' => 'pass', 'quiz_shuffle_questions' => false, 'quiz_show_answers' => 'show',
        ]);
        $soal = Question::create(['lesson_id' => $kuis->id, 'question_text' => 'RAHASIA-soal-kuis-'.$kunci, 'order' => 1]);
        foreach ([true, false] as $n => $benar) {
            QuestionOption::create(['question_id' => $soal->id, 'option_text' => "Opsi {$n}", 'is_correct' => $benar, 'order' => $n + 1]);
        }

        $this->makeTest($kursus, 'post_test', 1);
        $this->makeTest($kursus, 'pre_test', 1);

        Storage::disk('local')->put("submissions/{$kunci}.pdf", 'RAHASIA-kiriman-'.$kunci);
        $kiriman = Submission::create([
            'user_id' => $this->pelaku['peserta_terdaftar']->id, 'course_id' => $kursus->id, 'file_path' => "submissions/{$kunci}.pdf",
            'file_name' => 'jawaban.pdf', 'file_type' => 'application/pdf', 'file_size' => 10, 'status' => 'pending',
        ]);

        return compact('kursus', 'teks', 'pratinjau', 'dokumen', 'dokumenPratinjau', 'tugas', 'kuis', 'kiriman');
    }

    /**
     * Peniru satu proses per permintaan. abort() di tengah mount/hydrate Livewire meninggalkan keadaan statis (redirector yang
     * ditumpuk dan tumpukan komponen), sehingga permintaan biasa berikutnya DALAM PROSES TES YANG SAMA mendapat Redirector milik
     * Livewire dan galat 500. Di produksi satu proses melayani satu permintaan, jadi ini hanya artefak tes. Dipanggil sebelum setiap
     * permintaan dan di tearDown (supaya tes lain dalam proses yang sama tidak ikut terkena).
     */
    protected function resetKeadaanLivewire(): void
    {
        $tumpukan = SupportRedirects::$redirectorCacheStack;

        if ($tumpukan !== []) {
            app()->instance('redirect', $tumpukan[0]);
            SupportRedirects::$redirectorCacheStack = [];
        }

        HandleComponents::$componentStack = [];
        HandleComponents::$renderStack = [];
    }

    /** Buka $url sebagai $pelaku (null = tamu) tanpa mengikuti alihan. */
    protected function bukaKelas(?User $pelaku, string $url): TestResponse
    {
        $this->resetKeadaanLivewire();
        $this->bertindakSebagai($pelaku);

        return $this->get($url);
    }

    /**
     * Ringkas respons menjadi satu sel: `200` (+ `+` bila isinya memuat penanda RAHASIA), `403`, atau alihan `->masuk`, `->dasbor`,
     * `->program`, `->kelas`, `->pre-test` (relatif terhadap slug kursus).
     */
    protected function selRespons(TestResponse $respons, Course $kursus): string
    {
        $status = $respons->getStatusCode();

        if ($status >= 300 && $status < 400) {
            $tujuan = parse_url((string) $respons->headers->get('Location'), PHP_URL_PATH) ?: '';

            return match ($tujuan) {
                '/login' => '->masuk',
                '/dashboard' => '->dasbor',
                "/courses/{$kursus->slug}" => '->program',
                "/courses/{$kursus->slug}/learn" => '->kelas',
                "/courses/{$kursus->slug}/learn/pre-test" => '->pre-test',
                default => '->'.$tujuan,
            };
        }

        $isi = $respons->getContent();

        return $status.($status === 200 && is_string($isi) && str_contains($isi, 'RAHASIA') ? '+' : '');
    }

    /** Jumlah percobaan kuis, Pre-Test, dan Post-Test (semua pengguna). */
    protected function hitungPercobaan(): int
    {
        return DB::table('quiz_attempts')->count() + DB::table('post_test_attempts')->count();
    }

    protected function hapusPercobaan(): void
    {
        DB::table('quiz_attempts')->delete();
        DB::table('post_test_attempts')->delete();
    }

    /** URL jalur isi kelas, kuncinya berurutan seperti kolom peta di tes. */
    protected function jalurKelas(string $kunciKursus): array
    {
        $d = $this->dunia[$kunciKursus];
        $slug = $d['kursus']->slug;

        return [
            'kelas' => route('classroom.show', ['course' => $slug]),
            'teks' => route('classroom.show', ['course' => $slug, 'lesson' => $d['teks']->slug]),
            'pratinjau' => route('classroom.show', ['course' => $slug, 'lesson' => $d['pratinjau']->slug]),
            'kuis' => route('classroom.show', ['course' => $slug, 'lesson' => $d['kuis']->slug]),
            'tugas' => route('classroom.show', ['course' => $slug, 'lesson' => $d['tugas']->slug]),
            'post-test' => route('classroom.show', ['course' => $slug, 'lesson' => 'post-test']),
            'pre-test' => route('classroom.show', ['course' => $slug, 'lesson' => 'pre-test']),
            'tugas-akhir' => route('classroom.show', ['course' => $slug, 'lesson' => 'final-assignment']),
            'dokumen' => route('lesson.document', $d['dokumen']),
            'dokumen-pratinjau' => route('lesson.document', $d['dokumenPratinjau']),
            'berkas-tugas' => route('lesson.task.download', $d['tugas']),
            'unduh-kiriman' => route('submission.download', $d['kiriman']),
            'halaman-selesai' => route('course.completed', ['course' => $slug]),
        ];
    }
}
