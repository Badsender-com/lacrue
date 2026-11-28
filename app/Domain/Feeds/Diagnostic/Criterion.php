<?php

declare(strict_types=1);

namespace App\Domain\Feeds\Diagnostic;

/**
 * Un critère du diagnostic : son niveau et le cas observé. Les textes (constat et conseil)
 * sont dans lang/fr/diagnostic.php, sous criteria.{key}.{outcome}, pour être relus et adaptés
 * par l'équipe d'une instance sans toucher au code.
 */
final readonly class Criterion
{
    /** @param  array<string, int|string>  $params  valeurs à insérer dans les textes */
    public function __construct(
        public string $key,
        public DiagnosticLevel $level,
        public string $outcome,
        public array $params = [],
    ) {}
}
