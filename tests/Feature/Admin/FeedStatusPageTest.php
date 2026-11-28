<?php

declare(strict_types=1);

use App\Models\Feed;
use App\Models\Media;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-11-21 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

function adminGet(string $uri): TestResponse
{
    return test()->actingAs(adminUser())->get($uri);
}

function feedFor(string $name, array $attributes): Feed
{
    $media = Media::create(['slug' => Str::slug($name), 'name' => $name, 'website_url' => 'https://'.Str::slug($name).'.example/']);

    return $media->feeds()->create(['url' => 'https://'.Str::slug($name).'.example/feed'] + $attributes);
}

it('demande de se connecter', function (): void {
    $this->get('/admin/flux')->assertRedirect('/admin/login');
});

it('redirige /admin vers l’état des flux', function (): void {
    adminGet('/admin')->assertRedirect('/admin/flux');
});

it('met en tête les flux en panne, en erreur et muets', function (): void {
    $fetched = ['last_fetched_at' => now()->subHour(), 'last_http_status' => 200];
    feedFor('Média Normal', $fetched + ['last_published_at' => now()->subDay()]);
    feedFor('Média Muet', $fetched + ['last_published_at' => now()->subMonths(8)]);
    feedFor('Média Inactif', ['is_active' => false]);
    $broken = feedFor('Média En Panne', $fetched + ['consecutive_errors' => 4, 'last_http_status' => 404]);
    $broken->fetches()->create(['fetched_at' => now()->subHour(), 'http_status' => 404, 'error' => 'Réponse HTTP 404']);
    feedFor('Média En Erreur', $fetched + ['consecutive_errors' => 1]);
    feedFor('Média Jamais Lu', []);

    adminGet('/admin/flux')
        ->assertOk()
        ->assertSeeInOrder(['Média En Panne', 'Média En Erreur', 'Média Muet', 'Média Jamais Lu', 'Média Normal', 'Média Inactif'])
        ->assertSee('Réponse HTTP 404')
        ->assertSee('En panne')
        ->assertSee('6 flux.');
});

it('compte les articles de la semaine et au total', function (): void {
    $feed = feedFor('Média Actif', ['last_fetched_at' => now(), 'last_published_at' => now()]);
    foreach ([1, 3, 10] as $i => $days) {
        $feed->articles()->create(['media_id' => $feed->media_id, 'guid' => "a{$i}", 'url' => "https://m.example/{$i}", 'title' => 'T', 'first_seen_at' => now()->subDays($days)]);
    }

    adminGet('/admin/flux')->assertOk()->assertSee('2 / 3');
});

it('affiche les heures en heure de Paris', function (): void {
    feedFor('Média Actif', ['last_fetched_at' => CarbonImmutable::parse('2026-11-21 11:00:00', 'UTC'), 'last_published_at' => now()]);

    adminGet('/admin/flux')->assertOk()->assertSee('21/11 12:00');
});
