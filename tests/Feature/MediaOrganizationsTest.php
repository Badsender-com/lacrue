<?php

declare(strict_types=1);

use App\Domain\Media\FollowUp;
use App\Domain\Media\Organizations;
use App\Domain\Selection\EditionBuilder;
use App\Mcp\Servers\AdminServer;
use App\Mcp\Tools;
use App\Models\AdminChange;
use App\Models\Article;
use App\Models\Media;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

/** Organisations dont les médias sont membres (ADR 050). */
function organizationsMigration(): object
{
    return require database_path('migrations/2026_12_24_000100_create_organizations_tables.php');
}

function organizationNames(string $slug): array
{
    return Media::where('slug', $slug)->firstOrFail()->organizations->pluck('name')->all();
}

beforeEach(function (): void {
    Queue::fake();
    // alpha est membre de Mutu dans le fichier ; beta et gamma n'ont pas d'organisation.
    $this->artisan('lacrue:import-medias', ['csv' => base_path('tests/Fixtures/medias-petit.csv')]);
    app(FollowUp::class)->refresh();
});

describe('la migration', function (): void {
    it('reprend chaque valeur de network, et la rend au retour en arrière', function (): void {
        organizationsMigration()->down();
        expect(Media::where('slug', 'alpha')->value('network'))->toBe('Mutu');
        DB::table('media')->where('slug', 'beta')->update(['network' => 'Coop-médias ; Spiil']);
        DB::table('media')->where('slug', 'gamma')->update(['network' => ' coop-medias ']);

        organizationsMigration()->up();
        expect(Schema::hasColumn('media', 'network'))->toBeFalse()
            ->and(organizationNames('alpha'))->toBe(['Mutu'])
            ->and(organizationNames('beta'))->toBe(['Coop-médias', 'Spiil'])
            ->and(organizationNames('gamma'))->toBe(['Coop-médias'])
            ->and(Organization::count())->toBe(3);

        organizationsMigration()->down();
        expect(DB::table('media')->where('slug', 'beta')->value('network'))->toBe('Coop-médias ; Spiil');
        organizationsMigration()->up();
    });
});

describe('le fichier des médias', function (): void {
    it('donne les 62 médias de Coop-médias et les 24 de Mutu du relevé', function (): void {
        $this->artisan('lacrue:import-medias', ['csv' => base_path('data/medias.csv')])->assertSuccessful();

        expect(Organization::where('slug', 'coop-medias')->sole()->media()->count())->toBe(62)
            ->and(Organization::where('slug', 'mutu')->sole()->media()->where('slug', '!=', 'alpha')->count())->toBe(24);
    });

    it('lit plusieurs organisations, et signale celles que la base n’a pas sans la modifier', function (): void {
        $file = tempnam(sys_get_temp_dir(), 'medias');
        file_put_contents($file, str_replace(',Mutu,', ',Mutu ; Spiil,', (string) file_get_contents(base_path('tests/Fixtures/medias-petit.csv'))));

        $this->artisan('lacrue:import-medias', ['csv' => $file])->expectsOutputToContain('le fichier indique aussi « Spiil »')->assertSuccessful();
        expect(organizationNames('alpha'))->toBe(['Mutu']);

        DB::table('media')->delete();
        $this->artisan('lacrue:import-medias', ['csv' => $file])->assertSuccessful();
        expect(organizationNames('alpha'))->toBe(['Mutu', 'Spiil']);
        unlink($file);
    });
});

