<?php

declare(strict_types=1);

use App\Domain\Classification\Normalizer;
use App\Enums\MappingStatus;
use App\Models\Article;
use App\Models\CategoryMapping;
use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->actingAs(adminUser());

    $this->media = Media::create(['slug' => 'basta', 'name' => 'Basta!', 'website_url' => 'https://basta.example/']);
    $this->other = Media::create(['slug' => 'cqfd', 'name' => 'CQFD', 'website_url' => 'https://cqfd.example/']);
});

function mapping(Media $media, string $value, ?string $theme, int $count, MappingStatus $status = MappingStatus::Proposed): CategoryMapping
{
    return CategoryMapping::create([
        'media_id' => $media->id, 'value' => $value,
        'normalized_value' => (new Normalizer)->normalize($value),
        'theme' => $theme, 'status' => $status, 'articles_count' => $count,
    ]);
}

function articleWithCategory(Media $media, string $category): Article
{
    $feed = $media->feeds()->first() ?? $media->feeds()->create(['url' => "https://{$media->slug}.example/feed"]);
    $article = Article::create(['media_id' => $media->id, 'feed_id' => $feed->id, 'guid' => uniqid(), 'url' => "https://{$media->slug}.example/a", 'title' => 'Un titre neutre', 'first_seen_at' => now()]);
    $article->categories()->create(['value' => $category, 'normalized_value' => (new Normalizer)->normalize($category)]);

    return $article;
}

it('liste les correspondances proposées, les plus fréquentes d’abord, avec leur suggestion', function (): void {
    mapping($this->media, 'Rare', null, 2);
    mapping($this->media, 'Climat', 'ecologie-et-climat', 40);
    mapping($this->other, 'Prisons', 'justice-police-et-libertes', 12);
    mapping($this->media, 'Déjà validée', 'sante', 99, MappingStatus::Validated);
    articleWithCategory($this->media, 'Climat');

    $this->get('/admin/correspondances')
        ->assertOk()
        ->assertSeeInOrder(['Climat', 'Prisons', 'Rare'])
        ->assertDontSee('Déjà validée')
        ->assertSee('Un titre neutre')
        ->assertSee('<option value="ecologie-et-climat" selected', false);
});

it('filtre par média et par présence d’une suggestion', function (): void {
    mapping($this->media, 'Climat', 'ecologie-et-climat', 40);
    mapping($this->media, 'Rare', null, 2);
    mapping($this->other, 'Prisons', 'justice-police-et-libertes', 12);

    $this->get('/admin/correspondances?media='.$this->media->id)->assertSee('Climat')->assertDontSee('Prisons');
    $this->get('/admin/correspondances?filtre=sans-suggestion')->assertSee('Rare')->assertDontSee('Climat');
});

it('enregistre d’un coup validations, écarts et lignes laissées', function (): void {
    $climat = mapping($this->media, 'Climat', 'ecologie-et-climat', 40);
    $societe = mapping($this->media, 'Société', null, 20);
    $blog = mapping($this->media, 'Lulu en pdf', null, 10);
    $later = mapping($this->media, 'Plus tard', null, 5);

    $this->post('/admin/correspondances', ['decisions' => [
        $climat->id => ['action' => 'validate', 'theme' => 'ecologie-et-climat'],
        $societe->id => ['action' => 'validate', 'theme' => 'social-et-travail'],
        $blog->id => ['action' => 'ignore', 'theme' => ''],
        $later->id => ['action' => 'keep', 'theme' => ''],
    ]])->assertRedirect()->assertSessionHas('status');

    expect($climat->refresh()->status)->toBe(MappingStatus::Validated)
        ->and($climat->validated_by)->toBe('administration')
        ->and($climat->validated_at)->not->toBeNull()
        ->and($societe->refresh()->theme)->toBe('social-et-travail')
        ->and($blog->refresh()->status)->toBe(MappingStatus::Rejected)
        ->and($blog->theme)->toBeNull()
        ->and($later->refresh()->status)->toBe(MappingStatus::Proposed);
});

it('reclasse aussitôt les articles concernés', function (): void {
    $climat = mapping($this->media, 'Climat', 'ecologie-et-climat', 1);
    $article = articleWithCategory($this->media, 'Climat');
    $elsewhere = articleWithCategory($this->other, 'Climat');

    $this->post('/admin/correspondances', ['decisions' => [$climat->id => ['action' => 'validate', 'theme' => 'ecologie-et-climat']]])
        ->assertSessionHas('status', '1 validées, 0 écartées ; 1 articles reclassés.');

    expect($article->themes()->where('source', 'category')->pluck('theme')->all())->toBe(['ecologie-et-climat'])
        ->and($elsewhere->themes()->where('source', 'category')->count())->toBe(0);
});

it('refuse une validation sans thème ou avec un thème inconnu, sans rien enregistrer', function (array $decision): void {
    $climat = mapping($this->media, 'Climat', null, 1);
    $other = mapping($this->media, 'Autre', null, 1);

    $this->post('/admin/correspondances', ['decisions' => [
        $other->id => ['action' => 'ignore'],
        $climat->id => $decision,
    ]])->assertSessionHasErrors();

    expect($climat->refresh()->status)->toBe(MappingStatus::Proposed)
        ->and($other->refresh()->status)->toBe(MappingStatus::Proposed);
})->with([
    'sans thème' => [['action' => 'validate', 'theme' => '']],
    'thème inconnu' => [['action' => 'validate', 'theme' => 'astrologie']],
    'action inconnue' => [['action' => 'supprimer']],
]);

it('valide toutes les suggestions d’un média en lot', function (): void {
    $a = mapping($this->media, 'Climat', 'ecologie-et-climat', 3);
    $b = mapping($this->media, 'Prisons', 'justice-police-et-libertes', 2);
    $none = mapping($this->media, 'Divers', null, 9);
    $other = mapping($this->other, 'Climat', 'ecologie-et-climat', 9);

    $this->get('/admin/correspondances?media='.$this->media->id)->assertSee('2 correspondances ont un thème suggéré');
    $this->post('/admin/correspondances/media/'.$this->media->id)->assertSessionHas('status');

    expect($a->refresh()->status)->toBe(MappingStatus::Validated)
        ->and($b->refresh()->status)->toBe(MappingStatus::Validated)
        ->and($none->refresh()->status)->toBe(MappingStatus::Proposed)
        ->and($other->refresh()->status)->toBe(MappingStatus::Proposed);
});

it('pagine par 50', function (): void {
    foreach (range(1, 55) as $i) {
        mapping($this->media, "Valeur {$i}", null, 100 - $i);
    }

    $this->get('/admin/correspondances')->assertSee('Page 1 sur 2')->assertSee('Valeur 50')->assertDontSee('Valeur 51<');
});

it('est protégée par le mot de passe', function (): void {
    $this->app['auth']->forgetGuards();
    $this->get('/admin/correspondances')->assertRedirect('/admin/login');
    $this->post('/admin/correspondances/media/'.$this->media->id)->assertRedirect('/admin/login');
});
