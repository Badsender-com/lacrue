<?php

declare(strict_types=1);

namespace App\Domain\Selection;

use App\Enums\ContentFormat;
use App\Enums\Frequency;
use InvalidArgumentException;

/** Réglages déclarés par un lecteur, tels que la composition les utilise. */
final readonly class ReaderSettings
{
    /** Médias au territoire international : repris quel que soit le pays choisi. */
    public const ALWAYS_COUNTRIES = ['INT', 'EU'];

    /**
     * @param  list<string>  $themes  slugs dans l'ordre du lecteur ; vide = tous les thèmes, rangés par nombre d'articles
     * @param  list<string>  $countries  codes de la colonne pays des médias (FR, BE, CH, QC, TN, MA, DZ) ; vide = tous
     * @param  list<string>  $regions  zones locales, chacune ajoute une rubrique : slug d'une région française, ou code
     *                                 d'une zone d'un autre pays (« BE-BRU », « CH-GE », ADR 048)
     * @param  list<ContentFormat>  $formats  vide = tous
     * @param  list<int>  $priorityMediaIds
     * @param  list<int>  $excludedMediaIds
     * @param  bool  $otherLocalMedia  médias locaux d'autres zones que les siennes aussi (sinon : seulement ceux de ses zones)
     * @param  array<string, list<string>>  $subdivisions  zone locale choisie => zones dont les médias passent en premier dans
     *                                                     sa rubrique : départements choisis (ADR 038), ou la zone elle-même (ADR 048)
     */
    public function __construct(
        public Frequency $frequency,
        public array $themes,
        public array $countries,
        public array $regions,
        public array $formats,
        public bool $investigationsOnly,
        public bool $excludePaywalled,
        public int $maxItems,
        public array $priorityMediaIds = [],
        public array $excludedMediaIds = [],
        public bool $otherLocalMedia = false,
        public array $subdivisions = [],
    ) {}

    /** @return list<string> toutes les zones à privilégier */
    public function allSubdivisions(): array
    {
        return array_merge([], ...array_values($this->subdivisions));
    }

    /**
     * Réglages d'un profil de test (data/profils-exemple.json), écrit avec les mots français du relevé.
     *
     * @param  array<string, mixed>  $profile
     * @param  array<string, int>  $mediaIdsBySlug
     */
    public static function fromProfile(array $profile, array $mediaIdsBySlug = []): self
    {
        $frequency = match ($profile['rythme'] ?? null) {
            'quotidien' => Frequency::Daily,
            'biquotidien' => Frequency::TwiceDaily,
            'hebdo', 'hebdomadaire' => Frequency::Weekly,
            default => throw new InvalidArgumentException('Rythme inconnu : '.json_encode($profile['rythme'] ?? null)),
        };

        $formats = array_map(static fn (string $f): ContentFormat => match ($f) {
            'revue' => ContentFormat::Magazine,
            default => ContentFormat::from($f),
        }, (array) ($profile['formats'] ?? []));

        $ids = static fn (string $key): array => array_values(array_filter(array_map(
            static fn (string $slug): ?int => $mediaIdsBySlug[$slug] ?? null,
            (array) ($profile[$key] ?? []),
        )));

        return new self(
            frequency: $frequency,
            themes: ($profile['themes'] ?? 'tous') === 'tous' ? [] : array_values((array) $profile['themes']),
            countries: array_values((array) ($profile['pays'] ?? [])),
            regions: array_values((array) ($profile['regions'] ?? [])),
            formats: $formats,
            investigationsOnly: (bool) ($profile['seulement_enquetes'] ?? false),
            excludePaywalled: (bool) ($profile['exclure_payants'] ?? false),
            maxItems: (int) ($profile['volume_max'] ?? 20),
            priorityMediaIds: $ids('medias_prioritaires'),
            excludedMediaIds: $ids('medias_exclus'),
            otherLocalMedia: (bool) ($profile['medias_locaux_ailleurs'] ?? false),
            subdivisions: [
                ...array_map(static fn (mixed $codes): array => array_values((array) $codes), (array) ($profile['departements'] ?? [])),
                // Zone d'un autre pays choisie comme rubrique (« BE-BRU ») : ses médias sont ceux de la zone (ADR 048).
                ...array_combine($zones = array_values(array_filter((array) ($profile['regions'] ?? []), static fn (mixed $r): bool => is_string($r) && preg_match('/^[A-Z]{2}-/', $r) === 1)), array_map(static fn (string $z): array => [$z], $zones)),
            ],
        );
    }
}
