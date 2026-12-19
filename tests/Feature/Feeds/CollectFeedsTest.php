<?php

declare(strict_types=1);

use App\Domain\Classification\ArticleClassifier;
use App\Domain\Feeds\Diagnostic\MediaDiagnostic;
use App\Domain\Feeds\FeedCollector;
use App\Domain\Feeds\FeedEditor;
use App\Domain\Feeds\FetchStatus;
use App\Enums\ContentFormat;
use App\Enums\FetchPace;
use App\Enums\FollowStatus;
use App\Enums\Paywalled;
use App\Models\Article;
use App\Models\CategoryMapping;
use App\Models\Feed;
use App\Models\Media;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

const WP_URL = 'https://courrier-vallees.example/feed/';

function makeFeed(string $url = WP_URL, array $attributes = []): Feed
{
    $media = Media::create(['slug' => 'courrier-'.md5($url), 'name' => 'Le Courrier', 'website_url' => 'https://courrier-vallees.example/']);

    return $media->feeds()->create(['url' => $url] + $attributes)->refresh();
}

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-11-21 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

it('enregistre les nouveaux articles, leurs catégories et la lecture', function (): void {
    Http::fake([WP_URL => Http::response(feedFixture('wordpress.xml'), 200, ['ETag' => '"v1"', 'Last-Modified' => 'Sat, 21 Nov 2026 07:57:33 GMT'])]);
    $feed = makeFeed();

    $result = app(FeedCollector::class)->collect($feed);

    $article = Article::where('guid', 'https://courrier-vallees.example/?p=1042')->sole();
    $fetch = $feed->fetches()->sole();
    $feed->refresh();

    expect($result->status)->toBe(FetchStatus::Ok)
        ->and($result->newCount)->toBe(3)
        ->and(Article::count())->toBe(3)
        ->and($article->first_seen_at->toDateTimeString())->toBe('2026-11-21 07:54:35') // première lecture : sa date de publication (ADR 008)
        ->and($article->url)->toBe('https://courrier-vallees.example/2026/11/21/greve-papeterie/')
        ->and($article->excerpt)->not->toContain('appeared first on')
        ->and($article->categories()->pluck('normalized_value')->all())->toBe(['social', 'greve', 'non classe'])
        ->and(Article::where('format', 'podcast')->count())->toBe(1)
        ->and($fetch->http_status)->toBe(200)
        ->and($fetch->items_count)->toBe(3)
        ->and($fetch->new_items_count)->toBe(3)
        ->and($fetch->error)->toBeNull()
        ->and($feed->etag)->toBe('"v1"')
        ->and($feed->last_modified)->toBe('Sat, 21 Nov 2026 07:57:33 GMT')
        ->and($feed->last_fetched_at?->toDateTimeString())->toBe('2026-11-21 12:00:00')
        ->and($feed->last_published_at?->toDateTimeString())->toBe('2026-11-21 07:54:35')
        ->and($feed->consecutive_errors)->toBe(0);
});

it('ne recrée aucun article à la lecture suivante', function (): void {
    Http::fake([WP_URL => Http::response(feedFixture('wordpress.xml'))]);
    $feed = makeFeed();

    app(FeedCollector::class)->collect($feed);
    CarbonImmutable::setTestNow('2026-11-21 12:30:00');
    $second = app(FeedCollector::class)->collect($feed->refresh());

    expect($second->newCount)->toBe(0)
        ->and(Article::count())->toBe(3)
        ->and(Article::where('guid', 'https://courrier-vallees.example/?p=1042')->first()?->first_seen_at->toDateTimeString())->toBe('2026-11-21 07:54:35')
        ->and($feed->fetches()->count())->toBe(2);
});

it('ajoute à un article déjà connu les catégories que le flux lui donne désormais, et le reclasse', function (): void {
    // Avant la lecture des rubriques SPIP, un article était enregistré sans sa rubrique.
    $spip = 'https://revue-tribord.example/backend';
    Http::fake([$spip => Http::response(feedFixture('spip.xml'), 200)]);
    $feed = makeFeed($spip);
    app(FeedCollector::class)->collect($feed);
    $article = Article::where('guid', 'https://revue-tribord.example/Comprendre-le-logement-cher')->sole();
    $article->categories()->where('normalized_value', 'no 109 automne 2026')->delete();
    $article->themes()->delete();

    $result = app(FeedCollector::class)->collect($feed->refresh());

    expect($result->newCount)->toBe(0)
        ->and($result->enrichedCount)->toBe(1)
        ->and(Article::count())->toBe(2)
        ->and($article->categories()->where('normalized_value', 'no 109 automne 2026')->value('origin'))->toBe('feed')
        ->and($article->categories()->where('normalized_value', 'logement')->count())->toBe(1) // rien en double
        ->and($article->themes()->count())->toBeGreaterThan(0); // reclassé
});

it('date de l’heure de collecte un article apparu après la première lecture', function (): void {
    $feed = makeFeed();
    Http::fake([WP_URL => Http::sequence()
        ->push(str_replace(['<item>', '</item>'], ['<!--', '-->'], explode('<item>', feedFixture('wordpress.xml'), 3)[0]).'<item>'.explode('<item>', feedFixture('wordpress.xml'), 3)[2])
        ->push(feedFixture('wordpress.xml'))]);

    app(FeedCollector::class)->collect($feed);
    CarbonImmutable::setTestNow('2026-11-21 13:00:00');
    app(FeedCollector::class)->collect($feed->refresh());

    $late = Article::where('guid', 'https://courrier-vallees.example/?p=1042')->sole();
    expect($late->first_seen_at->toDateTimeString())->toBe('2026-11-21 13:00:00');
});

