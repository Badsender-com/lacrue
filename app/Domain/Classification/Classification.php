<?php

declare(strict_types=1);

namespace App\Domain\Classification;

use App\Enums\ContentFormat;
use App\Enums\Paywalled;

/** Résultat du classement d'un article. */
final readonly class Classification
{
    /**
     * @param  list<ThemeAssignment>  $themes  un thème peut venir de plusieurs sources
     * @param  list<string>  $regions
     * @param  list<ProposedMapping>  $proposedMappings
     * @param  bool  $isSponsored  contenu sponsorisé, d'après les marqueurs du dictionnaire (ADR 027)
     * @param  bool  $inExcludedCategory  porte une catégorie que l'équipe a mise hors sélection (ADR 027)
     * @param  bool  $isWire  dépêche d'agence, d'après l'auteur ou le début de l'extrait (ADR 040)
     */
    public function __construct(
        public array $themes,
        public array $regions,
        public bool $isInvestigation,
        public Paywalled $paywalled,
        public ContentFormat $format,
        public array $proposedMappings,
        public bool $isSponsored = false,
        public bool $inExcludedCategory = false,
        /** @var list<string> départements cités (« FR-38 »), par leur nom ou leur préfecture (ADR 038) */
        public array $subdivisions = [],
        public bool $isWire = false,
    ) {}

    /** @return list<string> thèmes distincts, dans l'ordre d'attribution */
    public function themeSlugs(): array
    {
        return array_values(array_unique(array_map(static fn (ThemeAssignment $t): string => $t->theme, $this->themes)));
    }
}
