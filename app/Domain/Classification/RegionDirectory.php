<?php

declare(strict_types=1);

namespace App\Domain\Classification;

use InvalidArgumentException;

/**
 * Lieux de data/lieux.json : régions (avec départements, préfectures, villes et alias)
 * et pays proposés au lecteur. Fournit la correspondance nom de lieu → région ou pays.
 */
final class RegionDirectory
{
    /** @var array<string, string> slug => libellé */
    private array $labels = [];

    /** @var array<string, string> nom normalisé => slug de région */
    private array $regionsByName = [];

    /** @var array<string, string> nom normalisé d'un département ou de sa préfecture => code ISO 3166-2 (« FR-38 », ADR 038) */
    private array $subdivisionsByName = [];

    /** @var array<string, string> nom normalisé d'une zone d'un autre pays ou de ses villes => code (« lausanne » => « CH-VD », ADR 049) */
    private array $foreignZonesByName = [];

    /** @var array<string, string> code => libellé */
    private array $countryLabels = [];

    /** @var array<string, list<string>> code pays => noms normalisés (nom, alias et « noms_du_pays ») */
    private array $namesByCountry = [];

    /** @var array<string, string> nom normalisé => code pays */
    private array $countriesByName = [];

    /** @var array<string, string> nom normalisé => nom tel qu'écrit, pour les noms sensibles à la casse */
    private array $caseSensitive = [];

    /** @var array<string, string> nom normalisé => nom tel qu'écrit dans data/lieux.json (le premier vu) */
    private array $spellings = [];

    /** @var list<string> expressions normalisées qui ne désignent pas un lieu (« nord sud », « coree du nord ») */
    private array $ignored = [];

    /** @var array<string, true> noms normalisés reconnus seulement hors d'un nom composé à trait d'union (« nord ») */
    private array $standalone = [];

    /** @var list<string> noms de lieu qui sont aussi des prénoms ou des noms de famille, tels qu'écrits (« Aude ») */
    private array $personNames = [];

