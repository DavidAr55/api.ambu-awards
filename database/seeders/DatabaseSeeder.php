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

        Category::create(['title' => 'El Rey del Mañana', 'emoji' => '😴', 'description' => 'Para quien siempre lo deja todo para después.', 'order' => 0]);
        Category::create(['title' => 'El Eterno Impuntual', 'emoji' => '⏰', 'description' => 'Nunca llega a tiempo y siempre trae una excusa.', 'order' => 1]);
    }
}
