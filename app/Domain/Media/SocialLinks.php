<?php

declare(strict_types=1);

namespace App\Domain\Media;

/**
 * Comptes d'un média sur les réseaux sociaux, autres que Mastodon (champ à part, mastodon_url) :
 * une liste d'adresses https, dont le nom du réseau se déduit de l'adresse. La fiche publique n'en
 * affiche que des liens : aucun bouton ni contenu chargé depuis ces réseaux.
 */
final class SocialLinks
{
    public const MAX = 10;

    /** Nom de domaine (sans « www. ») vers le nom du réseau, dans l'ordre d'affichage. */
    private const NETWORKS = [
        'bsky.app' => 'Bluesky',
        'youtube.com' => 'YouTube',
        'm.youtube.com' => 'YouTube',
        'instagram.com' => 'Instagram',
        'facebook.com' => 'Facebook',
        'fr-fr.facebook.com' => 'Facebook',
        'linkedin.com' => 'LinkedIn',
        'fr.linkedin.com' => 'LinkedIn',
        'threads.net' => 'Threads',
        'threads.com' => 'Threads',
        'tiktok.com' => 'TikTok',
        'twitch.tv' => 'Twitch',
        'soundcloud.com' => 'SoundCloud',
        'm.soundcloud.com' => 'SoundCloud',
        't.me' => 'Telegram',
        'x.com' => 'X',
        'twitter.com' => 'X',
    ];

    /** Paramètres ajoutés par les boutons de partage, sans rapport avec le compte. */
    private const SHARE_PARAMETERS = ['si', 'igsh', 'utm_source', 'utm_medium', 'utm_campaign', 'ref', 'mibextid'];

    /**
     * Adresses https valides, sans paramètre de partage ni doublon, dans l'ordre donné.
     *
     * @param  iterable<mixed>  $urls
     * @return list<string>
     */
    public static function clean(iterable $urls): array
    {
        $clean = [];
        foreach ($urls as $url) {
            $url = self::withoutShareParameters(trim((string) $url));
            if ($url === null || in_array($url, $clean, true)) {
                continue;
            }
            $clean[] = $url;
            if (count($clean) === self::MAX) {
                break;
            }
        }

        return $clean;
    }

    /** Nom du réseau, ou à défaut le nom de domaine (une instance PeerTube, par exemple). */
    public static function label(string $url): string
    {
        $host = self::host($url);

        return self::NETWORKS[$host] ?? $host;
    }

    /**
     * Comptes à afficher : Mastodon d'abord, puis les réseaux connus dans un ordre fixe, puis les autres.
     *
     * @param  list<string>|null  $links
     * @return list<array{label: string, url: string, text: string}>
     */
    public static function forDisplay(?string $mastodonUrl, ?array $links): array
    {
        $items = [];
        if ($mastodonUrl !== null && $mastodonUrl !== '') {
            $items[] = ['label' => 'Mastodon', 'url' => $mastodonUrl, 'text' => (string) preg_replace('#^https://([^/]+)/(@[^/?]+).*$#', '$2@$1', $mastodonUrl)];
        }

        $order = array_flip(array_values(array_unique(self::NETWORKS)));
        $others = array_map(static fn (string $url): array => ['label' => self::label($url), 'url' => $url, 'text' => self::label($url)], self::clean($links ?? []));
        usort($others, static fn (array $a, array $b): int => [$order[$a['label']] ?? PHP_INT_MAX, $a['label']] <=> [$order[$b['label']] ?? PHP_INT_MAX, $b['label']]);

        return [...$items, ...$others];
    }

    private static function host(string $url): string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }

    private static function withoutShareParameters(string $url): ?string
    {
        if (! str_starts_with(strtolower($url), 'https://') || filter_var($url, FILTER_VALIDATE_URL) === false || self::host($url) === '' || mb_strlen($url) > 2048) {
            return null;
        }
        $query = parse_url($url, PHP_URL_QUERY);
        if (! is_string($query) || $query === '') {
            return $url;
        }
        parse_str($query, $params);
        $kept = array_diff_key($params, array_flip(self::SHARE_PARAMETERS));
        $base = strstr($url, '?', true);

        return $kept === [] ? $base : $base.'?'.http_build_query($kept);
    }
}