describe('l’administration', function (): void {
    it('est réservée à l’équipe connectée', function (): void {
        $this->get('/admin/organisations')->assertRedirect('/admin/login');
        $this->post('/admin/organisations', ['name' => 'Pirate'])->assertRedirect('/admin/login');
        expect(Organization::where('name', 'Pirate')->exists())->toBeFalse();
    });

    it('ajoute, renomme sans changer l’adresse, et note au journal', function (): void {
        $this->actingAs(adminUser());
        $this->post('/admin/organisations', ['name' => 'Spiil', 'website_url' => 'https://www.spiil.example'])->assertSessionHasNoErrors();
        $spiil = Organization::where('slug', 'spiil')->sole();

        $this->post("/admin/organisations/{$spiil->id}", ['name' => 'Syndicat Spiil', 'website_url' => ''])->assertSessionHasNoErrors();
        expect($spiil->refresh()->only(['slug', 'name', 'website_url']))->toBe(['slug' => 'spiil', 'name' => 'Syndicat Spiil', 'website_url' => null])
            ->and(AdminChange::pluck('action')->all())->toBe(['organization.create', 'organization.update']);
        $this->get('/admin/organisations')->assertOk()->assertSee('Syndicat Spiil')->assertSee('1 média membre');
    });

    it('refuse un doublon, un point-virgule et une adresse qui n’est pas web', function (string $name, string $url, string $field): void {
        $this->actingAs(adminUser());
        $this->post('/admin/organisations', ['name' => $name, 'website_url' => $url])->assertSessionHasErrors($field);
        expect(Organization::count())->toBe(1);
        $this->followingRedirects()->post('/admin/organisations', ['name' => $name, 'website_url' => $url])->assertOk()->assertSee('Rien n’a été enregistré');
    })->with([
        'doublon' => ['MUTU', '', 'name'],
        'point-virgule' => ['Un ; deux', '', 'name'],
        'sans nom' => ['', '', 'name'],
        'javascript' => ['Autre', 'javascript:alert(1)', 'website_url'],
    ]);

    it('filtre les médias par organisation', function (): void {
        $this->actingAs(adminUser());
        $this->get('/admin/medias?organisation=mutu')->assertOk()->assertSee('Alpha')->assertDontSee('Gamma');
        $this->get('/admin/medias?organisation=inconnue')->assertOk()->assertSee('Gamma');
        $this->get('/admin/suivi?statut=tous')->assertOk()->assertSee('Mutu');
    });

    it('refuse une organisation inconnue sur la fiche d’un média', function (): void {
        $this->actingAs(adminUser());
        $alpha = Media::where('slug', 'alpha')->sole();
        $this->get("/admin/medias/{$alpha->id}/modifier")->assertOk()->assertSee('value="mutu" checked', false);
        $this->post("/admin/medias/{$alpha->id}/modifier", ['name' => 'Alpha', 'website_url' => 'https://alpha.example/', 'country' => 'FR', 'organizations' => ['inconnue']])
            ->assertSessionHasErrors('organizations');
        expect(organizationNames('alpha'))->toBe(['Mutu']);
    });
});

describe('le serveur MCP', function (): void {
    beforeEach(function (): void {
        $this->server = AdminServer::actingAs(User::factory()->create(['two_factor_confirmed_at' => now()]));
    });

    it('crée une organisation après essai, y rattache un média et liste ses membres', function (): void {
        $this->server->tool(Tools\SaveOrganizationTool::class, ['name' => 'Spiil'])->assertOk()->assertSee('"applied":false');
        expect(Organization::where('slug', 'spiil')->exists())->toBeFalse();
        $this->server->tool(Tools\SaveOrganizationTool::class, ['name' => 'Spiil', 'apply' => true])->assertOk();
        $this->server->tool(Tools\SaveOrganizationTool::class, ['organization' => 'spiil', 'website_url' => 'https://spiil.example', 'apply' => true])->assertOk();

        $this->server->tool(Tools\UpdateMediaTool::class, ['media' => 'alpha', 'organizations' => ['mutu', 'Spiil']])->assertOk()->assertSee('Spiil');
        expect(organizationNames('alpha'))->toBe(['Mutu']);
        $this->server->tool(Tools\UpdateMediaTool::class, ['media' => 'alpha', 'organizations' => ['mutu', 'Spiil'], 'apply' => true])->assertOk();

        $change = AdminChange::where('action', 'media.update')->sole();
        expect(organizationNames('alpha'))->toBe(['Mutu', 'Spiil'])
            ->and($change->before)->toBe(['organizations' => ['Mutu']])
            ->and($change->after)->toBe(['organizations' => ['Mutu', 'Spiil']]);
        $this->server->tool(Tools\SearchMediaTool::class, ['organization' => 'SPIIL'])->assertOk()->assertSee('"slug":"alpha"')->assertSee('"total":1')->assertDontSee('"slug":"beta"');
        $this->server->tool(Tools\GetMediaTool::class, ['media' => 'alpha'])->assertOk()->assertSee('"website_url":"https://spiil.example"');
        $this->server->tool(Tools\ReferenceDataTool::class)->assertOk()->assertSee('"slug":"spiil"');
    });

    it('crée un média avec ses organisations', function (): void {
        $this->server->tool(Tools\CreateMediaTool::class, ['name' => 'Delta', 'website_url' => 'https://delta.example/', 'organizations' => ['mutu'], 'apply' => true])->assertOk();
        expect(organizationNames('delta'))->toBe(['Mutu']);
    });

    it('lit une liste d’organisations envoyée en texte JSON, et refuse tout autre texte', function (): void {
        Organization::create(['slug' => 'spiil', 'name' => 'Spiil']);
        $this->server->tool(Tools\UpdateMediaTool::class, ['media' => 'alpha', 'organizations' => '["mutu", "spiil"]', 'apply' => true])->assertOk();
        $this->server->tool(Tools\CreateMediaTool::class, ['name' => 'Delta', 'website_url' => 'https://delta.example/', 'organizations' => '["spiil"]', 'apply' => true])->assertOk();
        expect(organizationNames('alpha'))->toBe(['Mutu', 'Spiil'])->and(organizationNames('delta'))->toBe(['Spiil']);

        foreach (['spiil', '{"a": "spiil"}', '["spiil"', '"spiil"', '[["spiil"]]', '["inconnue"]', '['.implode(',', array_fill(0, 21, '"spiil"')).']'] as $text) {
            $this->server->tool(Tools\UpdateMediaTool::class, ['media' => 'alpha', 'organizations' => $text, 'apply' => true])->assertHasErrors();
        }
        expect(organizationNames('alpha'))->toBe(['Mutu', 'Spiil']);
    });

    it('refuse une organisation inconnue et l’ancien paramètre network, sans rien écrire', function (): void {
        $this->server->tool(Tools\UpdateMediaTool::class, ['media' => 'alpha', 'organizations' => ['Spill'], 'apply' => true])->assertHasErrors()->assertSee('Organisations connues : Mutu');
        $this->server->tool(Tools\UpdateMediaTool::class, ['media' => 'alpha', 'name' => 'Autre', 'network' => 'Spiil', 'apply' => true])->assertHasErrors()->assertSee('organizations');
        $this->server->tool(Tools\SearchMediaTool::class, ['organization' => 'Spill'])->assertHasErrors();
        expect(Media::where('slug', 'alpha')->value('name'))->toBe('Alpha')->and(organizationNames('alpha'))->toBe(['Mutu']);
    });
});