it('garde l’heure de collecte à la première lecture quand la date est absente, future ou groupée', function (): void {
    $feed = makeFeed();
    Http::fake([WP_URL => Http::response(feedFixture('dates-desordonnees.xml'))]);

    app(FeedCollector::class)->collect($feed);

    expect(Article::where('guid', 'https://feuille-quartier.example/futur')->sole()->first_seen_at->toDateTimeString())->toBe('2026-11-21 12:00:00')
        ->and(Article::where('guid', 'https://feuille-quartier.example/sans-date')->sole()->first_seen_at->toDateTimeString())->toBe('2026-11-21 12:00:00')
        ->and(Article::where('guid', 'https://feuille-quartier.example/ancien')->sole()->first_seen_at->toDateTimeString())->toBe('2026-03-02 08:00:00');
});

it('garde l’intervalle de départ à la première lecture d’un flux lent', function (): void {
    // wordpress.xml : 3 articles du 19/11 9 h au 21/11 7 h 54 ; on n'espace qu'après plusieurs lectures (T40).
    Http::fake([WP_URL => Http::response(feedFixture('wordpress.xml'))]);
    $feed = makeFeed();

    $result = app(FeedCollector::class)->collect($feed);

    expect($result->nextIntervalMinutes)->toBe(360)
        ->and($feed->refresh()->next_fetch_at?->toDateTimeString())->toBe('2026-11-21 18:00:00');
});

it('rapproche la lecture quand aucun article n’est en commun avec la précédente', function (): void {
    $feed = makeFeed(attributes: ['interval_minutes' => 360]);
    $older = Article::create(['media_id' => $feed->media_id, 'feed_id' => $feed->id, 'guid' => 'ancien', 'url' => 'https://courrier-vallees.example/ancien', 'title' => 'Ancien', 'first_seen_at' => now()->subDay()]);
    Http::fake([WP_URL => Http::response(feedFixture('wordpress.xml'))]);

    $result = app(FeedCollector::class)->collect($feed);

    // Relève adaptative (T40) : perte possible, un palier plus souvent au moins.
    expect($older->exists)->toBeTrue()->and($result->nextIntervalMinutes)->toBe(240)
        ->and($result->pace)->toBe(FetchPace::Loss)
        ->and($feed->refresh()->fetch_pace)->toBe(FetchPace::Loss);
});

it('traite un 304 sans rien créer et remet les erreurs à zéro', function (): void {
    Http::fake([WP_URL => Http::response('', 304)]);
    $feed = makeFeed(attributes: ['etag' => '"v1"', 'consecutive_errors' => 2, 'interval_minutes' => 120]);

    $result = app(FeedCollector::class)->collect($feed);
    $feed->refresh();

    expect($result->status)->toBe(FetchStatus::NotModified)
        ->and(Article::count())->toBe(0)
        ->and($feed->consecutive_errors)->toBe(0)
        ->and($feed->etag)->toBe('"v1"')
        ->and($feed->next_fetch_at?->toDateTimeString())->toBe('2026-11-21 14:00:00')
        ->and($feed->fetches()->sole()->http_status)->toBe(304);
    Http::assertSent(fn (Request $r): bool => $r->header('If-None-Match') === ['"v1"']);
});

it('compte les erreurs consécutives et espace les lectures', function (): void {
    Http::fake([WP_URL => Http::response('Not Found', 404)]);
    $feed = makeFeed(attributes: ['interval_minutes' => 60]);

    app(FeedCollector::class)->collect($feed);
    app(FeedCollector::class)->collect($feed->refresh());
    $feed->refresh();

    expect($feed->consecutive_errors)->toBe(2)
        ->and($feed->last_http_status)->toBe(404)
        ->and($feed->next_fetch_at?->toDateTimeString())->toBe('2026-11-21 14:00:00')
        ->and($feed->fetches()->pluck('error')->unique()->all())->toBe(['Réponse HTTP 404']);
});

it('traite une page HTML comme une erreur propre', function (): void {
    Http::fake([WP_URL => Http::response(feedFixture('page-html.html'), 200, ['Content-Type' => 'text/html'])]);
    $feed = makeFeed();

    $result = app(FeedCollector::class)->collect($feed);

    expect($result->status)->toBe(FetchStatus::Error)
        ->and($result->error)->toBe('Réponse HTML, pas un flux')
        ->and($feed->refresh()->consecutive_errors)->toBe(1)
        ->and(Article::count())->toBe(0);
});

