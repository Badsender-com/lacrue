<?php

declare(strict_types=1);

use App\Domain\Media\FollowUp;
use App\Domain\Media\Subdivisions;
use App\Domain\Selection\EditionBuilder;
use App\Enums\FollowStatus;
use App\Mcp\Servers\AdminServer;
use App\Mcp\Tools;
use App\Models\AdminChange;
use App\Models\Article;
use App\Models\Media;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// Zones d'un média local (ADR 037) : départements, provinces, cantons, en codes ISO 3166-2.

beforeEach(function (): void {
    $this->artisan('lacrue:import-medias', ['csv' => base_path('tests/Fixtures/medias-petit.csv')]);
    Media::where('slug', 'alpha')->firstOrFail()->feeds()->update(['last_fetched_at' => now(), 'last_published_at' => now()->subDay()]);
    app(FollowUp::class)->refresh();
    $this->admin = User::factory()->create(['two_factor_confirmed_at' => now()]);
});

it('connaît les départements français et les découpages des autres pays de data/lieux.json', function (): void {
    $zones = app(Subdivisions::class);

    expect($zones->labels(['FR-38', 'FR-2A', 'FR-974', 'BE-WLG', 'CH-GE', 'QC-06']))->toBe(['Isère', 'Corse-du-Sud', 'La Réunion', 'Liège', 'Genève', 'Montréal'])
        ->and(count(array_filter($zones->all(), fn (array $z): bool => $z['country'] === 'FR')))->toBe(101)
        ->and(count(array_filter($zones->all(), fn (array $z): bool => $z['country'] === 'CH')))->toBe(26)
        ->and($zones->has('LU-CA'))->toBeFalse()
        ->and(Subdivisions::clean([' fr-38', 'FR-38', '']))->toBe(['FR-38'])
        ->and(Subdivisions::clean([]))->toBeNull();
});

it('enregistre les zones par le serveur MCP, les note au journal et les montre sur la fiche', function (): void {
    AdminServer::actingAs($this->admin)->tool(Tools\UpdateMediaTool::class, ['media' => 'alpha', 'subdivisions' => ['fr-38', 'FR-26'], 'apply' => true])->assertOk();

    expect(Media::where('slug', 'alpha')->firstOrFail()->subdivisions)->toBe(['FR-38', 'FR-26'])
        ->and(AdminChange::where('action', 'media.update')->latest('id')->firstOrFail()->after['subdivisions'] ?? null)->toBe(['FR-38', 'FR-26']);
    AdminServer::actingAs($this->admin)->tool(Tools\GetMediaTool::class, ['media' => 'alpha'])->assertOk()->assertSee('"label":"Isère"');
    AdminServer::actingAs($this->admin)->tool(Tools\ReferenceDataTool::class, [])->assertOk()->assertSee('"BE-WLG":"Liège (province)"')
        ->assertSee('"BE-WLX":"Luxembourg (province)"')->assertSee('"BE-BRU":"Bruxelles-Capitale (région)"');
    $this->get('/medias/alpha')->assertOk()->assertSeeInOrder(['Média local', 'Isère, Drôme']);
    $this->get('/medias/beta')->assertOk()->assertDontSee('Média local');
});

it('refuse un code inconnu, y compris celui d’un pays pas encore dans data/lieux.json', function (): void {
    AdminServer::actingAs($this->admin)->tool(Tools\UpdateMediaTool::class, ['media' => 'alpha', 'subdivisions' => ['LU-CA'], 'apply' => true])
        ->assertHasErrors(['Zone inconnue']);
    expect(Media::where('slug', 'alpha')->value('subdivisions'))->toBeNull();
});

it('règle les zones depuis la page de suivi, et les vide', function (): void {
    $this->actingAs(adminUser());
    $media = Media::where('slug', 'beta')->sole();

    $this->post("/admin/suivi/{$media->id}", ['subdivisions' => 'CH-GE, ch-vd'])->assertRedirect()->assertSessionHasNoErrors();
    expect($media->refresh()->subdivisions)->toBe(['CH-GE', 'CH-VD']);
    $this->get('/admin/suivi?statut=tous')->assertOk()->assertSee('<label for="zones-'.$media->id.'">', false)->assertSee('Actuellement : Genève, Vaud.');

    $this->post("/admin/suivi/{$media->id}", ['subdivisions' => ''])->assertSessionHasNoErrors();
    expect($media->refresh()->subdivisions)->toBeNull();
});

it('rend local un média qui publie dans des zones d’un autre pays, pour la composition (ADR 048)', function (): void {
    $alpha = Media::where('slug', 'alpha')->firstOrFail();
    $alpha->update(['country' => 'BE', 'region' => null, 'subdivisions' => ['BE-BRU'], 'has_newsletter' => true, 'follow_status' => FollowStatus::Included]);
    Article::create(['media_id' => $alpha->id, 'feed_id' => $alpha->feeds()->firstOrFail()->id, 'guid' => 'g1', 'url' => 'https://alpha.example/a', 'title' => 'Le marché du Midi déménage', 'first_seen_at' => now()->subHour(), 'published_at' => now()->subHours(2)]);
    $builder = app(EditionBuilder::class);

    $cards = $builder->articles(CarbonImmutable::now()->subDay(), CarbonImmutable::now());
    $option = collect($builder->discoverable())->firstWhere('mediaId', $alpha->id);

    expect($cards)->toHaveCount(1)
        ->and($cards[0]->mediaLocalZones)->toBe(['BE-BRU'])
        ->and($cards[0]->isLocal())->toBeTrue()
        ->and($option?->zones)->toBe(['BE-BRU']);
});
