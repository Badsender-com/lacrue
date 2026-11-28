<?php

declare(strict_types=1);

use App\Domain\Classification\ArticleClassifier;
use App\Domain\Classification\Normalizer;
use App\Domain\Feeds\FeedCollector;
use App\Enums\MappingStatus;
use App\Enums\PaywallStatus;
use App\Models\Article;
use App\Models\CategoryMapping;
use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function localMedia(): Media
{
    $media = Media::create(['slug' => 'courrier', 'name' => 'Le Courrier', 'website_url' => 'https://courrier-vallees.example/', 'region' => 'auvergne-rhone-alpes', 'paywall_status' => PaywallStatus::Free]);
    $media->themes()->create(['theme' => 'luttes-et-mouvements', 'rank' => 1]);

    return $media;
}

function storedArticle(Media $media, string $title, array $categories = [], string $url = 'https://courrier-vallees.example/a'): Article
{
    $feed = $media->feeds()->first() ?? $media->feeds()->create(['url' => 'https://courrier-vallees.example/feed/']);
    $article = Article::create(['media_id' => $media->id, 'feed_id' => $feed->id, 'guid' => md5($title), 'url' => $url, 'title' => $title, 'first_seen_at' => now()]);
    foreach ($categories as $value) {
        $article->categories()->create(['value' => $value, 'normalized_value' => (new Normalizer)->normalize($value)]);
    }

    return $article;
}

it('enregistre chaque thème avec sa source, et les régions', function (): void {
    $media = localMedia();
    CategoryMapping::create(['media_id' => $media->id, 'value' => 'Climat', 'normalized_value' => 'climat', 'theme' => 'ecologie-et-climat', 'status' => MappingStatus::Validated]);
    $article = storedArticle($media, 'Grève à Lyon', ['Climat']);

    app(ArticleClassifier::class)->classify([$article]);

    expect($article->themes()->orderBy('theme')->get(['theme', 'source'])->map(fn ($t) => $t->theme.' / '.$t->source->value)->all())
        ->toBe(['ecologie-et-climat / category', 'social-et-travail / keywords']) // catégorie validée et mot du titre (« grève ») ensemble, sans le thème du média (ADR 024)
        ->and($article->places()->pluck('region')->all())->toBe(['auvergne-rhone-alpes'])
        ->and($article->refresh()->paywalled->value)->toBe('no');
});

it('crée une correspondance proposée pour une catégorie inconnue, une seule fois', function (): void {
    $media = localMedia();

    app(ArticleClassifier::class)->classify([
        storedArticle($media, 'Premier', ['Violences policières']),
        storedArticle($media, 'Second', ['Violences policières']),
    ]);

    $mapping = CategoryMapping::sole();
    expect($mapping->status)->toBe(MappingStatus::Proposed)
        ->and($mapping->theme)->toBe('justice-police-et-libertes')
        ->and($mapping->value)->toBe('Violences policières');
});

it('remplace le classement précédent quand on reclasse', function (): void {
    $media = localMedia();
    $article = storedArticle($media, 'Nouvelles du mois');
    app(ArticleClassifier::class)->classify([$article]);
    expect($article->themes()->pluck('theme')->all())->toBe(['luttes-et-mouvements']);

    $media->themes()->delete();
    $media->themes()->create(['theme' => 'culture-et-idees', 'rank' => 1]);
    $this->artisan('lacrue:classify', ['--all' => true])->assertSuccessful()->expectsOutputToContain('1 articles classés');

    expect($article->themes()->pluck('theme')->all())->toBe(['culture-et-idees']);
});

it('range d’après les mots quand aucune catégorie validée ne le fait, puis d’après le média en dernier recours', function (): void {
    $media = localMedia();
    CategoryMapping::create(['media_id' => $media->id, 'value' => 'Actualités', 'normalized_value' => 'actualites', 'theme' => null, 'status' => MappingStatus::Rejected]);
    $byWords = storedArticle($media, 'Grève à Lyon', ['Actualités']);   // catégorie ignorée : les mots décident
    $byMedia = storedArticle($media, 'Nouvelles du mois', ['Actualités']); // ni catégorie ni mot : le thème du média

    app(ArticleClassifier::class)->classify([$byWords, $byMedia]);

    $sources = fn ($a) => $a->themes()->orderBy('theme')->get(['theme', 'source'])->map(fn ($t) => $t->theme.' / '.$t->source->value)->all();
    expect($sources($byWords))->toBe(['social-et-travail / keywords'])
        ->and($sources($byMedia))->toBe(['luttes-et-mouvements / media_default']);
});

it('ne classe sans option que les articles jamais classés', function (): void {
    $media = localMedia();
    $done = storedArticle($media, 'Déjà classé');
    app(ArticleClassifier::class)->classify([$done]);
    storedArticle($media, 'Nouveau');

    $this->artisan('lacrue:classify')->assertSuccessful()->expectsOutputToContain('1 articles classés');
});

it('classe les articles dès la collecte', function (): void {
    Http::preventStrayRequests();
    Http::fake(['https://courrier-vallees.example/feed/' => Http::response(feedFixture('wordpress.xml'))]);
    $media = localMedia();
    $feed = $media->feeds()->create(['url' => 'https://courrier-vallees.example/feed/'])->refresh();

    app(FeedCollector::class)->collect($feed);

    $podcast = Article::where('title', 'like', 'Podcast%')->sole();
    expect(Article::doesntHave('themes')->count())->toBe(0)
        ->and(CategoryMapping::where('normalized_value', 'greve')->exists())->toBeTrue()
        ->and(CategoryMapping::where('normalized_value', 'non classe')->exists())->toBeFalse()
        ->and($podcast->format->value)->toBe('podcast');
});

it('met à jour le nombre d’articles des correspondances après la collecte', function (): void {
    $media = localMedia();
    $mapping = CategoryMapping::create(['media_id' => $media->id, 'value' => 'Social', 'normalized_value' => 'social', 'status' => MappingStatus::Proposed, 'articles_count' => 1]);
    storedArticle($media, 'A', ['Social']);
    storedArticle($media, 'B', ['Social']);
    storedArticle($media, 'C', ['Social']);

    $this->artisan('lacrue:classify')->assertSuccessful();

    expect($mapping->refresh()->articles_count)->toBe(3);
});

it('reclasse à l’essai sans rien enregistrer, et dit ce qui changerait', function (): void {
    $media = localMedia();
    $article = storedArticle($media, 'Nouvelles du mois');
    app(ArticleClassifier::class)->classify([$article]);

    $media->themes()->delete();
    $media->themes()->create(['theme' => 'culture-et-idees', 'rank' => 1]);
    $this->artisan('lacrue:classify', ['--all' => true, '--dry-run' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('Essai : 1 articles sur 1 changeraient de thèmes')
        ->expectsOutputToContain('rien n’est enregistré');

    expect($article->themes()->pluck('theme')->all())->toBe(['luttes-et-mouvements']);
});
