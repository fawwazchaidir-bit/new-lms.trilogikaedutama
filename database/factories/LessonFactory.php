<?php

namespace Database\Factories;

use App\Models\CourseModule;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Lesson>
 */
class LessonFactory extends Factory
{
    public function definition(): array
    {
        $title = $this->faker->sentence(4);
        return [
            'module_id' => CourseModule::factory(),
            'title' => $title,
            'slug' => Str::slug($title),
            'type' => $this->faker->randomElement(['video', 'text', 'quiz']),
            'content' => $this->faker->paragraph(5),
            'duration' => $this->faker->numberBetween(60, 3600), // seconds
            'order' => $this->faker->numberBetween(1, 10),
            // Default selalu false: lesson pratinjau membuka akses untuk non-peserta, jadi nilai acak membuat tes
            // keamanan/akses gagal sesekali. Tes yang butuh pratinjau memakai state preview().
            'is_preview' => false,
        ];
    }

    /** Lesson pratinjau (dapat dibuka tanpa terdaftar). */
    public function preview(): static
    {
        return $this->state(fn (array $attributes) => ['is_preview' => true]);
    }
}
