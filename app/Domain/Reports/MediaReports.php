<?php

declare(strict_types=1);

namespace App\Domain\Reports;

use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/**
 * Lit les compteurs pour le rapport mensuel aux médias (T38) : click_counts (par média et par
 * jour) et media_monthly_stats (lettres par média et par mois). Aucune table d'abonné n'est lue.
 */
final class MediaReports
{
    public function __construct(private readonly MonthlyReportBuilder $builder) {}

    public function threshold(): int
    {
        return max(1, (int) config('lacrue.media_report.min_count', 10));
    }

    public function months(): int
    {
        return max(1, min(MonthlyReportBuilder::MAX_MONTHS, (int) config('lacrue.media_report.months', 6)));
    }

    public function currentMonth(DateTimeInterface $now): ReportMonth
    {
        return ReportMonth::fromInstant($now, (string) config('lacrue.timezone'));
    }

    public function forMedia(int $mediaId, DateTimeInterface $now): MediaReport
    {
        $current = $this->currentMonth($now);
        $oldest = $current;
        for ($i = 1; $i < $this->months(); $i++) {
            $oldest = $oldest->previous();
        }

        $daily = DB::table('click_counts')
            ->where('media_id', $mediaId)
            ->whereBetween('date', [$oldest->firstDay(), $current->lastDay()])
            ->get(['date', 'clicks', 'newsletter_clicks'])
            ->map(static fn (object $r): array => [
                'date' => substr((string) $r->date, 0, 10),
                'clicks' => (int) $r->clicks,
                'newsletter_clicks' => (int) $r->newsletter_clicks,
            ]);

        /** @var array<string, int> $letters */
        $letters = DB::table('media_monthly_stats')
            ->where('media_id', $mediaId)
            ->whereBetween('month', [$oldest->key(), $current->key()])
            ->pluck('letters', 'month')
            ->map(static fn ($n): int => (int) $n)
            ->all();

        return $this->builder->build($daily, $letters, $current, $this->months(), $this->threshold(), $this->since());
    }

    /**
     * Les chiffres d'un mois pour plusieurs médias (vue de l'administration).
     *
     * @param  list<int>  $mediaIds
     * @return array<int, MonthRow> par identifiant de média
     */
    public function forMonth(ReportMonth $month, array $mediaIds, DateTimeInterface $now): array
    {
        $clicks = DB::table('click_counts')
            ->whereIn('media_id', $mediaIds)
            ->whereBetween('date', [$month->firstDay(), $month->lastDay()])
            ->groupBy('media_id')
            ->selectRaw('media_id, sum(clicks) as clicks, sum(newsletter_clicks) as newsletter_clicks')
            ->get()
            ->keyBy('media_id');
        $letters = DB::table('media_monthly_stats')
            ->whereIn('media_id', $mediaIds)
            ->where('month', $month->key())
            ->pluck('letters', 'media_id');

        $partial = $month->equals($this->currentMonth($now));
        $rows = [];
        foreach ($mediaIds as $id) {
            $c = $clicks->get($id);
            $rows[$id] = MonthlyReportBuilder::row(
                $month,
                $partial,
                (int) ($c->clicks ?? 0),
                (int) ($c->newsletter_clicks ?? 0),
                (int) ($letters[$id] ?? 0),
                $this->threshold(),
            );
        }

        return $rows;
    }

    /**
     * Les mois proposés dans l'administration : ceux de la fiche publique, le plus récent d'abord.
     *
     * @return list<ReportMonth>
     */
    public function availableMonths(DateTimeInterface $now): array
    {
        return array_map(static fn (MonthRow $r): ReportMonth => $r->month, $this->builder->build([], [], $this->currentMonth($now), $this->months(), $this->threshold(), $this->since())->rows);
    }

    /** Premier mois où l'instance a compté un clic ou une lettre, tous médias confondus. */
    private function since(): ?ReportMonth
    {
        $firstClick = DB::table('click_counts')->min('date');
        $firstLetters = DB::table('media_monthly_stats')->min('month');

        $candidates = [];
        if (is_string($firstClick) && $firstClick !== '') {
            $candidates[] = ReportMonth::fromDate(substr($firstClick, 0, 10));
        }
        if (is_string($firstLetters) && $firstLetters !== '') {
            $candidates[] = ReportMonth::fromKey($firstLetters);
        }
        usort($candidates, static fn (ReportMonth $a, ReportMonth $b): int => $a->compare($b));

        return $candidates[0] ?? null;
    }
}
