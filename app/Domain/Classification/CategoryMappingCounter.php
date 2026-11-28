<?php

declare(strict_types=1);

namespace App\Domain\Classification;

use App\Models\CategoryMapping;
use Illuminate\Support\Facades\DB;

/**
 * Tient à jour le nombre d'articles de chaque correspondance, pour trier la page de validation
 * (T12). On garde le plus grand des deux : le nombre vu à l'audit, ou celui des articles collectés.
 */
final class CategoryMappingCounter
{
    public function refresh(): void
    {
        $counts = DB::table('article_categories')
            ->join('articles', 'articles.id', '=', 'article_categories.article_id')
            ->groupBy('articles.media_id', 'article_categories.normalized_value')
            ->selectRaw('articles.media_id as media_id, article_categories.normalized_value as normalized_value, count(distinct articles.id) as n')
            ->get();

        $byKey = [];
        foreach ($counts as $row) {
            $byKey[$row->media_id.'|'.$row->normalized_value] = (int) $row->n;
        }

        CategoryMapping::query()->select(['id', 'media_id', 'normalized_value', 'articles_count'])
            ->chunkById(1000, function ($mappings) use ($byKey): void {
                foreach ($mappings as $mapping) {
                    $seen = $byKey[$mapping->media_id.'|'.$mapping->normalized_value] ?? 0;
                    if ($seen > $mapping->articles_count) {
                        $mapping->articles_count = $seen;
                        $mapping->save();
                    }
                }
            });
    }
}
