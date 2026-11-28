<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/** Médias, flux et thèmes par défaut proposés (data/medias.csv), puis médias sans flux (data/medias-sans-flux.csv). */
class MediaSeeder extends Seeder
{
    public function run(): void
    {
        $this->command->call('lacrue:import-medias', ['csv' => config('lacrue.data.medias')]);
        $this->command->call('lacrue:import-medias', ['csv' => config('lacrue.data.medias_without_feed')]);
    }
}
