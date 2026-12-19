<?php

declare(strict_types=1);

namespace App\Domain\Classification;

/**
 * Reconnaît les racines du dictionnaire dans un texte (catégorie, titre, adresse).
 *
 * Règles, appliquées mot à mot après normalisation (minuscules, sans accents, ponctuation en espaces) :
 * - une racine de plus de 3 lettres reconnaît les mots qui commencent par elle
 *   (« ecolog » : « écologie », « écologiques ») ;
 * - une racine de 3 lettres ou moins doit être le mot entier (« art » ne reconnaît pas « article ») ;
 * - une racine de plusieurs mots se reconnaît dans cet ordre, chaque mot suivant les deux règles
 *   (« mega bassine » : « méga-bassines ») ;
 * - un mot exclu d'un thème (ADR 031) ne compte pour aucune racine de ce thème, avec la même règle
 *   de début de mot (« livreur » écarte « livreurs » de la racine « livre » de Culture et idées).
 */
final class DictionaryMatcher
{
    public const SHORT_ROOT_MAX = 3;

    /** Au-delà (caractères, une fois normalisée), une catégorie est un bout de phrase, pas une rubrique : elle ne donne pas le genre. */
    public const MAX_GENRE_CATEGORY = 80;

    /** @var array<string, list<list<string>>> slug => racines découpées en mots */
    private array $themeRoots = [];

    /** @var array<string, list<string>> slug => mots exclus du thème, normalisés (ADR 031) */
    private array $themeExclusions = [];

    /** @var array<string, list<list<string>>> genre => racines découpées en mots */
    private array $genreRoots = [];

    /** @var array<string, list<string>> genre => motifs qui empêchent le titre seul de donner le genre */
    private array $genreExclusions = [];

    /** @var list<list<string>> */
    private array $paywallRoots = [];

    /** @var list<list<string>> mentions d'accès réservé lues dans l'extrait (ADR 042) */
    private array $paywallMentions = [];

    /** @var list<list<string>> marqueurs de contenu sponsorisé (ADR 027) */
    private array $sponsoredRoots = [];

    /** @var list<list<string>> mentions de contenu sponsorisé lues au début de l'extrait (ADR 027) */
    private array $sponsoredOpenings = [];

    /** @var array<string, true> noms d'agences normalisés (« agence france presse ») */
    private array $agencies = [];

    /** @var array<string, true> rubriques « ailleurs » normalisées (« a lire ailleurs ») */
    private array $elsewhereSections = [];

    /** @var array<string, true> marqueurs d'accès libre, normalisés, comparés à la catégorie entière */
    private array $freeMarkers = [];

    /** @var array<string, true> valeurs normalisées à ignorer */
    private array $noise = [];

    /** @var list<string> motifs de valeurs à ignorer (dates d'édition, numéros…) */
    private array $noisePatterns = [];

    public function __construct(Dictionary $dictionary, private readonly Normalizer $normalizer = new Normalizer)
    {
        foreach ($dictionary->themeWords() as $slug => $roots) {
            $this->themeRoots[$slug] = $this->split($roots);
        }
        foreach ($dictionary->themeExclusions() as $slug => $excluded) {
            $excluded = array_values(array_filter(array_map($this->normalizer->normalize(...), $excluded), static fn (string $w): bool => $w !== ''));
            if ($excluded !== []) {
                $this->themeExclusions[$slug] = $excluded;
            }
        }
        foreach ($dictionary->genres as $genre => $roots) {
            $this->genreRoots[$genre] = $this->split($roots);
        }
        foreach ($dictionary->genreExclusions as $genre => $patterns) {
            $this->genreExclusions[$genre] = array_map(Dictionary::pattern(...), $patterns);
        }
        $this->paywallRoots = $this->split($dictionary->paywallMarkers);
        $this->paywallMentions = $this->split($dictionary->paywallMentions);
        $this->sponsoredRoots = $this->split($dictionary->sponsoredMarkers);
        $this->sponsoredOpenings = $this->split($dictionary->sponsoredOpenings);
        foreach ($this->split($dictionary->elsewhereSections) as $section) {
            $this->elsewhereSections[implode(' ', $section)] = true;
        }
        foreach ($this->split($dictionary->agencies) as $agency) {
            $this->agencies[implode(' ', $agency)] = true;
        }
        foreach ($dictionary->freeMarkers as $marker) {
            $this->freeMarkers[$this->normalizer->normalize($marker)] = true;
        }
        foreach ($dictionary->noise as $value) {
            $this->noise[$this->normalizer->normalize($value)] = true;
        }
        $this->noisePatterns = array_map(Dictionary::pattern(...), $dictionary->noisePatterns);
    }

