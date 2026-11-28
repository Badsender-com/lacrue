<?php

declare(strict_types=1);

namespace App\Domain\Mail;

/**
 * Lien direct vers le média, avec les paramètres UTM de l'instance : le média voit dans ses
 * statistiques que la visite vient de la lettre, sans rien savoir du lecteur.
 */
final class UtmLinkBuilder implements LinkBuilder
{
    public function __construct(private readonly string $source = 'lacrue') {}

    public function article(int $articleId, int $mediaId, string $url): string
    {
        return $this->withUtm($url, 'article');
    }

    public function newsletter(int $mediaId, string $url): string
    {
        return $this->withUtm($url, 'infolettre');
    }

    private function withUtm(string $url, string $content): string
    {
        [$base, $fragment] = array_pad(explode('#', $url, 2), 2, null);
        $separator = str_contains($base, '?') ? '&' : '?';
        $query = http_build_query(['utm_source' => $this->source, 'utm_medium' => 'email', 'utm_content' => $content]);

        return $base.$separator.$query.($fragment === null ? '' : '#'.$fragment);
    }
}
