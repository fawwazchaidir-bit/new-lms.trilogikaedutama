<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Category;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // 1. Create Admin
        User::create([
            'name' => 'Super Admin',
            'email' => 'admin@lms.com',
            'password' => Hash::make('password'),
            'role' => 'admin',
        ]);

        // 2. Create Instructor
        $instructor = User::create([
            'name' => 'Mr. Instructor',
            'email' => 'instructor@lms.com',
            'password' => Hash::make('password'),
            'role' => 'instructor',
        ]);

        // 3. Create Students
        User::factory(5)->create(['role' => 'student']);

        // 4. Create Categories
        $categories = Category::factory(3)->create();

        // 5. Create Courses for Instructor
        foreach ($categories as $category) {
            Course::factory(2)->create([
                'category_id' => $category->id,
                'instructor_id' => $instructor->id,
                'status' => 'published',
            ])->each(function ($course) {
                // 6. Create Modules for each Course
                CourseModule::factory(3)->create([
                    'course_id' => $course->id,
                ])->each(function ($module) {
                    // 7. Create Lessons for each Module
                    Lesson::factory(4)->create([
                        'module_id' => $module->id,
                    ]);
                });
            });
        }
    }
}