describe('les pages publiques', function (): void {
    it('montre sur la fiche les organisations, leur site et leurs autres médias', function (): void {
        app(Organizations::class)->update(Organization::where('slug', 'mutu')->sole(), ['website_url' => 'https://mutu.example']);

        $this->get('/medias/alpha')->assertOk()->assertSee('Membre de')
            ->assertSee('href="https://mutu.example"', false)
            ->assertSee('/medias?organization%5B0%5D=mutu', false);
        $this->get('/medias/gamma')->assertOk()->assertDontSee('Membre de');
    });

    it('filtre l’annuaire, et suit un renommage malgré le cache', function (): void {
        $this->get('/medias')->assertOk()->assertSee('Membres d’une organisation')->assertSee('data-organizations="mutu"', false);
        $page = $this->get('/medias?organization[]=mutu')->assertOk()->getContent();
        preg_match_all('/<li class="lc-media[^>]*>/', $page, $tags);
        $visible = array_values(array_map(fn (string $li): string => (string) preg_replace('/.*data-name="([^"]+)".*/s', '$1', $li), array_filter($tags[0], fn (string $li): bool => preg_match('/\shidden\s*>/', $li) !== 1)));
        expect($visible)->toBe(['alpha']);

        app(Organizations::class)->update(Organization::where('slug', 'mutu')->sole(), ['name' => 'Réseau Mutu']);
        $this->get('/medias')->assertSee('Réseau Mutu');
    });
});

it('ne change rien à la sélection des articles', function (): void {
    CarbonImmutable::setTestNow('2026-12-24 12:00:00');
    foreach (Media::with('feeds')->get() as $media) {
        foreach ([1, 2] as $i) {
            Article::create(['media_id' => $media->id, 'feed_id' => $media->feeds->firstOrFail()->id, 'guid' => "{$media->slug}-{$i}", 'url' => "{$media->website_url}{$i}", 'title' => "Titre {$i} de {$media->slug}", 'first_seen_at' => now()->subHours($i), 'published_at' => now()->subHours($i)]);
        }
    }
    $cards = fn (): array => app(EditionBuilder::class)->articles(CarbonImmutable::now()->subDay(), CarbonImmutable::now()->addMinute());
    $before = $cards();
    expect($before)->not->toBeEmpty();

    foreach (Media::all() as $media) {
        app(Organizations::class)->attachByName($media, ['Spiil', 'Coop-médias']);
    }

    expect($cards())->toEqual($before);
    CarbonImmutable::setTestNow();
});