describe('lacrue:fetch', function (): void {
    beforeEach(function (): void {
        Http::fake([
            WP_URL => Http::response(feedFixture('wordpress.xml')),
            'https://dauphin.example/*' => Http::response(feedFixture('atom.xml')),
            'https://casse.example/*' => Http::response('', 500),
        ]);
    });

    it('lit les flux dus, actifs, et ignore les autres', function (): void {
        makeFeed();                                                                          // jamais lu : dû
        makeFeed('https://dauphin.example/feed.xml', ['next_fetch_at' => now()->subMinute()]); // dû
        makeFeed('https://pas-du.example/feed', ['next_fetch_at' => now()->addHour()]);       // pas dû
        makeFeed('https://inactif.example/feed', ['is_active' => false]);                     // inactif

        $this->artisan('lacrue:fetch')->assertSuccessful()->expectsOutputToContain('2 flux lus');

        expect(Article::count())->toBe(5);
        Http::assertSentCount(2);
    });

    it('ne lit plus les flux d’un média écarté, sauf sur demande', function (): void {
        $feed = makeFeed('https://dauphin.example/feed.xml');
        $feed->media->update(['follow_status' => FollowStatus::Excluded, 'excluded_reason' => 'Média arrêté']);

        $this->artisan('lacrue:fetch')->assertSuccessful()->expectsOutputToContain('0 flux lus');
        $this->artisan('lacrue:fetch', ['--feed' => [$feed->id]])->assertSuccessful()->expectsOutputToContain('1 flux lus');
    });

    it('recompte les correspondances quand un article connu reçoit une catégorie, sans nouvel article', function (): void {
        $spip = 'https://revue-tribord.example/backend';
        Http::fake([$spip => Http::response(feedFixture('spip.xml'), 200)]);
        $feed = makeFeed($spip);
        app(FeedCollector::class)->collect($feed);
        Article::query()->each(fn (Article $a) => $a->categories()->where('normalized_value', 'logement')->delete());
        CategoryMapping::query()->update(['articles_count' => 0]);

        $this->artisan('lacrue:fetch', ['--all' => true])->assertSuccessful();

        expect(CategoryMapping::where('media_id', $feed->media_id)->where('normalized_value', 'logement')->value('articles_count'))->toBe(1);
    });

    it('ne crée aucun article à une seconde passe immédiate', function (): void {
        makeFeed();
        makeFeed('https://dauphin.example/feed.xml');

        $this->artisan('lacrue:fetch')->assertSuccessful();
        $this->artisan('lacrue:fetch')->assertSuccessful()->expectsOutputToContain('0 flux lus');
        $this->artisan('lacrue:fetch', ['--all' => true])->assertSuccessful()->expectsOutputToContain('0 nouveaux articles');

        expect(Article::count())->toBe(5);
    });

    it('continue la passe quand un flux est en erreur', function (): void {
        makeFeed('https://casse.example/feed');
        makeFeed();

        $this->artisan('lacrue:fetch')->assertSuccessful()->expectsOutputToContain('1 en erreur');

        expect(Article::count())->toBe(3);
    });

    it('est planifiée chaque minute, sans chevauchement', function (): void {
        $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'lacrue:fetch'));

        expect($event)->not->toBeNull()
            ->and($event->expression)->toBe('* * * * *')
            ->and($event->withoutOverlapping)->toBeTrue()
            ->and($event->onOneServer)->toBeTrue();
    });
});

function rssWith(array $items): string
{
    $xml = '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><title>Blast</title><link>https://courrier-vallees.example/</link>';
    foreach ($items as [$slug, $title]) {
        $xml .= "<item><title>{$title}</title><link>https://courrier-vallees.example/articles/{$slug}</link><guid>https://courrier-vallees.example/articles/{$slug}</guid><pubDate>Sat, 05 Dec 2026 16:00:00 +0000</pubDate><description>Une lettre ouverte.</description></item>";
    }

    return $xml.'</channel></rss>';
}

it('met à jour l’article dont le média a corrigé le titre et l’adresse, au lieu d’en créer un second', function (): void {
    $feed = makeFeed();
    Http::fakeSequence(WP_URL)
        ->push(rssWith([['cher-robert-mesnard-boxing-day-105-v2mw', 'Cher Robert Mesnard – Boxing Day #105']]))
        ->push(rssWith([['cher-robert-menard-boxing-day-105-v2mw', 'Cher Robert Ménard – Boxing Day #105']]));

    app(FeedCollector::class)->collect($feed);
    app(FeedCollector::class)->collect($feed->refresh(), force: true);

    $article = Article::sole();
    expect($article->title)->toBe('Cher Robert Ménard – Boxing Day #105')
        ->and($article->url)->toBe('https://courrier-vallees.example/articles/cher-robert-menard-boxing-day-105-v2mw')
        ->and($article->guid)->toBe('https://courrier-vallees.example/articles/cher-robert-menard-boxing-day-105-v2mw');
});

it('garde deux articles à la même date quand l’ancien est encore dans le flux', function (): void {
    $feed = makeFeed();
    Http::fakeSequence(WP_URL)
        ->push(rssWith([['episode-12', 'Les gens du coin, épisode 12']]))
        ->push(rssWith([['episode-12', 'Les gens du coin, épisode 12'], ['episode-13', 'Les gens du coin, épisode 13']]));

    app(FeedCollector::class)->collect($feed);
    app(FeedCollector::class)->collect($feed->refresh(), force: true);

    expect(Article::count())->toBe(2);
});

