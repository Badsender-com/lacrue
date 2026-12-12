<?php

declare(strict_types=1);

use App\Domain\Classification\ArticleClassifier;
use App\Domain\Classification\MappingReview;
use App\Domain\Classification\Normalizer;
use App\Domain\Feeds\FeedCollector;
use App\Domain\Feeds\FeedEditor;
use App\Domain\Selection\EditionBuilder;
use App\Enums\MappingStatus;
use App\Models\Article;
use App\Models\CategoryMapping;
use App\Models\Feed;
use App\Models\Media;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

const VERTIGE_FEED = 'https://vertige.example/feed/';

/** Un flux qui publie chaque article en français et en anglais, comme Vertige Media. */
function bilingualFeed(): string
{
    $item = static fn (string $guid, string $link, string $title, string $category): string => "<item><title>{$title}</title><link>{$link}</link><guid isPermaLink=\"false\">{$guid}</guid><pubDate>Sun, 06 Dec 2026 08:00:00 +0000</pubDate><category>{$category}</category><description>Un extrait.</description></item>";

    return '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><title>Vertige</title><link>https://vertige.example/</link>'
        .$item('vertige:42', 'https://vertige.example/la-crue-monte/', 'La crue monte à Nantes', 'Écologie')
        .$item('vertige:42:en', 'https://vertige.example/en/the-river-rises/', 'The river rises in Nantes', 'Ecology')
        .$item('vertige:43', 'https://vertige.example/une-marque-de-velos/', 'Publireportage : une marque de vélos', 'Mobilités')
        .$item('vertige:44', 'https://vertige.example/soutenez-nous/', 'Soutenez-nous avant la fin de l’année', 'Vertige vous parle')
        .'</channel></rss>';
}

function vertigeFeed(array $attributes = []): Feed
{
    $media = Media::create(['slug' => 'vertige', 'name' => 'Vertige', 'website_url' => 'https://vertige.example/']);
    $media->themes()->create(['theme' => 'ecologie-et-climat', 'rank' => 1]);

    return $media->feeds()->create(['url' => VERTIGE_FEED] + $attributes)->refresh();
}

function selectedTitles(): array
{
    $ids = array_map(static fn ($card): int => $card->id, app(EditionBuilder::class)->articles(CarbonImmutable::now()->subDays(3), CarbonImmutable::now()->addMinute()));

    return Article::query()->whereIn('id', $ids)->orderBy('id')->pluck('title')->all();
}

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-06 12:00:00');
    Http::fake([VERTIGE_FEED => Http::response(bilingualFeed(), 200, ['Content-Type' => 'application/rss+xml'])]);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

describe('Langue', function (): void {
    it('donne sa langue à l’article collecté d’après son adresse, et ne garde que le français ou l’inconnu', function (): void {
        $feed = vertigeFeed();
        app(FeedCollector::class)->collect($feed);

        expect(Article::where('guid', 'vertige:42:en')->value('language'))->toBe('en')
            ->and(Article::where('guid', 'vertige:42')->value('language'))->toBeNull()
            ->and(selectedTitles())->toContain('La crue monte à Nantes')
            ->and(selectedTitles())->not->toContain('The river rises in Nantes');
    });

    it('garde un article dont la langue de l’instance est réglée autrement', function (): void {
        config(['lacrue.selection.languages' => ['fr', 'en']]);
        app(FeedCollector::class)->collect(vertigeFeed());

        expect(selectedTitles())->toContain('The river rises in Nantes');
    });

    it('rattrape la langue des articles déjà collectés : essai, exécution, relance sans effet', function (): void {
        $feed = vertigeFeed();
        app(FeedCollector::class)->collect($feed);
        Article::query()->update(['language' => null]);
        Article::where('guid', 'vertige:43')->update(['language' => 'fr']);

        $this->artisan('lacrue:fill-article-languages', ['--dry-run' => true])
            ->expectsOutputToContain('en recevraient')
            ->expectsOutputToContain('en (anglais) : 1')
            ->expectsOutputToContain('Vertige : 1')
            ->assertSuccessful();
        expect(Article::whereNotNull('language')->count())->toBe(1);

        $this->artisan('lacrue:fill-article-languages')->expectsOutputToContain('1 en ont reçu')->assertSuccessful();
        expect(Article::where('guid', 'vertige:42:en')->value('language'))->toBe('en')
            ->and(Article::where('guid', 'vertige:43')->value('language'))->toBe('fr')
            ->and(Article::whereNull('language')->count())->toBe(2);

        $this->artisan('lacrue:fill-article-languages')->expectsOutputToContain('0 en ont reçu')->assertSuccessful();
    });

    it('s’arrête sans rien écrire sur un média inconnu', function (): void {
        app(FeedCollector::class)->collect(vertigeFeed());
        Article::query()->update(['language' => null]);

        $this->artisan('lacrue:fill-article-languages', ['--media' => 'inconnu'])->assertFailed();
        expect(Article::whereNotNull('language')->count())->toBe(0);
    });
});

