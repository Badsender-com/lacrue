<?php

declare(strict_types=1);

namespace App\Domain\Classification;

use App\Enums\ContentFormat;
use App\Enums\Paywalled;
use App\Enums\PaywallStatus;
use App\Enums\ThemeSource;

/**
 * Classe un article, sans base de données ni appel extérieur (ADR 003 : pas d'IA).
 *
 * Thèmes (ADR 024 et 025, qui révisent l'ADR 017) :
 * 1. Catégories du flux et rubriques de l'adresse (ADR 023) : seules les correspondances
 *    validées comptent ; une valeur inconnue devient une correspondance proposée, avec la
 *    suggestion du dictionnaire.
 * 2. Mots du titre, du dernier segment de l'adresse et de l'extrait (ADR 025), via le
 *    dictionnaire, lus même quand une catégorie est validée.
 * 3. Les deux sources s'additionnent, MAX_THEMES thèmes au plus : d'abord ceux que donnent à
 *    la fois une catégorie et les mots, puis ceux des mots (le plus de racines reconnues
 *    d'abord, celles du titre et celles de l'extrait comptées chacune), puis ceux des
 *    catégories ; à égalité, l'ordre alphabétique des identifiants.
 * 4. Si ni catégorie ni mot ne donne de thème : thème par défaut du média.
 * Lieux, à part (rubriques locales) : la région d'un média local, et les régions citées.
 * Puis : genre enquête, format, contenu payant.
 * Enfin, ce qui tient un article hors des lettres (ADR 027) : un marqueur de contenu sponsorisé
 * dans le titre ou les catégories (liste « sponsorise » du dictionnaire), ou une catégorie que
 * l'équipe a mise hors sélection (les appels aux dons d'un média, par exemple).
 *
 * C'est la composition qui place l'article dans une seule rubrique.
 */
final class Classifier
{
    /** Nombre de thèmes qu'un article garde au plus quand catégories et mots le rangent. */
    public const MAX_THEMES = 2;

    public const WEIGHT_MEDIA_DEFAULT = 1;

    public const WEIGHT_KEYWORDS = 2;

    public const WEIGHT_CATEGORY = 3;

    private const PODCAST_WORDS = ['podcast', 'podcasts', 'emission', 'emissions', 'radio', 'balado', 'baladodiffusion'];

    private const VIDEO_WORDS = ['video', 'videos', 'documentaire video', 'web tv', 'webtv'];

    public function __construct(
        private readonly DictionaryMatcher $matcher,
        private readonly PlaceMatcher $places,
        private readonly Normalizer $normalizer = new Normalizer,
        private readonly UrlSections $urlSections = new UrlSections,
    ) {}

    public function classify(ArticleInput $input): Classification
    {
        $byCategory = [];
        $proposed = [];
        $inExcludedCategory = false;

        $useful = [];
        foreach ($input->categories as $value) {
            // Avant le bruit : une catégorie hors sélection l'est même si elle ne range rien.
            if (isset($input->excludedMappings[$this->normalizer->normalize($value)])) {
                $inExcludedCategory = true;
            }
            if ($this->matcher->isNoise($value)) {
                continue;
            }
            $useful[] = $value;
            $normalized = $this->normalizer->normalize($value);

            if (array_key_exists($normalized, $input->validatedMappings)) {
                $theme = $input->validatedMappings[$normalized];
                if ($theme !== null) {
                    $byCategory[] = new ThemeAssignment($theme, ThemeSource::Category, self::WEIGHT_CATEGORY, $value);
                }
            } elseif (! isset($input->knownMappings[$normalized])) {
                $suggestion = array_key_first($this->matcher->themes($value));
                $proposed[$normalized] ??= new ProposedMapping($value, $normalized, $suggestion);
            }
        }

        // L'adresse entière sert au genre et au format ; pour les thèmes, seul son dernier
        // segment est lu comme des mots : les rubriques passent par les correspondances.
        $path = $this->matcher->pathText($input->url);
        $roots = [];
        foreach ([$input->title, $this->urlSections->slug($input->url)] as $text) {
            foreach ($this->matcher->themes($text) as $theme => $found) {
                $roots[$theme] = array_values(array_unique([...($roots[$theme] ?? []), ...$found]));
            }
        }

        // L'extrait compte autant que le titre : une racine vue dans les deux compte deux fois.
        $score = array_map('count', $roots);
        foreach ($this->matcher->themes($input->excerpt) as $theme => $found) {
            $score[$theme] = ($score[$theme] ?? 0) + count($found);
            $roots[$theme] = array_values(array_unique([...($roots[$theme] ?? []), ...$found]));
        }

        $themes = $this->rank($byCategory, $roots, $score);
        if ($themes === []) {
            $themes = array_map(
                static fn (string $theme): ThemeAssignment => new ThemeAssignment($theme, ThemeSource::MediaDefault, self::WEIGHT_MEDIA_DEFAULT),
                $input->mediaThemes,
            );
        }

        $regions = $input->mediaRegion === null ? [] : [$input->mediaRegion];
        foreach ([$input->title, ...$useful] as $text) {
            foreach ($this->places->regions($text) as $region) {
                $regions[] = $region;
            }
        }

        $signals = implode(' ', [$input->title, $path, ...$useful]);

        return new Classification(
            themes: $this->deduplicate($themes),
            regions: array_values(array_unique($regions)),
            isInvestigation: $this->matcher->hasGenre('enquete', $signals),
            paywalled: $this->paywalled($input->mediaPaywall, implode(' ', [$input->title, ...$input->categories]), $input->categories),
            format: $this->format($input->format, implode(' ', [$path, ...$input->categories])), // « Podcast » est du bruit pour les thèmes, pas pour le format
            proposedMappings: array_values($proposed),
            isSponsored: $this->matcher->hasSponsoredMarker(implode(' ', [$input->title, ...$input->categories])),
            inExcludedCategory: $inExcludedCategory,
        );
    }

