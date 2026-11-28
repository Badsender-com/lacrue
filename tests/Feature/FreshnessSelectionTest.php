<?php

declare(strict_types=1);

use App\Domain\Selection\ArticleExposures;
use App\Domain\Selection\EditionBuilder;
use App\Domain\Selection\ReaderSettings;
use App\Enums\Frequency;
use App\Enums\ThemeSource;
use App\Models\Article;
use App\Models\Media;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->media = Media::create(['slug' => 'm', 'name' => 'M', 'website_url' => 'https://m.example', 'follow_status' => 'included']);
    $this->feed = $this->media->feeds()->create(['url' => 'https://m.example/feed']);
    $this->now = CarbonImmutable::parse('2026-11-21 06:00:00', 'UTC');
});

function freshArticle(string $title, ?string $published, string $seen): Article
{
    $article = Article::create([
        'media_id' => test()->media->id, 'feed_id' => test()->feed->id, 'guid' => $title, 'url' => 'https://m.example/'.Str::slug($title),
        'title' => $title, 'published_at' => $published, 'first_seen_at' => $seen,
    ]);
    $article->themes()->create(['theme' => 'sante', 'source' => ThemeSource::MediaDefault, 'weight' => 1]);

    return $article;
}

function settingsFor(Frequency $frequency): ReaderSettings
{
    return new ReaderSettings($frequency, ['sante'], [], [], [], false, false, 20);
}

it('ne garde que les articles de la fenêtre de fraîcheur, selon leur date de publication', function (): void {
    freshArticle('Hier', '2026-11-20 08:00', '2026-11-20 09:00');
    freshArticle('Il y a 5 jours', '2026-11-16 08:00', '2026-11-16 09:00');
    freshArticle('Archive republiée hier', '2026-09-03 08:00', '2026-11-20 09:00');
    freshArticle('Daté dans le futur, vu hier', '2027-01-01 08:00', '2026-11-20 09:00');

    $titles = fn (Frequency $f): array => Article::whereIn('id', app(EditionBuilder::class)->articles(
        app(EditionBuilder::class)->windowStart(settingsFor($f), $this->now), $this->now,
    ) === [] ? [] : array_map(fn ($c) => $c->id, app(EditionBuilder::class)->articles(app(EditionBuilder::class)->windowStart(settingsFor($f), $this->now), $this->now)))->pluck('title')->sort()->values()->all();

    expect($titles(Frequency::Daily))->toBe(['Daté dans le futur, vu hier', 'Hier'])
        ->and($titles(Frequency::Weekly))->toBe(['Daté dans le futur, vu hier', 'Hier', 'Il y a 5 jours']);
});

it('compose une édition sans article déjà paru dans la rubrique quand il y a du neuf', function (): void {
    $old = freshArticle('Paru hier', '2026-11-20 08:00', '2026-11-20 09:00');
    $new = freshArticle('Pas encore paru', '2026-11-19 08:00', '2026-11-19 09:00');
    app(ArticleExposures::class)->record('sante', Frequency::Daily, $this->now->subDay()->toDateTimeImmutable(), [$old->id]);

    $edition = app(EditionBuilder::class)->build(settingsFor(Frequency::Daily), $this->now);

    expect($edition->articleIds())->toBe([$new->id]);
});

it('ne tient compte que des parutions du même rythme et antérieures à l’édition', function (): void {
    $article = freshArticle('Article', '2026-11-20 08:00', '2026-11-20 09:00');
    $exposures = app(ArticleExposures::class);
    $exposures->record('sante', Frequency::Weekly, $this->now->subDay()->toDateTimeImmutable(), [$article->id]);
    $exposures->record('sante', Frequency::Daily, $this->now->toDateTimeImmutable(), [$article->id]); // même édition

    expect($exposures->shownBetween('sante', Frequency::Daily, $this->now->subDays(3)->toDateTimeImmutable(), $this->now->toDateTimeImmutable()))->toBe([]);
});

it('ne sélectionne pas un article déjà collecté dont le lien mène à une machine locale', function (): void {
    $public = freshArticle('Public', '2026-11-20 08:00', '2026-11-20 09:00');
    $local = freshArticle('Local', '2026-11-20 08:00', '2026-11-20 09:00');
    $local->update(['url' => 'http://127.0.0.1:8000/20261120/local']);

    $builder = app(EditionBuilder::class);
    $ids = array_map(fn ($c) => $c->id, $builder->articles($builder->windowStart(settingsFor(Frequency::Daily), $this->now), $this->now));

    expect($ids)->toBe([$public->id]);
});