describe('Contenus sponsorisés', function (): void {
    it('marque un publireportage à la collecte et le tient hors des lettres', function (): void {
        app(FeedCollector::class)->collect(vertigeFeed());

        expect(Article::where('guid', 'vertige:43')->value('is_sponsored'))->toBeTrue()
            ->and(Article::where('guid', 'vertige:42')->value('is_sponsored'))->toBeFalse()
            ->and(selectedTitles())->not->toContain('Publireportage : une marque de vélos');
    });

    it('dit à l’essai du reclassement combien d’articles seraient marqués', function (): void {
        app(FeedCollector::class)->collect(vertigeFeed());
        Article::query()->update(['is_sponsored' => false]);

        $this->artisan('lacrue:classify', ['--all' => true, '--dry-run' => true])
            ->expectsOutputToContain('Articles sponsorisés (mots du dictionnaire) : 1 après le reclassement (1 de plus, 0 de moins).')
            ->expectsOutputToContain('Publireportage : une marque de vélos')
            ->assertSuccessful();
        expect(Article::where('is_sponsored', true)->count())->toBe(0);
    });
});

describe('Catégories hors sélection', function (): void {
    it('met une catégorie hors sélection, reclasse ses articles, et peut revenir en arrière', function (): void {
        app(FeedCollector::class)->collect(vertigeFeed());
        $mapping = CategoryMapping::where('normalized_value', (new Normalizer)->normalize('Vertige vous parle'))->sole();
        expect(selectedTitles())->toContain('Soutenez-nous avant la fin de l’année');

        $result = app(MappingReview::class)->apply([$mapping->id => ['action' => 'exclude']]);

        expect($result)->toMatchArray(['excluded' => 1, 'reclassified' => 1])
            ->and($mapping->refresh()->status)->toBe(MappingStatus::Excluded)
            ->and($mapping->theme)->toBeNull()
            ->and(Article::where('guid', 'vertige:44')->value('in_excluded_category'))->toBeTrue()
            ->and(selectedTitles())->not->toContain('Soutenez-nous avant la fin de l’année');

        app(MappingReview::class)->apply([$mapping->id => ['action' => 'ignore']]);
        expect(Article::where('guid', 'vertige:44')->value('in_excluded_category'))->toBeFalse()
            ->and(selectedTitles())->toContain('Soutenez-nous avant la fin de l’année');
    });

    it('marque dès la collecte un nouvel article de cette catégorie', function (): void {
        $feed = vertigeFeed();
        CategoryMapping::create([
            'media_id' => $feed->media_id, 'value' => 'Vertige vous parle', 'normalized_value' => (new Normalizer)->normalize('Vertige vous parle'),
            'theme' => null, 'status' => MappingStatus::Excluded, 'articles_count' => 0,
        ]);
        app(ArticleClassifier::class)->forget();

        app(FeedCollector::class)->collect($feed);

        expect(Article::where('guid', 'vertige:44')->value('in_excluded_category'))->toBeTrue()
            ->and(Article::where('guid', 'vertige:44')->first()?->themes()->count())->toBeGreaterThan(0); // rangée par ses mots ou le thème du média
    });
});

