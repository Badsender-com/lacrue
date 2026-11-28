<?php

declare(strict_types=1);

namespace App\Domain\Network;

/**
 * Garde-fou des requêtes sortantes (lecture des flux, test d'un flux par l'administration ou le
 * serveur MCP) : seulement http ou https, ports 80 et 443, pas d'identifiants dans l'adresse, et un
 * hôte qui ne se résout qu'en adresses publiques. Empêche de viser le réseau interne de l'hébergeur
 * ou la machine elle-même (SSRF). L'adresse retenue est renvoyée pour être épinglée à la connexion.
 */
final class OutboundUrlGuard
{
    /** Plages refusées en plus de celles que PHP marque privées ou réservées. */
    private const EXTRA_BLOCKED_V4 = [
        ['100.64.0.0', 10],  // partage d'adresses (CGNAT), souvent utilisé en réseau interne
        ['192.0.0.0', 24],   // affectations IETF
        ['198.18.0.0', 15],  // tests de performance
    ];

    public function __construct(private readonly HostResolver $resolver) {}

    /**
     * @throws BlockedUrl
     */
    public function check(string $url): CheckedUrl
    {
        $parts = parse_url($url);
        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            throw new BlockedUrl('Adresse invalide.');
        }
        $scheme = strtolower($parts['scheme']);
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new BlockedUrl('Seules les adresses http et https sont lues.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new BlockedUrl('Une adresse avec identifiants n’est pas lue.');
        }
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        if (! in_array($port, [80, 443], true)) {
            throw new BlockedUrl('Seuls les ports 80 et 443 sont lus.');
        }

        // Un nom d'hôte encodé (%61…) ou accentué serait décodé par cURL après notre vérification,
        // et l'IP épinglée ne servirait plus : on n'accepte qu'un nom ASCII simple ou une IP littérale.
        $raw = strtolower(rtrim($parts['host'], '.'));
        $isV6 = str_starts_with($raw, '[') && str_ends_with($raw, ']') && filter_var(substr($raw, 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
        if (! $isV6 && preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$/', $raw) !== 1) {
            throw new BlockedUrl('Nom d’hôte refusé : lettres sans accent, chiffres, tirets et points seulement.');
        }
        $host = trim($raw, '[]');
        if (self::isInternalName($host)) {
            throw new BlockedUrl('Cet hôte est interne.');
        }

        $ips = $this->resolver->resolve($host);
        if ($ips === []) {
            throw new BlockedUrl('Nom de domaine introuvable.');
        }
        // Certains DNS publient, à côté d'une adresse publique, une adresse inutilisable sur Internet
        // (Socialter : une IPv6 fe80::, locale au lien). On ne garde que les adresses publiques :
        // la connexion est épinglée sur l'une d'elles (CURLOPT_RESOLVE), et FeedFetcher vérifie
        // ensuite l'IP réellement jointe. Seul un hôte sans aucune adresse publique est refusé.
        $public = array_values(array_filter($ips, self::isPublic(...)));
        if ($public === []) {
            throw new BlockedUrl('Cette adresse mène à un réseau privé ou réservé.');
        }

        return new CheckedUrl($url, $host, $port, $public[0]);
    }

    /** localhost, .local, .internal : des noms qui ne mènent jamais à un site public. */
    public static function isInternalName(string $host): bool
    {
        return $host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.internal') || str_ends_with($host, '.local');
    }

    /**
     * Une adresse web qu'un lecteur peut ouvrir, d'après sa seule forme (sans résolution DNS) :
     * pas d'hôte interne, pas d'IP littérale privée ou réservée. Sert aux liens venus des flux :
     * L'aut'journal publie des liens en http://127.0.0.1:8000/…, morts pour tout le monde.
     */
    public static function isReachableLink(string $url): bool
    {
        $host = parse_url(trim($url), PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return false;
        }
        $host = strtolower(trim(rtrim($host, '.'), '[]'));
        if (self::isInternalName($host)) {
            return false;
        }

        return filter_var($host, FILTER_VALIDATE_IP) === false || self::isPublic($host);
    }

    public static function isPublic(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $long = ip2long($ip);
            foreach (self::EXTRA_BLOCKED_V4 as [$base, $bits]) {
                $mask = -1 << (32 - $bits);
                if (($long & $mask) === (ip2long($base) & $mask)) {
                    return false;
                }
            }

            return true;
        }

        // IPv6 : refuser aussi les adresses v4 encapsulées (::ffff:a.b.c.d, 64:ff9b::) et le 6to4 vers du privé.
        $packed = inet_pton($ip);
        if ($packed === false) {
            return false;
        }
        $hex = bin2hex($packed);

        return ! str_starts_with($hex, '00000000000000000000ffff')
            && ! str_starts_with($hex, '0064ff9b')
            && ! str_starts_with($hex, '2002')
            && ! str_starts_with($hex, 'fec0'); // site-local, obsolète
    }
}
