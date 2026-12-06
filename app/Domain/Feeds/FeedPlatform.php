<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

use App\Enums\ContentFormat;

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

    /** Plateformes dont tout le flux a une seule sorte : la vidéo ou le son. */
    private const FORMATS = [
        'YouTube' => ContentFormat::Video,
        'Vimeo' => ContentFormat::Video,
        'Dailymotion' => ContentFormat::Video,
        'SoundCloud' => ContentFormat::Podcast,
        'Ausha' => ContentFormat::Podcast,
        'Acast' => ContentFormat::Podcast,
        'Spotify for Creators' => ContentFormat::Podcast,
        'Megaphone' => ContentFormat::Podcast,
        'Buzzsprout' => ContentFormat::Podcast,
        'Art19' => ContentFormat::Podcast,
        'Simplecast' => ContentFormat::Podcast,
        'Podbean' => ContentFormat::Podcast,
    ];

    /**
     * Format de tout ce que publie la plateforme du flux (vidéo pour YouTube, podcast pour
     * SoundCloud…), ou null : flux de média ordinaire, ou plateforme de lettres (Substack).
     */
    public static function format(?string $url): ?ContentFormat
    {
        $name = self::name($url);

        return $name === null ? null : (self::FORMATS[$name] ?? null);
    }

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
