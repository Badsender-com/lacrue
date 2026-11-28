<?php

declare(strict_types=1);

use App\Domain\Feeds\FeedCollector;
use App\Domain\Feeds\FeedEditor;
use App\Domain\Feeds\FetchInterval;
use App\Domain\Feeds\FetchPolicy;
use App\Domain\Feeds\FetchStatus;
use App\Domain\Network\HostResolver;
use App\Enums\FetchPace;
use App\Mcp\Servers\AdminServer;
use App\Mcp\Tools\FeedHealthTool;
use App\Models\Article;
use App\Models\Feed;
use App\Models\Media;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\FakeHostResolver;

// Relève adaptative (T40, ADR 021) : la collecte et la commande lacrue:fetch.

uses(RefreshDatabase::class);

function adaptiveFeed(string $slug, array $attributes = []): Feed
{
    $media = Media::create(['slug' => $slug, 'name' => ucfirst($slug), 'website_url' => "https://{$slug}.example/"]);

    return $media->feeds()->create(['url' => "https://{$slug}.example/feed"] + $attributes)->refresh();
}

/**
 * Un flux RSS des articles donnés, du plus récent au plus ancien.
 *
 * @param  list<array{guid: string, at: CarbonImmutable}>  $items
 */
function rssOf(array $items): string
{
    $xml = '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><title>Le flux</title><link>https://rapide.example/</link>';
    foreach ($items as $item) {
        $xml .= '<item><title>Article '.$item['guid'].'</title><link>https://rapide.example/'.$item['guid'].'</link><guid>'.$item['guid'].'</guid>'
            .'<pubDate>'.$item['at']->toRfc2822String().'</pubDate><description>Un résumé de l’article '.$item['guid'].'.</description></item>';
    }

    return $xml.'</channel></rss>';
}

/** Articles déjà collectés, un toutes les $every minutes jusqu'à maintenant. */
function seedArticles(Feed $feed, int $count, int $every): void
{
    foreach (range(0, $count - 1) as $i) {
        $at = now()->subMinutes($i * $every);
        Article::create(['media_id' => $feed->media_id, 'feed_id' => $feed->id, 'guid' => "seed-{$i}", 'url' => "https://x.example/{$i}", 'title' => 'T', 'published_at' => $at, 'first_seen_at' => $at]);
    }
}

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-11-21 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

