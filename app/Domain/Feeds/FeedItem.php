<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

use App\Enums\ContentFormat;
use App\Enums\Paywalled;
use DateTimeImmutable;

/**
 * Un article tel que lu dans le flux, avant nettoyage (ArticleNormalizer, T06).
 * Titre, catégories, extrait et contenu sont du texte HTML tel que rendu par SimplePie :
 * balises et entités possibles (« & » arrive en « &amp; », une entité encodée deux fois
 * en « &amp;#233; »). Le nettoyage décode et retire les balises.
 */
final readonly class FeedItem
{
    /**
     * @param  list<string>  $categories
     * @param  list<Enclosure>  $enclosures
     */
    public function __construct(
        public string $guid,
        public string $link,
        public string $title,
        public ?DateTimeImmutable $publishedAt,
        public ?DateTimeImmutable $updatedAt,
        public array $categories,
        public ?string $summary,
        public ?string $content,
        public ?string $imageUrl,
        public array $enclosures,
        public bool $hasGuid = true,
        /** Attribut xml:lang de l'élément de l'article, tel que lu (ADR 026). */
        public ?string $language = null,
        /** Auteurs déclarés par le flux (dc:creator, author, itunes:author), noms seulement, séparés par des virgules. */
        public ?string $author = null,
        /** Statut payant que l'élément déclare lui-même (balise accessPermission, ADR 042 ; fin du texte chez Substack, ADR 052) ; null : il ne dit rien. */
        public ?Paywalled $paywalled = null,
    ) {}

    /** Format déduit des fichiers joints : podcast pour un son, vidéo pour une vidéo. */
    public function formatFromEnclosures(): ?ContentFormat
    {
        foreach ($this->enclosures as $enclosure) {
            if ($enclosure->isAudio()) {
                return ContentFormat::Podcast;
            }
            if ($enclosure->isVideo()) {
                return ContentFormat::Video;
            }
        }

        return null;
    }
}
