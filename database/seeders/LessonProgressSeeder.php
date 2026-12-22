<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\SeederDemo;
use Illuminate\Database\Seeder;
use App\Models\LessonProgress;
use App\Models\User;
use App\Models\Lesson;
use App\Models\Enrollment;

class LessonProgressSeeder extends Seeder
{
    use SeederDemo;

    public function run()
    {
        $this->pastikanSeedAman();

        // For each active enrollment, mark some random lessons as completed
        $enrollments = Enrollment::where('status', 'active')->get();

        foreach ($enrollments as $enrollment) {
            $lessons = $enrollment->course->lessons()->limit(5)->get();
            
            foreach ($lessons as $lesson) {
                LessonProgress::firstOrCreate([
                    'user_id' => $enrollment->user_id,
                    'lesson_id' => $lesson->id,
                ], [
                    'is_completed' => true,
                    'completed_at' => now(),
                ]);
            }
        }
    }
}
