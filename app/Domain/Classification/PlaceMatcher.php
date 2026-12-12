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
 */
final class PlaceMatcher
{
    /** @var list<array{0: string, 1: ?string, 2: list<string>, 3: bool}> nom normalisé, région (null : expression neutralisée), mots dont la majuscule est exigée ; les plus longs d'abord */
    private array $regionNames = [];

    /** @var list<array{0: string, 1: ?string, 2: list<string>, 3: bool}> nom normalisé, code pays (null : expression neutralisée), mots dont la majuscule est exigée */
    private array $countryNames = [];

    /** @var list<array{0: string, 1: ?string, 2: list<string>, 3: bool}> nom normalisé, code de département (null : autre lieu, ou expression neutralisée), mots dont la majuscule est exigée */
    private array $subdivisionNames = [];

    public function __construct(RegionDirectory $directory, private readonly Normalizer $normalizer = new Normalizer)
    {
        $ignored = array_fill_keys($directory->ignoredNames(), null);
        $this->regionNames = $this->prepare($directory->names() + $ignored, $directory);
        $this->countryNames = $this->prepare($directory->countryNames() + $ignored, $directory);
        $this->subdivisionNames = $this->prepare($directory->subdivisionNames() + $ignored, $directory);
    }

    /** @return list<string> départements cités, par leur nom ou leur préfecture (« FR-38 »), sans doublon (ADR 038) */
    public function subdivisions(string $text): array
    {
        return $this->find($this->subdivisionNames, $text);
    }

    /** @return list<string> slugs de régions, sans doublon */
    public function regions(string $text): array
    {
        return $this->find($this->regionNames, $text);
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
