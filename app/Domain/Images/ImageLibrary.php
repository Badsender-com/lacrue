<?php

declare(strict_types=1);

namespace App\Domain\Images;

use App\Models\ImageCopy;
use Carbon\CarbonImmutable;

/**
 * Trouve la copie d'une image pour la lettre ou une page : jamais l'adresse d'origine. Sans copie,
 * pas d'image. Ne télécharge rien (la copie est faite à l'avance par lacrue:cache-images) : ni la
 * composition, ni l'envoi, ni l'ouverture de la lettre ne font de requête vers le média.
 */
final class ImageLibrary
{
    /** @var array<string, ImageType|false> */
    private array $types = [];

    /** @var array<string, true> */
    private array $touched = [];

    public function __construct(private readonly string $appUrl) {}

    /**
     * Adresse absolue de la copie, pour la lettre ; note que l'image sert encore (une fois par jour au
     * plus), pour que la purge la garde tant que des éditions récentes l'utilisent.
     */
    public function emailUrl(?string $sourceUrl): ?string
    {
        $hash = $this->hashOf($sourceUrl);
        $type = $hash === null ? null : $this->typeOf($hash);
        if ($hash === null || $type === null) {
            return null;
        }
        $this->touch($hash);

        return ImageUrls::absolute($this->appUrl, $hash, $type);
    }

    /** Chemin de la copie sur le site (fiche d'un média : la politique de contenu n'accepte que l'instance). */
    public function pagePath(?string $sourceUrl, ImagePurpose $purpose = ImagePurpose::Article): ?string
    {
        $hash = $this->hashOf($sourceUrl, $purpose);
        $type = $hash === null ? null : $this->typeOf($hash);

        return $hash === null || $type === null ? null : ImageUrls::path($hash, $type);
    }

    private function hashOf(?string $sourceUrl, ImagePurpose $purpose = ImagePurpose::Article): ?string
    {
        return $sourceUrl === null || trim($sourceUrl) === '' ? null : ImageUrls::hash($sourceUrl, $purpose);
    }

    private function typeOf(string $hash): ?ImageType
    {
        if (! array_key_exists($hash, $this->types)) {
            $row = ImageCopy::query()->select(['hash', 'mime_type'])->whereNotNull('content')->find($hash);
            $this->types[$hash] = $row?->type() ?? false;
        }

        return $this->types[$hash] === false ? null : $this->types[$hash];
    }

    private function touch(string $hash): void
    {
        if (isset($this->touched[$hash])) {
            return;
        }
        $this->touched[$hash] = true;
        $today = CarbonImmutable::now()->startOfDay();
        ImageCopy::query()->whereKey($hash)
            ->where(fn ($q) => $q->whereNull('last_used_at')->orWhere('last_used_at', '<', $today))
            ->update(['last_used_at' => CarbonImmutable::now()]);
    }
}