it('donne le genre d’un flux de rubrique à ses articles, même déjà connus par le flux principal', function (): void {
    $main = makeFeed();
    $investigations = $main->media->feeds()->create(['url' => 'https://courrier-vallees.example/format/enquetes/feed/', 'default_genre' => 'enquete'])->refresh();
    $item = fn (string $slug, string $title): string => "<item><title>{$title}</title><link>https://courrier-vallees.example/{$slug}/</link><guid>https://courrier-vallees.example/?p={$slug}</guid><pubDate>Sat, 21 Nov 2026 08:00:00 +0000</pubDate><description>Un résumé.</description></item>";
    $rss = fn (string $items): string => '<?xml version="1.0"?><rss version="2.0"><channel><title>Courrier</title><link>https://courrier-vallees.example/</link>'.$items.'</channel></rss>';
    Http::fake([
        WP_URL => Http::response($rss($item('gaz', 'Ce que contiennent les gaz lacrymogènes').$item('edito', 'Un édito sur la semaine'))),
        'https://courrier-vallees.example/format/enquetes/feed/' => Http::response($rss($item('gaz', 'Ce que contiennent les gaz lacrymogènes').$item('total', 'Les cadres d’une major pétrolière au Yémen'))),
    ]);

    app(FeedCollector::class)->collect($main);
    expect(Article::where('guid', 'https://courrier-vallees.example/?p=gaz')->sole()->is_investigation)->toBeFalse();

    app(FeedCollector::class)->collect($investigations);

    $gaz = Article::where('guid', 'https://courrier-vallees.example/?p=gaz')->sole();
    expect($gaz->feed_id)->toBe($main->id)
        ->and($gaz->declared_genre)->toBe('enquete')
        ->and($gaz->is_investigation)->toBeTrue()
        ->and(Article::where('guid', 'https://courrier-vallees.example/?p=total')->sole()->is_investigation)->toBeTrue()
        ->and(Article::where('guid', 'https://courrier-vallees.example/?p=edito')->sole()->is_investigation)->toBeFalse();

    app(ArticleClassifier::class)->classify(Article::all());
    expect($gaz->fresh()->is_investigation)->toBeTrue(); // le reclassement garde le genre déclaré
});

it('ne donne pas la région du média aux articles d’une rubrique « Ailleurs », même déjà connus par le flux principal', function (): void {
    $main = makeFeed();
    $main->media->forceFill(['region' => 'bourgogne-franche-comte'])->save();
    $elsewhere = app(FeedEditor::class)->add($main->media, 'https://courrier-vallees.example/spip.php?page=backend&id_rubrique=12', outsideMediaRegion: true);
    $item = fn (string $slug, string $title): string => "<item><title>{$title}</title><link>https://courrier-vallees.example/{$slug}/</link><guid>https://courrier-vallees.example/?p={$slug}</guid><pubDate>Sat, 21 Nov 2026 08:00:00 +0000</pubDate><description>Un résumé.</description></item>";
    $rss = fn (string $items): string => '<?xml version="1.0"?><rss version="2.0"><channel><title>Courrier</title><link>https://courrier-vallees.example/</link>'.$items.'</channel></rss>';
    Http::fake([
        WP_URL => Http::response($rss($item('greve', 'Une grève dans un entrepôt').$item('marche', 'Le marché du samedi'))),
        'https://courrier-vallees.example/spip.php*' => Http::response($rss($item('greve', 'Une grève dans un entrepôt').$item('expulsion', 'Une expulsion dans un squat'))),
    ]);
    $regions = fn (string $slug): array => Article::where('guid', "https://courrier-vallees.example/?p={$slug}")->sole()->places()->pluck('region')->all();

    app(FeedCollector::class)->collect($main->refresh());
    expect($regions('greve'))->toBe(['bourgogne-franche-comte']);

    app(FeedCollector::class)->collect($elsewhere->refresh());

    expect($regions('greve'))->toBe([])
        ->and(Article::where('guid', 'https://courrier-vallees.example/?p=greve')->sole()->outside_media_region)->toBeTrue()
        ->and($regions('expulsion'))->toBe([])
        ->and($regions('marche'))->toBe(['bourgogne-franche-comte']);

    app(ArticleClassifier::class)->classify(Article::all());
    expect($regions('greve'))->toBe([]); // le reclassement garde la marque
});

it('lit un flux hors lettres sans créer d’article : les épisodes donnent leur son aux articles connus', function (): void {
    $main = makeFeed();
    $listen = app(FeedEditor::class)->add($main->media, 'https://podcast.courrier-vallees.example/emissions.xml', outsideLetters: true);
    $item = fn (string $link, string $guid, string $title, string $enclosure = ''): string => "<item><title>{$title}</title><link>{$link}</link><guid>{$guid}</guid><pubDate>Sat, 21 Nov 2026 08:00:00 +0000</pubDate><description>Un résumé.</description>{$enclosure}</item>";
    $mp3 = fn (string $name): string => "<enclosure url=\"https://cdn.courrier-vallees.example/{$name}.mp3\" type=\"audio/mpeg\" length=\"1000\"/>";
    $rss = fn (string $items): string => '<?xml version="1.0"?><rss version="2.0"><channel><title>Courrier</title><link>https://courrier-vallees.example/</link>'.$items.'</channel></rss>';
    Http::fakeSequence(WP_URL)
        ->push($rss($item('https://courrier-vallees.example/emissions/matinale-1', 'a1', 'La matinale du lundi').$item('https://courrier-vallees.example/articles/edito', 'a2', 'Un édito')))
        ->push($rss($item('https://courrier-vallees.example/emissions/matinale-2', 'a3', 'La matinale du mardi', $mp3('direct')).$item('https://courrier-vallees.example/emissions/matinale-1', 'a1', 'La matinale du lundi')));
    Http::fake(['https://podcast.courrier-vallees.example/*' => Http::response($rss(
        $item('http://www.courrier-vallees.example/emissions/matinale-1/', 'uuid-1', 'La matinale du lundi', $mp3('lundi'))
        .$item('https://courrier-vallees.example/emissions/inconnue', 'uuid-2', 'Une émission inconnue', $mp3('inconnue'))
        .$item('https://courrier-vallees.example/articles/edito', 'uuid-3', 'Un édito, sans son'),
    ))]);

    app(FeedCollector::class)->collect($main);
    $result = app(FeedCollector::class)->collect($listen->refresh());

    $lundi = Article::where('guid', 'a1')->sole();
    expect($result->newCount)->toBe(0)
        ->and($result->enrichedCount)->toBe(1)
        ->and(Article::count())->toBe(2)
        ->and($listen->articles()->count())->toBe(0)
        ->and($listen->fresh()->default_format)->toBe(ContentFormat::Podcast)
        ->and($lundi->format)->toBe(ContentFormat::Podcast)
        ->and($lundi->audio_url)->toBe('https://cdn.courrier-vallees.example/lundi.mp3')
        ->and(Article::where('guid', 'a2')->sole()->format)->toBe(ContentFormat::Article)
        ->and(Article::where('guid', 'a2')->sole()->audio_url)->toBeNull();

    // Un flux d'articles garde aussi le son joint à ses articles.
    app(FeedCollector::class)->collect($main->refresh(), force: true);
    $mardi = Article::where('guid', 'a3')->sole();
    expect($mardi->format)->toBe(ContentFormat::Podcast)
        ->and($mardi->audio_url)->toBe('https://cdn.courrier-vallees.example/direct.mp3');

    app(ArticleClassifier::class)->classify(Article::all());
    expect($lundi->fresh()->format)->toBe(ContentFormat::Podcast); // le reclassement garde le format
});

