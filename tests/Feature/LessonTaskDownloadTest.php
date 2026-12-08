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
 * Paket C2b (butir 3): unduhan berkas tugas memakai pola yang sama dengan endpoint PDF.
 */
class LessonTaskDownloadTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
    }

    private function makeLesson(Course $course, string $type, ?string $content): Lesson
    {
        $module = CourseModule::factory()->create(['course_id' => $course->id]);

        return Lesson::factory()->create([
            'module_id' => $module->id,
            'type' => $type,
            'content' => $content,
            'slug' => 'lesson-'.uniqid(),
        ]);
    }

    public function test_enrolled_student_downloads_task_file(): void
    {
        $course = $this->makeCourse();
        Storage::disk('local')->put('lesson_tasks/tugas.pdf', '%PDF-1.4 tugas');
        $lesson = $this->makeLesson($course, 'task', 'lesson_tasks/tugas.pdf');
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        $response = $this->actingAs($student)->get(route('lesson.task.download', $lesson))->assertOk();

        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
    }

    public function test_student_without_access_is_forbidden(): void
    {
        $course = $this->makeCourse();
        Storage::disk('local')->put('lesson_tasks/tugas.pdf', '%PDF-1.4 tugas');
        $lesson = $this->makeLesson($course, 'task', 'lesson_tasks/tugas.pdf');

        $this->actingAs($this->makeUser('student'))->get(route('lesson.task.download', $lesson))->assertForbidden();
    }

    public function test_only_task_lessons_are_served(): void
    {
        $course = $this->makeCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);
        Storage::disk('local')->put('lesson_tasks/tugas.pdf', '%PDF-1.4 tugas');

        foreach (['document', 'video', 'text'] as $type) {
            $lesson = $this->makeLesson($course, $type, 'lesson_tasks/tugas.pdf');
            $this->actingAs($student)->get(route('lesson.task.download', $lesson))->assertNotFound();
        }
    }

    #[DataProvider('unsafePaths')]
    public function test_paths_outside_the_task_folder_are_rejected(?string $path): void
    {
        $course = $this->makeCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);
        Storage::disk('local')->put('task_submissions/x.pdf', '%PDF-1.4 jawaban siswa');
        Storage::disk('local')->put('lesson_documents/materi.pdf', '%PDF-1.4 materi');

        $lesson = $this->makeLesson($course, 'task', $path);

        $this->actingAs($student)->get(route('lesson.task.download', $lesson))->assertNotFound();
    }

    public static function unsafePaths(): array
    {
        return [
            'traversal ke .env' => ['../.env'],
            'folder jawaban siswa' => ['task_submissions/x.pdf'],
            'folder materi' => ['lesson_documents/materi.pdf'],
            'traversal di dalam folder' => ['lesson_tasks/../task_submissions/x.pdf'],
            'backslash' => ['lesson_tasks\\..\\x.pdf'],
            'kosong' => [''],
            'null' => [null],
        ];
    }
}
