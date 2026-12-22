<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\SeederDemo;
use Illuminate\Database\Seeder;
use App\Models\QuizAttempt;
use App\Models\QuizAnswer;
use App\Models\User;
use App\Models\Lesson;
use App\Models\Question;
use Illuminate\Support\Facades\File;

class QuizAttemptSeeder extends Seeder
{
    use SeederDemo;

    public function run()
    {
        $this->pastikanSeedAman();

        $jsonPath = database_path('seeders/data/quiz_attempts.json');
        if (!File::exists($jsonPath)) return;

        $attemptsData = json_decode(File::get($jsonPath), true);

        foreach ($attemptsData as $data) {
            $user = User::where('email', $data['user_email'])->first();
            $lesson = Lesson::where('title', $data['quiz_title'])->first();

            if ($user && $lesson) {
                $attempt = QuizAttempt::create([
                    'user_id' => $user->id,
                    'lesson_id' => $lesson->id,
                    'score' => $data['score'],
                    'passed' => $data['score'] >= $lesson->passing_score,
                    'completed_at' => now(),
                ]);

                // Create some dummy answers
                foreach ($lesson->questions as $question) {
                    $correctOption = $question->options()->where('is_correct', true)->first();
                    QuizAnswer::create([
                        'attempt_id' => $attempt->id,
                        'question_id' => $question->id,
                        'selected_option_id' => $correctOption->id ?? null,
                        'is_correct' => true,
                    ]);
                }
            }
        }
    }
}
