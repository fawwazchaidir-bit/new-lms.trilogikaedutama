<?php

namespace Tests\Feature\Security;

use App\Livewire\Admin\PostTestManager;
use App\Livewire\Classroom\PostTestPlayer;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\PostTest;
use App\Models\PostTestAttempt;
use App\Models\PostTestAttemptQuestion;
use App\Models\PostTestModuleQuota;
use App\Models\PostTestOption;
use App\Models\PostTestQuestion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * docs/SPEK-BANK-SOAL-PER-UK.md: tiap percobaan mengambil soal acak dari tiap Unit Kompetensi (UK = modul kursus).
 */
class BankSoalPerUkTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    /** @return array{0:Course,1:PostTest,2:array<int,CourseModule>} */
    private function setupBank(array $poolPerModule, array $testAttrs = []): array
    {
        $course = $this->makeCourse();
        $test = $this->makeTest($course, 'post_test', 0, array_merge(['allow_retry' => true], $testAttrs));

        $modules = [];
        foreach ($poolPerModule as $i => $count) {
            $module = CourseModule::factory()->create(['course_id' => $course->id, 'order' => $i + 1, 'title' => 'UK ' . ($i + 1)]);
            $modules[] = $module;
            $this->addQuestions($test, $count, $module->id);
        }

        return [$course, $test->fresh(), $modules];
    }

    private function addQuestions(PostTest $test, int $count, ?int $moduleId): void
    {
        $order = (int) $test->questions()->max('order');
        for ($i = 1; $i <= $count; $i++) {
            $q = PostTestQuestion::create([
                'post_test_id' => $test->id,
                'course_module_id' => $moduleId,
                'question_text' => 'Soal ' . ($moduleId ?? 'x') . '-' . (++$order),
                'order' => $order,
                'point' => 1,
            ]);
            foreach ([true, false, false] as $n => $correct) {
                PostTestOption::create(['post_test_question_id' => $q->id, 'option_text' => "Opsi {$n}", 'is_correct' => $correct, 'order' => $n + 1]);
            }
        }
    }

    private function newAttempt(PostTest $test, $user): PostTestAttempt
    {
        return PostTestAttempt::create(['user_id' => $user->id, 'post_test_id' => $test->id, 'started_at' => now()]);
    }

    private function drawnIds(PostTest $test, $user): array
    {
        $attempt = $this->newAttempt($test, $user);
        $test->generateQuestionsForAttempt($attempt);

        return PostTestAttemptQuestion::where('attempt_id', $attempt->id)->pluck('question_id')->sort()->values()->all();
    }

    public function test_three_modules_of_ten_give_seven_per_module_each_attempt(): void
    {
        [$course, $test, $modules] = $this->setupBank([10, 10, 10]);
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        Livewire::actingAs($student)->test(PostTestPlayer::class, ['postTest' => $test])->call('startAttempt');

        $attempt = PostTestAttempt::firstOrFail();
        $ids = PostTestAttemptQuestion::where('attempt_id', $attempt->id)->pluck('question_id');
        $this->assertCount(21, $ids);

        foreach ($modules as $m) {
            $this->assertSame(7, PostTestQuestion::whereIn('id', $ids)->where('course_module_id', $m->id)->count());
        }
        $this->assertSame(21, $test->questionsPerAttempt());
    }

    public function test_single_question_module_always_appears_and_every_module_is_covered(): void
    {
        [, $test, $modules] = $this->setupBank([1, 2, 10]);
        $student = $this->makeUser('student');

        for ($i = 0; $i < 15; $i++) {
            $ids = $this->drawnIds($test, $student);
            foreach ($modules as $m) {
                $this->assertGreaterThanOrEqual(1, PostTestQuestion::whereIn('id', $ids)->where('course_module_id', $m->id)->count());
            }
            $this->assertSame(1, PostTestQuestion::whereIn('id', $ids)->where('course_module_id', $modules[0]->id)->count());
            $this->assertSame(1, PostTestQuestion::whereIn('id', $ids)->where('course_module_id', $modules[1]->id)->count(), '2 soal -> ambil 1');
        }
    }

    public function test_auto_quota_formula(): void
    {
        $this->assertSame(0, PostTest::autoModuleQuota(0, true));
        $this->assertSame(1, PostTest::autoModuleQuota(1, true));
        $this->assertSame(1, PostTest::autoModuleQuota(2, true));
        $this->assertSame(2, PostTest::autoModuleQuota(3, true));
        $this->assertSame(7, PostTest::autoModuleQuota(10, true));
        $this->assertSame(10, PostTest::autoModuleQuota(10, false), 'Tanpa opsi ulang: semua soal UK');
    }

    public function test_manual_quota_is_used_exactly(): void
    {
        [, $test, $modules] = $this->setupBank([10, 10]);
        PostTestModuleQuota::create(['post_test_id' => $test->id, 'course_module_id' => $modules[0]->id, 'questions_count' => 5]);
        $student = $this->makeUser('student');

        for ($i = 0; $i < 5; $i++) {
            $ids = $this->drawnIds($test->fresh(), $student);
            $this->assertSame(5, PostTestQuestion::whereIn('id', $ids)->where('course_module_id', $modules[0]->id)->count());
            $this->assertSame(7, PostTestQuestion::whereIn('id', $ids)->where('course_module_id', $modules[1]->id)->count());
        }
    }

    public function test_two_attempts_differ_across_fifty_draws(): void
    {
        [, $test] = $this->setupBank([10, 10, 10]);
        $student = $this->makeUser('student');

        $sets = [];
        for ($i = 0; $i < 50; $i++) {
            $sets[implode(',', $this->drawnIds($test, $student))] = true;
        }

        $this->assertGreaterThan(1, count($sets), 'Percobaan harus mendapat kombinasi soal berbeda');
    }

    public function test_unmapped_questions_are_still_shown_and_graded(): void
    {
        [$course, $test, $modules] = $this->setupBank([4, 4]);
        $this->addQuestions($test, 2, null);
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        $c = Livewire::actingAs($student)->test(PostTestPlayer::class, ['postTest' => $test->fresh()])->call('startAttempt');
        $attempt = PostTestAttempt::firstOrFail();
        $questions = $test->getLockedQuestionsForAttempt($attempt);

        // 3 + 3 dari UK, 2 tanpa UK (selalu ikut semua)
        $this->assertCount(8, $questions);
        $this->assertSame(2, $questions->whereNull('course_module_id')->count());

        foreach ($questions as $q) {
            $c->call('selectOption', $q->id, $this->correctOptionId($q));
        }
        $c->call('submitPostTest');

        $attempt->refresh();
        $this->assertEquals(100, $attempt->score);
        $this->assertTrue((bool) $attempt->passed);
    }

    public function test_changing_module_or_quota_after_start_does_not_change_attempt_snapshot(): void
    {
        [, $test, $modules] = $this->setupBank([6, 6]);
        $student = $this->makeUser('student');
        $attempt = $this->newAttempt($test, $student);
        $test->generateQuestionsForAttempt($attempt);
        $before = PostTestAttemptQuestion::where('attempt_id', $attempt->id)->orderBy('display_order')->pluck('question_id')->all();

        // admin memindahkan semua soal + mengubah kuota
        PostTestQuestion::where('post_test_id', $test->id)->update(['course_module_id' => $modules[1]->id]);
        PostTestModuleQuota::create(['post_test_id' => $test->id, 'course_module_id' => $modules[1]->id, 'questions_count' => 2]);

        $after = $test->fresh()->getLockedQuestionsForAttempt($attempt)->pluck('id')->all();
        $this->assertSame($before, $after);
        $this->assertCount(10, $before); // 5 + 5 (ceil(6*0.7)=5) sesuai aturan saat attempt dibuat
    }

    public function test_legacy_mode_without_mapping_is_unchanged(): void
    {
        $course = $this->makeCourse();
        $test = $this->makeTest($course, 'post_test', 10, ['allow_retry' => true]);
        $student = $this->makeUser('student');

        $this->assertCount(7, $this->drawnIds($test, $student), 'Tanpa pemetaan & tanpa angka manual: fallback otomatis ~70% (kebijakan BNSP)');

        $test->update(['random_questions_count' => 6]);
        $this->assertCount(6, $this->drawnIds($test->fresh(), $student));
    }

    public function test_import_rejects_module_from_another_course(): void
    {
        [$course, $test, $modules] = $this->setupBank([2]);
        $otherCourse = $this->makeCourse();
        $foreign = CourseModule::factory()->create(['course_id' => $otherCourse->id]);
        $admin = $this->makeUser('admin');
        $bulk = "1. Apa?\nA. Satu*\nB. Dua\nC. Tiga";

        Livewire::actingAs($admin)->test(PostTestManager::class, ['course' => $course])
            ->set('bulkText', $bulk)->set('bulkModuleId', $foreign->id)
            ->call('processBulkImport')
            ->assertHasErrors(['bulkModuleId']);
        $this->assertSame(2, $test->questions()->count());

        Livewire::actingAs($admin)->test(PostTestManager::class, ['course' => $course])
            ->set('bulkText', $bulk)->set('bulkModuleId', null)
            ->call('processBulkImport')
            ->assertHasErrors(['bulkModuleId']);

        Livewire::actingAs($admin)->test(PostTestManager::class, ['course' => $course])
            ->set('bulkText', $bulk)->set('bulkModuleId', $modules[0]->id)
            ->call('processBulkImport')
            ->assertHasNoErrors();
        $this->assertSame(1, $test->questions()->where('course_module_id', $modules[0]->id)->where('question_text', 'Apa?')->count());
    }

    public function test_single_question_form_requires_and_validates_module(): void
    {
        [$course, $test, $modules] = $this->setupBank([2]);
        $foreign = CourseModule::factory()->create(['course_id' => $this->makeCourse()->id]);
        $admin = $this->makeUser('admin');

        $form = fn () => Livewire::actingAs($admin)->test(PostTestManager::class, ['course' => $course])
            ->call('openQuestionModal')
            ->set('questionText', 'Soal baru')
            ->set('options', [['id' => null, 'text' => 'A'], ['id' => null, 'text' => 'B']]);

        $form()->set('questionModuleId', null)->call('saveQuestion')->assertHasErrors(['questionModuleId']);
        $form()->set('questionModuleId', $foreign->id)->call('saveQuestion')->assertHasErrors(['questionModuleId']);
        $this->assertSame(0, PostTestQuestion::where('question_text', 'Soal baru')->count());

        $form()->set('questionModuleId', $modules[0]->id)->call('saveQuestion')->assertHasNoErrors();
        $this->assertSame($modules[0]->id, (int) PostTestQuestion::where('question_text', 'Soal baru')->value('course_module_id'));
    }

    public function test_bulk_move_only_touches_own_questions_and_own_modules(): void
    {
        [$course, $test, $modules] = $this->setupBank([2, 2]);
        [, $otherTest, $otherModules] = $this->setupBank([2]);
        $admin = $this->makeUser('admin');
        $own = $test->questions()->where('course_module_id', $modules[0]->id)->pluck('id')->all();
        $foreignQuestion = $otherTest->questions()->first();

        $c = Livewire::actingAs($admin)->test(PostTestManager::class, ['course' => $course])
            ->set('selectedQuestionIds', array_merge($own, [$foreignQuestion->id]))
            ->set('moveTargetModuleId', $modules[1]->id)
            ->call('moveSelectedQuestions');

        $this->assertSame(0, $test->questions()->where('course_module_id', $modules[0]->id)->count());
        $this->assertSame(4, $test->questions()->where('course_module_id', $modules[1]->id)->count());
        $this->assertSame($otherModules[0]->id, (int) $foreignQuestion->fresh()->course_module_id, 'Soal Post-Test lain tidak boleh berubah');

        $c->set('selectedQuestionIds', $own)->set('moveTargetModuleId', $otherModules[0]->id)->call('moveSelectedQuestions');
        $this->assertSame(4, $test->questions()->where('course_module_id', $modules[1]->id)->count(), 'UK kursus lain ditolak');
    }

    public function test_quota_save_validates_range_and_ownership(): void
    {
        [$course, $test, $modules] = $this->setupBank([5]);
        $foreign = CourseModule::factory()->create(['course_id' => $this->makeCourse()->id]);
        $admin = $this->makeUser('admin');
        $c = Livewire::actingAs($admin)->test(PostTestManager::class, ['course' => $course]);

        $c->set("quotaInputs.{$modules[0]->id}", 6)->call('saveQuota', $modules[0]->id)->assertHasErrors();
        $this->assertSame(0, PostTestModuleQuota::count());

        $c->set("quotaInputs.{$modules[0]->id}", 3)->call('saveQuota', $modules[0]->id);
        $this->assertSame(3, (int) PostTestModuleQuota::value('questions_count'));

        $c->call('saveQuota', $foreign->id);
        $this->assertSame(1, PostTestModuleQuota::count());

        $c->set("quotaInputs.{$modules[0]->id}", '')->call('saveQuota', $modules[0]->id);
        $this->assertSame(0, PostTestModuleQuota::count(), 'Kosong = kembali ke otomatis');
    }

    public function test_cannot_delete_or_edit_question_of_another_post_test(): void
    {
        [$course] = $this->setupBank([2]);
        [, $otherTest] = $this->setupBank([2]);
        $victim = $otherTest->questions()->first();
        $admin = $this->makeUser('admin');

        $c = Livewire::actingAs($admin)->test(PostTestManager::class, ['course' => $course]);
        $c->call('deleteQuestion', $victim->id);
        $this->assertNotNull(PostTestQuestion::find($victim->id));

        $c->call('openQuestionModal', $victim->id);
        $this->assertNull($c->get('editingQuestionId'));
    }

    public function test_other_instructor_cannot_open_manager(): void
    {
        [$course] = $this->setupBank([2]);
        $stranger = $this->makeUser('instructor');

        Livewire::actingAs($stranger)->test(PostTestManager::class, ['course' => $course])->assertForbidden();
    }

    public function test_manager_flags_empty_and_unmapped_modules(): void
    {
        [$course, $test] = $this->setupBank([3]);
        CourseModule::factory()->create(['course_id' => $course->id, 'order' => 9, 'title' => 'UK Kosong']);
        $this->addQuestions($test, 1, null);
        $admin = $this->makeUser('admin');

        Livewire::actingAs($admin)->test(PostTestManager::class, ['course' => $course])
            ->assertSee('belum punya soal')
            ->assertSee('UK Kosong')
            ->assertSee('belum dipetakan ke Unit Kompetensi');
    }

    public function test_module_scores_are_computed_from_snapshot_and_shown_without_answer_key(): void
    {
        [$course, $test, $modules] = $this->setupBank([4, 4]);
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        $c = Livewire::actingAs($student)->test(PostTestPlayer::class, ['postTest' => $test])->call('startAttempt');
        $attempt = PostTestAttempt::firstOrFail();

        // UK 1 dijawab benar semua, UK 2 salah semua
        foreach ($test->getLockedQuestionsForAttempt($attempt) as $q) {
            $c->call('selectOption', $q->id, $q->course_module_id === $modules[0]->id ? $this->correctOptionId($q) : $this->wrongOptionId($q));
        }
        $c->call('submitPostTest');

        $rows = collect(PostTestAttempt::moduleScoresFor([$attempt->id])[$attempt->id])->keyBy('module_id');
        $this->assertEquals(100, $rows[$modules[0]->id]['percent']);
        $this->assertEquals(0, $rows[$modules[1]->id]['percent']);
        $this->assertSame(3, $rows[$modules[0]->id]['total']);

        $c->assertSee('Hasil per Unit Kompetensi')->assertSee('UK 1')->assertSee('UK 2');
    }

    public function test_legacy_attempt_without_modules_shows_no_module_breakdown(): void
    {
        $course = $this->makeCourse();
        $test = $this->makeTest($course, 'post_test', 4);
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        $c = Livewire::actingAs($student)->test(PostTestPlayer::class, ['postTest' => $test])->call('startAttempt');
        $c->call('submitPostTest');

        $c->assertDontSee('Hasil per Unit Kompetensi');
    }

    public function test_grade_viewer_shows_module_scores_for_admin(): void
    {
        [$course, $test, $modules] = $this->setupBank([4, 4]);
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        $c = Livewire::actingAs($student)->test(PostTestPlayer::class, ['postTest' => $test])->call('startAttempt');
        $attempt = PostTestAttempt::firstOrFail();
        foreach ($test->getLockedQuestionsForAttempt($attempt) as $q) {
            $c->call('selectOption', $q->id, $this->correctOptionId($q));
        }
        $c->call('submitPostTest');

        $admin = $this->makeUser('admin');
        Livewire::actingAs($admin)->test(\App\Livewire\Admin\CourseGradeViewer::class, ['course' => $course])
            ->assertStatus(200)
            ->assertSee('UK 1 100%')
            ->assertSee('UK 2 100%');
    }

    // ------------------------------------------------------------------ Tindak lanjut review adversarial

    public function test_unmapped_retryable_post_test_attempts_do_not_repeat_the_same_set(): void
    {
        $course = $this->makeCourse();
        $test = $this->makeTest($course, 'post_test', 10, ['allow_retry' => true]);

        for ($i = 0; $i < 20; $i++) {
            $student = $this->makeUser('student');
            $a = $this->drawnIds($test, $student);
            $b = $this->drawnIds($test, $student);
            $this->assertNotSame($a, $b, 'Percobaan ke-2 harus berbeda dari ke-1 (bank 10, kuota 7)');
            $unseen = array_diff($test->questions()->pluck('id')->all(), $a);
            $this->assertSame([], array_diff($unseen, $b), 'Soal yang belum pernah muncul harus masuk percobaan ke-2');
        }
    }

    public function test_second_attempt_prefers_unseen_questions_per_module_on_small_pools(): void
    {
        [, $test] = $this->setupBank([2, 2, 3]); // kuota 1/1/2

        for ($i = 0; $i < 30; $i++) {
            $student = $this->makeUser('student');
            $first = $this->drawnIds($test, $student);
            $second = $this->drawnIds($test, $student);
            $this->assertNotSame($first, $second, 'Dua percobaan beruntun tidak boleh identik');
        }
    }

    public function test_no_auto_bank_when_only_one_attempt_is_allowed(): void
    {
        $course = $this->makeCourse();
        $test = $this->makeTest($course, 'post_test', 10, ['allow_retry' => true, 'max_attempts' => 1]);
        $this->assertNull($test->effectiveBankCount());
        $this->assertSame(1, $test->maxAttempts());
        $this->assertSame(10, PostTest::autoModuleQuota(10, false));

        [, $mapped] = $this->setupBank([10], ['max_attempts' => 1]);
        $this->assertSame(10, $mapped->questionsPerAttempt());
    }

    public function test_manual_quota_larger_than_pool_falls_back_to_auto(): void
    {
        [, $test, $modules] = $this->setupBank([10]);
        PostTestModuleQuota::create(['post_test_id' => $test->id, 'course_module_id' => $modules[0]->id, 'questions_count' => 8]);
        $this->assertSame(8, $test->fresh()->moduleQuotaPlan()[0]['quota']);

        // 4 soal dipindahkan/dihapus sehingga pool = 6 < kuota manual 8
        $test->questions()->reorder()->orderBy('id')->limit(4)->get()->each->delete();
        $row = $test->fresh()->moduleQuotaPlan()[0];
        $this->assertSame(6, $row['pool']);
        $this->assertSame(5, $row['quota'], 'Kuota otomatis ceil(6*0.7)=5');
        $this->assertFalse($row['manual']);
    }

    public function test_module_scores_are_frozen_in_snapshot_after_questions_move_or_module_is_deleted(): void
    {
        [$course, $test, $modules] = $this->setupBank([4, 4]);
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        $c = Livewire::actingAs($student)->test(PostTestPlayer::class, ['postTest' => $test])->call('startAttempt');
        $attempt = PostTestAttempt::firstOrFail();
        foreach ($test->getLockedQuestionsForAttempt($attempt) as $q) {
            $c->call('selectOption', $q->id, $q->course_module_id === $modules[0]->id ? $this->correctOptionId($q) : $this->wrongOptionId($q));
        }
        $c->call('submitPostTest');

        $before = collect(PostTestAttempt::moduleScoresFor([$attempt->id])[$attempt->id])->keyBy('module_id')->all();

        // admin memindahkan semua soal ke UK 2, mengubah poin, lalu menghapus UK 1 (di DB langsung)
        PostTestQuestion::where('post_test_id', $test->id)->update(['course_module_id' => $modules[1]->id, 'point' => 5]);
        $modules[0]->delete();

        $after = collect(PostTestAttempt::moduleScoresFor([$attempt->id])[$attempt->id])->keyBy('module_id')->all();
        $this->assertEquals($before, $after);
        $this->assertSame('UK 1', $after[$modules[0]->id]['title'], 'Judul UK dibekukan walau modul dihapus');
    }

    public function test_legacy_snapshot_without_module_is_not_broken_down(): void
    {
        [$course, $test, $modules] = $this->setupBank([3, 3]);
        $student = $this->makeUser('student');
        $attempt = $this->newAttempt($test, $student);
        foreach ($test->questions as $q) {
            PostTestAttemptQuestion::create(['attempt_id' => $attempt->id, 'question_id' => $q->id, 'display_order' => $q->order]);
        }

        $rows = PostTestAttempt::moduleScoresFor([$attempt->id])[$attempt->id];
        $this->assertCount(1, $rows);
        $this->assertSame(0, $rows[0]['module_id']);
    }

    public function test_failed_attempt_hides_answer_key_but_passed_attempt_shows_it(): void
    {
        $course = $this->makeCourse();
        $test = $this->makeTest($course, 'post_test', 6, ['allow_retry' => true]);
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        $c = Livewire::actingAs($student)->test(PostTestPlayer::class, ['postTest' => $test])->call('startAttempt');
        $attempt = PostTestAttempt::firstOrFail();
        foreach ($test->getLockedQuestionsForAttempt($attempt) as $q) {
            $c->call('selectOption', $q->id, $this->wrongOptionId($q));
        }
        $c->call('submitPostTest');
        $c->assertSet('passed', false)->assertDontSee('Review Jawaban')->assertSee('Rincian jawaban benar/salah per soal dibuka setelah Anda lulus');

        $c->call('retryPostTest')->call('startAttempt');
        $attempt2 = PostTestAttempt::whereNull('completed_at')->firstOrFail();
        foreach ($test->getLockedQuestionsForAttempt($attempt2) as $q) {
            $c->call('selectOption', $q->id, $this->correctOptionId($q));
        }
        $c->call('submitPostTest');
        $c->assertSet('passed', true)->assertSee('Review Jawaban');
    }

    public function test_start_screen_shows_questions_per_attempt_not_bank_size(): void
    {
        [$course, $test] = $this->setupBank([10, 10, 10]);
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        Livewire::actingAs($student)->test(PostTestPlayer::class, ['postTest' => $test])
            ->assertSee('21 soal pilihan ganda')->assertDontSee('30 soal pilihan ganda');
    }

    public function test_grade_viewer_is_forbidden_for_other_instructor_and_recalculate_is_limited_to_enrolled(): void
    {
        [$course] = $this->setupBank([2]);
        $stranger = $this->makeUser('instructor');
        Livewire::actingAs($stranger)->test(\App\Livewire\Admin\CourseGradeViewer::class, ['course' => $course])->assertForbidden();

        $admin = $this->makeUser('admin');
        $outsider = $this->makeUser('student');
        Livewire::actingAs($admin)->test(\App\Livewire\Admin\CourseGradeViewer::class, ['course' => $course])
            ->call('recalculateOne', $outsider->id);
        $this->assertSame(0, \App\Models\CourseGrade::where('user_id', $outsider->id)->count());

        $owner = $course->instructor;
        Livewire::actingAs($owner)->test(\App\Livewire\Admin\CourseGradeViewer::class, ['course' => $course])->assertOk();
    }

    public function test_editing_unmapped_legacy_question_does_not_force_module_or_activate_module_bank(): void
    {
        $course = $this->makeCourse();
        $module = CourseModule::factory()->create(['course_id' => $course->id]);
        $test = $this->makeTest($course, 'post_test', 5, ['allow_retry' => true, 'random_questions_count' => 3]);
        $question = $test->questions()->first();
        $admin = $this->makeUser('admin');

        Livewire::actingAs($admin)->test(PostTestManager::class, ['course' => $course])
            ->call('openQuestionModal', $question->id)
            ->set('questionText', 'Soal diperbaiki')
            ->call('saveQuestion')
            ->assertHasNoErrors();

        $this->assertNull($question->fresh()->course_module_id);
        $this->assertSame('Soal diperbaiki', $question->fresh()->question_text);
        $this->assertFalse($test->fresh()->usesModuleBank());
        $this->assertSame(3, $test->fresh()->effectiveBankCount());

        // Soal BARU tetap wajib memilih UK
        Livewire::actingAs($admin)->test(PostTestManager::class, ['course' => $course])
            ->call('openQuestionModal')->set('questionText', 'Baru')
            ->set('options', [['id' => null, 'text' => 'A'], ['id' => null, 'text' => 'B']])
            ->call('saveQuestion')->assertHasErrors(['questionModuleId']);
    }

    public function test_move_requires_explicit_target_and_none_unmaps(): void
    {
        [$course, $test, $modules] = $this->setupBank([2]);
        $admin = $this->makeUser('admin');
        $ids = $test->questions()->pluck('id')->all();

        $c = Livewire::actingAs($admin)->test(PostTestManager::class, ['course' => $course])
            ->set('selectedQuestionIds', $ids)->set('moveTargetModuleId', '')->call('moveSelectedQuestions');
        $this->assertSame(2, $test->questions()->where('course_module_id', $modules[0]->id)->count(), 'Tanpa tujuan: tidak ada yang berubah');

        $c->set('selectedQuestionIds', $ids)->set('moveTargetModuleId', 'none')->call('moveSelectedQuestions');
        $this->assertSame(0, $test->questions()->whereNotNull('course_module_id')->count());
    }

    public function test_stale_manual_quota_is_pruned_when_pool_shrinks(): void
    {
        [$course, $test, $modules] = $this->setupBank([5]);
        PostTestModuleQuota::create(['post_test_id' => $test->id, 'course_module_id' => $modules[0]->id, 'questions_count' => 5]);
        $admin = $this->makeUser('admin');
        $victim = $test->questions()->first();

        Livewire::actingAs($admin)->test(PostTestManager::class, ['course' => $course])->call('deleteQuestion', $victim->id);

        $this->assertSame(0, PostTestModuleQuota::count());
    }

    public function test_cannot_delete_module_that_still_has_bank_questions(): void
    {
        [$course, $test, $modules] = $this->setupBank([2, 0]);
        $admin = $this->makeUser('admin');

        Livewire::actingAs($admin)->test(\App\Livewire\Admin\CourseCurriculum::class, ['course' => $course])
            ->call('deleteModule', $modules[0]->id);
        $this->assertNotNull(CourseModule::find($modules[0]->id));

        Livewire::actingAs($admin)->test(\App\Livewire\Admin\CourseCurriculum::class, ['course' => $course])
            ->call('deleteModule', $modules[1]->id);
        $this->assertNull(CourseModule::find($modules[1]->id), 'UK kosong boleh dihapus');

        // modul milik kursus lain tidak bisa dihapus lewat kursus ini
        $foreign = CourseModule::factory()->create(['course_id' => $this->makeCourse()->id]);
        Livewire::actingAs($admin)->test(\App\Livewire\Admin\CourseCurriculum::class, ['course' => $course])
            ->call('deleteModule', $foreign->id);
        $this->assertNotNull(CourseModule::find($foreign->id));
    }

    public function test_idor_regressions_in_manager_are_covered(): void
    {
        [$course, $test, $modules] = $this->setupBank([2]);
        [, $otherTest, $otherModules] = $this->setupBank([2]);
        $victim = $otherTest->questions()->first();
        $admin = $this->makeUser('admin');

        // edit lewat editingQuestionId yang dimanipulasi
        Livewire::actingAs($admin)->test(PostTestManager::class, ['course' => $course])
            ->set('editingQuestionId', $victim->id)
            ->set('questionText', 'DITIMPA')
            ->set('questionModuleId', $modules[0]->id)
            ->set('options', [['id' => null, 'text' => 'A'], ['id' => null, 'text' => 'B']])
            ->call('saveQuestion');
        $this->assertNotSame('DITIMPA', $victim->fresh()->question_text);
        $this->assertSame($otherModules[0]->id, (int) $victim->fresh()->course_module_id);

        // updateQuestionOrder dengan ID asing
        $orderBefore = $victim->order;
        Livewire::actingAs($admin)->test(PostTestManager::class, ['course' => $course])
            ->call('updateQuestionOrder', [$victim->id]);
        $this->assertSame($orderBefore, $victim->fresh()->order);

        // kuota untuk UK asing diabaikan, nilai non-angka / desimal / negatif ditolak
        $c = Livewire::actingAs($admin)->test(PostTestManager::class, ['course' => $course]);
        $c->set("quotaInputs.{$otherModules[0]->id}", 1)->call('saveQuota', $otherModules[0]->id);
        $this->assertSame(0, PostTestModuleQuota::count());
        foreach (['0', '2.5', '-1', 'abc', '3'] as $bad) {
            $c->set("quotaInputs.{$modules[0]->id}", $bad)->call('saveQuota', $modules[0]->id);
        }
        $this->assertSame(0, PostTestModuleQuota::count(), 'Pool = 2: semua nilai tadi tidak valid');
        $c->set("quotaInputs.{$modules[0]->id}", 2)->call('saveQuota', $modules[0]->id);
        $this->assertSame(2, (int) PostTestModuleQuota::value('questions_count'), 'k == pool valid');
    }

    // ------------------------------------------------------------------ G1-R1

    public function test_course_with_modules_but_unmapped_questions_gets_all_questions_not_random_cross_uk(): void
    {
        $course = $this->makeCourse();
        foreach ([1, 2, 3] as $i) {
            CourseModule::factory()->create(['course_id' => $course->id, 'order' => $i]);
        }
        $test = $this->makeTest($course, 'post_test', 30, ['allow_retry' => true]);
        $student = $this->makeUser('student');

        $this->assertNull($test->effectiveBankCount(), 'Kursus ber-UK yang belum dipetakan: tidak ada acak otomatis lintas-UK');
        $this->assertSame(30, $test->questionsPerAttempt());
        $this->assertCount(30, $this->drawnIds($test, $student));
        $this->assertCount(30, $this->drawnIds($test, $student));
    }

    public function test_course_with_modules_unmapped_still_honors_manual_count(): void
    {
        $course = $this->makeCourse();
        CourseModule::factory()->create(['course_id' => $course->id]);
        $test = $this->makeTest($course, 'post_test', 30, ['allow_retry' => true, 'random_questions_count' => 20]);

        $this->assertSame(20, $test->effectiveBankCount(), 'Angka manual admin tetap dihormati');
    }

    public function test_course_without_modules_keeps_auto_bank(): void
    {
        $test = $this->makeTest($this->makeCourse(), 'post_test', 30, ['allow_retry' => true]);

        $this->assertSame(21, $test->effectiveBankCount());
    }

    public function test_after_mapping_every_module_is_represented_per_attempt(): void
    {
        $course = $this->makeCourse();
        $modules = collect([1, 2, 3])->map(fn ($i) => CourseModule::factory()->create(['course_id' => $course->id, 'order' => $i]));
        $test = $this->makeTest($course, 'post_test', 0, ['allow_retry' => true]);
        $this->addQuestions($test, 3, $modules[0]->id);
        $this->addQuestions($test, 12, $modules[1]->id);
        $this->addQuestions($test, 15, $modules[2]->id);
        $student = $this->makeUser('student');

        for ($i = 0; $i < 100; $i++) {
            $ids = $this->drawnIds($test->fresh(), $student);
            foreach ($modules as $m) {
                $this->assertGreaterThanOrEqual(1, PostTestQuestion::whereIn('id', $ids)->where('course_module_id', $m->id)->count(), 'UK kecil tidak boleh hilang');
            }
        }
    }
}
