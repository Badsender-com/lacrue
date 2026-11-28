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
    ) {}

    public function candidate(): Candidate
    {
        return new Candidate($this->id, $this->mediaId, $this->firstSeenAt, $this->freshAt);
    }
}
