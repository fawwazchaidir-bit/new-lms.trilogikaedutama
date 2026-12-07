<?php

namespace Tests\Feature;

use App\Livewire\Admin\CourseCurriculum;
use App\Models\CourseModule;
use App\Models\Lesson;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket C2b: `content` lesson bertipe berkas tidak boleh berasal dari properti Livewire publik.
 */
class CourseCurriculumFileTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
    }

    private function curriculum($admin, $course)
    {
        return Livewire::actingAs($admin)->test(CourseCurriculum::class, ['course' => $course]);
    }

    private function lesson(CourseModule $module, string $type, string $content, array $extra = []): Lesson
    {
        return Lesson::factory()->create(array_merge([
            'module_id' => $module->id,
            'type' => $type,
            'content' => $content,
            'title' => 'Judul Lama',
            'slug' => 'lesson-'.uniqid(),
        ], $extra));
    }

    public function test_tampered_content_is_ignored_when_editing_file_lessons_without_upload(): void
    {
        $admin = $this->makeUser('admin');
        $course = $this->makeCourse();
        $module = CourseModule::factory()->create(['course_id' => $course->id]);

        $cases = [
            ['document', 'lesson_documents/asli.pdf', 'url', 'document'],
            ['task', 'lesson_tasks/asli.pdf', 'url', 'task'],
            ['video', 'lesson_videos/asli.mp4', 'upload', 'video'],
        ];

        foreach ($cases as [$type, $path, $source]) {
            $lesson = $this->lesson($module, $type, $path);

            foreach (['task_submissions/rahasia.pdf', '../../.env', 'lesson_documents/lain.pdf', ''] as $tampered) {
                $this->curriculum($admin, $course)
                    ->call('openLessonModal', $module->id, $lesson->id)
                    ->set('lessonTitle', 'Judul Baru')
                    ->set('lessonContent', $tampered)
                    ->call('saveLesson')
                    ->assertHasNoErrors();

                $lesson->refresh();
                $this->assertSame($path, $lesson->content, "{$type}: path berubah menjadi '{$tampered}'");
                $this->assertSame('Judul Baru', $lesson->title, "{$type}: judul tetap harus tersimpan");
                $lesson->update(['title' => 'Judul Lama']);
            }
        }
    }

    public function test_changing_type_to_a_file_type_requires_a_new_file(): void
    {
        $admin = $this->makeUser('admin');
        $course = $this->makeCourse();
        $module = CourseModule::factory()->create(['course_id' => $course->id]);
        $text = $this->lesson($module, 'text', '<p>Materi teks yang cukup panjang.</p>');

        foreach (['document', 'task'] as $newType) {
            $this->curriculum($admin, $course)
                ->call('openLessonModal', $module->id, $text->id)
                ->set('lessonType', $newType)
                ->call('saveLesson')
                ->assertHasErrors(['lessonFile']);

            $text->refresh();
            $this->assertSame('text', $text->type);
            $this->assertSame('<p>Materi teks yang cukup panjang.</p>', $text->content);
        }
    }

    public function test_switching_video_from_link_to_upload_requires_a_new_file(): void
    {
        $admin = $this->makeUser('admin');
        $course = $this->makeCourse();
        $module = CourseModule::factory()->create(['course_id' => $course->id]);
        $video = $this->lesson($module, 'video', 'https://www.youtube.com/watch?v=AAAAAAAAAAA');

        $this->curriculum($admin, $course)
            ->call('openLessonModal', $module->id, $video->id)
            ->set('lessonVideoSource', 'upload')
            ->call('saveLesson')
            ->assertHasErrors(['lessonFile']);

        $this->assertSame('https://www.youtube.com/watch?v=AAAAAAAAAAA', $video->fresh()->content);
    }

    public function test_new_upload_replaces_the_stored_file(): void
    {
        $admin = $this->makeUser('admin');
        $course = $this->makeCourse();
        $module = CourseModule::factory()->create(['course_id' => $course->id]);
        Storage::disk('local')->put('lesson_documents/lama.pdf', '%PDF-1.4 lama');
        $lesson = $this->lesson($module, 'document', 'lesson_documents/lama.pdf');

        $this->curriculum($admin, $course)
            ->call('openLessonModal', $module->id, $lesson->id)
            ->set('lessonFile', UploadedFile::fake()->create('baru.pdf', 50, 'application/pdf'))
            ->call('saveLesson')
            ->assertHasNoErrors();

        $lesson->refresh();
        $this->assertStringStartsWith('lesson_documents/', $lesson->content);
        $this->assertNotSame('lesson_documents/lama.pdf', $lesson->content);
        Storage::disk('local')->assertExists($lesson->content);
        Storage::disk('local')->assertMissing('lesson_documents/lama.pdf');
    }

    public function test_new_file_lesson_without_upload_is_rejected(): void
    {
        $admin = $this->makeUser('admin');
        $course = $this->makeCourse();
        $module = CourseModule::factory()->create(['course_id' => $course->id]);

        $this->curriculum($admin, $course)
            ->call('openLessonModal', $module->id)
            ->set('lessonTitle', 'Dokumen Baru')
            ->set('lessonType', 'document')
            ->set('lessonContent', 'lesson_documents/dipalsukan.pdf')
            ->call('saveLesson')
            ->assertHasErrors(['lessonFile']);

        $this->assertSame(0, Lesson::count());
    }

    public function test_lesson_and_module_ids_from_another_course_are_not_accepted(): void
    {
        $admin = $this->makeUser('admin');
        $course = $this->makeCourse();
        $ownModule = CourseModule::factory()->create(['course_id' => $course->id]);
        $foreignModule = CourseModule::factory()->create(['course_id' => $this->makeCourse()->id]);
        $foreignLesson = $this->lesson($foreignModule, 'text', '<p>Isi lesson milik kursus lain.</p>');

        // lessonId milik kursus lain: properti terkunci, tidak bisa diubah dari browser sama sekali.
        $component = $this->curriculum($admin, $course)->call('openLessonModal', $ownModule->id);
        try {
            $component->set('lessonId', $foreignLesson->id);
            $this->fail('lessonId seharusnya terkunci dari browser');
        } catch (\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException) {
            $this->assertTrue(true);
        }

        $foreignLesson->refresh();
        $this->assertSame('Judul Lama', $foreignLesson->title);
        $this->assertSame('<p>Isi lesson milik kursus lain.</p>', $foreignLesson->content);

        // Modul milik kursus lain tidak bisa dipilih sebagai modul aktif lewat openLessonModal.
        $before = Lesson::count();
        try {
            $this->curriculum($admin, $course)->call('openLessonModal', $foreignModule->id);
            $this->fail('modul kursus lain seharusnya ditolak');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            $this->assertTrue(true);
        }

        $this->assertSame($before, Lesson::count());
    }

    public function test_document_form_shows_compression_hint_and_indonesian_validation_messages(): void
    {
        $admin = $this->makeUser('admin');
        $course = $this->makeCourse();
        $module = CourseModule::factory()->create(['course_id' => $course->id]);

        $form = $this->curriculum($admin, $course)
            ->call('openLessonModal', $module->id)
            ->set('lessonTitle', 'Modul PDF')
            ->set('lessonType', 'document')
            ->assertSee('Kompres dulu sesuai SOP Kompres PDF Materi')
            ->assertSee('dipecah per bab');

        // Lebih dari 10 MB tetapi di bawah batas unggah sementara Livewire (12 MB)
        $form->set('lessonFile', UploadedFile::fake()->create('besar.pdf', 11000, 'application/pdf'))
            ->call('saveLesson')
            ->assertHasErrors(['lessonFile' => 'max'])
            ->assertSee('Ukuran PDF maksimal 10 MB')
            ->assertDontSee('kilobytes');

        $form->set('lessonFile', UploadedFile::fake()->create('bukan.docx', 10, 'application/msword'))
            ->call('saveLesson')
            ->assertHasErrors(['lessonFile' => 'mimetypes'])
            ->assertSee('Berkas harus berformat PDF.');

        $form->set('lessonFile', null)
            ->call('saveLesson')
            ->assertHasErrors(['lessonFile' => 'required'])
            ->assertSee('Pilih berkas yang akan diunggah.');

        $this->assertSame(0, Lesson::count());
    }

    public function test_instructor_of_the_course_can_still_save_lessons(): void
    {
        $instructor = $this->makeUser('instructor');
        $course = $this->makeCourse($instructor);
        $module = CourseModule::factory()->create(['course_id' => $course->id]);

        $this->curriculum($instructor, $course)
            ->call('openLessonModal', $module->id)
            ->set('lessonTitle', 'Lesson Teks Baru')
            ->set('lessonType', 'text')
            ->set('lessonContent', '<p>Isi lesson teks yang cukup panjang.</p>')
            ->call('saveLesson')
            ->assertHasNoErrors();

        $this->assertSame(1, Lesson::where('module_id', $module->id)->where('title', 'Lesson Teks Baru')->count());
    }
}
