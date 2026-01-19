<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Category;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class CategorySeeder extends Seeder
{
    public function run()
    {
        $jsonPath = database_path('seeders/data/categories.json');

        if (!File::exists($jsonPath)) {
            $this->command->error("File categories.json not found at $jsonPath");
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
