<?php

declare(strict_types=1);

namespace App\Domain\Media;

/**
 * Zones où un média local publie (ADR 037) : départements français, provinces belges, cantons
 * suisses, régions du Québec…, en codes ISO 3166-2 (« FR-38 », « BE-WLG », « CH-GE »), lus dans
 * data/lieux.json. Les départements viennent de la liste des régions ; les autres pays de
 * « subdivisions ». Un pays s'ajoute au fichier quand un média local de ce pays arrive.
 */
final class Subdivisions
{
    /** Zones au plus par média. */
    public const MAX = 30;

    /** @var array<string, array{label: string, country: string, type: string}>|null */
    private ?array $all = null;

    /** @var array<string, array<string, string>>|null région => (code => nom) */
    private ?array $byRegion = null;

    public function __construct(private readonly ?string $path = null) {}

    /** @return array<string, array{label: string, country: string, type: string}> code => zone, dans l'ordre du fichier */
    public function all(): array
    {
        if ($this->all !== null) {
            return $this->all;
        }
        $data = json_decode((string) file_get_contents($this->path ?? (string) config('lacrue.data.places')), true, 512, JSON_THROW_ON_ERROR);
        $all = [];
        $byRegion = [];
        foreach ((array) ($data['regions'] ?? []) as $region) {
            foreach ((array) ($region['departements'] ?? []) as $department) {
                $code = 'FR-'.$department['code'];
                $all[$code] = ['label' => (string) $department['nom'], 'country' => 'FR', 'type' => 'département'];
                $byRegion[(string) $region['slug']][$code] = (string) $department['nom'];
            }
        }
        $this->byRegion = $byRegion;
        foreach ((array) ($data['subdivisions'] ?? []) as $country) {
            foreach ((array) ($country['items'] ?? []) as $item) {
                $all[(string) $item['code']] = ['label' => (string) $item['nom'], 'country' => (string) $country['pays'], 'type' => (string) ($item['type'] ?? $country['type'])]; // Bruxelles-Capitale : une région parmi les provinces
            }
        }

        return $this->all = $all;
    }

    /**
     * Départements d'une région française (inscription locale par zone, ADR 038).
     *
     * @return array<string, string> code => nom, dans l'ordre du fichier
     */
    public function departments(string $region): array
    {
        $this->all();

        return $this->byRegion[$region] ?? [];
    }

    /** Région française d'un département (« FR-38 » → « auvergne-rhone-alpes »), null sinon. */
    public function region(string $code): ?string
    {
        $this->all();
        foreach ((array) $this->byRegion as $region => $departments) {
            if (isset($departments[$code])) {
                return $region;
            }
        }

        return null;
    }

    /**
     * Départements choisis par un lecteur, rangés par région ; ceux dont la région n'est pas
     * choisie sont laissés de côté (décocher une région efface ses départements).
     *
     * @param  list<string>  $codes
     * @param  list<string>  $regions
     * @return array<string, list<string>> région => codes, dans l'ordre du fichier
     */
    public function byChosenRegion(array $codes, array $regions): array
    {
        $grouped = [];
        foreach ($regions as $region) {
            $kept = array_values(array_intersect(array_keys($this->departments($region)), $codes));
            if ($kept !== []) {
                $grouped[$region] = $kept;
            }
        }

        return $grouped;
    }

    public function has(string $code): bool
    {
        return isset($this->all()[$code]);
    }

    /**
     * Noms des zones, dans l'ordre donné ; un code inconnu est gardé tel quel.
     *
     * @param  list<string>|null  $codes
     * @return list<string>
     */
    public function labels(?array $codes): array
    {
        return array_map(fn (string $code): string => $this->all()[$code]['label'] ?? $code, $codes ?? []);
    }

    /**
     * Codes nettoyés : majuscules, sans espaces ni doublons ; null pour une liste vide.
     *
     * @param  list<mixed>|null  $codes
     * @return list<string>|null
     */
    public static function clean(?array $codes): ?array
    {
        $clean = array_values(array_unique(array_filter(array_map(static fn (mixed $c): string => strtoupper(trim((string) $c)), $codes ?? []), static fn (string $c): bool => $c !== '')));

        return $clean === [] ? null : $clean;
    }
}
