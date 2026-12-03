<?php

namespace Tests\Feature\Security;

use App\Livewire\Classroom\PostTestPlayer;
use App\Livewire\Classroom\QuizPlayer;
use App\Livewire\Classroom\Show;
use App\Livewire\Classroom\SubmissionForm;
use App\Models\LessonProgress;
use App\Models\PostTestAttempt;
use App\Models\Submission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Regresi untuk temuan review multi-lens atas perbaikan C1-C3.
 */
class ReviewFindingsRegressionTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_submit_without_attempt_does_not_reveal_review_or_set_submitted(): void
    {
        $course = $this->makeCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);
        $test = $this->makeTest($course, 'post_test', 2);

        $component = Livewire::actingAs($student)
            ->test(PostTestPlayer::class, ['postTest' => $test])
            ->call('submitPostTest');

        $this->assertFalse($component->get('submitted'));
        $component->assertDontSee('Review Jawaban');
        $this->assertSame(0, PostTestAttempt::count());
    }

    public function test_auto_submit_attempt_is_not_callable_from_client_so_other_students_attempts_stay_private(): void
    {
        $course = $this->makeCourse();
        $a = $this->makeUser('student');
        $b = $this->makeUser('student');
        $this->enroll($a, $course);
        $this->enroll($b, $course);
        $test = $this->makeTest($course, 'post_test', 2);

        $victim = Livewire::actingAs($a)->test(PostTestPlayer::class, ['postTest' => $test])->call('startAttempt');
        $victimAttempt = PostTestAttempt::where('user_id', $a->id)->firstOrFail();

        $this->expectException(MethodNotFoundException::class);
        Livewire::actingAs($b)
            ->test(PostTestPlayer::class, ['postTest' => $test])
            ->call('startAttempt')
            ->call('autoSubmitAttempt', $victimAttempt->id);
    }

    public function test_stale_tab_submit_shows_real_result_from_db_not_zero(): void
    {
        $course = $this->makeCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);
        $test = $this->makeTest($course, 'post_test', 2);

        $tabB = Livewire::actingAs($student)->test(PostTestPlayer::class, ['postTest' => $test])->call('startAttempt');
        // "Tab A" menyelesaikan attempt yang sama di luar tab B
        $attempt = PostTestAttempt::firstOrFail();
        $attempt->update(['score' => 100, 'passed' => true, 'completed_at' => now()]);

        $tabB->call('submitPostTest');

        $this->assertTrue($tabB->get('submitted'));
        $this->assertEquals(100, $tabB->get('score'));
        $this->assertTrue($tabB->get('passed'));
    }

    public function test_show_component_cannot_mark_lesson_complete_or_be_tampered_from_client(): void
    {
        $course = $this->makeCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);
        $lesson = $this->makeQuizLesson($course, 2);

        $component = Livewire::actingAs($student)->test(Show::class, ['course' => $course, 'lesson' => $lesson->slug]);

        try {
            $component->call('markLessonComplete');
            $this->fail('markLessonComplete seharusnya tidak bisa dipanggil dari client');
        } catch (MethodNotFoundException $e) {
            $this->assertTrue(true);
        }

        $this->assertSame(0, LessonProgress::where('user_id', $student->id)->count());

        foreach (['isEnrolled' => true, 'isPreviewMode' => true, 'showSubmission' => true, 'quizPassed' => true] as $prop => $value) {
            try {
                $component->set($prop, $value);
                $this->fail("{$prop} seharusnya dikunci");
            } catch (\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException $e) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_graded_final_submission_cannot_be_overwritten(): void
    {
        $course = $this->makeCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);
        Storage::disk('local')->put('submissions/1/lama.pdf', '%PDF');
        $submission = Submission::create([
            'user_id' => $student->id, 'course_id' => $course->id,
            'file_path' => 'submissions/1/lama.pdf', 'file_name' => 'lama.pdf',
            'file_type' => 'application/pdf', 'file_size' => 4,
            'status' => 'graded', 'score' => 90, 'feedback' => 'bagus',
        ]);

        Livewire::actingAs($student)
            ->test(SubmissionForm::class, ['course' => $course])
            ->set('file', UploadedFile::fake()->createWithContent('baru.pdf', "%PDF-1.4\n%%EOF\n"))
            ->call('submit')
            ->assertHasErrors(['file']);

        $submission->refresh();
        $this->assertSame('graded', $submission->status);
        $this->assertEquals(90, $submission->score);
        $this->assertSame('submissions/1/lama.pdf', $submission->file_path);
    }

    public function test_quiz_stale_tab_submit_resyncs_instead_of_silently_doing_nothing(): void
    {
        $course = $this->makeCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);
        $lesson = $this->makeQuizLesson($course, 2);

        $tab = Livewire::actingAs($student)->test(QuizPlayer::class, ['lesson' => $lesson])->call('startQuiz');
        $this->assertTrue($tab->get('quizStarted'));

        // Attempt diselesaikan di tempat lain
        \App\Models\QuizAttempt::firstOrFail()->update(['score' => 100, 'passed' => true, 'completed_at' => now()]);

        $tab->call('submitQuiz');

        $this->assertTrue($tab->get('submitted'));
        $this->assertTrue($tab->get('passed'));
        $this->assertFalse($tab->get('quizStarted'));
    }

    public function test_quiz_hidden_answers_policy_does_not_leak_per_question_correctness_colors(): void
    {
        $course = $this->makeCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);
        $lesson = $this->makeQuizLesson($course, 2, ['quiz_show_answers' => 'hide', 'quiz_retry_policy' => 'unlimited']);

        $tab = Livewire::actingAs($student)->test(QuizPlayer::class, ['lesson' => $lesson])->call('startQuiz');
        foreach ($lesson->questions()->with('options')->get() as $q) {
            $tab->call('selectOption', $q->id, $this->quizWrongOptionId($q));
        }
        $tab->call('submitQuiz');

        $this->assertTrue($tab->get('submitted'));
        $tab->assertDontSee('bg-green-50')->assertDontSee('bg-red-50');
    }

    public function test_quiz_question_set_is_locked_to_the_attempt(): void
    {
        $course = $this->makeCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);
        $lesson = $this->makeQuizLesson($course, 2);

        $tab = Livewire::actingAs($student)->test(QuizPlayer::class, ['lesson' => $lesson])->call('startQuiz');

        // Admin menambah soal di tengah attempt
        $q = \App\Models\Question::create(['lesson_id' => $lesson->id, 'question_text' => 'Baru', 'order' => 99]);
        \App\Models\QuestionOption::create(['question_id' => $q->id, 'option_text' => 'x', 'is_correct' => true, 'order' => 1]);

        $fresh = Livewire::actingAs($student)->test(QuizPlayer::class, ['lesson' => $lesson->fresh()]);
        $this->assertCount(2, $fresh->get('questions'), 'Soal baru tidak boleh masuk ke attempt yang sedang berjalan');
    }
}