    /**
     * @param  list<array{slug: string, label: string, departements?: list<array{code: string, nom: string, prefecture: string}>, villes?: list<string>, alias?: list<string>}>  $regions
     * @param  list<string>  $caseSensitive  noms qui sont aussi des mots courants (« Tours »)
     * @param  list<array{code: string, label: string, alias?: list<string>, noms_du_pays?: list<string>}>  $countries
     * @param  list<string>  $ignored  noms trop ambigus pour être reconnus seuls (« Vienne »)
     * @param  list<string>  $standalone  noms qui ne valent pas quand ils sont liés à un autre mot par un trait d'union (« Nord-Kivu »)
     * @param  list<string>  $personNames  noms de lieu qui sont aussi des prénoms ou des noms de famille (« Aude », « Digne »)
     * @param  list<array{pays: string, items: list<array{code: string, nom: string, villes?: list<string>}>}>  $subdivisions  zones des autres pays ; seules leurs « villes » situent un article (ADR 049)
     */
    public function __construct(
        array $regions,
        array $caseSensitive = [],
        array $countries = [],
        array $ignored = [],
        array $standalone = [],
        private readonly Normalizer $normalizer = new Normalizer,
        array $personNames = [],
        array $subdivisions = [],
    ) {
        $this->personNames = array_values(array_filter($personNames, static fn (string $name): bool => $name !== ''));
        $this->ignored = array_values(array_filter(array_map($this->normalizer->normalize(...), $ignored)));
        foreach ($standalone as $name) {
            $this->standalone[$this->normalizer->normalize($name)] = true;
        }
        $skip = array_flip($this->ignored);

        foreach ($caseSensitive as $name) {
            $this->caseSensitive[$this->normalizer->normalize($name)] = $name;
        }

        foreach ($regions as $region) {
            $this->labels[$region['slug']] = $region['label'];
            $names = [$region['label'], ...($region['villes'] ?? []), ...($region['alias'] ?? [])];
            foreach ($region['departements'] ?? [] as $department) {
                $names[] = $department['nom'];
                $names[] = $department['prefecture'];
                foreach ([$department['nom'], $department['prefecture']] as $name) {
                    $normalized = $this->normalizer->normalize($name);
                    if ($normalized !== '' && ! isset($skip[$normalized])) {
                        $this->subdivisionsByName[$normalized] ??= 'FR-'.$department['code'];
                    }
                }
            }
            foreach ($names as $name) {
                $normalized = $this->normalizer->normalize($name);
                if ($normalized !== '' && ! isset($skip[$normalized])) {
                    $this->regionsByName[$normalized] ??= $region['slug'];
                    $this->spellings[$normalized] ??= $name;
                }
            }
        }

        // Zones des autres pays (ADR 049) : un nom déjà français reste français (Laval, Jura).
        foreach ($subdivisions as $country) {
            foreach ($country['items'] as $item) {
                foreach ($item['villes'] ?? [] as $name) {
                    $normalized = $this->normalizer->normalize($name);
                    if ($normalized !== '' && ! isset($skip[$normalized]) && ! isset($this->regionsByName[$normalized])) {
                        $this->foreignZonesByName[$normalized] ??= $item['code'];
                        $this->spellings[$normalized] ??= $name;
                    }
                }
            }
        }

        foreach ($countries as $country) {
            $this->countryLabels[$country['code']] = $country['label'];
            foreach ([...($country['noms_du_pays'] ?? [])] as $name) {
                $this->namesByCountry[$country['code']][] = $this->normalizer->normalize($name);
            }
            foreach ([$country['label'], ...($country['alias'] ?? [])] as $name) {
                $normalized = $this->normalizer->normalize($name);
                $this->namesByCountry[$country['code']][] = $normalized;
                if ($normalized !== '' && ! isset($skip[$normalized])) {
                    $this->countriesByName[$normalized] ??= $country['code'];
                    $this->spellings[$normalized] ??= $name;
                }
            }
        }
    }

    public static function fromFile(string $path): self
    {
        $json = is_file($path) ? file_get_contents($path) : false;
        if ($json === false) {
            throw new InvalidArgumentException("Fichier de lieux introuvable : {$path}");
        }

        /** @var array{regions: list<array{slug: string, label: string, departements?: list<array{code: string, nom: string, prefecture: string}>, villes?: list<string>, alias?: list<string>}>, sensibles_a_la_casse?: list<string>, pays?: list<array{code: string, label: string, alias?: list<string>, noms_du_pays?: list<string>}>, ignores?: list<string>, hors_noms_composes?: list<string>, aussi_des_personnes?: list<string>, subdivisions?: list<array{pays: string, items: list<array{code: string, nom: string, villes?: list<string>}>}>} $data */
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        return new self($data['regions'], $data['sensibles_a_la_casse'] ?? [], $data['pays'] ?? [], $data['ignores'] ?? [], $data['hors_noms_composes'] ?? [], personNames: $data['aussi_des_personnes'] ?? [], subdivisions: $data['subdivisions'] ?? []);
    }

    /** @return array<string, string> slug => libellé */
    public function labels(): array
    {
        return $this->labels;
    }

    /** @return array<string, string> code => libellé */
    public function countryLabels(): array
    {
        return $this->countryLabels;
    }

    /** @return array<string, string> nom de lieu normalisé => slug de région */
    public function names(): array
    {
        return $this->regionsByName;
    }

    /**
     * Noms à chercher pour les zones : tous les noms de lieux, ceux d'un département ou d'une
     * préfecture avec son code, les autres sans (ils protègent leurs mots : « Pays de la Loire »
     * n'est pas la Loire) ; puis les zones des autres pays et leurs villes, avec leur code (ADR 049).
     *
     * @return array<string, ?string> nom de lieu normalisé => code ISO 3166-2, ou null
     */
    public function subdivisionNames(): array
    {
        $names = [];
        foreach (array_keys($this->regionsByName) as $name) {
            $names[$name] = $this->subdivisionsByName[$name] ?? null;
        }

        return $names + $this->foreignZonesByName;
    }

