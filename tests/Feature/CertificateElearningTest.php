<?php

namespace Tests\Feature;

use App\Livewire\Admin\CourseCurriculum;
use App\Livewire\Admin\CourseEdit;
use App\Livewire\Admin\CourseGradeViewer;
use App\Livewire\Admin\PostTestManager;
use App\Livewire\Certificate\Validate;
use App\Livewire\Classroom\PostTestPlayer;
use App\Livewire\Classroom\PreTestPlayer;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseGrade;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\PostTest;
use App\Models\PostTestAttempt;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\CertificatePdfCache;
use App\Services\CertificatePdfGenerator;
use App\Services\CertificateService;
use App\Services\GradingService;
use App\Support\CertificateSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Certificates\MakesCertificates;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E12): sertifikat e-learning. Predikat baru (Very Good/Good/Sufficient, di bawah 60 "Belum memenuhi"), halaman 2
 * "Course Content" dengan daftar modul yang dibekukan saat terbit, halaman validasi, perintah reissue, hitung ulang nilai yang tidak
 * menyentuh pemegang sertifikat, dan Post-Test tanpa batas percobaan untuk kursus e-learning mandiri. Sertifikat lama tidak berubah.
 */
class CertificateElearningTest extends TestCase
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

    /** Kursus dengan dua modul berpelajaran + satu modul kosong, Post-Test aktif, dan semua materi selesai oleh $student. */
    private function finishedCourse(User $student, array $courseAttributes = [], int $postTestScore = 90, ?int $passingGrade = null): Course
    {
        $course = $this->makeCourse(null, array_merge(['title' => 'Kelas Sertifikat E12', 'slug' => 'kelas-sertifikat-e12', 'passing_grade' => $passingGrade ?? 60], $courseAttributes));
        $m1 = CourseModule::create(['course_id' => $course->id, 'title' => 'Dasar Pelatihan', 'title_en' => '  Training Basics ', 'order' => 1]);
        $m2 = CourseModule::create(['course_id' => $course->id, 'title' => 'Evaluasi Hasil', 'order' => 2]);
        CourseModule::create(['course_id' => $course->id, 'title' => 'Modul Kosong', 'order' => 3]);
        foreach ([$m1, $m2] as $i => $module) {
            $lesson = Lesson::create(['module_id' => $module->id, 'title' => 'Video '.($i + 1), 'slug' => 'v-'.$course->id.'-'.$i, 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);
            LessonProgress::create(['user_id' => $student->id, 'lesson_id' => $lesson->id, 'is_completed' => true, 'completed_at' => now()]);
        }

        $this->enroll($student, $course);
        $test = $this->makeTest($course, 'post_test', 2, ['passing_score' => 60]);
        PostTestAttempt::create(['user_id' => $student->id, 'post_test_id' => $test->id, 'score' => $postTestScore, 'passed' => $postTestScore >= 60, 'started_at' => now(), 'completed_at' => now()]);
        app(GradingService::class)->updateCourseGrade($student->id, $course->id);

        return $course->fresh();
    }

    private function issue(User $student, Course $course): ?Certificate
    {
        return app(CertificateService::class)->issueCertificateIfCompleted($student->id, $course->id);
    }

    private function pages(string $pdf): int
    {
        return preg_match_all('#/Type\s*/Page[^s]#', $pdf);
    }

    // ------------------------------------------------------------ Predikat baru

    public static function batasPredikat(): array
    {
        return [
            [100, 'Very Good'], [85, 'Very Good'], [84.99, 'Good'], [70, 'Good'], [69.99, 'Sufficient'], [60, 'Sufficient'],
            [59.99, 'Belum memenuhi'], [0, 'Belum memenuhi'],
        ];
    }

    #[DataProvider('batasPredikat')]
    public function test_predikat_mengikuti_rentang_baru(float|int $score, string $expected): void
    {
        $this->assertSame($expected, CourseGrade::determineGrade($score));
        $this->assertSame($expected, app(GradingService::class)->determineGrade($score));
    }

    public function test_predikat_baru_tidak_pernah_menghasilkan_nama_lama_dan_lencana_data_lama_tetap_benar(): void
    {
        $legacy = ['Kompeten', 'Sangat Baik', 'Baik', 'Cukup', 'Tidak Kompeten'];
        for ($score = 0; $score <= 100; $score += 0.5) {
            $this->assertNotContains(CourseGrade::determineGrade($score), $legacy, (string) $score);
        }

        $tone = fn (string $grade) => (new CourseGrade(['grade' => $grade]))->badgeTone();
        $this->assertSame(['blue', 'cyan', 'yellow', 'red'], array_map($tone, ['Very Good', 'Good', 'Sufficient', 'Belum memenuhi']));
        $this->assertSame(['green', 'blue', 'cyan', 'yellow', 'red'], array_map($tone, $legacy));   // baris nilai lama tetap berwarna benar
        $this->assertSame('bg-yellow-500', (new CourseGrade(['grade' => 'Sufficient']))->grade_badge_color);
    }

    public function test_kata_predikat_lama_tidak_lagi_muncul_di_tampilan_dan_kode_selain_pemetaan_data_lama(): void
    {
        $violations = [];
        $roots = [base_path('resources/views'), base_path('app')];
        $allowed = ['app/Models/CourseGrade.php', 'app/Support/CertificateSnapshot.php'];

        foreach ($roots as $root) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root)) as $file) {
                if (! $file->isFile() || ! preg_match('/\.php$/', $file->getFilename())) {
                    continue;
                }

                $relative = str_replace(base_path().'/', '', $file->getPathname());
                if (in_array($relative, $allowed, true)) {
                    continue;
                }

                if (preg_match('/[\'"]Kompeten[\'"]|Sangat Baik|Tidak Kompeten|Sangat Kompeten/', (string) file_get_contents($file->getPathname())) === 1) {
                    $violations[] = $relative;
                }
            }
        }

        $this->assertSame([], $violations, "Predikat lama masih dipakai di:\n".implode("\n", $violations));
    }

    // ------------------------------------------------------------ Penerbitan: predikat baru + isi dibekukan

    public function test_sertifikat_baru_berpredikat_baru_dan_memuat_snapshot_modul(): void
    {
        $student = $this->makeUser('student');
        $course = $this->finishedCourse($student, ['material_basis' => '  SKKNI 88/2022  ']);

        $certificate = $this->issue($student, $course);

        $this->assertNotNull($certificate);
        $this->assertSame('Very Good', $certificate->grade);
        $this->assertTrue($certificate->hasContentSnapshot());
        $this->assertSame(2, $certificate->content_snapshot['version']);
        $this->assertSame('SKKNI 88/2022', $certificate->content_snapshot['material_basis']);
        // Hanya modul berpelajaran, berurutan; judul EN dirapikan, kosong = null.
        $this->assertSame([['title' => 'Dasar Pelatihan', 'title_en' => 'Training Basics'], ['title' => 'Evaluasi Hasil', 'title_en' => null]], $certificate->content_snapshot['modules']);
    }

    public function test_mengedit_kurikulum_sesudah_terbit_tidak_mengubah_pdf_maupun_halaman_validasi(): void
    {
        $student = $this->makeUser('student');
        $course = $this->finishedCourse($student, ['material_basis' => 'Dasar Lama']);
        $certificate = $this->issue($student, $course);
        $before = app(CertificatePdfCache::class)->fingerprint($certificate->fresh());
        $beforeHtml = view('livewire.certificate.show-elearning', ['certificate' => $certificate->fresh(['user', 'course']), 'isValid' => true, 'isPdf' => false, 'validationUrl' => 'x', 'content' => CertificateSnapshot::forCertificate($certificate->fresh())])->render();

        CourseModule::where('title', 'Dasar Pelatihan')->update(['title' => 'Judul Baru Setelah Terbit', 'title_en' => 'New English']);
        CourseModule::create(['course_id' => $course->id, 'title' => 'Modul Tambahan', 'order' => 9])->lessons()->create(['title' => 'L', 'slug' => 'l-baru', 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);
        $course->update(['material_basis' => 'Dasar Baru']);

        $fresh = $certificate->fresh(['user', 'course']);
        $this->assertSame($before, app(CertificatePdfCache::class)->fingerprint($fresh));
        $html = view('livewire.certificate.show-elearning', ['certificate' => $fresh, 'isValid' => true, 'isPdf' => false, 'validationUrl' => 'x', 'content' => CertificateSnapshot::forCertificate($fresh)])->render();
        $this->assertSame($beforeHtml, $html);
        $this->assertStringContainsString('Dasar Pelatihan', $html);
        $this->assertStringNotContainsString('Judul Baru Setelah Terbit', $html);
        $this->assertStringNotContainsString('Modul Tambahan', $html);

        Livewire::test(Validate::class, ['uuid' => $certificate->uuid])
            ->assertSee('Dasar Pelatihan')->assertSee('Training Basics')->assertSee('Dasar Lama')
            ->assertDontSee('Judul Baru Setelah Terbit')->assertDontSee('Modul Tambahan')->assertDontSee('Dasar Baru');
    }

    public function test_nilai_di_bawah_60_tidak_menghasilkan_sertifikat_walau_batas_lulus_kursus_lebih_rendah(): void
    {
        $student = $this->makeUser('student');
        $course = $this->finishedCourse($student, [], 55, 40);          // passing_grade 40, nilai akhir 55

        $this->assertTrue((bool) $course->getGradeForUser($student->id)->passed);      // lulus menurut pengaturan kursus
        $this->assertSame('Belum memenuhi', $course->getGradeForUser($student->id)->grade);
        $this->assertNull($this->issue($student, $course));
        $this->assertSame(0, Certificate::count());

        $status = app(CertificateService::class)->getCompletionStatus($student->id, $course->id);
        $this->assertFalse($status['can_certificate_status'] ?? $status['can_get_certificate']);
        $this->assertStringContainsString('minimum: 60%', implode(' ', $status['missing_requirements']));
    }

    // ------------------------------------------------------------ Templat 2 halaman dan sertifikat lama tidak berubah

    public function test_templat_baru_dua_halaman_memuat_isi_yang_diminta(): void
    {
        $student = $this->makeUser('student');
        $course = $this->finishedCourse($student, ['material_basis' => 'SKKNI 88/2022']);
        $certificate = $this->issue($student, $course);

        $html = view('livewire.certificate.show-elearning', [
            'certificate' => $certificate->load(['user', 'course']), 'isValid' => true, 'isPdf' => false, 'validationUrl' => 'x',
            'content' => CertificateSnapshot::forCertificate($certificate),
        ])->render();

        $this->assertSame(2, substr_count($html, '<page '));
        $this->assertStringContainsString('For successfully completing the self-paced e-learning course titled', $html);
        $this->assertStringNotContainsString('For Successfully Completing a Course with the Title of', $html);
        foreach (['Course Content', 'Dasar Materi (Based on):', 'SKKNI 88/2022', 'Dasar Pelatihan', 'Training Basics', 'Evaluasi Hasil', 'Completed', 'Self-paced e-learning (no live sessions)', 'Very Good', '85–100', '70–84', '60–69', $certificate->certificate_code, 'SCAN FOR VALIDATION'] as $needle) {
            $this->assertStringContainsString($needle, $html, $needle);
        }
        $this->assertStringNotContainsString('≥', $html);
        $this->assertStringNotContainsString('Modul Kosong', $html);   // modul tanpa pelajaran tidak dimuat
    }

    public function test_baris_dasar_materi_dan_judul_inggris_disembunyikan_bila_kosong(): void
    {
        $student = $this->makeUser('student');
        $course = $this->finishedCourse($student);
        CourseModule::query()->update(['title_en' => null]);
        $certificate = $this->issue($student, $course);

        $html = view('livewire.certificate.show-elearning', ['certificate' => $certificate->load(['user', 'course']), 'isValid' => true, 'isPdf' => false, 'validationUrl' => 'x', 'content' => CertificateSnapshot::forCertificate($certificate)])->render();

        $this->assertStringNotContainsString('Dasar Materi', $html);
        $this->assertStringNotContainsString('Training Basics', $html);
    }

    public function test_pdf_nyata_dua_halaman_untuk_sertifikat_baru_dan_satu_halaman_untuk_yang_lama(): void
    {
        $student = $this->makeUser('student');
        $course = $this->finishedCourse($student);
        $new = $this->issue($student, $course);
        $old = $this->makeCertificate(['certificate_code' => 'LMS-2026-00900', 'uuid' => '3f1d9a52-7c1e-4b0a-9a6f-1b2c3d4e5f99'], ['email' => 'pemegang-lama@contoh.test']);

        $generator = app(CertificatePdfGenerator::class);
        $newPdf = $generator->render($new->fresh());
        $oldPdf = $generator->render($old);

        $this->assertStringStartsWith('%PDF', $newPdf);
        $this->assertSame(2, $this->pages($newPdf));
        $this->assertSame(1, $this->pages($oldPdf));
    }

    public function test_sidik_jari_dan_pdf_tersimpan_sertifikat_lama_tidak_berubah(): void
    {
        $old = $this->makeCertificate();
        $cache = app(CertificatePdfCache::class);

        // Rumus sidik jari sebelum E12 (tanpa kunci tambahan): hasilnya harus sama persis.
        $assets = (new \ReflectionMethod($cache, 'assetHashes'))->invoke($cache);
        $legacy = hash('sha256', json_encode([
            'versi' => CertificatePdfCache::TEMPLATE_VERSION, 'templat' => $assets, 'locale' => app()->getLocale(), 'kode' => $old->certificate_code,
            'uuid' => $old->uuid, 'predikat' => $old->grade, 'terbit' => $old->issued_at?->toDateString(), 'nama' => $old->user?->name, 'judul' => $old->course?->title,
            'url' => CertificatePdfGenerator::validationUrl($old),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $this->assertSame($legacy, $cache->fingerprint($old));
        $this->assertStringNotContainsString('show-elearning', json_encode($assets));
    }

    // ------------------------------------------------------------ Halaman validasi

    public function test_validasi_sertifikat_baru_menampilkan_format_dan_modul_tanpa_catatan_lama(): void
    {
        $student = $this->makeUser('student');
        $certificate = $this->issue($student, $this->finishedCourse($student));

        $component = Livewire::test(Validate::class, ['uuid' => $certificate->uuid]);

        $component->assertSee('Self-paced e-learning (no live sessions)')->assertSeeHtml('data-certificate-modules')->assertDontSeeHtml('data-certificate-note');
    }

    public function test_validasi_sertifikat_lama_kompeten_menampilkan_catatan_dan_format_saja_tanpa_mengubah_predikat(): void
    {
        $old = $this->makeCertificate();                // predikat "Kompeten", tanpa snapshot

        Livewire::test(Validate::class, ['uuid' => $old->uuid])
            ->assertSee('Sertifikat e-learning mandiri (bukan sertifikat kompetensi BNSP)')
            ->assertSee('Self-paced e-learning (no live sessions)')
            ->assertDontSeeHtml('data-certificate-modules');

        $this->assertSame('Kompeten', $old->fresh()->grade);
        $this->assertNull($old->fresh()->content_snapshot);

        $other = $this->makeCertificate(['certificate_code' => 'LMS-2026-00901', 'uuid' => '3f1d9a52-7c1e-4b0a-9a6f-1b2c3d4e5f98', 'grade' => 'Baik'], ['email' => 'lain@contoh.test']);
        Livewire::test(Validate::class, ['uuid' => $other->uuid])->assertDontSeeHtml('data-certificate-note');
    }

    public function test_pencarian_lewat_nomor_tidak_membuka_daftar_modul(): void
    {
        $student = $this->makeUser('student');
        $certificate = $this->issue($student, $this->finishedCourse($student));

        $result = Livewire::test(Validate::class)->set('searchQuery', $certificate->certificate_code)->call('search')->get('result');

        $this->assertSame('code', $result['mode']);
        $this->assertArrayNotHasKey('modules', $result);
        $this->assertArrayNotHasKey('uuid', $result);
    }

    // ------------------------------------------------------------ certificates:reissue

    public function test_reissue_dry_run_tidak_mengubah_apa_pun(): void
    {
        $old = $this->makeCertificate();

        $this->artisan('certificates:reissue', ['code' => $old->certificate_code, '--dry-run' => true])->expectsOutputToContain('Dry-run')->assertSuccessful();

        $this->assertNull($old->fresh()->content_snapshot);
    }

    public function test_reissue_membangun_ulang_dengan_templat_baru_tanpa_mengubah_identitas_dan_predikat(): void
    {
        $old = $this->makeCertificate();
        CourseModule::create(['course_id' => $old->course_id, 'title' => 'Modul Satu', 'order' => 1])->lessons()->create(['title' => 'L', 'slug' => 'l-1', 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);
        $before = $old->only(['certificate_code', 'uuid', 'issued_at', 'final_score', 'grade']);
        $oldPdf = app(CertificatePdfCache::class)->ensure($old->fresh())->bytes ?? file_get_contents(app(CertificatePdfCache::class)->ensure($old->fresh())->path);
        $this->assertSame(1, $this->pages($oldPdf));

        $this->artisan('certificates:reissue', ['code' => $old->certificate_code])->assertSuccessful();

        $fresh = $old->fresh();
        $this->assertEquals($before, $fresh->only(['certificate_code', 'uuid', 'issued_at', 'final_score', 'grade']));
        $this->assertSame('Kompeten', $fresh->grade);
        $this->assertSame([['title' => 'Modul Satu', 'title_en' => null]], $fresh->content_snapshot['modules']);

        $result = app(CertificatePdfCache::class)->ensure($fresh);
        $newPdf = $result->bytes ?? file_get_contents($result->path);
        $this->assertSame(2, $this->pages($newPdf));

        // Dijalankan lagi: sudah berformat baru, tidak ada yang berubah.
        $snapshot = $fresh->content_snapshot;
        $this->artisan('certificates:reissue', ['code' => $old->certificate_code])->expectsOutputToContain('sudah memakai templat baru')->assertSuccessful();
        $this->assertSame($snapshot, $old->fresh()->content_snapshot);
    }

    public function test_reissue_menolak_nomor_tidak_dikenal_dan_sertifikat_tidak_terbit(): void
    {
        $draft = $this->makeCertificate(['status' => 'draft']);

        $this->artisan('certificates:reissue', ['code' => 'LMS-2099-00001'])->assertFailed();
        $this->artisan('certificates:reissue', ['code' => $draft->certificate_code])->assertFailed();
        $this->assertNull($draft->fresh()->content_snapshot);
    }

    // ------------------------------------------------------------ Hitung ulang nilai massal

    public function test_hitung_ulang_massal_melewati_pemegang_sertifikat(): void
    {
        $holder = $this->makeUser('student');
        $other = $this->makeUser('student');
        $course = $this->finishedCourse($holder);
        $this->enroll($other, $course);
        CourseGrade::where('user_id', $holder->id)->update(['grade' => 'Kompeten']);        // predikat lama yang dipakai sertifikat lama
        Certificate::create(['user_id' => $holder->id, 'course_id' => $course->id, 'certificate_code' => 'LMS-2026-00050', 'uuid' => (string) \Illuminate\Support\Str::uuid(), 'status' => 'published', 'issued_at' => now(), 'final_score' => 90, 'grade' => 'Kompeten']);

        $report = app(GradingService::class)->recalculateCourseGradesReport($course->id);

        $this->assertSame(['updated' => 1, 'skipped' => 1], $report);
        $this->assertSame(1, app(GradingService::class)->recalculateCourseGrades($course->id));
        $this->assertSame('Kompeten', CourseGrade::where('user_id', $holder->id)->value('grade'));        // tidak ditulis ulang
        $this->assertNotNull(CourseGrade::where('user_id', $other->id)->first());

        $admin = $this->makeUser('admin');
        Livewire::actingAs($admin)->test(CourseGradeViewer::class, ['course' => $course])->call('recalculateAll')->assertSee('dilewati');
        Livewire::actingAs($admin)->test(CourseGradeViewer::class, ['course' => $course])->call('recalculateOne', $holder->id)->assertSee('sudah punya sertifikat');
        $this->assertSame('Kompeten', CourseGrade::where('user_id', $holder->id)->value('grade'));
    }

    // ------------------------------------------------------------ Post-Test tanpa batas untuk e-learning mandiri

    private function failedAttempts(User $student, PostTest $test, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            PostTestAttempt::create(['user_id' => $student->id, 'post_test_id' => $test->id, 'score' => 20, 'passed' => false, 'started_at' => now(), 'completed_at' => now()]);
        }
    }

    public function test_kursus_mandiri_mengizinkan_percobaan_ke_3_dan_ke_10_sedangkan_kursus_biasa_ditolak_pada_ke_3(): void
    {
        $student = $this->makeUser('student');
        $selfPaced = $this->makeCourse(null, ['is_self_paced' => true]);
        $regular = $this->makeCourse(null, ['is_self_paced' => false, 'slug' => 'kursus-biasa']);
        $a = $this->makeTest($selfPaced);
        $b = $this->makeTest($regular);

        $this->failedAttempts($student, $a, 2);
        $this->failedAttempts($student, $b, 2);
        $this->assertTrue($a->canUserRetry($student->id));          // percobaan ke-3
        $this->assertFalse($b->canUserRetry($student->id));         // ditolak pada ke-3 (batas 2)

        $this->failedAttempts($student, $a, 7);                     // total 9 selesai: ke-10 tetap boleh
        $this->assertTrue($a->canUserRetry($student->id));
        $this->assertNull($a->maxAttempts());
        $this->assertNull($a->remainingAttempts($student->id));
        $this->assertTrue($a->hasUnlimitedAttempts());
        $this->assertSame(2, $b->maxAttempts());
        $this->assertSame(0, $b->remainingAttempts($student->id));
    }

    public function test_pre_test_dan_post_test_tanpa_ulang_tetap_satu_kali_di_kedua_jenis_kursus(): void
    {
        $student = $this->makeUser('student');
        foreach ([true, false] as $selfPaced) {
            $course = $this->makeCourse(null, ['is_self_paced' => $selfPaced, 'slug' => 'kursus-'.(int) $selfPaced]);
            $pre = $this->makeTest($course, 'pre_test');
            $noRetry = $this->makeTest($course, 'post_test', 2, ['allow_retry' => false]);

            $this->assertSame(1, $pre->maxAttempts());
            $this->assertSame(1, $noRetry->maxAttempts());

            $this->failedAttempts($student, $pre, 1);
            $this->failedAttempts($student, $noRetry, 1);
            $this->assertFalse($pre->canUserRetry($student->id));
            $this->assertFalse($noRetry->canUserRetry($student->id));
        }
    }

    public function test_penjaga_di_server_memakai_batas_yang_sama_bukan_hanya_tampilan(): void
    {
        $student = $this->makeUser('student');
        $selfPaced = $this->makeCourse(null, ['is_self_paced' => true]);
        $regular = $this->makeCourse(null, ['slug' => 'kursus-batas']);
        $a = $this->makeTest($selfPaced);
        $b = $this->makeTest($regular);
        $this->enroll($student, $selfPaced);
        $this->enroll($student, $regular);
        $this->failedAttempts($student, $a, 3);
        $this->failedAttempts($student, $b, 2);

        Livewire::actingAs($student)->test(PostTestPlayer::class, ['postTest' => $a])->call('startAttempt');
        $this->assertSame(4, PostTestAttempt::where('user_id', $student->id)->where('post_test_id', $a->id)->count());   // percobaan ke-4 dibuat

        Livewire::actingAs($student)->test(PostTestPlayer::class, ['postTest' => $b])->call('startAttempt');
        $this->assertSame(2, PostTestAttempt::where('user_id', $student->id)->where('post_test_id', $b->id)->count());   // kursus biasa: ditolak

        // Tidak bisa memulai percobaan kedua selagi satu masih berjalan.
        $player = Livewire::actingAs($student)->test(PostTestPlayer::class, ['postTest' => $a]);
        $player->call('startAttempt')->call('startAttempt');
        $this->assertSame(1, PostTestAttempt::where('user_id', $student->id)->where('post_test_id', $a->id)->whereNull('completed_at')->count());
    }

    public function test_tampilan_pemain_post_test_menyebut_tanpa_batas_dan_tidak_menulis_sisa_kesempatan(): void
    {
        $student = $this->makeUser('student');
        $course = $this->makeCourse(null, ['is_self_paced' => true]);
        $test = $this->makeTest($course);
        $this->enroll($student, $course);
        $this->failedAttempts($student, $test, 2);

        $html = Livewire::actingAs($student)->test(PostTestPlayer::class, ['postTest' => $test])->html();

        $this->assertStringContainsString('Percobaan tanpa batas (percobaan ke-3)', $html);
        $this->assertStringNotContainsString('Maksimal', $html);
        $this->assertStringNotContainsString('Sisa kesempatan', $html);
    }

    public function test_sertifikat_terbit_setelah_skor_terbaik_melewati_batas_dan_tidak_berubah_bila_mengulang(): void
    {
        $student = $this->makeUser('student');
        $course = $this->finishedCourse($student, ['is_self_paced' => true], 40);          // post-test 40: belum lulus
        $this->assertNull($this->issue($student, $course));

        $test = $course->postTest;
        $this->failedAttempts($student, $test, 3);                                               // gagal berulang tanpa batas
        PostTestAttempt::create(['user_id' => $student->id, 'post_test_id' => $test->id, 'score' => 78, 'passed' => true, 'started_at' => now(), 'completed_at' => now()]);
        app(GradingService::class)->updateCourseGrade($student->id, $course->id);

        $certificate = $this->issue($student, $course->fresh());
        $this->assertNotNull($certificate);
        $this->assertSame('Good', $certificate->grade);

        PostTestAttempt::create(['user_id' => $student->id, 'post_test_id' => $test->id, 'score' => 100, 'passed' => true, 'started_at' => now(), 'completed_at' => now()]);
        app(GradingService::class)->updateCourseGrade($student->id, $course->id);
        $this->assertSame($certificate->id, $this->issue($student, $course->fresh())->id);
        $this->assertSame('Good', $certificate->fresh()->grade);
        $this->assertSame(1, Certificate::count());
    }

    // ------------------------------------------------------------ Admin

    public function test_admin_menyalakan_e_learning_mandiri_dan_mengisi_dasar_materi_instruktur_tidak_bisa(): void
    {
        $admin = $this->makeUser('admin');
        $course = $this->makeCourse();
        $this->assertFalse($course->fresh()->is_self_paced);

        Livewire::actingAs($admin)->test(CourseEdit::class, ['course' => $course])->set('is_self_paced', true)->set('material_basis', '  SKKNI 88/2022 ')->call('update')->assertHasNoErrors();
        $this->assertTrue($course->fresh()->is_self_paced);
        $this->assertSame('SKKNI 88/2022', $course->fresh()->material_basis);

        Livewire::actingAs($course->instructor)->test(CourseEdit::class, ['course' => $course->fresh()])->set('is_self_paced', false)->set('material_basis', 'Palsu')->call('update');
        $this->assertTrue($course->fresh()->is_self_paced);
        $this->assertSame('SKKNI 88/2022', $course->fresh()->material_basis);
    }

    public function test_admin_mengisi_judul_modul_english_dan_kosong_menjadi_null(): void
    {
        $admin = $this->makeUser('admin');
        $course = $this->makeCourse();

        $component = Livewire::actingAs($admin)->test(CourseCurriculum::class, ['course' => $course]);
        $component->set('moduleTitle', 'Modul Baru')->set('moduleTitleEn', ' New Module ')->call('saveModule')->assertHasNoErrors();
        $module = CourseModule::firstOrFail();
        $this->assertSame('New Module', $module->title_en);

        $component->call('openModuleModal', $module->id)->assertSet('moduleTitleEn', 'New Module')->set('moduleTitleEn', '   ')->call('saveModule');
        $this->assertNull($module->fresh()->title_en);
    }

    public function test_pengaturan_post_test_menampilkan_tanpa_batas_untuk_kursus_mandiri(): void
    {
        $admin = $this->makeUser('admin');
        $selfPaced = $this->makeCourse(null, ['is_self_paced' => true]);
        $regular = $this->makeCourse(null, ['slug' => 'kursus-pengaturan']);
        $this->makeTest($selfPaced);
        $this->makeTest($regular);

        Livewire::actingAs($admin)->test(PostTestManager::class, ['course' => $selfPaced])->assertSeeHtml('data-unlimited-attempts');
        Livewire::actingAs($admin)->test(PostTestManager::class, ['course' => $regular])->assertDontSeeHtml('data-unlimited-attempts');
    }

    // ------------------------------------------------------------ Halaman selesai untuk nilai di bawah batas

    public function test_halaman_selesai_untuk_nilai_rendah_menampilkan_nilai_kuis_yang_belum_lulus_dan_tombol_ulangi_post_test(): void
    {
        $student = $this->makeUser('student');
        $course = $this->finishedCourse($student, ['is_self_paced' => true], 40);
        $quiz = $this->makeQuizLesson($course, 2, ['title' => 'Kuis Modul Satu']);
        LessonProgress::create(['user_id' => $student->id, 'lesson_id' => $quiz->id, 'is_completed' => true, 'completed_at' => now()]);
        QuizAttempt::create(['user_id' => $student->id, 'lesson_id' => $quiz->id, 'started_at' => now(), 'score' => 30, 'passed' => false, 'completed_at' => now()]);
        app(GradingService::class)->updateCourseGrade($student->id, $course->id);

        $response = $this->actingAs($student)->get(route('course.completed', $course->slug))->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString('data-not-passed', $html);
        $this->assertStringContainsString('Nilai akhir minimum', $html);
        $this->assertStringContainsString('Kuis Modul Satu', $html);
        $this->assertStringContainsString('data-weak-quizzes', $html);
        $this->assertStringContainsString('data-retry-post-test', $html);
        $this->assertStringContainsString(route('classroom.show', [$course->slug, 'post-test']), $html);
        $this->assertStringContainsString('tanpa batas', $html);
        $this->assertStringContainsString('Ulangi Pembelajaran', $html);
        $this->assertStringNotContainsString('hubungi instruktur', strtolower($html));
        $this->assertSame(0, Certificate::count());
    }

    public function test_halaman_selesai_kursus_biasa_yang_kesempatannya_habis_menyarankan_menghubungi_instruktur(): void
    {
        $student = $this->makeUser('student');
        $course = $this->finishedCourse($student, [], 40);
        $this->failedAttempts($student, $course->postTest, 1);          // 2 percobaan selesai = batas habis

        $html = $this->actingAs($student)->get(route('course.completed', $course->slug))->assertOk()->getContent();

        $this->assertStringContainsString('data-not-passed', $html);
        $this->assertStringContainsString('data-no-retry', $html);
        $this->assertStringNotContainsString('data-retry-post-test', $html);
    }

    public function test_halaman_selesai_tetap_diarahkan_ke_kelas_bila_materi_belum_selesai_dan_normal_bila_lulus(): void
    {
        $student = $this->makeUser('student');
        $course = $this->finishedCourse($student);
        $lesson = Lesson::create(['module_id' => CourseModule::where('course_id', $course->id)->first()->id, 'title' => 'Baru', 'slug' => 'baru-e12', 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 5]);

        $this->actingAs($student)->get(route('course.completed', $course->slug))->assertRedirect(route('classroom.show', $course->slug));

        LessonProgress::create(['user_id' => $student->id, 'lesson_id' => $lesson->id, 'is_completed' => true, 'completed_at' => now()]);
        $html = $this->actingAs($student)->get(route('course.completed', $course->slug))->assertOk()->getContent();
        $this->assertStringContainsString('Nomor Sertifikat', $html);
        $this->assertStringNotContainsString('data-not-passed', $html);
        $this->assertSame('Very Good', Certificate::firstOrFail()->grade);
    }

    // ------------------------------------------------------------ Struktur data

    public function test_kolom_baru_aditif_dengan_bawaan_aman(): void
    {
        $this->assertTrue(Schema::hasColumn('courses', 'is_self_paced'));
        $this->assertTrue(Schema::hasColumn('courses', 'material_basis'));
        $this->assertTrue(Schema::hasColumn('course_modules', 'title_en'));
        $this->assertTrue(Schema::hasColumn('certificates', 'content_snapshot'));

        $course = $this->makeCourse();
        $this->assertFalse($course->fresh()->is_self_paced);
        $this->assertNull($course->fresh()->material_basis);
        $this->assertNull($this->makeCertificate()->fresh()->content_snapshot);
    }
}
