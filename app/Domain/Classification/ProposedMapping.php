<?php

declare(strict_types=1);

namespace App\Domain\Classification;

/** Catégorie inconnue du média, à relire (T12), avec le thème suggéré par le dictionnaire. */
final readonly class ProposedMapping
{
    public function __construct(
        public string $value,
        public string $normalizedValue,
        public ?string $suggestedTheme,
    ) {}
}
