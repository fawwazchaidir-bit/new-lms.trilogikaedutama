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

    public function test_missing_file_is_404(): void
    {
        $course = $this->makeCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);
        $lesson = $this->makeLesson($course, 'document', 'lesson_documents/hilang.pdf');

        $this->actingAs($student)->get(route('lesson.document', $lesson))->assertNotFound();
    }
}
