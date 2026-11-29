<?php

namespace Database\Seeders;

use App\Models\Configuracion\Sede;
use Illuminate\Database\Seeder;

class SedeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Sede::factory(5)->create([]);
    }
}
