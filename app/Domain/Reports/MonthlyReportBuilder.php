<?php

declare(strict_types=1);

namespace App\Domain\Reports;

use InvalidArgumentException;

/**
 * Compose le rapport mensuel d'un média (T38) à partir de ses compteurs, sans base de données :
 * clics par jour local (click_counts), lettres par mois (media_monthly_stats). Additionne par mois
 * civil, garde les N derniers mois (le mois en cours compris, marqué partiel), jamais avant le
 * premier mois où l'instance a compté quelque chose, et passe chaque nombre au seuil.
 */
final class MonthlyReportBuilder
{
    public const MAX_MONTHS = 24;

    /**
     * @param  iterable<array{date: string, clicks: int, newsletter_clicks: int}>  $daily  clics par jour local (« Y-m-d »)
     * @param  array<string, int>  $letters  lettres par mois (« Y-m » => nombre)
     * @param  ReportMonth  $current  le mois en cours, dans le fuseau de l'instance
     * @param  ReportMonth|null  $since  premier mois où l'instance a compté quelque chose (null : aucun)
     */
    public function build(iterable $daily, array $letters, ReportMonth $current, int $months, int $threshold, ?ReportMonth $since = null): MediaReport
    {
        $months = max(1, min(self::MAX_MONTHS, $months));
        $threshold = max(1, $threshold);

        $window = [];
        $month = $current;
        for ($i = 0; $i < $months; $i++) {
            if ($i > 0 && $since !== null && $month->compare($since) < 0) {
                break;
            }
            $window[$month->key()] = $month;
            $month = $month->previous();
        }
        if ($since === null) {
            $window = [$current->key() => $current]; // rien compté nulle part : seulement le mois en cours
        }

        $clicks = $newsletter = array_fill_keys(array_keys($window), 0);
        foreach ($daily as $day) {
            $key = ReportMonth::fromDate($day['date'])->key();
            if (! isset($window[$key])) {
                continue; // hors de la période (ou daté dans le futur)
            }
            $clicks[$key] += self::count($day['clicks']);
            $newsletter[$key] += self::count($day['newsletter_clicks']);
        }

        $rows = [];
        foreach ($window as $key => $m) {
            $rows[] = self::row($m, $m->equals($current), $clicks[$key], $newsletter[$key], self::count($letters[$key] ?? 0), $threshold);
        }

        return new MediaReport($rows, $threshold);
    }

    /** Une ligne à partir de totaux déjà faits (vue de l'administration, tous les médias d'un mois). */
    public static function row(ReportMonth $month, bool $partial, int $articleClicks, int $newsletterClicks, int $letters, int $threshold): MonthRow
    {
        return new MonthRow(
            $month,
            $partial,
            new MaskedCount($articleClicks, $threshold),
            new MaskedCount($newsletterClicks, $threshold),
            new MaskedCount($letters, $threshold),
        );
    }

    private static function count(int $value): int
    {
        if ($value < 0) {
            throw new InvalidArgumentException('Un compteur ne peut pas être négatif.');
        }

        return $value;
    }
}