describe('lacrue:fetch', function (): void {
    it('ne lit que les flux actifs et dus, et met à jour leur intervalle et leur prochaine lecture', function (): void {
        Http::fake(['https://*' => fn (Request $r) => Http::response(rssOf([['guid' => basename(dirname($r->url())).'-1', 'at' => now()->subHour()]]))]);
        $due = adaptiveFeed('du', ['interval_minutes' => 360, 'next_fetch_at' => now()->subMinute()]);
        $never = adaptiveFeed('jamais', ['interval_minutes' => 360]);
        $later = adaptiveFeed('plus-tard', ['interval_minutes' => 60, 'next_fetch_at' => now()->addMinutes(5)]);
        $off = adaptiveFeed('eteint', ['is_active' => false, 'interval_minutes' => 60]);

        $this->artisan('lacrue:fetch')->assertSuccessful()->expectsOutputToContain('2 flux lus');

        Http::assertSentCount(2);
        foreach ([$due, $never] as $feed) {
            $feed->refresh();
            expect($feed->last_fetched_at?->toDateTimeString())->toBe('2026-11-21 12:00:00')
                ->and($feed->fetch_pace)->not->toBeNull()
                ->and($feed->next_fetch_at?->toDateTimeString())->toBe(now()->addMinutes($feed->interval_minutes)->toDateTimeString());
        }
        expect($later->refresh()->last_fetched_at)->toBeNull()
            ->and($later->next_fetch_at?->toDateTimeString())->toBe('2026-11-21 12:05:00')
            ->and($off->refresh()->last_fetched_at)->toBeNull()
            ->and($off->fetch_pace)->toBeNull();
    });

    it('rapproche la lecture d’un flux qui publie beaucoup, d’un palier à la fois', function (): void {
        $feed = adaptiveFeed('actif', ['interval_minutes' => 360, 'observation' => ['items' => 10]]);
        seedArticles($feed, 60, 10); // un article toutes les 10 minutes : palier cible 30 min
        Http::fake(['https://actif.example/*' => Http::response('', 304)]);

        $this->artisan('lacrue:fetch')->assertSuccessful();
        $feed->refresh();

        expect($feed->interval_minutes)->toBe(240)
            ->and($feed->fetch_pace)->toBe(FetchPace::Busy)
            ->and($feed->next_fetch_at?->toDateTimeString())->toBe('2026-11-21 16:00:00');
    });

    it('espace un flux lent après plusieurs lectures sans nouveauté', function (): void {
        $feed = adaptiveFeed('lent', ['interval_minutes' => 60, 'observation' => ['items' => 10]]);
        seedArticles($feed, 3, 2 * 1440);
        Http::fake(['https://lent.example/*' => Http::response('', 304)]);

        $trace = [];
        foreach (range(1, 4) as $i) {
            app(FeedCollector::class)->collect($feed->refresh());
            $feed->refresh();
            $trace[] = [$feed->interval_minutes, $feed->slower_reads];
            CarbonImmutable::setTestNow(now()->addMinutes($feed->interval_minutes));
        }

        expect($trace)->toBe([[60, 1], [60, 2], [120, 0], [120, 1]])
            ->and($feed->fetch_pace)->toBe(FetchPace::Calm);
    });

    it('va droit au palier cible quand une lecture ne trouve que des articles nouveaux', function (): void {
        $feed = adaptiveFeed('perte', ['interval_minutes' => 720]);
        seedArticles($feed, 1, 0);
        $items = array_map(fn (int $i): array => ['guid' => "p{$i}", 'at' => now()->subMinutes($i * 5)], range(0, 9));
        Http::fake(['https://perte.example/*' => Http::response(rssOf($items))]);

        $result = app(FeedCollector::class)->collect($feed);

        expect($result->pace)->toBe(FetchPace::Loss)
            ->and($result->nextIntervalMinutes)->toBe(15)
            ->and($feed->refresh()->interval_minutes)->toBe(15);
    });

    it('garde la reprise après erreur, sans toucher à l’intervalle normal', function (): void {
        $feed = adaptiveFeed('casse', ['interval_minutes' => 120, 'slower_reads' => 2, 'fetch_pace' => FetchPace::Calm]);
        Http::fake(['https://casse.example/*' => Http::sequence()->push('', 500)->push('', 500)->push(rssOf([['guid' => 'c1', 'at' => now()->subDay()]]))]);

        app(FeedCollector::class)->collect($feed);
        $feed->refresh();
        expect($feed->consecutive_errors)->toBe(1)
            ->and($feed->interval_minutes)->toBe(120)
            ->and($feed->slower_reads)->toBe(2)
            ->and($feed->fetch_pace)->toBe(FetchPace::Calm)
            ->and($feed->next_fetch_at?->toDateTimeString())->toBe('2026-11-21 14:00:00');

        app(FeedCollector::class)->collect($feed);
        expect($feed->refresh()->next_fetch_at?->toDateTimeString())->toBe('2026-11-21 16:00:00')
            ->and($feed->consecutive_errors)->toBe(2);

        $result = app(FeedCollector::class)->collect($feed);
        expect($result->status)->toBe(FetchStatus::Ok)
            ->and($feed->refresh()->consecutive_errors)->toBe(0)
            // Les erreurs n'effacent pas le compteur d'hystérésis : troisième lecture qui permet d'espacer, un palier de plus.
            ->and($feed->interval_minutes)->toBe(240)
            ->and($feed->slower_reads)->toBe(0);
    });

    it('attend ce que le serveur demande (Retry-After)', function (): void {
        $feed = adaptiveFeed('surcharge', ['interval_minutes' => 30]);
        Http::fake(['https://surcharge.example/*' => Http::response('Trop de requêtes', 429, ['Retry-After' => '7200'])]);

        $result = app(FeedCollector::class)->collect($feed);

        expect($result->status)->toBe(FetchStatus::Error)
            ->and($result->nextIntervalMinutes)->toBe(120)
            ->and($feed->refresh()->next_fetch_at?->toDateTimeString())->toBe('2026-11-21 14:00:00')
            ->and($feed->interval_minutes)->toBe(30);
    });

    it('garde la lecture conditionnelle', function (): void {
        $feed = adaptiveFeed('conditionnel', ['etag' => '"v3"', 'last_modified' => 'Sat, 21 Nov 2026 07:00:00 GMT', 'interval_minutes' => 60]);
        Http::fake(['https://conditionnel.example/*' => Http::response('', 304)]);

        app(FeedCollector::class)->collect($feed);

        Http::assertSent(fn (Request $r): bool => $r->header('If-None-Match') === ['"v3"'] && $r->header('If-Modified-Since') === ['Sat, 21 Nov 2026 07:00:00 GMT']);
    });

    it('suit les bornes de la configuration', function (): void {
        config(['lacrue.fetch.interval.min_minutes' => 60, 'lacrue.fetch.interval.max_minutes' => 240]);
        $feed = adaptiveFeed('borne', ['interval_minutes' => 360]);
        seedArticles($feed, 1, 0);
        $items = array_map(fn (int $i): array => ['guid' => "b{$i}", 'at' => now()->subMinutes($i * 20)], range(0, 9));
        Http::fake(['https://borne.example/*' => Http::response(rssOf($items))]);

        app(FeedCollector::class)->collect($feed);

        expect($feed->refresh()->interval_minutes)->toBe(60); // perte, flux très actif : jamais sous la borne basse
    });
});

