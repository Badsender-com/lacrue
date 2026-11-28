<?php

declare(strict_types=1);

namespace App\Domain\Reports;

/** Une ligne du rapport : un mois, ses trois nombres déjà passés au seuil, et s'il est en cours. */
final class MonthRow
{
    public function __construct(
        public readonly ReportMonth $month,
        public readonly bool $partial,
        public readonly MaskedCount $articleClicks,
        public readonly MaskedCount $newsletterClicks,
        public readonly MaskedCount $letters,
    ) {}
}
