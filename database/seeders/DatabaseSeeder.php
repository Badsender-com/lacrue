<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Données de départ de l'instance, issues de l'audit des flux (data/).
 * Le dictionnaire de thèmes et celui des lieux restent des fichiers lus à la demande
 * (data/dictionnaire.json, data/lieux.json) : rien à copier en base.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            MediaSeeder::class,
            CategoryMappingSeeder::class,
        ]);
    }
}
