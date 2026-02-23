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
        $this->loadQuestions();
        $this->checkExistingAttempt();
    }
    
    public function loadQuestions()
    {
        $questions = $this->preTest->questions()->with('options')->get();
        
        // Shuffle if enabled - use attempt_id for consistent order
        if ($this->preTest->shuffle_questions && $this->currentAttempt) {
            $seed = crc32('pret_' . $this->currentAttempt->id);
            mt_srand($seed);
            $questions = $questions->shuffle();
            mt_srand();
        }
        
        $this->questions = $questions;
        
        // Initialize answers
        foreach ($this->questions as $question) {
            $this->answers[$question->id] = null;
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
            // Check if expired
            if ($inProgress->isExpired()) {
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
        
        // Reload questions with consistent shuffle after loading answers
        $this->loadQuestions();
    }
    
    public function startAttempt()
    {
        // Check if can start (pre-test: only 1 attempt)
        if (!$this->preTest->canUserRetry(Auth::id())) {
            session()->flash('error', 'Anda sudah pernah mengerjakan Pre-Test ini.');
            return;
        }
        
        $this->currentAttempt = PostTestAttempt::create([
            'user_id' => Auth::id(),
            'post_test_id' => $this->preTest->id,
            'score' => 0,
            'passed' => false,
            'started_at' => now(),
        ]);
        
        $this->remainingSeconds = $this->currentAttempt->getRemainingSeconds();
        
        // Reset answers
        foreach ($this->questions as $question) {
            $this->answers[$question->id] = null;
        }
    }
    
    public function selectOption($questionId, $optionId)
    {
        if ($this->submitted || !$this->currentAttempt) return;
        
        $this->answers[$questionId] = $optionId;
    }
    
    public function saveAnswers()
    {
        if ($this->submitted || !$this->currentAttempt) return;
        
        // Batch save answers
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
        // Save all answers before submitting
        $this->saveAnswers();
        
        if (!$this->currentAttempt) return;
        
        // Validate all answered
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
        // Calculate score
        $totalPoints = 0;
        $earnedPoints = 0;
        
        foreach ($this->questions as $question) {
            $totalPoints += $question->point;
            
            $selectedOptionId = $this->answers[$question->id] ?? null;
            if ($selectedOptionId && $this->isCorrectOption($question->id, $selectedOptionId)) {
                $earnedPoints += $question->point;
            }
            
            // Ensure answer is saved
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
        
        // Update attempt
        $this->currentAttempt->update([
            'score' => $this->score,
            'passed' => $this->passed,
            'completed_at' => now(),
        ]);
        
        $this->submitted = true;
        
        // NOTE: Pre-test is diagnostic only — do NOT call GradingService
        
        $this->dispatch('pre-test-submitted');
    }
    
    /**
     * Refresh remaining time from server (called by Livewire polling)
     */
    public function refreshRemainingTime()
    {
        if ($this->currentAttempt && !$this->submitted) {
            $this->currentAttempt->refresh();
            
            // Check if expired and auto-submit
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
