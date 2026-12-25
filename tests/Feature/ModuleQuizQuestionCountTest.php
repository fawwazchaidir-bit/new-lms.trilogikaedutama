<?php

namespace Tests\Feature;

use App\Livewire\Admin\CourseCurriculum;
use App\Livewire\Classroom\QuizPlayer;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

class ModuleQuizQuestionCountTest extends TestCase
{
    use BuildsLmsFixtures;
    use RefreshDatabase;

    public function test_five_attempts_cover_the_bank_without_repeating_and_follow_the_bank_order_when_shuffle_is_off(): void
    {
        [$lesson, $student] = $this->quiz(100, 20);
        $player = Livewire::actingAs($student)->test(QuizPlayer::class, ['lesson' => $lesson])
            ->assertSee('20 pertanyaan')
            ->assertDontSee('100 pertanyaan');

        $seen = [];
        for ($attemptNumber = 1; $attemptNumber <= 6; $attemptNumber++) {
            $player->call($attemptNumber === 1 ? 'startQuiz' : 'retryQuiz');
            $attempt = $lesson->quizAttempts()->latest('id')->firstOrFail();
            $ids = $attempt->question_order;

            $this->assertCount(20, array_unique($ids));
            $this->assertSame($lesson->questions()->whereKey($ids)->pluck('id')->all(), $ids);
            if ($attemptNumber <= 5) {
                $this->assertSame([], array_intersect($seen, $ids));
            }
            $seen = array_merge($seen, $ids);

            foreach ($lesson->questions()->whereKey($ids)->get() as $question) {
                $player->call('selectOption', $question->id, $this->quizWrongOptionId($question));
            }
            $player->call('submitQuiz')->assertSet('submitted', true)->assertSet('score', 0);
        }

        $this->assertCount(100, array_unique($seen));
    }

    public function test_validation_grading_and_review_use_only_locked_questions_even_when_admin_changes_the_number(): void
    {
        [$lesson, $student] = $this->quiz(7, 3, ['quiz_complete_on' => 'pass', 'passing_score' => 60]);
        $player = Livewire::actingAs($student)->test(QuizPlayer::class, ['lesson' => $lesson])->call('startQuiz');
        $attempt = $lesson->quizAttempts()->firstOrFail();
        $ids = $attempt->question_order;
        $omitted = $lesson->questions()->whereNotIn('id', $ids)->firstOrFail();
        $player->call('selectOption', $omitted->id, $this->quizCorrectOptionId($omitted));
        $this->assertSame(0, $attempt->answers()->count());

        $lesson->update(['quiz_questions_per_attempt' => 1]);
        $player = Livewire::actingAs($student)->test(QuizPlayer::class, ['lesson' => $lesson])
            ->assertSee('3 pertanyaan');

        $questions = $lesson->questions()->whereKey($ids)->get();
        foreach ($questions->take(2) as $question) {
            $player->call('selectOption', $question->id, $this->quizCorrectOptionId($question));
        }
        $player->call('submitQuiz')->assertDispatched('quiz-answers-missing', ids: [$questions[2]->id]);
        $this->assertNull($attempt->fresh()->completed_at);

        $player->call('selectOption', $questions[2]->id, $this->quizWrongOptionId($questions[2]))
            ->call('submitQuiz')
            ->assertSet('passed', true)
            ->assertSet('score', 67)
            ->assertSet('submitted', true)
            ->assertDontSee($omitted->question_text);

        $this->assertEqualsCanonicalizing($ids, $attempt->answers()->pluck('question_id')->all());
        $this->assertTrue(LessonProgress::where('lesson_id', $lesson->id)
            ->where('user_id', $student->id)->where('is_completed', true)->exists());
    }

    #[DataProvider('fullBankSettings')]
    public function test_full_bank_is_used_when_limit_is_empty_or_at_least_bank_size(?int $limit): void
    {
        [$lesson, $student] = $this->quiz(3, $limit);
        Livewire::actingAs($student)->test(QuizPlayer::class, ['lesson' => $lesson])
            ->assertSee('3 pertanyaan')
            ->call('startQuiz');

        $this->assertSame($lesson->questions()->pluck('id')->all(), $lesson->quizAttempts()->firstOrFail()->question_order);
    }

