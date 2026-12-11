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
    public const MAX = 12;

    /** @var array<string, array{label: string, country: string, type: string}>|null */
    private ?array $all = null;

    public function __construct(private readonly ?string $path = null) {}

    /** @return array<string, array{label: string, country: string, type: string}> code => zone, dans l'ordre du fichier */
    public function all(): array
    {
        if ($this->all !== null) {
            return $this->all;
        }
        $data = json_decode((string) file_get_contents($this->path ?? (string) config('lacrue.data.places')), true, 512, JSON_THROW_ON_ERROR);
        $all = [];
        foreach ((array) ($data['regions'] ?? []) as $region) {
            foreach ((array) ($region['departements'] ?? []) as $department) {
                $all['FR-'.$department['code']] = ['label' => (string) $department['nom'], 'country' => 'FR', 'type' => 'département'];
            }
        }
        foreach ((array) ($data['subdivisions'] ?? []) as $country) {
            foreach ((array) ($country['items'] ?? []) as $item) {
                $all[(string) $item['code']] = ['label' => (string) $item['nom'], 'country' => (string) $country['pays'], 'type' => (string) $country['type']];
            }
        }

        return $this->all = $all;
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
