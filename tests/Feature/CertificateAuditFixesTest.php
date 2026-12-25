<?php

namespace Tests\Feature;

use App\Livewire\Admin\CourseGradeViewer;
use App\Livewire\Certificate\Validate;
use App\Livewire\Classroom\Show;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseGrade;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\PostTestAttempt;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\CertificateService;
use App\Services\GradingService;
use App\Support\CertificateSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Certificates\MakesCertificates;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E12), perbaikan audit #35: nilai akhir dihitung ulang untuk peserta yang belum bersertifikat (E12-1), format sertifikat
 * "Self-paced e-learning" saja (keputusan pemilik 4.1 butir 2), nilai tercetak apa adanya (84,99 bukan 85,0), catatan predikat lama
 * mengikuti predikat, konfirmasi `certificates:reissue`, dan penyaring predikat lama di admin.
 */
class CertificateAuditFixesTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;
    use MakesCertificates;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        config(['app.url' => 'https://lms.example.test']);
    }

    /**
     * Kursus: dua video selesai + satu pelajaran kuis (selesai) + Post-Test aktif yang LULUS dengan skor 60. Kuis belum lulus, jadi rata-rata kuis 0
     * dan nilai akhir = (0 x 30 + 60 x 70) / 100 = 42 (< 60): tidak ada sertifikat. Nilai akhir tersimpan memang 42.
     */
    private function studentStuckBelowMinimum(): array
    {
        $student = $this->makeUser('student');
        $course = $this->makeCourse(null, ['title' => 'Kelas Buntu', 'slug' => 'kelas-buntu', 'passing_grade' => 60]);
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul Satu', 'order' => 1]);
        $video = Lesson::create(['module_id' => $module->id, 'title' => 'Video', 'slug' => 'video-buntu', 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);
        LessonProgress::create(['user_id' => $student->id, 'lesson_id' => $video->id, 'is_completed' => true, 'completed_at' => now()]);
        $quiz = $this->makeQuizLesson($course, 2, ['title' => 'Kuis Modul Satu']);
        LessonProgress::create(['user_id' => $student->id, 'lesson_id' => $quiz->id, 'is_completed' => true, 'completed_at' => now()]);
        QuizAttempt::create(['user_id' => $student->id, 'lesson_id' => $quiz->id, 'started_at' => now(), 'score' => 30, 'passed' => false, 'completed_at' => now()]);

        $this->enroll($student, $course);
        $test = $this->makeTest($course, 'post_test', 2, ['passing_score' => 60]);
        PostTestAttempt::create(['user_id' => $student->id, 'post_test_id' => $test->id, 'score' => 60, 'passed' => true, 'started_at' => now(), 'completed_at' => now()]);
        app(GradingService::class)->updateCourseGrade($student->id, $course->id);

        return [$student, $course->fresh(), $quiz];
    }

    // ------------------------------------------------------------ E12-1: nilai dihitung ulang untuk peserta yang belum bersertifikat

    public function test_peserta_yang_memperbaiki_kuis_mendapat_sertifikat_dari_halaman_selesai_tanpa_hitung_ulang_admin(): void
    {
        [$student, $course, $quiz] = $this->studentStuckBelowMinimum();

        $this->assertSame(42.0, (float) CourseGrade::where('user_id', $student->id)->value('final_score'));
        $html = $this->actingAs($student)->get(route('course.completed', $course->slug))->assertOk()->getContent();
        $this->assertStringContainsString('data-not-passed', $html);
        $this->assertSame(0, Certificate::count());

        // Peserta memperbaiki kuis (lulus dengan skor 100). Tidak ada yang menghitung ulang nilai akhir: tidak ada Post-Test baru, tidak ada admin.
        QuizAttempt::create(['user_id' => $student->id, 'lesson_id' => $quiz->id, 'started_at' => now(), 'score' => 100, 'passed' => true, 'completed_at' => now()]);
        $this->assertSame(42.0, (float) CourseGrade::where('user_id', $student->id)->value('final_score'));      // masih basi

        $html = $this->actingAs($student)->get(route('course.completed', $course->slug))->assertOk()->getContent();

        $this->assertStringNotContainsString('data-not-passed', $html);
        $this->assertStringContainsString('Nomor Sertifikat', $html);
        $certificate = Certificate::firstOrFail();
        $this->assertSame('Good', $certificate->grade);                                                    // (100 x 30 + 60 x 70) / 100 = 72
        $this->assertSame(72.0, (float) $certificate->final_score);
        $this->assertSame(72.0, (float) CourseGrade::where('user_id', $student->id)->value('final_score'));
    }

    public function test_hitung_ulang_di_jalur_penerbitan_langsung_dan_di_halaman_kelas(): void
    {
        [$student, $course, $quiz] = $this->studentStuckBelowMinimum();
        $lesson = $course->lessons()->where('lessons.type', 'video')->firstOrFail();

        // Kuis diperbaiki sedikit saja (skor 20): nilai akhir baru = (20 x 30 + 60 x 70) / 100 = 48, masih di bawah 60. Tidak ada sertifikat,
        // tetapi nilai tersimpan harus sudah diperbarui oleh jalur halaman kelas (tidak bergantung pada tampilan modal sertifikat).
        QuizAttempt::create(['user_id' => $student->id, 'lesson_id' => $quiz->id, 'started_at' => now(), 'score' => 20, 'passed' => true, 'completed_at' => now()]);

        Livewire::actingAs($student)->test(Show::class, ['course' => $course, 'lesson' => $lesson->slug])->call('checkCourseCompletion');

        $this->assertSame(0, Certificate::count());
        $this->assertSame(48.0, (float) CourseGrade::where('user_id', $student->id)->value('final_score'));

        // Jalur layanan langsung: kuis diperbaiki sampai lulus, penerbitan menghitung ulang sendiri.
        QuizAttempt::create(['user_id' => $student->id, 'lesson_id' => $quiz->id, 'started_at' => now(), 'score' => 100, 'passed' => true, 'completed_at' => now()]);
        $certificate = app(CertificateService::class)->issueCertificateIfCompleted($student->id, $course->id);

        $this->assertNotNull($certificate);
        $this->assertSame(72.0, (float) $certificate->final_score);
    }

    public function test_pemegang_sertifikat_tidak_dihitung_ulang_dan_nilainya_tidak_berubah(): void
    {
        [$student, $course, $quiz] = $this->studentStuckBelowMinimum();
        QuizAttempt::create(['user_id' => $student->id, 'lesson_id' => $quiz->id, 'started_at' => now(), 'score' => 100, 'passed' => true, 'completed_at' => now()]);
        $certificate = app(CertificateService::class)->issueCertificateIfCompleted($student->id, $course->id);
        $this->assertNotNull($certificate);

        // Predikat di baris nilai disamakan dengan predikat sertifikat lama; kuis kemudian dibuat jelek: tidak ada yang boleh berubah.
        CourseGrade::where('user_id', $student->id)->update(['grade' => 'Baik', 'final_score' => 91.5]);
        QuizAttempt::where('user_id', $student->id)->delete();

        app(CertificateService::class)->refreshGradeBeforeIssue($student->id, $course->id);
        $this->actingAs($student)->get(route('course.completed', $course->slug))->assertOk();

        $this->assertSame('Baik', CourseGrade::where('user_id', $student->id)->value('grade'));
        $this->assertSame(91.5, (float) CourseGrade::where('user_id', $student->id)->value('final_score'));
        $this->assertSame($certificate->certificate_code, Certificate::firstOrFail()->certificate_code);
        $this->assertSame(1, Certificate::count());
    }

    public function test_peserta_yang_materinya_belum_selesai_tidak_dibuatkan_baris_nilai(): void
    {
        $student = $this->makeUser('student');
        $course = $this->makeCourse(null, ['slug' => 'belum-selesai']);
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video', 'slug' => 'video-belum', 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);
        $this->enroll($student, $course);

        $this->actingAs($student)->get(route('course.completed', $course->slug))->assertRedirect(route('classroom.show', $course->slug));
        app(CertificateService::class)->refreshGradeBeforeIssue($student->id, $course->id);

        $this->assertSame(0, CourseGrade::count());
    }

    // ------------------------------------------------------------ Keputusan 4.1 butir 2: "Self-paced e-learning" saja

    public function test_format_sertifikat_hanya_self_paced_e_learning_di_pdf_dan_halaman_validasi(): void
    {
        $this->assertSame('Self-paced e-learning', CertificateSnapshot::FORMAT);

        $certificate = $this->makeCertificate(['grade' => 'Good', 'final_score' => 80, 'content_snapshot' => ['version' => 2, 'material_basis' => null, 'modules' => [['title' => 'Modul Satu', 'title_en' => null]]]]);
        $html = view('livewire.certificate.show-elearning', [
            'certificate' => $certificate->load(['user', 'course']), 'isValid' => true, 'isPdf' => false, 'validationUrl' => 'x',
            'content' => CertificateSnapshot::forCertificate($certificate),
        ])->render();

        $this->assertStringContainsString('<span class="bold">Format:</span> Self-paced e-learning</p>', $html);
        $this->assertStringContainsString('self-paced e-learning course titled', $html);                // halaman 1
        $this->assertStringNotContainsStringIgnoringCase('no live sessions', $html);

        $page = Livewire::test(Validate::class, ['uuid' => $certificate->uuid]);
        $page->assertSee('Self-paced e-learning');
        $this->assertStringNotContainsStringIgnoringCase('no live sessions', $page->html());
    }

    public function test_tidak_ada_lagi_tulisan_no_live_sessions_di_kode_dan_tampilan(): void
    {
        $found = [];
        foreach ([app_path(), resource_path('views')] as $directory) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->isFile() && stripos((string) file_get_contents($file->getPathname()), 'no live sessions') !== false) {
                    $found[] = $file->getPathname();
                }
            }
        }

        $this->assertSame([], $found);
    }

    // ------------------------------------------------------------ MINOR: nilai tercetak apa adanya

    public static function nilaiTercetak(): array
    {
        return [
            [84.99, '84.99'], [85, '85'], [85.0, '85'], [69.99, '69.99'], [59.96, '59.96'], [69.5, '69.5'], ['90.00', '90'], ['72.40', '72.4'], [100, '100'], [0, '0'], [null, '-'],
        ];
    }

    #[DataProvider('nilaiTercetak')]
    public function test_format_nilai_tidak_membulatkan_ke_atas_dan_tanpa_nol_berlebih(float|int|string|null $score, string $expected): void
    {
        $this->assertSame($expected, CourseGrade::formatScore($score));
    }

    public function test_nilai_84_99_tercetak_apa_adanya_di_pdf_dan_halaman_selesai_bukan_85(): void
    {
        $student = $this->makeUser('student');
        $course = $this->makeCourse(null, ['slug' => 'nilai-cetak', 'passing_grade' => 60]);
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul Satu', 'order' => 1]);
        $video = Lesson::create(['module_id' => $module->id, 'title' => 'Video', 'slug' => 'video-cetak', 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);
        LessonProgress::create(['user_id' => $student->id, 'lesson_id' => $video->id, 'is_completed' => true, 'completed_at' => now()]);
        $this->enroll($student, $course);
        $test = $this->makeTest($course, 'post_test', 2, ['passing_score' => 60]);
        PostTestAttempt::create(['user_id' => $student->id, 'post_test_id' => $test->id, 'score' => 84.99, 'passed' => true, 'started_at' => now(), 'completed_at' => now()]);
        app(GradingService::class)->updateCourseGrade($student->id, $course->id);
        $certificate = app(CertificateService::class)->issueCertificateIfCompleted($student->id, $course->id);

        $this->assertSame('Good', $certificate->grade);
        $this->assertSame(84.99, (float) $certificate->final_score);

        $pdf = view('livewire.certificate.show-elearning', [
            'certificate' => $certificate->load(['user', 'course']), 'isValid' => true, 'isPdf' => false, 'validationUrl' => 'x',
            'content' => CertificateSnapshot::forCertificate($certificate),
        ])->render();
        $this->assertStringContainsString('<span class="bold">Final score:</span> 84.99</p>', $pdf);
        $this->assertStringNotContainsString('85.0', $pdf);

        $page = $this->actingAs($student)->get(route('course.completed', $course->slug))->assertOk()->getContent();
        $this->assertStringContainsString('84.99', $page);
        $this->assertStringNotContainsString('85.0', $page);
        $this->assertStringNotContainsString('>85%', $page);
    }

    public function test_halaman_belum_lulus_mencetak_nilai_di_bawah_batas_apa_adanya(): void
    {
        [$student, $course] = $this->studentStuckBelowMinimum();
        CourseGrade::where('user_id', $student->id)->update(['final_score' => 59.96, 'grade' => 'Belum memenuhi', 'passed' => false]);
        PostTestAttempt::where('user_id', $student->id)->update(['score' => 59.6, 'passed' => false]);

        $html = $this->actingAs($student)->get(route('course.completed', $course->slug))->assertOk()->getContent();

        $this->assertStringContainsString('data-not-passed', $html);
        $this->assertDoesNotMatchRegularExpression('/data-final-score[^>]*>\s*60(\.0)?\s*</', $html);
    }

    // ------------------------------------------------------------ MINOR: catatan predikat lama mengikuti predikat

    public function test_catatan_bukan_sertifikat_kompetensi_bnsp_tetap_ada_setelah_reissue(): void
    {
        $old = $this->makeCertificate();                           // predikat lama "Kompeten", tanpa snapshot
        CourseModule::create(['course_id' => $old->course_id, 'title' => 'Modul Satu', 'order' => 1])->lessons()->create(['title' => 'L', 'slug' => 'l-note', 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);
        $this->assertSame(CertificateSnapshot::LEGACY_NOTE, CertificateSnapshot::legacyNote($old));

        $this->artisan('certificates:reissue', ['code' => $old->certificate_code, '--force' => true])->assertSuccessful();

        $fresh = $old->fresh();
        $this->assertTrue($fresh->hasContentSnapshot());
        $this->assertSame('Kompeten', $fresh->grade);
        $this->assertSame(CertificateSnapshot::LEGACY_NOTE, CertificateSnapshot::legacyNote($fresh));
        Livewire::test(Validate::class, ['uuid' => $fresh->uuid])
            ->assertSee('Sertifikat e-learning mandiri (bukan sertifikat kompetensi BNSP)')
            ->assertSeeHtml('data-certificate-modules');
    }

    public function test_catatan_tidak_muncul_untuk_predikat_baru_maupun_predikat_lama_selain_kompeten(): void
    {
        $new = $this->makeCertificate(['grade' => 'Good', 'content_snapshot' => ['version' => 2, 'material_basis' => null, 'modules' => []]]);
        $baik = $this->makeCertificate(['certificate_code' => 'LMS-2026-00902', 'uuid' => '3f1d9a52-7c1e-4b0a-9a6f-1b2c3d4e5f97', 'grade' => 'Baik'], ['email' => 'baik@contoh.test']);

        $this->assertNull(CertificateSnapshot::legacyNote($new));
        $this->assertNull(CertificateSnapshot::legacyNote($baik));
    }

    // ------------------------------------------------------------ MINOR: certificates:reissue meminta konfirmasi

    private function reissueQuestion(Certificate $certificate): string
    {
        return 'Bangun ulang sertifikat '.$certificate->certificate_code.' dengan templat baru? Isi halaman 2 dibekukan dari kurikulum SAAT INI.';
    }

    public function test_reissue_tanpa_force_meminta_konfirmasi_dan_jawaban_tidak_membatalkan(): void
    {
        $old = $this->makeCertificate();

        $this->artisan('certificates:reissue', ['code' => $old->certificate_code])
            ->expectsConfirmation($this->reissueQuestion($old), 'no')
            ->expectsOutputToContain('Dibatalkan')
            ->assertSuccessful();

        $this->assertNull($old->fresh()->content_snapshot);
    }

    public function test_reissue_tanpa_force_berjalan_bila_dijawab_ya_dan_force_melewati_pertanyaan(): void
    {
        $old = $this->makeCertificate();

        $this->artisan('certificates:reissue', ['code' => $old->certificate_code])
            ->expectsConfirmation($this->reissueQuestion($old), 'yes')
            ->assertSuccessful();
        $this->assertTrue($old->fresh()->hasContentSnapshot());

        $other = $this->makeCertificate(['certificate_code' => 'LMS-2026-00903', 'uuid' => '3f1d9a52-7c1e-4b0a-9a6f-1b2c3d4e5f96'], ['email' => 'force@contoh.test']);
        $this->artisan('certificates:reissue', ['code' => $other->certificate_code, '--force' => true])->assertSuccessful();
        $this->assertTrue($other->fresh()->hasContentSnapshot());
    }

    public function test_reissue_dry_run_tidak_bertanya(): void
    {
        $old = $this->makeCertificate();

        $this->artisan('certificates:reissue', ['code' => $old->certificate_code, '--dry-run' => true])->expectsOutputToContain('Dry-run')->assertSuccessful();

        $this->assertNull($old->fresh()->content_snapshot);
    }

    // ------------------------------------------------------------ MINOR: penyaring predikat lama di admin

    public function test_admin_bisa_menyaring_predikat_lama_dan_predikat_baru_di_penampil_nilai(): void
    {
        $admin = $this->makeUser('admin');
        $course = $this->makeCourse();
        $rows = [['Kompeten', 'Ani Lama'], ['Baik', 'Budi Lama'], ['Very Good', 'Citra Baru'], ['Belum memenuhi', 'Dedi Baru']];
        foreach ($rows as [$grade, $name]) {
            $user = User::factory()->create(['name' => $name]);
            CourseGrade::create(['user_id' => $user->id, 'course_id' => $course->id, 'final_score' => 70, 'grade' => $grade, 'passed' => true, 'calculated_at' => now()]);
        }

        $legacy = Livewire::actingAs($admin)->test(CourseGradeViewer::class, ['course' => $course])->set('gradeFilter', 'legacy');
        $legacy->assertSee('Ani Lama')->assertSee('Budi Lama')->assertDontSee('Citra Baru')->assertDontSee('Dedi Baru');
        $legacy->assertSeeHtml('value="legacy"');

        $new = Livewire::actingAs($admin)->test(CourseGradeViewer::class, ['course' => $course])->set('gradeFilter', 'Very Good');
        $new->assertSee('Citra Baru')->assertDontSee('Ani Lama');
        $this->assertSame(['Kompeten', 'Sangat Baik', 'Baik', 'Cukup'], CourseGrade::legacyGrades());
    }
}
