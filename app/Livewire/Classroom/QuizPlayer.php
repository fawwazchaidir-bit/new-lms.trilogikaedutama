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

    public function mount(Lesson $lesson)
    {
        $this->lesson = $lesson;
        $this->loadQuestions();
        $this->loadLastAttempt();
    }

    public function loadQuestions()
    {
        // Load questions with options - shuffling is handled by the model's accessor
        $this->questions = $this->lesson->questions()->with('options')->orderBy('order')->get();

        // Initialize answers array
        foreach ($this->questions as $question) {
            $this->answers[$question->id] = null;
        }
    }

    public function loadLastAttempt()
    {
        $this->lastAttempt = QuizAttempt::where('user_id', Auth::id())
            ->where('lesson_id', $this->lesson->id)
            ->latest()
            ->first();
        
        // If user has a passing attempt, show results instead of questions
        if ($this->lastAttempt && $this->lastAttempt->passed) {
            $this->submitted = true;
            $this->score = $this->lastAttempt->score;
            $this->passed = true;
            
            // Load the answers from that attempt for review
            $attemptAnswers = QuizAnswer::where('attempt_id', $this->lastAttempt->id)->get();
            foreach ($attemptAnswers as $answer) {
                $this->answers[$answer->question_id] = $answer->selected_option_id;
            }
        }
    }

    public function selectOption($questionId, $optionId)
    {
        if (!$this->submitted) {
            $this->answers[$questionId] = $optionId;
        }
    }

    public function submitQuiz()
    {
        // Validate all questions answered
        foreach ($this->questions as $question) {
            if (empty($this->answers[$question->id])) {
                session()->flash('error', 'Mohon jawab semua pertanyaan sebelum submit.');
                return;
            }
        }

        // Calculate score
        $totalQuestions = $this->questions->count();
        $correctAnswers = 0;

        // Create attempt
        $attempt = QuizAttempt::create([
            'user_id' => Auth::id(),
            'lesson_id' => $this->lesson->id,
            'score' => 0,
            'passed' => false,
            'completed_at' => now(),
        ]);

        // Save answers and count correct
        foreach ($this->questions as $question) {
            $selectedOptionId = $this->answers[$question->id];
            $correctOption = $question->options->where('is_correct', true)->first();
            $isCorrect = $selectedOptionId == $correctOption?->id;

            if ($isCorrect) {
                $correctAnswers++;
            }

            QuizAnswer::create([
                'attempt_id' => $attempt->id,
                'question_id' => $question->id,
                'selected_option_id' => $selectedOptionId,
                'is_correct' => $isCorrect,
            ]);
        }

        // Calculate percentage score
        $this->score = $totalQuestions > 0 ? round(($correctAnswers / $totalQuestions) * 100) : 0;
        $this->passed = $this->score >= $this->lesson->passing_score;

        // Update attempt
        $attempt->update([
            'score' => $this->score,
            'passed' => $this->passed,
        ]);

        // If passed, mark lesson as complete
        if ($this->passed) {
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
        $this->lastAttempt = $attempt;
        
        // Dispatch event to clear localStorage
        $this->dispatch('quiz-submitted');
    }

    public function retryQuiz()
    {
        $this->submitted = false;
        $this->score = 0;
        $this->passed = false;
        $this->loadQuestions(); // Reshuffle options
    }

    public function render()
    {
        return view('livewire.classroom.quiz-player');
    }
}
