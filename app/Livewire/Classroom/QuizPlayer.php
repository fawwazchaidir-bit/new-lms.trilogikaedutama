<?php

namespace App\Livewire\Classroom;

use Livewire\Component;
use App\Models\Lesson;
use App\Models\Question;
use App\Models\QuizAttempt;
use App\Models\QuizAnswer;
use App\Models\LessonProgress;
use Illuminate\Support\Facades\Auth;

class QuizPlayer extends Component
{
    public Lesson $lesson;
    public $questions = [];
    public $answers = []; // [question_id => selected_option_id]
    public $submitted = false;
    public $score = 0;
    public $passed = false;
    public $lastAttempt = null;
    
    // New properties for quiz configuration
    public $currentAttempt = null;
    public $canRetry = true;
    public $remainingAttempts = null;
    public $noMoreAttempts = false;
    public $timeLimit = null;       // in seconds
    public $remainingTime = null;   // in seconds
    public $quizStarted = false;
    public $showAnswers = true;

    public function mount(Lesson $lesson)
    {
        $this->lesson = $lesson;
        $this->loadCanRetry();
        
        // Check for active (incomplete) attempt - resume if exists
        $this->loadActiveAttempt();
        
        if ($this->currentAttempt && !$this->currentAttempt->completed_at) {
            // Resume active attempt
            $this->quizStarted = true;
            $this->loadQuestions($this->currentAttempt->question_order);
            $this->loadSavedAnswers();
            $this->calculateRemainingTime();
        } else {
            // Show last completed attempt or prepare for new one
            $this->loadLastAttempt();
        }
    }

    public function loadCanRetry()
    {
        $this->canRetry = $this->lesson->userCanRetry(Auth::id());
        $this->remainingAttempts = $this->lesson->getRemainingAttempts(Auth::id());
        $this->noMoreAttempts = !$this->canRetry && !$this->passed;
    }

    public function loadActiveAttempt()
    {
        // Find incomplete attempt
        $this->currentAttempt = QuizAttempt::where('user_id', Auth::id())
            ->where('lesson_id', $this->lesson->id)
            ->whereNull('completed_at')
            ->latest()
            ->first();
    }

    public function loadQuestions($savedOrder = null)
    {
        // Load questions with options
        $query = $this->lesson->questions()->with('options');
        
        if ($savedOrder && is_array($savedOrder)) {
            // Use saved order
            $this->questions = $query->get()->sortBy(function ($q) use ($savedOrder) {
                $index = array_search($q->id, $savedOrder);
                return $index !== false ? $index : 999;
            })->values();
        } else {
            // Get questions and optionally shuffle
            $this->questions = $query->orderBy('order')->get();
            
            if ($this->lesson->quiz_shuffle_questions) {
                $this->questions = $this->questions->shuffle();
            }
        }

        // Initialize answers array
        foreach ($this->questions as $question) {
            $this->answers[$question->id] = null;
        }
    }

    public function loadSavedAnswers()
    {
        if ($this->currentAttempt) {
            $savedAnswers = QuizAnswer::where('attempt_id', $this->currentAttempt->id)->get();
            foreach ($savedAnswers as $answer) {
                $this->answers[$answer->question_id] = $answer->selected_option_id;
            }
        }
    }

    public function loadLastAttempt()
    {
        $this->lastAttempt = QuizAttempt::where('user_id', Auth::id())
            ->where('lesson_id', $this->lesson->id)
            ->whereNotNull('completed_at')
            ->latest()
            ->first();
        
        // If user has a passing attempt, show results instead of questions
        if ($this->lastAttempt && $this->lastAttempt->passed) {
            $this->submitted = true;
            $this->score = $this->lastAttempt->score;
            $this->passed = true;
            $this->showAnswers = $this->lesson->shouldShowAnswers(true);
            
            // Load questions with saved order if available
            $this->loadQuestions($this->lastAttempt->question_order);
            
            // Load the answers from that attempt for review
            $attemptAnswers = QuizAnswer::where('attempt_id', $this->lastAttempt->id)->get();
            foreach ($attemptAnswers as $answer) {
                $this->answers[$answer->question_id] = $answer->selected_option_id;
            }
        } elseif ($this->lastAttempt && !$this->canRetry) {
            // Show last attempt even if failed but no more retries
            $this->submitted = true;
            $this->score = $this->lastAttempt->score;
            $this->passed = false;
            $this->showAnswers = $this->lesson->shouldShowAnswers(false);
            
            $this->loadQuestions($this->lastAttempt->question_order);
            $attemptAnswers = QuizAnswer::where('attempt_id', $this->lastAttempt->id)->get();
            foreach ($attemptAnswers as $answer) {
                $this->answers[$answer->question_id] = $answer->selected_option_id;
            }
        }
    }

