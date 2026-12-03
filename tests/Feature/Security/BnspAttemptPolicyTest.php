<?php

namespace Tests\Feature\Security;

use App\Livewire\Admin\PostTestManager;
use App\Livewire\Classroom\PostTestPlayer;
use App\Models\PostTest;
use App\Models\PostTestAttempt;
use App\Models\PostTestAttemptQuestion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Kebijakan ujian BNSP (keputusan Owner): Post-Test boleh diulang maksimal 2x
 * dan wajib memakai Bank Soal agar tiap percobaan berbeda.
 */
class BnspAttemptPolicyTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private function failAttempt($component, PostTest $test): void
    {
        $component->call('startAttempt');
        // Jawab semua dengan opsi salah
        $attempt = PostTestAttempt::where('post_test_id', $test->id)->whereNull('completed_at')->latest('id')->firstOrFail();
        foreach ($test->getLockedQuestionsForAttempt($attempt) as $q) {
            $component->call('selectOption', $q->id, $this->wrongOptionId($q));
        }
        $component->call('submitPostTest');
    }

    public function test_default_max_attempts_is_two_and_third_attempt_is_blocked(): void
    {
        $course = $this->makeCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);
        $test = $this->makeTest($course, 'post_test', 6, ['allow_retry' => true]);

        $this->assertSame(2, $test->maxAttempts());

        $c = Livewire::actingAs($student)->test(PostTestPlayer::class, ['postTest' => $test]);
        $this->failAttempt($c, $test);
        $this->assertTrue($test->canUserRetry($student->id));
        $this->assertSame(1, $test->remainingAttempts($student->id));

        $c->call('retryPostTest');
        $this->failAttempt($c, $test);

        $this->assertFalse($test->canUserRetry($student->id));
        $this->assertSame(0, $test->remainingAttempts($student->id));

        // Percobaan ketiga ditolak server meski dipaksa dari client
        $c->call('retryPostTest')->call('startAttempt');
        $this->assertSame(2, PostTestAttempt::where('post_test_id', $test->id)->count());
    }

    public function test_passing_stops_further_attempts(): void
    {
        $course = $this->makeCourse();
        $student = $this->makeUser('student');
        $test = $this->makeTest($course, 'post_test', 4);
        PostTestAttempt::create(['user_id' => $student->id, 'post_test_id' => $test->id, 'score' => 100, 'passed' => true, 'started_at' => now(), 'completed_at' => now()]);

        $this->assertFalse($test->canUserRetry($student->id));
    }

    public function test_pre_test_and_no_retry_post_test_stay_single_attempt(): void
    {
        $course = $this->makeCourse();
        $this->assertSame(1, $this->makeTest($course, 'pre_test', 3)->maxAttempts());
        $this->assertSame(1, $this->makeTest($this->makeCourse(), 'post_test', 3, ['allow_retry' => false])->maxAttempts());
    }

    public function test_legacy_bank_is_not_auto_enabled_without_module_mapping(): void
    {
        // Spek Bank Soal per UK §5: tanpa pemetaan UK, bank hanya aktif bila admin mengisi jumlahnya.
        $test = $this->makeTest($this->makeCourse(), 'post_test', 10, ['allow_retry' => true, 'random_questions_count' => null]);

        $this->assertNull($test->effectiveBankCount());
    }

    public function test_bank_soal_not_forced_when_pool_too_small_or_no_retry(): void
    {
        $this->assertNull($this->makeTest($this->makeCourse(), 'post_test', 2, ['allow_retry' => true])->effectiveBankCount());
        $this->assertNull($this->makeTest($this->makeCourse(), 'post_test', 10, ['allow_retry' => false])->effectiveBankCount());
    }

    public function test_configured_count_is_respected_when_smaller_than_pool(): void
    {
        $test = $this->makeTest($this->makeCourse(), 'post_test', 10, ['allow_retry' => true, 'random_questions_count' => 5]);
        $this->assertSame(5, $test->effectiveBankCount());

        $tooBig = $this->makeTest($this->makeCourse(), 'post_test', 10, ['allow_retry' => true, 'random_questions_count' => 10]);
        $this->assertNull($tooBig->effectiveBankCount(), 'Nilai >= bank dianggap tidak efektif');
    }

    public function test_each_attempt_draws_a_subset_from_the_bank(): void
    {
        $course = $this->makeCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);
        $test = $this->makeTest($course, 'post_test', 10, ['allow_retry' => true, 'random_questions_count' => 7]);

        $c = Livewire::actingAs($student)->test(PostTestPlayer::class, ['postTest' => $test]);
        $c->call('startAttempt');

        $attempt = PostTestAttempt::firstOrFail();
        $this->assertSame(7, PostTestAttemptQuestion::where('attempt_id', $attempt->id)->count());
    }

    public function test_instructor_cannot_change_max_attempts_but_admin_can(): void
    {
        $instructor = $this->makeUser('instructor');
        $course = $this->makeCourse($instructor);
        $test = $this->makeTest($course, 'post_test', 6, ['allow_retry' => true]);

        Livewire::actingAs($instructor)
            ->test(PostTestManager::class, ['course' => $course])
            ->set('max_attempts', 5)
            ->call('savePostTest')
            ->assertHasNoErrors();
        $this->assertSame(2, (int) $test->fresh()->max_attempts, 'Instruktur tidak boleh mengubah batas percobaan');

        $admin = $this->makeUser('admin');
        Livewire::actingAs($admin)
            ->test(PostTestManager::class, ['course' => $course])
            ->set('max_attempts', 3)
            ->call('savePostTest')
            ->assertHasNoErrors();
        $this->assertSame(3, (int) $test->fresh()->max_attempts);
    }

    public function test_bank_count_must_be_smaller_than_pool_when_retry_allowed(): void
    {
        $admin = $this->makeUser('admin');
        $course = $this->makeCourse();
        $test = $this->makeTest($course, 'post_test', 5, ['allow_retry' => true]);

        Livewire::actingAs($admin)
            ->test(PostTestManager::class, ['course' => $course])
            ->set('random_questions_count', 5)
            ->call('savePostTest')
            ->assertHasErrors(['random_questions_count']);
    }

    public function test_manager_shows_bank_status_and_warning(): void
    {
        $admin = $this->makeUser('admin');
        $course = $this->makeCourse();
        $this->makeTest($course, 'post_test', 10, ['allow_retry' => true, 'random_questions_count' => 7]);
        Livewire::actingAs($admin)->test(PostTestManager::class, ['course' => $course])->assertSee('Bank Soal aktif: tiap percobaan mendapat 7 dari 10 soal');

        $course2 = $this->makeCourse();
        $this->makeTest($course2, 'post_test', 2, ['allow_retry' => true]);
        Livewire::actingAs($admin)->test(PostTestManager::class, ['course' => $course2])->assertSee('wajib memakai Bank Soal');
    }
}
