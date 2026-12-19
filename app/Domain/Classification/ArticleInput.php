<?php

declare(strict_types=1);

namespace App\Domain\Classification;

use App\Enums\ContentFormat;
use App\Enums\Paywalled;
use App\Enums\PaywallStatus;

/** Ce que le classement sait d'un article et de son média. Aucune donnée sur les lecteurs. */
final readonly class ArticleInput
{
    /**
     * @param  string  $excerpt  extrait de l'article (le chapo, environ 200 caractères), tel qu'enregistré à la collecte
     * @param  list<string>  $categories  catégories du flux telles que lues (décodées), et rubriques de l'adresse (« /monde/ »)
     * @param  list<string>  $mediaThemes  thèmes par défaut du média, dans l'ordre
     * @param  array<string, ?string>  $validatedMappings  valeur normalisée => thème (null : ignorée), correspondances validées ou écartées du média
     * @param  array<string, true>  $knownMappings  valeurs normalisées déjà présentes dans category_mappings, quel que soit leur statut
     * @param  array<string, true>  $excludedMappings  valeurs normalisées des catégories hors sélection du média (ADR 027)
     */
    public function __construct(
        public string $title,
        public string $url,
        public array $categories,
        public array $mediaThemes,
        public ?string $mediaRegion,
        public ?PaywallStatus $mediaPaywall,
        public ContentFormat $format,
        public array $validatedMappings = [],
        public array $knownMappings = [],
        public string $excerpt = '',
        public array $excludedMappings = [],
        /** Genre déclaré par un flux de rubrique du média (« enquete », ADR 029) : toujours retenu. */
        public ?string $declaredGenre = null,
        /** Auteurs déclarés par le flux, noms seulement (ADR 040). */
        public ?string $author = null,
        /** Statut payant déclaré par l'élément du flux ou par son flux (ADR 042). */
        public ?Paywalled $declaredPaywalled = null,
        /** Nom du média : retiré du texte avant la recherche des thèmes (« Mediacités » n'est pas un mot sur les médias, ADR 043). */
        public ?string $mediaName = null,
        /** Code du pays du média (« QC ») : ses noms ne rangent pas l'article en International (ADR 043). */
        public ?string $mediaCountry = null,
        /** Thème déclaré par le flux de l'article, à la place du thème principal du média quand rien d'autre ne range l'article (ADR 043). */
        public ?string $feedTheme = null,
        /** Média sur un seul sujet : son thème principal est toujours gardé (ADR 043). */
        public bool $singleSubject = false,
    ) {}
}