    /** Département d'un nom exact (« Grenoble », « Isère » → « FR-38 »), ou null. */
    public function subdivisionFor(string $place): ?string
    {
        return $this->subdivisionsByName[$this->normalizer->normalize($place)] ?? null;
    }

    /**
     * Noms normalisés d'un pays : son nom, ses alias, et les « noms_du_pays » (« Canada » pour le Québec).
     * Un média de ce pays qui les écrit parle de chez lui, pas de l'international (ADR 043).
     *
     * @return list<string>
     */
    public function namesOfCountry(string $code): array
    {
        return array_values(array_filter(array_unique($this->namesByCountry[strtoupper($code)] ?? []), static fn (string $n): bool => $n !== ''));
    }

    /** @return array<string, string> nom de lieu normalisé => code pays */
    public function countryNames(): array
    {
        return $this->countriesByName;
    }

    /** @return list<string> expressions normalisées à retirer du texte avant la recherche */
    public function ignoredNames(): array
    {
        return $this->ignored;
    }

    /** @return list<string> noms de lieu qui sont aussi des prénoms ou des noms de famille, tels qu'écrits (« Aude ») */
    public function personNames(): array
    {
        return $this->personNames;
    }

    /** Ce nom (normalisé) est-il un lieu connu, région ou pays ? */
    public function isPlace(string $normalizedName): bool
    {
        return isset($this->regionsByName[$normalizedName]) || isset($this->countriesByName[$normalizedName]) || isset($this->foreignZonesByName[$normalizedName]);
    }

    /** Ce lieu ne vaut-il que seul, pas dans un nom composé à trait d'union (« Nord », pas « Nord-Kivu ») ? */
    public function isStandaloneOnly(string $normalizedName): bool
    {
        return isset($this->standalone[$normalizedName]);
    }

    /**
     * Mots qui doivent garder leur majuscule pour que ce lieu soit reconnu : le nom entier s'il
     * est aussi un mot courant (« Tours »), ou, dans un nom de plusieurs mots, chaque mot courant
     * qu'il écrit avec une majuscule (« Réunion » dans « La Réunion », « Cher » dans
     * « Loir-et-Cher »). Ainsi « la Réunion » reste l'île, mais « la réunion de bureau » n'est
     * pas un lieu. Un mot écrit en minuscule dans le nom (« Catalogne nord ») n'est pas exigé.
     *
     * @return list<string>
     */
    public function caseSensitiveSpellings(string $normalizedName): array
    {
        if (isset($this->caseSensitive[$normalizedName])) {
            return [$this->caseSensitive[$normalizedName]];
        }
        if (! str_contains($normalizedName, ' ') || ! isset($this->spellings[$normalizedName])) {
            return [];
        }

        $required = [];
        foreach (preg_split('/[\s\x{2010}\x{2011}\x{2013}\'’-]+/u', $this->spellings[$normalizedName], flags: PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            if (isset($this->caseSensitive[$this->normalizer->normalize($word)]) && preg_match('/^\p{Lu}/u', $word) === 1) {
                $required[] = $word;
            }
        }

        return $required;
    }

    /** Région d'un nom de lieu exact (« Grenoble », « Isère », « Île-de-France »), ou null. */
    public function regionFor(string $place): ?string
    {
        return $this->regionsByName[$this->normalizer->normalize($place)] ?? null;
    }

    /** Pays d'un nom de lieu exact (« Bruxelles » → BE), ou null. */
    public function countryFor(string $place): ?string
    {
        return $this->countriesByName[$this->normalizer->normalize($place)] ?? null;
    }
}
