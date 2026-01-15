<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use Spatie\Permission\Models\Role;

class RoleMigrationSeeder extends Seeder
{
    public function run()
    {
        // 1. Create Roles
        $roles = ['admin', 'instructor', 'student'];
        foreach ($roles as $roleName) {
            Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        }

        // 2. Assign Roles to Users
        $users = User::all();
        foreach ($users as $user) {
            if ($user->role) {
                // Ensure the role exists (it should, from step 1)
                if (in_array($user->role, $roles)) {
                    $user->assignRole($user->role);
                    $this->command->info("Assigned role {$user->role} to user {$user->email}");
                } else {
                    $this->command->warn("Unknown role {$user->role} for user {$user->email}");
                }
            }
        }
    }
}
