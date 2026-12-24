<?php

declare(strict_types=1);

namespace App\Domain\Subscriptions;

use DateTimeZone;

/**
 * Fuseaux horaires que le lecteur peut choisir (T41, ADR 022).
 *
 * Une liste courte (config lacrue.timezones : métropole, Belgique, Suisse, Québec, Algérie, Maroc, Tunisie,
 * outre-mer), plus tous les fuseaux IANA connus de PHP (« Autre fuseau »). Toute autre valeur
 * est refusée : jamais une chaîne libre. Le fuseau par défaut se déduit des territoires que le
 * lecteur a cochés, jamais de son adresse IP ni de son navigateur.
 */
final class Timezones
{
    /** Fuseau de l'instance : compteurs, calendriers, et lecteurs sans autre choix. */
    public static function instance(): string
    {
        $zone = (string) config('lacrue.timezone', 'Europe/Paris');

        return self::isKnown($zone) ? $zone : 'Europe/Paris';
    }

    /** @return array<string, string> identifiant => libellé, dans l'ordre de la configuration */
    public static function proposed(): array
    {
        $list = [];
        foreach ((array) config('lacrue.timezones', []) as $zone => $entry) {
            if (is_string($zone) && self::isKnown($zone)) {
                $list[$zone] = is_array($entry) ? (string) ($entry['label'] ?? $zone) : (string) $entry;
            }
        }

        return $list !== [] ? $list : [self::instance() => self::instance()];
    }

    /** @return list<string> les autres fuseaux IANA, triés */
    public static function others(): array
    {
        return array_values(array_diff(DateTimeZone::listIdentifiers(), array_keys(self::proposed())));
    }

    /** Valeur acceptée : un fuseau proposé ou un identifiant IANA exact (casse comprise). */
    public static function isAllowed(mixed $zone): bool
    {
        return is_string($zone) && (array_key_exists($zone, self::proposed()) || self::isKnown($zone));
    }

    /** Fuseau à utiliser pour une valeur enregistrée : la valeur si elle est connue, sinon celui de l'instance. */
    public static function resolve(?string $zone): string
    {
        return $zone !== null && self::isKnown($zone) ? $zone : self::instance();
    }

    /** « heure de Montréal » ; pour un fuseau hors de la liste, la ville de l'identifiant. */
    public static function shortLabel(string $zone): string
    {
        $entry = ((array) config('lacrue.timezones', []))[$zone] ?? null;
        if (is_array($entry) && isset($entry['short'])) {
            return (string) $entry['short'];
        }
        $city = str_replace('_', ' ', substr($zone, (int) strrpos($zone, '/') + (str_contains($zone, '/') ? 1 : 0)));

        return 'heure de '.$city;
    }

    /** Libellé de la liste : celui de la configuration, sinon l'identifiant IANA. */
    public static function label(string $zone): string
    {
        return self::proposed()[$zone] ?? str_replace('_', ' ', $zone);
    }

    /**
     * Fuseau par défaut d'après les territoires cochés : une région d'outre-mer cochée l'emporte
     * (elle est plus précise que « France ») ; sinon un seul pays coché qui a son fuseau ; sinon
     * le fuseau de l'instance. Plusieurs fuseaux possibles : celui de l'instance, rien n'est deviné.
     *
     * @param  list<string>  $countryKeys  clés de lacrue.countries (fr, be, qc…)
     * @param  list<string>  $regions  slugs de régions
     */
    public static function deduce(array $countryKeys, array $regions): string
    {
        $regionZones = (array) config('lacrue.region_timezones', []);
        $overseas = array_values(array_unique(array_filter(array_map(static fn (string $r): ?string => isset($regionZones[$r]) ? (string) $regionZones[$r] : null, $regions))));
        if ($overseas !== []) {
            // Une région de métropole cochée avec la région d'outre-mer : deux fuseaux, rien n'est deviné.
            $metropolitan = array_diff($regions, array_keys($regionZones)) !== [];

            return count($overseas) === 1 && ! $metropolitan && self::isAllowed($overseas[0]) ? $overseas[0] : self::instance();
        }

        $countries = (array) config('lacrue.countries', []);
        $zones = [];
        foreach (array_values(array_unique($countryKeys)) as $key) {
            if (! isset($countries[$key])) {
                continue;
            }
            $zone = $countries[$key]['timezone'] ?? null;
            if (! is_string($zone)) {
                return self::instance(); // territoire à plusieurs fuseaux
            }
            $zones[$zone] = true;
        }

        $only = array_keys($zones);

        return count($only) === 1 && self::isAllowed($only[0]) ? $only[0] : self::instance();
    }

    private static function isKnown(string $zone): bool
    {
        static $known = null;
        $known ??= array_flip(DateTimeZone::listIdentifiers());

        return isset($known[$zone]);
    }
}
