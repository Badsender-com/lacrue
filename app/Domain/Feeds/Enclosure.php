<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

/**
 * Fichier joint à un article : image, audio ou vidéo.
 *
 * L'attribut `medium` (media:content) dit ce qu'est le fichier ; il passe avant le type MIME, qui
 * décrit seulement le conteneur : PeerTube donne `type="audio/mp4" medium="video"` pour une vidéo.
 * Sans medium ni type, une image se reconnaît à l'extension de son adresse (`media:content` sans
 * attribut, comme chez Blast).
 */
final readonly class Enclosure
{
    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'];

    private const MEDIUMS = ['image', 'audio', 'video'];

    public function __construct(
        public string $url,
        public ?string $type = null,
        public ?string $medium = null,
    ) {}

    public function isImage(): bool
    {
        return $this->kind() === 'image';
    }

    public function isAudio(): bool
    {
        return $this->kind() === 'audio';
    }

    public function isVideo(): bool
    {
        return $this->kind() === 'video';
    }

    /** image, audio, video, ou null : medium d'abord, puis type MIME, puis extension (images seulement). */
    private function kind(): ?string
    {
        $medium = strtolower(trim((string) $this->medium));
        if (in_array($medium, self::MEDIUMS, true)) {
            return $medium;
        }

        $type = strtolower(trim((string) $this->type));
        foreach (self::MEDIUMS as $kind) {
            if (str_starts_with($type, $kind.'/')) {
                return $kind;
            }
        }
        if ($type !== '') {
            return null;
        }

        $path = parse_url($this->url, PHP_URL_PATH);
        $extension = strtolower(pathinfo(is_string($path) ? $path : '', PATHINFO_EXTENSION));

        return in_array($extension, self::IMAGE_EXTENSIONS, true) ? 'image' : null;
    }
}
