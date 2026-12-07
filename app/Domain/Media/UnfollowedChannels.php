<?php

declare(strict_types=1);

namespace App\Domain\Media;

use App\Domain\Feeds\FeedPlatform;

/**
 * Chaînes vidéo ou audio qu'un média donne dans ses réseaux (YouTube, SoundCloud, Vimeo,
 * Dailymotion) sans qu'aucun de ses flux ne vienne de cette plateforme : une source de vidéos ou de
 * podcasts que la collecte ne lit pas. Signalé à l'équipe (suivi, MCP), jamais sur la fiche publique :
 * c'est un réglage de l'instance, pas un reproche au média. Calcul pur.
 */
final class UnfollowedChannels
{
    /** Hôte d'un compte (sans « www. » ni « m. ») => plateforme, nommée comme FeedPlatform. */
    private const PLATFORMS = [
        'youtube.com' => 'YouTube',
        'youtu.be' => 'YouTube',
        'soundcloud.com' => 'SoundCloud',
        'vimeo.com' => 'Vimeo',
        'dailymotion.com' => 'Dailymotion',
    ];

    /**
     * @param  list<string>|null  $socialLinks
     * @param  iterable<string>  $feedUrls  adresses de tous les flux du média, lus ou non
     * @return list<array{platform: string, url: string}>
     */
    public static function of(?array $socialLinks, iterable $feedUrls): array
    {
        $followed = [];
        foreach ($feedUrls as $url) {
            $name = FeedPlatform::name($url);
            if ($name !== null) {
                $followed[$name] = true;
            }
        }

        $channels = [];
        foreach (SocialLinks::clean($socialLinks ?? []) as $url) {
            $host = parse_url($url, PHP_URL_HOST);
            $host = is_string($host) ? (string) preg_replace('/^(www\.|m\.)/', '', strtolower($host)) : '';
            $platform = self::PLATFORMS[$host] ?? null;
            if ($platform !== null && ! isset($followed[$platform])) {
                $channels[] = ['platform' => $platform, 'url' => $url];
            }
        }

        return $channels;
    }
}
