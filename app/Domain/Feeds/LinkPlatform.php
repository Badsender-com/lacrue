<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

/**
 * Où mène le lien d'un article (ADR 035) : sur le site du média (null), ou sur une plateforme
 * (YouTube, Ausha…), dont on donne le nom à afficher. Un sous-domaine du site (« video.blast-info.fr »
 * pour « blast-info.fr ») reste le site ; une plateforme inconnue est nommée par son hôte.
 */
final class LinkPlatform
{
    /** Suffixe d'hôte (sans « www. ») => nom affiché. */
    private const HOSTS = [
        'youtube.com' => 'YouTube',
        'youtu.be' => 'YouTube',
        'ausha.co' => 'Ausha',
        'acast.com' => 'Acast',
        'soundcloud.com' => 'SoundCloud',
        'spotify.com' => 'Spotify',
        'anchor.fm' => 'Spotify',
        'audiomeans.fr' => 'Audiomeans',
        'captivate.fm' => 'Captivate',
        'arteradio.com' => 'Arte Radio',
        'castos.com' => 'Castos',
        'lepodcast.fr' => 'Lepodcast.fr',
        'saooti.com' => 'Octopus',
        'vimeo.com' => 'Vimeo',
        'dailymotion.com' => 'Dailymotion',
        'apple.com' => 'Apple Podcasts',
        'deezer.com' => 'Deezer',
        'buzzsprout.com' => 'Buzzsprout',
        'megaphone.fm' => 'Megaphone',
        'kessel.media' => 'Kessel',
        'substack.com' => 'Substack',
    ];

    /** Nom de la plateforme où mène l'adresse, ou null si elle est sur le site du média (ou illisible). */
    public static function name(string $url, ?string $siteUrl): ?string
    {
        $host = self::host($url);
        if ($host === null) {
            return null;
        }
        $site = $siteUrl === null ? null : self::host($siteUrl);
        if ($site !== null && ($host === $site || str_ends_with($host, '.'.$site) || str_ends_with($site, '.'.$host))) {
            return null;
        }
        foreach (self::HOSTS as $suffix => $name) {
            if ($host === $suffix || str_ends_with($host, '.'.$suffix)) {
                return $name;
            }
        }

        return $site === null ? null : $host;
    }

    /**
     * L'adresse est-elle sur une plateforme connue (YouTube, Ausha, Spotify…) ? Son chemin y est
     * fait par la plateforme (« /shorts/ », nom de l'émission, identifiants), pas par le média.
     */
    public static function isKnownPlatform(string $url): bool
    {
        $host = self::host($url);
        if ($host === null) {
            return false;
        }
        foreach (array_keys(self::HOSTS) as $suffix) {
            if ($host === $suffix || str_ends_with($host, '.'.$suffix)) {
                return true;
            }
        }

        return false;
    }

    private static function host(string $url): ?string
    {
        $host = parse_url($url, PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return null;
        }

        return strtolower((string) preg_replace('/^www\./i', '', $host));
    }
}
