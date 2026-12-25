<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * L-13b: akun nonaktif. $oleh = pelaku yang menonaktifkan (opsional). Hanya aktif bila dipanggil; default factory = akun aktif tanpa peran.
     */
    public function nonaktif(?\App\Models\User $oleh = null): static
    {
        return $this->state(fn (array $attributes) => [
            'deactivated_at' => now(),
            'deactivated_by' => $oleh?->getKey(),
        ]);
    }

    /**
     * L-13b: superadmin (peran `admin` DAN `superadmin`, seperti yang dipasang App\Services\PengelolaAkun). Hanya aktif bila dipanggil;
     * tidak ada akun superadmin otomatis di seeder, registrasi, maupun factory default.
     */
    public function superadmin(): static
    {
        return $this->afterCreating(function (\App\Models\User $user) {
            foreach ([\App\Support\Kewenangan::PERAN_ADMIN, \App\Support\Kewenangan::PERAN_SUPERADMIN] as $peran) {
                \Spatie\Permission\Models\Role::findOrCreate($peran, 'web');
            }

            app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
            $user->assignRole([\App\Support\Kewenangan::PERAN_ADMIN, \App\Support\Kewenangan::PERAN_SUPERADMIN]);
        });
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
