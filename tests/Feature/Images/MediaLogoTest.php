<?php

declare(strict_types=1);

use App\Domain\Images\ImageUrls;
use App\Mcp\Servers\AdminServer;
use App\Mcp\Tools;
use App\Models\AdminChange;
use App\Models\ImageCopy;
use App\Models\Media;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/../../Unit/Images/fixtures.php';

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->media = Media::create(['slug' => 'basta', 'name' => 'Basta!', 'website_url' => 'https://basta.example/', 'country' => 'FR']);
});

it('affiche sur la fiche publique le logo copié, servi depuis l’instance', function (): void {
    $this->media->update(['logo_url' => 'https://basta.example/logo.png']);
    Http::fake(['https://basta.example/logo.png' => Http::response(imageFixture('transparent-texte.png'), 200, ['Content-Type' => 'image/png'])]);
    $this->artisan('lacrue:cache-images')->assertSuccessful();
    $copy = ImageCopy::findOrFail(ImageUrls::hash('https://basta.example/logo.png'));

    $html = (string) $this->get('/medias/basta')->assertOk()->getContent();

    expect($html)->toContain('src="/i/'.$copy->hash.'.'.$copy->type()?->extension().'"')
        ->toContain('alt="" class="fiche-logo"')
        ->not->toContain('basta.example/logo.png');
    $this->get('/i/'.$copy->hash.'.'.$copy->type()?->extension())->assertOk();
});

it('n’affiche pas de logo tant qu’il n’est pas copié, jamais l’adresse du média', function (): void {
    $this->media->update(['logo_url' => 'https://basta.example/logo.png']);

    $html = (string) $this->get('/medias/basta')->assertOk()->getContent();

    expect($html)->not->toContain('basta.example/logo.png')->not->toContain('class="fiche-logo"');
});

it('enregistre le logo depuis l’administration, au journal, et refuse une adresse qui n’est pas web', function (): void {
    $admin = adminUser();

    $this->actingAs($admin)->post("/admin/suivi/{$this->media->id}", ['logo_url' => 'https://basta.example/logo.png'])->assertRedirect()->assertSessionHasNoErrors();
    expect($this->media->fresh()->logo_url)->toBe('https://basta.example/logo.png')
        ->and(AdminChange::where('action', 'media.update')->latest('id')->first()?->after['logo_url'] ?? null)->toBe('https://basta.example/logo.png');

    $this->actingAs($admin)->post("/admin/suivi/{$this->media->id}", ['logo_url' => 'javascript:alert(1)'])->assertSessionHasErrors('logo_url');
    $this->actingAs($admin)->post("/admin/suivi/{$this->media->id}", ['logo_url' => 'file:///etc/passwd'])->assertSessionHasErrors('logo_url');
    expect($this->media->fresh()->logo_url)->toBe('https://basta.example/logo.png');
});

it('montre le champ du logo dans l’administration', function (): void {
    $this->actingAs(adminUser())->get('/admin/suivi?statut=tous')->assertOk()->assertSee('name="logo_url"', false);
});

it('change le logo par l’outil MCP update-media, et dit où en est la copie', function (): void {
    $admin = User::factory()->create(['name' => 'Camille Admin', 'two_factor_confirmed_at' => now()]);

    AdminServer::actingAs($admin)->tool(Tools\UpdateMediaTool::class, ['media' => 'basta', 'logo_url' => 'https://basta.example/logo.png', 'apply' => true])->assertOk();
    AdminServer::actingAs($admin)->tool(Tools\UpdateMediaTool::class, ['media' => 'basta', 'logo_url' => 'javascript:alert(1)', 'apply' => true])->assertHasErrors();
    AdminServer::actingAs($admin)->tool(Tools\GetMediaTool::class, ['media' => 'basta'])->assertOk()->assertSee('en attente de copie');

    expect($this->media->fresh()->logo_url)->toBe('https://basta.example/logo.png');
});
