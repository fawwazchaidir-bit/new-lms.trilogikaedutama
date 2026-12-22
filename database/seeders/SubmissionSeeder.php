<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\SeederDemo;
use Illuminate\Database\Seeder;
use App\Models\Submission;
use App\Models\User;
use App\Models\Course;
use Illuminate\Support\Facades\File;

class SubmissionSeeder extends Seeder
{
    use SeederDemo;

    public function run()
    {
        $this->pastikanSeedAman();

        $jsonPath = database_path('seeders/data/submissions.json');

        if (!File::exists($jsonPath)) {
            $this->command?->error("File submissions.json not found at $jsonPath");
            return;
        }

        $submissionsData = json_decode(File::get($jsonPath), true);
        $admin = User::role('admin')->first();

        foreach ($submissionsData as $data) {
            $user = User::where('email', $data['user_email'])->first();
            $course = Course::where('slug', $data['course_slug'])->first();

            if ($user && $course) {
                Submission::firstOrCreate(
                    [
                        'user_id' => $user->id,
                        'course_id' => $course->id,
                    ],
                    [
                        'file_path' => 'submissions/' . $data['file_name'],
                        'file_name' => $data['file_name'],
                        'file_type' => 'application/octet-stream',
                        'file_size' => rand(1000, 5000),
                        'notes' => $data['notes'],
                        'status' => $data['status'] ?? 'pending',
                        'score' => $data['score'] ?? null,
                        'feedback' => $data['feedback'] ?? null,
                        'graded_at' => isset($data['score']) ? now() : null,
                        'graded_by' => isset($data['score']) ? ($admin->id ?? null) : null,
                    ]
                );
            }
        }
    }
}
