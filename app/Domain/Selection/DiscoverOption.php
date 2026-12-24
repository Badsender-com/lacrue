<?php

declare(strict_types=1);

namespace App\Domain\Selection;

/** Un média qu'on peut faire découvrir : repris, avec une infolettre. */
final readonly class DiscoverOption
{
    /** @param  list<string>  $themes  thèmes par défaut du média */
    public function __construct(
        public int $mediaId,
        public array $themes,
        /** Région du média s'il est local. */
        public ?string $region = null,
        /** @var list<string> zones locales du média hors pays découpés en régions (ADR 048) */
        public array $zones = [],
    ) {}
}