it('montre une chaîne vidéo hors lettres sans rien donner aux articles', function (): void {
    $main = makeFeed();
    $video = app(FeedEditor::class)->add($main->media, 'https://video.courrier-vallees.example/feeds/videos.xml', ContentFormat::Video, outsideLetters: true);
    $rss = fn (string $items): string => '<?xml version="1.0"?><rss version="2.0"><channel><title>Courrier</title><link>https://courrier-vallees.example/</link>'.$items.'</channel></rss>';
    $item = '<item><title>La matinale</title><link>https://courrier-vallees.example/emissions/matinale-1</link><guid>v1</guid><pubDate>Sat, 21 Nov 2026 08:00:00 +0000</pubDate><enclosure url="https://cdn.courrier-vallees.example/matinale.mp4" type="audio/mpeg" length="1"/></item>';
    Http::fake([WP_URL => Http::response($rss(str_replace('<enclosure url="https://cdn.courrier-vallees.example/matinale.mp4" type="audio/mpeg" length="1"/>', '', $item))), 'https://video.courrier-vallees.example/*' => Http::response($rss($item))]);

    app(FeedCollector::class)->collect($main);
    $result = app(FeedCollector::class)->collect($video->refresh());

    $article = Article::sole();
    expect($result->enrichedCount)->toBe(0)
        ->and($video->fresh()->default_format)->toBe(ContentFormat::Video)
        ->and($article->audio_url)->toBeNull()
        ->and($article->format)->toBe(ContentFormat::Article);
});

it('ne juge pas un flux hors lettres dans le diagnostic du média', function (): void {
    $main = makeFeed();
    $listen = app(FeedEditor::class)->add($main->media, 'https://podcast.courrier-vallees.example/emissions.xml', outsideLetters: true);

    $perFeed = app(MediaDiagnostic::class)->perFeed($main->media->refresh());

    expect(array_map(fn (array $row): int => $row['feed']->id, $perFeed))->toBe([$main->id])
        ->and($listen->outside_letters)->toBeTrue();
    app(FeedEditor::class)->update($listen, ['outside_letters' => false]);
    expect(count(app(MediaDiagnostic::class)->perFeed($main->media->refresh())))->toBe(2);
});

it('refuse un genre de flux inconnu', function (): void {
    $feed = makeFeed();

    expect(fn () => app(FeedEditor::class)->update($feed, ['default_genre' => 'humour']))
        ->toThrow(ValidationException::class);
    app(FeedEditor::class)->update($feed, ['default_genre' => 'enquete']);
    expect($feed->fresh()->default_genre)->toBe('enquete');
});

it('lit un flux tout juste ajouté, sans le recharger depuis la base', function (): void {
    $main = makeFeed();
    $feed = app(FeedEditor::class)->add($main->media, 'https://podcast.courrier-vallees.example/emissions.xml', outsideLetters: true);
    Http::fake(['https://podcast.courrier-vallees.example/*' => Http::response('<?xml version="1.0"?><rss version="2.0"><channel><title>Courrier</title><item><title>La matinale</title><link>https://courrier-vallees.example/emissions/matinale-1</link><guid>e1</guid></item></channel></rss>')]);

    expect(app(FeedCollector::class)->collect($feed, force: true)->status)->toBe(FetchStatus::Ok);
});

