<?php

declare(strict_types=1);

namespace App\Domain\Selection;

use DateTimeImmutable;

/** Un article qui peut entrer dans une rubrique. */
final readonly class Candidate
{
    public function __construct(
        public int $articleId,
        public int $mediaId,
        public DateTimeImmutable $firstSeenAt,
        public ?DateTimeImmutable $freshAt = null,
    ) {}

    /** Date effective (ADR 008) : sert au tri et au poids de tirage. */
    public function date(): DateTimeImmutable
    {
        return $this->freshAt ?? $this->firstSeenAt;
    }
}
