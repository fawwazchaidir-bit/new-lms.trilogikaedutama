<?php

namespace App\Livewire\Classroom;

use App\Models\PostTest;
use App\Models\PostTestAttempt;
use App\Models\PostTestAnswer;
use App\Services\GradingService;
use App\Livewire\Classroom\Concerns\ProtectsTestAttempt;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

class PostTestPlayer extends Component
{
    use ProtectsTestAttempt;

    // Semua state penting dikunci: tidak bisa diubah dari console browser ($wire.set)
    #[Locked] public PostTest $postTest;
    #[Locked] public $questions = [];
    #[Locked] public $currentAttempt = null;
    #[Locked] public $submitted = false;
    #[Locked] public $score = 0;
    #[Locked] public $passed = false;
    #[Locked] public $remainingSeconds = null;
    #[Locked] public $preTestScore = null; // Pre-test comparison
    public $answers = []; // [question_id => selected_option_id] — satu-satunya yang boleh berubah, selalu disaring di server

    protected GradingService $gradingService;

    public function boot(GradingService $gradingService)
    {
        $this->gradingService = $gradingService;
    }

    public function mount(PostTest $postTest)
    {
        $this->postTest = $postTest;
        $this->checkExistingAttempt();

        // Only load questions if no attempt has loaded them yet
        if (empty($this->questions) || (is_countable($this->questions) && count($this->questions) === 0)) {
            $this->loadQuestions();
        }

        $this->loadPreTestScore();
    }

    protected function loadPreTestScore()
    {
        $preTest = $this->postTest->course->preTest;
        if ($preTest) {
            $bestAttempt = PostTestAttempt::where('user_id', Auth::id())
                ->where('post_test_id', $preTest->id)
                ->whereNotNull('completed_at')
                ->orderByDesc('score')
                ->first();
            $this->preTestScore = $bestAttempt ? $bestAttempt->score : null;
        }
    }

    /**
     * Load questions — uses the locked snapshot if an attempt exists,
     * otherwise loads all questions from the pool (preview mode).
     */
    protected function loadQuestions()
    {
        if ($this->currentAttempt) {
            // Load from locked snapshot (BNSP integrity)
            $this->questions = $this->postTest->getLockedQuestionsForAttempt($this->currentAttempt);
        } else {
            // Preview / no attempt yet — show all questions
            $questions = $this->postTest->questions()->with('options')->get();

            if ($this->postTest->shuffle_questions) {
                $questions = $questions->shuffle();
            }

            $this->questions = $questions;
        }

        // Initialize answers for all loaded questions
        foreach ($this->questions as $question) {
            if (!isset($this->answers[$question->id])) {
                $this->answers[$question->id] = null;
            }
        }
    }

    protected function checkExistingAttempt()
    {
        if ($this->postTest->hasUserPassed(Auth::id())) {
            $this->submitted = true;
            $latestPassed = PostTestAttempt::where('user_id', Auth::id())
                ->where('post_test_id', $this->postTest->id)
                ->where('passed', true)
                ->latest()
                ->first();

            if ($latestPassed) {
                $this->currentAttempt = $latestPassed;
                $this->score = $latestPassed->score;
                $this->passed = true;
                $this->loadAnswersFromAttempt($latestPassed);
            }
            return;
        }

        $inProgress = PostTestAttempt::where('user_id', Auth::id())
            ->where('post_test_id', $this->postTest->id)
            ->whereNull('completed_at')
            ->latest()
            ->first();

        if ($inProgress) {
            if ($inProgress->isExpired()) {
                $this->currentAttempt = $inProgress;
                $this->loadQuestions(); // Load locked questions before auto-submit
                $this->autoSubmitAttempt($inProgress);
            } else {
                $this->currentAttempt = $inProgress;
                $this->remainingSeconds = $inProgress->getRemainingSeconds();
                $this->loadAnswersFromAttempt($inProgress);
            }
        }
    }

    protected function loadAnswersFromAttempt(PostTestAttempt $attempt)
    {
        $savedAnswers = PostTestAnswer::where('attempt_id', $attempt->id)->get();
        foreach ($savedAnswers as $answer) {
            $this->answers[$answer->question_id] = $answer->selected_option_id;
        }

        // Reload questions from locked snapshot
        $this->loadQuestions();
    }

