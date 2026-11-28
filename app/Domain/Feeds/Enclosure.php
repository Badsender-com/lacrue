<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

/** Fichier joint à un article : image, audio ou vidéo. */
final readonly class Enclosure
{
    public function __construct(
        public string $url,
        public ?string $type = null,
        public ?string $medium = null,
    ) {}

    public function isImage(): bool
    {
        return $this->medium === 'image' || str_starts_with((string) $this->type, 'image/');
    }

    public function isAudio(): bool
    {
        return $this->medium === 'audio' || str_starts_with((string) $this->type, 'audio/');
    }

    public function isVideo(): bool
    {
        return $this->medium === 'video' || str_starts_with((string) $this->type, 'video/');
    }
}
