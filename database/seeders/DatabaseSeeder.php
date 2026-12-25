<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\SeederDemo;
use Database\Seeders\Support\SeedPasswords;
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
    use SeederDemo;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->pastikanSeedAman();
        // Tolak lebih awal (sebelum ada yang ditulis) bila SEED_USER_PASSWORD terisi tetapi tidak layak.
        SeedPasswords::pastikanKonfigurasiValid();

        // 0. Reset cached roles and permissions
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        // 1. Create Roles (Standard Roles)
        // Ideally this could also be in a RoleSeeder, but keeping it here or in a separate seeder is fine.
        // Let's ensure they exist before creating users.
        // L-13b: peran `superadmin` ikut dibuat (hanya perannya). TIDAK ada akun superadmin di seeder mana pun: superadmin pertama
        // ditetapkan ops lewat `php artisan pengguna:jadikan-superadmin <email>`.
        $roles = ['admin', 'instructor', 'student', 'superadmin'];
        foreach ($roles as $role) {
            \Spatie\Permission\Models\Role::firstOrCreate(['name' => $role]);
        }

        // 2. Call Seeders
        try {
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
        } finally {
            // Kata sandi akun baru ditampilkan SEKALI di sini (seeder anak tidak menayangkan sendiri-sendiri),
            // juga bila seeder berikutnya gagal: akun yang sempat dibuat tidak boleh kehilangan kata sandinya.
            $this->tayangkanKataSandiBaru();
        }
    }
}
