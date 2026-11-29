<?php

declare(strict_types=1);

namespace App\Domain\Images;

use InvalidArgumentException;

/**
 * Adresses des copies : /i/{empreinte}.{extension}, sur le domaine de l'instance. L'empreinte est
 * le SHA-256 de l'adresse d'origine : la même pour tous les lecteurs, sans rien qui désigne une
 * personne ni une édition.
 */
final class ImageUrls
{
    public const HASH_PATTERN = '[0-9a-f]{64}';

    /**
     * Empreinte d'une copie : celle de l'adresse pour une image d'article ; pour un logo ou une icône,
     * celle de l'usage et de l'adresse, pour qu'une même image (l'image de partage d'un média qui sert
     * aussi de logo) ait une copie par usage, chacune allégée à sa façon.
     */
    public static function hash(string $sourceUrl, ImagePurpose $purpose = ImagePurpose::Article): string
    {
        $key = trim($sourceUrl);

        return hash('sha256', $purpose === ImagePurpose::Article ? $key : $purpose->value.':'.$key);
    }

    public static function isHash(string $value): bool
    {
        return preg_match('/^'.self::HASH_PATTERN.'$/D', $value) === 1;
    }

    /** Chemin sur le site (pages publiques, où la politique de contenu n'accepte que l'instance). */
    public static function path(string $hash, ImageType $type): string
    {
        if (! self::isHash($hash)) {
            throw new InvalidArgumentException('Empreinte d’image invalide.');
        }

        return '/i/'.$hash.'.'.$type->extension();
    }

    /** Adresse absolue (la lettre) : toujours sur l'adresse de l'instance (APP_URL). */
    public static function absolute(string $appUrl, string $hash, ImageType $type): string
    {
        $base = rtrim($appUrl, '/');
        if (preg_match('#^https?://[^/?\#@\s]+(/[^?\#\s]*)?$#i', $base) !== 1) {
            throw new InvalidArgumentException('Adresse de l’instance invalide.');
        }

        return $base.self::path($hash, $type);
    }
}