    public function startQuiz()
    {
        if (!$this->canRetry) {
            session()->flash('error', 'Anda telah mencapai batas maksimal percobaan.');
            return;
        }
        
        // Load and optionally shuffle questions
        $this->loadQuestions();
        
        // Get question order for saving
        $questionOrder = $this->questions->pluck('id')->toArray();
        
        // Create new attempt with started_at
        $this->currentAttempt = QuizAttempt::create([
            'user_id' => Auth::id(),
            'lesson_id' => $this->lesson->id,
            'started_at' => now(),
            'question_order' => $questionOrder,
        ]);
        
        $this->quizStarted = true;
        $this->submitted = false;
        $this->calculateRemainingTime();
    }

    protected function calculateRemainingTime()
    {
        if ($this->lesson->quiz_time_limit && $this->currentAttempt && $this->currentAttempt->started_at) {
            $timeLimit = $this->lesson->quiz_time_limit * 60; // convert to seconds
            $elapsed = now()->diffInSeconds($this->currentAttempt->started_at);
            $this->remainingTime = max(0, $timeLimit - $elapsed);
            $this->timeLimit = $timeLimit;
            
            // If time already expired, auto submit
            if ($this->remainingTime <= 0) {
                $this->timeExpired();
            }
        }
    }

    public function selectOption($questionId, $optionId)
    {
        if (!$this->submitted && $this->quizStarted) {
            $this->answers[$questionId] = $optionId;
            
            // Save answer immediately (for page refresh persistence)
            if ($this->currentAttempt) {
                QuizAnswer::updateOrCreate(
                    [
                        'attempt_id' => $this->currentAttempt->id,
                        'question_id' => $questionId,
                    ],
                    [
                        'selected_option_id' => $optionId,
                        'is_correct' => false, // Will be calculated on submit
                    ]
                );
            }
        }
    }

    public function timeExpired()
    {
        // Auto-submit when time runs out
        $this->submitQuiz(true);
    }

    public function submitQuiz($forceSubmit = false)
    {
        // Check if already submitted
        if ($this->submitted) {
            return;
        }
        
        // Validate all questions answered (unless force submit from timer)
        if (!$forceSubmit) {
            foreach ($this->questions as $question) {
                if (empty($this->answers[$question->id])) {
                    session()->flash('error', 'Mohon jawab semua pertanyaan sebelum submit.');
                    return;
                }
            }
        }

        // Calculate score
        $totalQuestions = $this->questions->count();
        $correctAnswers = 0;

        // If no current attempt exists, create one
        if (!$this->currentAttempt) {
            $questionOrder = $this->questions->pluck('id')->toArray();
            $this->currentAttempt = QuizAttempt::create([
                'user_id' => Auth::id(),
                'lesson_id' => $this->lesson->id,
                'started_at' => now(),
                'question_order' => $questionOrder,
            ]);
        }

        // Save/update answers and count correct
        foreach ($this->questions as $question) {
            $selectedOptionId = $this->answers[$question->id] ?? null;
            $correctOption = $question->options->where('is_correct', true)->first();
            $isCorrect = $selectedOptionId && $selectedOptionId == $correctOption?->id;

            if ($isCorrect) {
                $correctAnswers++;
            }

            if ($selectedOptionId) {
                QuizAnswer::updateOrCreate(
                    [
                        'attempt_id' => $this->currentAttempt->id,
                        'question_id' => $question->id,
                    ],
                    [
                        'selected_option_id' => $selectedOptionId,
                        'is_correct' => $isCorrect,
                    ]
                );
            }
        }

        // Calculate percentage score
        $this->score = $totalQuestions > 0 ? round(($correctAnswers / $totalQuestions) * 100) : 0;
        $this->passed = $this->score >= ($this->lesson->passing_score ?? 70);

        // Update attempt
        $this->currentAttempt->update([
            'score' => $this->score,
            'passed' => $this->passed,
            'completed_at' => now(),
        ]);

        // Mark lesson as complete based on quiz_complete_on setting
        $completeOn = $this->lesson->quiz_complete_on ?? 'pass';
        if ($completeOn === 'submission' || $this->passed) {
            LessonProgress::updateOrCreate(
                [
                    'user_id' => Auth::id(),
                    'lesson_id' => $this->lesson->id,
                ],
                [
                    'is_completed' => true,
                    'completed_at' => now(),
                ]
            );
        }

        $this->submitted = true;
        $this->lastAttempt = $this->currentAttempt;
        $this->showAnswers = $this->lesson->shouldShowAnswers($this->passed);
        
        // Update retry status
        $this->loadCanRetry();
        
        // Dispatch event to clear localStorage
        $this->dispatch('quiz-submitted');
    }

    public function retryQuiz()
    {
        if (!$this->canRetry) {
            session()->flash('error', 'Anda telah mencapai batas maksimal percobaan.');
            return;
        }
        
        $this->submitted = false;
        $this->score = 0;
        $this->passed = false;
        $this->quizStarted = false;
        $this->currentAttempt = null;
        $this->answers = [];
        
        // Start fresh quiz
        $this->startQuiz();
    }

    public function render()
    {
        return view('livewire.classroom.quiz-player');
    }
}
