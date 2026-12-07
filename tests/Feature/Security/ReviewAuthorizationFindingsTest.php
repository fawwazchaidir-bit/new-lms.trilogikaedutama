<?php

namespace Tests\Feature\Security;

use App\Livewire\Admin\CourseCurriculum;
use App\Livewire\Admin\CourseEdit;
use App\Livewire\Admin\CourseManager;
use App\Livewire\Admin\HelpCenter\ArticleManager;
use App\Livewire\Admin\HelpCenter\CategoryManager;
use App\Livewire\Admin\LessonSubmissionManager;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LessonTaskSubmission;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Tindak lanjut B (review adversarial PR #2): kepemilikan kursus pada komponen instruktur,
 * aturan admin-only untuk status/harga, dan route Help Center.
 */
class ReviewAuthorizationFindingsTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    /** @return array{0: \App\Models\User, 1: \App\Models\Course, 2: CourseModule, 3: Lesson} */
    private function courseWithLesson(string $type = 'text', array $lessonAttributes = []): array
    {
        $instructor = $this->makeUser('instructor');
        $course = $this->makeCourse($instructor);
        $module = CourseModule::factory()->create(['course_id' => $course->id]);
        $lesson = Lesson::factory()->create(array_merge([
            'module_id' => $module->id, 'type' => $type, 'content' => 'Isi materi yang cukup panjang.', 'order' => 1,
        ], $lessonAttributes));

        return [$instructor, $course, $module, $lesson];
    }

    private function submission(Lesson $lesson, string $name): LessonTaskSubmission
    {
        $student = \App\Models\User::factory()->create(['name' => $name, 'email' => strtolower($name).'@contoh.test']);

        return LessonTaskSubmission::create([
            'user_id' => $student->id, 'lesson_id' => $lesson->id, 'file_path' => 'lesson_task_submissions/'.$name.'.pdf',
            'file_name' => $name.'.pdf', 'file_type' => 'application/pdf', 'file_size' => 100, 'status' => 'pending',
        ]);
    }

    // ------------------------------------------------------------------ LessonSubmissionManager

    public function test_submission_manager_never_shows_or_grades_other_courses_submissions(): void
    {
        Storage::fake('local');
        [$instA, $courseA, , $lessonA] = $this->courseWithLesson('task', ['content' => 'lesson_tasks/a.pdf']);
        [, $courseB, , $lessonB] = $this->courseWithLesson('task', ['content' => 'lesson_tasks/b.pdf']);
        $subA = $this->submission($lessonA, 'PesertaA');
        $subB = $this->submission($lessonB, 'PesertaB');
        Storage::disk('local')->put($subB->file_path, 'rahasia-b');

        // Mount dengan selectedLessonId milik kursus lain lewat URL: diabaikan.
        Livewire::actingAs($instA)->withQueryParams(['selectedLessonId' => $lessonB->id])
            ->test(LessonSubmissionManager::class, ['course' => $courseA])
            ->assertSet('selectedLessonId', $lessonA->id)
            ->assertSee('PesertaA')
            ->assertDontSee('PesertaB');

        $component = Livewire::actingAs($instA)->test(LessonSubmissionManager::class, ['course' => $courseA]);

        // Mengganti pilihan lesson ke kursus lain dari browser: tidak menampilkan apa pun milik B.
        $component->set('selectedLessonId', $lessonB->id)->assertDontSee('PesertaB')->assertDontSee('pesertab@contoh.test');

        // Unduh berkas dan buka modal nilai milik kursus lain.
        $component->call('downloadFile', $subB->id)->assertNoFileDownloaded();
        $component->call('openGradingModal', $subB->id)->assertSet('gradingSubmissionId', null);

        // Properti ID penilaian terkunci dari browser.
        $this->expectException(CannotUpdateLockedPropertyException::class);
        $component->set('gradingSubmissionId', $subB->id);
    }

    public function test_submission_manager_owner_can_download_and_grade_own_submissions(): void
    {
        Storage::fake('local');
        [$instA, $courseA, , $lessonA] = $this->courseWithLesson('task', ['content' => 'lesson_tasks/a.pdf']);
        $subA = $this->submission($lessonA, 'PesertaA');
        Storage::disk('local')->put($subA->file_path, 'isi-a');

        Livewire::actingAs($instA)->test(LessonSubmissionManager::class, ['course' => $courseA])
            ->call('downloadFile', $subA->id)->assertFileDownloaded('PesertaA.pdf')
            ->call('openGradingModal', $subA->id)->assertSet('gradingSubmissionId', $subA->id)
            ->set('gradingScore', 88)->call('saveGrading')->assertHasNoErrors();

        $this->assertSame('graded', $subA->fresh()->status);
        $this->assertEquals(88, $subA->fresh()->score);
    }

    public function test_submission_manager_rejects_non_owner_instructor_and_allows_admin(): void
    {
        [, $courseA] = $this->courseWithLesson('task', ['content' => 'lesson_tasks/a.pdf']);
        $other = $this->makeUser('instructor');
        $admin = $this->makeUser('admin');

        Livewire::actingAs($other)->test(LessonSubmissionManager::class, ['course' => $courseA])->assertForbidden();
        Livewire::actingAs($admin)->test(LessonSubmissionManager::class, ['course' => $courseA])->assertOk();
    }

    // ------------------------------------------------------------------ CourseCurriculum

    public function test_curriculum_cannot_touch_other_courses_modules_or_lessons(): void
    {
        [$instA, $courseA, $moduleA] = $this->courseWithLesson();
        [, , $moduleB, $lessonB] = $this->courseWithLesson('quiz', ['content' => null, 'order' => 5]);

        $component = Livewire::actingAs($instA)->test(CourseCurriculum::class, ['course' => $courseA]);

        $component->call('deleteLesson', $lessonB->id);
        $this->assertNotNull(Lesson::find($lessonB->id), 'lesson kursus lain tidak boleh terhapus');

        $component->call('deleteModule', $moduleB->id);
        $this->assertNotNull(CourseModule::find($moduleB->id));

        $component->call('updateLessonOrder', [$lessonB->id]);
        $this->assertSame(5, $lessonB->fresh()->order, 'urutan lesson kursus lain tidak boleh berubah');

        // ID kursus lain tidak lolos sebagai modul aktif/lesson yang diedit.
        $this->assertSame(404, $this->statusOf(fn () => $component->call('openLessonModal', $moduleA->id, $lessonB->id)));
        $this->assertSame(404, $this->statusOf(fn () => $component->call('openLessonModal', $moduleB->id)));
        $this->assertSame(404, $this->statusOf(fn () => $component->call('openModuleModal', $moduleB->id)));
    }

    public function test_curriculum_id_properties_are_locked_against_browser_tampering(): void
    {
        [$instA, $courseA] = $this->courseWithLesson();
        [, , $moduleB, $lessonB] = $this->courseWithLesson();
        $component = Livewire::actingAs($instA)->test(CourseCurriculum::class, ['course' => $courseA]);

        foreach (['lessonId' => $lessonB->id, 'moduleId' => $moduleB->id, 'activeModuleId' => $moduleB->id] as $property => $value) {
            try {
                $component->set($property, $value);
                $this->fail("{$property} seharusnya terkunci");
            } catch (CannotUpdateLockedPropertyException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_curriculum_owner_can_still_edit_and_delete_own_lessons(): void
    {
        [$instA, $courseA, $moduleA, $lessonA] = $this->courseWithLesson();

        Livewire::actingAs($instA)->test(CourseCurriculum::class, ['course' => $courseA])
            ->call('openLessonModal', $moduleA->id, $lessonA->id)
            ->assertSet('lessonId', $lessonA->id)
            ->set('lessonTitle', 'Judul Diubah Pemilik')
            ->call('saveLesson')->assertHasNoErrors()
            ->call('deleteLesson', $lessonA->id);

        $this->assertNull(Lesson::find($lessonA->id));
    }

    private function statusOf(\Closure $call): int
    {
        try {
            $call();

            return 200;
        } catch (ModelNotFoundException) {
            return 404;
        }
    }

    // ------------------------------------------------------------------ CourseEdit / CourseManager: status dan harga

    public function test_instructor_cannot_publish_or_reprice_through_course_edit(): void
    {
        $instructor = $this->makeUser('instructor');
        $draft = $this->makeCourse($instructor, ['status' => 'draft', 'price' => 100000]);
        $published = $this->makeCourse($instructor, ['status' => 'published', 'price' => 500000]);

        // Draf: status tidak bisa diubah, harga (usulan) boleh.
        Livewire::actingAs($instructor)->test(CourseEdit::class, ['course' => $draft])
            ->set('status', 'published')->set('price', 90000)->call('update')->assertHasNoErrors();
        $this->assertSame('draft', $draft->fresh()->status);
        $this->assertEquals(90000, $draft->fresh()->price);

        // Terbit: harga dan status tidak berubah, bagian lain tetap tersimpan.
        Livewire::actingAs($instructor)->test(CourseEdit::class, ['course' => $published])
            ->set('status', 'draft')->set('price', 0)->set('description', 'Deskripsi baru yang cukup panjang.')->call('update')->assertHasNoErrors();
        $fresh = $published->fresh();
        $this->assertSame('published', $fresh->status);
        $this->assertEquals(500000, $fresh->price);
        $this->assertSame('Deskripsi baru yang cukup panjang.', $fresh->description);
    }

    public function test_admin_can_publish_and_reprice_through_course_edit(): void
    {
        $admin = $this->makeUser('admin');
        $course = $this->makeCourse(null, ['status' => 'draft', 'price' => 100000]);

        Livewire::actingAs($admin)->test(CourseEdit::class, ['course' => $course])
            ->set('status', 'published')->set('price', 250000)->call('update')->assertHasNoErrors();

        $this->assertSame('published', $course->fresh()->status);
        $this->assertEquals(250000, $course->fresh()->price);
    }

    public function test_instructor_cannot_reprice_a_published_course_through_course_manager(): void
    {
        $instructor = $this->makeUser('instructor');
        $course = $this->makeCourse($instructor, ['status' => 'published', 'price' => 500000]);

        $component = Livewire::actingAs($instructor)->test(CourseManager::class)->call('edit', $course->id);
        $component->set('price', 0)->call('store')->assertHasNoErrors();

        $this->assertEquals(500000, $course->fresh()->price);
        $this->assertSame('published', $course->fresh()->status);
    }

    // ------------------------------------------------------------------ Help Center

    public function test_help_center_admin_pages_are_admin_only(): void
    {
        $instructor = $this->makeUser('instructor');
        $admin = $this->makeUser('admin');

        foreach (['admin.help.articles', 'admin.help.categories'] as $route) {
            $this->actingAs($instructor)->get(route($route))->assertForbidden();
            $this->actingAs($admin)->get(route($route))->assertOk();
        }

        foreach ([ArticleManager::class, CategoryManager::class] as $component) {
            Livewire::actingAs($instructor)->test($component)->assertForbidden();
            Livewire::actingAs($admin)->test($component)->assertOk();
        }
    }
}
