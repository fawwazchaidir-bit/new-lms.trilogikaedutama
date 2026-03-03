<?php

namespace App\Livewire\Classroom;

use App\Models\PostTest;
use App\Models\PostTestAttempt;
use App\Models\PostTestAnswer;
use App\Models\PostTestQuestion;
use Livewire\Component;
use Illuminate\Support\Facades\Auth;

class PreTestPlayer extends Component
{
    public PostTest $preTest;
    public $questions = [];
    public $answers = []; // [question_id => selected_option_id]
    public $currentAttempt = null;
    public $submitted = false;
    public $score = 0;
    public $passed = false;
    public $remainingSeconds = null;

    public function mount(PostTest $preTest)
    {
        $this->preTest = $preTest;
        $this->checkExistingAttempt();

        if (empty($this->questions) || (is_countable($this->questions) && count($this->questions) === 0)) {
            $this->loadQuestions();
        }
    }

    /**
     * Load questions — uses the locked snapshot if an attempt exists,
     * otherwise loads all questions (preview mode).
     */
    public function loadQuestions()
    {
        if ($this->currentAttempt) {
            // Load from locked snapshot (BNSP integrity)
            $this->questions = $this->preTest->getLockedQuestionsForAttempt($this->currentAttempt);
        } else {
            $questions = $this->preTest->questions()->with('options')->get();

            if ($this->preTest->shuffle_questions) {
                $questions = $questions->shuffle();
            }

            $this->questions = $questions;
        }

        // Initialize answers
        foreach ($this->questions as $question) {
            if (!isset($this->answers[$question->id])) {
                $this->answers[$question->id] = null;
            }
        }
    }

    public function checkExistingAttempt()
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

    public function startAttempt()
    {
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

    public function selectOption($questionId, $optionId)
    {
        if ($this->submitted || !$this->currentAttempt) return;

        $this->answers[$questionId] = $optionId;
    }

    public function saveAnswers()
    {
        if ($this->submitted || !$this->currentAttempt) return;

        foreach ($this->answers as $questionId => $optionId) {
            if ($optionId !== null) {
                PostTestAnswer::updateOrCreate(
                    [
                        'attempt_id' => $this->currentAttempt->id,
                        'question_id' => $questionId,
                    ],
                    [
                        'selected_option_id' => $optionId,
                        'is_correct' => $this->isCorrectOption($questionId, $optionId),
                    ]
                );
            }
        }
    }

    protected function isCorrectOption($questionId, $optionId)
    {
        $question = PostTestQuestion::with('correctOption')->find($questionId);
        return $question && $question->correctOption && $question->correctOption->id == $optionId;
    }

    public function submitPreTest()
    {
        $this->saveAnswers();

        if (!$this->currentAttempt) return;

        $unanswered = collect($this->answers)->filter(fn($v) => is_null($v))->count();
        if ($unanswered > 0) {
            session()->flash('error', "Masih ada {$unanswered} soal yang belum dijawab.");
            return;
        }

        $this->processSubmission();
    }

    public function autoSubmitAttempt(PostTestAttempt $attempt)
    {
        $this->currentAttempt = $attempt;
        $this->processSubmission();
    }

    protected function processSubmission()
    {
        $totalPoints = 0;
        $earnedPoints = 0;

        foreach ($this->questions as $question) {
            $totalPoints += $question->point;

            $selectedOptionId = $this->answers[$question->id] ?? null;
            if ($selectedOptionId && $this->isCorrectOption($question->id, $selectedOptionId)) {
                $earnedPoints += $question->point;
            }

            PostTestAnswer::updateOrCreate(
                [
                    'attempt_id' => $this->currentAttempt->id,
                    'question_id' => $question->id,
                ],
                [
                    'selected_option_id' => $selectedOptionId,
                    'is_correct' => $selectedOptionId && $this->isCorrectOption($question->id, $selectedOptionId),
                ]
            );
        }

        $this->score = $totalPoints > 0 ? round(($earnedPoints / $totalPoints) * 100, 2) : 0;
        $this->passed = $this->score >= $this->preTest->passing_score;

        $this->currentAttempt->update([
            'score' => $this->score,
            'passed' => $this->passed,
            'completed_at' => now(),
        ]);

        $this->submitted = true;

        // NOTE: Pre-test is diagnostic only — do NOT call GradingService

        $this->dispatch('pre-test-submitted');
    }

    public function refreshRemainingTime()
    {
        if ($this->currentAttempt && !$this->submitted) {
            $this->currentAttempt->refresh();

            if ($this->currentAttempt->isExpired()) {
                $this->autoSubmitAttempt($this->currentAttempt);
                return;
            }

            $this->remainingSeconds = $this->currentAttempt->getRemainingSeconds();
        }
    }

    public function render()
    {
        return view('livewire.classroom.pre-test-player');
    }
}
