<?php

namespace Database\Seeders;

use App\Models\Author;
use App\Models\Category;
use App\Models\Post;
use App\Models\TrendingTag;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the Sauti reference dataset exported from the React frontend.
     */
    public function run(): void
    {
        $path = database_path('seeders/data.json');

        if (! File::exists($path)) {
            $this->command?->warn("Missing {$path}; skipping the Sauti seed.");
            $this->call(DemoSeeder::class);

            return;
        }

        $data = json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);

        foreach ($data['categories'] as $category) {
            Category::updateOrCreate(['name' => $category['name']], $category);
        }

        foreach ($data['authors'] as $author) {
            Author::updateOrCreate(['handle' => $author['handle']], $author);
        }

        foreach ($data['trending'] as $trend) {
            TrendingTag::updateOrCreate(['tag' => $trend['tag']], $trend);
        }

        foreach ($data['posts'] as $post) {
            Post::updateOrCreate(['id' => $post['id']], $post);
        }

        $this->call(CommentSeeder::class);
        $this->call(CatalogSeeder::class);
        $this->call(DemoSeeder::class);
        // VolumeSeeder is deliberately opt-in: `php artisan db:seed --class=VolumeSeeder`.
        // Adding it here would change the dataset the test suite asserts against.

        $this->command?->info(sprintf(
            'Seeded %d authors, %d posts, %d categories, %d trending tags.',
            count($data['authors']),
            count($data['posts']),
            count($data['categories']),
            count($data['trending']),
        ));
    }
}
