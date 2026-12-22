<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\SeederDemo;
use Illuminate\Database\Seeder;
use App\Models\Enrollment;
use App\Models\User;
use App\Models\Course;
use Illuminate\Support\Facades\File;

class EnrollmentSeeder extends Seeder
{
    use SeederDemo;

    public function run()
    {
        $this->pastikanSeedAman();

        $jsonPath = database_path('seeders/data/enrollments.json');

        if (!File::exists($jsonPath)) {
            $this->command?->error("File enrollments.json not found at $jsonPath");
            return;
        }

        $enrollmentsData = json_decode(File::get($jsonPath), true);

        foreach ($enrollmentsData as $data) {
            $user = User::where('email', $data['user_email'])->first();
            $course = Course::where('slug', $data['course_slug'])->first();

            if ($user && $course) {
                Enrollment::firstOrCreate(
                    [
                        'user_id' => $user->id,
                        'course_id' => $course->id,
                    ],
                    [
                        'status' => $data['status'] ?? 'active',
                        'enrolled_at' => now(),
                    ]
                );
            } else {
                if (!$user) {
                    $this->command?->warn("User not found for email: " . $data['user_email']);
                }
                if (!$course) {
                    $this->command?->warn("Course not found for slug: " . $data['course_slug']);
                }
            }
        }
    }
}
