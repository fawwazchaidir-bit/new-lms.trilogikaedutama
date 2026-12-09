<?php

namespace Tests\Feature\Security;

use App\Livewire\Classroom\QuizPlayer;
use App\Models\Lesson;
use App\Models\QuizAnswer;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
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

    public function test_select_option_is_renderless_so_alpine_navigation_is_not_reset(): void
    {
        $method = new \ReflectionMethod(\App\Livewire\Classroom\QuizPlayer::class, 'selectOption');

        $this->assertNotEmpty(
            $method->getAttributes(\Livewire\Attributes\Renderless::class),
            'selectOption harus #[Renderless]: render ulang menimpa tombol Submit di soal terakhir'
        );
    }

    public function test_selecting_an_option_saves_the_answer_but_returns_no_html_to_morph(): void
    {
        $course = $this->makeCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);
        $lesson = $this->makeQuizLesson($course, 3, ['quiz_complete_on' => 'submission']);

        $tab = Livewire::actingAs($student)->test(QuizPlayer::class, ['lesson' => $lesson])->call('startQuiz');
        $this->assertArrayHasKey('html', $tab->effects, 'kontrol: aksi biasa (startQuiz) tetap merender ulang');

        $question = $lesson->questions()->with('options')->first();
        $optionId = $this->quizCorrectOptionId($question);
        $tab->call('selectOption', $question->id, $optionId);

        // Tanpa HTML di respons, Livewire tidak me-morph DOM, jadi tombol Submit buatan Alpine tidak tertimpa.
        $this->assertArrayNotHasKey('html', $tab->effects, 'selectOption tidak boleh mengirim HTML hasil render ulang');
        // Tetap tersimpan di DB (sumber kebenaran untuk submitQuiz) dan di state komponen.
        $this->assertSame($optionId, (int) QuizAnswer::where('question_id', $question->id)->value('selected_option_id'));
        $this->assertSame($optionId, (int) ($tab->get('answers')[$question->id] ?? 0));
    }

    public function test_submit_still_requires_every_answer_after_renderless_select_option(): void
    {
        $course = $this->makeCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);
        $lesson = $this->makeQuizLesson($course, 3, ['quiz_complete_on' => 'submission']);
        $questions = $lesson->questions()->with('options')->get();

        $tab = Livewire::actingAs($student)->test(QuizPlayer::class, ['lesson' => $lesson])->call('startQuiz');
        foreach ($questions->take(2) as $q) {
            $tab->call('selectOption', $q->id, $this->quizCorrectOptionId($q));
        }
        $tab->call('submitQuiz');
        $this->assertFalse($tab->get('submitted'), 'Pengaman C3 tetap berlaku: jawaban belum lengkap tidak boleh dinilai');

        $tab->call('selectOption', $questions->last()->id, $this->quizCorrectOptionId($questions->last()));
        $tab->call('submitQuiz');
        $this->assertTrue($tab->get('submitted'));
        $this->assertTrue($tab->get('passed'));
    }

    public function test_incomplete_submit_reports_missing_questions_without_rerender(): void
    {
        $course = $this->makeCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);
        $lesson = $this->makeQuizLesson($course, 3, ['quiz_complete_on' => 'submission']);
        $questions = $lesson->questions()->with('options')->get();

        $tab = Livewire::actingAs($student)->test(QuizPlayer::class, ['lesson' => $lesson])->call('startQuiz');
        foreach ($questions->take(2) as $q) {
            $tab->call('selectOption', $q->id, $this->quizCorrectOptionId($q));
        }

        $tab->call('submitQuiz');
        $tab->assertDispatched('quiz-answers-missing', ids: [(int) $questions->last()->id]);
        $this->assertArrayNotHasKey('html', $tab->effects, 'penolakan tidak boleh merender ulang (navigasi Alpine ter-reset)');
        $this->assertFalse($tab->get('submitted'));
    }

    public function test_incomplete_submit_reports_every_missing_question_and_ignores_force_submit(): void
    {
        $course = $this->makeCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);
        $lesson = $this->makeQuizLesson($course, 3, ['quiz_complete_on' => 'submission']);
        $allIds = $lesson->questions()->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();

        $tab = Livewire::actingAs($student)->test(QuizPlayer::class, ['lesson' => $lesson])->call('startQuiz');

        foreach ([[], [true]] as $args) {
            // forceSubmit dari client harus diabaikan: tanpa jawaban, ketiga soal dilaporkan belum tersimpan.
            $tab->call('submitQuiz', ...$args);
            $tab->assertDispatched('quiz-answers-missing', function (string $event, array $params) use ($allIds) {
                $ids = collect($params['ids'])->map(fn ($id) => (int) $id)->sort()->values()->all();

                return $ids === $allIds;
            });
            $this->assertFalse($tab->get('submitted'));
        }
    }

    public function test_complete_submit_still_renders_results_and_does_not_report_missing(): void
    {
        $course = $this->makeCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);
        $lesson = $this->makeQuizLesson($course, 3, ['quiz_complete_on' => 'submission']);
        $questions = $lesson->questions()->with('options')->get();

        $tab = Livewire::actingAs($student)->test(QuizPlayer::class, ['lesson' => $lesson])->call('startQuiz');
        foreach ($questions as $q) {
            $tab->call('selectOption', $q->id, $this->quizCorrectOptionId($q));
        }

        $tab->call('submitQuiz');

        // skipRender/dispatch hanya untuk jalur "ada soal belum tersimpan"; submit lengkap harus merender hasil.
        $tab->assertNotDispatched('quiz-answers-missing');
        $this->assertArrayHasKey('html', $tab->effects, 'submit lengkap harus merender layar hasil');
        $this->assertTrue($tab->get('submitted'));
    }

    public function test_submit_button_goes_through_the_alpine_handler_not_a_direct_wire_click(): void
    {
        $course = $this->makeCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);
        $lesson = $this->makeQuizLesson($course, 2, ['quiz_complete_on' => 'submission']);

        $tab = Livewire::actingAs($student)->test(QuizPlayer::class, ['lesson' => $lesson])->call('startQuiz');

        // PR7-R2: Submit memeriksa/mengirim ulang jawaban pending lebih dulu (handler Alpine), bukan langsung wire:click.
        $tab->assertDontSee('wire:click="submitQuiz"', false);
        $tab->assertSee('@click="submit()"', false);
        // Indikator "Memproses..." tetap terikat ke request submitQuiz.
        $tab->assertSee('wire:target="submitQuiz"', false);
    }
    public function test_select_option_holds_a_row_lock_on_the_attempt_for_the_whole_write(): void
    {
        // selectOption yang paralel dengan penilaian: baris attempt harus dikunci (SELECT ... FOR UPDATE) DALAM transaksi yang sama
        // dengan penulisan quiz_answers. Tanpa itu, jawaban bisa berubah SETELAH dinilai (is_correct/skor basi) atau terbentuk
        // baris ganda. Tes ini memeriksa urutan kejadian karena DB tes berbagi satu koneksi (tidak bisa memicu balapan sungguhan);
        // balapan sungguhan diuji lewat docs/pr7-r2/harness-kuis-offline/race.cjs.
        $course = $this->makeCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);
        $lesson = $this->makeQuizLesson($course, 2, ['quiz_complete_on' => 'submission']);
        $question = $lesson->questions()->with('options')->first();
        $tab = Livewire::actingAs($student)->test(QuizPlayer::class, ['lesson' => $lesson])->call('startQuiz');

        $timeline = [];
        DB::listen(function ($query) use (&$timeline) {
            $timeline[] = ['type' => 'query', 'sql' => strtolower($query->sql), 'level' => DB::transactionLevel()];
        });
        Event::listen(TransactionBeginning::class, function () use (&$timeline) {
            $timeline[] = ['type' => 'begin'];
        });
        Event::listen(TransactionCommitted::class, function () use (&$timeline) {
            $timeline[] = ['type' => 'commit'];
        });
        Event::listen(TransactionRolledBack::class, function () use (&$timeline) {
            $timeline[] = ['type' => 'rollback'];
        });
        $base = DB::transactionLevel();

        $tab->call('selectOption', $question->id, $this->quizCorrectOptionId($question));

        $isLock = fn ($e) => $e['type'] === 'query' && str_contains($e['sql'], 'from `quiz_attempts`') && str_contains($e['sql'], 'for update');
        $isWrite = fn ($e) => $e['type'] === 'query' && (str_starts_with($e['sql'], 'insert into `quiz_answers`') || str_starts_with($e['sql'], 'update `quiz_answers`'));

        $lockAt = array_key_first(array_filter($timeline, $isLock));
        $writeAt = array_key_first(array_filter($timeline, $isWrite));

        $this->assertNotNull($lockAt, 'baris attempt harus dikunci (SELECT ... FOR UPDATE) sebelum jawaban ditulis');
        $this->assertNotNull($writeAt, 'jawaban harus tertulis');
        $this->assertLessThan($writeAt, $lockAt, 'kunci diambil SEBELUM menulis jawaban');
        $this->assertGreaterThan($base, $timeline[$lockAt]['level'], 'kunci harus diambil di dalam transaksi (di luar transaksi kunci langsung lepas)');
        $this->assertGreaterThan($base, $timeline[$writeAt]['level'], 'jawaban ditulis di dalam transaksi yang sama');

        $between = array_slice($timeline, $lockAt + 1, $writeAt - $lockAt - 1);
        $this->assertEmpty(
            array_filter($between, fn ($e) => in_array($e['type'], ['commit', 'rollback'], true)),
            'kunci tidak boleh dilepas (commit/rollback) sebelum jawaban ditulis'
        );
        $this->assertSame(1, QuizAnswer::count());
    }

    public function test_alpine_data_of_the_quiz_view_is_constant_across_renders_and_keyed_per_attempt(): void
    {
        // Bila string x-data berubah antar-render (mis. jawaban awal disisipkan di dalamnya), morph membuat objek data Alpine BARU
        // sementara tombol/kartu yang sudah terinisialisasi tetap terikat ke objek LAMA: Submit macet dan layar terbelah.
        // Jadi x-data wajib konstan; nilai server lewat data-*, dan wire:key per attempt membuat ulang subtree saat attempt berganti.
        $course = $this->makeCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);
        $lesson = $this->makeQuizLesson($course, 2, ['quiz_complete_on' => 'submission']);
        $questions = $lesson->questions()->with('options')->get();

        $extract = function (string $html): array {
            $this->assertSame(1, preg_match('/<div\s+wire:key="(quiz-attempt-\d+)"([^>]*?)x-data="([^"]*)"/s', $html, $m), 'elemen kuis dengan wire:key per attempt tidak ditemukan');

            return ['key' => $m[1], 'attrs' => $m[2], 'xdata' => $m[3]];
        };

        $tab = Livewire::actingAs($student)->test(QuizPlayer::class, ['lesson' => $lesson])->call('startQuiz');
        $first = $extract($tab->html());

        foreach ($questions as $q) {
            $tab->call('selectOption', $q->id, $this->quizCorrectOptionId($q));
        }
        $tab->call('$refresh'); // render penuh di tengah kuis dengan jawaban yang sudah ada
        $second = $extract($tab->html());

        $this->assertSame($first['key'], $second['key'], 'attempt yang sama = wire:key yang sama');
        $this->assertSame($first['xdata'], $second['xdata'], 'string x-data tidak boleh berubah antar-render');
        $this->assertNotSame($first['attrs'], $second['attrs'], 'jawaban awal dikirim lewat data-answers (dibaca sekali saat inisialisasi)');
        $this->assertStringNotContainsString((string) $questions[0]->id, $second['xdata'], 'x-data tidak boleh memuat id soal/jawaban dari server');

        // Attempt baru (Coba Lagi) = wire:key lain, jadi Alpine membuat ulang subtree dengan state bersih.
        foreach ($questions as $q) {
            $tab->call('selectOption', $q->id, $this->quizWrongOptionId($q));
        }
        $tab->call('submitQuiz');
        $tab->call('retryQuiz');
        $third = $extract($tab->html());

        $this->assertNotSame($first['key'], $third['key'], 'attempt baru harus punya wire:key berbeda');
        $this->assertSame($first['xdata'], $third['xdata']);
    }
}
