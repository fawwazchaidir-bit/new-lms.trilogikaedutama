<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\SeederDemo;
use Database\Seeders\Support\SeedGuard;
use Database\Seeders\Support\SeedPasswords;
use Illuminate\Database\Seeder;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\Category;
use App\Models\User;
use App\Models\Question;
use App\Models\QuestionOption;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;

class LMSContentSeeder extends Seeder
{
    use SeederDemo;

    public function run()
    {
        $this->pastikanSeedAman();

        try {
            $this->seedKonten();
        } finally {
            // Walau seeding gagal di tengah jalan, kata sandi akun yang sempat dibuat tetap ditayangkan (sekali).
            $this->tayangkanKataSandiBaru();
        }
    }

    private function seedKonten(): void
    {
        $instructor = User::where('email', SeedGuard::EMAIL_INSTRUKTUR_KONTEN)->first();
        if (!$instructor) {
            // Kata sandi dibuat saat seeding (bukan kata sandi bawaan factory yang sudah publik) dan ditayangkan sekali.
            $instructor = User::factory()->create([
                'name' => 'Budi Santoso (Instruktur)',
                'email' => SeedGuard::EMAIL_INSTRUKTUR_KONTEN,
                'password' => Hash::make(SeedPasswords::issue(SeedGuard::EMAIL_INSTRUKTUR_KONTEN)),
            ]);
            $instructor->assignRole('instructor');
        }

        $jsonPath = database_path('seeders/data/courses.json');
        
        if (!File::exists($jsonPath)) {
            $this->command?->error("File courses.json not found at $jsonPath");
            return;
        }

        $coursesData = json_decode(File::get($jsonPath), true);

        if (!$coursesData) {
            $this->command?->error("Invalid JSON format in courses.json");
            return;
        }

        foreach ($coursesData as $courseData) {
            $this->command?->info("Seeding course: " . $courseData['title']);
            
            // Create or Find Category
            $categorySlug = Str::slug($courseData['category']);
            $category = Category::firstOrCreate(
                ['slug' => $categorySlug],
                [
                    'name' => $courseData['category'],
                    'description' => 'Courses related to ' . $courseData['category']
                ]
            );

            // Create Course
            $course = Course::firstOrCreate(
                ['slug' => $courseData['slug']],
                [
                    'title' => $courseData['title'],
                    'description' => $courseData['description'],
                    'category_id' => $category->id,
                    'instructor_id' => $instructor->id,
                    'price' => $courseData['price'],
                    'status' => 'published',
                    'thumbnail' => $courseData['thumbnail'],
                ]
            );
            
            // Skip module creation if course already existed to prevent duplicates
            if (!$course->wasRecentlyCreated) {
                // Ideally we might want to update modules, but for seeding simplicity let's skip or we'd need complex sync logic.
                // However, the original code used Create which would duplicate courses. I changed to firstOrCreate above.
                // To be safe and idempotent, let's just continue.
                // But wait, the previous code always did Course::create().
                // I should probably stick to firstOrCreate but then we need to handle sub-relations carefully.
                // If I switch to firstOrCreate for Course, I should check if modules exist.
                // The prompt asked to "populate data using json", implying a fresh or idempotent seed.
                // Let's stick to the original logic which blindly created, OR improve it.
                // Improving to firstOrCreate is better. I will check if modules exist.
                if ($course->modules()->exists()) {
                    continue;
                }
            }

            // Create Modules
            $moduleOrder = 1;
            foreach ($courseData['modules'] as $moduleData) {
                $module = CourseModule::create([
                    'course_id' => $course->id,
                    'title' => $moduleData['title'],
                    'order' => $moduleOrder++,
                ]);

                // Create Lessons
                $lessonOrder = 1;
                foreach ($moduleData['lessons'] as $lessonData) {
                    $lesson = Lesson::create([
                        'module_id' => $module->id,
                        'title' => $lessonData['title'],
                        'slug' => Str::slug($lessonData['title'] . '-' . $module->id . '-' . Str::random(5)), // Ensure uniqueness
                        'type' => $lessonData['type'],
                        'content' => $lessonData['content'] ?? 'Default content',
                        'duration' => $lessonData['duration'] ?? 0,
                        'order' => $lessonOrder++,
                        'is_preview' => $lessonOrder <= 2,
                        'passing_score' => $lessonData['passing_score'] ?? 0,
                    ]);

                    // Create Questions for Quizzes
                    if ($lessonData['type'] === 'quiz' && isset($lessonData['questions'])) {
                        $questionOrder = 1;
                        foreach ($lessonData['questions'] as $questionData) {
                            $question = Question::create([
                                'lesson_id' => $lesson->id,
                                'question_text' => $questionData['question_text'],
                                'order' => $questionOrder++,
                            ]);

                            // Create Options
                            $optionOrder = 1;
                            foreach ($questionData['options'] as $optionData) {
                                QuestionOption::create([
                                    'question_id' => $question->id,
                                    'option_text' => $optionData['option_text'],
                                    'is_correct' => $optionData['is_correct'],
                                    'order' => $optionOrder++,
                                ]);
                            }
                        }
                    }
                }
            }
        }
    }
}