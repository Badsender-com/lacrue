<?php

declare(strict_types=1);

namespace App\Domain\Classification;

/**
 * Trouve les régions et les pays cités dans un texte, à partir de data/lieux.json.
 *
 * Les noms se reconnaissent en mots entiers, dans l'ordre, le plus long d'abord : une fois
 * « Pays de la Loire » reconnu, ses mots ne servent plus, et « Loire » (le département,
 * en Auvergne-Rhône-Alpes) ne se déclenche pas. Les noms qui sont aussi des mots courants
 * doivent garder leur majuscule (« Tours », mais pas « des tours »), y compris dans un nom de
 * plusieurs mots (« la Réunion », mais pas « la réunion de bureau »).
 *
 * Certains noms courts ne valent que seuls, pas liés à un autre mot par un trait d'union
 * (data/lieux.json, « hors_noms_composes ») : « Nord » est le département, mais « Nord-Kivu »
 * (RDC), « Rhénanie-du-Nord » ou « Nord-Ouest » n'ont rien à voir avec les Hauts-de-France.
 * Un nom composé connu (« Nord-Pas-de-Calais ») reste reconnu : plus long, il passe avant.
 *
 * Certains lieux sont aussi des prénoms ou des noms de famille (data/lieux.json,
 * « aussi_des_personnes ») : ils ne comptent pas quand ils touchent un autre mot à majuscule
 * qui n'est pas un lieu (« Aude Lancelin », « Lucas Digne »), sauf juste après une préposition
 * de lieu (« à Nancy Métropole »). La règle tient au nom, pas aux personnes : aucune liste de
 * personnes à tenir.
 */
final class PlaceMatcher
{
    /** Mots qui annoncent un lieu, juste avant son nom (normalisés). */
    private const PLACE_PREPOSITIONS = ['a', 'au', 'aux', 'en', 'dans', 'de', 'du', 'des', 'sur', 'vers', 'pres', 'depuis', 'par', 'pour', 'chez', 'entre', 'sous', 'autour', 'hors', 'devant'];

    /** Motif des noms de lieu qui sont aussi des noms de personnes ; null s'il n'y en a pas. */
    private ?string $personPattern = null;

    /** @var list<array{0: string, 1: ?string, 2: list<string>, 3: bool}> nom normalisé, région (null : expression neutralisée), mots dont la majuscule est exigée ; les plus longs d'abord */
    private array $regionNames = [];

    /** @var list<array{0: string, 1: ?string, 2: list<string>, 3: bool}> nom normalisé, code pays (null : expression neutralisée), mots dont la majuscule est exigée */
    private array $countryNames = [];

    /** @var list<array{0: string, 1: ?string, 2: list<string>, 3: bool}> nom normalisé, code de département (null : autre lieu, ou expression neutralisée), mots dont la majuscule est exigée */
    private array $subdivisionNames = [];

    public function __construct(private readonly RegionDirectory $directory, private readonly Normalizer $normalizer = new Normalizer)
    {
        $persons = $directory->personNames();
        if ($persons !== []) {
            $this->personPattern = '/(?<![\p{L}\p{N}\-])(?:'.implode('|', array_map(static fn (string $name): string => preg_quote($name, '/'), $persons)).')(?![\p{L}\p{N}\-])/u';
        }
        $ignored = array_fill_keys($directory->ignoredNames(), null);
        $this->regionNames = $this->prepare($directory->names() + $ignored, $directory);
        $this->countryNames = $this->prepare($directory->countryNames() + $ignored, $directory);
        $this->subdivisionNames = $this->prepare($directory->subdivisionNames() + $ignored, $directory);
    }

    /** @return list<string> zones citées, sans doublon : départements par leur nom ou leur préfecture (« FR-38 », ADR 038), zones des autres pays par leur nom ou leurs villes (« CH-VD », ADR 049) */
    public function subdivisions(string $text): array
    {
        return $this->find($this->subdivisionNames, $text);
    }

    /** @return list<string> slugs de régions, sans doublon */
    public function regions(string $text): array
    {
        return $this->find($this->regionNames, $text);
    }

