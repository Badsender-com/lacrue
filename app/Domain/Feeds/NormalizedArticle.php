<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

use App\Enums\ContentFormat;
use DateTimeImmutable;

/** Un article prêt à enregistrer : textes décodés et sans balises, lien nettoyé, extrait coupé. */
final readonly class NormalizedArticle
{
    /** @param  list<string>  $categories */
    public function __construct(
        public string $guid,
        public string $url,
        public string $title,
        public ?string $excerpt,
        public ?string $imageUrl,
        public ContentFormat $format,
        public ?DateTimeImmutable $publishedAt,
        public array $categories,
    ) {}
}
