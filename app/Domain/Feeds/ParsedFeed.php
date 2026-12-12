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
        /** Langue déclarée par le flux (`language`, `dc:language`, xml:lang du flux), telle que lue (ADR 026). */
        public ?string $language = null,
        /** Mots-clés collés dans une seule dc:subject, découpés à la lecture (PackedKeywords). */
        public bool $packedKeywords = false,
        /** Éléments laissés de côté faute de lien vers une page du site (`<link>`). */
        public int $itemsWithoutLink = 0,
        /** Logiciel qui produit le flux (`<generator>`), nom stable (FeedGenerator) ; null s'il ne le dit pas. */
        public ?string $generator = null,
    ) {}
}