    protected function testModel(): PostTest
    {
        return $this->postTest;
    }

    public function startAttempt()
    {
        // Serialisasi per siswa: request paralel menunggu, lalu melihat attempt yang sudah dibuat
        return $this->serializedForUser(function () {
            // Jangan buat attempt baru (dan reset timer) jika masih ada attempt yang berjalan
            $inProgress = PostTestAttempt::where('user_id', Auth::id())
                ->where('post_test_id', $this->postTest->id)
                ->whereNull('completed_at')
                ->latest()
                ->first();
            if ($inProgress && $this->acceptsAnswers($inProgress)) {
                $this->currentAttempt = $inProgress;
                $this->remainingSeconds = $inProgress->getRemainingSeconds();
                $this->loadAnswersFromAttempt($inProgress);
                return;
            }

            if ($inProgress) {
                // Attempt kedaluwarsa yang belum disubmit: tutup & nilai dulu (jawaban tersimpan saja),
                // jangan dibiarkan terbuka sambil membuat attempt baru.
                $this->currentAttempt = $inProgress;
                $this->loadQuestions();
                return $this->autoSubmitAttempt($inProgress);
            }

            if (!$this->postTest->canUserRetry(Auth::id())) {
                session()->flash('error', 'Anda tidak dapat mengulang Post-Test ini.');
                return;
            }

            // L-10: semua soal diarsipkan = undian kosong. Percobaan kosong bernilai 0 dan menghabiskan jatah peserta, jadi tidak dibuat.
            // Hanya berlaku bila ada soal arsip; Post-Test yang memang belum punya soal berperilaku seperti sebelumnya.
            if ($this->postTest->hasOnlyArchivedQuestions()) {
                session()->flash('error', 'Post-Test ini belum memiliki soal aktif. Silakan hubungi instruktur atau admin.');
                return;
            }

            // Generate a deterministic seed for option shuffling
            $seed = random_int(100000, 999999);

            $this->currentAttempt = PostTestAttempt::create([
                'user_id' => Auth::id(),
                'post_test_id' => $this->postTest->id,
                'score' => 0,
                'passed' => false,
                'started_at' => now(),
                'question_order_seed' => $seed,
            ]);

            // Generate and lock questions from bank (Bank Soal)
            $this->questions = $this->postTest->generateQuestionsForAttempt($this->currentAttempt);

            $this->remainingSeconds = $this->currentAttempt->getRemainingSeconds();

            // Reset answers for locked questions
            $this->answers = [];
            foreach ($this->questions as $question) {
                $this->answers[$question->id] = null;
            }
        });
    }

    /**
     * Get shuffled options for a question using the attempt-based seed.
     * This ensures options stay consistent even if the session changes.
     */
    public function getShuffledOptions($question)
    {
        if (!$this->postTest->shuffle_options || !$this->currentAttempt) {
            return $question->options;
        }

        $seed = crc32(($this->currentAttempt->question_order_seed ?? 0) . '_opt_' . $question->id);
        $options = $question->options->toArray();
        mt_srand($seed);
        shuffle($options);
        mt_srand(); // Reset seed

        return collect($options)->map(fn($opt) => (object) $opt);
    }

    public function submitPostTest()
    {
        $attempt = $this->openAttempt();
        if (!$attempt) {
            // Sudah dinilai (mis. di tab lain): tampilkan hasil sebenarnya, jangan dinilai ulang
            $this->syncFinishedAttempt();
            return;
        }

        if ($this->isPastDeadline($attempt)) {
            // Waktu habis: simpan jawaban terakhir bila masih dalam toleransi latensi (10 dtk),
            // lalu nilai langsung tanpa menuntut semua soal terjawab.
            $this->saveAnswers();
            $this->answers = $this->savedAnswersFor($attempt);
            return $this->processSubmission();
        }

        $this->saveAnswers();
        $unanswered = collect($this->sanitizedAnswers())->filter(fn($v) => is_null($v))->count();
        if ($unanswered > 0) {
            session()->flash('error', "Masih ada {$unanswered} soal yang belum dijawab.");
            return;
        }

        return $this->processSubmission();
    }