it('lit les réglages de la relève dans la configuration', function (): void {
    config(['lacrue.fetch.interval' => ['min_minutes' => 30, 'max_minutes' => 1440, 'steps' => [30, 120, 1440], 'initial_minutes' => 100, 'history_days' => 14, 'slower_after_reads' => 5]]);
    $policy = FetchPolicy::fromConfig();

    expect($policy->steps)->toBe([30, 120, 1440])
        ->and($policy->initialMinutes)->toBe(120)
        ->and($policy->historyDays)->toBe(14)
        ->and($policy->slowerAfterReads)->toBe(5)
        ->and(app(FetchInterval::class)->policy()->steps)->toBe([30, 120, 1440]);
});

it('garde l’intervalle des flux existants au déploiement, ramené au palier le plus proche', function (): void {
    $migration = require database_path('migrations/2026_11_25_000025_add_adaptive_fetch_to_feeds_table.php');
    $migration->down();
    expect(Schema::hasColumn('feeds', 'fetch_pace'))->toBeFalse();

    $media = Media::create(['slug' => 'ancien', 'name' => 'Ancien', 'website_url' => 'https://ancien.example/']);
    $next = '2026-11-21 13:17:00';
    foreach ([15, 47, 360, 137, 5000] as $i => $minutes) {
        DB::table('feeds')->insert(['media_id' => $media->id, 'url' => "https://ancien.example/{$i}", 'interval_minutes' => $minutes, 'next_fetch_at' => $next, 'is_active' => true]);
    }

    $migration->up();

    expect(DB::table('feeds')->orderBy('id')->pluck('interval_minutes')->map(fn ($m): int => (int) $m)->all())->toBe([15, 60, 360, 120, 720])
        ->and(DB::table('feeds')->pluck('next_fetch_at')->unique()->map(fn ($d): string => CarbonImmutable::parse($d)->toDateTimeString())->all())->toBe([$next])
        ->and(DB::table('feeds')->whereNotNull('fetch_pace')->count())->toBe(0)
        ->and(DB::table('feeds')->where('slower_reads', '!=', 0)->count())->toBe(0);
});

it('donne l’intervalle de départ de la configuration à un flux ajouté dans l’administration', function (): void {
    config(['lacrue.fetch.interval.initial_minutes' => 240]);
    app()->instance(HostResolver::class, new FakeHostResolver);
    $media = Media::create(['slug' => 'neuf', 'name' => 'Neuf', 'website_url' => 'https://neuf.example/']);

    $feed = app(FeedEditor::class)->add($media, 'https://neuf.example/feed');

    expect($feed->interval_minutes)->toBe(240)->and($feed->next_fetch_at)->toBeNull();
});

it('montre l’intervalle et son explication dans l’administration et l’outil MCP', function (): void {
    $feed = adaptiveFeed('visible', ['interval_minutes' => 240, 'fetch_pace' => FetchPace::Busy, 'consecutive_errors' => 1, 'next_fetch_at' => now()->addHours(4)]);

    $this->actingAs(adminUser())->get('/admin/flux')->assertOk()
        ->assertSee('4 h')
        ->assertSee(FetchPace::Busy->label());

    AdminServer::actingAs(adminUser())->tool(FeedHealthTool::class, ['problem' => 'errors'])
        ->assertOk()
        ->assertSee('"feed_id":'.$feed->id)
        ->assertSee('"interval_minutes":240')
        ->assertSee('"fetch_pace":"busy"');
});

