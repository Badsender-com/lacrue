<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

/**
 * Langue d'un article, déterminée sans deviner le texte (ADR 026) : un code de langue sur deux
 * lettres (« fr », « en »), ou null quand rien ne la dit.
 *
 * Ordre, du plus précis au plus général :
 * 1. l'attribut xml:lang de l'élément de l'article, à défaut un marqueur en tête de son titre (« [EN] »)
 *    ou une catégorie comme « En Català » (lus par ArticleNormalizer, ADR 044) ;
 * 2. un segment de langue en tête du chemin de son adresse (« /en/… », « /es-mx/… ») ;
 * 3. la langue déclarée par le flux (`language`, `dc:language`, xml:lang du flux).
 *
 * L'adresse passe avant le flux : un média qui publie ses traductions dans le même flux
 * (Vertige Media, adresses « /en/… ») déclare une seule langue pour tout le flux.
 */
final class ArticleLanguage
{
    /**
     * Codes reconnus en tête d'adresse, avec leur nom. Liste fermée : un segment court comme
     * « /tv/ » ou « /eu/ » (Europe) est une rubrique, pas une langue.
     */
    public const URL_LANGUAGES = [
        'fr' => 'français',
        'en' => 'anglais',
        'es' => 'espagnol',
        'de' => 'allemand',
        'it' => 'italien',
        'pt' => 'portugais',
        'nl' => 'néerlandais',
        'ca' => 'catalan',
        'ar' => 'arabe',
        'br' => 'breton',
        'oc' => 'occitan',
        'pl' => 'polonais',
        'ru' => 'russe',
        'uk' => 'ukrainien',
        'tr' => 'turc',
        'el' => 'grec',
        'zh' => 'chinois',
        'ja' => 'japonais',
    ];

    public function resolve(?string $itemLanguage, ?string $feedLanguage, string $url): ?string
    {
        return self::fromTag($itemLanguage) ?? self::fromUrl($url) ?? self::fromTag($feedLanguage);
    }

    /** Code d'une étiquette de langue (« fr-FR », « en_US », « FR ») : la langue principale, en minuscules. */
    public static function fromTag(?string $tag): ?string
    {
        if ($tag === null) {
            return null;
        }

        return preg_match('/^\s*([a-z]{2,3})(?:[-_][a-z0-9]{1,8})*\s*$/i', $tag, $m) === 1 ? strtolower($m[1]) : null;
    }

    /** Langue donnée par le premier segment du chemin (« https://site.fr/en/article » → « en »), sinon null. */
    public static function fromUrl(string $url): ?string
    {
        $path = parse_url($url, PHP_URL_PATH);
        if (! is_string($path)) {
            return null;
        }
        $first = strtolower(explode('/', ltrim($path, '/'), 2)[0]);
        // Le segment doit être suivi d'un autre : « /en » seul est une page, pas un article traduit.
        if (! str_contains(ltrim($path, '/'), '/')) {
            return null;
        }

        if (preg_match('/^([a-z]{2})(?:[-_][a-z]{2})?$/', $first, $m) !== 1) {
            return null;
        }

        return isset(self::URL_LANGUAGES[$m[1]]) ? $m[1] : null;
    }

    /**
     * Catégories qui disent la langue de l'article (ADR 044), comparées en minuscules : « En Català »
     * (Made in Perpignan). Un nom de langue seul (« Occitan ») peut être un sujet : seules ces formes comptent.
     */
    public const CATEGORY_LANGUAGES = [
        'en català' => 'ca', 'in english' => 'en', 'english version' => 'en', 'en anglais' => 'en',
        'en español' => 'es', 'en castellano' => 'es', 'e brezhoneg' => 'br', 'en breton' => 'br',
        'en occitan' => 'oc', 'en òc' => 'oc', 'auf deutsch' => 'de', 'in italiano' => 'it',
    ];

    /** @param  list<string>  $categories  Langue donnée par une catégorie (CATEGORY_LANGUAGES), sinon null. */
    public static function fromCategories(array $categories): ?string
    {
        foreach ($categories as $category) {
            $code = self::CATEGORY_LANGUAGES[mb_strtolower(trim($category))] ?? null;
            if ($code !== null) {
                return $code;
            }
        }

        return null;
    }

    /** Nom d'une langue pour les pages publiques (« français ») ; le code s'il n'est pas connu. */
    public static function label(string $code): string
    {
        return self::URL_LANGUAGES[$code] ?? $code;
    }
}
