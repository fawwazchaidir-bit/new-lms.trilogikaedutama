<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class UserSeeder extends Seeder
{
    public function run()
    {
        $jsonPath = database_path('seeders/data/users.json');

        if (!File::exists($jsonPath)) {
            $this->command->error("File users.json not found at $jsonPath");
            return;
        }

        $usersData = json_decode(File::get($jsonPath), true);

        foreach ($usersData as $userData) {
            $user = User::firstOrCreate(
                ['email' => $userData['email']],
                [
                    'name' => $userData['name'],
                    'password' => Hash::make($userData['password']),
                ]
            );

            // Assign Role
            if (isset($userData['role'])) {
                $role = Role::firstOrCreate(['name' => $userData['role']]);
                if (!$user->hasRole($userData['role'])) {
                    $user->assignRole($role);
                }
            }
        }
    }
}