    public static function fullBankSettings(): array
    {
        return [[null], [3], [10]];
    }

    public function test_legacy_attempt_without_saved_order_uses_the_whole_bank(): void
    {
        [$lesson, $student] = $this->quiz(4, 2);
        $attempt = QuizAttempt::create(['lesson_id' => $lesson->id, 'user_id' => $student->id, 'started_at' => now()]);
        Livewire::actingAs($student)->test(QuizPlayer::class, ['lesson' => $lesson])
            ->assertSee('4 pertanyaan')
            ->call('startQuiz')
            ->assertSee('4 pertanyaan');

        $this->assertNull($attempt->fresh()->question_order);
        $this->assertSame(1, $lesson->quizAttempts()->count());
    }

    public function test_deleted_snapshot_question_is_skipped_without_drawing_a_replacement(): void
    {
        [$lesson, $student] = $this->quiz(5, 2);
        Livewire::actingAs($student)->test(QuizPlayer::class, ['lesson' => $lesson])->call('startQuiz');
        $attempt = $lesson->quizAttempts()->firstOrFail();
        [$deleted, $remaining] = $attempt->question_order;
        $lesson->questions()->findOrFail($deleted)->delete();
        $question = $lesson->questions()->findOrFail($remaining);

        Livewire::actingAs($student)->test(QuizPlayer::class, ['lesson' => $lesson])
            ->assertSee('1 pertanyaan')
            ->call('selectOption', $question->id, $this->quizCorrectOptionId($question))
            ->call('submitQuiz')
            ->assertSet('score', 100);

        $this->assertSame([$deleted, $remaining], $attempt->fresh()->question_order);
    }

    public function test_admin_can_validate_save_and_clear_the_limit_and_see_bank_size(): void
    {
        [$lesson] = $this->quiz(4, null);
        $admin = Livewire::actingAs($this->makeUser('admin'))
            ->test(CourseCurriculum::class, ['course' => $lesson->module->course])
            ->call('openLessonModal', $lesson->module_id, $lesson->id)
            ->assertSee('Bank soal saat ini: 4 soal.')
            ->set('quizQuestionsPerAttempt', '1.5')
            ->call('saveLesson')
            ->assertHasErrors(['quizQuestionsPerAttempt' => 'integer'])
            ->set('quizQuestionsPerAttempt', '0')
            ->call('saveLesson')
            ->assertHasErrors(['quizQuestionsPerAttempt' => 'min'])
            ->set('quizQuestionsPerAttempt', '9')
            ->assertSee('Semua soal akan tampil.')
            ->call('saveLesson')
            ->assertHasNoErrors()
            ->assertSee('4 dari 4 soal');

        $this->assertSame(9, $lesson->fresh()->quiz_questions_per_attempt);

        $admin->call('openLessonModal', $lesson->module_id, $lesson->id)
            ->set('quizQuestionsPerAttempt', '2')
            ->assertSee('Peserta mengerjakan 2 soal acak setiap percobaan.')
            ->call('saveLesson')
            ->assertHasNoErrors()
            ->assertSee('2 dari 4 soal')
            ->call('openLessonModal', $lesson->module_id, $lesson->id)
            ->set('quizQuestionsPerAttempt', '')
            ->call('saveLesson')
            ->assertHasNoErrors()
            ->assertDontSee('2 dari 4 soal');

        $this->assertNull($lesson->fresh()->quiz_questions_per_attempt);
    }

    /** @return array{Lesson, User} */
    private function quiz(int $bankSize, ?int $limit, array $attributes = []): array
    {
        $course = $this->makeCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);
        $lesson = $this->makeQuizLesson($course, $bankSize, $attributes + [
            'quiz_questions_per_attempt' => $limit,
            'quiz_complete_on' => 'submission',
        ]);

        return [$lesson, $student];
    }
}
