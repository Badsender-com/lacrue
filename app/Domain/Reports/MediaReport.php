<?php

declare(strict_types=1);

namespace App\Domain\Reports;

/** Le rapport d'un média : ses mois, le plus récent d'abord, et le seuil appliqué. */
final class MediaReport
{
    /** @param list<MonthRow> $rows */
    public function __construct(
        public readonly array $rows,
        public readonly int $threshold,
    ) {}

    public function row(ReportMonth $month): ?MonthRow
    {
        foreach ($this->rows as $row) {
            if ($row->month->equals($month)) {
                return $row;
            }
        }

        return null;
    }
}
