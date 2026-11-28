<?php

declare(strict_types=1);

namespace App\Domain\Selection;

use App\Enums\Frequency;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Articles déjà parus dans une rubrique, pour un rythme (table article_exposures, ADR 008).
 * Comme pour les médias, la lecture ne voit que les éditions antérieures à celle qu'on compose :
 * deux lecteurs de la même édition ont la même sélection.
 */
final class ArticleExposures
{
    /** @return list<int> articles parus dans cette rubrique entre $since et $before (exclu) */
    public function shownBetween(string $section, Frequency $frequency, DateTimeImmutable $since, DateTimeImmutable $before): array
    {
        return DB::table('article_exposures')
            ->where('section', $section)
            ->where('frequency', $frequency->value)
            ->where('edition_at', '>=', $since)
            ->where('edition_at', '<', $before)
            ->distinct()
            ->pluck('article_id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    /** @param  list<int>  $articleIds */
    public function record(string $section, Frequency $frequency, DateTimeImmutable $editionAt, array $articleIds): void
    {
        $rows = array_map(static fn (int $id): array => [
            'article_id' => $id, 'section' => $section, 'frequency' => $frequency->value, 'edition_at' => $editionAt,
        ], array_values(array_unique($articleIds)));

        if ($rows !== []) {
            DB::table('article_exposures')->insertOrIgnore($rows);
        }
    }
}
