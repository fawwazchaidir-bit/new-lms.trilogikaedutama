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
        // 0. Create Roles
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $roleAdmin = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'admin']);
        $roleInstructor = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'instructor']);
        $roleStudent = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'student']);

        // 1. Create Admin
        $admin = User::create([
            'name' => 'Super Admin',
            'email' => 'admin@lms.com',
            'password' => Hash::make('password'),
        ]);
        $admin->assignRole($roleAdmin);

        // 2. Create Instructor
        $instructor = User::create([
            'name' => 'Mr. Instructor',
            'email' => 'instructor@lms.com',
            'password' => Hash::make('password'),
        ]);
        $instructor->assignRole($roleInstructor);

        // 3. Create Students
        for ($i = 1; $i <= 5; $i++) {
            $student = User::create([
                'name' => 'Student ' . $i,
                'email' => 'student' . $i . '@lms.com',
                'password' => Hash::make('password'),
            ]);
            $student->assignRole($roleStudent);
        }

        // 4. Create Categories
        $categories = [];
        $categoryNames = ['Programming', 'Design', 'Business'];
        foreach ($categoryNames as $name) {
            $categories[] = Category::firstOrCreate(
                ['slug' => Str::slug($name)],
                ['name' => $name, 'description' => 'Description for ' . $name . ' category']
            );
        }

        // 5. Call Dedicated Content Seeder
        $this->call(LMSContentSeeder::class);
    }
}
