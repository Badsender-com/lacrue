<?php

declare(strict_types=1);

use App\Domain\Feeds\Diagnostic\Criterion;
use App\Domain\Feeds\Diagnostic\DiagnosticStatus;
use App\Domain\Feeds\Diagnostic\MediaDiagnostic;
use App\Domain\Media\FollowUp;
use App\Enums\AuditStatus;
use App\Enums\FollowStatus;
use App\Enums\MappingStatus;
use App\Enums\ThemeSource;
use App\Models\Article;
use App\Models\CategoryMapping;
use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->media = Media::create(['slug' => 'multi', 'name' => 'Multi', 'website_url' => 'https://multi.example', 'follow_status' => 'to_follow']);
});

function healthyObservation(): array
{
    return ['items' => 10, 'withGuid' => 10, 'withCategories' => 8, 'distinctCategories' => 5, 'withImage' => 10, 'hasEtag' => true, 'largestSameDate' => 1];
}

it('reprend un média dès qu’un de ses flux marche, même si le premier est cassé', function (): void {
    // Premier flux ajouté : désactivé, cassé à l'audit. Second : actif et sain.
    $this->media->feeds()->create(['url' => 'https://multi.example/ancien', 'is_active' => false, 'audit_status' => AuditStatus::Broken, 'consecutive_errors' => 3, 'last_http_status' => 404]);
    $good = $this->media->feeds()->create(['url' => 'https://multi.example/feed', 'is_active' => true, 'last_fetched_at' => now(), 'last_published_at' => now()->subDay(), 'observation' => healthyObservation()]);

    $diagnosis = app(MediaDiagnostic::class);
    $best = $diagnosis->best($diagnosis->perFeed($this->media->fresh()), $this->media);

    expect($best['feed']->id)->toBe($good->id)
        ->and($best['diagnostic']->status)->not->toBe(DiagnosticStatus::NotIncluded);

    app(FollowUp::class)->refreshOne($this->media->fresh());
    expect($this->media->fresh()->follow_status)->toBe(FollowStatus::Included);
});

it('choisit, parmi les flux actifs, celui qui va le mieux', function (): void {
    $this->media->feeds()->create(['url' => 'https://multi.example/panne', 'is_active' => true, 'consecutive_errors' => 5, 'last_http_status' => 500, 'last_fetched_at' => now()]);
    $good = $this->media->feeds()->create(['url' => 'https://multi.example/feed', 'is_active' => true, 'last_fetched_at' => now(), 'last_published_at' => now()->subDay(), 'observation' => healthyObservation()]);

    $diagnosis = app(MediaDiagnostic::class);

    expect($diagnosis->best($diagnosis->perFeed($this->media), $this->media)['feed']->id)->toBe($good->id);
});

it('dit qu’un média sans flux n’en a pas', function (): void {
    expect(app(MediaDiagnostic::class)->diagnose($this->media)->mainReason?->key)->toBe('feed');
});

it('publie sur la fiche un diagnostic par flux, et les règles de catégories, sans nom', function (): void {
    $this->media->feeds()->create(['url' => 'https://multi.example/feed', 'is_active' => true, 'last_fetched_at' => now(), 'last_published_at' => now()->subDay(), 'observation' => healthyObservation()]);
    $this->media->feeds()->create(['url' => 'https://multi.example/podcast', 'default_format' => 'podcast', 'is_active' => true]);
    CategoryMapping::create(['media_id' => $this->media->id, 'value' => 'Écologie', 'normalized_value' => 'ecologie', 'theme' => 'ecologie-et-climat', 'status' => MappingStatus::Validated, 'articles_count' => 42, 'validated_by' => 'Camille Secret']);
    CategoryMapping::create(['media_id' => $this->media->id, 'value' => 'Agenda', 'normalized_value' => 'agenda', 'theme' => null, 'status' => MappingStatus::Rejected, 'articles_count' => 12]);
    CategoryMapping::create(['media_id' => $this->media->id, 'value' => 'Monde', 'normalized_value' => 'monde', 'theme' => 'international', 'status' => MappingStatus::Proposed, 'articles_count' => 3]);

    $this->get('/medias/multi')->assertOk()
        ->assertSee('Multi a 2 flux')
        ->assertSeeInOrder(['Articles', 'multi.example/feed', 'Podcast', 'multi.example/podcast'])
        ->assertDontSee('Relevé technique')
        ->assertSeeInOrder(['Rangement des articles de Multi par catégorie', 'Écologie', 'Écologie et climat', '42', 'Agenda', 'Ignorée', '12', '1 catégorie en attente d’examen', 'Monde', '3'])
        ->assertDontSee('Camille Secret');
});

it('dit qu’un média sans catégorie est rangé d’après ses mots', function (): void {
    $this->get('/medias/multi')->assertOk()->assertSee('Nous n’avons relevé aucune catégorie dans les articles de Multi');
});

