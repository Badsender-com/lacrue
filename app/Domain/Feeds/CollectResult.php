<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

use App\Enums\FetchPace;

/** Bilan de la lecture d'un flux. */
final readonly class CollectResult
{
    public function __construct(
        public FetchStatus $status,
        public int $itemsCount = 0,
        public int $newCount = 0,
        public int $nextIntervalMinutes = 0,
        public ?string $error = null,
        public ?FetchPace $pace = null,
        /** Articles déjà connus qui ont reçu une catégorie nouvelle du flux. */
        public int $enrichedCount = 0,
    ) {}
}