    protected function autoSubmitAttempt(PostTestAttempt $attempt)
    {
        // Dipanggil saat waktu habis: hanya jawaban tersimpan yang dinilai
        $this->currentAttempt = $attempt;
        $this->answers = $this->savedAnswersFor($attempt);
        return $this->processSubmission();
    }

    protected function processSubmission()
    {
        $graded = DB::transaction(function () {
            // Kunci baris: double-click / request paralel tidak bisa menilai dua kali
            $attempt = $this->openAttempt(lock: true);
            if (!$attempt) {
                return false; // sudah dinilai
            }

            if ($this->isDuplicateAttempt($this->postTest, $attempt)) {
                // Attempt duplikat hasil race: tutup tanpa nilai, jangan dibiarkan terbuka
                $attempt->update(['score' => 0, 'passed' => false, 'completed_at' => now()]);

                return false;
            }

            $answers = $this->sanitizedAnswers();
            $totalPoints = 0;
            $earnedPoints = 0;

            foreach ($this->questions as $question) {
                $totalPoints += $question->point;
                $selected = $answers[$question->id] ?? null;
                $isCorrect = $selected !== null && $this->isCorrectOption($question->id, $selected);
                if ($isCorrect) {
                    $earnedPoints += $question->point;
                }

                PostTestAnswer::updateOrCreate(
                    ['attempt_id' => $attempt->id, 'question_id' => $question->id],
                    ['selected_option_id' => $selected, 'is_correct' => $isCorrect]
                );
            }

            $score = $totalPoints > 0 ? round(($earnedPoints / $totalPoints) * 100, 2) : 0;
            $passed = $score >= $this->postTest->passing_score;

            $attempt->update(['score' => $score, 'passed' => $passed, 'completed_at' => now()]);

            // Nilai akhir kursus dihitung dalam transaksi yang sama: tidak bisa tertinggal bila proses mati
            $this->gradingService->updateCourseGrade(Auth::id(), $this->postTest->course_id);

            $this->score = $score;
            $this->passed = $passed;
            $this->currentAttempt = $attempt;

            return true;
        });

        if (!$graded) {
            $this->syncFinishedAttempt();
            return;
        }

        $this->submitted = true;

        if ($this->passed) {
            app(\App\Services\PointService::class)->awardPostTestPass(
                Auth::id(),
                $this->currentAttempt->id
            );

            $certService = app(\App\Services\CertificateService::class);
            if ($certService->hasCompletedCourse(Auth::id(), $this->postTest->course_id)) {
                session()->flash('success', 'Selamat! Anda telah menyelesaikan kursus ini.');
                return redirect()->route('course.completed', $this->postTest->course->slug);
            }
        }

        $this->dispatch('post-test-submitted');
    }

    public function refreshRemainingTime()
    {
        $attempt = $this->submitted ? null : $this->openAttempt();
        if (!$attempt) {
            return;
        }

        if (!$this->acceptsAnswers($attempt)) {
            $this->autoSubmitAttempt($attempt);
            return;
        }

        $this->remainingSeconds = $attempt->getRemainingSeconds();
    }

    public function retryPostTest()
    {
        if (!$this->postTest->canUserRetry(Auth::id())) {
            session()->flash('error', 'Anda tidak dapat mengulang Post-Test ini.');
            return;
        }

        $this->submitted = false;
        $this->score = 0;
        $this->passed = false;
        $this->currentAttempt = null;
        $this->answers = [];
        $this->loadQuestions();
    }

    public function render()
    {
        // Skor per UK untuk halaman hasil (hanya poin, tanpa kunci jawaban)
        $moduleScores = [];
        if ($this->submitted && $this->currentAttempt && $this->currentAttempt->completed_at) {
            $moduleScores = PostTestAttempt::moduleScoresFor([$this->currentAttempt->id])[$this->currentAttempt->id] ?? [];
            // Tanpa pemetaan UK semua soal masuk satu kelompok "Lainnya": tidak informatif
            if (count($moduleScores) === 1 && $moduleScores[0]['module_id'] === 0) {
                $moduleScores = [];
            }
        }

        return view('livewire.classroom.post-test-player', ['moduleScores' => $moduleScores]);
    }
}
