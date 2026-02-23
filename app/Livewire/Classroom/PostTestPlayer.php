<?php

namespace App\Livewire\Classroom;

use App\Models\PostTest;
use App\Models\PostTestAttempt;
use App\Models\PostTestAnswer;
use App\Models\PostTestQuestion;
use App\Services\GradingService;
use Livewire\Component;
use Illuminate\Support\Facades\Auth;

class PostTestPlayer extends Component
{
    public PostTest $postTest;
    public $questions = [];
    public $answers = []; // [question_id => selected_option_id]
    public $currentAttempt = null;
    public $submitted = false;
    public $score = 0;
    public $passed = false;
    public $remainingSeconds = null;
    public $preTestScore = null; // Pre-test comparison
    
    protected GradingService $gradingService;
    
    public function boot(GradingService $gradingService)
    {
        $this->gradingService = $gradingService;
    }
    
    public function mount(PostTest $postTest)
    {
        $this->postTest = $postTest;
        $this->loadQuestions();
        $this->checkExistingAttempt();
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
    
    public function loadQuestions()
    {
        $questions = $this->postTest->questions()->with('options')->get();
        
        // Shuffle if enabled - use attempt_id for consistent order
        if ($this->postTest->shuffle_questions && $this->currentAttempt) {
            $seed = crc32('pt_' . $this->currentAttempt->id);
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
        // Check if can start
        if (!$this->postTest->canUserRetry(Auth::id())) {
            session()->flash('error', 'Anda tidak dapat mengulang Post-Test ini.');
            return;
        }
        
        $this->currentAttempt = PostTestAttempt::create([
            'user_id' => Auth::id(),
            'post_test_id' => $this->postTest->id,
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
    
    public function submitPostTest()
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
        $this->passed = $this->score >= $this->postTest->passing_score;
        
        // Update attempt
        $this->currentAttempt->update([
            'score' => $this->score,
            'passed' => $this->passed,
            'completed_at' => now(),
        ]);
        
        $this->submitted = true;
        
        // Update course grade
        $this->gradingService->updateCourseGrade(
            Auth::id(), 
            $this->postTest->course_id
        );
        
        // Check if course is now completed and redirect to certificate page
        if ($this->passed) {
            $certService = app(\App\Services\CertificateService::class);
            if ($certService->hasCompletedCourse(Auth::id(), $this->postTest->course_id)) {
                session()->flash('success', 'Selamat! Anda telah menyelesaikan kursus ini.');
                return redirect()->route('course.completed', $this->postTest->course->slug);
            }
        }
        
        $this->dispatch('post-test-submitted');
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
        $this->loadQuestions();
    }
    
    public function render()
    {
        return view('livewire.classroom.post-test-player');
    }
}
