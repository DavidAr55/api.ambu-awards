<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Ceremony;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        Ceremony::create([
            'title' => 'Los Oscares de la Banda',
            'event_date' => now()->addDays(30),
        ]);

        Category::create(['title' => 'Best Procrastinator', 'emoji' => '😴', 'description' => 'Awarded to the master of tomorrow.', 'order' => 0]);
        Category::create(['title' => 'Most Likely to Be Late', 'emoji' => '⏰', 'description' => 'Never on time, always with an excuse.', 'order' => 1]);
    }
}
