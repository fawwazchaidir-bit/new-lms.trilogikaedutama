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
    private function updateRequest(Testable|string $tab, array $calls): array
    {
        // $tab: tab Livewire::test(), atau snapshot mentah (string) hasil request sebelumnya.
        $snapshot = $tab instanceof Testable ? json_encode($tab->snapshot) : $tab;

        $response = $this->actingAs($this->student)->postJson(
            app(HandleRequests::class)->getUpdateUri(),
            ['components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => $calls]]],
            ['X-Livewire' => '']
        );
        $response->assertOk();
        $component = $response->json('components.0');

        return [
            'effects' => $component['effects'],
            'data' => json_decode($component['snapshot'], true)['data'],
            'snapshot' => $component['snapshot'],
        ];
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

    public function test_stale_tab_resync_into_new_open_attempt_then_incomplete_submit_still_renders(): void
    {
        // Cabang `$missing` di submitQuiz() hanya boleh skipRender() bila request ini TIDAK sedang wajib dirender.
        // Tab usang: call pertama resync ke attempt B (wajib dirender), call kedua menemukan B kosong (submit tidak lengkap).
        $lesson = $this->quiz(2);
        $questions = $lesson->questions()->with('options')->get();
        $stale = $this->started($lesson);
        $other = Livewire::actingAs($this->student)->test(QuizPlayer::class, ['lesson' => $lesson]);
        foreach ($questions as $q) {
            $other->call('selectOption', $q->id, $this->correct($q));
        }
        $other->call('submitQuiz');
        $other->call('retryQuiz'); // attempt B terbuka, kosong

        $r = $this->updateRequest($stale, [$this->lwCall('submitQuiz'), $this->lwCall('submitQuiz')]);

        $this->assertNotEmpty($r['effects']['html'] ?? null, 'resync ke attempt baru wajib dirender walau submit sesudahnya tidak lengkap');
        $this->assertTrue($r['data']['quizStarted'], 'layar tab usang berpindah ke kuis attempt B');
        $this->assertFalse($r['data']['submitted']);
        $this->assertContains('quiz-answers-missing', $this->dispatchedNames($r['effects']));
        $this->assertNull($this->attempt($lesson)->completed_at, 'attempt B tetap terbuka');
    }

    public function test_render_flag_is_protected_and_does_not_leak_into_the_snapshot_or_the_next_request(): void
    {
        // wajibRender HANYA hidup selama satu request: properti publik akan ikut snapshot (dan, tanpa #[Locked], bisa diubah klien),
        // sehingga setiap selectOption berikutnya ikut dirender dan navigasi Alpine ter-reset.
        $property = new \ReflectionProperty(QuizPlayer::class, 'wajibRender');
        $this->assertTrue($property->isProtected(), 'wajibRender harus protected agar tidak ikut snapshot Livewire');

        $lesson = $this->quiz(2);
        $questions = $lesson->questions()->with('options')->get();
        $stale = $this->started($lesson);
        $other = Livewire::actingAs($this->student)->test(QuizPlayer::class, ['lesson' => $lesson]);
        foreach ($questions as $q) {
            $other->call('selectOption', $q->id, $this->correct($q));
        }
        $other->call('submitQuiz');
        $other->call('retryQuiz'); // attempt B terbuka

        $r1 = $this->updateRequest($stale, [$this->lwCall('submitQuiz')]); // resync ke B (dirender)
        $this->assertNotEmpty($r1['effects']['html'] ?? null);
        $this->assertArrayNotHasKey('wajibRender', $r1['data'], 'flag render tidak boleh bocor ke snapshot');

        $r2 = $this->updateRequest($r1['snapshot'], [$this->lwCall('selectOption', [$questions[0]->id, $this->correct($questions[0])])]);
        $this->assertArrayNotHasKey('html', $r2['effects'], 'request berikutnya yang hanya selectOption tidak boleh dirender');
    }

    public function test_start_quiz_combined_with_select_option_is_rendered(): void
    {
        // startQuiz juga mengubah state (attempt dibuat, quizStarted=true): selectOption di request yang sama tidak boleh menelan render-nya.
        $lesson = $this->quiz(2);
        $questions = $lesson->questions()->with('options')->get();
        $tab = Livewire::actingAs($this->student)->test(QuizPlayer::class, ['lesson' => $lesson]); // layar awal, belum mulai

        foreach ([
            [$this->lwCall('selectOption', [$questions[0]->id, $this->correct($questions[0])]), $this->lwCall('startQuiz')],
            [$this->lwCall('startQuiz'), $this->lwCall('selectOption', [$questions[0]->id, $this->correct($questions[0])])],
        ] as $calls) {
            QuizAttempt::query()->delete();
            $r = $this->updateRequest($tab, $calls);

            $this->assertNotEmpty($r['effects']['html'] ?? null, 'startQuiz wajib dirender walau digabung dengan selectOption');
            $this->assertTrue($r['data']['quizStarted']);
            $this->assertSame(1, QuizAttempt::where('user_id', $this->student->id)->count(), 'attempt dibuat');
        }
    }

    public function test_retry_quiz_combined_with_select_option_is_rendered(): void
    {
        $lesson = $this->quiz(2);
        $questions = $lesson->questions()->with('options')->get();
        $tab = $this->started($lesson);
        foreach ($questions as $q) {
            $tab->call('selectOption', $q->id, $this->quizWrongOptionId($q));
        }
        $tab->call('submitQuiz');
        $this->assertFalse($tab->get('passed'));

        $r = $this->updateRequest($tab, [
            $this->lwCall('selectOption', [$questions[0]->id, $this->correct($questions[0])]),
            $this->lwCall('retryQuiz'),
        ]);

        $this->assertNotEmpty($r['effects']['html'] ?? null, 'retryQuiz wajib dirender walau digabung dengan selectOption');
        $this->assertTrue($r['data']['quizStarted']);
        $this->assertFalse($r['data']['submitted']);
        $this->assertSame(2, QuizAttempt::where('user_id', $this->student->id)->count(), 'attempt kedua terbuka');
    }

    public function test_retry_quiz_refused_by_attempt_limit_is_rendered_even_with_select_option(): void
    {
        $lesson = $this->quiz(1, ['quiz_retry_policy' => 'no_retry', 'quiz_complete_on' => 'pass']);
        $question = $lesson->questions()->with('options')->first();
        $tab = $this->started($lesson);
        $tab->call('selectOption', $question->id, $this->quizWrongOptionId($question));
        $tab->call('submitQuiz');

        $r = $this->updateRequest($tab, [
            $this->lwCall('selectOption', [$question->id, $this->correct($question)]),
            $this->lwCall('retryQuiz'),
        ]);

        $this->assertNotEmpty($r['effects']['html'] ?? null, 'pesan batas percobaan (flash) harus sampai ke layar');
        $this->assertSame(1, QuizAttempt::where('user_id', $this->student->id)->count());
    }

    // ---------------------------------------------------------------- Jawaban tidak boleh berubah setelah attempt dinilai

    public function test_stale_snapshot_select_option_cannot_overwrite_answers_of_an_already_graded_attempt(): void
    {
        // Tab A masih memegang snapshot "attempt terbuka"; di tab B attempt dinilai. Penjaga di DB (bukan hanya properti
        // snapshot) harus menolak selectOption dari tab A: baris jawaban dan is_correct tidak boleh berubah.
        $lesson = $this->quiz(2);
        $questions = $lesson->questions()->with('options')->get();
        $stale = $this->started($lesson);
        $other = Livewire::actingAs($this->student)->test(QuizPlayer::class, ['lesson' => $lesson]);
        foreach ($questions as $q) {
            $other->call('selectOption', $q->id, $this->correct($q));
        }
        $other->call('submitQuiz');
        $attempt = $this->attempt($lesson);
        $this->assertNotNull($attempt->completed_at);
        $before = QuizAnswer::where('attempt_id', $attempt->id)->orderBy('question_id')->get(['question_id', 'selected_option_id', 'is_correct'])->toArray();

        $r = $this->updateRequest($stale, [$this->lwCall('selectOption', [$questions[0]->id, $this->quizWrongOptionId($questions[0])])]);

        $after = QuizAnswer::where('attempt_id', $attempt->id)->orderBy('question_id')->get(['question_id', 'selected_option_id', 'is_correct'])->toArray();
        $this->assertSame($before, $after, 'jawaban attempt yang sudah dinilai tidak boleh berubah');
        $this->assertSame(100, (int) $attempt->fresh()->score);
        $this->assertArrayNotHasKey('html', $r['effects']);
    }

    // ---------------------------------------------------------------- Hasil percobaan yang balasannya hilang di jaringan

    public function test_resync_after_lost_submit_response_shows_the_failed_result_instead_of_the_start_screen(): void
    {
        // Server sudah menilai (percobaan gagal, masih boleh mengulang) tetapi balasannya hilang; snapshot tab masih "attempt terbuka".
        // Submit ulang -> resync: hasil percobaan yang baru dinilai harus tampil (bukan layar "Siap Mengerjakan Quiz?").
        $lesson = $this->quiz(2, ['quiz_complete_on' => 'pass']);
        $questions = $lesson->questions()->with('options')->get();
        $tab = $this->started($lesson);
        foreach ($questions as $q) {
            $tab->call('selectOption', $q->id, $this->quizWrongOptionId($q));
        }

        $this->updateRequest($tab, [$this->lwCall('submitQuiz')]); // dinilai di server; balasan "hilang" (snapshot tab tidak diperbarui)
        $this->assertNotNull($this->attempt($lesson)->completed_at);

        $r = $this->updateRequest($tab, [$this->lwCall('submitQuiz')]); // klik Submit lagi dari snapshot lama

        $this->assertNotEmpty($r['effects']['html'] ?? null);
        $this->assertTrue($r['data']['submitted'], 'hasil percobaan yang sudah dinilai tampil lagi');
        $this->assertFalse($r['data']['passed']);
        $this->assertSame(0, (int) $r['data']['score']);
        $this->assertStringContainsString('Belum Lulus', $r['effects']['html']);
        $this->assertStringContainsString('Coba Lagi', $r['effects']['html'], 'peserta masih boleh mengulang');
        $this->assertStringNotContainsString('Siap Mengerjakan Quiz?', $r['effects']['html']);
        $this->assertSame(1, QuizAttempt::where('user_id', $this->student->id)->count(), 'tidak ada penilaian/attempt ganda');
    }

    public function test_resync_from_a_tab_that_never_started_still_shows_the_start_screen(): void
    {
        // Tab yang belum pernah mengerjakan attempt tidak boleh tiba-tiba menampilkan hasil percobaan lama.
        $lesson = $this->quiz(2, ['quiz_complete_on' => 'pass']);
        $questions = $lesson->questions()->with('options')->get();
        $idle = Livewire::actingAs($this->student)->test(QuizPlayer::class, ['lesson' => $lesson]);

        $worker = $this->started($lesson);
        foreach ($questions as $q) {
            $worker->call('selectOption', $q->id, $this->quizWrongOptionId($q));
        }
        $worker->call('submitQuiz');

        $r = $this->updateRequest($idle, [$this->lwCall('timeExpired')]);

        $this->assertFalse($r['data']['submitted']);
        $this->assertFalse($r['data']['quizStarted']);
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
