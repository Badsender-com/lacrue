<?php

declare(strict_types=1);

use App\Enums\PaywallStatus;
use App\Models\Article;
use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->actingAs(adminUser());
});

function namedMedia(string $name, array $themes = [], array $attributes = []): Media
{
    $media = Media::create(['slug' => Str::slug($name), 'name' => $name, 'website_url' => 'https://'.Str::slug($name).'.example/'] + $attributes);
    foreach ($themes as $rank => $theme) {
        $media->themes()->create(['theme' => $theme, 'rank' => $rank + 1]);
    }

    return $media;
}

function articleOf(Media $media, string $title): Article
{
    $feed = $media->feeds()->first() ?? $media->feeds()->create(['url' => "https://{$media->slug}.example/feed"]);

    return Article::create(['media_id' => $media->id, 'feed_id' => $feed->id, 'guid' => uniqid(), 'url' => "https://{$media->slug}.example/a", 'title' => $title, 'first_seen_at' => now()]);
}

function settings(Media $media, array $themes, ?string $paywall = null, ?string $region = null): array
{
    return [$media->id => ['themes' => $themes, 'paywall' => $paywall ?? '', 'region' => $region ?? '']];
}

it('met en tête les médias sans thème par défaut et montre l’avancement', function (): void {
    namedMedia('Alpha', ['ecologie-et-climat']);
    namedMedia('Zèbre');
    namedMedia('Bêta', ['sante']);

    $this->get('/admin/medias')
        ->assertOk()
        ->assertSeeInOrder(['Zèbre', 'Alpha', 'Bêta'])
        ->assertSee('2</strong> médias sur 3 ont un thème par défaut', false);
});

it('suggère des thèmes d’après les articles déjà classés', function (): void {
    $media = namedMedia('Sans Thème');
    articleOf($media, 'La grève à la papeterie');
    articleOf($media, 'Les syndicats face au patronat');
    articleOf($media, 'Le climat se réchauffe');
    $this->artisan('lacrue:classify');

    $this->get('/admin/medias')->assertSee('D’après 3 articles')->assertSee('Social et travail (67 %)');
});

it('enregistre thèmes, statut payant et région, et reclasse les articles', function (): void {
    $media = namedMedia('Rue89 Strasbourg', ['luttes-et-mouvements']);
    $article = articleOf($media, 'Un titre neutre');

    $this->post('/admin/medias', ['media' => settings($media, ['politique-et-institutions', 'social-et-travail'], 'mixed', 'grand-est')])
        ->assertRedirect()->assertSessionHas('status', '1 médias modifiés ; 1 articles reclassés.');

    $media->refresh();
    expect($media->themes()->orderBy('rank')->pluck('theme')->all())->toBe(['politique-et-institutions', 'social-et-travail'])
        ->and($media->paywall_status)->toBe(PaywallStatus::Mixed)
        ->and($media->region)->toBe('grand-est')
        ->and($article->themes()->where('source', 'media_default')->pluck('theme')->sort()->values()->all())->toBe(['politique-et-institutions', 'social-et-travail'])
        ->and($article->places()->pluck('region')->all())->toBe(['grand-est']);
});

it('ne touche pas aux médias inchangés', function (): void {
    $media = namedMedia('Stable', ['sante'], ['paywall_status' => PaywallStatus::Free]);
    articleOf($media, 'Un titre');

    $this->post('/admin/medias', ['media' => settings($media, ['sante', ''], 'free')])
        ->assertSessionHas('status', '0 médias modifiés ; 0 articles reclassés.');
});

it('passe un média payant à « réservé aux abonnés » pour tous ses articles', function (): void {
    $media = namedMedia('Payant', ['sante']);
    $article = articleOf($media, 'Un titre');

    $this->post('/admin/medias', ['media' => settings($media, ['sante'], 'paid')]);

    expect($article->refresh()->paywalled->value)->toBe('yes');
});

it('refuse un thème inconnu, un même thème deux fois ou plus de deux thèmes', function (array $themes): void {
    $media = namedMedia('Média', ['sante']);

    $this->post('/admin/medias', ['media' => settings($media, $themes)])->assertSessionHasErrors();

    expect($media->themes()->pluck('theme')->all())->toBe(['sante']);
})->with([
    'inconnu' => [['astrologie']],
    'deux fois' => [['sante', 'sante']],
    'trois' => [['sante', 'economie', 'international']],
]);

it('refuse une région ou un statut payant inconnus', function (): void {
    $media = namedMedia('Média');

    $this->post('/admin/medias', ['media' => settings($media, [], 'cher', 'atlantide')])
        ->assertSessionHasErrors(['media.'.$media->id.'.paywall', 'media.'.$media->id.'.region']);
});

it('filtre les médias sans thème ou sans statut payant', function (): void {
    namedMedia('Complet', ['sante'], ['paywall_status' => PaywallStatus::Free]);
    namedMedia('Sans Thème');

    $this->get('/admin/medias?filtre=sans-theme')->assertSee('Sans Thème')->assertDontSee('Complet');
    $this->get('/admin/medias?filtre=sans-statut-payant')->assertSee('Sans Thème')->assertDontSee('Complet');
});
