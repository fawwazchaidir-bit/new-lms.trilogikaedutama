<?php

namespace Tests\Feature\Security;

use App\Livewire\Admin\PostTestManager;
use App\Livewire\Admin\PreTestManager;
use App\Models\PostTestAnswer;
use App\Models\PostTestAttempt;
use App\Models\PostTestAttemptQuestion;
use App\Models\PostTestQuestion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Soal yang sudah tercatat pada percobaan peserta yang selesai adalah bukti asesmen: tidak boleh dihapus.
 */
class QuestionDeletionGuardTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private function finishedAttemptWithSnapshot($test, $user, ?bool $completed = true): PostTestAttempt
    {
        $attempt = PostTestAttempt::create([
            'user_id' => $user->id, 'post_test_id' => $test->id, 'score' => 50, 'passed' => false,
            'started_at' => now(), 'completed_at' => $completed ? now() : null,
        ]);
        foreach ($test->questions()->get() as $i => $q) {
            PostTestAttemptQuestion::create(['attempt_id' => $attempt->id, 'question_id' => $q->id, 'display_order' => $i + 1]);
        }

        return $attempt;
    }

    public function test_question_used_in_completed_attempt_cannot_be_deleted(): void
    {
        $course = $this->makeCourse();
        $test = $this->makeTest($course, 'post_test', 3);
        $this->finishedAttemptWithSnapshot($test, $this->makeUser('student'));
        $extra = PostTestQuestion::create(['post_test_id' => $test->id, 'question_text' => 'Baru', 'order' => 9, 'point' => 1]);
        $used = $test->questions()->first();
        $admin = $this->makeUser('admin');

        $c = Livewire::actingAs($admin)->test(PostTestManager::class, ['course' => $course]);

        $c->call('deleteQuestion', $used->id);
        $this->assertNotNull(PostTestQuestion::find($used->id), 'Soal yang sudah dikerjakan harus tetap ada');
        $this->assertSame(1, PostTestAttemptQuestion::where('question_id', $used->id)->count(), 'Snapshot utuh');

        $c->call('deleteQuestion', $extra->id);
        $this->assertNull(PostTestQuestion::find($extra->id), 'Soal yang belum pernah dipakai boleh dihapus');
    }

    public function test_in_progress_attempt_does_not_lock_question(): void
    {
        $course = $this->makeCourse();
        $test = $this->makeTest($course, 'post_test', 2);
        $this->finishedAttemptWithSnapshot($test, $this->makeUser('student'), completed: false);
        $question = $test->questions()->first();

        Livewire::actingAs($this->makeUser('admin'))->test(PostTestManager::class, ['course' => $course])
            ->call('deleteQuestion', $question->id);

        $this->assertNull(PostTestQuestion::find($question->id));
    }

    public function test_legacy_attempt_with_answers_but_no_snapshot_also_locks(): void
    {
        $course = $this->makeCourse();
        $test = $this->makeTest($course, 'post_test', 2);
        $student = $this->makeUser('student');
        $attempt = PostTestAttempt::create(['user_id' => $student->id, 'post_test_id' => $test->id, 'score' => 100, 'passed' => true, 'started_at' => now(), 'completed_at' => now()]);
        $question = $test->questions()->first();
        PostTestAnswer::create(['attempt_id' => $attempt->id, 'question_id' => $question->id, 'selected_option_id' => $this->correctOptionId($question), 'is_correct' => true]);

        Livewire::actingAs($this->makeUser('admin'))->test(PostTestManager::class, ['course' => $course])
            ->call('deleteQuestion', $question->id);

        $this->assertNotNull(PostTestQuestion::find($question->id));
        $this->assertSame(1, PostTestAnswer::where('attempt_id', $attempt->id)->count());
    }

    public function test_manager_marks_locked_questions_and_hides_delete_button(): void
    {
        $course = $this->makeCourse();
        $test = $this->makeTest($course, 'post_test', 2);
        $this->finishedAttemptWithSnapshot($test, $this->makeUser('student'));

        Livewire::actingAs($this->makeUser('admin'))->test(PostTestManager::class, ['course' => $course])
            ->assertSee('Terkunci');
    }

    public function test_pre_test_manager_has_same_guard_and_is_scoped_to_its_own_test(): void
    {
        $course = $this->makeCourse();
        $pre = $this->makeTest($course, 'pre_test', 2);
        $this->finishedAttemptWithSnapshot($pre, $this->makeUser('student'));
        $used = $pre->questions()->first();

        $otherCourse = $this->makeCourse();
        $otherTest = $this->makeTest($otherCourse, 'post_test', 2);
        $victim = $otherTest->questions()->first();

        $admin = $this->makeUser('admin');
        $c = Livewire::actingAs($admin)->test(PreTestManager::class, ['course' => $course]);

        $c->call('deleteQuestion', $used->id);
        $this->assertNotNull(PostTestQuestion::find($used->id));

        $c->call('deleteQuestion', $victim->id);
        $this->assertNotNull(PostTestQuestion::find($victim->id), 'Soal milik tes lain tidak boleh terhapus');

        // edit lewat editingQuestionId milik tes lain tidak boleh memindahkan/menimpa soal itu
        $c->set('editingQuestionId', $victim->id)->set('questionText', 'DITIMPA')
            ->set('options', [['id' => null, 'text' => 'A'], ['id' => null, 'text' => 'B']])
            ->call('saveQuestion');
        $this->assertNotSame('DITIMPA', $victim->fresh()->question_text);
        $this->assertSame($otherTest->id, (int) $victim->fresh()->post_test_id);

        Livewire::actingAs($this->makeUser('instructor'))->test(PreTestManager::class, ['course' => $course])->assertForbidden();
    }

    public function test_deleting_whole_post_test_data_path_is_unchanged_for_unused_questions(): void
    {
        $course = $this->makeCourse();
        $test = $this->makeTest($course, 'post_test', 3);
        $ids = $test->questions()->pluck('id')->all();

        $this->assertSame([], PostTestQuestion::usedInCompletedAttempts($ids));
        $this->assertSame([], PostTestQuestion::usedInCompletedAttempts([]));
    }

    // ------------------------------------------------------------------ Kunci opsi soal yang sudah dikerjakan

    private function answeredQuestion(string $type = 'post_test'): array
    {
        $course = $this->makeCourse();
        $test = $this->makeTest($course, $type, 2);
        $student = $this->makeUser('student');
        $attempt = $this->finishedAttemptWithSnapshot($test, $student);
        $question = $test->questions()->first();
        $option = $question->options()->where('is_correct', true)->first();
        PostTestAnswer::create(['attempt_id' => $attempt->id, 'question_id' => $question->id, 'selected_option_id' => $option->id, 'is_correct' => true]);

        return [$course, $test, $question, $option, $attempt];
    }

    public function test_options_of_answered_question_cannot_be_changed_but_text_can(): void
    {
        [$course, , $question, $option, $attempt] = $this->answeredQuestion();
        $originalOptionIds = $question->options()->pluck('id')->all();

        Livewire::actingAs($this->makeUser('admin'))->test(PostTestManager::class, ['course' => $course])
            ->call('openQuestionModal', $question->id)
            ->assertSet('optionsLocked', true)
            ->set('questionText', 'Teks diperbaiki')
            ->set('questionPoint', 9) // upaya mengubah poin
            ->set('options', [['id' => null, 'text' => 'X'], ['id' => null, 'text' => 'Y']]) // upaya mengganti opsi
            ->set('correctOptionIndex', 1)
            ->call('saveQuestion')
            ->assertHasNoErrors();

        $this->assertSame('Teks diperbaiki', $question->fresh()->question_text);
        $this->assertSame(1, (int) $question->fresh()->point, 'Poin soal yang sudah dikerjakan dikunci');
        $this->assertSame($originalOptionIds, $question->options()->pluck('id')->all(), 'Opsi tidak boleh dibuat ulang');
        $this->assertSame('Opsi 0', $option->fresh()->option_text);
        $this->assertTrue((bool) $option->fresh()->is_correct);

        // riwayat jawaban tetap tersambung ke opsi yang dipilih
        $answer = PostTestAnswer::where('attempt_id', $attempt->id)->where('question_id', $question->id)->first();
        $this->assertSame($option->id, (int) $answer->selected_option_id);
    }

    public function test_locked_flag_cannot_be_forged_by_client_and_is_rechecked_on_save(): void
    {
        [$course, , $question] = $this->answeredQuestion();
        $originalOptionIds = $question->options()->pluck('id')->all();

        // Klien tidak membuka modal edit lewat openQuestionModal sehingga optionsLocked=false; server tetap menghitung ulang
        $c = Livewire::actingAs($this->makeUser('admin'))->test(PostTestManager::class, ['course' => $course])
            ->set('editingQuestionId', $question->id)
            ->set('questionText', 'Edit paksa')
            ->set('options', [['id' => null, 'text' => 'X'], ['id' => null, 'text' => 'Y']])
            ->call('saveQuestion');

        $this->assertSame($originalOptionIds, $question->options()->pluck('id')->all());

        $this->expectException(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);
        $c->set('optionsLocked', false);
    }

    public function test_unanswered_question_options_can_still_be_edited(): void
    {
        $course = $this->makeCourse();
        $test = $this->makeTest($course, 'post_test', 2);
        $question = $test->questions()->first();

        Livewire::actingAs($this->makeUser('admin'))->test(PostTestManager::class, ['course' => $course])
            ->call('openQuestionModal', $question->id)
            ->assertSet('optionsLocked', false)
            ->set('questionPoint', 3)
            ->set('options', [['id' => null, 'text' => 'Baru A'], ['id' => null, 'text' => 'Baru B']])
            ->set('correctOptionIndex', 1)
            ->call('saveQuestion')
            ->assertHasNoErrors();

        $this->assertSame(3, (int) $question->fresh()->point, 'Soal yang belum dikerjakan: poin boleh diubah');
        $this->assertSame(['Baru A', 'Baru B'], $question->options()->orderBy('order')->pluck('option_text')->all());
        $this->assertTrue((bool) $question->options()->orderBy('order')->get()[1]->is_correct);
    }

    public function test_model_level_guard_blocks_replace_options_on_answered_question(): void
    {
        [, , $question] = $this->answeredQuestion();

        $this->expectException(\DomainException::class);
        $question->replaceOptions([['text' => 'A'], ['text' => 'B']], 0);
    }

    public function test_pre_test_options_are_locked_too(): void
    {
        [$course, , $question] = $this->answeredQuestion('pre_test');
        $ids = $question->options()->pluck('id')->all();

        Livewire::actingAs($this->makeUser('admin'))->test(PreTestManager::class, ['course' => $course])
            ->call('openQuestionModal', $question->id)
            ->assertSet('optionsLocked', true)
            ->set('questionText', 'Typo diperbaiki')
            ->set('questionPoint', 7)
            ->set('options', [['id' => null, 'text' => 'X'], ['id' => null, 'text' => 'Y']])
            ->call('saveQuestion');

        $this->assertSame(1, (int) $question->fresh()->point);
        $this->assertSame($ids, $question->options()->pluck('id')->all());
        $this->assertSame('Typo diperbaiki', $question->fresh()->question_text);
    }

    public function test_manager_shows_locked_options_notice(): void
    {
        [$course, , $question] = $this->answeredQuestion();

        Livewire::actingAs($this->makeUser('admin'))->test(PostTestManager::class, ['course' => $course])
            ->call('openQuestionModal', $question->id)
            ->assertSee('opsi jawaban, kunci jawaban, dan poinnya dikunci');
    }
}