    /**
     * Catégories et mots ensemble, MAX_THEMES thèmes au plus : d'abord ceux que donnent les deux
     * sources, puis ceux des mots (le plus de racines d'abord), puis ceux des catégories.
     * Un thème gardé est enregistré une fois par source qui le donne.
     *
     * @param  list<ThemeAssignment>  $byCategory
     * @param  array<string, list<string>>  $roots  thème => racines reconnues dans le titre, l'adresse et l'extrait
     * @param  array<string, int>  $score  thème => nombre de racines, celles du titre et celles de l'extrait comptées chacune
     * @return list<ThemeAssignment>
     */
    private function rank(array $byCategory, array $roots, array $score): array
    {
        $categories = [];
        foreach ($byCategory as $assignment) {
            $categories[$assignment->theme] ??= $assignment;
        }

        $themes = array_keys($categories + $roots);
        usort($themes, static fn (string $a, string $b): int => [
            isset($categories[$b], $roots[$b]), $score[$b] ?? 0, $a,
        ] <=> [
            isset($categories[$a], $roots[$a]), $score[$a] ?? 0, $b,
        ]);

        $kept = [];
        foreach (array_slice($themes, 0, self::MAX_THEMES) as $theme) {
            if (isset($categories[$theme])) {
                $kept[] = $categories[$theme];
            }
            if (isset($roots[$theme])) {
                $kept[] = new ThemeAssignment($theme, ThemeSource::Keywords, self::WEIGHT_KEYWORDS, implode(', ', $roots[$theme]));
            }
        }

        return $kept;
    }

    /**
     * Un même thème par une même source ne compte qu'une fois.
     *
     * @param  list<ThemeAssignment>  $themes
     * @return list<ThemeAssignment>
     */
    private function deduplicate(array $themes): array
    {
        $unique = [];
        foreach ($themes as $assignment) {
            $unique[$assignment->theme.'|'.$assignment->source->value] ??= $assignment;
        }

        return array_values($unique);
    }

    /** @param  list<string>  $categories */
    private function paywalled(?PaywallStatus $status, string $signals, array $categories): Paywalled
    {
        return match (true) {
            $status === PaywallStatus::Paid => Paywalled::Yes,
            $status === PaywallStatus::Free => Paywalled::No,
            $this->matcher->hasPaywallMarker($signals) => Paywalled::Yes,
            $this->matcher->hasFreeMarker($categories) => Paywalled::No,
            default => Paywalled::Unknown,
        };
    }

    /** Le fichier joint décide (collecte) ; à défaut, les catégories et l'adresse. */
    private function format(ContentFormat $current, string $signals): ContentFormat
    {
        if ($current !== ContentFormat::Article) {
            return $current;
        }

        $words = ' '.$this->normalizer->normalize($signals).' ';
        foreach (self::PODCAST_WORDS as $word) {
            if (str_contains($words, " {$word} ")) {
                return ContentFormat::Podcast;
            }
        }
        foreach (self::VIDEO_WORDS as $word) {
            if (str_contains($words, " {$word} ")) {
                return ContentFormat::Video;
            }
        }

        return $current;
    }
}
