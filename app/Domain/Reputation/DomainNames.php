<?php

declare(strict_types=1);

namespace App\Domain\Reputation;

/** Domaines à vérifier pour une adresse web (T37). */
final class DomainNames
{
    /** Hôte d'une adresse, en minuscules, sans « www. » ni point final ; null s'il n'y en a pas. */
    public static function fromUrl(?string $url): ?string
    {
        $host = is_string($url) ? parse_url($url, PHP_URL_HOST) : null;
        if (! is_string($host) || $host === '' || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false) {
            return null;
        }
        $host = rtrim(mb_strtolower($host), '.');
        if (function_exists('idn_to_ascii') && preg_match('/[^\x20-\x7e]/', $host) === 1) {
            $ascii = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            $host = is_string($ascii) ? $ascii : $host;
        }
        $host = (string) preg_replace('/^www\./', '', $host);

        return preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $host) === 1 ? $host : null;
    }

    /**
     * Noms à interroger : l'hôte et ses parents jusqu'à deux niveaux (« a.b.exemple.fr »,
     * « b.exemple.fr », « exemple.fr »), trois au plus. Les listes inscrivent tantôt le domaine,
     * tantôt un sous-domaine ; sans liste des suffixes publics, interroger aussi « co.uk » ne gêne pas.
     *
     * @return list<string>
     */
    public static function candidates(string $host): array
    {
        $labels = explode('.', $host);
        $names = [];
        for ($i = 0; $i <= count($labels) - 2; $i++) {
            $names[] = implode('.', array_slice($labels, $i));
        }

        // L'hôte, son parent direct et le domaine à deux niveaux.
        return array_values(array_unique([...array_slice($names, 0, 2), $names[count($names) - 1]]));
    }
}
