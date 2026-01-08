<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Category;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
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
        for ($i = 1; $i <= 5; $i++) {
            User::create([
                'name' => 'Student ' . $i,
                'email' => 'student' . $i . '@lms.com',
                'password' => Hash::make('password'),
                'role' => 'student',
            ]);
        }

        // 4. Create Categories
        $categories = [];
        $categoryNames = ['Programming', 'Design', 'Business'];
        foreach ($categoryNames as $name) {
            $categories[] = Category::create([
                'name' => $name,
                'slug' => Str::slug($name),
                'description' => 'Description for ' . $name . ' category',
            ]);
        }

        // 5. Create Courses for Instructor
        foreach ($categories as $category) {
            for ($i = 1; $i <= 2; $i++) {
                $course = Course::create([
                    'title' => $category->name . ' Course ' . $i,
                    'slug' => Str::slug($category->name . ' Course ' . $i),
                    'description' => 'Description for ' . $category->name . ' Course ' . $i,
                    'category_id' => $category->id,
                    'instructor_id' => $instructor->id,
                    'status' => 'published',
                    'price' => rand(100, 500),
                ]);

                // 6. Create Modules for each Course
                for ($j = 1; $j <= 3; $j++) {
                    $module = CourseModule::create([
                        'course_id' => $course->id,
                        'title' => 'Module ' . $j . ' of ' . $course->title,
                        'order' => $j,
                    ]);

                    // 7. Create Lessons for each Module
                    for ($k = 1; $k <= 4; $k++) {
                        Lesson::create([
                            'module_id' => $module->id,
                            'title' => 'Lesson ' . $k . ' of Module ' . $j,
                            'slug' => Str::slug('Lesson ' . $k . ' of Module ' . $j . ' Course ' . $course->id),
                            'type' => 'video',
                            'content' => 'Content for Lesson ' . $k,
                            'duration' => rand(5, 20),
                            'order' => $k,
                            'is_preview' => false,
                        ]);
                    }
                }
            }
        }
    }
}
