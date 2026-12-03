<?php

namespace Tests\Feature\Security;

use App\Livewire\Classroom\QuizPlayer;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Question;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Models\UserPoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Audit C3: kuis lesson (state terkunci, batas percobaan, waktu & penilaian diputuskan server).
 */
class QuizPlayerSecurityTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private User $student;
    private $course;

    protected function setUp(): void
    {
        parent::setUp();
        $this->course = $this->makeCourse();
        $this->student = $this->makeUser('student');
        $this->enroll($this->student, $this->course);
    }

    private function player(Lesson $lesson)
    {
        return Livewire::actingAs($this->student)->test(QuizPlayer::class, ['lesson' => $lesson]);
    }

    private function started(Lesson $lesson)
    {
        return $this->player($lesson)->call('startQuiz');
    }

    private function answerAll($component, Lesson $lesson, bool $correct = true)
    {
        foreach ($lesson->questions()->with('options')->get() as $q) {
            $component->call('selectOption', $q->id, $correct ? $this->quizCorrectOptionId($q) : $this->quizWrongOptionId($q));
        }

        return $component;
    }

    private function attempts(Lesson $lesson)
    {
        return QuizAttempt::where('user_id', $this->student->id)->where('lesson_id', $lesson->id);
    }

    // ------------------------------------------------------------------ C3(a)

    public static function lockedProperties(): array
    {
        return [
            'canRetry' => ['canRetry', true],
            'showAnswers' => ['showAnswers', true],
            'submitted' => ['submitted', true],
            'score' => ['score', 100],
            'passed' => ['passed', true],
            'quizStarted' => ['quizStarted', true],
            'noMoreAttempts' => ['noMoreAttempts', false],
            'remainingAttempts' => ['remainingAttempts', 99],
            'remainingTime' => ['remainingTime', 99999],
            'timeLimit' => ['timeLimit', 99999],
            'currentAttempt' => ['currentAttempt', null],
            'lastAttempt' => ['lastAttempt', null],
            'questions' => ['questions', []],
            'answers' => ['answers', [1 => 1]],
            'lesson' => ['lesson', 1],
            'lesson.title' => ['lesson.title', 'x'],
            'lesson.passing_score' => ['lesson.passing_score', 0],
            'lesson.quiz_time_limit' => ['lesson.quiz_time_limit', 9999],
            'lesson.quiz_retry_policy' => ['lesson.quiz_retry_policy', 'unlimited'],
            'lesson.quiz_max_attempts' => ['lesson.quiz_max_attempts', 999],
        ];
    }

    #[DataProvider('lockedProperties')]
    public function test_locked_properties_cannot_be_set_from_client(string $property, mixed $value): void
    {
        $lesson = $this->makeQuizLesson($this->course, 2, ['quiz_retry_policy' => 'limited', 'quiz_max_attempts' => 1]);
        $component = $this->started($lesson);

        $this->expectException(CannotUpdateLockedPropertyException::class);
        $component->set($property, $value);
    }

    public function test_tampering_lesson_policy_does_not_change_the_stored_lesson(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 2, ['quiz_retry_policy' => 'no_retry', 'passing_score' => 90]);
        $component = $this->player($lesson);

        try {
            $component->set('lesson.passing_score', 0);
        } catch (CannotUpdateLockedPropertyException $e) {
            // diharapkan
        }

        $this->assertSame(90, (int) $lesson->fresh()->passing_score);
        $this->assertSame('no_retry', $lesson->fresh()->quiz_retry_policy);
    }

    // ------------------------------------------------------------------ C3(b)

    public function test_limited_policy_blocks_new_attempts_after_n_completed(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 2, ['quiz_retry_policy' => 'limited', 'quiz_max_attempts' => 2]);

        $component = $this->started($lesson);
        $this->answerAll($component, $lesson, false)->call('submitQuiz');
        $this->assertSame(1, $this->attempts($lesson)->whereNotNull('completed_at')->count());

        $component->call('retryQuiz');
        $this->answerAll($component, $lesson, false)->call('submitQuiz');
        $this->assertSame(2, $this->attempts($lesson)->whereNotNull('completed_at')->count());

        // Batas tercapai: semua jalur pembuka attempt harus ditolak
        $component->call('retryQuiz')->call('startQuiz')->call('retryQuiz');
        $this->player($lesson)->call('startQuiz')->call('retryQuiz');

        $this->assertSame(2, $this->attempts($lesson)->count(), 'Attempt baru terbuat melewati batas maksimal');
        $this->assertSame(0, $this->attempts($lesson)->whereNull('completed_at')->count());
    }

    public function test_no_retry_policy_allows_exactly_one_attempt(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 2, ['quiz_retry_policy' => 'no_retry']);

        $component = $this->started($lesson);
        $this->answerAll($component, $lesson, false)->call('submitQuiz');

        $component->call('retryQuiz')->call('startQuiz');
        $this->player($lesson)->call('startQuiz');

        $this->assertSame(1, $this->attempts($lesson)->count());
    }

    public function test_limited_policy_counts_attempts_from_database_not_client_state(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 2, ['quiz_retry_policy' => 'limited', 'quiz_max_attempts' => 1]);
        $component = $this->started($lesson);
        $this->answerAll($component, $lesson, false)->call('submitQuiz');

        // Pada halaman yang baru dimuat, status dihitung ulang dari DB
        $fresh = $this->player($lesson);
        $fresh->assertSet('canRetry', false)->assertSet('remainingAttempts', 0);
        $fresh->call('startQuiz');

        $this->assertSame(1, $this->attempts($lesson)->count());
    }

    public function test_start_quiz_while_attempt_in_progress_resumes_without_new_attempt_or_timer_reset(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 2, ['quiz_retry_policy' => 'limited', 'quiz_max_attempts' => 1, 'quiz_time_limit' => 30]);
        $component = $this->started($lesson);
        $attempt = $this->attempts($lesson)->firstOrFail();
        $startedAt = now()->subMinutes(5)->startOfSecond();
        $attempt->update(['started_at' => $startedAt]);

        $component->call('startQuiz')->call('retryQuiz')->call('startQuiz');
        $this->player($lesson)->call('startQuiz');

        $this->assertSame(1, $this->attempts($lesson)->count());
        $this->assertSame($startedAt->toDateTimeString(), $attempt->fresh()->started_at->toDateTimeString(), 'Timer attempt di-reset');
    }

    public function test_unlimited_policy_allows_retry_after_failing(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 2, ['quiz_retry_policy' => 'unlimited']);
        $component = $this->started($lesson);
        $this->answerAll($component, $lesson, false)->call('submitQuiz');

        $component->call('retryQuiz');

        $this->assertSame(2, $this->attempts($lesson)->count());
        $this->assertSame(1, $this->attempts($lesson)->whereNull('completed_at')->count());
    }

    // ------------------------------------------------------------------ C3(c)

    public function test_second_submit_on_finished_attempt_does_not_change_score(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 2, ['quiz_retry_policy' => 'no_retry']);
        $component = $this->started($lesson);
        $this->answerAll($component, $lesson, false)->call('submitQuiz');

        $attempt = $this->attempts($lesson)->firstOrFail();
        $completedAt = $attempt->completed_at->toDateTimeString();
        $answers = QuizAnswer::where('attempt_id', $attempt->id)->pluck('selected_option_id', 'question_id')->toArray();

        // Coba "memperbaiki" jawaban lalu submit lagi (komponen yang sama dan halaman baru)
        $this->answerAll($component, $lesson, true);
        $component->call('submitQuiz')->call('submitQuiz', true)->call('timeExpired');
        $fresh = $this->player($lesson);
        $this->answerAll($fresh, $lesson, true);
        $fresh->call('submitQuiz', true)->call('timeExpired');

        $fresh_attempt = $attempt->fresh();
        $this->assertEquals(0, $fresh_attempt->score, 'Skor berubah setelah submit kedua');
        $this->assertFalse((bool) $fresh_attempt->passed);
        $this->assertSame($completedAt, $fresh_attempt->completed_at->toDateTimeString());
        $this->assertSame($answers, QuizAnswer::where('attempt_id', $attempt->id)->pluck('selected_option_id', 'question_id')->toArray());
        $this->assertSame(0, LessonProgress::count());
        $this->assertSame(0, UserPoint::count());
    }

    public function test_double_submit_after_pass_awards_points_once(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 2);
        $component = $this->started($lesson);
        $this->answerAll($component, $lesson)->call('submitQuiz')->call('submitQuiz')->call('submitQuiz');

        $this->assertSame(1, UserPoint::where('user_id', $this->student->id)->where('type', UserPoint::TYPE_QUIZ_PASS)->count());
        $this->assertEquals(100, $this->attempts($lesson)->firstOrFail()->score);
    }

    public function test_force_submit_flag_from_client_does_not_bypass_unanswered_check(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 2);
        [$q1] = $lesson->questions()->with('options')->get()->all();
        $component = $this->started($lesson)->call('selectOption', $q1->id, $this->quizCorrectOptionId($q1));

        $component->call('submitQuiz', true);

        $this->assertNull($this->attempts($lesson)->firstOrFail()->completed_at, 'forceSubmit dari client melewati validasi');
        $component->assertSet('submitted', false);
    }

    public function test_submit_without_attempt_does_nothing(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 2);

        $this->player($lesson)->call('submitQuiz')->call('submitQuiz', true)->call('timeExpired');

        $this->assertSame(0, QuizAttempt::count());
    }

    // ------------------------------------------------------------------ C3(d)

    public function test_time_expired_called_too_early_does_not_end_attempt(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 2, ['quiz_time_limit' => 10]);
        [$q1] = $lesson->questions()->with('options')->get()->all();
        $component = $this->started($lesson)->call('selectOption', $q1->id, $this->quizCorrectOptionId($q1));

        // Segera setelah mulai
        $component->call('timeExpired');
        $attempt = $this->attempts($lesson)->firstOrFail();
        $this->assertNull($attempt->completed_at, 'timeExpired dari client mengakhiri attempt padahal waktu belum habis');
        $component->assertSet('submitted', false);

        // Masih 10 detik tersisa (di luar toleransi 5 detik)
        $attempt->update(['started_at' => now()->subMinutes(10)->addSeconds(10)]);
        $component->call('timeExpired');
        $this->assertNull($attempt->fresh()->completed_at);
        $component->assertSet('submitted', false);
    }

    public function test_time_expired_at_deadline_ends_attempt_and_grades_saved_answers(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 2, ['quiz_time_limit' => 10]);
        [$q1, $q2] = $lesson->questions()->with('options')->get()->all();
        $component = $this->started($lesson)->call('selectOption', $q1->id, $this->quizCorrectOptionId($q1));

        $attempt = $this->attempts($lesson)->firstOrFail();
        $attempt->update(['started_at' => now()->subMinutes(10)]);
        $component->call('timeExpired');

        $attempt->refresh();
        $this->assertNotNull($attempt->completed_at);
        $this->assertEquals(50, $attempt->score); // hanya q1 yang tersimpan
        $this->assertFalse((bool) $attempt->passed);
        $component->assertSet('submitted', true)->assertSet('score', 50);
    }

    public function test_submit_after_deadline_grades_saved_answers_even_if_unanswered(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 2, ['quiz_time_limit' => 10]);
        [$q1] = $lesson->questions()->with('options')->get()->all();
        $component = $this->started($lesson)->call('selectOption', $q1->id, $this->quizCorrectOptionId($q1));
        $attempt = $this->attempts($lesson)->firstOrFail();
        $attempt->update(['started_at' => now()->subMinutes(10)->subSeconds(60)]);

        $component->call('submitQuiz');

        $this->assertNotNull($attempt->fresh()->completed_at);
        $this->assertEquals(50, $attempt->fresh()->score);
    }

    public function test_time_expired_on_quiz_without_time_limit_never_ends_attempt(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 2, ['quiz_time_limit' => null]);
        $component = $this->started($lesson);
        $this->attempts($lesson)->firstOrFail()->update(['started_at' => now()->subYear()]);

        $component->call('timeExpired');

        $this->assertNull($this->attempts($lesson)->firstOrFail()->completed_at);
    }

    public function test_resuming_an_expired_attempt_on_mount_auto_grades_it(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 2, ['quiz_time_limit' => 10]);
        [$q1] = $lesson->questions()->with('options')->get()->all();
        $this->started($lesson)->call('selectOption', $q1->id, $this->quizCorrectOptionId($q1));
        $attempt = $this->attempts($lesson)->firstOrFail();
        $attempt->update(['started_at' => now()->subHour()]);

        $this->player($lesson);

        $this->assertNotNull($attempt->fresh()->completed_at);
        $this->assertEquals(50, $attempt->fresh()->score);
    }

    // ------------------------------------------------------------------ C3(e)

    public function test_select_option_after_deadline_plus_grace_is_rejected(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 2, ['quiz_time_limit' => 10]);
        [$q1, $q2] = $lesson->questions()->with('options')->get()->all();
        $component = $this->started($lesson)->call('selectOption', $q1->id, $this->quizCorrectOptionId($q1));
        $attempt = $this->attempts($lesson)->firstOrFail();

        $attempt->update(['started_at' => now()->subMinutes(10)->subSeconds(60)]); // lewat 60 dtk > toleransi 15 dtk
        $component->call('selectOption', $q2->id, $this->quizCorrectOptionId($q2));

        $this->assertNull(QuizAnswer::where('attempt_id', $attempt->id)->where('question_id', $q2->id)->first(), 'Jawaban setelah deadline tersimpan');
        // Mengubah jawaban lama setelah deadline juga ditolak
        $component->call('selectOption', $q1->id, $this->quizWrongOptionId($q1));
        $this->assertSame(
            $this->quizCorrectOptionId($q1),
            QuizAnswer::where('attempt_id', $attempt->id)->where('question_id', $q1->id)->value('selected_option_id')
        );
    }

    public function test_select_option_within_grace_period_is_accepted(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 2, ['quiz_time_limit' => 10]);
        [$q1] = $lesson->questions()->with('options')->get()->all();
        $component = $this->started($lesson);
        $attempt = $this->attempts($lesson)->firstOrFail();

        $attempt->update(['started_at' => now()->subMinutes(10)->subSeconds(5)]); // lewat 5 dtk, masih dalam toleransi
        $component->call('selectOption', $q1->id, $this->quizCorrectOptionId($q1));

        $this->assertNotNull(QuizAnswer::where('attempt_id', $attempt->id)->where('question_id', $q1->id)->first());
    }

    public function test_select_option_on_submitted_quiz_is_rejected(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 2, ['quiz_retry_policy' => 'no_retry']);
        [$q1] = $lesson->questions()->with('options')->get()->all();
        $component = $this->started($lesson);
        $this->answerAll($component, $lesson, false)->call('submitQuiz');
        $before = QuizAnswer::count();

        $component->call('selectOption', $q1->id, $this->quizCorrectOptionId($q1));

        $this->assertSame($before, QuizAnswer::count());
        $this->assertSame($this->quizWrongOptionId($q1), (int) QuizAnswer::where('question_id', $q1->id)->value('selected_option_id'));
    }

    // ------------------------------------------------------------------ C3(f)

    public function test_option_from_another_question_is_rejected(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 2);
        [$q1, $q2] = $lesson->questions()->with('options')->get()->all();
        $component = $this->started($lesson);

        $component->call('selectOption', $q1->id, $this->quizCorrectOptionId($q2));

        $this->assertSame(0, QuizAnswer::count());
        $this->assertNull($component->get('answers')[$q1->id]);
    }

    public function test_option_or_question_from_another_lesson_is_rejected(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 2);
        $other = $this->makeQuizLesson($this->course, 1);
        $foreignQ = $other->questions()->with('options')->first();
        [$q1] = $lesson->questions()->with('options')->get()->all();
        $component = $this->started($lesson);

        $component->call('selectOption', $q1->id, $this->quizCorrectOptionId($foreignQ)); // opsi lesson lain
        $component->call('selectOption', $foreignQ->id, $this->quizCorrectOptionId($foreignQ)); // soal lesson lain
        $component->call('selectOption', 999999, 999999); // tidak ada
        $component->call('selectOption', $q1->id, 999999);

        $this->assertSame(0, QuizAnswer::count());
    }

    public function test_foreign_question_never_counts_toward_score(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 2);
        $other = $this->makeQuizLesson($this->course, 1);
        $foreignQ = $other->questions()->with('options')->first();
        $component = $this->started($lesson);
        $component->call('selectOption', $foreignQ->id, $this->quizCorrectOptionId($foreignQ));
        $this->answerAll($component, $lesson, false)->call('submitQuiz');

        $attempt = $this->attempts($lesson)->firstOrFail();
        $this->assertEquals(0, $attempt->score);
        $this->assertSame(0, QuizAnswer::where('attempt_id', $attempt->id)->where('question_id', $foreignQ->id)->count());
    }

    public function test_cannot_submit_when_a_question_is_still_unanswered_in_database(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 2);
        [$q1, $q2] = $lesson->questions()->with('options')->get()->all();
        $component = $this->started($lesson);
        $component->call('selectOption', $q1->id, $this->quizCorrectOptionId($q1));
        // jawaban untuk q2 dari opsi soal lain (ditolak) -> q2 tetap kosong
        $component->call('selectOption', $q2->id, $this->quizCorrectOptionId($q1));

        $component->call('submitQuiz');

        $this->assertNull($this->attempts($lesson)->firstOrFail()->completed_at);
    }

    // ------------------------------------------------------------------ C3(g)

    public function test_normal_pass_flow_marks_progress_and_awards_points(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 2);
        $component = $this->started($lesson);
        $component->assertSet('quizStarted', true)->assertSet('submitted', false);

        $this->answerAll($component, $lesson)->call('submitQuiz');

        $attempt = $this->attempts($lesson)->firstOrFail();
        $this->assertNotNull($attempt->completed_at);
        $this->assertEquals(100, $attempt->score);
        $this->assertTrue((bool) $attempt->passed);
        $this->assertSame(2, QuizAnswer::where('attempt_id', $attempt->id)->where('is_correct', true)->count());

        $progress = LessonProgress::where('user_id', $this->student->id)->where('lesson_id', $lesson->id)->first();
        $this->assertNotNull($progress);
        $this->assertTrue((bool) $progress->is_completed);

        $point = UserPoint::where('user_id', $this->student->id)->where('type', UserPoint::TYPE_QUIZ_PASS)->first();
        $this->assertNotNull($point);
        $this->assertSame(UserPoint::POINTS_QUIZ_PASS, (int) $point->points);

        $component->assertSet('submitted', true)->assertSet('passed', true)->assertSet('score', 100);
    }

    public function test_failing_attempt_does_not_complete_lesson_when_completion_requires_pass(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 2, ['quiz_complete_on' => 'pass']);
        $component = $this->started($lesson);
        $this->answerAll($component, $lesson, false)->call('submitQuiz');

        $this->assertSame(0, LessonProgress::count());
        $this->assertSame(0, UserPoint::count());
        $component->assertSet('passed', false)->assertSet('score', 0);
    }

    public function test_failing_attempt_completes_lesson_when_completion_is_on_submission(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 2, ['quiz_complete_on' => 'submission']);
        $component = $this->started($lesson);
        $this->answerAll($component, $lesson, false)->call('submitQuiz');

        $this->assertSame(1, LessonProgress::where('lesson_id', $lesson->id)->where('is_completed', true)->count());
        $this->assertSame(0, UserPoint::count()); // poin hanya bila lulus
    }

    public function test_score_is_computed_by_server_from_stored_answers(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 4, ['passing_score' => 70]);
        $qs = $lesson->questions()->with('options')->get();
        $component = $this->started($lesson);
        foreach ($qs as $i => $q) {
            $component->call('selectOption', $q->id, $i < 3 ? $this->quizCorrectOptionId($q) : $this->quizWrongOptionId($q));
        }
        $component->call('submitQuiz');

        $attempt = $this->attempts($lesson)->firstOrFail();
        $this->assertEquals(75, $attempt->score);
        $this->assertTrue((bool) $attempt->passed);
    }

    public function test_changing_an_answer_before_submit_uses_the_latest_choice(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 1);
        [$q1] = $lesson->questions()->with('options')->get()->all();
        $component = $this->started($lesson)
            ->call('selectOption', $q1->id, $this->quizWrongOptionId($q1))
            ->call('selectOption', $q1->id, $this->quizCorrectOptionId($q1))
            ->call('submitQuiz');

        $this->assertEquals(100, $this->attempts($lesson)->firstOrFail()->score);
        $this->assertSame(1, QuizAnswer::count());
    }

    public function test_attempt_of_another_student_is_never_resumed_or_graded(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 2);
        $this->started($lesson);
        $victim = $this->attempts($lesson)->firstOrFail();

        $other = $this->makeUser('student');
        $this->enroll($other, $this->course);
        $component = Livewire::actingAs($other)->test(QuizPlayer::class, ['lesson' => $lesson]);
        $component->assertSet('quizStarted', false);
        $component->call('submitQuiz', true)->call('timeExpired');

        $this->assertNull($victim->fresh()->completed_at);
    }
}