it('mesure en base l’usage réel des rubriques : en attente, puis utilisées une fois validées', function (): void {
    $feed = $this->media->feeds()->create(['url' => 'https://multi.example/feed', 'is_active' => true, 'last_fetched_at' => now(), 'last_published_at' => now()->subDay(), 'observation' => healthyObservation()]);
    $mapping = CategoryMapping::create(['media_id' => $this->media->id, 'value' => 'Écologie', 'normalized_value' => 'ecologie', 'theme' => 'ecologie-et-climat', 'status' => MappingStatus::Proposed, 'articles_count' => 4]);
    $articles = [];
    foreach (range(1, 4) as $i) {
        $a = Article::create(['media_id' => $this->media->id, 'feed_id' => $feed->id, 'guid' => "g{$i}", 'url' => "https://multi.example/{$i}", 'title' => "Article {$i}", 'first_seen_at' => now()->subDays($i)]);
        $a->categories()->create(['value' => 'Écologie', 'normalized_value' => 'ecologie']);
        $articles[] = $a;
    }
    $categories = fn (): Criterion => collect(app(MediaDiagnostic::class)->diagnose($this->media->fresh())->criteria)->firstWhere('key', 'categories');

    expect($categories()->outcome)->toBe('pending_review');

    $mapping->update(['status' => MappingStatus::Validated]);
    foreach ($articles as $a) {
        $a->themes()->create(['theme' => 'ecologie-et-climat', 'source' => ThemeSource::Category, 'weight' => 1]);
    }

    expect($categories()->outcome)->toBe('ok');
});

it('voit des mots-clés éparpillés quand aucune rubrique ne revient', function (): void {
    $feed = $this->media->feeds()->create(['url' => 'https://multi.example/feed', 'is_active' => true, 'last_fetched_at' => now(), 'last_published_at' => now()->subDay(), 'observation' => healthyObservation()]);
    foreach (range(1, 4) as $i) {
        $a = Article::create(['media_id' => $this->media->id, 'feed_id' => $feed->id, 'guid' => "g{$i}", 'url' => "https://multi.example/{$i}", 'title' => "Article {$i}", 'first_seen_at' => now()->subDays($i)]);
        $a->categories()->create(['value' => "Mot {$i}", 'normalized_value' => "mot {$i}"]);
        CategoryMapping::create(['media_id' => $this->media->id, 'value' => "Mot {$i}", 'normalized_value' => "mot {$i}", 'status' => MappingStatus::Proposed, 'articles_count' => 1]);
    }

    expect(collect(app(MediaDiagnostic::class)->diagnose($this->media->fresh())->criteria)->firstWhere('key', 'categories')->outcome)->toBe('scattered');
});

it('ne compte pas comme relu un article dont une rubrique précise attend encore', function (): void {
    $feed = $this->media->feeds()->create(['url' => 'https://multi.example/feed', 'is_active' => true, 'last_fetched_at' => now(), 'last_published_at' => now()->subDay(), 'observation' => healthyObservation()]);
    CategoryMapping::create(['media_id' => $this->media->id, 'value' => 'Actualités', 'normalized_value' => 'actualites', 'status' => MappingStatus::Rejected, 'articles_count' => 4]);
    CategoryMapping::create(['media_id' => $this->media->id, 'value' => 'Écologie', 'normalized_value' => 'ecologie', 'theme' => 'ecologie-et-climat', 'status' => MappingStatus::Proposed, 'articles_count' => 4]);
    foreach (range(1, 4) as $i) {
        $a = Article::create(['media_id' => $this->media->id, 'feed_id' => $feed->id, 'guid' => "g{$i}", 'url' => "https://multi.example/{$i}", 'title' => "Article {$i}", 'first_seen_at' => now()->subDays($i)]);
        $a->categories()->create(['value' => 'Actualités', 'normalized_value' => 'actualites']);
        $a->categories()->create(['value' => 'Écologie', 'normalized_value' => 'ecologie']);
    }

    expect(collect(app(MediaDiagnostic::class)->diagnose($this->media->fresh())->criteria)->firstWhere('key', 'categories')->outcome)->toBe('pending_review');
});

it('prend la note du flux du média plutôt que celle de sa chaîne YouTube, tant qu’il est repris', function (): void {
    // Flux du média : repris, mais sans catégories ni images. Chaîne YouTube : toujours bien notée.
    $own = $this->media->feeds()->create(['url' => 'https://multi.example/feed', 'is_active' => true, 'last_fetched_at' => now(), 'last_published_at' => now()->subDay(), 'observation' => ['items' => 10, 'withGuid' => 10, 'withCategories' => 0, 'distinctCategories' => 0, 'withImage' => 0, 'hasEtag' => false, 'largestSameDate' => 1]]);
    $this->media->feeds()->create(['url' => 'https://www.youtube.com/feeds/videos.xml?channel_id=UC123', 'default_format' => 'video', 'is_active' => true, 'last_fetched_at' => now(), 'last_published_at' => now()->subDay(), 'observation' => healthyObservation()]);

    $diagnosis = app(MediaDiagnostic::class);
    $best = $diagnosis->best($diagnosis->perFeed($this->media->fresh()), $this->media);

    expect($best['feed']->id)->toBe($own->id)
        ->and($best['diagnostic']->status)->not->toBe(DiagnosticStatus::NotIncluded);
});

it('prend la chaîne YouTube quand le flux du média n’est pas repris', function (): void {
    $this->media->feeds()->create(['url' => 'https://multi.example/panne', 'is_active' => true, 'consecutive_errors' => 5, 'last_http_status' => 500, 'last_fetched_at' => now()]);
    $youtube = $this->media->feeds()->create(['url' => 'https://www.youtube.com/feeds/videos.xml?channel_id=UC123', 'default_format' => 'video', 'is_active' => true, 'last_fetched_at' => now(), 'last_published_at' => now()->subDay(), 'observation' => healthyObservation()]);

    $diagnosis = app(MediaDiagnostic::class);

    expect($diagnosis->best($diagnosis->perFeed($this->media->fresh()), $this->media)['feed']->id)->toBe($youtube->id);
});
