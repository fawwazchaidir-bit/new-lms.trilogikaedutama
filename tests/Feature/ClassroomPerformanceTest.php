<?php

namespace Tests\Feature;

use App\Livewire\Classroom\Show;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Tindak lanjut C (TC6): halaman kelas tidak lagi memuat kolom `content` seluruh lesson berulang kali.
 * Tes ini mengunci PERILAKU yang harus tetap sama (urutan sidebar, prev/next, progres, penguncian
 * berurutan, hitungan soal) dan menjaga jumlah query agar optimasi tidak hilang diam-diam.
 */
class ClassroomPerformanceTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    /** Batas jumlah query satu kali buka halaman kelas (terukur 14 pada 3 modul x 4 lesson; kode main sebelum TC6: 23). */
    private const QUERY_BUDGET = 18;

    /**
     * 3 modul x 4 lesson. Modul dan lesson sengaja dibuat TIDAK berurutan agar urutan yang benar
     * hanya bisa berasal dari kolom `order`, bukan dari urutan insert/id.
     *
     * @return array{0: Course, 1: array<int,string>} kursus dan daftar slug dalam urutan belajar yang benar
     */
    private function buildCourse(string $content = 'Isi materi'): array
    {
        $course = $this->makeCourse();

        foreach ([3, 1, 2] as $mOrder) {
            $module = CourseModule::factory()->create(['course_id' => $course->id, 'title' => "Modul {$mOrder}", 'order' => $mOrder]);
            foreach ([4, 2, 1, 3] as $lOrder) {
                Lesson::factory()->create([
                    'module_id' => $module->id,
                    'title' => "Materi M{$mOrder}-L{$lOrder}",
                    'slug' => "m{$mOrder}-l{$lOrder}",
                    'type' => 'text',
                    'content' => $content." M{$mOrder}-L{$lOrder}",
                    'order' => $lOrder,
                    'is_preview' => false,
                    'duration' => 60,
                ]);
            }
        }

        $expected = [];
        foreach ([1, 2, 3] as $m) {
            foreach ([1, 2, 3, 4] as $l) {
                $expected[] = "m{$m}-l{$l}";
            }
        }

        return [$course, $expected];
    }

    private function completeFirst(User $student, Course $course, array $orderedSlugs, int $count): void
    {
        foreach (array_slice($orderedSlugs, 0, $count) as $slug) {
            LessonProgress::create([
                'user_id' => $student->id,
                'lesson_id' => Lesson::where('slug', $slug)->whereHas('module', fn ($q) => $q->where('course_id', $course->id))->value('id'),
                'is_completed' => true,
                'completed_at' => now(),
            ]);
        }
    }

    private function open(User $student, Course $course, string $slug)
    {
        return Livewire::actingAs($student)->test(Show::class, ['course' => $course, 'lesson' => $slug]);
    }

    public function test_sidebar_lists_modules_and_lessons_in_study_order(): void
    {
        [$course, $expected] = $this->buildCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        $component = $this->open($student, $course, 'm1-l1');

        $modules = $component->instance()->modulesWithLessons;
        $this->assertSame(['Modul 1', 'Modul 2', 'Modul 3'], $modules->pluck('title')->all());
        $this->assertSame($expected, $modules->flatMap(fn ($m) => $m->lessons->pluck('slug'))->all());
        $this->assertSame($expected, $component->instance()->orderedLessons->pluck('slug')->all());

        $component->assertSeeInOrder(array_map(fn ($s) => 'Materi M'.substr($s, 1, 1).'-L'.substr($s, 4, 1), $expected));
    }

    public function test_previous_and_next_lesson_at_first_middle_and_last_positions(): void
    {
        [$course, $expected] = $this->buildCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        // Pertama: tidak ada sebelumnya.
        $this->open($student, $course, $expected[0])
            ->assertViewHas('previousLesson', null)
            ->assertViewHas('nextLesson', fn ($l) => $l?->slug === $expected[1]);

        // Tengah (indeks 5, melintasi batas modul 1 -> 2): lesson 1..5 selesai agar indeks 5 terbuka.
        $this->completeFirst($student, $course, $expected, 5);
        $this->open($student, $course, $expected[5])
            ->assertViewHas('previousLesson', fn ($l) => $l?->slug === $expected[4])
            ->assertViewHas('nextLesson', fn ($l) => $l?->slug === $expected[6]);

        // Terakhir: tidak ada berikutnya. Semua lesson sebelumnya selesai.
        $this->completeFirst($student, $course, array_slice($expected, 5), 6);
        $this->open($student, $course, $expected[11])
            ->assertViewHas('previousLesson', fn ($l) => $l?->slug === $expected[10])
            ->assertViewHas('nextLesson', null);
    }

    public function test_progress_is_completed_over_all_lessons_of_every_module(): void
    {
        [$course, $expected] = $this->buildCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);
        $this->completeFirst($student, $course, $expected, 6);

        // Teks di Blade terpotong baris; samakan spasi sebelum dicocokkan.
        $html = preg_replace('/\s+/', ' ', $this->open($student, $course, $expected[6])->html());
        $this->assertStringContainsString('6 of 12 lessons completed (50%)', $html);
    }

    public function test_sequential_lock_still_sends_a_student_back_to_the_first_unfinished_lesson(): void
    {
        [$course, $expected] = $this->buildCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        // Belum menyelesaikan apa pun, mencoba membuka lesson ke-8 langsung: ditolak dan dialihkan ke lesson pertama.
        $this->open($student, $course, $expected[7])
            ->assertRedirect(route('classroom.show', [$course->slug, $expected[0]]));

        // Setelah 7 lesson selesai, lesson ke-8 terbuka dan tidak dialihkan.
        $this->completeFirst($student, $course, $expected, 7);
        $this->open($student, $course, $expected[7])->assertNoRedirect();
    }

    public function test_pre_and_post_test_question_counts_in_sidebar_stay_correct(): void
    {
        [$course] = $this->buildCourse();
        $this->makeTest($course, 'pre_test', 4);
        // Bank 6 soal, 3 soal per percobaan: sidebar harus menampilkan 3, bukan total bank (6).
        $this->makeTest($course, 'post_test', 6, ['random_questions_count' => 3]);
        $instructor = $course->instructor;
        $instructor->assignRole('instructor');

        $this->open($instructor, $course, 'm1-l1')
            ->assertSee('4 soal • 1x percobaan')
            ->assertSee('3 soal • Min:')
            ->assertDontSee('6 soal • Min:');
    }

    public function test_classroom_page_keeps_query_count_low_and_never_loads_content_for_the_sidebar(): void
    {
        [$course, $expected] = $this->buildCourse(str_repeat('ISI-BESAR-', 50));
        $student = $this->makeUser('student');
        $this->enroll($student, $course);
        $this->completeFirst($student, $course, $expected, 3);

        DB::enableQueryLog();
        $this->actingAs($student)->get(route('classroom.show', ['course' => $course->slug, 'lesson' => $expected[3]]))->assertOk();
        $queries = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(self::QUERY_BUDGET, $queries->count(), "Jumlah query naik: {$queries->count()}\n".$queries->implode("\n"));

        // Daftar lesson sidebar/navigasi (join course_modules) tidak boleh memuat `content`.
        $listQueries = $queries->filter(fn ($q) => str_contains($q, 'from `lessons`') && str_contains($q, 'join `course_modules`') && str_contains($q, 'order by'));
        $this->assertGreaterThanOrEqual(1, $listQueries->count(), 'daftar lesson terurut harus diambil dengan satu query join');
        foreach ($listQueries as $sql) {
            $this->assertStringNotContainsString('content', $sql, 'daftar lesson memuat kolom content: '.$sql);
            $this->assertStringNotContainsString('`lessons`.*', $sql);
            $this->assertStringNotContainsString('select *', $sql);
        }

        // Daftar itu diambil sekali (di-cache per request), bukan 6-7 kali.
        $this->assertSame(1, $listQueries->count(), "daftar lesson terurut diambil {$listQueries->count()}x:\n".$listQueries->implode("\n"));

        // Hanya lesson aktif (query ber-slug) yang boleh memuat semua kolom.
        $fullLoads = $queries->filter(fn ($q) => str_contains($q, 'from `lessons`') && str_contains($q, '`lessons`.*') || str_starts_with($q, 'select * from `lessons`'));
        foreach ($fullLoads as $sql) {
            $this->assertStringContainsString('`slug` = ?', $sql, 'lesson dimuat penuh tanpa filter slug: '.$sql);
        }
        $this->assertLessThanOrEqual(2, $fullLoads->count(), "lesson dimuat lengkap {$fullLoads->count()}x:\n".$fullLoads->implode("\n"));
    }

    // ------------------------------------------------------------------ revalidasi 304 endpoint PDF

    private function documentLesson(Course $course): Lesson
    {
        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('local')->put('lesson_documents/materi.pdf', '%PDF-1.4 contoh');
        $module = CourseModule::factory()->create(['course_id' => $course->id]);

        return Lesson::factory()->create([
            'module_id' => $module->id,
            'type' => 'document',
            'content' => 'lesson_documents/materi.pdf',
            'is_preview' => false,
            'slug' => 'dok-'.uniqid(),
        ]);
    }

    public function test_pdf_endpoint_answers_304_when_the_browser_already_has_the_current_file(): void
    {
        $course = $this->makeCourse();
        $lesson = $this->documentLesson($course);
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        $first = $this->actingAs($student)->get(route('lesson.document', $lesson))->assertOk();
        $lastModified = $first->headers->get('Last-Modified');
        $this->assertNotEmpty($lastModified, 'Last-Modified diperlukan untuk revalidasi');

        $second = $this->actingAs($student)
            ->get(route('lesson.document', $lesson), ['If-Modified-Since' => $lastModified])
            ->assertStatus(304);

        $this->assertSame('', (string) $second->baseResponse->getContent());
        $cache = (string) $second->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cache);
        $this->assertStringNotContainsString('public', $cache);
        $this->assertStringContainsString('max-age=3600', $cache);
        $second->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_pdf_endpoint_sends_the_file_again_when_it_changed_after_the_browser_copy(): void
    {
        $course = $this->makeCourse();
        $lesson = $this->documentLesson($course);
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        $old = now()->subDay()->toRfc7231String();

        $this->actingAs($student)
            ->get(route('lesson.document', $lesson), ['If-Modified-Since' => $old])
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }
}
