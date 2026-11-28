<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Feeds\FeedHealth;
use App\Http\Controllers\Controller;
use App\Models\Feed;
use App\Models\FeedFetch;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;

/** État des flux : les flux en panne, en erreur ou muets en tête (T08). */
final class FeedStatusController extends Controller
{
    public function __invoke(): View
    {
        $now = CarbonImmutable::now();
        $threshold = (int) config('lacrue.fetch.error_threshold');
        $silentDays = (int) config('lacrue.fetch.silent_after_days');

        $feeds = Feed::query()
            ->with('media:id,name,slug,website_url')
            ->withCount([
                'articles',
                'articles as articles_week_count' => fn ($q) => $q->where('first_seen_at', '>=', $now->subDays(7)),
            ])
            ->addSelect(['last_error' => FeedFetch::query()->select('error')
                ->whereColumn('feed_id', 'feeds.id')->latest('id')->limit(1)])
            ->get()
            ->map(fn (Feed $feed): array => [
                'feed' => $feed,
                'health' => FeedHealth::evaluate(
                    $feed->is_active, $feed->consecutive_errors, $feed->last_fetched_at,
                    $feed->last_published_at, $now, $threshold, $silentDays,
                ),
            ])
            ->sortBy([
                fn (array $a, array $b): int => $a['health']->rank() <=> $b['health']->rank(),
                fn (array $a, array $b): int => $b['feed']->consecutive_errors <=> $a['feed']->consecutive_errors,
                fn (array $a, array $b): int => strcasecmp((string) $a['feed']->media?->name, (string) $b['feed']->media?->name),
            ])
            ->values();

        $counts = $feeds->countBy(fn (array $row): string => $row['health']->value);

        return view('admin.feeds', [
            'rows' => $feeds,
            'counts' => $counts,
            'healths' => FeedHealth::cases(),
            'timezone' => (string) config('lacrue.timezone'),
            'now' => $now,
            'threshold' => $threshold,
            'silentDays' => $silentDays,
        ]);
    }
}
