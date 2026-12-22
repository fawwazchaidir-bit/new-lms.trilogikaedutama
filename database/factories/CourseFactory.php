<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Course>
 */
class CourseFactory extends Factory
{
    public function definition(): array
    {
        $title = $this->faker->sentence();
        return [
            'category_id' => Category::factory(),
            'instructor_id' => User::factory(),
            'title' => $title,
            'slug' => Str::slug($title),
            'description' => $this->faker->paragraph(),
            'price' => $this->faker->randomFloat(2, 0, 1000000),
            'thumbnail' => null, // Placeholder or null
            'status' => $this->faker->randomElement(['draft', 'published']),
            // Paket E (E17): kursus e-learning berlaku 12 bulan sejak pembelian (di produksi admin mengisi 365 setelah deploy; kolom NULL = tanpa batas).
            'access_duration_days' => 365,
        ];
    }
}
