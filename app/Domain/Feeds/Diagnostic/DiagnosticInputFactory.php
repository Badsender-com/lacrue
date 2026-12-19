<?php

declare(strict_types=1);

namespace App\Domain\Feeds\Diagnostic;

use App\Domain\Feeds\FeedObservation;
use App\Domain\Feeds\FeedPlatform;
use App\Enums\ContentFormat;
use App\Enums\FetchPace;
use App\Enums\MappingStatus;
use App\Enums\ThemeSource;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\Feed;
use App\Models\Media;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Prépare l'entrée du diagnostic d'un média à partir de la base (état du flux, articles récents). */
final class DiagnosticInputFactory
{
    /** Lectures complètes sans article nouveau à partir desquelles l'absence de 304 se juge. */
    public const UNCHANGED_READS = 10;

    /** @var array<int, array{articles: int, by_category: int, with_category: int, stable: int, reviewed: int, investigations: int}>|null */
    private ?array $recent = null;

    /**
     * Entrée du diagnostic d'un flux du média ; sans flux, celle d'un média qui n'en a pas.
     * Les articles des 30 derniers jours sont comptés pour ce flux seul (MediaDiagnostic
     * diagnostique chaque flux, puis retient le meilleur).
     */
    public function forFeed(Media $media, ?Feed $feed, ?CarbonImmutable $now = null): DiagnosticInput
    {
        $now ??= CarbonImmutable::now();
        $none = ['articles' => 0, 'by_category' => 0, 'with_category' => 0, 'stable' => 0, 'reviewed' => 0, 'investigations' => 0];
        $recent = $feed === null ? $none : ($this->recent($now)[$feed->id] ?? $none);
        // Épisodes rangés en podcast (par leur rubrique, le format du flux) qui n'ont aucun fichier son :
        // la lettre n'a rien à faire écouter (« Balado » chez Pivot, NCS).
        $podcasts = $feed === null ? ['all' => 0, 'without_audio' => 0] : [
            'all' => Article::where('feed_id', $feed->id)->where('format', ContentFormat::Podcast->value)->where('first_seen_at', '>=', $now->subDays(30))->count(),
            'without_audio' => Article::where('feed_id', $feed->id)->where('format', ContentFormat::Podcast->value)->where('first_seen_at', '>=', $now->subDays(30))->whereNull('audio_url')->count(),
        ];

        return new DiagnosticInput(
            hasFeed: $feed !== null,
            isActive: $feed !== null && $feed->is_active,
            auditStatus: $feed?->audit_status,
            consecutiveErrors: $feed === null ? 0 : (int) $feed->consecutive_errors,
            lastError: $feed?->fetches()->latest('id')->value('error'),
            lastHttpStatus: $feed?->last_http_status,
            lastFetchedAt: $feed?->last_fetched_at,
            lastPublishedAt: $feed?->last_published_at,
            observation: $feed?->observation === null ? null : FeedObservation::fromArray($feed->observation),
            articlesLast30Days: $recent['articles'],
            categoryClassifiedShare: $recent['articles'] === 0 ? null : (int) round(100 * $recent['by_category'] / $recent['articles']),
            mediaPaywall: $media->paywall_status,
            hasNewsletter: (bool) $media->has_newsletter,
            now: $now,
            errorThreshold: (int) config('lacrue.fetch.error_threshold'),
            silentAfterDays: (int) config('lacrue.fetch.silent_after_days'),
            categoryStableShare: $recent['with_category'] === 0 ? null : (int) round(100 * $recent['stable'] / $recent['with_category']),
            categoryReviewedShare: $recent['stable'] === 0 ? null : (int) round(100 * $recent['reviewed'] / $recent['stable']),
            platform: FeedPlatform::name($feed?->url),
            investigationsLast30Days: $recent['investigations'],
            platformOnlyFormats: $feed === null ? [] : $this->platformOnlyFormats($media, $feed, $now),
            cms: $feed?->cms,
            losingItems: $feed !== null && $feed->fetch_pace === FetchPace::Loss
                && (int) $feed->interval_minutes <= (int) config('lacrue.fetch.interval.min_minutes'),
            busiestDay: max([0, ...$perDay = $feed === null ? [] : $this->perDay($feed, $now)]),
            busyDays: count(array_filter($perDay, static fn (int $n): bool => $n > (int) ($feed?->observation['items'] ?? PHP_INT_MAX))),
            notModifiedSeen: $feed === null ? null : $this->notModifiedSeen($feed, $now),
            publishedLast30Days: $feed === null ? null : array_sum($perDay),
            feedPaywalled: $feed?->default_paywalled,
            fullDays: count(array_filter($perDay, static fn (int $n): bool => $n >= (int) ($feed?->observation['items'] ?? PHP_INT_MAX))),
            podcastsLast30Days: $podcasts['all'],
            podcastsWithoutAudio: $podcasts['without_audio'],
        );
    }

    /**
     * Le serveur a-t-il répondu 304 ces 30 derniers jours ? On ne juge qu'après assez de lectures
     * complètes (200) sans article nouveau : un flux qui change à chaque lecture n'a jamais de 304.
     */
    private function notModifiedSeen(Feed $feed, CarbonImmutable $now): ?bool
    {
        $fetches = DB::table('feed_fetches')->where('feed_id', $feed->id)->where('fetched_at', '>=', $now->subDays(30));
        if ((clone $fetches)->where('http_status', 304)->exists()) {
            return true;
        }

        return (clone $fetches)->where('http_status', 200)->where('new_items_count', 0)->count() >= self::UNCHANGED_READS ? false : null;
    }

