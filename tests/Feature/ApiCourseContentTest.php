<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket C1: GET /api/v1/courses/{id} tidak boleh membocorkan `content` lesson
 * (URL YouTube Unlisted, path berkas, HTML materi).
 */
class ApiCourseContentTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const KEY = 'kunci-uji';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.lms.api_key' => self::KEY]);
    }

    private function getApi(string $uri)
    {
        return $this->getJson($uri, ['X-API-KEY' => self::KEY]);
    }

    private function courseWithLesson(string $type, string $content, string $status = 'published'): array
    {
        $course = $this->makeCourse(null, ['status' => $status]);
        $module = CourseModule::factory()->create(['course_id' => $course->id, 'title' => 'Modul Satu', 'order' => 1]);
        $lesson = Lesson::factory()->create([
            'module_id' => $module->id,
            'title' => 'Judul Lesson Publik',
            'slug' => 'judul-lesson-publik-'.$type,
            'type' => $type,
            'content' => $content,
            'duration' => 120,
            'order' => 1,
            'is_preview' => true,
        ]);

        return [$course, $module, $lesson];
    }

    public function test_show_does_not_leak_lesson_content_url(): void
    {
        [$course] = $this->courseWithLesson('video', 'https://www.youtube.com/watch?v=AAAAAAAAAAA');

        $response = $this->getApi("/api/v1/courses/{$course->id}")
            ->assertOk()
            ->assertJsonPath('data.modules.0.lessons.0.title', 'Judul Lesson Publik')
            ->assertJsonMissingPath('data.modules.0.lessons.0.content');

        $this->assertStringNotContainsString('AAAAAAAAAAA', $response->getContent());
        $this->assertStringNotContainsString('youtube', strtolower($response->getContent()));
    }

    public function test_show_does_not_leak_document_path_or_text_html(): void
    {
        [$docCourse] = $this->courseWithLesson('document', 'lesson_documents/rahasia-berbayar.pdf');
        $body = $this->getApi("/api/v1/courses/{$docCourse->id}")->assertOk()->getContent();
        $this->assertStringNotContainsString('rahasia-berbayar', $body);
        $this->assertStringNotContainsString('lesson_documents', $body);

        [$textCourse] = $this->courseWithLesson('text', '<p>ISI-MATERI-BERBAYAR</p>');
        $body = $this->getApi("/api/v1/courses/{$textCourse->id}")->assertOk()->getContent();
        $this->assertStringNotContainsString('ISI-MATERI-BERBAYAR', $body);
    }

    public function test_show_keeps_the_structure_the_main_site_needs(): void
    {
        [$course, $module, $lesson] = $this->courseWithLesson('video', 'https://youtu.be/AAAAAAAAAAA');

        $this->getApi("/api/v1/courses/{$course->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $course->id)
            ->assertJsonPath('data.modules.0.id', $module->id)
            ->assertJsonPath('data.modules.0.title', 'Modul Satu')
            ->assertJsonPath('data.modules.0.lessons.0.id', $lesson->id)
            ->assertJsonPath('data.modules.0.lessons.0.slug', 'judul-lesson-publik-video')
            ->assertJsonPath('data.modules.0.lessons.0.type', 'video')
            ->assertJsonPath('data.modules.0.lessons.0.duration', 120)
            ->assertJsonPath('data.modules.0.lessons.0.is_preview', true)
            ->assertJsonPath('data.modules.0.lessons.0.order', 1);
    }

    public function test_unpublished_course_is_not_found(): void
    {
        [$course] = $this->courseWithLesson('video', 'https://youtu.be/AAAAAAAAAAA', 'draft');

        $this->getApi("/api/v1/courses/{$course->id}")->assertNotFound();
    }

    public function test_index_does_not_expose_lessons_or_content(): void
    {
        [$course] = $this->courseWithLesson('video', 'https://youtu.be/AAAAAAAAAAA');

        $response = $this->getApi('/api/v1/courses')->assertOk();

        $this->assertStringNotContainsString('AAAAAAAAAAA', $response->getContent());
        $this->assertStringNotContainsString('"content"', $response->getContent());
    }
}
