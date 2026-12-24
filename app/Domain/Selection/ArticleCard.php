<?php

declare(strict_types=1);

namespace App\Domain\Selection;

use App\Enums\ContentFormat;
use App\Enums\Paywalled;
use DateTimeImmutable;

/** Ce que la composition sait d'un article de la période : son classement et son média. */
final readonly class ArticleCard
{
    /**
     * @param  list<string>  $themes  tous les thèmes de l'article
     * @param  list<string>  $regions
     */
    public function __construct(
        public int $id,
        public int $mediaId,
        public ?string $mediaCountry,
        public array $themes,
        public array $regions,
        public ContentFormat $format,
        public Paywalled $paywalled,
        public bool $isInvestigation,
        public bool $hasImage,
        public DateTimeImmutable $firstSeenAt,
        public ?DateTimeImmutable $freshAt = null,
        /** Région du média s'il est local, null pour un média national ou étranger. */
        public ?string $mediaRegion = null,
        /** @var list<string> zones du média local (ADR 037), codes ISO 3166-2 */
        public array $mediaSubdivisions = [],
        /** @var list<string> départements que l'article cite, par leur nom ou leur préfecture (ADR 038) */
        public array $subdivisions = [],
        /**
         * @var list<string> zones du média qui sont des zones locales par elles-mêmes : celles d'un pays
         *                   sans régions au-dessus d'elles dans data/lieux.json (province belge, canton, ADR 048)
         */
        public array $mediaLocalZones = [],
    ) {}

    /** Média local : rangé dans une région, ou publiant dans des zones qui sont des zones locales (ADR 048). */
    public function isLocal(): bool
    {
        return $this->mediaRegion !== null || $this->mediaLocalZones !== [];
    }

    /**
     * Le média est-il local à l'une des zones choisies par le lecteur (sa région, ou l'une de ses zones) ?
     *
     * @param  list<string>  $regions
     * @param  list<string>  $codes
     */
    public function mediaCovers(array $regions, array $codes): bool
    {
        return ($this->mediaRegion !== null && in_array($this->mediaRegion, $regions, true))
            || ($codes !== [] && array_intersect($this->mediaSubdivisions, $codes) !== []);
    }

    /**
     * L'article touche-t-il l'un de ces départements : son média local y publie, ou il les cite ?
     *
     * @param  list<string>  $codes
     */
    public function concerns(array $codes): bool
    {
        return $codes !== [] && (array_intersect($this->mediaSubdivisions, $codes) !== [] || array_intersect($this->subdivisions, $codes) !== []);
    }

    public function candidate(): Candidate
    {
        return new Candidate($this->id, $this->mediaId, $this->firstSeenAt, $this->freshAt);
    }
}
