<?php

declare(strict_types=1);

use App\Domain\Classification\Normalizer;
use App\Enums\MappingStatus;
use App\Models\AdminChange;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\CategoryMapping;
use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** @param  list<string>  $categories */
function packedArticle(Media $media, string $guid, array $categories, string $origin = ArticleCategory::ORIGIN_FEED): Article
{
    $feed = $media->feeds()->first() ?? $media->feeds()->create(['url' => $media->website_url.'feed']);
    $article = Article::create(['media_id' => $media->id, 'feed_id' => $feed->id, 'guid' => $guid, 'url' => $media->website_url.$guid, 'title' => $guid, 'first_seen_at' => now()]);
    foreach ($categories as $value) {
        $article->categories()->create(['value' => $value, 'normalized_value' => (new Normalizer)->normalize($value), 'origin' => $origin]);
    }

    return $article;
}

function packedMapping(Media $media, string $value, MappingStatus $status, ?string $theme = null): CategoryMapping
{
    return CategoryMapping::create(['media_id' => $media->id, 'value' => $value, 'normalized_value' => (new Normalizer)->normalize($value), 'theme' => $theme, 'status' => $status]);
}

/** @return list<string> */
function categoryValues(Article $article): array
{
    return $article->categories()->orderBy('id')->pluck('value')->all();
}

beforeEach(function (): void {
    $this->mediapart = Media::create(['slug' => 'mediapart', 'name' => 'Mediapart', 'website_url' => 'https://mediapart.example/', 'follow_status' => 'included']);
    $this->spip = Media::create(['slug' => 'pratiques', 'name' => 'Pratiques', 'website_url' => 'https://pratiques.example/', 'follow_status' => 'included']);

    $this->first = packedArticle($this->mediapart, 'un', ['Politique', 'A la Une, Gauche(s), Parti socialiste']);
    $this->second = packedArticle($this->mediapart, 'deux', ['Politique', 'Gauche(s), Climat']);
    $this->kept = packedArticle($this->mediapart, 'trois', ['Grenoble, Santé']);
    $this->other = packedArticle($this->spip, 'quatre', ['Orthophonie, orthophoniste']);

    packedMapping($this->mediapart, 'A la Une, Gauche(s), Parti socialiste', MappingStatus::Proposed, 'politique');
    packedMapping($this->mediapart, 'Gauche(s), Climat', MappingStatus::Proposed);
    packedMapping($this->mediapart, 'Grenoble, Santé', MappingStatus::Validated, 'sante');
    packedMapping($this->mediapart, 'Politique', MappingStatus::Proposed);
    packedMapping($this->spip, 'Orthophonie, orthophoniste', MappingStatus::Proposed);
});

it('n’écrit rien en essai', function (): void {
    $this->artisan('lacrue:split-packed-categories', ['--media' => ['mediapart'], '--dry-run' => true])
        ->expectsOutputToContain('Essai, rien n’est enregistré.')
        ->expectsOutputToContain('mediapart : 2 catégories collées découpées sur 2 articles (5 mots-clés ajoutés), 2 correspondances en attente supprimées.')
        ->assertSuccessful();

    expect(CategoryMapping::count())->toBe(5)
        ->and(categoryValues($this->first))->toBe(['Politique', 'A la Une, Gauche(s), Parti socialiste'])
        ->and(AdminChange::count())->toBe(0);
});

it('découpe les catégories collées du média et supprime ses correspondances en attente qui les portaient', function (): void {
    $this->artisan('lacrue:split-packed-categories', ['--media' => ['mediapart']])
        ->expectsOutputToContain('mediapart : 2 catégories collées découpées sur 2 articles (5 mots-clés ajoutés), 2 correspondances en attente supprimées.')
        ->expectsOutputToContain('mediapart : « Grenoble, Santé » gardée (correspondance validée par l’équipe).')
        ->expectsOutputToContain('lacrue:classify --all')
        ->assertSuccessful();

    expect(categoryValues($this->first))->toBe(['Politique', 'A la Une', 'Gauche(s)', 'Parti socialiste'])
        ->and($this->first->categories()->where('value', 'A la Une')->value('normalized_value'))->toBe('a la une')
        ->and(categoryValues($this->second))->toBe(['Politique', 'Gauche(s)', 'Climat'])
        // Validée par l'équipe : la catégorie et la correspondance restent.
        ->and(categoryValues($this->kept))->toBe(['Grenoble, Santé'])
        ->and(CategoryMapping::where('media_id', $this->mediapart->id)->orderBy('value')->pluck('value')->all())->toBe(['Grenoble, Santé', 'Politique'])
        // Un média qui n'est pas nommé n'est pas touché.
        ->and(categoryValues($this->other))->toBe(['Orthophonie, orthophoniste'])
        ->and(CategoryMapping::where('media_id', $this->spip->id)->count())->toBe(1)
        ->and(AdminChange::where('action', 'mapping.delete-packed')->count())->toBe(1);
});

it('ne change plus rien à la seconde exécution', function (): void {
    $this->artisan('lacrue:split-packed-categories', ['--media' => ['mediapart']])->assertSuccessful();

    $this->artisan('lacrue:split-packed-categories', ['--media' => ['mediapart']])
        ->expectsOutputToContain('mediapart : 0 catégories collées découpées sur 0 articles (0 mots-clés ajoutés), 0 correspondances en attente supprimées.')
        ->assertSuccessful();

    expect(categoryValues($this->first))->toBe(['Politique', 'A la Une', 'Gauche(s)', 'Parti socialiste'])
        ->and(AdminChange::where('action', 'mapping.delete-packed')->count())->toBe(1);
});

it('ne touche pas aux rubriques lues dans l’adresse', function (): void {
    $article = packedArticle($this->mediapart, 'cinq', ['Une, deux'], ArticleCategory::ORIGIN_URL);

    $this->artisan('lacrue:split-packed-categories', ['--media' => ['mediapart']])->assertSuccessful();

    expect(categoryValues($article))->toBe(['Une, deux']);
});

it('exige un média, et refuse un média inconnu sans rien écrire', function (): void {
    $this->artisan('lacrue:split-packed-categories')->expectsOutputToContain('--media=slug')->assertFailed();

    $this->artisan('lacrue:split-packed-categories', ['--media' => ['mediapart', 'inconnu']])
        ->expectsOutputToContain('inconnu : média inconnu.')
        ->assertFailed();

    expect(CategoryMapping::count())->toBe(5);
});
