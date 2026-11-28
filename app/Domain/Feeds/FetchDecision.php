<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

use App\Enums\FetchPace;

/** Intervalle choisi pour un flux, et pourquoi (T40). */
final readonly class FetchDecision
{
    public function __construct(
        public int $minutes,
        public FetchPace $pace,
        public int $slowerReads = 0,
        /** Palier que le rythme mesuré permettrait, avant hystérésis. */
        public ?int $targetMinutes = null,
    ) {}
}
