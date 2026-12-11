<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

use App\Domain\Network\BlockedUrl;
use App\Domain\Network\OutboundUrlGuard;
use App\Enums\ContentFormat;
use Throwable;

/**
 * Lit un flux candidat sans rien enregistrer (administration, serveur MCP) : est-il lisible, combien
 * d'articles, de quand date le dernier, quels formats. Les titres renvoyés sont du contenu tiers.
 *
 * Les formats sont ceux que donnerait la collecte une fois le flux ajouté avec le format proposé
 * (`suggested_format`) : le fichier joint d'abord, puis le format du flux, puis « article »
 * (ArticleNormalizer). Un flux de plateforme (YouTube, SoundCloud…) ne joint souvent aucun fichier
 * vidéo ou son : c'est la plateforme qui dit le format.
 */
final class FeedTester
{
    public function __construct(
        private readonly OutboundUrlGuard $guard,
        private readonly FeedFetcher $fetcher,
        private readonly FeedParser $parser,
    ) {}

    /**
     * @return array{ok: bool, error: ?string, warning?: ?string, http_status: ?int, title: ?string, platform: ?string, suggested_format: ?string, items: int, items_without_link?: int, last_published_at: ?string, formats: array<string, int>, sample_titles: list<string>}
     */
    public function test(string $url, ?int $maxSizeMb = null): array
    {
        $platform = FeedPlatform::name($url);
        $platformFormat = FeedPlatform::format($url);
        $empty = ['ok' => false, 'error' => null, 'http_status' => null, 'title' => null, 'platform' => $platform, 'suggested_format' => $platformFormat?->value, 'items' => 0, 'last_published_at' => null, 'formats' => [], 'sample_titles' => []];
        try {
            $this->guard->check($url);
        } catch (BlockedUrl $e) {
            return ['error' => 'Adresse refusée : '.$e->getMessage()] + $empty;
        }

        $result = $this->fetcher->fetch($url, maxBytes: $maxSizeMb === null ? null : $maxSizeMb * 1024 * 1024);
        if ($result->status !== FetchStatus::Ok || $result->body === null) {
            return ['error' => $result->error ?? 'Flux illisible', 'http_status' => $result->httpStatus] + $empty;
        }

        try {
            $feed = $this->parser->parse($result->body);
        } catch (Throwable $e) {
            return ['error' => 'Ce n’est pas un flux RSS ou Atom lisible : '.mb_substr($e->getMessage(), 0, 200), 'http_status' => $result->httpStatus] + $empty;
        }

        if ($feed->items === [] && $feed->itemsWithoutLink > 0) {
            return ['error' => "Aucun des {$feed->itemsWithoutLink} éléments du flux n’a de lien (<link>) vers une page du site : il n’y a rien à reprendre.", 'http_status' => $result->httpStatus, 'title' => $feed->title, 'items_without_link' => $feed->itemsWithoutLink] + $empty;
        }

        $formats = [];
        $last = null;
        foreach ($feed->items as $item) {
            $format = ($item->formatFromEnclosures() ?? $platformFormat ?? ContentFormat::Article)->value;
            $formats[$format] = ($formats[$format] ?? 0) + 1;
            if ($item->publishedAt !== null && ($last === null || $item->publishedAt > $last)) {
                $last = $item->publishedAt;
            }
        }

        return [
            'ok' => true,
            'error' => null,
            'warning' => $feed->itemsWithoutLink > 0 ? "{$feed->itemsWithoutLink} éléments du flux n’ont pas de lien (<link>) vers une page du site : ils ne seront pas repris." : null,
            'http_status' => $result->httpStatus,
            'title' => $feed->title,
            'platform' => $platform,
            'suggested_format' => $this->suggestedFormat($platformFormat, $formats),
            'items' => count($feed->items),
            'items_without_link' => $feed->itemsWithoutLink,
            'last_published_at' => $last?->format(DATE_ATOM),
            'formats' => $formats,
            'sample_titles' => array_map(static fn (FeedItem $i): string => mb_substr($i->title, 0, 200), array_slice($feed->items, 0, 5)),
        ];
    }

    /**
     * Format à donner au flux : celui de la plateforme, sinon celui de tous ses éléments quand ils
     * sont tous des podcasts ou tous des vidéos, sinon aucun (flux d'articles, ou mélangé).
     *
     * @param  array<string, int>  $formats
     */
    private function suggestedFormat(?ContentFormat $platformFormat, array $formats): ?string
    {
        if ($platformFormat !== null) {
            return $platformFormat->value;
        }
        $only = count($formats) === 1 ? array_key_first($formats) : null;

        return in_array($only, [ContentFormat::Podcast->value, ContentFormat::Video->value], true) ? $only : null;
    }
}