it('lit un flux plus lourd que la limite commune quand on lui a accordé une taille maximale', function (): void {
    config(['lacrue.fetch.max_bytes' => 1024]);
    $main = makeFeed();
    $editor = app(FeedEditor::class);
    $feed = $editor->add($main->media, 'https://podcast.courrier-vallees.example/integrale.xml', outsideLetters: true);
    $items = str_repeat('<item><title>La matinale</title><link>https://courrier-vallees.example/emissions/matinale-1</link><guid>e1</guid><description>'.str_repeat('Un long résumé. ', 20).'</description></item>', 3);
    Http::fake(['https://podcast.courrier-vallees.example/*' => Http::response('<?xml version="1.0"?><rss version="2.0"><channel><title>Courrier</title>'.$items.'</channel></rss>')]);

    expect(app(FeedCollector::class)->collect($feed, force: true)->status)->toBe(FetchStatus::Error);

    $editor->update($feed, ['max_size_mb' => 1]);
    expect(app(FeedCollector::class)->collect($feed->refresh(), force: true)->status)->toBe(FetchStatus::Ok)
        ->and(fn () => $editor->update($feed, ['max_size_mb' => Feed::MAX_SIZE_MB_CEILING + 1]))->toThrow(ValidationException::class);

    $editor->update($feed, ['max_size_mb' => 0]);
    expect($feed->refresh()->max_size_mb)->toBeNull();
});

it('fusionne l’épisode d’un podcast avec l’article du site qui a la même page, sans doublon', function (): void {
    $main = makeFeed();
    $podcast = app(FeedEditor::class)->add($main->media, 'https://podcast.courrier-vallees.example/emissions.xml');
    $item = fn (string $link, string $guid, string $title, string $enclosure = '', string $category = ''): string => "<item><title>{$title}</title><link>{$link}</link><guid>{$guid}</guid><pubDate>Sat, 21 Nov 2026 08:00:00 +0000</pubDate><description>Un résumé.</description>{$category}{$enclosure}</item>";
    $mp3 = fn (string $name): string => "<enclosure url=\"https://cdn.courrier-vallees.example/{$name}.mp3\" type=\"audio/mpeg\" length=\"1000\"/>";
    $rss = fn (string $items): string => '<?xml version="1.0"?><rss version="2.0"><channel><title>Courrier</title><link>https://courrier-vallees.example/</link>'.$items.'</channel></rss>';
    Http::fake([
        WP_URL => Http::response($rss($item('https://courrier-vallees.example/emissions/matinale-1', 'a1', 'La matinale du lundi'))),
        'https://podcast.courrier-vallees.example/*' => Http::response($rss(
            $item('http://www.courrier-vallees.example/emissions/matinale-1/', 'uuid-1', 'La matinale du lundi', $mp3('lundi'), '<category>Agriculture</category>')
            .$item('https://courrier-vallees.example/emissions/matinale-2', 'uuid-2', 'La matinale du mardi', $mp3('mardi')),
        )),
    ]);

    app(FeedCollector::class)->collect($main);
    $result = app(FeedCollector::class)->collect($podcast->refresh());

    $lundi = Article::where('guid', 'a1')->sole();
    expect($result->newCount)->toBe(1)
        ->and(Article::count())->toBe(2)
        ->and($lundi->audio_url)->toBe('https://cdn.courrier-vallees.example/lundi.mp3')
        ->and($lundi->format)->toBe(ContentFormat::Podcast)
        ->and($lundi->categories()->pluck('value')->all())->toContain('Agriculture')
        ->and(Article::where('guid', 'uuid-2')->sole()->feed_id)->toBe($podcast->id)
        ->and($podcast->fresh()->platform_links)->toBeFalse();

    // Relu, le flux du site ne recrée pas l'émission que le podcast a apportée.
    Http::fake([WP_URL => Http::response($rss($item('https://courrier-vallees.example/emissions/matinale-2/', 'a2', 'La matinale du mardi')))]);
    app(FeedCollector::class)->collect($main->refresh(), force: true);
    expect(Article::count())->toBe(2);
});

it('fusionne l’épisode d’une plateforme avec l’article du site qui a le même titre le même jour (ADR 044)', function (): void {
    // L'Humanité : l'épisode Acast renvoie vers shows.acast.com, pas vers la page du site.
    $main = makeFeed();
    $acast = app(FeedEditor::class)->add($main->media, 'https://feeds.acast.com/public/shows/courrier');
    $item = fn (string $link, string $guid, string $title, string $date, string $enclosure = ''): string => "<item><title>{$title}</title><link>{$link}</link><guid>{$guid}</guid><pubDate>{$date}</pubDate><description>Un résumé.</description>{$enclosure}</item>";
    $mp3 = '<enclosure url="https://cdn.acast.example/e.mp3" type="audio/mpeg" length="1000"/>';
    $rss = fn (string $items): string => '<?xml version="1.0"?><rss version="2.0"><channel><title>Courrier</title><link>https://courrier-vallees.example/</link>'.$items.'</channel></rss>';
    Http::fake([
        WP_URL => Http::response($rss(
            $item('https://courrier-vallees.example/podcast/desir-lesbien', 'a1', 'Désir lesbien, une histoire politique', 'Sat, 21 Nov 2026 06:00:00 +0000')
            .$item('https://courrier-vallees.example/edito', 'a2', 'Édito', 'Sat, 21 Nov 2026 06:00:00 +0000'),
        )),
        'https://feeds.acast.com/*' => Http::response($rss(
            $item('https://shows.acast.com/courrier/episodes/desir-lesbien', 'x1', 'S06E03 - Désir lesbien : une histoire politique', 'Sat, 21 Nov 2026 09:00:00 +0000', $mp3)
            .$item('https://shows.acast.com/courrier/episodes/edito', 'x2', 'Édito', 'Sat, 21 Nov 2026 09:00:00 +0000', $mp3)
            .$item('https://shows.acast.com/courrier/episodes/ancien', 'x3', 'Désir lesbien, une histoire politique', 'Mon, 16 Nov 2026 09:00:00 +0000', $mp3),
        )),
    ]);

    app(FeedCollector::class)->collect($main);
    $result = app(FeedCollector::class)->collect($acast->refresh());

    $article = Article::where('guid', 'a1')->sole();
    expect($article->audio_url)->toBe('https://cdn.acast.example/e.mp3')
        ->and($article->format)->toBe(ContentFormat::Podcast)
        ->and($article->url)->toBe('https://courrier-vallees.example/podcast/desir-lesbien')
        // Un titre trop court (« Édito ») ou un épisode d'un autre jour reste un article à part.
        ->and($result->newCount)->toBe(2)
        ->and(Article::count())->toBe(4);
});