it('explique la règle sur « La règle » avec les valeurs de la configuration', function (): void {
    $this->get('/la-regle')->assertOk()
        ->assertSee('jamais plus souvent que toutes les 15 min, jamais moins souvent que toutes les 12 h', false)
        ->assertSee('15 min, 30 min, 1 h, 2 h, 4 h, 6 h, 12 h')
        ->assertSee('7 derniers jours')
        ->assertSee('après 3 lectures de suite', false);

    config(['lacrue.fetch.interval' => ['min_minutes' => 30, 'max_minutes' => 1440, 'steps' => [30, 60, 180, 1440], 'history_days' => 14, 'slower_after_reads' => 5, 'error_max_minutes' => 720, 'retry_after_max_minutes' => 2880]]);

    $this->get('/la-regle')->assertOk()
        ->assertSee('jamais plus souvent que toutes les 30 min, jamais moins souvent que toutes les 24 h', false)
        ->assertSee('30 min, 1 h, 3 h, 24 h')
        ->assertSee('14 derniers jours')
        ->assertSee('après 5 lectures de suite', false)
        ->assertSee('jusqu’à 12 h', false)
        ->assertSee('jusqu’à 48 h', false)
        ->assertDontSee('toutes les 12 h', false);
});

it('ne perd aucun article d’un flux rapide sur une semaine simulée', function (): void {
    // Un média très actif : de 6 h à 23 h (heure de Paris), un article toutes les 12 à 40 minutes, et chaque
    // matin à 7 h une rafale de 6 articles. Le flux n'affiche que ses 15 derniers articles.
    mt_srand(40);
    $start = CarbonImmutable::parse('2026-11-16 00:00:00', 'UTC');
    $end = $start->addDays(7);
    $schedule = [];
    for ($day = -2; $day < 8; $day++) {
        $morning = $start->setTimezone('Europe/Paris')->addDays($day)->setTime(6, 0);
        foreach (range(1, 6) as $k) {
            $schedule[] = $morning->setTime(7, 0)->utc();
        }
        for ($at = $morning; $at->hour < 23 && $at->hour >= 6; $at = $at->addMinutes(mt_rand(12, 40))) {
            $schedule[] = $at->utc();
        }
    }
    usort($schedule, fn (CarbonImmutable $a, CarbonImmutable $b): int => $a <=> $b);
    $items = array_map(fn (CarbonImmutable $at, int $i): array => ['guid' => "r{$i}", 'at' => $at], $schedule, array_keys($schedule));

    Http::fake(['https://rapide.example/*' => function () use ($items): mixed {
        $visible = array_values(array_filter($items, fn (array $item): bool => $item['at'] <= now()));

        return Http::response(rssOf(array_reverse(array_slice($visible, -15))));
    }]);

    $feed = adaptiveFeed('rapide', ['interval_minutes' => 360]);
    CarbonImmutable::setTestNow($start);
    $firstVisible = array_slice(array_values(array_filter($items, fn (array $item): bool => $item['at'] <= $start)), -15)[0]['at'];

    $reads = 0;
    $paces = [];
    $intervals = [];
    while (now() < $end) {
        $this->artisan('lacrue:fetch')->assertSuccessful();
        $feed->refresh();
        $reads++;
        $paces[] = $feed->fetch_pace;
        $intervals[] = $feed->interval_minutes;
        CarbonImmutable::setTestNow(max(now()->addMinute(), $feed->next_fetch_at));
    }

    $expected = array_filter($items, fn (array $item): bool => $item['at'] >= $firstVisible && $item['at'] < $end);
    $stored = Article::where('feed_id', $feed->id)->pluck('guid')->flip();
    $missing = array_filter($expected, fn (array $item): bool => ! $stored->has($item['guid']));

    expect(count($expected))->toBeGreaterThan(300)
        ->and($missing)->toBe([])
        ->and(in_array(FetchPace::Loss, array_slice($paces, 1), true))->toBeFalse()
        ->and(min($intervals))->toBeGreaterThanOrEqual(15)
        ->and(max($intervals))->toBeLessThanOrEqual(720)
        ->and($reads)->toBeLessThan(7 * 24 * 4); // moins qu'une lecture toutes les 15 minutes
});
