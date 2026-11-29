<?php

declare(strict_types=1);

namespace App\Domain\Mail;

/** Un article tel qu'il s'affiche dans la lettre : titre, extrait, média, liens. Jamais le texte complet. */
final readonly class ItemView
{
    public function __construct(
        public int $id,
        public string $mediaName,
        public int $mediaId,
        public string $formatLabel,
        public string $dateLabel,
        public string $title,
        public ?string $excerpt,
        public string $url,
        public string $readLabel,
        public ?string $newsletterUrl,
        public ?string $feedUrl,
        public bool $paywalled,
        public ?string $imageUrl = null,
        /** Région d'un média local, montrée hors de la rubrique de sa région ; null sinon. */
        public ?string $placeLabel = null,
    ) {}
}
