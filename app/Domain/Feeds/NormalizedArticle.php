<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

use App\Enums\ContentFormat;
use App\Enums\Paywalled;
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
        /** Code de langue (« fr », « en »), ou null si rien ne la dit (ADR 026). */
        public ?string $language = null,
        /** Adresse du premier fichier son joint (ADR 033). */
        public ?string $audioUrl = null,
        /** Auteurs déclarés par le flux, noms seulement (ADR 040). */
        public ?string $author = null,
        /** Statut payant que l'élément déclare (ADR 042). */
        public ?Paywalled $paywalled = null,
    ) {}
}
