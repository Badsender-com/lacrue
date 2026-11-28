<?php

declare(strict_types=1);

use App\Domain\Mail\EditionUrls;
use App\Domain\Mail\EditionViewFactory;
use App\Domain\Selection\ComposedEdition;
use App\Domain\Selection\EditionBuilder;
use App\Domain\Selection\ReaderSettings;
use App\Enums\Frequency;
use App\Enums\ThemeSource;
use App\Mail\EditionMail;
use App\Models\Article;
use App\Models\ImageCopy;
use App\Models\Media;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

require_once __DIR__.'/../../Unit/Images/fixtures.php';

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config(['app.url' => 'https://lacrue.media']);
    $this->now = CarbonImmutable::parse('2026-11-21 06:00:00', 'UTC');
    $this->travelTo($this->now);
    foreach (['basta' => 'Basta!', 'reporterre' => 'Reporterre', 'postillon' => 'Le Postillon', 'splann' => 'Splann'] as $slug => $name) {
        $media = Media::create(['slug' => $slug, 'name' => $name, 'website_url' => "https://{$slug}.example/", 'follow_status' => 'included',
            'logo_url' => "https://{$slug}.example/logo.png", 'has_newsletter' => true, 'newsletter_url' => "https://{$slug}.example/lettre"]);
        $feed = $media->feeds()->create(['url' => "https://{$slug}.example/feed"]);
        foreach (range(1, 3) as $i) {
            $article = Article::create([
                'media_id' => $media->id, 'feed_id' => $feed->id, 'guid' => "{$slug}-{$i}", 'url' => "https://{$slug}.example/article-{$i}",
                'title' => "Article {$i} de {$name}", 'excerpt' => 'Un extrait court.', 'image_url' => "https://cdn.{$slug}.example/images/{$i}.jpg",
                'published_at' => $this->now->subHours($i + 1), 'first_seen_at' => $this->now->subHours($i),
            ]);
            $article->themes()->create(['theme' => 'sante', 'source' => ThemeSource::MediaDefault, 'weight' => 1]);
        }
    }
    $this->settings = new ReaderSettings(Frequency::Daily, ['sante'], [], [], [], false, false, 20);
});

function composeEdition(): ComposedEdition
{
    return app(EditionBuilder::class)->build(test()->settings, test()->now);
}

function renderEdition(ComposedEdition $edition): string
{
    $urls = new EditionUrls('https://lacrue.media/preferences/cle', 'https://lacrue.media/preferences/cle#pause', 'https://lacrue.media/desinscription/signe',
        'https://lacrue.media/medias', 'https://lacrue.media/la-regle');
    $view = app(EditionViewFactory::class)->make($edition, test()->settings, $urls, test()->now, ['07:00']);

    return EditionMail::renderHtml($view);
}

/** Toutes les adresses de ressources chargées par la lettre (src, background, url(), srcset). */
function loadedResources(string $html): array
{
    preg_match_all('/\b(?:src|background|poster|srcset)\s*=\s*["\']([^"\']+)["\']/i', $html, $attributes);
    preg_match_all('/url\(\s*["\']?([^"\')]+)["\']?\s*\)/i', $html, $css);

    // Le logo et les polices de l'instance (mêmes adresses pour tous) ne sont pas des images d'articles.
    return array_values(array_filter([...$attributes[1], ...$css[1]],
        static fn (string $url): bool => ! str_starts_with($url, 'https://lacrue.media/img/') && ! str_starts_with($url, 'https://lacrue.media/fonts/')));
}

function copyAllImages(): void
{
    Http::fake(['*' => Http::response(imageFixture('photo-exif-gps.jpg'), 200, ['Content-Type' => 'image/jpeg'])]);
    test()->artisan('lacrue:cache-images')->assertSuccessful();
}

it('ne contient aucune adresse d’image hors du domaine de l’instance, sur une édition complète', function (): void {
    copyAllImages();

    $html = renderEdition(composeEdition());
    $resources = loadedResources($html);

    expect($resources)->not->toBeEmpty();
    foreach ($resources as $url) {
        expect($url)->toStartWith('https://lacrue.media/i/');
    }
    expect($html)->not->toContain('cdn.')->not->toMatch('#https?://(?!lacrue\.media)[^"\'\s>]+\.(?:jpe?g|png|gif|webp|svg)#i');
});

it('n’affiche aucune image tant qu’aucune copie n’est faite, et ne télécharge rien pendant la composition', function (): void {
    Http::fake();

    $html = renderEdition(composeEdition());

    expect(loadedResources($html))->toBe([])->and($html)->not->toContain('cdn.');
    Http::assertNothingSent();
});

it('sert l’image de tête depuis l’instance, et la route rend bien ces octets', function (): void {
    copyAllImages();

    $html = renderEdition(composeEdition());
    preg_match('#src="https://lacrue\.media(/i/[0-9a-f]{64}\.(?:jpg|png))"#', $html, $match);

    expect($match)->not->toBeEmpty();
    $response = $this->get($match[1]);
    $response->assertOk();
    expect(strlen((string) $response->getContent()))->toBeGreaterThan(1000);
});

it('ne change pas la sélection selon que les images ont été copiées ou non', function (): void {
    $before = composeEdition();

    copyAllImages();
    $after = composeEdition();
    ImageCopy::query()->delete();
    $without = composeEdition();

    expect($after->articleIds())->toBe($before->articleIds())
        ->and($after->lead?->id)->toBe($before->lead?->id)
        ->and($without->articleIds())->toBe($before->articleIds())
        ->and($before->lead)->not->toBeNull();
});

it('garde l’image de tête légère et la lettre sous le seuil de coupure de Gmail', function (): void {
    copyAllImages();

    $html = renderEdition(composeEdition());
    $lead = ImageCopy::whereNotNull('content')->where('source_url', 'like', 'https://cdn.%')->firstOrFail();

    expect($lead->size)->toBeLessThan(extension_loaded('gd') ? 150 * 1024 : 300 * 1024)
        ->and(strlen($html))->toBeLessThan(102 * 1024);
});

it('note l’usage d’une copie par l’édition, une fois par jour au plus', function (): void {
    copyAllImages();
    ImageCopy::query()->update(['last_used_at' => $this->now->subDays(30)]);

    renderEdition(composeEdition());

    expect(ImageCopy::where('last_used_at', '>=', $this->now->startOfDay())->count())->toBe(1);
});

it('n’envoie aucune requête vers les médias pendant l’envoi d’une édition', function (): void {
    copyAllImages();
    Http::fake();
    app()->forgetScopedInstances();

    renderEdition(composeEdition());

    Http::assertNothingSent();
    expect(Str::of(renderEdition(composeEdition()))->substrCount('<img'))->toBe(2); // l'image de tête et le logo
});
