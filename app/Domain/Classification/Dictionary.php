<?php

declare(strict_types=1);

namespace App\Domain\Classification;

use InvalidArgumentException;

/**
 * Dictionnaire des thèmes : thèmes, genres et leurs exclusions, valeurs à ignorer, marqueurs de contenu payant et de contenu
 * sponsorisé (ADR 027) viennent
 * de data/dictionnaire.json ; les racines de mots des thèmes viennent de la base (table theme_words,
 * ADR 016), amorcée depuis le fichier, comme leurs mots exclus (table theme_word_exclusions, ADR 031).
 */
final class Dictionary
{
    /** @var array<string, string> slug => libellé, dans l'ordre du fichier */
    private array $labels = [];

    /** @var array<string, string> libellé normalisé => slug */
    private array $slugsByLabel = [];

    /**
     * @param  list<array{slug: string, label: string, mots: list<string>, exclus?: list<string>}>  $themes
     * @param  array<string, list<string>>  $genres
     * @param  list<string>  $noise
     * @param  list<string>  $paywallMarkers
     * @param  list<string>  $freeMarkers
     * @param  list<string>  $noisePatterns  expressions régulières, comparées à la valeur normalisée
     * @param  array<string, list<string>>  $genreExclusions  genre => expressions régulières, comparées au titre normalisé
     * @param  list<string>  $sponsoredMarkers  marqueurs de contenu sponsorisé (liste « sponsorise », ADR 027)
     * @param  list<string>  $sponsoredOpenings  mentions de contenu sponsorisé lues au début de l'extrait seulement
     *                                           (liste « sponsorise_debut_extrait », ADR 027)
     * @param  list<string>  $agencies  agences de presse (liste « agences », ADR 040)
     * @param  list<string>  $elsewhereSections  rubriques de textes venus d'ailleurs (liste « rubriques_ailleurs », ADR 032)
     * @param  list<string>  $paywallMentions  mentions d'accès réservé lues dans l'extrait (liste « payant_extrait », ADR 042)
     */
    public function __construct(
        private readonly array $themes,
        public readonly array $genres,
        public readonly array $noise,
        public readonly array $paywallMarkers,
        public readonly array $freeMarkers = [],
        private readonly Normalizer $normalizer = new Normalizer,
        public readonly array $noisePatterns = [],
        public readonly array $genreExclusions = [],
        public readonly array $sponsoredMarkers = [],
        public readonly array $sponsoredOpenings = [],
        public readonly array $agencies = [],
        public readonly array $elsewhereSections = [],
        public readonly array $paywallMentions = [],
    ) {
        foreach ($noisePatterns as $pattern) {
            self::assertValidPattern($pattern, 'Motif de bruit invalide dans le dictionnaire');
        }
        foreach ($genreExclusions as $genre => $patterns) {
            foreach ($patterns as $pattern) {
                self::assertValidPattern($pattern, "Motif d'exclusion du genre {$genre} invalide dans le dictionnaire");
            }
        }
        foreach ($themes as $theme) {
            $this->labels[$theme['slug']] = $theme['label'];
            $this->slugsByLabel[$this->normalizer->normalize($theme['label'])] = $theme['slug'];
        }
    }

    /**
     * @param  array<string, list<string>>|null  $words  racines par thème, lues en base (ADR 016) ; un thème
     *                                                   absent garde les racines du fichier
     * @param  array<string, list<string>>|null  $exclusions  mots exclus par thème, lus en base (ADR 031) ;
     *                                                        null : ceux du fichier
     */
    public static function fromFile(string $path, ?array $words = null, ?array $exclusions = null): self
    {
        $json = is_file($path) ? file_get_contents($path) : false;
        if ($json === false) {
            throw new InvalidArgumentException("Dictionnaire introuvable : {$path}");
        }

        /** @var array{themes: list<array{slug: string, label: string, mots: list<string>, exclus?: list<string>}>, genres?: array<string, list<string>>, genres_exclusions?: array<string, list<string>>, bruit?: list<string>, bruit_motifs?: list<string>, payant?: list<string>, libre?: list<string>, sponsorise?: list<string>, sponsorise_debut_extrait?: list<string>, agences?: list<string>, rubriques_ailleurs?: list<string>, payant_extrait?: list<string>} $data */
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        $themes = $data['themes'];
        if ($words !== null) {
            foreach ($themes as $i => $theme) {
                if (($words[$theme['slug']] ?? []) !== []) {
                    $themes[$i]['mots'] = $words[$theme['slug']];
                }
            }
        }
        if ($exclusions !== null) {
            // La base fait foi pour tous les thèmes : un thème sans ligne n'a pas de mot exclu.
            foreach ($themes as $i => $theme) {
                $themes[$i]['exclus'] = $exclusions[$theme['slug']] ?? [];
            }
        }

        return new self($themes, $data['genres'] ?? [], $data['bruit'] ?? [], $data['payant'] ?? [], $data['libre'] ?? [], noisePatterns: $data['bruit_motifs'] ?? [], genreExclusions: $data['genres_exclusions'] ?? [], sponsoredMarkers: $data['sponsorise'] ?? [], sponsoredOpenings: $data['sponsorise_debut_extrait'] ?? [], agencies: $data['agences'] ?? [], elsewhereSections: $data['rubriques_ailleurs'] ?? [], paywallMentions: $data['payant_extrait'] ?? []);
    }

    /** Un motif invalide est une erreur du fichier : on s'arrête net plutôt que d'ignorer le motif. */
    private static function assertValidPattern(string $pattern, string $message): void
    {
        set_error_handler(static fn (): bool => true);
        try {
            $valid = preg_match(self::pattern($pattern), '') !== false;
        } finally {
            restore_error_handler();
        }
        if (! $valid) {
            throw new InvalidArgumentException("{$message} : {$pattern}");
        }
    }

    /** Un motif du fichier, prêt pour preg_match (délimiteurs, Unicode). */
    public static function pattern(string $pattern): string
    {
        return '~'.str_replace('~', '\\~', $pattern).'~u';
    }

    /** @return array<string, string> slug => libellé */
    public function themeLabels(): array
    {
        return $this->labels;
    }

    /** @return array<string, list<string>> slug => racines de mots */
    public function themeWords(): array
    {
        $words = [];
        foreach ($this->themes as $theme) {
            $words[$theme['slug']] = $theme['mots'];
        }

        return $words;
    }

    /** @return array<string, list<string>> slug => mots exclus (ADR 031), pour chaque thème */
    public function themeExclusions(): array
    {
        $exclusions = [];
        foreach ($this->themes as $theme) {
            $exclusions[$theme['slug']] = $theme['exclus'] ?? [];
        }

        return $exclusions;
    }

    public function hasTheme(string $slug): bool
    {
        return isset($this->labels[$slug]);
    }

    /** Slug d'un thème à partir de son libellé (« Écologie et climat » → « ecologie-et-climat »). */
    public function slugForLabel(string $label): ?string
    {
        return $this->slugsByLabel[$this->normalizer->normalize($label)] ?? null;
    }
}
