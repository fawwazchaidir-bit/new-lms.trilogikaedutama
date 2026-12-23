<?php

namespace App\Livewire\Classroom;

use App\Models\PostTest;
use App\Models\PostTestAttempt;
use App\Models\PostTestAnswer;
use App\Livewire\Classroom\Concerns\ProtectsTestAttempt;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

class PreTestPlayer extends Component
{
    use ProtectsTestAttempt;

    // Semua state penting dikunci: tidak bisa diubah dari console browser ($wire.set)
    #[Locked] public PostTest $preTest;
    #[Locked] public $questions = [];
    #[Locked] public $currentAttempt = null;
    #[Locked] public $submitted = false;
    #[Locked] public $score = 0;
    #[Locked] public $passed = false;
    #[Locked] public $remainingSeconds = null;
    public $answers = []; // [question_id => selected_option_id] — satu-satunya yang boleh berubah, selalu disaring di server

    public function mount(PostTest $preTest)
    {
        $this->preTest = $preTest;
        $this->checkExistingAttempt();

        if (empty($this->questions) || (is_countable($this->questions) && count($this->questions) === 0)) {
            $this->loadQuestions();
        }
    }

    /**
     * Load questions — uses the locked snapshot if an attempt exists.
     *
     * L-11: SEBELUM percobaan dibuat ($currentAttempt kosong) komponen TIDAK lagi memuat seluruh bank beserta opsinya. Layar
     * sebelum mulai (satu-satunya tampilan tanpa percobaan, termasuk saat admin/instruktur membuka kelas dalam mode pratinjau)
     * hanya butuh jumlahnya, yang dibaca view dari $preTest->questionsPerAttempt(), bukan isi bank: peserta tidak boleh melihat
     * ("40 Soal" padahal hanya mengerjakan 20) maupun menerima soal di luar yang akan diundi. Soal yang dikerjakan selalu
     * berasal dari snapshot percobaan (generateQuestionsForAttempt di startAttempt).
     */
    protected function loadQuestions()
    {
        if ($this->currentAttempt) {
            // Load from locked snapshot (BNSP integrity)
            $this->questions = $this->preTest->getLockedQuestionsForAttempt($this->currentAttempt);
        } else {
            $this->questions = new EloquentCollection();
        }

        // Initialize answers
        foreach ($this->questions as $question) {
            if (!isset($this->answers[$question->id])) {
                $this->answers[$question->id] = null;
            }
        }
    }

    protected function checkExistingAttempt()
    {
        // Check if user has already completed a pre-test attempt
        $completedAttempt = PostTestAttempt::where('user_id', Auth::id())
            ->where('post_test_id', $this->preTest->id)
            ->whereNotNull('completed_at')
            ->latest()
            ->first();

        if ($completedAttempt) {
            $this->submitted = true;
            $this->currentAttempt = $completedAttempt;
            $this->score = $completedAttempt->score;
            $this->passed = $completedAttempt->passed;
            $this->loadAnswersFromAttempt($completedAttempt);
            return;
        }

        // Check for in-progress attempt
        $inProgress = PostTestAttempt::where('user_id', Auth::id())
            ->where('post_test_id', $this->preTest->id)
            ->whereNull('completed_at')
            ->latest()
            ->first();

        if ($inProgress) {
            if ($inProgress->isExpired()) {
                $this->currentAttempt = $inProgress;
                $this->loadQuestions();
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
        return $this->preTest;
    }

    public function startAttempt()
    {
        // Serialisasi per siswa: request paralel menunggu, lalu melihat attempt yang sudah dibuat
        return $this->serializedForUser(function () {
            // Jangan buat attempt baru (dan reset timer) jika masih ada attempt yang berjalan
            $inProgress = PostTestAttempt::where('user_id', Auth::id())
                ->where('post_test_id', $this->preTest->id)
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

            if (!$this->preTest->canUserRetry(Auth::id())) {
                session()->flash('error', 'Anda sudah pernah mengerjakan Pre-Test ini.');
                return;
            }

            $seed = random_int(100000, 999999);

            $this->currentAttempt = PostTestAttempt::create([
                'user_id' => Auth::id(),
                'post_test_id' => $this->preTest->id,
                'score' => 0,
                'passed' => false,
                'started_at' => now(),
                'question_order_seed' => $seed,
            ]);

            // Generate and lock questions from bank (Bank Soal)
            $this->questions = $this->preTest->generateQuestionsForAttempt($this->currentAttempt);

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
     */
    public function getShuffledOptions($question)
    {
        if (!$this->preTest->shuffle_options || !$this->currentAttempt) {
            return $question->options;
        }

        $seed = crc32(($this->currentAttempt->question_order_seed ?? 0) . '_opt_' . $question->id);
        $options = $question->options->toArray();
        mt_srand($seed);
        shuffle($options);
        mt_srand();

        return collect($options)->map(fn($opt) => (object) $opt);
    }

    public function submitPreTest()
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

            if ($this->isDuplicateAttempt($this->preTest, $attempt)) {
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
            $passed = $score >= $this->preTest->passing_score;

            $attempt->update(['score' => $score, 'passed' => $passed, 'completed_at' => now()]);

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

        // NOTE: Pre-test is diagnostic only — do NOT call GradingService

        $this->dispatch('pre-test-submitted');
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

    public function render()
    {
        return view('livewire.classroom.pre-test-player');
    }
}