it('donne l’adresse du site à l’épisode de plateforme collecté avant la page (ADR 044)', function (): void {
    $main = makeFeed();
    $acast = app(FeedEditor::class)->add($main->media, 'https://feeds.acast.com/public/shows/courrier');
    $rss = fn (string $link, string $guid, string $title): string => '<?xml version="1.0"?><rss version="2.0"><channel><title>Courrier</title><link>https://courrier-vallees.example/</link>'
        ."<item><title>{$title}</title><link>{$link}</link><guid>{$guid}</guid><pubDate>Sat, 21 Nov 2026 08:00:00 +0000</pubDate><description>Un résumé.</description></item></channel></rss>";
    Http::fake([
        'https://feeds.acast.com/*' => Http::response($rss('https://shows.acast.com/courrier/episodes/desir', 'x1', 'Désir lesbien, une histoire politique')),
        WP_URL => Http::response($rss('https://courrier-vallees.example/podcast/desir', 'a1', 'Désir lesbien : une histoire politique')),
    ]);

    app(FeedCollector::class)->collect($acast);
    app(FeedCollector::class)->collect($main->refresh());

    expect(Article::count())->toBe(1)
        ->and(Article::sole()->url)->toBe('https://courrier-vallees.example/podcast/desir');
});

it('donne son fichier son à un article déjà connu sous le même guid, quand un autre flux l’apporte', function (): void {
    // Radio Cause Commune : l'épisode arrive d'abord par le flux du site (image jointe), puis par /feed/podcast avec le MP3.
    $main = makeFeed();
    $podcast = app(FeedEditor::class)->add($main->media, 'https://courrier-vallees.example/feed/podcast');
    $rss = fn (string $enclosure): string => '<?xml version="1.0"?><rss version="2.0"><channel><title>Courrier</title><link>https://courrier-vallees.example/</link>'
        ."<item><title>Émission du lundi</title><link>https://courrier-vallees.example/emission-lundi</link><guid>e1</guid><pubDate>Sat, 21 Nov 2026 08:00:00 +0000</pubDate><description>Un résumé.</description>{$enclosure}</item></channel></rss>";
    Http::fake([
        WP_URL => Http::response($rss('<enclosure url="https://courrier-vallees.example/une.jpg" type="image/jpeg" length="1000"/>')),
        'https://courrier-vallees.example/feed/podcast' => Http::response($rss('<enclosure url="https://cdn.courrier-vallees.example/lundi.mp3" type="audio/mpeg" length="1000"/>')),
    ]);

    app(FeedCollector::class)->collect($main);
    expect(Article::where('guid', 'e1')->sole()->audio_url)->toBeNull();

    $result = app(FeedCollector::class)->collect($podcast->refresh());
    $article = Article::where('guid', 'e1')->sole();

    expect($result->newCount)->toBe(0)
        ->and($result->enrichedCount)->toBe(1)
        ->and($article->audio_url)->toBe('https://cdn.courrier-vallees.example/lundi.mp3')
        ->and($article->format)->toBe(ContentFormat::Podcast);
});

it('repère un flux dont les éléments renvoient vers une plateforme', function (): void {
    $main = makeFeed();
    $channel = app(FeedEditor::class)->add($main->media, 'https://www.youtube.com/feeds/videos.xml?channel_id=UC123', ContentFormat::Video);
    $item = fn (string $id): string => "<entry><title>Vidéo {$id}</title><link rel=\"alternate\" href=\"https://www.youtube.com/watch?v={$id}\"/><id>yt:video:{$id}</id><published>2026-11-21T08:00:00+00:00</published></entry>";
    Http::fake(['https://www.youtube.com/*' => Http::response('<?xml version="1.0"?><feed xmlns="http://www.w3.org/2005/Atom"><title>Chaîne</title>'.$item('a').$item('b').'</feed>')]);

    app(FeedCollector::class)->collect($channel);

    expect($channel->fresh()->platform_links)->toBeTrue()
        ->and(Article::where('feed_id', $channel->id)->count())->toBe(2);
});

