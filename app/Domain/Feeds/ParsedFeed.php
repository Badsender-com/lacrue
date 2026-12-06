<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

/** Un flux lu : ses informations générales et ses articles, dans l'ordre du flux. */
final readonly class ParsedFeed
{
    /** @param  list<FeedItem>  $items */
    public function __construct(
        public ?string $title,
        public ?string $link,
        public ?string $logoUrl,
        public array $items,
        /** Mots-clés collés dans une seule dc:subject, découpés à la lecture (PackedKeywords). */
        public bool $packedKeywords = false,
    ) {}
}
