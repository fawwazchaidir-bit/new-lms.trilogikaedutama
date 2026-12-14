<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\SeederDemo;
use Illuminate\Database\Seeder;
use App\Models\Category;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class CategorySeeder extends Seeder
{
    use SeederDemo;

    public function run()
    {
        $this->pastikanSeedAman();

        $jsonPath = database_path('seeders/data/categories.json');

        if (!File::exists($jsonPath)) {
            $this->command?->error("File categories.json not found at $jsonPath");
            return;
        }

        $categoriesData = json_decode(File::get($jsonPath), true);

        foreach ($categoriesData as $categoryData) {
            Category::firstOrCreate(
                ['slug' => Str::slug($categoryData['name'])],
                [
                    'name' => $categoryData['name'],
                    'description' => $categoryData['description'] ?? null,
                ]
            );
        }
    }
}
