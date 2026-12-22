<?php

namespace Tests\Feature\Security;

use App\Livewire\Admin\BundleManager;
use App\Livewire\Admin\ManualEnrollment;
use App\Livewire\Admin\PromoCodeManager;
use App\Livewire\Admin\QuestionManager;
use App\Livewire\Admin\SubmissionManager;
use App\Livewire\Admin\TransactionManager;
use App\Livewire\Admin\UserManager;
use App\Models\Question;
use App\Models\QuestionOption;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Paket B1 (H1): instruktur tidak boleh menyentuh transaksi/promo, dan hanya boleh mengelola
 * soal kuis serta tugas akhir milik kursusnya sendiri. Pengecekan harus ada di dalam komponen
 * karena request lanjutan Livewire tidak melewati middleware route.
 */
class InstructorAuthorizationTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    // ------------------------------------------------------------------ Route admin-only

    public function test_instructor_cannot_open_transactions_or_promo_code_pages(): void
    {
        $instructor = $this->makeUser('instructor');

        $this->actingAs($instructor)->get(route('admin.transactions.index'))->assertForbidden();
        $this->actingAs($instructor)->get(route('admin.promo-codes.index'))->assertForbidden();
    }

    public function test_admin_can_open_transactions_and_promo_code_pages(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->get(route('admin.transactions.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.promo-codes.index'))->assertOk();
    }

    // ------------------------------------------------------------------ Trait RequiresAdmin

    public function test_admin_only_components_reject_instructor_even_without_route(): void
    {
        $instructor = $this->makeUser('instructor');

        foreach ([TransactionManager::class, PromoCodeManager::class, UserManager::class, ManualEnrollment::class, BundleManager::class] as $component) {
            Livewire::actingAs($instructor)->test($component)->assertForbidden();
        }
    }

    public function test_admin_only_components_render_for_admin(): void
    {
        $admin = $this->makeUser('admin');

        foreach ([TransactionManager::class, PromoCodeManager::class, UserManager::class, ManualEnrollment::class, BundleManager::class] as $component) {
            Livewire::actingAs($admin)->test($component)->assertOk();
        }
    }

    public function test_admin_only_component_is_rechecked_on_follow_up_request(): void
    {
        $admin = $this->makeUser('admin');

        $component = Livewire::actingAs($admin)->test(TransactionManager::class)->assertOk();

        // Hak admin dicabut di tengah sesi: request Livewire berikutnya harus ditolak.
        $admin->removeRole('admin');
        $admin->assignRole('instructor');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $component->set('search', 'apa saja')->assertForbidden();
    }

    // ------------------------------------------------------------------ QuestionManager

    private function lessonWithQuestion($instructor): array
    {
        $course = $this->makeCourse($instructor);
        $lesson = $this->makeQuizLesson($course, 2);

        return [$course, $lesson, $lesson->questions()->orderBy('order')->first()];
    }

    public function test_instructor_cannot_open_question_manager_of_another_instructor(): void
    {
        $a = $this->makeUser('instructor');
        $b = $this->makeUser('instructor');
        [, $lessonB] = $this->lessonWithQuestion($b);

        Livewire::actingAs($a)->test(QuestionManager::class, ['lesson' => $lessonB])->assertForbidden();
        $this->actingAs($a)->get(route('admin.lessons.questions', $lessonB))->assertForbidden();
    }

    public function test_instructor_cannot_delete_question_of_another_course_by_id(): void
    {
        $a = $this->makeUser('instructor');
        $b = $this->makeUser('instructor');
        [, $lessonA] = $this->lessonWithQuestion($a);
        [, , $questionB] = $this->lessonWithQuestion($b);

        Livewire::actingAs($a)
            ->test(QuestionManager::class, ['lesson' => $lessonA])
            ->call('deleteQuestion', $questionB->id);

        $this->assertDatabaseHas('questions', ['id' => $questionB->id]);
        $this->assertSame(2, $questionB->lesson->questions()->count());
    }

    public function test_instructor_cannot_load_question_of_another_course_into_edit_form(): void
    {
        $a = $this->makeUser('instructor');
        $b = $this->makeUser('instructor');
        [, $lessonA] = $this->lessonWithQuestion($a);
        [, , $questionB] = $this->lessonWithQuestion($b);

        $component = Livewire::actingAs($a)->test(QuestionManager::class, ['lesson' => $lessonA]);

        // Soal milik kursus lain tidak ditemukan lewat relasi lesson ini (404), form tidak terisi.
        try {
            $component->call('editQuestion', $questionB->id);
            $this->fail('Soal kursus lain seharusnya tidak ditemukan.');
        } catch (ModelNotFoundException $e) {
            $this->assertTrue(true);
        }

        $component->assertSet('showModal', false)->assertSet('questionText', '');
    }

    public function test_editing_question_id_and_lesson_are_locked_against_client_tampering(): void
    {
        $a = $this->makeUser('instructor');
        $b = $this->makeUser('instructor');
        [, $lessonA] = $this->lessonWithQuestion($a);
        [, , $questionB] = $this->lessonWithQuestion($b);

        $component = Livewire::actingAs($a)->test(QuestionManager::class, ['lesson' => $lessonA]);

        try {
            $component->set('editingQuestionId', $questionB->id);
            $this->fail('editingQuestionId harus terkunci.');
        } catch (CannotUpdateLockedPropertyException $e) {
            $this->assertTrue(true);
        }

        $this->assertDatabaseHas('questions', ['id' => $questionB->id, 'question_text' => $questionB->question_text]);
    }

    public function test_question_manager_is_rechecked_when_ownership_changes_mid_session(): void
    {
        $a = $this->makeUser('instructor');
        $b = $this->makeUser('instructor');
        [$courseA, $lessonA, $questionA] = $this->lessonWithQuestion($a);

        $component = Livewire::actingAs($a)->test(QuestionManager::class, ['lesson' => $lessonA])->assertOk();

        $courseA->update(['instructor_id' => $b->id]);

        $component->call('deleteQuestion', $questionA->id)->assertForbidden();
        $this->assertDatabaseHas('questions', ['id' => $questionA->id]);
    }

    public function test_instructor_can_still_edit_and_delete_own_questions(): void
    {
        $a = $this->makeUser('instructor');
        [, $lessonA, $questionA] = $this->lessonWithQuestion($a);

        Livewire::actingAs($a)
            ->test(QuestionManager::class, ['lesson' => $lessonA])
            ->call('editQuestion', $questionA->id)
            ->assertSet('showModal', true)
            ->assertSet('editingQuestionId', $questionA->id)
            ->set('questionText', 'Teks soal sudah diubah')
            ->set('options.3.text', 'Opsi tambahan')
            ->call('saveQuestion')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('questions', ['id' => $questionA->id, 'question_text' => 'Teks soal sudah diubah']);
        $this->assertSame(4, QuestionOption::where('question_id', $questionA->id)->count());

        Livewire::actingAs($a)
            ->test(QuestionManager::class, ['lesson' => $lessonA])
            ->call('deleteQuestion', $questionA->id);

        $this->assertDatabaseMissing('questions', ['id' => $questionA->id]);
    }

    public function test_admin_can_manage_questions_of_any_course(): void
    {
        $admin = $this->makeUser('admin');
        $b = $this->makeUser('instructor');
        [, $lessonB, $questionB] = $this->lessonWithQuestion($b);

        Livewire::actingAs($admin)
            ->test(QuestionManager::class, ['lesson' => $lessonB])
            ->assertOk()
            ->call('deleteQuestion', $questionB->id);

        $this->assertDatabaseMissing('questions', ['id' => $questionB->id]);
        $this->assertSame(1, Question::where('lesson_id', $lessonB->id)->count());
    }

    // ------------------------------------------------------------------ SubmissionManager

    public function test_instructor_cannot_open_submission_manager_of_another_course(): void
    {
        $a = $this->makeUser('instructor');
        $b = $this->makeUser('instructor');
        $courseB = $this->makeCourse($b);

        Livewire::actingAs($a)->test(SubmissionManager::class, ['course' => $courseB])->assertForbidden();
        $this->actingAs($a)->get(route('admin.courses.submissions', $courseB))->assertForbidden();
    }

    public function test_submission_manager_is_rechecked_when_ownership_changes_mid_session(): void
    {
        $a = $this->makeUser('instructor');
        $b = $this->makeUser('instructor');
        $courseA = $this->makeCourse($a);

        $component = Livewire::actingAs($a)->test(SubmissionManager::class, ['course' => $courseA])->assertOk();

        $courseA->update(['instructor_id' => $b->id]);

        $component->set('search', 'x')->assertForbidden();
    }

    public function test_instructor_and_admin_can_open_submission_manager_of_permitted_course(): void
    {
        $a = $this->makeUser('instructor');
        $admin = $this->makeUser('admin');
        $courseA = $this->makeCourse($a);

        Livewire::actingAs($a)->test(SubmissionManager::class, ['course' => $courseA])->assertOk();
        Livewire::actingAs($admin)->test(SubmissionManager::class, ['course' => $courseA])->assertOk();
        $this->actingAs($a)->get(route('admin.courses.submissions', $courseA))->assertOk();
    }
}