    /**
     * Valeur sans valeur de classement : « Non classé », « À la une »… (comparée en entier), ou une
     * rubrique qui change à chaque numéro ou chaque jour (« Edition du 2026-11-24 », « Numéro 23 »).
     */
    public function isNoise(string $value): bool
    {
        $normalized = $this->normalizer->normalize($value);
        if ($normalized === '' || isset($this->noise[$normalized])) {
            return true;
        }
        foreach ($this->noisePatterns as $pattern) {
            if (preg_match($pattern, $normalized) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Thèmes reconnus dans un texte, avec les racines qui les ont déclenchés.
     *
     * @return array<string, list<string>> slug => racines reconnues
     */
    public function themes(string $text): array
    {
        $words = $this->words($text);
        if ($words === []) {
            return [];
        }

        $found = [];
        foreach ($this->themeRoots as $slug => $roots) {
            $matched = $this->matchingRoots($roots, $this->withoutExcluded($words, $this->themeExclusions[$slug] ?? []));
            if ($matched !== []) {
                $found[$slug] = $matched;
            }
        }

        return $found;
    }

    /**
     * Le genre se lit dans le texte de l'article (titre, dernier segment de l'adresse) et dans ce que
     * le média déclare (catégories du flux, rubriques de l'adresse).
     *
     * Un motif d'exclusion qui répond dans le texte (« le parquet ouvre une enquête ») l'empêche de
     * donner le genre à lui seul. Ce que le média déclare compte (catégorie « Enquêtes »), sauf une
     * catégorie qui répond elle-même à un motif (« Enquête sociale », « Enquêter ») ou trop longue
     * pour être une rubrique (un bout de phrase collé dans les étiquettes).
     *
     * @param  list<string>  $declared  catégories du flux et rubriques de l'adresse
     */
    public function hasGenre(string $genre, string $text, array $declared = []): bool
    {
        $roots = $this->genreRoots[$genre] ?? [];
        foreach ($declared as $value) {
            $normalized = $this->normalizer->normalize($value);
            if (mb_strlen($normalized) > self::MAX_GENRE_CATEGORY || $this->isGenreExcluded($genre, $normalized)) {
                continue;
            }
            if ($this->matchingRoots($roots, $this->words($value)) !== []) {
                return true;
            }
        }

        if ($this->isGenreExcluded($genre, $this->normalizer->normalize($text))) {
            return false;
        }

        return $this->matchingRoots($roots, $this->words($text)) !== [];
    }

    private function isGenreExcluded(string $genre, string $normalized): bool
    {
        foreach ($this->genreExclusions[$genre] ?? [] as $pattern) {
            if (preg_match($pattern, $normalized) === 1) {
                return true;
            }
        }

        return false;
    }

    public function hasPaywallMarker(string $text): bool
    {
        return $this->matchingRoots($this->paywallRoots, $this->words($text)) !== [];
    }

    /** L'extrait dit-il que l'article est réservé (« Cet article est disponible pour les abonné·es ») ? ADR 042. */
    public function hasPaywallMention(string $excerpt): bool
    {
        return $this->paywallMentions !== [] && $this->matchingRoots($this->paywallMentions, $this->words($excerpt)) !== [];
    }

    /**
     * Une catégorie dit-elle que l'article est en accès libre ? Comparaison à la valeur entière
     * (« Accès libre »), pour ne pas prendre « transports gratuits » pour un marqueur.
     *
     * @param  list<string>  $categories
     */
    public function hasFreeMarker(array $categories): bool
    {
        foreach ($categories as $category) {
            if (isset($this->freeMarkers[$this->normalizer->normalize($category)])) {
                return true;
            }
        }

        return false;
    }

    /** Le texte (catégories et titre) dit-il que l'article est sponsorisé ou de la publicité (ADR 027) ? */
    public function hasSponsoredMarker(string $text): bool
    {
        return $this->matchingRoots($this->sponsoredRoots, $this->words($text)) !== [];
    }

    /**
     * L'extrait commence-t-il par une mention de contenu sponsorisé (« Article publié dans le cadre d'un
     * partenariat… ») ? Seul le tout début compte : un article qui parle de publireportages plus loin
     * dans son extrait reste un article (ADR 027).
     */
    public function hasSponsoredOpening(string $excerpt): bool
    {
        $words = $this->words($excerpt);
        foreach ($this->sponsoredOpenings as $root) {
            if (count($words) >= count($root) && $this->containsSequence(array_slice($words, 0, count($root)), $root)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Une des catégories est-elle une rubrique de textes venus d'ailleurs (« À lire ailleurs »,
     * « Infos globales », ADR 032) ? La valeur entière compte, pas un mot qu'elle contient.
     *
     * @param  list<string>  $categories
     */
    public function hasElsewhereSection(array $categories): bool
    {
        foreach ($categories as $category) {
            if (isset($this->elsewhereSections[$this->normalizer->normalize($category)])) {
                return true;
            }
        }

        return false;
    }

    /**
     * L'article est-il une dépêche d'agence (ADR 040) ? Oui quand un des auteurs déclarés par le flux
     * est une agence, ou que son nom figure entre parenthèses dans l'auteur (« Agence France Presse
     * (AFP) »), ou que l'extrait commence par une ligne de dépêche : un lieu puis l'agence entre
     * parenthèses et un tiret (« Madrid (AFP) – »), ou que l'auteur est « La rédaction avec » une agence,
     * sans autre signature. Les noms se comparent mot pour mot, sans racine.
     */
    public function isWire(?string $author, string $excerpt): bool
    {
        if ($this->agencies === []) {
            return false;
        }
        // « La rédaction avec AFP » : dépêche réécrite par la rédaction, sans signature d'une personne.
        if (preg_match('/^\s*(?:la\s+)?r[ée]daction\s+avec\s+(?:l[\'’]\s*)?([^,;&]{1,40}?)\s*$/iu', (string) $author, $m) === 1
            && isset($this->agencies[$this->normalizer->normalize($m[1])])) {
            return true;
        }
        foreach (preg_split('/\s*[,;&]\s*|\s+(?:et|and)\s+|[()]/u', (string) $author, flags: PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            if (isset($this->agencies[$this->normalizer->normalize($part)])) {
                return true;
            }
        }
        if (preg_match('/^[^()\n]{1,60}?\(([^()]{1,40})\)\s*[-–—]/u', ltrim($excerpt), $m) === 1) {
            foreach (preg_split('/[\/,]/u', $m[1]) ?: [] as $part) {
                if (isset($this->agencies[$this->normalizer->normalize($part)])) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Texte à comparer tiré d'une adresse : les segments du chemin seulement, sans le nom de
     * domaine, l'extension ni les paramètres (« /ecologie/la-zad-resiste.html » → « ecologie la zad resiste »).
     */
    public function pathText(string $url): string
    {
        $path = (string) (parse_url($url, PHP_URL_PATH) ?? '');
        $path = (string) preg_replace('/\.(?:html?|php|aspx?)$/i', '', rawurldecode($path));

        return $this->normalizer->normalize($path);
    }

    /**
     * @param  list<list<string>>  $roots
     * @param  list<string>  $words
     * @return list<string>
     */
    private function matchingRoots(array $roots, array $words): array
    {
        $matched = [];
        foreach ($roots as $root) {
            if ($this->containsSequence($words, $root)) {
                $matched[] = implode(' ', $root);
            }
        }

        return $matched;
    }

    /**
     * @param  list<string>  $words
     * @param  list<string>  $root
     */
    private function containsSequence(array $words, array $root): bool
    {
        $last = count($words) - count($root);
        for ($start = 0; $start <= $last; $start++) {
            foreach ($root as $offset => $part) {
                if (! $this->wordMatches($words[$start + $offset], $part)) {
                    continue 2;
                }
            }

            return true;
        }

        return false;
    }

    /**
     * Le mot exclu est remplacé par un vide, qui ne répond à aucune racine : une racine de plusieurs
     * mots ne peut pas non plus l'enjamber.
     *
     * @param  list<string>  $words
     * @param  list<string>  $excluded
     * @return list<string>
     */
    private function withoutExcluded(array $words, array $excluded): array
    {
        if ($excluded === []) {
            return $words;
        }

        return array_map(function (string $word) use ($excluded): string {
            foreach ($excluded as $exclusion) {
                if ($this->wordMatches($word, $exclusion)) {
                    return '';
                }
            }

            return $word;
        }, $words);
    }

    private function wordMatches(string $word, string $root): bool
    {
        return strlen($root) <= self::SHORT_ROOT_MAX ? $word === $root : str_starts_with($word, $root);
    }

    /** @return list<string> */
    private function words(string $text): array
    {
        $normalized = $this->normalizer->normalize($text);

        return $normalized === '' ? [] : explode(' ', $normalized);
    }

    /**
     * @param  list<string>  $roots
     * @return list<list<string>>
     */
    private function split(array $roots): array
    {
        $split = [];
        foreach ($roots as $root) {
            $normalized = $this->normalizer->normalize($root);
            if ($normalized !== '') {
                $split[] = explode(' ', $normalized);
            }
        }

        return $split;
    }
}
