<?php

declare(strict_types=1);

namespace App\Domain\Images;

/**
 * Formats d'image acceptés pour une copie (T39, ADR 019). Le SVG n'en fait pas partie : c'est un
 * document (scripts, liens, ressources extérieures), pas une image.
 */
enum ImageType: string
{
    case Jpeg = 'image/jpeg';
    case Png = 'image/png';
    case Webp = 'image/webp';
    case Gif = 'image/gif';

    public static function fromImagetype(int $type): ?self
    {
        return match ($type) {
            IMAGETYPE_JPEG => self::Jpeg,
            IMAGETYPE_PNG => self::Png,
            IMAGETYPE_WEBP => self::Webp,
            IMAGETYPE_GIF => self::Gif,
            default => null,
        };
    }

    public static function fromExtension(string $extension): ?self
    {
        foreach (self::cases() as $case) {
            if ($case->extension() === $extension) {
                return $case;
            }
        }

        return null;
    }

    public function extension(): string
    {
        return match ($this) {
            self::Jpeg => 'jpg',
            self::Png => 'png',
            self::Webp => 'webp',
            self::Gif => 'gif',
        };
    }

    /** Les premiers octets attendus : le type se lit sur le contenu, jamais sur l'en-tête Content-Type. */
    public function matchesSignature(string $bytes): bool
    {
        return match ($this) {
            self::Jpeg => str_starts_with($bytes, "\xFF\xD8\xFF"),
            self::Png => str_starts_with($bytes, "\x89PNG\r\n\x1A\n"),
            self::Gif => str_starts_with($bytes, 'GIF87a') || str_starts_with($bytes, 'GIF89a'),
            self::Webp => str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP',
        };
    }
}
