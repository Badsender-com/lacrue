<?php

declare(strict_types=1);

use App\Domain\Classification\Dictionary;
use App\Domain\Classification\DictionaryMatcher;
use App\Enums\MappingStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Les rubriques qui changent à chaque numéro ou chaque jour (« Edition du 2026-11-24 », « Numéro 23 »)
 * sont désormais ignorées par le classement (motifs `bruit_motifs` du dictionnaire). Celles qui
 * attendaient une relecture sont écartées, sans thème : elles ne reviendront plus. Relançable.
 */
return new class extends Migration
{
    public function up(): void
    {
        $matcher = new DictionaryMatcher(Dictionary::fromFile(base_path('data/dictionnaire.json')));

        DB::table('category_mappings')->where('status', MappingStatus::Proposed->value)
            ->orderBy('id')
            ->select(['id', 'value', 'normalized_value'])
            ->chunkById(500, function ($rows) use ($matcher): void {
                $ids = [];
                foreach ($rows as $row) {
                    if ($matcher->isNoise((string) ($row->value ?? $row->normalized_value))) {
                        $ids[] = $row->id;
                    }
                }
                if ($ids !== []) {
                    DB::table('category_mappings')->whereIn('id', $ids)
                        ->update(['status' => MappingStatus::Rejected->value, 'theme' => null, 'updated_at' => now()]);
                }
            });
    }

    public function down(): void
    {
        // Rien à défaire : une correspondance écartée se relit dans l'administration.
    }
};