describe('Chemins exclus d’un flux', function (): void {
    it('ne collecte pas les articles dont l’adresse commence par un chemin exclu', function (): void {
        $feed = vertigeFeed(['excluded_paths' => ['/en/']]);

        $result = app(FeedCollector::class)->collect($feed);

        expect($result->newCount)->toBe(3)
            ->and($result->itemsCount)->toBe(3)
            ->and(Article::where('guid', 'vertige:42:en')->exists())->toBeFalse()
            ->and(Article::where('guid', 'vertige:42')->exists())->toBeTrue()
            ->and($feed->fetches()->sole()->items_count)->toBe(3);
    });
});

it('n’envoie plus dans les lettres les articles d’un flux passé hors lettres', function (): void {
    $feed = vertigeFeed();
    app(FeedCollector::class)->collect($feed);
    expect(selectedTitles())->toContain('La crue monte à Nantes');

    app(FeedEditor::class)->update($feed, ['outside_letters' => true]);

    expect(selectedTitles())->toBe([]);
});

describe('Dépêches d’agence (ADR 040)', function (): void {
    function wireFeed(string $firstAuthor = '<dc:creator>Agence France Presse (AFP)</dc:creator>'): string
    {
        $item = static fn (string $guid, string $title, string $author, string $excerpt): string => "<item><title>{$title}</title><link>https://vertige.example/{$guid}/</link><guid isPermaLink=\"false\">{$guid}</guid><pubDate>Sun, 06 Dec 2026 08:00:00 +0000</pubDate><category>Écologie</category>{$author}<description>{$excerpt}</description></item>";

        return '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0" xmlns:dc="http://purl.org/dc/elements/1.1/"><channel><title>Vertige</title><link>https://vertige.example/</link>'
            .$item('d1', 'Le budget adopté au Sénat', $firstAuthor, 'Le Sénat a adopté le budget.')
            .$item('d2', 'Grève générale en Espagne', '<dc:creator>Redaction</dc:creator>', 'Madrid (AFP) – Les salariés espagnols sont appelés à la grève.')
            .$item('d3', 'La crue de la Loire racontée par ses riverains', '<dc:creator>Camille Martin</dc:creator>', 'Un reportage.')
            .'</channel></rss>';
    }

    function wireMediaFeed(): Feed
    {
        $media = Media::create(['slug' => 'vertige', 'name' => 'Vertige', 'website_url' => 'https://vertige.example/']);
        $media->themes()->create(['theme' => 'ecologie-et-climat', 'rank' => 1]);

        return $media->feeds()->create(['url' => 'https://vertige.example/depeches.xml'])->refresh();
    }

    it('garde l’auteur, marque les dépêches et les tient hors des lettres', function (): void {
        Http::fake(['https://vertige.example/depeches.xml' => Http::response(wireFeed(), 200, ['Content-Type' => 'application/rss+xml'])]);
        app(FeedCollector::class)->collect(wireMediaFeed());

        expect(Article::where('guid', 'd1')->value('author'))->toBe('Agence France Presse (AFP)')
            ->and(Article::where('guid', 'd1')->value('is_wire'))->toBeTrue()
            ->and(Article::where('guid', 'd2')->value('is_wire'))->toBeTrue()
            ->and(Article::where('guid', 'd3')->value('is_wire'))->toBeFalse()
            ->and(selectedTitles())->toBe(['La crue de la Loire racontée par ses riverains']);
    });

    it('donne son auteur à un article déjà collecté sans auteur, et le reclasse', function (): void {
        Http::fake(['https://vertige.example/depeches.xml' => Http::sequence()
            ->push(wireFeed(''), 200, ['Content-Type' => 'application/rss+xml'])
            ->push(wireFeed(), 200, ['Content-Type' => 'application/rss+xml'])]);
        $feed = wireMediaFeed();
        app(FeedCollector::class)->collect($feed);
        expect(Article::where('guid', 'd1')->value('author'))->toBeNull()
            ->and(Article::where('guid', 'd1')->value('is_wire'))->toBeFalse();

        app(FeedCollector::class)->collect($feed->refresh());

        expect(Article::where('guid', 'd1')->value('author'))->toBe('Agence France Presse (AFP)')
            ->and(Article::where('guid', 'd1')->value('is_wire'))->toBeTrue();
    });
});