describe('Pages suivantes d’un flux WordPress court (ADR 036)', function (): void {
    $item = fn (string $guid, string $date): string => "<item><title>Article {$guid}</title><link>https://courrier-vallees.example/{$guid}/</link><guid>{$guid}</guid><pubDate>{$date}</pubDate><description>Un résumé.</description></item>";
    $rss = fn (string $items): string => '<?xml version="1.0"?><rss version="2.0"><channel><title>Courrier</title><link>https://courrier-vallees.example/</link>'.$items.'</channel></rss>';

    it('lit la page suivante quand la première ne couvre que quelques heures, et y trouve l’article daté plus tôt', function () use ($item, $rss): void {
        $feed = makeFeed(attributes: ['cms' => 'WordPress']);
        Http::fakeSequence(WP_URL)
            ->push($rss($item('a1', 'Sat, 21 Nov 2026 05:00:00 +0000')))
            ->push($rss($item('a3', 'Sat, 21 Nov 2026 09:00:00 +0000').$item('a1', 'Sat, 21 Nov 2026 05:00:00 +0000')));
        Http::fake([WP_URL.'?paged=2' => Http::response($rss($item('a2', 'Sat, 21 Nov 2026 04:26:00 +0000').$item('a0', 'Fri, 20 Nov 2026 05:00:00 +0000'))),
            WP_URL.'?paged=3' => Http::response($rss($item('z9', 'Thu, 12 Nov 2026 05:00:00 +0000')))]);

        app(FeedCollector::class)->collect($feed);
        $result = app(FeedCollector::class)->collect($feed->refresh(), force: true);

        expect($result->newCount)->toBe(4)
            ->and(Article::where('feed_id', $feed->id)->pluck('guid')->sort()->values()->all())->toBe(['a0', 'a1', 'a2', 'a3', 'z9']);
    });

    it('ne lit pas plus loin quand la première page remonte à plus de deux jours, ou hors WordPress', function (?string $cms, string $date) use ($item, $rss): void {
        $feed = makeFeed(attributes: ['cms' => $cms]);
        Http::fakeSequence(WP_URL)
            ->push($rss($item('a1', $date)))
            ->push($rss($item('a3', 'Sat, 21 Nov 2026 09:00:00 +0000').$item('a1', $date)));
        Http::fake([WP_URL.'?paged=2' => Http::response($rss($item('a2', 'Sat, 21 Nov 2026 04:26:00 +0000')))]);

        app(FeedCollector::class)->collect($feed);
        app(FeedCollector::class)->collect($feed->refresh(), force: true);

        expect(Article::where('guid', 'a2')->exists())->toBeFalse();
    })->with([
        'flux long' => ['WordPress', 'Mon, 16 Nov 2026 05:00:00 +0000'],
        'SPIP' => ['SPIP', 'Sat, 21 Nov 2026 05:00:00 +0000'],
    ]);
});

it('remplit le logiciel du flux d’après sa balise generator, et garde la saisie quand le flux se tait', function (): void {
    $declared = '<?xml version="1.0"?><rss version="2.0"><channel><title>T</title><link>https://courrier-vallees.example/</link><generator>https://wordpress.org/?v=6.8.3</generator>'
        .'<item><title>A</title><link>https://courrier-vallees.example/a/</link><guid>a</guid></item></channel></rss>';
    $silent = str_replace('<generator>https://wordpress.org/?v=6.8.3</generator>', '', $declared);
    Http::fake([
        WP_URL => Http::response($declared),
        'https://muet.example/feed/' => Http::response($silent),
    ]);
    $declaring = makeFeed(WP_URL, ['cms' => 'SPIP']);
    $quiet = makeFeed('https://muet.example/feed/', ['cms' => 'Joomla']);

    app(FeedCollector::class)->collect($declaring);
    app(FeedCollector::class)->collect($quiet);

    expect($declaring->refresh()->cms)->toBe('WordPress')
        ->and($quiet->refresh()->cms)->toBe('Joomla');
});

it('garde le format d’un flux du site qu’on passe hors lettres, même avec une nouvelle adresse', function (): void {
    // Topo : update-feed avec une adresse et outside_letters, sans format, avait mis le flux du site en podcast.
    $feed = makeFeed();

    $updated = app(FeedEditor::class)->update($feed, ['url' => 'https://courrier-vallees.example/feed/?post_type=post,page', 'outside_letters' => true]);

    expect($updated->outside_letters)->toBeTrue()
        ->and($updated->default_format)->toBeNull();
});

it('pose le statut payant déclaré par l’élément, sinon par le flux, et le complète pour un article connu (ADR 042)', function (): void {
    $feed = makeFeed();
    $media = $feed->media;
    $media->update(['paywall_status' => 'mixed']);
    $rss = fn (string $items): string => '<?xml version="1.0"?><rss version="2.0"><channel><title>C</title><link>https://courrier-vallees.example/</link>'.$items.'</channel></rss>';
    $item = fn (string $guid, string $extra = ''): string => "<item><title>Article {$guid}</title><link>https://courrier-vallees.example/{$guid}</link><guid>{$guid}</guid><pubDate>Sat, 21 Nov 2026 08:00:00 +0000</pubDate><description>Un résumé.</description>{$extra}</item>";
    Http::fake([WP_URL => Http::response($rss($item('a', '<accessPermission>editorSubscribers</accessPermission>').$item('b')))]);

    app(FeedCollector::class)->collect($feed);
    expect(Article::where('guid', 'a')->sole()->paywalled)->toBe(Paywalled::Yes)
        ->and(Article::where('guid', 'b')->sole()->paywalled)->toBe(Paywalled::Unknown);

    // Le flux des brèves libres : déclaré « libre », il complète l'article déjà connu.
    $briefs = app(FeedEditor::class)->add($media, 'https://courrier-vallees.example/bref/feed/', paywalled: Paywalled::No);
    Http::fake(['https://courrier-vallees.example/bref/feed/' => Http::response($rss($item('b')))]);
    app(FeedCollector::class)->collect($briefs->refresh());

    expect(Article::where('guid', 'b')->sole()->declared_paywalled)->toBe(Paywalled::No)
        ->and(Article::where('guid', 'b')->sole()->paywalled)->toBe(Paywalled::No);
});
