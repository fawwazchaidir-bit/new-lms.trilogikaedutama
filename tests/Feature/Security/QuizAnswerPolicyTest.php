<?php

namespace Tests\Feature\Security;

use App\Livewire\Classroom\QuizPlayer;
use App\Models\Lesson;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Kebijakan kuis (keputusan Owner): kuis syarat kelulusan -> jawaban benar hanya setelah lulus + soal diacak.
 */
class QuizAnswerPolicyTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    public function test_pass_required_retryable_quiz_never_uses_show_policy(): void
    {
        $course = $this->makeCourse();

        $unlimited = $this->makeQuizLesson($course, 2, ['quiz_show_answers' => 'show', 'quiz_complete_on' => 'pass', 'quiz_retry_policy' => 'unlimited']);
        $limited = $this->makeQuizLesson($course, 2, ['quiz_show_answers' => 'show', 'quiz_complete_on' => 'pass', 'quiz_retry_policy' => 'limited', 'quiz_max_attempts' => 3]);

        foreach ([$unlimited, $limited] as $lesson) {
            $this->assertSame('hide_until_pass', $lesson->effectiveShowAnswersPolicy());
            $this->assertFalse($lesson->shouldShowAnswers(false));
            $this->assertTrue($lesson->shouldShowAnswers(true));
        }
    }

    public function test_formative_and_single_attempt_quizzes_keep_their_configured_policy(): void
    {
        $course = $this->makeCourse();

        $formative = $this->makeQuizLesson($course, 2, ['quiz_show_answers' => 'show', 'quiz_complete_on' => 'submission']);
        $single = $this->makeQuizLesson($course, 2, ['quiz_show_answers' => 'show', 'quiz_complete_on' => 'pass', 'quiz_retry_policy' => 'no_retry']);
        $hidden = $this->makeQuizLesson($course, 2, ['quiz_show_answers' => 'hide', 'quiz_complete_on' => 'pass']);

        $this->assertTrue($formative->shouldShowAnswers(false));
        $this->assertTrue($single->shouldShowAnswers(false));
        $this->assertFalse($hidden->shouldShowAnswers(true), "'hide' tetap lebih ketat dan tidak diubah");
    }

    public function test_pass_required_quiz_is_always_shuffled(): void
    {
        $course = $this->makeCourse();

        $this->assertTrue($this->makeQuizLesson($course, 2, ['quiz_shuffle_questions' => false, 'quiz_complete_on' => 'pass'])->shouldShuffleQuestions());
        $this->assertFalse($this->makeQuizLesson($course, 2, ['quiz_shuffle_questions' => false, 'quiz_complete_on' => 'submission'])->shouldShuffleQuestions());
    }

    public function test_failed_student_does_not_see_correct_answers_on_pass_required_quiz_even_if_policy_is_show(): void
    {
        $course = $this->makeCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);
        $lesson = $this->makeQuizLesson($course, 2, ['quiz_show_answers' => 'show', 'quiz_complete_on' => 'pass', 'quiz_retry_policy' => 'unlimited']);

        $tab = Livewire::actingAs($student)->test(QuizPlayer::class, ['lesson' => $lesson])->call('startQuiz');
        foreach ($lesson->questions()->with('options')->get() as $q) {
            $tab->call('selectOption', $q->id, $this->quizWrongOptionId($q));
        }
        $tab->call('submitQuiz');

        $this->assertTrue($tab->get('submitted'));
        $this->assertFalse($tab->get('passed'));
        $this->assertFalse($tab->get('showAnswers'));
        $tab->assertDontSee('Jawaban Benar:');
    }

    public function test_correct_answers_are_shown_after_passing(): void
    {
        $course = $this->makeCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);
        $lesson = $this->makeQuizLesson($course, 2, ['quiz_show_answers' => 'hide_until_pass', 'quiz_complete_on' => 'pass']);

        $tab = Livewire::actingAs($student)->test(QuizPlayer::class, ['lesson' => $lesson])->call('startQuiz');
        foreach ($lesson->questions()->with('options')->get() as $q) {
            $tab->call('selectOption', $q->id, $this->quizCorrectOptionId($q));
        }
        $tab->call('submitQuiz');

        $this->assertTrue($tab->get('passed'));
        $this->assertTrue($tab->get('showAnswers'));
    }

    public function test_migration_tightens_existing_pass_required_quizzes_only(): void
    {
        $course = $this->makeCourse();
        $a = $this->makeQuizLesson($course, 1, ['quiz_show_answers' => 'show', 'quiz_shuffle_questions' => false, 'quiz_complete_on' => 'pass']);
        $b = $this->makeQuizLesson($course, 1, ['quiz_show_answers' => 'show', 'quiz_shuffle_questions' => false, 'quiz_complete_on' => 'submission']);
        $c = $this->makeQuizLesson($course, 1, ['quiz_show_answers' => 'hide', 'quiz_shuffle_questions' => false, 'quiz_complete_on' => 'pass']);

        (require database_path('migrations/2026_12_03_110000_apply_quiz_answer_policy_to_pass_required_quizzes.php'))->up();

        $this->assertSame('hide_until_pass', Lesson::find($a->id)->quiz_show_answers);
        $this->assertTrue((bool) Lesson::find($a->id)->quiz_shuffle_questions);

        $this->assertSame('show', Lesson::find($b->id)->quiz_show_answers, 'Kuis formatif tidak diubah');
        $this->assertFalse((bool) Lesson::find($b->id)->quiz_shuffle_questions);

        $this->assertSame('hide', Lesson::find($c->id)->quiz_show_answers, "'hide' yang lebih ketat tidak dilonggarkan");
        $this->assertTrue((bool) Lesson::find($c->id)->quiz_shuffle_questions);
    }
}
