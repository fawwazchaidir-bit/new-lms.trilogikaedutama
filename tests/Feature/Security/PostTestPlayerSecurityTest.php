<?php

namespace Tests\Feature\Security;

use App\Livewire\Classroom\PostTestPlayer;
use App\Models\PostTest;
use App\Models\PostTestAnswer;
use App\Models\PostTestAttempt;
use App\Models\PostTestQuestion;
use App\Models\User;
use App\Models\UserPoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Audit C2: Post-Test (state terkunci, tidak bisa dinilai ulang, batas waktu ditegakkan server).
 */
class PostTestPlayerSecurityTest extends TestCase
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
        $this->test = $this->makeTest($course, 'post_test', 2);
    }

    private function player(?PostTest $test = null)
    {
        return Livewire::actingAs($this->student)->test(PostTestPlayer::class, ['postTest' => $test ?? $this->test]);
    }

    /** @return \Illuminate\Support\Collection<int, PostTestQuestion> */
    private function questions(?PostTest $test = null)
    {
        return ($test ?? $this->test)->questions()->with('options')->get();
    }

    private function attempt(): ?PostTestAttempt
    {
        return PostTestAttempt::where('user_id', $this->student->id)->where('post_test_id', $this->test->id)->latest('id')->first();
    }

    private function answerAll($component, bool $correct = true, ?PostTest $test = null)
    {
        foreach ($this->questions($test) as $q) {
            $component->call('selectOption', $q->id, $correct ? $this->correctOptionId($q) : $this->wrongOptionId($q));
        }

        return $component;
    }

    // ------------------------------------------------------------------ C2(a)

    public function test_cannot_reset_submitted_flag_from_client_after_submit(): void
    {
        $component = $this->player()->call('startAttempt');
        $this->answerAll($component)->call('submitPostTest');

        $component->assertSet('submitted', true)->assertSet('passed', true)->assertSet('score', 100.0);

        $this->expectException(CannotUpdateLockedPropertyException::class);
        $component->set('submitted', false);
    }

    public function test_resubmitting_after_finish_does_not_change_score_or_regrade(): void
    {
        // Gagal dulu (semua salah), lalu coba "memperbaiki" jawaban dan submit ulang pada attempt yang sama
        $component = $this->player()->call('startAttempt');
        $this->answerAll($component, correct: false)->call('submitPostTest');

        $attempt = $this->attempt();
        $this->assertNotNull($attempt->completed_at);
        $this->assertEquals(0, $attempt->score);
        $this->assertFalse((bool) $attempt->passed);
        $completedAt = $attempt->completed_at->toDateTimeString();
        $answersBefore = PostTestAnswer::where('attempt_id', $attempt->id)->pluck('selected_option_id', 'question_id')->toArray();

        // Pemanggilan ulang apa pun harus tidak berefek
        $this->answerAll($component, correct: true);
        $component->call('saveAnswers')->call('submitPostTest')->call('submitPostTest');

        $fresh = $attempt->fresh();
        $this->assertEquals(0, $fresh->score, 'Skor attempt selesai berubah setelah submit ulang');
        $this->assertFalse((bool) $fresh->passed);
        $this->assertSame($completedAt, $fresh->completed_at->toDateTimeString());
        $this->assertSame(
            $answersBefore,
            PostTestAnswer::where('attempt_id', $attempt->id)->pluck('selected_option_id', 'question_id')->toArray(),
            'Jawaban tersimpan berubah setelah attempt selesai'
        );
        $this->assertSame(1, PostTestAttempt::count());
        $this->assertSame(0, UserPoint::count());
    }

    public function test_double_submit_after_pass_awards_points_once_and_keeps_score(): void
    {
        $component = $this->player()->call('startAttempt');
        $this->answerAll($component)->call('submitPostTest');
        $component->call('submitPostTest')->call('submitPostTest');

        $this->assertEquals(100, $this->attempt()->score);
        $this->assertSame(1, UserPoint::where('user_id', $this->student->id)->where('type', UserPoint::TYPE_POST_TEST_PASS)->count());
    }

    public function test_cannot_use_retry_to_discard_a_passed_result(): void
    {
        $component = $this->player()->call('startAttempt');
        $this->answerAll($component)->call('submitPostTest');

        $component->call('retryPostTest');

        $component->assertSet('submitted', true)->assertSet('passed', true);
        $this->assertSame(1, PostTestAttempt::count());
    }

    public function test_retry_not_allowed_when_allow_retry_false_after_failing(): void
    {
        $test = $this->makeTest($this->test->course, 'post_test', 2, ['allow_retry' => false]);
        $this->test->delete(); // satu post-test per kursus
        $component = Livewire::actingAs($this->student)->test(PostTestPlayer::class, ['postTest' => $test]);
        $component->call('startAttempt');
        $this->answerAll($component, false, $test)->call('submitPostTest');

        $component->call('retryPostTest')->call('startAttempt');

        $this->assertSame(1, PostTestAttempt::where('post_test_id', $test->id)->count(), 'Attempt baru dibuat padahal allow_retry=false');
    }

    // ------------------------------------------------------------------ C2(b)

    public static function lockedProperties(): array
    {
        return [
            'currentAttempt' => ['currentAttempt', null],
            'score' => ['score', 100],
            'passed' => ['passed', true],
            'submitted' => ['submitted', true],
            'remainingSeconds' => ['remainingSeconds', 99999],
            'questions' => ['questions', []],
            'preTestScore' => ['preTestScore', 100],
        ];
    }

    #[DataProvider('lockedProperties')]
    public function test_locked_properties_cannot_be_set_from_client(string $property, mixed $value): void
    {
        $component = $this->player()->call('startAttempt');

        $this->expectException(CannotUpdateLockedPropertyException::class);
        $component->set($property, $value);
    }

    public function test_locked_post_test_relation_cannot_be_swapped(): void
    {
        $other = $this->makeTest($this->makeCourse(), 'post_test', 1);
        $component = $this->player();

        $this->expectException(CannotUpdateLockedPropertyException::class);
        $component->set('postTest', $other->id);
    }

    public function test_forged_score_is_ignored_and_attempt_score_comes_from_server(): void
    {
        $component = $this->player()->call('startAttempt');
        $attempt = $this->attempt();

        try {
            $component->set('score', 100);
        } catch (CannotUpdateLockedPropertyException $e) {
            // diharapkan
        }
        $this->answerAll($component, false)->call('submitPostTest');

        $this->assertEquals(0, $attempt->fresh()->score);
        $this->assertFalse((bool) $attempt->fresh()->passed);
    }

    // ------------------------------------------------------------------ C2(c)

    public function test_option_from_another_question_is_sanitized_to_null(): void
    {
        [$q1, $q2] = $this->questions()->all();
        $foreignOption = $this->correctOptionId($q2); // opsi milik soal 2

        $component = $this->player()->call('startAttempt');
        $component->call('selectOption', $q1->id, $foreignOption);

        $this->assertNull($component->get('answers')[$q1->id]);
        $this->assertNull($component->get('answers')[$q2->id]);
    }

    public function test_option_from_another_test_is_sanitized_to_null(): void
    {
        $otherTest = $this->makeTest($this->makeCourse(), 'post_test', 1);
        $foreign = $this->correctOptionId($otherTest->questions()->first());
        [$q1] = $this->questions()->all();

        $component = $this->player()->call('startAttempt');
        $component->call('selectOption', $q1->id, $foreign);

        $this->assertNull($component->get('answers')[$q1->id]);
    }

    public function test_answers_array_tampered_via_set_is_sanitized_and_never_persisted(): void
    {
        [$q1, $q2] = $this->questions()->all();
        $component = $this->player()->call('startAttempt');

        // $answers sengaja tidak dikunci, jadi bisa diubah klien: harus disaring server
        $component->set('answers', [
            $q1->id => $this->correctOptionId($q2),   // opsi soal lain
            $q2->id => 999999,                        // opsi tak ada
            999998 => $this->correctOptionId($q1),    // soal tak ada
        ]);
        $component->call('submitPostTest'); // masih ada soal belum terjawab -> tidak dinilai

        $attempt = $this->attempt();
        $this->assertNull($attempt->completed_at, 'Attempt dinilai padahal jawaban hanya berisi opsi ilegal');
        $this->assertSame(0, PostTestAnswer::where('attempt_id', $attempt->id)->whereNotNull('selected_option_id')->count());
    }

    public function test_tampered_answers_with_foreign_options_score_zero_when_time_is_up(): void
    {
        $test = $this->makeTest($this->test->course, 'post_test', 2, ['duration_minutes' => 10]);
        $this->test->delete();
        [$q1, $q2] = $this->questions($test)->all();
        $component = Livewire::actingAs($this->student)->test(PostTestPlayer::class, ['postTest' => $test])->call('startAttempt');
        $component->set('answers', [$q1->id => $this->correctOptionId($q2), $q2->id => $this->correctOptionId($q1)]);

        $attempt = PostTestAttempt::firstOrFail();
        $attempt->update(['started_at' => now()->subMinutes(30)]);
        $component->call('submitPostTest');

        $attempt->refresh();
        $this->assertNotNull($attempt->completed_at);
        $this->assertEquals(0, $attempt->score);
    }

    // ------------------------------------------------------------------ C2(d)

    private function timedSetup(): array
    {
        $test = $this->makeTest($this->test->course, 'post_test', 2, ['duration_minutes' => 10]);
        $this->test->delete();
        $component = Livewire::actingAs($this->student)->test(PostTestPlayer::class, ['postTest' => $test])->call('startAttempt');

        return [$test, $component, PostTestAttempt::where('post_test_id', $test->id)->firstOrFail()];
    }

    public function test_after_deadline_only_saved_answers_are_graded(): void
    {
        [$test, $component, $attempt] = $this->timedSetup();
        [$q1, $q2] = $this->questions($test)->all();

        // q1 dijawab benar & TERSIMPAN sebelum waktu habis; q2 hanya di memori klien (belum tersimpan)
        $component->call('selectOption', $q1->id, $this->correctOptionId($q1))->call('saveAnswers');
        $component->call('selectOption', $q2->id, $this->correctOptionId($q2));

        $attempt->update(['started_at' => now()->subMinutes(10)->subSeconds(60)]); // lewat deadline + toleransi
        $component->call('submitPostTest');

        $attempt->refresh();
        $this->assertNotNull($attempt->completed_at);
        $this->assertEquals(50, $attempt->score, 'Jawaban yang belum tersimpan sebelum deadline ikut dinilai');
        $this->assertSame(
            [$q1->id => $this->correctOptionId($q1), $q2->id => null],
            PostTestAnswer::where('attempt_id', $attempt->id)->pluck('selected_option_id', 'question_id')->toArray()
        );
    }

    public function test_selecting_options_after_deadline_is_ignored(): void
    {
        [$test, $component, $attempt] = $this->timedSetup();
        [$q1, $q2] = $this->questions($test)->all();
        $component->call('selectOption', $q1->id, $this->correctOptionId($q1))->call('saveAnswers');

        $attempt->update(['started_at' => now()->subMinutes(10)->subSeconds(60)]);

        $component->call('selectOption', $q2->id, $this->correctOptionId($q2));
        $this->assertNull($component->get('answers')[$q2->id]);

        $component->call('saveAnswers');
        $this->assertSame(1, PostTestAnswer::where('attempt_id', $attempt->id)->count());
    }

    public function test_answers_within_grace_period_are_still_accepted(): void
    {
        [$test, $component, $attempt] = $this->timedSetup();
        $this->answerAll($component, true, $test);

        $attempt->update(['started_at' => now()->subMinutes(10)->subSeconds(3)]); // lewat deadline 3 dtk, masih dalam toleransi 10 dtk
        $component->call('submitPostTest');

        $this->assertEquals(100, $attempt->fresh()->score);
    }

    public function test_refresh_remaining_time_finalizes_attempt_after_deadline(): void
    {
        [$test, $component, $attempt] = $this->timedSetup();
        [$q1] = $this->questions($test)->all();
        $component->call('selectOption', $q1->id, $this->correctOptionId($q1))->call('saveAnswers');

        $attempt->update(['started_at' => now()->subMinutes(20)]);
        $component->call('refreshRemainingTime');

        $attempt->refresh();
        $this->assertNotNull($attempt->completed_at);
        $this->assertEquals(50, $attempt->score);
        $component->assertSet('submitted', true);
    }

    public function test_mounting_with_expired_attempt_auto_grades_saved_answers_only(): void
    {
        [$test, $component, $attempt] = $this->timedSetup();
        [$q1, $q2] = $this->questions($test)->all();
        $component->call('selectOption', $q1->id, $this->correctOptionId($q1))->call('saveAnswers');

        $attempt->update(['started_at' => now()->subHour()]);
        $fresh = Livewire::actingAs($this->student)->test(PostTestPlayer::class, ['postTest' => $test]);

        $attempt->refresh();
        $this->assertNotNull($attempt->completed_at);
        $this->assertEquals(50, $attempt->score);
        $fresh->assertSet('submitted', true);
    }

    // ------------------------------------------------------------------ C2(e)

    public function test_start_attempt_while_in_progress_does_not_create_new_attempt_or_reset_timer(): void
    {
        [$test, $component, $attempt] = $this->timedSetup();
        $startedAt = now()->subMinutes(4)->startOfSecond();
        $attempt->update(['started_at' => $startedAt]);

        $component->call('startAttempt')->call('startAttempt');

        $this->assertSame(1, PostTestAttempt::where('post_test_id', $test->id)->count());
        $this->assertSame($startedAt->toDateTimeString(), $attempt->fresh()->started_at->toDateTimeString(), 'Timer attempt di-reset');
    }

    public function test_start_attempt_from_a_second_component_instance_resumes_the_same_attempt(): void
    {
        $this->player()->call('startAttempt');
        $this->player()->call('startAttempt');

        $this->assertSame(1, PostTestAttempt::count());
    }

    public function test_cannot_start_new_attempt_after_passing(): void
    {
        $component = $this->player()->call('startAttempt');
        $this->answerAll($component)->call('submitPostTest');

        $component->call('startAttempt');

        $this->assertSame(1, PostTestAttempt::count());
    }

    public function test_expired_unsubmitted_attempt_cannot_be_used_to_get_extra_attempt_when_retry_disabled(): void
    {
        // allow_retry=false -> hanya satu kesempatan. Attempt yang kedaluwarsa & belum dinilai
        // tidak boleh dipakai untuk membuka attempt baru dengan timer segar.
        $test = $this->makeTest($this->test->course, 'post_test', 2, ['duration_minutes' => 10, 'allow_retry' => false]);
        $this->test->delete();
        $component = Livewire::actingAs($this->student)->test(PostTestPlayer::class, ['postTest' => $test])->call('startAttempt');
        PostTestAttempt::firstOrFail()->update(['started_at' => now()->subMinutes(30)]);

        $component->call('startAttempt');

        $this->assertSame(1, PostTestAttempt::where('post_test_id', $test->id)->count(), 'Attempt kedaluwarsa tidak ditutup; siswa mendapat attempt baru padahal allow_retry=false');
    }

    // ------------------------------------------------------------------ lain-lain

    public function test_submit_without_attempt_does_nothing(): void
    {
        $this->player()->call('submitPostTest')->call('saveAnswers');

        $this->assertSame(0, PostTestAttempt::count());
        $this->assertSame(0, PostTestAnswer::count());
    }

    public function test_incomplete_answers_are_not_graded(): void
    {
        [$q1] = $this->questions()->all();
        $component = $this->player()->call('startAttempt')
            ->call('selectOption', $q1->id, $this->correctOptionId($q1))
            ->call('submitPostTest');

        $this->assertNull($this->attempt()->completed_at);
        $component->assertSet('submitted', false);
    }

    public function test_normal_pass_flow_grades_and_awards_points(): void
    {
        $component = $this->player()->call('startAttempt');
        $this->answerAll($component)->call('submitPostTest');

        $attempt = $this->attempt();
        $this->assertNotNull($attempt->completed_at);
        $this->assertEquals(100, $attempt->score);
        $this->assertTrue((bool) $attempt->passed);
        $this->assertSame(2, PostTestAnswer::where('attempt_id', $attempt->id)->where('is_correct', true)->count());
        $this->assertSame(1, UserPoint::where('user_id', $this->student->id)->count());
    }

    public function test_attempt_is_bound_to_the_logged_in_user(): void
    {
        // Attempt milik siswa lain tidak boleh ikut dinilai/dilanjutkan oleh user lain
        $this->player()->call('startAttempt');
        $victimAttempt = $this->attempt();

        $other = $this->makeUser('student');
        $this->enroll($other, $this->test->course);
        $component = Livewire::actingAs($other)->test(PostTestPlayer::class, ['postTest' => $this->test]);
        $this->assertNull($component->get('currentAttempt'), 'User lain memuat attempt milik siswa lain');

        $component->call('submitPostTest');
        $this->assertNull($victimAttempt->fresh()->completed_at);
    }
}
