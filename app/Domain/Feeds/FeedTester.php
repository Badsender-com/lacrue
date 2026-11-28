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
 */
final class FeedTester
{
    public function __construct(
        private readonly OutboundUrlGuard $guard,
        private readonly FeedFetcher $fetcher,
        private readonly FeedParser $parser,
    ) {}

    /**
     * @return array{ok: bool, error: ?string, http_status: ?int, title: ?string, items: int, last_published_at: ?string, formats: array<string, int>, sample_titles: list<string>}
     */
    public function test(string $url): array
    {
        $empty = ['ok' => false, 'error' => null, 'http_status' => null, 'title' => null, 'items' => 0, 'last_published_at' => null, 'formats' => [], 'sample_titles' => []];
        try {
            $this->guard->check($url);
        } catch (BlockedUrl $e) {
            return ['error' => 'Adresse refusée : '.$e->getMessage()] + $empty;
        }

        $result = $this->fetcher->fetch($url);
        if ($result->status !== FetchStatus::Ok || $result->body === null) {
            return ['error' => $result->error ?? 'Flux illisible', 'http_status' => $result->httpStatus] + $empty;
        }

        try {
            $feed = $this->parser->parse($result->body);
        } catch (Throwable $e) {
            return ['error' => 'Ce n’est pas un flux RSS ou Atom lisible : '.mb_substr($e->getMessage(), 0, 200), 'http_status' => $result->httpStatus] + $empty;
        }

        $formats = [];
        $last = null;
        foreach ($feed->items as $item) {
            $format = ($item->formatFromEnclosures() ?? ContentFormat::Article)->value;
            $formats[$format] = ($formats[$format] ?? 0) + 1;
            if ($item->publishedAt !== null && ($last === null || $item->publishedAt > $last)) {
                $last = $item->publishedAt;
            }
        }

        return [
            'ok' => true,
            'error' => null,
            'http_status' => $result->httpStatus,
            'title' => $feed->title,
            'items' => count($feed->items),
            'last_published_at' => $last?->format(DATE_ATOM),
            'formats' => $formats,
            'sample_titles' => array_map(static fn (FeedItem $i): string => mb_substr($i->title, 0, 200), array_slice($feed->items, 0, 5)),
        ];
    }
}
