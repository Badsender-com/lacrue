<?php

declare(strict_types=1);

namespace App\Domain\Selection;

use Illuminate\Support\Facades\DB;

/**
 * Présence des médias dans les rubriques, pour la rotation (table media_exposures).
 * La lecture ne voit que les éditions antérieures à celle qu'on compose : composer un abonné ne
 * change pas l'ordre pour les suivants du même jour.
 */
final class MediaExposures
{
    /** @return array<int, string> média => dernière date d'édition (AAAA-MM-JJ) dans cette rubrique, strictement avant $editionDate */
    public function lastBefore(string $section, string $editionDate): array
    {
        return DB::table('media_exposures')
            ->where('theme', $section)
            ->where('edition_date', '<', $editionDate)
            ->groupBy('media_id')
            ->selectRaw('media_id, max(edition_date) as last_date')
            ->pluck('last_date', 'media_id')
            ->map(static fn ($date): string => substr((string) $date, 0, 10))
            ->all();
    }

    /** @param  list<int>  $mediaIds */
    public function record(string $section, string $editionDate, array $mediaIds): void
    {
        $rows = array_map(
            static fn (int $mediaId): array => ['media_id' => $mediaId, 'theme' => $section, 'edition_date' => $editionDate],
            array_values(array_unique($mediaIds)),
        );

        if ($rows !== []) {
            DB::table('media_exposures')->insertOrIgnore($rows);
        }
    }
}
