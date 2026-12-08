<?php

namespace Tests\Feature\Security;

use App\Livewire\Classroom\QuizPlayer;
use App\Models\Lesson;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleRequests\HandleRequests;
use Tests\TestCase;

/**
 * PR7-R2 (Celah 1): request Livewire yang menggabungkan beberapa call.
 *
 * selectOption() ber-#[Renderless]; flag skipRender di Livewire berlaku untuk SELURUH request. Klien Livewire
 * menggabungkan call ke satu request bila sudah ada request berjalan, jadi [selectOption, submitQuiz] atau
 * [submitQuiz, selectOption] bisa terkirim sebagai satu request. Penilaian di server TERJADI, tetapi bila HTML hasil
 * tidak dirender layar peserta macet di kuis. Tes di sini memukul endpoint /livewire/update SUNGGUHAN dengan satu
 * payload berisi beberapa call (Livewire::test hanya mengirim satu call per request, jadi tidak cukup).
 */
class QuizRenderAfterGradingTest extends TestCase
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

    private function started(Lesson $lesson): Testable
    {
        return Livewire::actingAs($this->student)->test(QuizPlayer::class, ['lesson' => $lesson])->call('startQuiz');
    }

    private function quiz(int $n = 3, array $attributes = []): Lesson
    {
        return $this->makeQuizLesson($this->course, $n, array_merge(['quiz_complete_on' => 'submission'], $attributes));
    }

    private function correct(\App\Models\Question $q): int
    {
        return $this->quizCorrectOptionId($q);
    }

    /** Susun call seperti klien Livewire: [['path'=>'','method'=>..., 'params'=>[...]], ...]. */
    private function lwCall(string $method, array $params = []): array
    {
        return ['path' => '', 'method' => $method, 'params' => $params];
    }

    /**
     * Kirim SATU request ke endpoint /livewire/update dengan snapshot terakhir tab dan daftar call apa adanya.
     *
     * @return array{effects: array, data: array}
     */
    private function updateRequest(Testable $tab, array $calls): array
    {
        $response = $this->actingAs($this->student)->postJson(
            app(HandleRequests::class)->getUpdateUri(),
            ['components' => [['snapshot' => json_encode($tab->snapshot), 'updates' => [], 'calls' => $calls]]],
            ['X-Livewire' => '']
        );
        $response->assertOk();
        $component = $response->json('components.0');

        return ['effects' => $component['effects'], 'data' => json_decode($component['snapshot'], true)['data']];
    }

    private function attempt(Lesson $lesson): QuizAttempt
    {
        return QuizAttempt::where('user_id', $this->student->id)->where('lesson_id', $lesson->id)->latest('id')->firstOrFail();
    }

    private function dispatchedNames(array $effects): array
    {
        return array_column($effects['dispatches'] ?? [], 'name');
    }

    // ---------------------------------------------------------------- Celah 1: penilaian harus selalu dirender

    public function test_combined_select_option_then_submit_request_renders_the_result(): void
    {
        $lesson = $this->quiz(3);
        $questions = $lesson->questions()->with('options')->get();
        $tab = $this->started($lesson);
        foreach ($questions->take(2) as $q) {
            $tab->call('selectOption', $q->id, $this->correct($q));
        }
        $last = $questions->last();

        $r = $this->updateRequest($tab, [
            $this->lwCall('selectOption', [$last->id, $this->correct($last)]),
            $this->lwCall('submitQuiz'),
        ]);

        $this->assertNotNull($this->attempt($lesson)->completed_at, 'penilaian tetap terjadi di server');
        $this->assertNotEmpty($r['effects']['html'] ?? null, '[selectOption, submitQuiz]: hasil penilaian WAJIB dirender (skipRender dari selectOption tidak boleh menelannya)');
        $this->assertStringContainsString('Selamat', $r['effects']['html']);
        $this->assertTrue($r['data']['submitted']);
        $this->assertContains('quiz-submitted', $this->dispatchedNames($r['effects']));
    }

    public function test_combined_submit_then_select_option_request_renders_the_result(): void
    {
        $lesson = $this->quiz(3);
        $questions = $lesson->questions()->with('options')->get();
        $tab = $this->started($lesson);
        foreach ($questions as $q) {
            $tab->call('selectOption', $q->id, $this->correct($q));
        }
        $first = $questions->first();

        $r = $this->updateRequest($tab, [
            $this->lwCall('submitQuiz'),
            $this->lwCall('selectOption', [$first->id, $this->quizWrongOptionId($first)]), // call Renderless SESUDAH penilaian
        ]);

        $this->assertNotNull($this->attempt($lesson)->completed_at);
        $this->assertNotEmpty($r['effects']['html'] ?? null, '[submitQuiz, selectOption]: skipRender dari call yang datang belakangan tidak boleh menelan render hasil');
        $this->assertTrue($r['data']['submitted']);
        $this->assertSame(
            $this->correct($first),
            (int) QuizAnswer::where('attempt_id', $this->attempt($lesson)->id)->where('question_id', $first->id)->value('selected_option_id'),
            'selectOption sesudah penilaian tidak boleh mengubah jawaban'
        );
    }

    public function test_many_renderless_calls_around_grading_still_render_the_result(): void
    {
        $lesson = $this->quiz(2);
        $questions = $lesson->questions()->with('options')->get();
        $tab = $this->started($lesson);
        $tab->call('selectOption', $questions[0]->id, $this->correct($questions[0]));

        $r = $this->updateRequest($tab, [
            $this->lwCall('selectOption', [$questions[1]->id, $this->correct($questions[1])]),
            $this->lwCall('submitQuiz'),
            $this->lwCall('selectOption', [$questions[0]->id, $this->correct($questions[0])]),
            $this->lwCall('selectOption', [$questions[1]->id, $this->correct($questions[1])]),
        ]);

        $this->assertNotEmpty($r['effects']['html'] ?? null);
        $this->assertTrue($r['data']['submitted']);
    }

    public function test_combined_select_option_then_time_expired_request_renders_the_result(): void
    {
        $lesson = $this->quiz(2, ['quiz_time_limit' => 10]);
        $questions = $lesson->questions()->with('options')->get();
        $tab = $this->started($lesson);
        $tab->call('selectOption', $questions[0]->id, $this->correct($questions[0]));
        $this->attempt($lesson)->update(['started_at' => now()->subMinutes(10)->subSeconds(2)]); // deadline lewat (dalam toleransi)

        $r = $this->updateRequest($tab, [
            $this->lwCall('selectOption', [$questions[1]->id, $this->correct($questions[1])]),
            $this->lwCall('timeExpired'),
        ]);

        $this->assertNotNull($this->attempt($lesson)->completed_at);
        $this->assertNotEmpty($r['effects']['html'] ?? null, 'timeExpired yang menilai attempt juga wajib dirender');
        $this->assertTrue($r['data']['submitted']);
    }

    public function test_combined_submit_after_deadline_renders_even_with_a_rejected_select_option(): void
    {
        $lesson = $this->quiz(2, ['quiz_time_limit' => 10]);
        $questions = $lesson->questions()->with('options')->get();
        $tab = $this->started($lesson);
        $tab->call('selectOption', $questions[0]->id, $this->correct($questions[0]));
        $this->attempt($lesson)->update(['started_at' => now()->subMinutes(10)->subSeconds(60)]); // lewat deadline + toleransi

        $r = $this->updateRequest($tab, [
            $this->lwCall('selectOption', [$questions[1]->id, $this->correct($questions[1])]), // ditolak server (waktu habis)
            $this->lwCall('submitQuiz'),
        ]);

        $attempt = $this->attempt($lesson);
        $this->assertNotNull($attempt->completed_at);
        $this->assertNull(QuizAnswer::where('attempt_id', $attempt->id)->where('question_id', $questions[1]->id)->first(), 'jawaban setelah deadline + toleransi tetap ditolak');
        $this->assertNotEmpty($r['effects']['html'] ?? null);
        $this->assertTrue($r['data']['submitted']);
    }

    public function test_stale_tab_resync_is_rendered_even_when_combined_with_select_option(): void
    {
        $lesson = $this->quiz(2);
        $questions = $lesson->questions()->with('options')->get();
        $stale = $this->started($lesson);                       // tab usang: snapshot masih "attempt terbuka"
        $other = Livewire::actingAs($this->student)->test(QuizPlayer::class, ['lesson' => $lesson]);
        foreach ($questions as $q) {
            $other->call('selectOption', $q->id, $this->correct($q));
        }
        $other->call('submitQuiz');                              // attempt sudah dinilai di tab lain
        $this->assertNotNull($this->attempt($lesson)->completed_at);

        foreach ([
            [$this->lwCall('selectOption', [$questions[0]->id, $this->correct($questions[0])]), $this->lwCall('submitQuiz')],
            [$this->lwCall('submitQuiz'), $this->lwCall('selectOption', [$questions[0]->id, $this->correct($questions[0])])],
            [$this->lwCall('submitQuiz')],
        ] as $calls) {
            $r = $this->updateRequest($stale, $calls);
            $this->assertNotEmpty($r['effects']['html'] ?? null, 'resyncFromDb() wajib dirender agar tab usang menampilkan keadaan sebenarnya');
            $this->assertTrue($r['data']['submitted'], 'tab usang menampilkan hasil penilaian dari DB');
        }
    }

    // ---------------------------------------------------------------- Yang TIDAK boleh dirender

    public function test_request_with_only_select_option_calls_has_no_html_but_saves_every_answer(): void
    {
        $lesson = $this->quiz(3);
        $questions = $lesson->questions()->with('options')->get();
        $tab = $this->started($lesson);

        $r = $this->updateRequest($tab, $questions->map(fn ($q) => $this->lwCall('selectOption', [$q->id, $this->correct($q)]))->all());

        $this->assertArrayNotHasKey('html', $r['effects'], 'request hanya-selectOption tetap tanpa render (menjaga navigasi Alpine)');
        $this->assertSame(3, QuizAnswer::where('attempt_id', $this->attempt($lesson)->id)->count());
        $this->assertFalse($r['data']['submitted']);
    }

    public function test_incomplete_submit_alone_or_combined_has_no_html_and_reports_missing(): void
    {
        $lesson = $this->quiz(3);
        $questions = $lesson->questions()->with('options')->get();
        $tab = $this->started($lesson);
        $tab->call('selectOption', $questions[0]->id, $this->correct($questions[0]));
        $missing = [(int) $questions[1]->id, (int) $questions[2]->id];

        foreach ([
            [$this->lwCall('submitQuiz')],
            [$this->lwCall('selectOption', [$questions[0]->id, $this->correct($questions[0])]), $this->lwCall('submitQuiz')],
            [$this->lwCall('submitQuiz'), $this->lwCall('selectOption', [$questions[0]->id, $this->correct($questions[0])])],
        ] as $calls) {
            $r = $this->updateRequest($tab, $calls);

            $this->assertArrayNotHasKey('html', $r['effects'], 'submit tidak lengkap: tanpa render (render ulang me-reset navigasi Alpine)');
            $this->assertContains('quiz-answers-missing', $this->dispatchedNames($r['effects']));
            $event = collect($r['effects']['dispatches'])->firstWhere('name', 'quiz-answers-missing');
            $this->assertEqualsCanonicalizing($missing, array_map('intval', $event['params']['ids']));
            $this->assertFalse($r['data']['submitted']);
            $this->assertNull($this->attempt($lesson)->completed_at);
        }
    }

    public function test_late_grading_in_same_request_overrides_earlier_incomplete_submit_skip(): void
    {
        // Urutan ganjil tetapi sah di server: submit tidak lengkap (skipRender), lalu jawaban dilengkapi, lalu submit lagi.
        $lesson = $this->quiz(2);
        $questions = $lesson->questions()->with('options')->get();
        $tab = $this->started($lesson);
        $tab->call('selectOption', $questions[0]->id, $this->correct($questions[0]));

        $r = $this->updateRequest($tab, [
            $this->lwCall('submitQuiz'),
            $this->lwCall('selectOption', [$questions[1]->id, $this->correct($questions[1])]),
            $this->lwCall('submitQuiz'),
        ]);

        $this->assertNotNull($this->attempt($lesson)->completed_at);
        $this->assertNotEmpty($r['effects']['html'] ?? null, 'penilaian yang terjadi belakangan mengalahkan skipRender submit tidak lengkap sebelumnya');
        $this->assertTrue($r['data']['submitted']);
    }

    // ---------------------------------------------------------------- Prinsip yang tidak boleh berubah

    public function test_resent_pending_answer_overwrites_the_older_answer_and_grading_uses_it(): void
    {
        // A tersimpan di server; B gagal dikirim lalu dikirim ulang lewat selectOption yang SAMA saat Submit.
        $lesson = $this->quiz(3);
        $questions = $lesson->questions()->with('options')->get();
        $tab = $this->started($lesson);
        $a = $this->correct($questions[0]);
        $b = $this->quizWrongOptionId($questions[0]);
        $tab->call('selectOption', $questions[0]->id, $a);
        $tab->call('selectOption', $questions[1]->id, $this->correct($questions[1]));
        $tab->call('selectOption', $questions[2]->id, $this->correct($questions[2]));

        $this->updateRequest($tab, [$this->lwCall('selectOption', [$questions[0]->id, $b])]); // kirim-ulang pending B

        $this->assertSame($b, (int) QuizAnswer::where('attempt_id', $this->attempt($lesson)->id)->where('question_id', $questions[0]->id)->value('selected_option_id'));

        $r = $this->updateRequest($tab, [$this->lwCall('submitQuiz')]);

        $this->assertTrue($r['data']['submitted']);
        $this->assertEquals(67, $this->attempt($lesson)->score, 'penilaian memakai B (salah), bukan A (benar)');
        $this->assertSame($b, (int) QuizAnswer::where('attempt_id', $this->attempt($lesson)->id)->where('question_id', $questions[0]->id)->value('selected_option_id'));
    }

    public function test_submit_quiz_ignores_any_answer_data_sent_by_the_client(): void
    {
        $lesson = $this->quiz(3);
        $questions = $lesson->questions()->with('options')->get();
        $tab = $this->started($lesson);
        $tab->call('selectOption', $questions[0]->id, $this->correct($questions[0]));
        $claimed = $questions->mapWithKeys(fn ($q) => [$q->id => $this->correct($q)])->all();

        foreach ([[true, $claimed], [$claimed], [['answers' => $claimed]], [false, ['answers' => $claimed], 'extra']] as $params) {
            $r = $this->updateRequest($tab, [$this->lwCall('submitQuiz', $params)]);

            $this->assertFalse($r['data']['submitted'], 'jawaban yang dikirim klien ke submitQuiz tidak boleh dipakai menilai');
            $this->assertContains('quiz-answers-missing', $this->dispatchedNames($r['effects']));
        }

        $this->assertSame(1, QuizAnswer::where('attempt_id', $this->attempt($lesson)->id)->count(), 'tidak ada jawaban baru yang tersimpan lewat submitQuiz');
        $this->assertNull($this->attempt($lesson)->completed_at);
    }

    public function test_select_option_after_deadline_plus_grace_is_still_rejected_in_a_real_request(): void
    {
        $lesson = $this->quiz(2, ['quiz_time_limit' => 10]);
        $questions = $lesson->questions()->with('options')->get();
        $tab = $this->started($lesson);
        $this->attempt($lesson)->update(['started_at' => now()->subMinutes(10)->subSeconds(60)]);

        $r = $this->updateRequest($tab, [$this->lwCall('selectOption', [$questions[0]->id, $this->correct($questions[0])])]);

        $this->assertSame(0, QuizAnswer::count());
        $this->assertArrayNotHasKey('html', $r['effects']);
    }

    public function test_quiz_player_exposes_no_new_public_methods(): void
    {
        // Prinsip PR7-R1/R2: tidak ada method publik baru yang bisa dipanggil klien lewat $wire.
        $public = collect((new \ReflectionClass(QuizPlayer::class))->getMethods(\ReflectionMethod::IS_PUBLIC))
            ->filter(fn ($m) => $m->getDeclaringClass()->getName() === QuizPlayer::class)
            ->map->getName()->sort()->values()->all();

        $this->assertSame(['mount', 'render', 'retryQuiz', 'selectOption', 'startQuiz', 'submitQuiz', 'timeExpired'], $public);
    }
}
