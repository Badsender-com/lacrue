<?php

declare(strict_types=1);

use App\Mcp\Servers\AdminServer;
use App\Mcp\Tools;
use App\Models\AdminChange;
use App\Models\Media;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// Prise de contact avec les médias : ce qu'on veut leur dire, et leur page de contact. Jamais publié.

beforeEach(function (): void {
    $this->artisan('lacrue:import-medias', ['csv' => base_path('tests/Fixtures/medias-petit.csv')]);
    $this->admin = User::factory()->create(['two_factor_confirmed_at' => now()]);
});

it('enregistre par le serveur MCP ce qu’on veut dire au média et sa page de contact, et les note au journal', function (): void {
    $args = ['media' => 'alpha', 'outreach_note' => 'Ajoutez une catégorie Enquête à vos enquêtes.', 'contact_url' => 'https://alpha.example/contact'];

    AdminServer::actingAs($this->admin)->tool(Tools\UpdateMediaTool::class, $args)->assertOk()->assertSee('"applied":false');
    expect(Media::where('slug', 'alpha')->value('outreach_note'))->toBeNull();

    AdminServer::actingAs($this->admin)->tool(Tools\UpdateMediaTool::class, $args + ['apply' => true])->assertOk();
    $media = Media::where('slug', 'alpha')->firstOrFail();
    expect($media->outreach_note)->toBe('Ajoutez une catégorie Enquête à vos enquêtes.')
        ->and($media->contact_url)->toBe('https://alpha.example/contact');
    expect(AdminChange::where('action', 'media.update')->latest('id')->firstOrFail()->after['contact_url'] ?? null)->toBe('https://alpha.example/contact');

    AdminServer::actingAs($this->admin)->tool(Tools\GetMediaTool::class, ['media' => 'alpha'])
        ->assertOk()->assertSee('Ajoutez une catégorie Enquête')->assertSee('"contact_url"')->assertSee('alpha.example');
});

it('écrit une adresse email générique en mailto:, et refuse ce qui n’est ni une page ni une adresse', function (): void {
    AdminServer::actingAs($this->admin)->tool(Tools\UpdateMediaTool::class, ['media' => 'alpha', 'contact_url' => 'contact@alpha.example', 'apply' => true])->assertOk();
    expect(Media::where('slug', 'alpha')->value('contact_url'))->toBe('mailto:contact@alpha.example');

    foreach (['javascript:alert(1)', 'pas une adresse', 'ftp://alpha.example'] as $bad) {
        AdminServer::actingAs($this->admin)->tool(Tools\UpdateMediaTool::class, ['media' => 'alpha', 'contact_url' => $bad, 'apply' => true])->assertHasErrors();
    }
    expect(Media::where('slug', 'alpha')->value('contact_url'))->toBe('mailto:contact@alpha.example');
});

it('se règle depuis la page « Suivi » et sort dans l’export de suivi', function (): void {
    $this->actingAs(adminUser());
    $media = Media::where('slug', 'beta')->sole();
    $media->update(['independence_status' => 'watch']);

    $this->get('/admin/suivi?independance=watch')->assertOk()->assertSee('<label for="outreach-'.$media->id.'">', false)->assertSee('<label for="contact-url-'.$media->id.'">', false);
    $this->post("/admin/suivi/{$media->id}", ['outreach_note' => 'Votre lien YouTube mène à une page introuvable.', 'contact_url' => 'https://beta.example/contact'])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($media->refresh()->outreach_note)->toBe('Votre lien YouTube mène à une page introuvable.')
        ->and($media->contact_url)->toBe('https://beta.example/contact');

    $csv = $this->get('/admin/suivi/export.csv')->assertOk()->streamedContent();
    expect($csv)->toContain('À leur dire')->toContain('Votre lien YouTube mène à une page introuvable.')->toContain('https://beta.example/contact');
});

it('n’apparaît sur aucune page publique ni dans l’export des médias', function (string $url): void {
    Media::where('slug', 'alpha')->update(['outreach_note' => 'Message prioritaire confidentiel', 'contact_url' => 'mailto:secret-contact@alpha.example']);

    $page = (string) $this->get($url)->assertOk()->getContent();
    expect($page)->not->toContain('Message prioritaire confidentiel')->not->toContain('secret-contact');
})->with(['/medias/alpha', '/medias', '/la-regle', '/sitemap.xml']);

it('n’est pas dans lacrue:export-medias', function (): void {
    Media::where('slug', 'alpha')->update(['outreach_note' => 'Message prioritaire confidentiel', 'contact_url' => 'mailto:secret-contact@alpha.example']);
    $path = tempnam(sys_get_temp_dir(), 'medias');
    $this->artisan('lacrue:export-medias', ['path' => $path])->assertSuccessful();
    $csv = (string) file_get_contents($path);
    unlink($path);

    expect($csv)->toContain('alpha')->not->toContain('Message prioritaire')->not->toContain('secret-contact');
});
