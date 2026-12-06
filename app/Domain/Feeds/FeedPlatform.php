<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

/**
 * Plateformes qui fabriquent elles-mêmes le flux d'un média (vidéo, audio, lettres) : le média n'a
 * la main ni sur sa structure ni sur les en-têtes du serveur. Le diagnostic ne lui reproche donc
 * pas ce qu'il ne peut pas changer.
 */
final class FeedPlatform
{
    /** Hôte du flux (sans « www. ») ou suffixe d'hôte => nom affiché. */
    private const HOSTS = [
        'youtube.com' => 'YouTube',
        'feeds.soundcloud.com' => 'SoundCloud',
        'feed.ausha.co' => 'Ausha',
        'feeds.acast.com' => 'Acast',
        'anchor.fm' => 'Spotify for Creators',
        'feeds.megaphone.fm' => 'Megaphone',
        'feeds.buzzsprout.com' => 'Buzzsprout',
        'rss.art19.com' => 'Art19',
        'feeds.simplecast.com' => 'Simplecast',
        'feed.podbean.com' => 'Podbean',
        'vimeo.com' => 'Vimeo',
        'dailymotion.com' => 'Dailymotion',
        'substack.com' => 'Substack',
    ];

    public static function name(?string $url): ?string
    {
        $host = $url === null ? null : parse_url($url, PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return null;
        }
        $host = strtolower((string) preg_replace('/^www\./', '', $host));
        foreach (self::HOSTS as $suffix => $name) {
            if ($host === $suffix || str_ends_with($host, '.'.$suffix)) {
                return $name;
            }
        }

        return null;
    }
}
