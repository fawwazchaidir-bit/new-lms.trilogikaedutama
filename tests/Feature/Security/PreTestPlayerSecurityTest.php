<?php

namespace Tests\Feature\Security;

use App\Livewire\Classroom\PreTestPlayer;
use App\Models\CourseGrade;
use App\Models\PostTest;
use App\Models\PostTestAnswer;
use App\Models\PostTestAttempt;
use App\Models\User;
use App\Models\UserPoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Audit C2 (analog untuk Pre-Test): hanya satu kali, state terkunci, deadline ditegakkan server.
 */
class PreTestPlayerSecurityTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private User $student;
    private PostTest $test;

    protected function setUp(): void
    {
        parent::setUp();
        $course = $this->makeCourse();
        $this->student = $this->makeUser('student');
        $this->enroll($this->student, $course);
        $this->test = $this->makeTest($course, 'pre_test', 2);
    }

    private function player(?PostTest $test = null)
    {
        return Livewire::actingAs($this->student)->test(PreTestPlayer::class, ['preTest' => $test ?? $this->test]);
    }

    private function questions(?PostTest $test = null)
    {
        return ($test ?? $this->test)->questions()->with('options')->get();
    }

    private function attempts(?PostTest $test = null)
    {
        return PostTestAttempt::where('user_id', $this->student->id)->where('post_test_id', ($test ?? $this->test)->id);
    }

    private function answerAll($component, bool $correct = true, ?PostTest $test = null)
    {
        foreach ($this->questions($test) as $q) {
            $component->call('selectOption', $q->id, $correct ? $this->correctOptionId($q) : $this->wrongOptionId($q));
        }

        return $component;
    }

    private function timedTest(): PostTest
    {
        $test = $this->makeTest($this->test->course, 'pre_test', 2, ['duration_minutes' => 10]);
        $this->test->delete();

        return $test;
    }

    // ------------------------------------------------------------------ (f) hanya sekali

    public function test_pre_test_can_only_be_taken_once(): void
    {
        $component = $this->player()->call('startAttempt');
        $this->answerAll($component)->call('submitPreTest');

        $component->assertSet('submitted', true);
        $this->assertSame(1, $this->attempts()->count());

        // Mulai lagi (komponen yang sama maupun halaman baru) tidak membuat attempt baru
        $component->call('startAttempt');
        $this->player()->call('startAttempt');

        $this->assertSame(1, $this->attempts()->count(), 'Pre-Test bisa diulang');
    }

    public function test_reopening_after_completion_shows_result_and_blocks_answering(): void
    {
        $component = $this->player()->call('startAttempt');
        $this->answerAll($component, false)->call('submitPreTest');
        $attempt = $this->attempts()->firstOrFail();

        $reopened = $this->player();
        $reopened->assertSet('submitted', true);

        // Jawaban benar pada tampilan hasil tidak boleh mengubah skor
        $this->answerAll($reopened, true);
        $reopened->call('saveAnswers')->call('submitPreTest');

        $this->assertEquals(0, $attempt->fresh()->score);
        $this->assertSame(0, PostTestAnswer::where('attempt_id', $attempt->id)->where('is_correct', true)->count());
    }

    public function test_resubmitting_after_finish_does_not_change_score(): void
    {
        $component = $this->player()->call('startAttempt');
        $this->answerAll($component, false)->call('submitPreTest');

        $attempt = $this->attempts()->firstOrFail();
        $completedAt = $attempt->completed_at->toDateTimeString();
        $answersBefore = PostTestAnswer::where('attempt_id', $attempt->id)->pluck('selected_option_id', 'question_id')->toArray();

        $this->answerAll($component, true);
        $component->call('saveAnswers')->call('submitPreTest')->call('submitPreTest');

        $fresh = $attempt->fresh();
        $this->assertEquals(0, $fresh->score);
        $this->assertFalse((bool) $fresh->passed);
        $this->assertSame($completedAt, $fresh->completed_at->toDateTimeString());
        $this->assertSame($answersBefore, PostTestAnswer::where('attempt_id', $attempt->id)->pluck('selected_option_id', 'question_id')->toArray());
    }

    public function test_cannot_reset_submitted_flag_from_client(): void
    {
        $component = $this->player()->call('startAttempt');
        $this->answerAll($component)->call('submitPreTest');

        $this->expectException(CannotUpdateLockedPropertyException::class);
        $component->set('submitted', false);
    }

    public static function lockedProperties(): array
    {
        return [
            'currentAttempt' => ['currentAttempt', null],
            'score' => ['score', 100],
            'passed' => ['passed', true],
            'submitted' => ['submitted', true],
            'remainingSeconds' => ['remainingSeconds', 99999],
            'questions' => ['questions', []],
        ];
    }

    #[DataProvider('lockedProperties')]
    public function test_locked_properties_cannot_be_set_from_client(string $property, mixed $value): void
    {
        $component = $this->player()->call('startAttempt');

        $this->expectException(CannotUpdateLockedPropertyException::class);
        $component->set($property, $value);
    }

    public function test_pre_test_relation_cannot_be_swapped(): void
    {
        $other = $this->makeTest($this->makeCourse(), 'pre_test', 1);
        $component = $this->player();

        $this->expectException(CannotUpdateLockedPropertyException::class);
        $component->set('preTest', $other->id);
    }

    // ------------------------------------------------------------------ sanitasi jawaban

    public function test_option_from_another_question_is_sanitized_to_null(): void
    {
        [$q1, $q2] = $this->questions()->all();

        $component = $this->player()->call('startAttempt')
            ->call('selectOption', $q1->id, $this->correctOptionId($q2));

        $this->assertNull($component->get('answers')[$q1->id]);
    }

    public function test_answers_array_tampered_via_set_is_sanitized(): void
    {
        [$q1, $q2] = $this->questions()->all();
        $component = $this->player()->call('startAttempt');
        $component->set('answers', [$q1->id => $this->correctOptionId($q2), $q2->id => 999999]);
        $component->call('submitPreTest');

        $attempt = $this->attempts()->firstOrFail();
        $this->assertNull($attempt->completed_at);
        $this->assertSame(0, PostTestAnswer::where('attempt_id', $attempt->id)->whereNotNull('selected_option_id')->count());
    }

    // ------------------------------------------------------------------ batas waktu

    public function test_after_deadline_only_saved_answers_are_graded(): void
    {
        $test = $this->timedTest();
        [$q1, $q2] = $this->questions($test)->all();
        $component = $this->player($test)->call('startAttempt');
        $attempt = $this->attempts($test)->firstOrFail();

        $component->call('selectOption', $q1->id, $this->correctOptionId($q1))->call('saveAnswers');
        $component->call('selectOption', $q2->id, $this->correctOptionId($q2)); // tidak tersimpan

        $attempt->update(['started_at' => now()->subMinutes(10)->subSeconds(60)]);
        $component->call('submitPreTest');

        $attempt->refresh();
        $this->assertNotNull($attempt->completed_at);
        $this->assertEquals(50, $attempt->score);
    }

    public function test_selecting_options_after_deadline_is_ignored(): void
    {
        $test = $this->timedTest();
        [$q1] = $this->questions($test)->all();
        $component = $this->player($test)->call('startAttempt');
        $this->attempts($test)->firstOrFail()->update(['started_at' => now()->subMinutes(30)]);

        $component->call('selectOption', $q1->id, $this->correctOptionId($q1))->call('saveAnswers');

        $this->assertNull($component->get('answers')[$q1->id]);
        $this->assertSame(0, PostTestAnswer::count());
    }

    public function test_refresh_remaining_time_finalizes_expired_attempt(): void
    {
        $test = $this->timedTest();
        $component = $this->player($test)->call('startAttempt');
        $attempt = $this->attempts($test)->firstOrFail();
        $attempt->update(['started_at' => now()->subMinutes(30)]);

        $component->call('refreshRemainingTime');

        $this->assertNotNull($attempt->fresh()->completed_at);
        $this->assertEquals(0, $attempt->fresh()->score);
        $component->assertSet('submitted', true);
    }

    public function test_mounting_with_expired_attempt_auto_grades(): void
    {
        $test = $this->timedTest();
        [$q1] = $this->questions($test)->all();
        $component = $this->player($test)->call('startAttempt');
        $component->call('selectOption', $q1->id, $this->correctOptionId($q1))->call('saveAnswers');
        $attempt = $this->attempts($test)->firstOrFail();
        $attempt->update(['started_at' => now()->subHour()]);

        $fresh = $this->player($test);

        $this->assertNotNull($attempt->fresh()->completed_at);
        $this->assertEquals(50, $attempt->fresh()->score);
        $fresh->assertSet('submitted', true);
    }

    // ------------------------------------------------------------------ startAttempt

    public function test_start_attempt_while_in_progress_does_not_create_new_attempt_or_reset_timer(): void
    {
        $test = $this->timedTest();
        $component = $this->player($test)->call('startAttempt');
        $attempt = $this->attempts($test)->firstOrFail();
        $startedAt = now()->subMinutes(4)->startOfSecond();
        $attempt->update(['started_at' => $startedAt]);

        $component->call('startAttempt')->call('startAttempt');

        $this->assertSame(1, $this->attempts($test)->count());
        $this->assertSame($startedAt->toDateTimeString(), $attempt->fresh()->started_at->toDateTimeString());
    }

    public function test_expired_unsubmitted_attempt_cannot_be_used_to_restart_pre_test(): void
    {
        // Pre-Test hanya satu kali. Attempt kedaluwarsa & belum dinilai tidak boleh membuka attempt baru.
        $test = $this->timedTest();
        $component = $this->player($test)->call('startAttempt');
        $this->attempts($test)->firstOrFail()->update(['started_at' => now()->subMinutes(30)]);

        $component->call('startAttempt');

        $this->assertSame(1, $this->attempts($test)->count(), 'Attempt kedaluwarsa tidak ditutup; Pre-Test bisa dimulai ulang');
    }

    // ------------------------------------------------------------------ lain-lain

    public function test_submit_without_attempt_does_nothing(): void
    {
        $this->player()->call('submitPreTest')->call('saveAnswers');

        $this->assertSame(0, PostTestAttempt::count());
        $this->assertSame(0, PostTestAnswer::count());
    }

    public function test_normal_flow_grades_and_is_diagnostic_only(): void
    {
        $component = $this->player()->call('startAttempt');
        $this->answerAll($component)->call('submitPreTest');

        $attempt = $this->attempts()->firstOrFail();
        $this->assertNotNull($attempt->completed_at);
        $this->assertEquals(100, $attempt->score);
        $this->assertSame(2, PostTestAnswer::where('attempt_id', $attempt->id)->where('is_correct', true)->count());

        // Pre-Test hanya diagnostik: tidak memengaruhi nilai akhir & tidak memberi poin
        $this->assertSame(0, CourseGrade::count());
        $this->assertSame(0, UserPoint::count());
    }

    public function test_attempt_is_bound_to_the_logged_in_user(): void
    {
        $this->player()->call('startAttempt');
        $victimAttempt = $this->attempts()->firstOrFail();

        $other = $this->makeUser('student');
        $this->enroll($other, $this->test->course);
        $component = Livewire::actingAs($other)->test(PreTestPlayer::class, ['preTest' => $this->test]);
        $this->assertNull($component->get('currentAttempt'));

        $component->call('submitPreTest');
        $this->assertNull($victimAttempt->fresh()->completed_at);
    }
}