    /**
     * Articles du flux publiés chaque jour (UTC) ces 30 derniers jours (ADR 036).
     *
     * @return list<int>
     */
    private function perDay(Feed $feed, CarbonImmutable $now): array
    {
        return DB::table('articles')->where('feed_id', $feed->id)->where('published_at', '>=', $now->subDays(30))
            ->selectRaw('count(*) as n')->groupByRaw('date(published_at)')->pluck('n')->map(static fn ($n): int => (int) $n)->values()->all();
    }

    /**
     * Formats (vidéo, podcast) qu'un média ne publie que par une plateforme (YouTube, SoundCloud…) :
     * un flux de plateforme actif en donne, et aucun flux propre au média n'en a, ni par son format
     * par défaut ni par un article de ce format vu ces 90 derniers jours (fichier joint, rubrique
     * « Vidéos » ou « Podcast »). Rien pour un flux de plateforme : le conseil vise le flux du média.
     *
     * @return array<string, list<string>>
     */
    private function platformOnlyFormats(Media $media, Feed $feed, CarbonImmutable $now): array
    {
        if (FeedPlatform::format($feed->url) !== null) {
            return [];
        }
        $feeds = $media->relationLoaded('feeds') ? $media->feeds : $media->feeds()->get();

        $byPlatform = [];
        $ownIds = [];
        $ownFormats = [];
        foreach ($feeds as $other) {
            $format = FeedPlatform::format($other->url);
            if ($format === null) {
                $ownIds[] = $other->id;
                if ($other->default_format !== null) {
                    $ownFormats[$other->default_format->value] = true;
                }
            } elseif ($other->is_active) {
                $byPlatform[$format->value][] = (string) FeedPlatform::name($other->url);
            }
        }
        $byPlatform = array_diff_key($byPlatform, $ownFormats);
        if ($byPlatform === []) {
            return [];
        }

        $published = DB::table('articles')
            ->whereIn('feed_id', $ownIds)
            ->whereIn('format', array_keys($byPlatform))
            ->where('first_seen_at', '>=', $now->subDays(90))
            ->distinct()
            ->pluck('format')
            ->all();
        $result = array_diff_key($byPlatform, array_flip(array_map('strval', $published)));
        ksort($result);

        return array_map(static fn (array $names): array => array_values(array_unique($names)), $result);
    }

    /**
     * Articles des 30 derniers jours par flux : en tout, rangés grâce à une catégorie validée, portant
     * une catégorie, une catégorie stable (vue sur au moins trois articles du média), une catégorie
     * stable dont aucune catégorie stable n'attend plus de relecture.
     * Calculé une fois pour tous les flux.
     *
     * @return array<int, array{articles: int, by_category: int, with_category: int, stable: int, reviewed: int, investigations: int}>
     */
    private function recent(CarbonImmutable $now): array
    {
        if ($this->recent !== null) {
            return $this->recent;
        }

        $since = $now->subDays(30);
        $recent = fn () => DB::table('articles')->where('first_seen_at', '>=', $since)->groupBy('feed_id')->selectRaw('feed_id, count(*) as n');
        // Articles portant une catégorie stable du flux, rapprochée de la correspondance du même média.
        // Écrit en jointures (et non en EXISTS corrélé, 30 fois plus lent sur les grosses tables).
        $mapped = fn () => DB::table('articles')
            ->join('article_categories', fn ($j) => $j->on('article_categories.article_id', '=', 'articles.id')
                ->where('article_categories.origin', ArticleCategory::ORIGIN_FEED)) // le diagnostic juge le flux, pas les adresses
            ->join('category_mappings', fn ($j) => $j->on('category_mappings.normalized_value', '=', 'article_categories.normalized_value')
                ->whereColumn('category_mappings.media_id', 'articles.media_id'))
            ->where('articles.first_seen_at', '>=', $since)
            ->where('category_mappings.articles_count', '>=', FeedDiagnostic::STABLE_CATEGORY_ARTICLES)
            ->groupBy('articles.feed_id')
            ->selectRaw('articles.feed_id, count(distinct articles.id) as n');

        $articles = $recent()->pluck('n', 'feed_id');
        $investigations = $recent()->where('is_investigation', true)->pluck('n', 'feed_id');
        $byCategory = $recent()
            ->whereExists(fn ($q) => $q->from('article_themes')->whereColumn('article_themes.article_id', 'articles.id')->where('source', ThemeSource::Category->value))
            ->pluck('n', 'feed_id');
        $withCategory = $recent()
            ->whereExists(fn ($q) => $q->from('article_categories')->where('article_categories.origin', ArticleCategory::ORIGIN_FEED)->whereColumn('article_categories.article_id', 'articles.id'))
            ->pluck('n', 'feed_id');
        $stable = $mapped()->pluck('n', 'feed_id');
        // Un article n'est « relu » que si aucune de ses catégories stables n'attend encore de relecture :
        // une rubrique large déjà ignorée (« Actualités ») ne doit pas cacher une rubrique précise en attente.
        $pending = $mapped()->where('category_mappings.status', MappingStatus::Proposed->value)->pluck('n', 'feed_id');

        $this->recent = [];
        foreach ($articles as $feedId => $count) {
            $this->recent[(int) $feedId] = [
                'articles' => (int) $count,
                'by_category' => (int) ($byCategory[$feedId] ?? 0),
                'with_category' => (int) ($withCategory[$feedId] ?? 0),
                'stable' => (int) ($stable[$feedId] ?? 0),
                'reviewed' => (int) ($stable[$feedId] ?? 0) - (int) ($pending[$feedId] ?? 0),
                'investigations' => (int) ($investigations[$feedId] ?? 0),
            ];
        }

        return $this->recent;
    }
}