    /** @return list<string> noms normalisés du pays (nom, alias, « noms_du_pays »), ADR 043 */
    public function namesOfCountry(string $code): array
    {
        return $this->directory->namesOfCountry($code);
    }

    /** @return list<string> codes pays, sans doublon */
    public function countries(string $text): array
    {
        return $this->find($this->countryNames, $text);
    }

    /**
     * @param  list<array{0: string, 1: ?string, 2: list<string>, 3: bool}>  $names
     * @return list<string>
     */
    private function find(array $names, string $text): array
    {
        $text = $this->withoutPersons($text);
        $normalized = $this->normalizer->normalize($text);
        if ($normalized === '') {
            return [];
        }

        $haystack = ' '.$normalized.' ';
        $joined = null;
        $found = [];
        foreach ($names as [$name, $target, $spellings, $standalone]) {
            $needle = ' '.$name.' ';
            if (! str_contains($haystack, $needle)) {
                continue;
            }
            if ($standalone) {
                // Mots liés par un trait d'union collés en un seul : « Nord-Kivu » devient « nordkivu ».
                $joined ??= ' '.$this->normalizer->normalize((string) preg_replace('/(?<=[\p{L}\p{N}])[-\x{2010}\x{2011}\x{2013}](?=[\p{L}\p{N}])/u', '', $text)).' ';
                if (! str_contains($joined, $needle)) {
                    continue;
                }
            }
            foreach ($spellings as $spelling) {
                if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($spelling, '/').'(?![\p{L}\p{N}])/u', $text) !== 1) {
                    continue 2;
                }
            }
            if ($target !== null) {
                $found[$target] = true;
            }
            // Les mots reconnus (ou neutralisés) ne servent plus aux noms plus courts.
            $haystack = str_replace($needle, ' | ', $haystack);
        }

        return array_keys($found);
    }

    /** Le texte, où les noms de lieu employés comme noms de personnes sont effacés. */
    private function withoutPersons(string $text): string
    {
        if ($this->personPattern === null) {
            return $text;
        }

        if (preg_match_all($this->personPattern, $text, $matches, PREG_OFFSET_CAPTURE) === 0) {
            return $text;
        }

        // Du dernier au premier, pour que les positions restent justes après chaque remplacement.
        foreach (array_reverse($matches[0]) as [$name, $offset]) {
            $before = substr($text, 0, $offset);
            $after = substr($text, $offset + strlen($name));
            $previous = preg_match('/([\p{L}\p{N}][\p{L}\p{N}\-]*)[ \x{00A0}]+$/u', $before, $m) === 1 ? $m[1] : null;
            $next = preg_match('/^[ \x{00A0}]+([\p{L}\p{N}][\p{L}\p{N}\-]*)/u', $after, $m) === 1 ? $m[1] : null;

            $afterPreposition = $previous !== null && in_array($this->normalizer->normalize($previous), self::PLACE_PREPOSITIONS, true);
            if (! $afterPreposition && ($this->isOtherName($previous) || $this->isOtherName($next))) {
                $text = $before.str_repeat(' ', strlen($name)).$after;
            }
        }

        return $text;
    }

    /** Un mot à majuscule qui n'est pas un lieu : le prénom ou le nom qui accompagne un nom de personne. */
    private function isOtherName(?string $word): bool
    {
        return $word !== null
            && preg_match('/^\p{Lu}/u', $word) === 1
            && ! $this->directory->isPlace($this->normalizer->normalize($word));
    }

    /**
     * @param  array<string, ?string>  $names  nom normalisé => cible (null : expression neutralisée)
     * @return list<array{0: string, 1: ?string, 2: list<string>, 3: bool}>
     */
    private function prepare(array $names, RegionDirectory $directory): array
    {
        $prepared = [];
        foreach ($names as $name => $target) {
            $prepared[] = [(string) $name, $target, $target === null ? [] : $directory->caseSensitiveSpellings((string) $name), $target !== null && $directory->isStandaloneOnly((string) $name)];
        }
        usort($prepared, static fn (array $a, array $b): int => substr_count($b[0], ' ') <=> substr_count($a[0], ' ') ?: strlen($b[0]) <=> strlen($a[0]));

        return $prepared;
    }
}
