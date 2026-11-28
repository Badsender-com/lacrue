<?php

declare(strict_types=1);

namespace App\Domain\Reports;

use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/**
 * Tient, au moment de l'envoi, le nombre de lettres où chaque média est paru, par mois local
 * (media_monthly_stats, ADR 020) : les éditions sont effacées après quelques semaines, ce total
 * reste. Un média compte une fois par lettre, quel que soit son nombre d'articles. Rien sur
 * l'abonné. À appeler une seule fois par édition, dans la transaction qui la marque envoyée.
 */
final class MonthlyLetterCounter
{
    public function recordSent(int $editionId, DateTimeInterface $scheduledFor): void
    {
        $mediaIds = DB::table('edition_items')
            ->join('articles', 'articles.id', '=', 'edition_items.article_id')
            ->where('edition_items.edition_id', $editionId)
            ->distinct()
            ->pluck('articles.media_id')
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
        if ($mediaIds === []) {
            return;
        }

        $month = ReportMonth::fromInstant($scheduledFor, (string) config('lacrue.timezone'))->key();
        DB::table('media_monthly_stats')->insertOrIgnore(array_map(
            static fn (int $id): array => ['media_id' => $id, 'month' => $month, 'letters' => 0],
            $mediaIds,
        ));
        DB::table('media_monthly_stats')->where('month', $month)->whereIn('media_id', $mediaIds)->increment('letters');
    }
}
