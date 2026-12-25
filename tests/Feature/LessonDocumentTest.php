<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket C2a: endpoint PDF materi hanya melayani lesson `document` dengan berkas di
 * `lesson_documents/`, tanpa header CORS, dengan cache private.
 */
class LessonDocumentTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
    }

    private function makeLesson(Course $course, string $type, ?string $content, bool $preview = false): Lesson
    {
        $module = CourseModule::factory()->create(['course_id' => $course->id]);

        return Lesson::factory()->create([
            'module_id' => $module->id,
            'type' => $type,
            'content' => $content,
            'is_preview' => $preview,
            'slug' => 'lesson-'.uniqid(),
        ]);
    }

    private function documentLesson(Course $course, bool $preview = false): Lesson
    {
        Storage::disk('local')->put('lesson_documents/materi.pdf', '%PDF-1.4 contoh');

        return $this->makeLesson($course, 'document', 'lesson_documents/materi.pdf', $preview);
    }

    public function test_enrolled_student_gets_pdf_with_safe_headers(): void
    {
        $course = $this->makeCourse();
        $lesson = $this->documentLesson($course);
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        $response = $this->actingAs($student)->get(route('lesson.document', $lesson))->assertOk();

        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('inline', $response->headers->get('Content-Disposition'));
        $response->assertHeaderMissing('Access-Control-Allow-Origin');
        $response->assertHeaderMissing('Access-Control-Allow-Methods');
        $response->assertHeaderMissing('Access-Control-Allow-Headers');

        // BinaryFileResponse membuat respons public bila tidak dipaksa private.
        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringNotContainsString('public', $cacheControl);
    }

    public function test_student_without_access_is_forbidden(): void
    {
        $course = $this->makeCourse();
        $lesson = $this->documentLesson($course);

        $outsider = $this->makeUser('student');
        $this->actingAs($outsider)->get(route('lesson.document', $lesson))->assertForbidden();

        $cancelled = $this->makeUser('student');
        $this->enroll($cancelled, $course, 'cancelled');
        $this->actingAs($cancelled)->get(route('lesson.document', $lesson))->assertForbidden();
    }

    public function test_preview_lesson_is_open_to_any_logged_in_user_and_guests_are_redirected(): void
    {
        $course = $this->makeCourse();
        $lesson = $this->documentLesson($course, preview: true);

        $this->actingAs($this->makeUser('student'))->get(route('lesson.document', $lesson))->assertOk();

        auth()->logout();
        $this->get(route('lesson.document', $lesson))->assertRedirect(route('login'));
    }

    public function test_admin_can_view(): void
    {
        $lesson = $this->documentLesson($this->makeCourse());

        $this->actingAs($this->makeUser('admin'))->get(route('lesson.document', $lesson))->assertOk();
    }

    public function test_non_document_lessons_are_not_served_by_this_route(): void
    {
        $course = $this->makeCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);
        Storage::disk('local')->put('lesson_documents/ada.pdf', '%PDF-1.4');

        // Bahkan bila `content` kebetulan menunjuk berkas yang ada.
        foreach (['video', 'text', 'quiz', 'task'] as $type) {
            $lesson = $this->makeLesson($course, $type, 'lesson_documents/ada.pdf');
            $this->actingAs($student)->get(route('lesson.document', $lesson))->assertNotFound();
        }

        $video = $this->makeLesson($course, 'video', 'https://www.youtube.com/watch?v=AAAAAAAAAAA');
        $this->actingAs($student)->get(route('lesson.document', $video))->assertNotFound();
    }

    #[DataProvider('unsafePaths')]
    public function test_paths_outside_the_document_folder_are_rejected(?string $path): void
    {
        $course = $this->makeCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        // Berkas-berkas ini benar-benar ada: penolakan harus datang dari pemeriksaan path, bukan dari "tidak ada".
        Storage::disk('local')->put('task_submissions/x.pdf', '%PDF-1.4 jawaban siswa');
        Storage::disk('local')->put('lesson_tasks/y.pdf', '%PDF-1.4 tugas');
        Storage::disk('local')->put('x.pdf', '%PDF-1.4 akar');

        $lesson = $this->makeLesson($course, 'document', $path);

        $this->actingAs($student)->get(route('lesson.document', $lesson))->assertNotFound();
    }

    public static function unsafePaths(): array
    {
        return [
            'traversal ke .env' => ['../.env'],
            'folder jawaban siswa' => ['task_submissions/x.pdf'],
            'folder tugas' => ['lesson_tasks/y.pdf'],
            'tanpa folder' => ['x.pdf'],
            'traversal di dalam folder' => ['lesson_documents/../x.pdf'],
            'backslash' => ['lesson_documents\\..\\x.pdf'],
            'kosong' => [''],
            'null' => [null],
        ];
    }

    public function test_legacy_file_on_public_disk_is_still_served(): void
    {
        $course = $this->makeCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);
        Storage::disk('public')->put('lesson_documents/lama.pdf', '%PDF-1.4 lama');
        $lesson = $this->makeLesson($course, 'document', 'lesson_documents/lama.pdf');

        $response = $this->actingAs($student)->get(route('lesson.document', $lesson))->assertOk();

        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
    }

    public function test_pdf_supports_range_requests_for_progressive_loading(): void
    {
        $course = $this->makeCourse();
        $lesson = $this->documentLesson($course);
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        // Viewer (Paket C4) memuat lewat url, sehingga PDF.js meminta potongan berkas dengan header Range.
        $response = $this->actingAs($student)
            ->get(route('lesson.document', $lesson), ['Range' => 'bytes=0-4'])
            ->assertStatus(206);

        $this->assertSame('bytes 0-4/'.strlen('%PDF-1.4 contoh'), $response->headers->get('Content-Range'));
        $this->assertSame('bytes', $response->headers->get('Accept-Ranges'));
        ob_start();
        $response->baseResponse->sendContent();
        $this->assertSame('%PDF-', ob_get_clean());
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
    }

    /** Ambil nilai `v` dari URL dokumen yang dicetak halaman kelas (atribut data-src viewer PDF). */
    private function versionOnClassroomPage(Lesson $lesson, $student): string
    {
        $html = $this->actingAs($student)
            ->get(route('classroom.show', ['course' => $lesson->module->course->slug, 'lesson' => $lesson->slug]))
            ->assertOk()
            ->getContent();

        $base = preg_quote(route('lesson.document', $lesson), '#');
        $this->assertMatchesRegularExpression('#data-src="'.$base.'\?v=([0-9a-f]{10})"#', $html);
        preg_match('#data-src="'.$base.'\?v=([0-9a-f]{10})"#', $html, $m);

        return $m[1];
    }

    public function test_classroom_page_prints_a_short_hex_version_in_the_document_url(): void
    {
        $course = $this->makeCourse();
        $lesson = $this->documentLesson($course);
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        $v = $this->versionOnClassroomPage($lesson, $student);

        $this->assertSame(substr(md5('lesson_documents/materi.pdf'), 0, 10), $v);
    }

    public function test_version_changes_when_the_document_is_replaced(): void
    {
        $course = $this->makeCourse();
        $lesson = $this->documentLesson($course);
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        $before = $this->versionOnClassroomPage($lesson, $student);
        $this->assertSame($before, $this->versionOnClassroomPage($lesson->fresh(), $student), 'Tanpa penggantian berkas, versi harus stabil');

        // store() selalu memberi nama acak baru saat instruktur mengganti berkas.
        Storage::disk('local')->put('lesson_documents/pengganti-acak.pdf', '%PDF-1.4 baru');
        $lesson->update(['content' => 'lesson_documents/pengganti-acak.pdf']);

        $this->assertNotSame($before, $this->versionOnClassroomPage($lesson->fresh(), $student));
    }

    public function test_endpoint_ignores_the_version_query_string(): void
    {
        $course = $this->makeCourse();
        $lesson = $this->documentLesson($course);
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        $response = $this->actingAs($student)
            ->get(route('lesson.document', ['lesson' => $lesson, 'v' => 'a1b2c3d4e5']))
            ->assertOk();

        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
    }

    public function test_missing_file_is_404(): void
    {
        $course = $this->makeCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);
        $lesson = $this->makeLesson($course, 'document', 'lesson_documents/hilang.pdf');

        $this->actingAs($student)->get(route('lesson.document', $lesson))->assertNotFound();
    }
}
