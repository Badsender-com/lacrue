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
 *    Un thème trouvé dans le titre (ou l'adresse) passe avant un thème trouvé dans l'extrait seulement
 *    (ADR 043). Le nom du média est retiré du texte, et les noms de son pays ne rangent pas en
 *    International (un média québécois qui parle du Québec parle de chez lui).
 * 4. Si ni catégorie ni mot ne donne de thème : le thème du flux s'il en déclare un, sinon le thème
 *    principal du média, un seul (ADR 043). Un média sur un seul sujet garde toujours son thème principal.
 * Lieux, à part (rubriques locales) : la région d'un média local, et les régions citées.
 * Puis : genre enquête, format, contenu payant.
 * Enfin, ce qui tient un article hors des lettres (ADR 027) : un marqueur de contenu sponsorisé
 * dans le titre ou les catégories (liste « sponsorise » du dictionnaire) ou au tout début de l'extrait
 * (liste « sponsorise_debut_extrait »), ou une catégorie que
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

    public function __construct(
        private readonly DictionaryMatcher $matcher,
        private readonly PlaceMatcher $places,
        private readonly Normalizer $normalizer = new Normalizer,
        private readonly UrlSections $urlSections = new UrlSections,
        private readonly FormatWords $formatWords = new FormatWords,
    ) {}

    /**
     * Thème suggéré pour une catégorie à relire : le premier que le dictionnaire y trouve. Une
     * catégorie qui nomme une région ou un département n'en reçoit pas (« Boulogne-sur-Mer » n'est
     * pas l'écologie) : un lieu se lit par les lieux, pas par les thèmes. Un pays garde l'international.
     */
    public function suggestTheme(string $category): ?string
    {
        if ($this->places->regions($category) !== [] || $this->places->subdivisions($category) !== []) {
            return null;
        }

        return array_key_first($this->matcher->themes($category));
    }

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
            if ($this->matcher->isNoise($value) || $this->isAuthorName($value)) {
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
                $proposed[$normalized] ??= new ProposedMapping($value, $normalized, $this->suggestTheme($value));
            }
        }

        // Pour les thèmes, seul le dernier segment de l'adresse est lu comme des mots : les
        // rubriques passent par les correspondances. Elles servent en revanche au genre et au format.
        $roots = [];
        foreach ([$input->title, $this->urlSections->slug($input->url)] as $text) {
            foreach ($this->themesIn($text, $input) as $theme => $found) {
                $roots[$theme] = array_values(array_unique([...($roots[$theme] ?? []), ...$found]));
            }
        }
        $inTitle = array_fill_keys(array_keys($roots), true);

        // Une racine vue dans le titre et dans l'extrait compte deux fois ; mais un thème du titre
        // passe avant un thème de l'extrait seul (ADR 043).
        $score = array_map('count', $roots);
        foreach ($this->themesIn($input->excerpt, $input) as $theme => $found) {
            $score[$theme] = ($score[$theme] ?? 0) + count($found);
            $roots[$theme] = array_values(array_unique([...($roots[$theme] ?? []), ...$found]));
        }

        $themes = $this->rank($byCategory, $roots, $score, $inTitle);
        $primary = $input->mediaThemes[0] ?? null;
        if ($themes === []) {
            // Un seul thème par défaut : le second thème d'un média rangeait à tort tout ce qui ne
            // contenait aucun mot connu (ADR 043). Le flux d'une série peut déclarer le sien.
            $default = $input->feedTheme ?? $primary;
            $themes = $default === null ? [] : [new ThemeAssignment($default, ThemeSource::MediaDefault, self::WEIGHT_MEDIA_DEFAULT)];
        } elseif ($input->singleSubject && $primary !== null && ! in_array($primary, array_column($themes, 'theme'), true)) {
            // Média sur un seul sujet : son thème principal d'abord, puis le premier thème trouvé.
            $first = $themes[0]->theme;
            $others = array_values(array_filter($themes, static fn (ThemeAssignment $a): bool => $a->theme === $first));
            $themes = [new ThemeAssignment($primary, ThemeSource::MediaDefault, self::WEIGHT_MEDIA_DEFAULT), ...$others];
        }

        $regions = [];
        $subdivisions = [];
        foreach ([$input->title, ...$useful] as $text) {
            foreach ($this->places->regions($text) as $region) {
                $regions[] = $region;
            }
            foreach ($this->places->subdivisions($text) as $code) {
                // Une zone d'un autre pays ne situe que l'article d'un média de ce pays (ADR 049) :
                // écrit par un média français, « Bruxelles » parle le plus souvent de l'Union européenne.
                if (str_starts_with($code, 'FR-') || ($input->mediaCountry !== null && str_starts_with($code, strtoupper($input->mediaCountry).'-'))) {
                    $subdivisions[] = $code;
                }
            }
        }
        // La région du média, sauf quand l'article ne cite que des lieux d'autres régions (un média
        // d'Occitanie qui parle de Marseille parle de Provence-Alpes-Côte d'Azur), ou quand le média le
        // range dans une rubrique de textes venus d'ailleurs (« À lire ailleurs », ADR 032).
        $elsewhere = $this->matcher->hasElsewhereSection([...$input->categories, ...$this->urlSections->sections($input->url)]);
        if ($input->mediaRegion !== null && ! $elsewhere && ($regions === [] || in_array($input->mediaRegion, $regions, true))) {
            array_unshift($regions, $input->mediaRegion);
        }

        $sections = $this->urlSections->sections($input->url);

        return new Classification(
            themes: $this->deduplicate($themes),
            regions: array_values(array_unique($regions)),
            isInvestigation: $input->declaredGenre === 'enquete'
                || $this->matcher->hasGenre('enquete', $input->title.' '.$this->urlSections->slug($input->url), [...$useful, ...$sections]),
            paywalled: $this->paywalled($input),
            format: $this->format($input->format, implode(' ', [...$sections, ...$input->categories]), $input->title), // « Podcast » est du bruit pour les thèmes, pas pour le format
            proposedMappings: array_values($proposed),
            isSponsored: $this->matcher->hasSponsoredMarker(implode(' ', [$input->title, ...$input->categories]))
                || $this->matcher->hasSponsoredOpening($input->excerpt),
            isWire: $this->matcher->isWire($input->author, $input->excerpt),
            inExcludedCategory: $inExcludedCategory,
            subdivisions: array_values(array_unique($subdivisions)),
        );
    }

    /**
     * Catégories et mots ensemble, MAX_THEMES thèmes au plus : d'abord ceux que donnent les deux
     * sources ; s'il n'y en a pas, le thème de catégorie le plus cité (ADR 030) ; puis ceux des mots
     * (le plus de racines d'abord), puis les autres thèmes de catégorie.
     * Un thème gardé est enregistré une fois par source qui le donne.
     *
     * @param  list<ThemeAssignment>  $byCategory
     * @param  array<string, list<string>>  $roots  thème => racines reconnues dans le titre, l'adresse et l'extrait
     * @param  array<string, int>  $score  thème => nombre de racines, celles du titre et celles de l'extrait comptées chacune
     * @param  array<string, true>  $inTitle  thèmes trouvés dans le titre ou l'adresse : ils passent d'abord
     * @return list<ThemeAssignment>
     */
    private function rank(array $byCategory, array $roots, array $score, array $inTitle = []): array
    {
        $categories = [];
        $categoryCount = [];
        foreach ($byCategory as $assignment) {
            $categories[$assignment->theme] ??= $assignment;
            $categoryCount[$assignment->theme] = ($categoryCount[$assignment->theme] ?? 0) + 1;
        }

        $both = array_keys(array_intersect_key($categories, $roots));
        $wordsOnly = array_keys(array_diff_key($roots, $categories));
        $categoriesOnly = array_keys(array_diff_key($categories, $roots));
        $byScore = static fn (string $a, string $b): int => [isset($inTitle[$b]), $score[$b] ?? 0, $a] <=> [isset($inTitle[$a]), $score[$a] ?? 0, $b];
        usort($both, $byScore);
        usort($wordsOnly, $byScore);
        usort($categoriesOnly, static fn (string $a, string $b): int => [$categoryCount[$b], $a] <=> [$categoryCount[$a], $b]);

        // Sans thème commun, la catégorie du média la plus citée prend la première place (ADR 030) :
        // des racines trop larges ne doivent pas évincer ce que le média et l'équipe ont dit de l'article.
        $themes = $both === [] && $categoriesOnly !== []
            ? [array_shift($categoriesOnly), ...$wordsOnly, ...$categoriesOnly]
            : [...$both, ...$wordsOnly, ...$categoriesOnly];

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
     * Thèmes reconnus dans un texte, sans le nom du média (« Mediacités », « Mediatico ») et sans les
     * racines qui ne sont qu'un nom de son pays (« quebec », « canada » pour un média québécois, ADR 043).
     *
     * @return array<string, list<string>>
     */
    private function themesIn(string $text, ArticleInput $input): array
    {
        $name = $input->mediaName === null ? '' : $this->normalizer->normalize($input->mediaName);
        if ($name !== '') {
            $text = trim(str_replace(' '.$name.' ', ' ', ' '.$this->normalizer->normalize($text).' '));
        }
        $found = $this->matcher->themes($text);
        if ($input->mediaCountry === null || $found === []) {
            return $found;
        }

        $home = $this->places->namesOfCountry($input->mediaCountry);
        $kept = [];
        foreach ($found as $theme => $roots) {
            $roots = array_values(array_filter($roots, static function (string $root) use ($home): bool {
                foreach ($home as $placeName) {
                    if ($placeName === $root || str_starts_with($placeName.' ', $root.' ') || (strlen($root) > 3 && str_starts_with($placeName, $root))) {
                        return false;
                    }
                }

                return true;
            }));
            if ($roots !== []) {
                $kept[$theme] = $roots;
            }
        }

        return $kept;
    }

    /**
     * Catégorie qui a la forme d'un nom d'auteur, « Nom, Prénom » (« Marcoux, Julie », « McGinn,
     * Carrie Anna ») : elle ne dit rien du sujet et n'est jamais proposée à la relecture. Un lieu
     * connu de part et d'autre de la virgule (« Gaza, Cisjordanie ») reste une catégorie.
     */
    private function isAuthorName(string $value): bool
    {
        $name = "\\p{Lu}[\\p{L}'’]*(?:-\\p{Lu}?[\\p{L}'’]+)*";
        if (preg_match("/^({$name}(?: {$name})?), ({$name}(?: {$name}){0,2})$/u", trim($value), $parts) !== 1) {
            return false;
        }

        return $this->places->regions($parts[1]) === [] && $this->places->regions($parts[2]) === []
            && $this->places->countries($parts[1]) === [] && $this->places->countries($parts[2]) === [];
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

    /**
     * Les marqueurs d'accès réservé se lisent dans les catégories du flux : dans un titre, « abonnés »
     * ou « payant » parle presque toujours d'autre chose (« 288 000 abonnés sur Instagram »). Pour un
     * média mixte viennent ensuite le statut déclaré par l'élément ou par son flux, puis une mention
     * d'accès réservé dans l'extrait (ADR 042). Sinon l'article reste « inconnu », et n'est pas envoyé
     * aux lecteurs qui ne veulent que du libre.
     */
    private function paywalled(ArticleInput $input): Paywalled
    {
        return match (true) {
            $input->mediaPaywall === PaywallStatus::Paid => Paywalled::Yes,
            $input->mediaPaywall === PaywallStatus::Free => Paywalled::No,
            $this->matcher->hasPaywallMarker(implode(' ', $input->categories)) => Paywalled::Yes,
            $this->matcher->hasFreeMarker($input->categories) => Paywalled::No,
            $input->declaredPaywalled === Paywalled::Yes || $input->declaredPaywalled === Paywalled::No => $input->declaredPaywalled,
            $this->matcher->hasPaywallMention($input->excerpt) => Paywalled::Yes,
            default => Paywalled::Unknown,
        };
    }

    /**
     * Le fichier joint décide (collecte) ; à défaut, les catégories et les rubriques de l'adresse
     * (« /podcasts/ », « /videos/ »), puis un marqueur entre crochets dans le titre (« [Podcast] »).
     * Le reste du titre et le dernier segment de l'adresse ne sont pas lus, pour qu'« …-emissions-de-co2 »
     * ne devienne pas un podcast.
     */
    private function format(ContentFormat $current, string $signals, string $title): ContentFormat
    {
        if ($current !== ContentFormat::Article) {
            return $current;
        }

        return $this->formatWords->format($signals) ?? $this->formatWords->titleMarker($title) ?? $current;
    }
}
