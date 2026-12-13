<?php

namespace Tests\Feature;

use App\Livewire\User\Dashboard;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseGrade;
use App\Models\CourseModule;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\PostTest;
use App\Models\PostTestAttempt;
use App\Models\User;
use App\Models\UserPoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket D (D4): dashboard siswa tidak lagi memuat nilai semua siswa dan isi materi (kolom `content`).
 *
 * Dua kelompok tes:
 *  1. KARAKTERISASI (progres, statistik, teks kartu, tautan): dijalankan lebih dulu pada kode LAMA dan harus lulus;
 *     setelah optimasi tetap lulus. Menjaga agar select() yang lebih sempit tidak membuat atribut menjadi null
 *     secara diam-diam (angka progres/teks salah tanpa galat).
 *  2. PERILAKU BARU (nilai hanya milik pengguna, `content` tidak dipilih, baris yang dimuat tidak membesar
 *     seiring jumlah siswa): harus GAGAL pada kode lama.
 */
class UserDashboardPerformanceTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private User $instructor;

    private int $enrollmentTick = 0;

    private int $courseSeq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->instructor = $this->makeUser('instructor');
    }

    // ------------------------------------------------------------------ Fixture

    /**
     * Kursus dengan satu modul per entri $modules; tiap entri = daftar durasi lesson. Modul sengaja dibuat dengan
     * `order` terbalik dari urutan insert. Isi `content` besar agar pemuatannya terlihat pada ukuran data.
     *
     * @param  array<int, array<int, int>>  $modules
     * @return array{0: Course, 1: array<int, Lesson>} kursus dan semua lesson-nya (urutan insert)
     */
    private function course(string $title, array $modules, array $attributes = []): array
    {
        // Slug unik per kursus (skenario bisa dibangun lebih dari sekali dalam satu tes), judul tetap agar teks mudah dicocokkan.
        $seq = ++$this->courseSeq;
        $course = $this->makeCourse($this->instructor, array_merge(['title' => $title, 'slug' => str($title)->slug().'-'.$seq], $attributes));

        $lessons = [];
        foreach ($modules as $i => $durations) {
            $module = CourseModule::factory()->create(['course_id' => $course->id, 'order' => count($modules) - $i]);
            foreach ($durations as $j => $duration) {
                $lessons[] = Lesson::factory()->create([
                    'module_id' => $module->id,
                    'type' => 'text',
                    'slug' => str($title)->slug().'-'.$seq.'-m'.$i.'-l'.$j,
                    'content' => str_repeat('ISI-MATERI-BESAR-', 120),
                    'duration' => $duration,
                    'order' => $j + 1,
                ]);
            }
        }

        return [$course, $lessons];
    }

    /** Enrollment dengan created_at yang berurutan (yang dibuat lebih dulu = lebih baru), supaya urutan latest() pasti. */
    private function enrollAt(User $user, Course $course, string $status = 'active'): Enrollment
    {
        $enrollment = $this->enroll($user, $course, $status);
        $enrollment->forceFill(['created_at' => now()->subMinutes(++$this->enrollmentTick)])->saveQuietly();

        return $enrollment;
    }

    private function complete(User $user, iterable $lessons): void
    {
        foreach ($lessons as $lesson) {
            LessonProgress::create(['user_id' => $user->id, 'lesson_id' => $lesson->id, 'is_completed' => true, 'completed_at' => now()]);
        }
    }

    private function grade(User $user, Course $course, float $score): CourseGrade
    {
        return CourseGrade::create([
            'user_id' => $user->id, 'course_id' => $course->id, 'quiz_avg_score' => $score, 'post_test_score' => $score,
            'final_score' => $score, 'grade' => 'Baik', 'passed' => true, 'calculated_at' => now(),
        ]);
    }

    private function attempt(User $user, PostTest $test, bool $passed): void
    {
        PostTestAttempt::create([
            'user_id' => $user->id, 'post_test_id' => $test->id, 'score' => $passed ? 100 : 20, 'passed' => $passed,
            'started_at' => now(), 'completed_at' => now(),
        ]);
    }

    /**
     * Skenario karakterisasi untuk satu siswa ($a) dengan siswa lain ($others) sebagai pengganggu:
     * semuanya memberi progres, nilai, post-test lulus dan sertifikat pada kursus yang sama.
     *
     * `others` dibuat setelah `student` (id lebih besar), jadi `student` selalu ber-id TERKECIL; tes yang menjaga
     * pembatasan per-pengguna wajib juga memakai penonton ber-id tengah dan terbesar, bukan hanya `student`: filter
     * bocor seperti `user_id <= penonton` atau `>= penonton` tidak terlihat dari penonton ber-id ujung.
     *
     * @return array{student: User, others: Collection<int, User>, courses: array<string, Course>, certificate: Certificate}
     */
    private function buildScenario(int $otherStudents = 2): array
    {
        $a = $this->makeUser('student');
        $others = collect(range(1, $otherStudents))->map(fn () => $this->makeUser('student'));

        // C1: 5 lesson (2 modul), selesai 2 (600 dan 1800), post-test aktif belum lulus -> 40%.
        [$c1, $l1] = $this->course('Kursus Satu', [[600, 1200], [1800, 3000, 600]]);
        $t1 = $this->makeTest($c1, 'post_test', 2, ['is_active' => true]);
        // C2: 4 lesson (@900) selesai semua, post-test aktif lulus -> 100%, siap sertifikat.
        [$c2, $l2] = $this->course('Kursus Dua', [[900, 900], [900, 900]]);
        $t2 = $this->makeTest($c2, 'post_test', 2, ['is_active' => true]);
        // C3: tanpa lesson dan tanpa post-test -> 0/0, 0%.
        [$c3] = $this->course('Kursus Tiga', []);
        // C4: 3 lesson (@300), selesai 1, post-test TIDAK aktif -> 33%, post-test tidak diwajibkan.
        [$c4, $l4] = $this->course('Kursus Empat', [[300, 300, 300]]);
        $this->makeTest($c4, 'post_test', 1, ['is_active' => false]);
        // C5: enrollment 'completed' + sertifikat milik A -> daftar selesai. Dua lesson (@1500) selesai (ikut jam belajar).
        [$c5, $l5] = $this->course('Kursus Lima', [[1500, 1500]]);
        // C6: enrollment 'cancelled' -> tidak tampil sama sekali.
        [$c6, $l6] = $this->course('Kursus Enam', [[600]]);
        // C7: enrollment 'completed' tanpa sertifikat A (sertifikat hanya milik siswa lain) -> tetap daftar aktif, 50%.
        [$c7, $l7] = $this->course('Kursus Tujuh', [[600, 600]]);

        $this->enrollAt($a, $c1);
        $this->enrollAt($a, $c2);
        $this->enrollAt($a, $c3);
        $this->enrollAt($a, $c4);
        $this->enrollAt($a, $c5, 'completed');
        $this->enrollAt($a, $c6, 'cancelled');
        $this->enrollAt($a, $c7, 'completed');

        $this->complete($a, [$l1[0], $l1[2]]);          // 600 + 1800
        $this->complete($a, $l2);                       // 4 x 900
        $this->complete($a, [$l4[0]]);                  // 300
        $this->complete($a, $l5);                       // 2 x 1500
        $this->complete($a, [$l7[0]]);                  // 600
        $this->attempt($a, $t1, false);
        $this->attempt($a, $t2, true);

        $certificate = Certificate::create([
            'user_id' => $a->id, 'course_id' => $c5->id, 'certificate_code' => 'CERT-D4-'.$a->id, 'uuid' => (string) str()->uuid(),
            'status' => 'published', 'issued_at' => now(),
        ]);

        // Poin A: 10 + 25 + 50 = 85. Poin siswa lain tidak boleh ikut.
        foreach ([UserPoint::TYPE_LESSON_COMPLETE => 10, UserPoint::TYPE_QUIZ_PASS => 25, UserPoint::TYPE_POST_TEST_PASS => 50] as $type => $points) {
            UserPoint::create(['user_id' => $a->id, 'points' => $points, 'type' => $type]);
        }

        $this->grade($a, $c1, 88);
        $this->grade($a, $c5, 91);

        // Pengganggu: progres penuh, post-test lulus, nilai, poin dan sertifikat pada kursus yang sama dengan A.
        foreach ($others as $n => $other) {
            foreach ([$c1, $c2, $c4, $c5, $c7] as $course) {
                $this->enrollAt($other, $course);
            }
            $this->complete($other, array_merge($l1, $l2, $l4, $l5, $l7));
            $this->attempt($other, $t1, true);
            $this->attempt($other, $t2, false);
            foreach ([$c1, $c2, $c5] as $course) {
                $this->grade($other, $course, 60 + $n);
            }
            UserPoint::create(['user_id' => $other->id, 'points' => 100, 'type' => UserPoint::TYPE_CERTIFICATE_ISSUED]);
            Certificate::create([
                'user_id' => $other->id, 'course_id' => $c7->id, 'certificate_code' => 'CERT-D4-'.$other->id, 'uuid' => (string) str()->uuid(),
                'status' => 'published', 'issued_at' => now(),
            ]);
        }

        return ['student' => $a, 'others' => $others, 'courses' => compact('c1', 'c2', 'c3', 'c4', 'c5', 'c6', 'c7'), 'certificate' => $certificate];
    }

    /**
     * Semua baris nilai kursus yang dimuat dashboard untuk $viewer (daftar aktif dan selesai).
     *
     * @return Collection<int, CourseGrade>
     */
    private function gradesLoadedFor(User $viewer): Collection
    {
        $component = Livewire::actingAs($viewer)->test(Dashboard::class)->assertOk();

        return $component->viewData('enrolledCourses')
            ->concat($component->viewData('completedCourses'))
            ->flatMap(fn ($enrollment) => $enrollment->course->grades);
    }

    /** Teks yang terlihat pada halaman: tag dibuang, spasi dirapatkan. */
    private function visibleText(string $html): string
    {
        $html = preg_replace('#<(script|style)\b.*?</\1>#s', '', $html);

        return trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5)));
    }

    /** @param  array<int, string>  $fragments */
    private function assertTextInOrder(string $text, array $fragments): void
    {
        $offset = 0;
        foreach ($fragments as $fragment) {
            $pos = strpos($text, $fragment, $offset);
            $this->assertNotFalse($pos, "Fragmen tidak ditemukan (atau urutannya salah): \"{$fragment}\" setelah posisi {$offset}.");
            $offset = $pos + strlen($fragment);
        }
    }

    // ------------------------------------------------------------------ 1. Karakterisasi (harus lulus pada kode lama DAN baru)

    public function test_progress_flags_and_stats_are_unchanged(): void
    {
        $s = $this->buildScenario();
        $component = Livewire::actingAs($s['student'])->test(Dashboard::class)->assertOk();

        /** @var \Illuminate\Support\Collection $active */
        $active = $component->viewData('enrolledCourses');
        // Urutan latest(): C1 (dibuat lebih dulu = paling baru) ... C4, lalu C7. C5 (selesai+sertifikat) dan C6 (cancelled) tidak ada.
        $this->assertSame(
            ['Kursus Satu', 'Kursus Dua', 'Kursus Tiga', 'Kursus Empat', 'Kursus Tujuh'],
            $active->map(fn ($e) => $e->course->title)->all()
        );

        // [progres, selesai, total, sisa, post-test wajib, post-test lulus, siap sertifikat]
        $expected = [
            'Kursus Satu' => [40, 2, 5, 3, true, false, false],
            'Kursus Dua' => [100, 4, 4, 0, true, true, true],
            'Kursus Tiga' => [0, 0, 0, 0, false, true, false],
            'Kursus Empat' => [33, 1, 3, 2, false, true, false],
            'Kursus Tujuh' => [50, 1, 2, 1, false, true, false],
        ];
        foreach ($active as $e) {
            $this->assertSame(
                $expected[$e->course->title],
                [(int) $e->progress, $e->completedLessonsCount, $e->totalLessonsCount, $e->remainingLessonsCount, $e->isPostTestRequired, $e->hasPassedPostTest, $e->isReadyForCertificate],
                "Angka progres berubah untuk {$e->course->title}"
            );
        }

        // Kategori ikut termuat (dipakai kartu).
        foreach ($active as $e) {
            $this->assertNotNull($e->course->category?->name);
        }

        // jam = round((2400 + 3600 + 300 + 3000 + 600) / 60) = 165; rata-rata progres = round((40+100+0+33+50)/5) = 45.
        // SUM() dari MySQL dapat berupa string; yang dikunci adalah nilainya, bukan tipe PHP-nya.
        $stats = $component->viewData('stats');
        $stats['points'] = (int) $stats['points'];
        $this->assertSame(
            ['active_courses' => 5, 'completed_courses' => 1, 'hours' => 165.0, 'certificates' => 1, 'overall_progress' => 45.0, 'points' => 85],
            $stats
        );
        $this->assertSame('Kursus Dua', $component->viewData('nextCourse')->course->title);
        $this->assertSame(['Kursus Lima'], $component->viewData('completedCourses')->map(fn ($e) => $e->course->title)->all());
        $this->assertSame([$s['courses']['c5']->id], $component->viewData('certificatesByCourse')->keys()->all());
    }

    public function test_dashboard_page_renders_the_same_cards_text_and_links(): void
    {
        $s = $this->buildScenario();
        $c = $s['courses'];

        $response = $this->actingAs($s['student'])->get(route('dashboard'))->assertOk();
        $text = $this->visibleText($response->getContent());

        $this->assertTextInOrder($text, [
            // Ringkasan
            'Program aktif 5', 'Program selesai 1', 'Jam belajar 165', 'Progres rata-rata 45%',
            // Kartu aktif, urutan latest()
            'Kursus Satu', '40%', '2/5 materi selesai.', '3 materi lagi untuk selesai.', 'Materi: 2/5', 'Post-test belum lulus', 'Belum siap sertifikat', 'Lanjutkan materi terakhir untuk menambah progres.',
            'Kursus Dua', '100%', '4/4 materi selesai.', 'Semua materi sudah selesai.', 'Materi: 4/4', 'Post-test lulus', 'Siap klaim sertifikat', 'Kelas sudah tuntas, cek bagian sertifikat di bawah.',
            'Kursus Tiga', '0%', '0/0 materi selesai.', 'Semua materi sudah selesai.', 'Materi: 0/0', 'Belum siap sertifikat',
            'Kursus Empat', '33%', '1/3 materi selesai.', '2 materi lagi untuk selesai.', 'Materi: 1/3', 'Belum siap sertifikat',
            'Kursus Tujuh', '50%', '1/2 materi selesai.', '1 materi lagi untuk selesai.', 'Materi: 1/2',
            // Langkah berikutnya = progres tertinggi
            'Langkah berikutnya', 'Kursus Dua', 'Progres sekarang 100%.',
            // Poin
            'Poin belajar 85',
            // Selesai + sertifikat
            'Program selesai dan sertifikat', 'Selesai', 'Kursus Lima', 'Program sudah kamu selesaikan. Cek sertifikat untuk bukti kelulusan.', 'Lihat sertifikat',
        ]);

        $this->assertStringNotContainsString('Kursus Enam', $text, 'enrollment cancelled tidak boleh tampil');
        $this->assertStringContainsString('Post-test lulus', $text);

        // Tautan kelas dan sertifikat.
        $html = $response->getContent();
        foreach (['c1', 'c2', 'c3', 'c4', 'c7'] as $key) {
            $this->assertStringContainsString(route('classroom.show', $c[$key]->slug), $html);
        }
        $this->assertStringContainsString(route('certificate.show', $s['certificate']->uuid), $html);
    }

    public function test_other_students_progress_grades_and_certificates_do_not_leak_into_the_view(): void
    {
        // Sama dengan skenario utama tetapi 6 pengganggu: angka A harus identik (tidak bergantung jumlah siswa lain).
        $few = $this->buildScenario(2);
        $viewFew = Livewire::actingAs($few['student'])->test(Dashboard::class)->viewData('stats');

        $many = $this->buildScenario(6);
        $viewMany = Livewire::actingAs($many['student'])->test(Dashboard::class)->viewData('stats');

        $this->assertEquals($viewFew, $viewMany);
        $this->assertEquals(85, $viewMany['points']);
    }

    // ------------------------------------------------------------------ 2. Perilaku baru (harus GAGAL pada kode lama)

    public function test_grades_on_the_dashboard_belong_only_to_the_current_user(): void
    {
        $s = $this->buildScenario(2);
        $component = Livewire::actingAs($s['student'])->test(Dashboard::class);

        $enrollments = $component->viewData('enrolledCourses')->concat($component->viewData('completedCourses'));
        $this->assertCount(6, $enrollments);

        $seen = 0;
        foreach ($enrollments as $enrollment) {
            $userIds = $enrollment->course->grades->pluck('user_id')->unique()->values()->all();
            $this->assertSame(
                [], array_values(array_diff($userIds, [$s['student']->id])),
                "Nilai siswa lain ikut dimuat pada {$enrollment->course->title}: user_id ".json_encode($userIds)
            );
            $seen += $enrollment->course->grades->count();
        }

        // Nilai milik A sendiri tetap ada (C1 dan C5), jadi pembatasan tidak berlebihan.
        $this->assertSame(2, $seen);
        $c1 = $enrollments->first(fn ($e) => $e->course->title === 'Kursus Satu');
        $this->assertSame('88.00', (string) $c1->course->grades->first()->final_score);

        // A ber-id TERKECIL: filter yang bocor ke id lebih kecil (`user_id <= penonton`) tidak terlihat dari A, dan
        // `>= penonton` tidak terlihat dari penonton ber-id terbesar. Periksa juga penonton di tengah dan di ujung atas.
        // Pengganggu memberi nilai 60 + n pada C1, C2, C5 (n = urutan pembuatan, mulai 0).
        foreach ([[$s['others'][0], 60.0, 'tengah'], [$s['others'][1], 61.0, 'terbesar']] as [$viewer, $score, $position]) {
            $grades = $this->gradesLoadedFor($viewer);

            $this->assertSame(
                [$viewer->id], $grades->pluck('user_id')->unique()->values()->all(),
                "Penonton ber-id {$position}: nilai siswa lain ikut dimuat (user_id ".json_encode($grades->pluck('user_id')->unique()->values()->all()).')'
            );
            $this->assertCount(3, $grades, "Penonton ber-id {$position}: nilainya sendiri (C1, C2, C5) harus termuat utuh");
            $this->assertEquals([$score], $grades->pluck('final_score')->map(fn ($v) => (float) $v)->unique()->values()->all());
        }
    }

    public function test_lesson_content_is_never_selected_on_the_dashboard(): void
    {
        $s = $this->buildScenario(2);

        // Muat sekali tanpa mencatat query (cache izin Spatie dan sejenisnya), lalu ukur.
        $this->actingAs($s['student'])->get(route('dashboard'))->assertOk();

        DB::enableQueryLog();
        $this->actingAs($s['student'])->get(route('dashboard'))->assertOk();
        $queries = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();

        $lessonQueries = $queries->filter(fn ($q) => preg_match('/from `lessons`/', $q));
        $this->assertGreaterThanOrEqual(2, $lessonQueries->count(), "query lessons tidak terdeteksi:\n".$queries->implode("\n"));

        foreach ($lessonQueries as $sql) {
            $this->assertDoesNotMatchRegularExpression('/`content`/', $sql, 'kolom content ikut dipilih: '.$sql);
            $this->assertStringNotContainsString('`lessons`.*', $sql, 'select lessons.* memuat content: '.$sql);
            $this->assertDoesNotMatchRegularExpression('/select \* from `lessons`/', $sql, 'select * memuat content: '.$sql);
        }

        // Daftar lesson per kursus (join course_modules) tetap diambil, dengan id saja.
        $this->assertTrue(
            $lessonQueries->contains(fn ($q) => str_contains($q, '`lessons`.`id`') && str_contains($q, 'laravel_through_key')),
            "Daftar lesson per kursus tidak ditemukan:\n".$lessonQueries->implode("\n")
        );
    }

    public function test_lessons_loaded_by_the_dashboard_have_no_content_attribute(): void
    {
        $s = $this->buildScenario(1);
        $component = Livewire::actingAs($s['student'])->test(Dashboard::class);

        $lessons = $component->viewData('enrolledCourses')->flatMap(fn ($e) => $e->course->lessons);
        $this->assertCount(14, $lessons); // 5 + 4 + 0 + 3 + 2

        foreach ($lessons as $lesson) {
            $this->assertArrayNotHasKey('content', $lesson->getAttributes());
            $this->assertArrayHasKey('id', $lesson->getAttributes());
        }
    }

    public function test_rows_loaded_do_not_grow_with_the_number_of_students(): void
    {
        $grades = 0;
        CourseGrade::retrieved(function () use (&$grades) {
            $grades++;
        });

        $s = $this->buildScenario(2); // 3 siswa pada kursus yang sama
        $grades = 0;
        Livewire::actingAs($s['student'])->test(Dashboard::class)->assertOk();
        $with3 = $grades;

        // Tambah 7 siswa lagi (total 10) pada kursus yang sama, masing-masing dengan nilai.
        $students = collect([$s['student']])->concat($s['others']);
        foreach (range(1, 7) as $i) {
            $students->push($other = $this->makeUser('student'));
            foreach (['c1', 'c2', 'c5'] as $key) {
                $this->enrollAt($other, $s['courses'][$key]);
                $this->grade($other, $s['courses'][$key], 50 + $i);
            }
        }
        $grades = 0;
        Livewire::actingAs($s['student'])->test(Dashboard::class)->assertOk();
        $with10 = $grades;

        // Hanya 2 nilai milik A (C1 dan C5) yang boleh dimuat, berapa pun jumlah siswanya.
        $this->assertSame(2, $with3, "dengan 3 siswa dimuat {$with3} baris nilai");
        $this->assertSame(2, $with10, "dengan 10 siswa dimuat {$with10} baris nilai");

        // A ber-id terkecil, jadi pembatasan yang bocor ke id lebih kecil (`user_id <= penonton`) tidak terlihat dari A.
        // Ulangi dengan penonton ber-id di tengah (siswa ke-5 dari 10): hanya 3 nilai miliknya (C1, C2, C5) yang boleh
        // dimuat, bukan nilai A dan siswa lain ber-id lebih kecil.
        $middle = $students->sortBy('id')->values()[4];
        $grades = 0;
        Livewire::actingAs($middle)->test(Dashboard::class)->assertOk();
        $this->assertSame(3, $grades, "penonton ber-id tengah (dari 10 siswa) memuat {$grades} baris nilai");
    }

    // ------------------------------------------------------------------ Penjaga regresi: jumlah query

    public function test_query_count_does_not_grow_with_the_number_of_students(): void
    {
        $s = $this->buildScenario(2); // 3 siswa
        $measure = function () use ($s): int {
            $this->actingAs($s['student'])->get(route('dashboard'))->assertOk(); // pemanasan (cache izin, dsb.)
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->actingAs($s['student'])->get(route('dashboard'))->assertOk();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };

        $with3 = $measure();

        foreach (range(1, 7) as $i) {
            $other = $this->makeUser('student');
            foreach (['c1', 'c2', 'c4', 'c5', 'c7'] as $key) {
                $this->enrollAt($other, $s['courses'][$key]);
            }
            $this->grade($other, $s['courses']['c1'], 50 + $i);
        }
        $with10 = $measure();

        $this->assertSame($with3, $with10, "Jumlah query naik seiring siswa: 3 siswa = {$with3}, 10 siswa = {$with10}");
        // Terukur 20 query (kode lama dan baru) pada skenario ini; eager loading memang sudah konstan. Tes ini penjaga
        // regresi (mis. N+1 baru), bukan bukti perbaikan: yang membesar seiring siswa pada kode lama adalah JUMLAH BARIS
        // nilai yang dimuat per query, dan itu dikunci oleh test_rows_loaded_do_not_grow_with_the_number_of_students.
        $this->assertLessThanOrEqual(22, $with10);
    }
}
