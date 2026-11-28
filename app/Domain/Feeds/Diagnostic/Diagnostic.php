<?php

declare(strict_types=1);

namespace App\Domain\Feeds\Diagnostic;

/** Diagnostic du flux d'un média : un statut, la raison principale, les critères. */
final readonly class Diagnostic
{
    /** @param  list<Criterion>  $criteria */
    public function __construct(
        public DiagnosticStatus $status,
        public ?Criterion $mainReason,
        public array $criteria,
    ) {}

    /** @return list<Criterion> les critères à améliorer ou bloquants, les plus graves d'abord */
    public function issues(): array
    {
        $issues = array_values(array_filter(
            $this->criteria,
            static fn (Criterion $c): bool => in_array($c->level, [DiagnosticLevel::Blocking, DiagnosticLevel::Improve], true),
        ));
        usort($issues, static fn (Criterion $a, Criterion $b): int => $a->level->rank() <=> $b->level->rank());

        return $issues;
    }
}
