<?php

declare(strict_types=1);

namespace App\Domain\Classification;

use App\Domain\Feeds\LinkPlatform;

/**
 * Rubriques lues dans l'adresse d'un article (ADR 023) : les segments du chemin placés avant
 * le dernier, qui porte le titre. « /monde/asie/le-titre » donne « /monde/ » et « /asie/ ».
 *
 * Ces rubriques sont traitées comme les catégories du flux : elles passent par les
 * correspondances relues à la main, et ne sont jamais comparées aux mots du dictionnaire.
 * Les segments sans lettres (dates, numéros) et ceux de moins de 3 caractères sont laissés, comme
 * « index.php » des permaliens WordPress. Une adresse de plateforme (YouTube, Ausha, Spotify…) n'en
 * donne aucune : son chemin est fait par la plateforme. Le numéro de saison d'une série est retiré
 * (« /face-a-face-b-saison-5/ » donne « /face-a-face-b/ »), pour que chaque saison ne reparte pas en attente.
 */
final class UrlSections
{
    public const MAX_SECTIONS = 4;

    private const MIN_LENGTH = 3;

    private const IGNORED = ['index php'];

    public function __construct(private readonly Normalizer $normalizer = new Normalizer) {}

    /** @return list<string> rubriques, écrites « /segment/ », sans doublon */
    public function sections(string $url): array
    {
        if (LinkPlatform::isKnownPlatform($url)) {
            return [];
        }
        $segments = $this->segments($url);
        array_pop($segments);

        $sections = [];
        foreach ($segments as $segment) {
            $segment = (string) preg_replace('/[-_]saison[-_]?\d{1,3}$/iu', '', $segment);
            $normalized = $this->normalizer->normalize($segment);
            if (strlen($normalized) < self::MIN_LENGTH || preg_match('/[a-z]/', $normalized) !== 1 || in_array($normalized, self::IGNORED, true)) {
                continue;
            }
            $sections[$normalized] ??= '/'.mb_substr($segment, 0, 200).'/';
            if (count($sections) === self::MAX_SECTIONS) {
                break;
            }
        }

        return array_values($sections);
    }

    /** Dernier segment de l'adresse, celui qui porte le titre, sans extension. */
    public function slug(string $url): string
    {
        $segments = $this->segments($url);
        $last = $segments === [] ? '' : $segments[count($segments) - 1];

        return (string) preg_replace('/\.(?:html?|php|aspx?)$/i', '', $last);
    }

    /** @return list<string> segments du chemin, décodés, sans les vides */
    private function segments(string $url): array
    {
        $path = rawurldecode((string) (parse_url($url, PHP_URL_PATH) ?? ''));

        return array_values(array_filter(explode('/', $path), static fn (string $s): bool => trim($s) !== ''));
    }
}
