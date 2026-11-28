<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Classification\CategoryMappingImporter;
use Illuminate\Database\Seeder;

/** Correspondances catégorie vers thème proposées par l'audit, à relire (T12). */
class CategoryMappingSeeder extends Seeder
{
    public function run(CategoryMappingImporter $importer): void
    {
        $result = $importer->import((string) config('lacrue.data.category_mappings'));

        $this->command->info(sprintf(
            'Correspondances : %d créées, %d mises à jour, %d déjà relues laissées telles quelles.',
            $result['created'], $result['updated'], $result['skipped'],
        ));
        foreach ($result['unknown_media'] as $name) {
            $this->command->warn("Média inconnu dans les correspondances : {$name}");
        }
    }
}
