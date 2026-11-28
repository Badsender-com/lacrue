<?php

declare(strict_types=1);

use App\Domain\Classification\MappingReview;
use App\Domain\Feeds\FeedCollector;
use App\Enums\MappingStatus;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\CategoryMapping;
use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

const SECTIONS_FEED = 'https://radio-vallees.example/feed/';

function sectionsFeedBody(): string
{
    return <<<'XML'
    <?xml version="1.0" encoding="UTF-8"?>
    <rss version="2.0"><channel><title>Radio des vallées</title><link>https://radio-vallees.example/</link>
    <item><title>Un rire à contretemps</title><link>https://radio-vallees.example/penser-les-luttes/un-rire-a-contretemps</link><guid>a1</guid><pubDate>Sat, 21 Nov 2026 07:00:00 GMT</pubDate><category>Monde</category></item>
    <item><title>Une saison au jardin</title><link>https://radio-vallees.example/monde/2026/une-saison-au-jardin</link><guid>a2</guid><pubDate>Sat, 21 Nov 2026 08:00:00 GMT</pubDate><category>Monde</category></item>
    </channel></rss>
    XML;
}

function sectionsMedia(): Media
{
    $media = Media::create(['slug' => 'radio-vallees', 'name' => 'Radio des vallées', 'website_url' => 'https://radio-vallees.example/']);
    $media->themes()->create(['theme' => 'culture-et-idees', 'rank' => 1]);
    $media->feeds()->create(['url' => SECTIONS_FEED]);

    return $media;
}

it('enregistre les rubriques de l’adresse à côté des catégories du flux, sans doublon', function (): void {
    Http::fake([SECTIONS_FEED => Http::response(sectionsFeedBody(), 200)]);
    $media = sectionsMedia();

    app(FeedCollector::class)->collect($media->feeds()->sole());

    $rows = fn (string $guid): array => Article::where('guid', $guid)->sole()->categories()->orderBy('id')->get()
        ->map(fn (ArticleCategory $c): string => "{$c->origin} {$c->value}")->all();

    expect($rows('a1'))->toBe(['feed Monde', 'url /penser-les-luttes/'])
        ->and($rows('a2'))->toBe(['feed Monde']); // « /monde/ » répète la catégorie du flux, « 2026 » n'est pas une rubrique
});

it('ne range pas un article par les mots de sa rubrique d’adresse, mais par sa correspondance une fois validée', function (): void {
    Http::fake([SECTIONS_FEED => Http::response(sectionsFeedBody(), 200)]);
    $media = sectionsMedia();

    app(FeedCollector::class)->collect($media->feeds()->sole());

    $article = Article::where('guid', 'a1')->sole();
    $mapping = CategoryMapping::where('media_id', $media->id)->where('normalized_value', 'penser les luttes')->sole();

    expect($article->themes()->pluck('theme')->all())->toBe(['culture-et-idees']) // thème du média : « luttes » n'est pas lu comme un mot
        ->and($mapping->status)->toBe(MappingStatus::Proposed)
        ->and($mapping->value)->toBe('/penser-les-luttes/')
        ->and($mapping->theme)->toBe('luttes-et-mouvements'); // suggestion du dictionnaire, à valider

    app(MappingReview::class)->apply([$mapping->id => ['action' => 'validate', 'theme' => 'luttes-et-mouvements']]);

    expect($article->themes()->get()->map(fn ($t) => $t->theme.' / '.$t->source->value)->all())->toBe(['luttes-et-mouvements / category']);
});

it('ajoute les rubriques d’adresse aux articles déjà en base, une seule fois', function (): void {
    $media = sectionsMedia();
    $article = Article::create(['media_id' => $media->id, 'feed_id' => $media->feeds()->sole()->id, 'guid' => 'b1', 'url' => 'https://radio-vallees.example/monde/asie/le-titre', 'title' => 'Le titre', 'first_seen_at' => now()]);
    $article->categories()->create(['value' => 'Monde', 'normalized_value' => 'monde']);

    $migration = require database_path('migrations/2026_11_26_000027_add_origin_to_article_categories.php');
    $migration->up();
    $migration->up();

    expect(DB::table('article_categories')->where('article_id', $article->id)->orderBy('id')->get()->map(fn ($c): string => "{$c->origin} {$c->value}")->all())
        ->toBe(['feed Monde', 'url /asie/']);
});
