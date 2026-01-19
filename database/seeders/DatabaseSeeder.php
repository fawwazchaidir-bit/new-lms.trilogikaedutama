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
        // 0. Reset cached roles and permissions
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        // 1. Create Roles (Standard Roles)
        // Ideally this could also be in a RoleSeeder, but keeping it here or in a separate seeder is fine.
        // Let's ensure they exist before creating users.
        $roles = ['admin', 'instructor', 'student'];
        foreach ($roles as $role) {
            \Spatie\Permission\Models\Role::firstOrCreate(['name' => $role]);
        }

        // 2. Call Seeders
        $this->call([
            UserSeeder::class,
            CategorySeeder::class,
            LMSContentSeeder::class,
            EnrollmentSeeder::class,
            SubmissionSeeder::class,
            LessonProgressSeeder::class,
            QuizAttemptSeeder::class,
            CertificateSeeder::class,
        ]);
    }
}
